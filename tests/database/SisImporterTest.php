<?php

declare(strict_types=1);

use App\Services\Sis\SisImporter;
use App\Services\Sis\SisOwnership;
use App\Services\Sis\SisRunLog;
use App\Services\Users\UserAdminService;
use CodeIgniter\Config\Services;
use CodeIgniter\Shield\Entities\User;
use CodeIgniter\Test\StreamFilterTrait;
use Tests\Support\DatabaseTestCase;
use Tests\Support\FakeEmail;
use Tests\Support\PeopleFactory;
use Tests\Support\SisFixture;

/**
 * The inbound import against a real database: what is created, updated and
 * skipped, how records are matched, what is refused and why, and when a run
 * is allowed. (The all-or-nothing and dry-run guarantees are in
 * SisImporterRollbackTest, which needs a real outer transaction.)
 *
 * @internal
 */
final class SisImporterTest extends DatabaseTestCase
{
    use StreamFilterTrait;

    protected bool $isolateTests = true;

    private string $folder;

    private int $institution;

    private User $actor;

    private DateTimeImmutable $now;

    protected function setUp(): void
    {
        parent::setUp();

        Services::resetSingle('settings');
        Services::resetSingle('auditLogger');
        FakeEmail::install();

        $this->folder      = SisFixture::useFolder();
        $this->institution = SisFixture::institution();
        $this->actor       = PeopleFactory::person('admin', 'Root', 'Admin', 'root@example.com');
        $this->now         = new DateTimeImmutable('2026-10-10 09:00:00');

        SisFixture::connect($this->institution, $this->actor);
        SisFixture::priorSuccess($this->institution);
    }

    protected function tearDown(): void
    {
        SisFixture::cleanup($this->folder);

        Services::resetSingle('email');
        Services::resetSingle('auditLogger');
        Services::resetSingle('settings');

        parent::tearDown();
    }

    private function run_(bool $dry = false, string $trigger = SisRunLog::MANUAL): \App\Services\Sis\SisImportResult
    {
        return (new SisImporter())->run($this->institution, $this->actor, $dry, $trigger, $this->now);
    }

    /** @return array<string, mixed>|null */
    private function user(string $email): ?array
    {
        return db_connect()->table('auth_identities')->select('user_id')->where('secret', $email)->get()->getRowArray();
    }

    private function command(string $line): string
    {
        $this->setUpStreamFilterTrait();
        $this->resetStreamFilterBuffer();

        try {
            command($line);

            return $this->getStreamFilterBuffer();
        } finally {
            $this->tearDownStreamFilterTrait();
        }
    }

    private function dropPeopleOnly(): void
    {
        SisFixture::drop($this->institution, 'students', "external_id,email,first_name,last_name\nS1,ann@example.com,Ann,Lee\n");
    }

    /*
    |--------------------------------------------------------------------------
    | What a run does
    |--------------------------------------------------------------------------
    */

    public function testAnInstitutionWhoseSubscriptionRanOutIsNotSyncedEvenBeforeTheNightlyJob(): void
    {
        $db = db_connect();
        $db->table('plans')->insert(['name' => 'Lapsed plan', 'status' => 'active']);
        $db->table('subscriptions')->insert(['institution_id' => $this->institution, 'plan_id' => (int) $db->insertID(), 'start_date' => '2025-01-01', 'end_date' => '2026-07-01']);

        $this->expectExceptionMessage('Only an active institution can be synced.');

        $this->run_();
    }

    public function testARunCreatesPeopleCoursesAndEnrolmentsAndCountsEachDataset(): void
    {
        SisFixture::dropAll($this->institution);

        $result = $this->run_();

        $this->assertTrue($result->ok);
        $this->assertSame(['created' => 2, 'updated' => 0, 'skipped' => 0, 'failed' => 1], $result->datasets['students']);
        $this->assertSame(['created' => 1, 'updated' => 0, 'skipped' => 0, 'failed' => 0], $result->datasets['instructors']);
        $this->assertSame(['created' => 1, 'updated' => 0, 'skipped' => 0, 'failed' => 1], $result->datasets['courses']);
        $this->assertSame(['created' => 2, 'updated' => 0, 'skipped' => 0, 'failed' => 1], $result->datasets['enrollments']);
        $this->assertSame(['created' => 6, 'updated' => 0, 'skipped' => 0, 'failed' => 3], $result->totals());
        $this->assertStringContainsString('created 6', $result->message);

        $db  = db_connect();
        $ann = (int) $this->user('ann@example.com')['user_id'];

        $this->assertSame(1, $db->table('auth_groups_users')->where(['user_id' => $ann, 'group' => 'student'])->countAllResults());
        $this->assertSame(1, $db->table('institution_users')->where(['user_id' => $ann, 'institution_id' => $this->institution])->countAllResults());
        $this->assertSame('2026-001', $db->table('user_profiles')->where('user_id', $ann)->get()->getRowArray()['student_number']);
        $this->assertSame(1, (int) $db->table('users')->where('id', $ann)->get()->getRowArray()['active']);
        $this->assertSame(1, $db->table('auth_groups_users')->where('group', 'instructor')->join('institution_users', 'institution_users.user_id = auth_groups_users.user_id')->where('institution_id', $this->institution)->countAllResults());

        $course = $db->table('courses')->where('course_code', 'IT101')->get()->getRowArray();
        $this->assertSame('Intro to Computing', $course['course_title']);

        $offerings = $db->table('course_offerings')->where('course_id', $course['id'])->orderBy('section_code')->get()->getResultArray();
        $this->assertSame(['A', 'B'], array_column($offerings, 'section_code'));

        $this->assertSame('enrolled', $db->table('enrollments')->where(['offering_id' => $offerings[0]['id'], 'student_user_id' => $ann])->get()->getRowArray()['status']);
        $this->assertSame('dropped', $db->table('enrollments')->where('offering_id', $offerings[1]['id'])->get()->getRowArray()['status']);
        $this->assertSame(4, $db->table('sis_links')->where('institution_id', $this->institution)->countAllResults());
    }

    public function testEachNotImportedRowIsListedWithItsReason(): void
    {
        SisFixture::dropAll($this->institution);

        $issues = $this->run_()->issues;
        $byItem = array_column($issues, 'reason', 'item');

        $this->assertCount(3, $issues);
        $this->assertStringContainsString('email is not a valid address', $byItem['row 4']);
        $this->assertStringContainsString('program_code is required', $byItem['C2 (row 3)']);
        $this->assertStringContainsString('C9 is not known', $byItem['S1 in C9 (row 4)']);
    }

    public function testTheRunIsRecordedWithItsCountsAndDetails(): void
    {
        SisFixture::dropAll($this->institution);

        $result = $this->run_();
        $row    = db_connect()->table('sis_runs')->where('id', $result->runId)->get()->getRowArray();

        $this->assertSame('succeeded', $row['status']);
        $this->assertSame('inbound', $row['direction']);
        $this->assertSame('manual', $row['trigger']);
        $this->assertSame(0, (int) $row['dry_run']);
        $this->assertSame([6, 0, 0, 3], [(int) $row['created_count'], (int) $row['updated_count'], (int) $row['skipped_count'], (int) $row['failed_count']]);
        $this->assertSame('2026-10-10 09:00:00', $row['started_at']);

        $details = json_decode((string) $row['details'], true);
        $this->assertCount(3, $details['issues']);
        $this->assertFalse($details['truncated']);
        $this->assertSame(1, db_connect()->table('audit_logs')->where('action', 'sis.import_run')->countAllResults());
    }

    public function testRunningAgainWithNothingNewSkipsEverythingAndDuplicatesNothing(): void
    {
        SisFixture::dropAll($this->institution);
        $this->run_();
        $people = db_connect()->table('users')->countAllResults();

        $again = $this->run_();

        $this->assertSame(['created' => 0, 'updated' => 0, 'skipped' => 6, 'failed' => 3], $again->totals());
        $this->assertSame($people, db_connect()->table('users')->countAllResults());
        $this->assertSame(1, db_connect()->table('courses')->where('course_code', 'IT101')->countAllResults());
    }

    public function testWhatTheSisChangesIsUpdatedAndTheSisWins(): void
    {
        SisFixture::dropAll($this->institution);
        $this->run_();

        $ann = (int) $this->user('ann@example.com')['user_id'];
        db_connect()->table('user_profiles')->where('user_id', $ann)->update(['first_name' => 'Edited locally']);
        db_connect()->table('courses')->where('course_code', 'IT101')->update(['course_title' => 'Edited locally']);

        SisFixture::drop($this->institution, 'students', "external_id,email,first_name,last_name,student_number\nS1,anna.lee@example.com,Ann,Lee,2026-001\nS2,ben@example.com,Ben,Ng,2026-002\n");
        SisFixture::drop($this->institution, 'courses', "external_id,course_code,course_title,units,program_code\nC1,IT101,Intro to Computing,4,BSIT\n");
        SisFixture::drop($this->institution, 'enrollments', "course_external_id,student_external_id,section,status\nC1,S1,,completed\n");

        $result = $this->run_();

        $this->assertSame(['created' => 0, 'updated' => 1, 'skipped' => 1, 'failed' => 0], $result->datasets['students']);
        $this->assertSame(['created' => 0, 'updated' => 1, 'skipped' => 0, 'failed' => 0], $result->datasets['courses']);
        $this->assertSame(['created' => 0, 'updated' => 1, 'skipped' => 0, 'failed' => 0], $result->datasets['enrollments']);

        $this->assertNotNull($this->user('anna.lee@example.com'));
        $this->assertNull($this->user('ann@example.com'));
        $this->assertSame('Ann', db_connect()->table('user_profiles')->where('user_id', $ann)->get()->getRowArray()['first_name']);

        $course = db_connect()->table('courses')->where('course_code', 'IT101')->get()->getRowArray();
        $this->assertSame('Intro to Computing', $course['course_title']);
        $this->assertEqualsWithDelta(4.0, (float) $course['units'], 0.01);
    }

    public function testADatasetThatIsNotProvidedIsLeftAlone(): void
    {
        SisFixture::dropAll($this->institution);
        $this->run_();

        unlink(\App\Services\Sis\SisConnectors::folders($this->institution)['inbound'] . DIRECTORY_SEPARATOR . 'enrollments.csv');

        $result = $this->run_();

        $this->assertArrayNotHasKey('enrollments', $result->datasets);
        $this->assertSame(2, db_connect()->table('enrollments')->countAllResults());
    }

    public function testPeopleTheSisNoLongerListsAreNotRemoved(): void
    {
        SisFixture::dropAll($this->institution);
        $this->run_();

        $this->dropPeopleOnly();
        $this->run_();

        $this->assertNotNull($this->user('ben@example.com'));
    }

    /*
    |--------------------------------------------------------------------------
    | Matching and conflicts
    |--------------------------------------------------------------------------
    */

    public function testAnExistingAccountOfTheInstitutionWithTheRoleIsLinkedNotDuplicated(): void
    {
        $existing = PeopleFactory::person('student', 'Ann', 'Lee', 'ann@example.com', $this->institution);
        $this->dropPeopleOnly();

        $result = $this->run_();

        $this->assertSame(0, $result->datasets['students']['created']);
        $this->assertSame(1, db_connect()->table('sis_links')->where(['entity' => 'person', 'local_id' => $existing->id])->countAllResults());
        $this->assertSame(1, db_connect()->table('auth_identities')->where('secret', 'ann@example.com')->countAllResults());
    }

    public function testAnAccountOfAnotherInstitutionIsNeverTakenOver(): void
    {
        $other = PeopleFactory::institution('OTHERX');
        PeopleFactory::person('student', 'Ann', 'Lee', 'ann@example.com', $other);
        $this->dropPeopleOnly();

        $result = $this->run_();

        $this->assertSame(1, $result->datasets['students']['failed']);
        $this->assertStringContainsString('already exists', $result->issues[0]['reason']);
        $this->assertSame(0, db_connect()->table('institution_users')->where('institution_id', $this->institution)->countAllResults());
    }

    public function testAnAccountWithTheWrongRoleIsRefused(): void
    {
        PeopleFactory::person('instructor', 'Ann', 'Lee', 'ann@example.com', $this->institution);
        $this->dropPeopleOnly();

        $this->assertSame(1, $this->run_()->datasets['students']['failed']);
    }

    public function testAnAdministratorAccountIsNeverTakenOver(): void
    {
        PeopleFactory::person('admin', 'Ann', 'Lee', 'ann@example.com', $this->institution);
        $this->dropPeopleOnly();

        $this->assertSame(1, $this->run_()->datasets['students']['failed']);
    }

    public function testAnEmailChangeOntoAnotherAccountIsRefused(): void
    {
        SisFixture::dropAll($this->institution);
        $this->run_();
        PeopleFactory::person('student', 'Taken', 'Mail', 'taken@example.com', $this->institution);

        SisFixture::drop($this->institution, 'students', "external_id,email,first_name,last_name\nS1,taken@example.com,Ann,Lee\n");

        $result = $this->run_();

        $this->assertSame(1, $result->datasets['students']['failed']);
        $this->assertNotNull($this->user('ann@example.com'));
    }

    public function testTwoSisRecordsCannotShareOneAccount(): void
    {
        SisFixture::drop($this->institution, 'students', "external_id,email,first_name,last_name\nS1,ann@example.com,Ann,Lee\n");
        $this->run_();

        SisFixture::drop($this->institution, 'students', "external_id,email,first_name,last_name\nS1,ann@example.com,Ann,Lee\nS9,ann@example.com,Ann,Lee\n");
        $result = $this->run_();

        $this->assertSame(1, $result->datasets['students']['failed']);
        $this->assertStringContainsString('another SIS record', $result->issues[0]['reason']);
    }

    public function testAStudentIsRefusedWhenThePlanHasNoSeatLeft(): void
    {
        PeopleFactory::subscribe($this->institution, PeopleFactory::plan('OneSeat', 1));

        SisFixture::drop($this->institution, 'students', "external_id,email,first_name,last_name\nS1,ann@example.com,Ann,Lee\nS2,ben@example.com,Ben,Ng\n");

        $result = $this->run_();

        $this->assertSame(1, $result->datasets['students']['created']);
        $this->assertSame(1, $result->datasets['students']['failed']);
        $this->assertNull($this->user('ben@example.com'));
    }

    public function testAnExistingCourseWithTheSameCodeIsAdoptedNotDuplicated(): void
    {
        $program = (int) db_connect()->table('programs')->where('code', SisFixture::PROGRAM)->get()->getRowArray()['id'];
        db_connect()->table('courses')->insert(['program_id' => $program, 'course_code' => 'IT101', 'course_title' => 'Old title', 'units' => 3]);

        SisFixture::drop($this->institution, 'courses', "external_id,course_code,course_title,units,program_code\nC1,IT101,New title,3,BSIT\n");

        $result = $this->run_();

        $this->assertSame(['created' => 0, 'updated' => 1, 'skipped' => 0, 'failed' => 0], $result->datasets['courses']);
        $this->assertSame(1, db_connect()->table('courses')->where('course_code', 'IT101')->countAllResults());
        $this->assertSame('New title', db_connect()->table('courses')->where('course_code', 'IT101')->get()->getRowArray()['course_title']);
    }

    public function testAProgramOfAnotherInstitutionIsNotUsable(): void
    {
        SisFixture::drop($this->institution, 'courses', "external_id,course_code,course_title,units,program_code\nC1,IT101,Intro,3,NOPE\n");

        $result = $this->run_();

        $this->assertSame(1, $result->datasets['courses']['failed']);
        $this->assertStringContainsString('not a program of this institution', $result->issues[0]['reason']);
    }

    public function testChangingACourseCodeOntoAnotherCoursesCodeIsRefused(): void
    {
        SisFixture::drop($this->institution, 'courses', "external_id,course_code,course_title,units,program_code\nC1,IT101,One,3,BSIT\nC2,IT102,Two,3,BSIT\n");
        $this->run_();

        SisFixture::drop($this->institution, 'courses', "external_id,course_code,course_title,units,program_code\nC2,IT101,Two,3,BSIT\n");
        $result = $this->run_();

        $this->assertSame(1, $result->datasets['courses']['failed']);
        $this->assertSame('IT102', db_connect()->table('courses')->where('course_title', 'Two')->get()->getRowArray()['course_code']);
    }

    public function testEnrolmentsFailWithoutAnActiveTerm(): void
    {
        db_connect()->table('academic_terms')->where('institution_id', $this->institution)->update(['status' => 'completed']);
        SisFixture::dropAll($this->institution);

        $result = $this->run_();

        $this->assertSame(0, $result->datasets['enrollments']['created']);
        $this->assertSame(3, $result->datasets['enrollments']['failed']);
        $this->assertSame(0, db_connect()->table('enrollments')->countAllResults());
    }

    public function testImportRowErrorOthersImported(): void
    {
        SisFixture::dropAll($this->institution);
        $this->run_();

        $db     = db_connect();
        $ann    = (int) $this->user('ann@example.com')['user_id'];
        $course = $db->table('courses')->where('course_code', 'IT101')->get()->getRowArray();
        $a      = (int) $db->table('course_offerings')->where(['course_id' => $course['id'], 'section_code' => 'A'])->get()->getRowArray()['id'];

        // Ann now teaches section A as well; both enrolments are brought in again by the next run.
        $db->table('instructor_assignments')->insert(['offering_id' => $a, 'instructor_user_id' => $ann, 'assigned_at' => '2026-10-10 09:00:00']);
        $db->table('enrollments')->emptyTable();

        $result = $this->run_();

        $this->assertSame(1, $result->datasets['enrollments']['created']);
        $this->assertSame(0, $db->table('enrollments')->where(['offering_id' => $a, 'student_user_id' => $ann])->countAllResults());
        $this->assertStringContainsString('is already teaching this section', json_encode($result->issues));
    }

    public function testAnEnrolmentOfAnInstructorIsRefused(): void
    {
        SisFixture::dropAll($this->institution);
        SisFixture::drop($this->institution, 'enrollments', "course_external_id,student_external_id\nC1,I1\n");

        $result = $this->run_();

        $this->assertSame(1, $result->datasets['enrollments']['failed']);
        $this->assertStringContainsString('not a known student', $result->issues[array_key_last($result->issues)]['reason']);
    }

    public function testALinkToAPersonWhoIsGoneIsReplacedByANewAccount(): void
    {
        $this->dropPeopleOnly();
        $this->run_();

        $first = (int) $this->user('ann@example.com')['user_id'];
        db_connect()->table('institution_users')->where('user_id', $first)->delete();
        db_connect()->table('auth_identities')->where('user_id', $first)->update(['secret' => 'gone@example.com']);

        $result = $this->run_();

        $this->assertSame(1, $result->datasets['students']['created']);
        $this->assertNotSame($first, (int) $this->user('ann@example.com')['user_id']);
    }

    /*
    |--------------------------------------------------------------------------
    | When a run is allowed, and what it does when it cannot start
    |--------------------------------------------------------------------------
    */

    public function testARunNeedsTheFeature(): void
    {
        db_connect()->table('feature_flag_overrides')->where('institution_id', $this->institution)->delete();
        SisFixture::dropAll($this->institution);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('feature is off');

        $this->run_();
    }

    public function testARunNeedsASavedConnection(): void
    {
        $other = SisFixture::institution('NOCONN');
        (new \App\Services\Flags\FeatureFlagAdmin())->setForInstitution($other, 'sis.sync', 'on', 'Pilot', null, $this->actor);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Save the connection settings');

        (new SisImporter())->run($other, $this->actor, true);
    }

    public function testARealRunNeedsTheConnectionEnabledButAPreviewDoesNot(): void
    {
        db_connect()->table('sis_connections')->where('institution_id', $this->institution)->update(['enabled' => 0]);
        SisFixture::dropAll($this->institution);

        $this->assertTrue($this->run_(true)->dryRun);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('not enabled');

        $this->run_();
    }

    public function testOnlyAnActiveInstitutionIsSynced(): void
    {
        db_connect()->table('institutions')->where('id', $this->institution)->update(['status' => 'read_only']);
        SisFixture::dropAll($this->institution);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('active institution');

        $this->run_();
    }

    public function testTheFirstRealRunNeedsAPreviewFirst(): void
    {
        db_connect()->table('sis_runs')->emptyTable();
        SisFixture::dropAll($this->institution);

        try {
            $this->run_();
            $this->fail('Expected an exception.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('preview', $e->getMessage());
        }

        // A connection test is not a preview.
        db_connect()->table('sis_runs')->insert(['institution_id' => $this->institution, 'direction' => 'inbound', 'trigger' => 'test', 'status' => 'succeeded', 'started_at' => '2026-10-01 08:00:00']);

        $this->expectException(InvalidArgumentException::class);
        $this->run_();
    }

    public function testAnUnknownInstitutionIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new SisImporter())->run(999999, $this->actor, true);
    }

    public function testAFileThatCannotBeReadFailsTheRunBeforeAnythingIsWrittenAndTellsTheAdministrators(): void
    {
        SisFixture::drop($this->institution, 'students', "external_id,first_name\nS1,Ann\n");
        SisFixture::drop($this->institution, 'courses', SisFixture::COURSES);

        $result = $this->run_();

        $this->assertFalse($result->ok);
        $this->assertStringContainsString('missing the column', $result->message);
        $this->assertSame(0, db_connect()->table('sis_links')->countAllResults());
        $this->assertSame(0, db_connect()->table('courses')->countAllResults());
        $this->assertSame('failed', db_connect()->table('sis_runs')->where('id', $result->runId)->get()->getRowArray()['status']);
        $this->assertSame(1, db_connect()->table('audit_logs')->where('action', 'sis.import_failed')->countAllResults());
        $this->assertSame(1, db_connect()->table('notifications')->where('type', 'sis.sync_failed')->where('user_id', $this->actor->id)->countAllResults());
    }

    public function testAFailedPreviewDoesNotNotify(): void
    {
        SisFixture::drop($this->institution, 'students', "external_id,first_name\nS1,Ann\n");

        $this->assertFalse($this->run_(true)->ok);
        $this->assertSame(0, db_connect()->table('notifications')->where('type', 'sis.sync_failed')->countAllResults());
    }

    public function testAnEmptyInboundFolderFailsTheRun(): void
    {
        $result = $this->run_();

        $this->assertFalse($result->ok);
        $this->assertStringContainsString('has not provided any', $result->message);
    }

    public function testTheListOfIssuesIsCappedButTheCountsAreNot(): void
    {
        $rows = "external_id,email,first_name,last_name\n";

        for ($i = 1; $i <= SisImporter::MAX_ISSUES + 5; $i++) {
            $rows .= "S{$i},bad{$i},A,B\n";
        }

        SisFixture::drop($this->institution, 'students', $rows);

        $result = $this->run_();
        $row    = db_connect()->table('sis_runs')->where('id', $result->runId)->get()->getRowArray();
        $detail = json_decode((string) $row['details'], true);

        $this->assertSame(SisImporter::MAX_ISSUES + 5, $result->datasets['students']['failed']);
        $this->assertCount(SisImporter::MAX_ISSUES, $detail['issues']);
        $this->assertTrue($detail['truncated']);
    }

    /*
    |--------------------------------------------------------------------------
    | The SIS owns what it supplies
    |--------------------------------------------------------------------------
    */

    public function testAPersonTheSisSuppliedCannotBeEditedByHandWhileSyncIsOn(): void
    {
        $this->dropPeopleOnly();
        $this->run_();

        $ann = (int) $this->user('ann@example.com')['user_id'];

        $this->assertTrue((new SisOwnership())->managesPerson($ann));

        try {
            (new UserAdminService())->update($ann, ['first_name' => 'Anna', 'last_name' => 'Lee', 'email' => 'ann@example.com'], $this->actor);
            $this->fail('Expected an exception.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('student information system', $e->getMessage());
        }

        $this->assertSame('Ann', db_connect()->table('user_profiles')->where('user_id', $ann)->get()->getRowArray()['first_name']);
    }

    public function testTheLockEndsWhenTheConnectionIsSwitchedOff(): void
    {
        $this->dropPeopleOnly();
        $this->run_();
        $ann = (int) $this->user('ann@example.com')['user_id'];

        db_connect()->table('sis_connections')->where('institution_id', $this->institution)->update(['enabled' => 0]);

        $this->assertFalse((new SisOwnership())->managesPerson($ann));

        (new UserAdminService())->update($ann, ['first_name' => 'Anna', 'last_name' => 'Lee', 'email' => 'ann@example.com'], $this->actor);

        $this->assertSame('Anna', db_connect()->table('user_profiles')->where('user_id', $ann)->get()->getRowArray()['first_name']);
    }

    public function testSomeoneTheSisNeverSuppliedIsNotLocked(): void
    {
        $local = PeopleFactory::person('student', 'Local', 'Person', 'local@example.com', $this->institution);

        $this->assertFalse((new SisOwnership())->managesPerson((int) $local->id));
    }

    /*
    |--------------------------------------------------------------------------
    | The scheduled command
    |--------------------------------------------------------------------------
    */

    public function testTheCommandImportsEveryEnabledInstitutionAndSkipsTheOnesThatCannotRun(): void
    {
        SisFixture::dropAll($this->institution);

        $blocked = SisFixture::institution('BLOCKED');
        SisFixture::connect($blocked, $this->actor); // no preview yet, so it is skipped

        $output = $this->command('sis:sync');

        $this->assertStringContainsString("Institution {$this->institution}: created 6", $output);
        $this->assertStringContainsString("Institution {$blocked}: skipped", $output);
        $this->assertSame('scheduled', db_connect()->table('sis_runs')->where('institution_id', $this->institution)->orderBy('id', 'desc')->get()->getRowArray()['trigger']);
    }

    public function testTheCommandCanBeLimitedToOneInstitutionAndPreviewsWithDryRun(): void
    {
        SisFixture::dropAll($this->institution);

        $output = $this->command('sis:sync --institution ' . $this->institution . ' --dry-run');

        $this->assertStringContainsString("Institution {$this->institution}: Preview", $output);
    }

    public function testTheCommandSaysSoWhenNothingIsEnabled(): void
    {
        db_connect()->table('sis_connections')->update(['enabled' => 0]);

        $this->assertStringContainsString('No institution has an enabled', $this->command('sis:sync'));
    }

    public function testAnImportedEnrolmentJoinsTheCourseChat(): void
    {
        SisFixture::dropAll($this->institution);
        $this->run_();

        $ann  = (int) $this->user('ann@example.com')['user_id'];
        $chat = db_connect()->table('conversations c')->select('c.id')
            ->join('conversation_participants p', 'p.conversation_id = c.id')
            ->where(['c.type' => 'course', 'p.user_id' => $ann, 'p.left_at' => null])->get()->getRowArray();

        $this->assertNotNull($chat);
    }

    public function testTheFirstRealImportEmailsNobodyButLaterOnesWelcomeNewPeople(): void
    {
        SisFixture::drop($this->institution, 'students', "external_id,email,first_name,last_name,student_number\nS1,ann@example.com,Ann,Lee,2026-001\n");

        $first = $this->run_();

        $this->assertSame([], $first->mail, 'the first import adds a whole school at once: nobody is emailed');
        $this->assertSame(0, db_connect()->table('mail_outbox')->countAllResults());

        SisFixture::drop($this->institution, 'students', "external_id,email,first_name,last_name,student_number\nS1,ann@example.com,Ann,Lee,2026-001\nS2,ben@example.com,Ben,Ng,2026-002\n");

        // (That a preview writes no rows is proven in CsvUploadServiceTest, where its rollback is real.)
        $second = $this->run_();

        $this->assertSame(['people' => 1, 'welcome' => 1, 'notices' => 0], $second->mail);

        $row = db_connect()->table('mail_outbox')->get()->getRowArray();
        $this->assertSame(['welcome', 'student', (string) $this->user('ben@example.com')['user_id']], [$row['kind'], $row['detail'], (string) $row['user_id']]);
        $this->assertSame(1, db_connect()->table('mail_outbox')->countAllResults());
    }

    /*
    |--------------------------------------------------------------------------
    | Home departments and email-change notices (Task 6.3)
    |--------------------------------------------------------------------------
    */

    private function instructorCsv(string $columns, string $row): void
    {
        SisFixture::drop($this->institution, 'instructors', "external_id,email,first_name,last_name{$columns}\n{$row}\n");
    }

    private function homeOf(string $email): mixed
    {
        return db_connect()->table('user_profiles')->where('user_id', $this->user($email)['user_id'])->get()->getRow('home_department_id');
    }

    private function departmentId(string $name): int
    {
        return (int) db_connect()->table('departments d')->join('colleges c', 'c.id = d.college_id')->where('c.institution_id', $this->institution)->where('d.name', $name)->get()->getRow('id');
    }

    public function testAnInstructorsHomeDepartmentIsMappedByNameOrByCode(): void
    {
        $this->instructorCsv(',home_department', 'I1,ivy@example.com,Ivy,Tan,IT');
        $this->run_();
        $this->assertSame($this->departmentId('IT'), (int) $this->homeOf('ivy@example.com'));

        db_connect()->table('user_profiles')->where('user_id', $this->user('ivy@example.com')['user_id'])->update(['home_department_id' => null]);
        $code = db_connect()->table('departments')->where('id', $this->departmentId('IT'))->get()->getRow('code');
        $this->instructorCsv(',home_department', "I1,ivy@example.com,Ivy,Tan,{$code}");
        $result = $this->run_();

        $this->assertSame($this->departmentId('IT'), (int) $this->homeOf('ivy@example.com'));
        $this->assertSame(1, $result->datasets['instructors']['updated']);
    }

    public function testAHomeDepartmentSetByAnImportIsAudited(): void
    {
        db_connect()->table('audit_logs')->emptyTable();
        $this->instructorCsv(',home_department', 'I1,ivy@example.com,Ivy,Tan,IT');
        $this->run_();

        $ivy     = (int) $this->user('ivy@example.com')['user_id'];
        $entries = static fn (): array => db_connect()->table('audit_logs')->where('action', 'profile.home_department_set')->get()->getResultArray();
        $this->assertCount(1, $entries(), 'set on the new account');
        $this->assertSame([(int) $this->actor->id, $ivy], [(int) $entries()[0]['actor_user_id'], (int) $entries()[0]['target_id']]);
        $this->assertStringContainsString((string) $this->departmentId('IT'), (string) $entries()[0]['new_values']);

        db_connect()->table('user_profiles')->where('user_id', $ivy)->update(['home_department_id' => null]);
        $this->run_();
        $this->assertCount(2, $entries(), 'set again on the existing account');

        $this->run_();
        $this->assertCount(2, $entries(), 'unchanged is not audited');
    }

    public function testAnUnknownHomeDepartmentIsReportedAndIgnored(): void
    {
        $this->instructorCsv(',home_department', 'I1,ivy@example.com,Ivy,Tan,Basket Weaving');
        $result = $this->run_();

        $this->assertNull($this->homeOf('ivy@example.com'));
        $this->assertSame(1, $result->datasets['instructors']['created']);
        $this->assertSame(0, $result->datasets['instructors']['failed']);
        $this->assertStringContainsString('Basket Weaving', $result->issues[0]['reason']);
    }

    public function testWithoutTheColumnOrWithAnEmptyCellTheHomeDepartmentIsUntouched(): void
    {
        $this->instructorCsv(',home_department', 'I1,ivy@example.com,Ivy,Tan,IT');
        $this->run_();
        $before = $this->homeOf('ivy@example.com');
        $this->assertNotNull($before);

        $this->instructorCsv('', 'I1,ivy@example.com,Ivy,Tan');
        $this->assertSame(1, $this->run_()->datasets['instructors']['skipped']);
        $this->instructorCsv(',home_department', 'I1,ivy@example.com,Ivy,Tan,');
        $this->assertSame(1, $this->run_()->datasets['instructors']['skipped']);

        $this->assertEquals($before, $this->homeOf('ivy@example.com'));
    }

    public function testAnEmailChangeTellsTheOldAddressAndIsAudited(): void
    {
        SisFixture::dropAll($this->institution);
        $this->run_();
        $mailer = FakeEmail::install();
        db_connect()->table('audit_logs')->emptyTable();
        db_connect()->table('mail_outbox')->emptyTable();

        SisFixture::drop($this->institution, 'students', "external_id,email,first_name,last_name\nS1,anna.lee@example.com,Ann,Lee\nS2,ben.ng@example.com,Ben,Ng\n");
        $this->run_();

        // Queued, never sent inline: one row per change, the old address kept in the detail.
        $this->assertSame([], $mailer->sent);
        $rows = db_connect()->table('mail_outbox')->where('kind', 'email_changed')->get()->getResultArray();
        $this->assertCount(2, $rows);
        $this->assertContains('ann@example.com', array_column($rows, 'detail'));

        // The job then mails the OLD address.
        (new \App\Services\Notifications\MailOutbox())->sendDue($this->now->modify('+1 hour'));
        $to = array_column($mailer->sent, 'to');
        $this->assertContains('ann@example.com', $to);
        $this->assertContains('ben@example.com', $to);
        $this->assertStringContainsString('was changed to anna.lee@example.com by your school', $mailer->sent[array_search('ann@example.com', $to, true)]['message']);
        $entry = db_connect()->table('audit_logs')->where('action', 'profile.email_changed_by_import')->get()->getResultArray();
        $this->assertCount(2, $entry);
        $this->assertSame((int) $this->actor->id, (int) $entry[0]['actor_user_id']);
    }

    public function testAnImportedEmailChangeCancelsAPendingEmailChange(): void
    {
        SisFixture::dropAll($this->institution);
        $this->run_();
        $mailer = FakeEmail::install();
        $ann    = (int) $this->user('ann@example.com')['user_id'];
        $db = db_connect();
        $db->table('profile_correction_requests')->insert(['user_id' => $ann, 'field' => 'email', 'new_value' => 'ann.mine@example.com', 'status' => 'approved', 'routed_to' => 'institution']);
        $request = (int) $db->insertID();
        (new \App\Services\Profiles\EmailChangeService())->start($ann, 'ann.mine@example.com', $request);
        $mail = array_values(array_filter($mailer->sent, static fn (array $m): bool => $m['to'] === 'ann.mine@example.com'));
        $this->assertSame(1, preg_match('#email-change/([0-9a-f]{64})#', $mail[0]['message'], $m));

        SisFixture::drop($this->institution, 'students', "external_id,email,first_name,last_name\nS1,anna.lee@example.com,Ann,Lee\n");
        $this->run_();

        $this->assertFalse((new \App\Services\Profiles\EmailChangeService())->confirm($m[1], null), 'the older link is refused');
        $this->assertNotNull($this->user('anna.lee@example.com'));
        $this->assertSame('expired', $db->table('profile_correction_requests')->where('id', $request)->get()->getRow('status'));
    }

    public function testWithEmailsOffAnEmailChangeIsStillQueued(): void
    {
        SisFixture::dropAll($this->institution);
        $this->run_();
        db_connect()->table('mail_outbox')->emptyTable();

        SisFixture::drop($this->institution, 'students', "external_id,email,first_name,last_name\nS1,anna.lee@example.com,Ann,Lee\n");
        (new SisImporter(null, null, false))->run($this->institution, $this->actor, false, SisRunLog::MANUAL, $this->now);

        $this->assertSame(['ann@example.com'], array_column(db_connect()->table('mail_outbox')->get()->getResultArray(), 'detail'), 'D26: the old address is always told');
    }

    public function testAPreviewOrAnUnchangedEmailSendsNothing(): void
    {
        SisFixture::dropAll($this->institution);
        $this->run_();
        $mailer = FakeEmail::install();

        $this->run_();
        SisFixture::drop($this->institution, 'students', "external_id,email,first_name,last_name\nS1,anna.lee@example.com,Ann,Lee\n");
        $this->run_(true);

        $this->assertSame([], $mailer->sent); // (the preview's audit row is rolled back by the run itself, which this isolated test cannot show)
    }
}
