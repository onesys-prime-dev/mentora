<?php

declare(strict_types=1);

use App\Services\Admin\PermissionMatrix;
use App\Services\Courses\Grades\GradeOverrideRequestService;
use App\Services\Courses\Grades\OverrideRequestChain;
use CodeIgniter\Config\Services;
use CodeIgniter\Shield\Entities\User;
use CodeIgniter\Shield\Models\UserModel;
use Tests\Support\CourseFactory;
use Tests\Support\DeanFactory;
use Tests\Support\GradeFactory;
use Tests\Support\PeopleFactory;
use Tests\Support\RouteTestCase;

/**
 * One Approvals page (D27) and one Sign-off page: a tab per deciding role (Department = the chairperson's
 * endorsements, College = the dean's decisions, Institution = the administrator's), each read as that role and
 * asking that role's permission. A row the viewer raised shows "You raised this", its dialog says what is recorded
 * and names the action; the forms post to the action of the tab's role. The old pages send their links here.
 *
 * @internal
 */
final class CombinedApprovalsTest extends RouteTestCase
{
    private int $institution;
    private int $college;
    private int $department;
    private int $program;
    private int $term;
    private int $offering;
    private User $teacher;
    private User $chair;
    private User $dean;
    private User $student;
    private GradeOverrideRequestService $service;

    protected function setUp(): void
    {
        parent::setUp();

        Services::resetSingle('auditLogger');
        Services::resetSingle('renderer');
        PermissionMatrix::flush();

        $home              = DeanFactory::college('CAP');
        $this->institution = $home['institution'];
        $this->college     = $home['college'];
        $this->department  = DeanFactory::department($this->college, 'CAP');
        $this->program     = DeanFactory::program($this->department, 'CAP');
        $this->term        = DeanFactory::term($this->institution);
        $this->offering    = $this->section($this->program, 'IT101');

        $this->teacher = PeopleFactory::person('instructor', 'Tess', 'Teacher', null, $this->institution);
        $this->chair   = DeanFactory::chair($this->department, 'Maria');
        $this->dean    = DeanFactory::dean($this->institution, $this->college);
        $this->student = PeopleFactory::person('student', 'Ann', 'Lee', null, $this->institution);

        CourseFactory::assignInstructor($this->offering, $this->teacher);
        $this->enrol($this->offering, $this->student);

        $this->service = new GradeOverrideRequestService();
    }

    protected function tearDown(): void
    {
        PermissionMatrix::flush();

        parent::tearDown();
    }

    private function section(int $program, string $code): int
    {
        return DeanFactory::offering($program, $this->term, $code, 'A', 'active', "Course {$code}");
    }

    private function enrol(int $offering, User $student): void
    {
        CourseFactory::enroll($offering, $student);
        db_connect()->table('gradebook_records')->insert([
            'course_offering_id' => $offering, 'student_id' => $student->id, 'grading_scheme_id' => GradeFactory::scheme($offering),
            'calculated_percentage' => 88.0, 'is_override' => 0,
        ]);
    }

    private function also(User $user, string $role): User
    {
        $user->addGroup($role);

        return model(UserModel::class)->findById($user->id);
    }

    private function ask(User $by, int $offering, ?User $student = null): int
    {
        $result = $this->service->request($by, $offering, (int) ($student ?? $this->student)->id, 92.0, 'Late quiz excused.', 'instructor');
        $this->assertTrue($result['success'], $result['message'] ?? '');

        return (int) $result['request']['id'];
    }

    private function statusOf(int $id): string
    {
        return (string) db_connect()->table('grade_override_requests')->where('id', $id)->get()->getRow('status');
    }

    private function open(User $user, string $uri): string
    {
        $this->loggedInAs($user);
        $response = $this->call('GET', $uri)->response();
        $this->assertSame(200, $response->getStatusCode(), $uri);

        return html_entity_decode((string) $response->getBody(), ENT_QUOTES);
    }

    private function clear(string $role, string $permission): void
    {
        db_connect()->table('role_permissions')->insert(['institution_id' => $this->institution, 'role' => $role, 'permission' => $permission, 'granted' => 0]);
        PermissionMatrix::flush();
    }

    private function refused(User $user, string $verb, string $uri): bool
    {
        $this->loggedInAs(model(UserModel::class)->findById($user->id));
        $this->withSession();

        $this->step($verb, $uri);
        $refused = session('error') === lang('Auth.notEnoughPrivilege');

        auth()->logout();
        $this->withSession([]);

        return $refused;
    }

    private function link(User $parent, User $child): void
    {
        db_connect()->table('parent_student_links')->insert(['institution_id' => $this->institution, 'parent_user_id' => $parent->id, 'student_user_id' => $child->id, 'created_at' => date('Y-m-d H:i:s')]);
    }

    private function finalized(int $offering): void
    {
        db_connect()->table('grade_finalizations')->insert([
            'course_offering_id' => $offering, 'finalized_by' => $this->teacher->id, 'finalized_at' => date('Y-m-d H:i:s'), 'students' => 1, 'open_marker' => 1,
        ]);
    }

    public function testSelfRaisedRowShowsBannerAndActionName(): void
    {
        // The chairperson teaches the section and asked: it waits at their own step (D32).
        $chair = $this->also($this->chair, 'instructor');
        CourseFactory::assignInstructor($this->offering, $chair);
        $id = $this->ask($chair, $this->offering);

        $html = $this->open($chair, 'approvals?tab=department');

        $this->assertStringContainsString('You raised this', $html);
        $this->assertStringContainsString('You raised this request. Endorsing it is recorded as self-reviewed and shown to the dean.', $html);
        $this->assertStringContainsString('Endorse as self-reviewed', $html);
        $this->assertStringContainsString(site_url("chairperson/override-requests/{$id}/endorse"), $html);

        // The dean's own request, at the dean's step.
        $dean = $this->also($this->dean, 'instructor');
        CourseFactory::assignInstructor($this->offering, $dean);
        $this->enrol($this->offering, $other = PeopleFactory::person('student', 'Bea', 'Cruz', null, $this->institution));
        $theirs = $this->ask($dean, $this->offering, $other);
        $this->assertTrue($this->service->endorse($this->chair, $theirs, '')['success']);

        $html = $this->open($dean, 'approvals?tab=college');

        $this->assertStringContainsString('You raised this request. Approving it is the final step; it is recorded as self-reviewed in the audit log.', $html);
        $this->assertStringNotContainsString('Approved. This is the final step', $html, 'the banner shows before the decision, so it must not say it is approved');
        $this->assertStringNotContainsString('Approving it is recorded as self-reviewed and shown to the institutional administrator.', $html);
        $this->assertStringContainsString('Approve as self-reviewed', $html);
        $this->assertStringContainsString(site_url("dean/approvals/{$theirs}/approve"), $html);
    }

    public function testTheFinalStepSaysOnlyThatItIsRecorded(): void
    {
        // A college with no dean: requests go to the institution's administrator (who raised it here).
        $bare     = DeanFactory::college('CAQ', $this->institution);
        $offering = $this->section(DeanFactory::program(DeanFactory::department($bare['college'], 'CAQ'), 'CAQ'), 'IT201');
        $admin    = $this->also(PeopleFactory::person('institutional_admin', 'Ada', 'Admin', null, $this->institution), 'instructor');
        CourseFactory::assignInstructor($offering, $admin);
        $this->enrol($offering, $other = PeopleFactory::person('student', 'Cy', 'Uy', null, $this->institution));
        $id = $this->ask($admin, $offering, $other);
        $this->assertSame(OverrideRequestChain::AWAITING_INSTITUTION, $this->statusOf($id));

        $html = $this->open($admin, 'approvals?tab=institution');

        $this->assertStringContainsString('You raised this request. Approving it is recorded as self-reviewed.', $html);
        $this->assertStringNotContainsString('shown to the', $html);
        $this->assertStringContainsString('Approve as self-reviewed', $html);
        $this->assertStringContainsString(site_url("institution/approvals/{$id}/approve"), $html);
    }

    public function testWithNoDeanTheChairBannerNamesTheAdministrator(): void
    {
        $bare       = DeanFactory::college('CAR', $this->institution);
        $department = DeanFactory::department($bare['college'], 'CAR');
        $offering   = $this->section(DeanFactory::program($department, 'CAR'), 'IT301');
        $chair      = $this->also(DeanFactory::chair($department, 'Nina'), 'instructor');
        CourseFactory::assignInstructor($offering, $chair);
        $this->enrol($offering, $other = PeopleFactory::person('student', 'Di', 'Go', null, $this->institution));
        $this->ask($chair, $offering, $other);

        $html = $this->open($chair, 'approvals?tab=department');

        $this->assertStringContainsString('You raised this request. Endorsing it is recorded as self-reviewed and shown to the institutional administrator.', $html);
        $this->assertStringNotContainsString('shown to the dean', $html);
    }

    public function testChairEndorsesFromDepartmentTab(): void
    {
        $id   = $this->ask($this->teacher, $this->offering);
        $html = $this->open($this->chair, 'approvals');

        $this->assertStringContainsString('Ann Lee', $html);
        $this->assertStringContainsString(site_url("chairperson/override-requests/{$id}/endorse"), $html);
        $this->assertStringNotContainsString('You raised this', $html);
        $this->assertStringNotContainsString('data-tabs', $html, 'one block: no tabs');

        $this->loggedInAs($this->chair);
        $result = $this->call('POST', "chairperson/override-requests/{$id}/endorse", ['comment' => 'Fine.']);

        $result->assertRedirectTo(site_url('approvals') . '?tab=department');
        $this->assertSame(OverrideRequestChain::AWAITING_DEAN, $this->statusOf($id));

        // The dialog's JSON answer sends the browser back to the same tab, keeping the list it was on.
        $this->enrol($this->offering, $bea = PeopleFactory::person('student', 'Bea', 'Cruz', null, $this->institution));
        $again = $this->ask($this->teacher, $this->offering, $bea);
        $json  = $this->withHeaders(['Accept' => 'application/json', 'Referer' => site_url('approvals') . '?tab=department&view=all'])
            ->call('POST', "chairperson/override-requests/{$again}/send-back", ['comment' => 'Say why.']);

        $this->assertSame(site_url('approvals') . '?tab=department&view=all', json_decode((string) $json->getJSON(), true)['redirect']);
    }

    public function testDeanDecisionsReturnToTheCollegeTabWithItsFilters(): void
    {
        $id = $this->ask($this->teacher, $this->offering);
        $this->service->endorse($this->chair, $id, '');

        $this->loggedInAs($this->dean);
        $result = $this->withHeaders(['Referer' => site_url('approvals') . '?tab=college&q=Ann'])->call('POST', "dean/approvals/{$id}/approve", ['comment' => '']);

        $result->assertRedirectTo(site_url('approvals') . '?tab=college&q=Ann');
        $this->assertSame(OverrideRequestChain::APPROVED, $this->statusOf($id));
    }

    public function testStoredChildBadgeAndLiveNote(): void
    {
        // Asked while the instructor was the student's parent: stored on the request.
        $this->link($this->teacher, $this->student);
        $stored = $this->ask($this->teacher, $this->offering);

        // A second student, linked only after the request was raised: the live note.
        $bea = PeopleFactory::person('student', 'Bea', 'Cruz', null, $this->institution);
        $this->enrol($this->offering, $bea);
        $later = $this->ask($this->teacher, $this->offering, $bea);
        $this->link($this->teacher, $bea);

        $html = $this->open($this->chair, 'approvals?tab=department');

        $this->assertSame(1, (int) db_connect()->table('grade_override_requests')->where('id', $stored)->get()->getRow('requester_is_parent'));
        $this->assertSame(0, (int) db_connect()->table('grade_override_requests')->where('id', $later)->get()->getRow('requester_is_parent'));
        $this->assertStringContainsString("Instructor's child (at grading)", $html);
        $this->assertStringContainsString("Instructor is this student's parent", $html);
        $this->assertSame(2, substr_count($html, 'data-flag="child"'), 'only the stored one carries the badge, in its row and its dialog');
        $this->assertSame(2, substr_count($html, 'data-flag="child-now"'), 'only the late link carries the live note, in its row and its dialog');
    }

    public function testChairAndDeanSeeBothTabsEachPostingToItsOwnRole(): void
    {
        $person = $this->also($this->chair, 'dean');
        db_connect()->table('dean_assignments')->where('dean_user_id', $this->dean->id)->update(['status' => 'ended', 'active_marker' => null]);
        db_connect()->table('dean_assignments')->insert(['college_id' => $this->college, 'dean_user_id' => $person->id, 'status' => 'active', 'active_marker' => 1, 'assigned_at' => date('Y-m-d H:i:s')]);

        $atChair = $this->ask($this->teacher, $this->offering);
        $this->enrol($this->offering, $bea = PeopleFactory::person('student', 'Bea', 'Cruz', null, $this->institution));
        $atDean = $this->ask($this->teacher, $this->offering, $bea);
        $this->service->endorse($person, $atDean, '');

        $college = $this->open($person, 'approvals?tab=college');
        $this->assertStringContainsString('data-tabs', $college);
        $this->assertStringContainsString(site_url('approvals?tab=department'), $college);
        $this->assertStringContainsString(site_url("dean/approvals/{$atDean}/approve"), $college);
        $this->assertStringNotContainsString('chairperson/override-requests/', $college);

        $department = $this->open($person, 'approvals?tab=department');
        $this->assertStringContainsString(site_url("chairperson/override-requests/{$atChair}/endorse"), $department);
        $this->assertStringNotContainsString('dean/approvals/', $department);
    }

    public function testEachTabAsksItsOwnRolesPermission(): void
    {
        $id = $this->ask($this->teacher, $this->offering);

        $this->clear('chairperson', 'courses.view');
        $html = $this->open(model(UserModel::class)->findById($this->chair->id), 'approvals?tab=department');
        $this->assertStringNotContainsString(site_url("chairperson/override-requests/{$id}/endorse"), $html);
        $this->assertStringContainsString('Nothing to decide here', $html);

        $this->clear('dean', 'grades.approve');
        $html = $this->open(model(UserModel::class)->findById($this->dean->id), 'approvals?tab=college');
        $this->assertStringNotContainsString('dean/approvals/', $html);

        $this->clear('dean', 'grades.signoff');
        $html = $this->open(model(UserModel::class)->findById($this->dean->id), 'signoff?tab=college');
        $this->assertStringNotContainsString('dean/signoff/', $html);
    }

    public function testTheChairPagesNowAskForThePermission(): void
    {
        $id = $this->ask($this->teacher, $this->offering);

        $this->assertFalse($this->refused($this->chair, 'GET', 'chairperson/override-requests'), 'allowed with it');

        $this->clear('chairperson', 'courses.view');

        $this->assertTrue($this->refused($this->chair, 'GET', 'chairperson/override-requests'));
        $this->assertTrue($this->refused($this->chair, 'POST', "chairperson/override-requests/{$id}/endorse"));
        $this->assertTrue($this->refused($this->chair, 'POST', "chairperson/override-requests/{$id}/send-back"));
        $this->assertSame(OverrideRequestChain::AWAITING_CHAIR, $this->statusOf($id));
    }

    public function testTheInstitutionPagesAskTheAdministratorRole(): void
    {
        // A dean who is also an administrator: the dean's grades.approve must not open the administrator's pages.
        $person = $this->also($this->dean, 'institutional_admin');

        foreach (['institution/approvals', 'institution/signoff'] as $uri) {
            $this->assertFalse($this->refused($person, 'GET', $uri), "{$uri} allowed with it");
        }

        $this->clear('institutional_admin', 'grades.approve');
        $this->clear('institutional_admin', 'grades.signoff');

        $this->assertTrue($this->refused($person, 'GET', 'institution/approvals'));
        $this->assertTrue($this->refused($person, 'POST', 'institution/approvals/1/approve'));
        $this->assertTrue($this->refused($person, 'POST', 'institution/approvals/1/reject'));
        $this->assertTrue($this->refused($person, 'GET', 'institution/signoff'));
        $this->assertTrue($this->refused($person, 'POST', 'institution/signoff/1'));
        $this->assertTrue($this->refused($person, 'POST', 'institution/signoff/1/reopen'));
        $this->assertTrue($this->refused($person, 'POST', "institution/signoff/program/{$this->program}/{$this->term}"));
    }

    /** @return iterable<string, array{string, string, string}> */
    public static function provideMovedPages(): iterable
    {
        yield 'dean approvals'        => ['dean', 'dean/approvals?view=decided&q=Ann', 'approvals?tab=college&view=decided&q=Ann'];
        yield 'chair requests'        => ['chairperson', 'chairperson/override-requests?view=all', 'approvals?tab=department&view=all'];
        yield 'institution approvals' => ['institutional_admin', 'institution/approvals?program=4', 'approvals?tab=institution&program=4'];
        yield 'dean sign-off'         => ['dean', 'dean/signoff?term=7', 'signoff?tab=college&term=7'];
        yield 'institution sign-off'  => ['institutional_admin', 'institution/signoff?term=7', 'signoff?tab=institution&term=7'];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('provideMovedPages')]
    public function testTheOldPagesMoveToTheirTab(string $role, string $from, string $to): void
    {
        $user = match ($role) {
            'dean'        => $this->dean,
            'chairperson' => $this->chair,
            default       => PeopleFactory::person('institutional_admin', 'Ada', 'Admin', null, $this->institution),
        };

        $this->loggedInAs($user);
        $response = $this->call('GET', $from)->response();

        $this->assertSame(301, $response->getStatusCode());
        $this->assertSame(site_url($to), $response->getHeaderLine('Location'));
    }

    public function testSignOffOwnSectionButtonName(): void
    {
        $dean = $this->also($this->dean, 'instructor');
        $own  = $this->section($this->program, 'IT150');
        CourseFactory::assignInstructor($own, $dean);
        $this->enrol($own, PeopleFactory::person('student', 'Ed', 'Ko', null, $this->institution));
        $this->finalized($own);

        $other = $this->section($this->program, 'IT160');
        CourseFactory::assignInstructor($other, $this->teacher);
        $this->finalized($other);

        $html = $this->open($dean, 'signoff?tab=college');

        $this->assertStringContainsString('You teach this section', $html);
        $this->assertSame(2, substr_count($html, '>Sign off as self-reviewed<'), 'the own section only: its button and its dialog');
        $this->assertStringContainsString('You teach this section. Signing it off is recorded as self-reviewed.', $html);
        $this->assertStringContainsString(site_url("dean/signoff/{$own}"), $html);

        // Signing off returns to the tab, keeping the term.
        $this->loggedInAs($dean);
        $_SESSION['reauth'] = ['user' => $dean->id, 'at' => time()];
        $this->withSession();
        $result = $this->call('POST', "dean/signoff/program/{$this->program}/{$this->term}");

        $this->assertStringStartsWith(site_url('signoff') . '?tab=college', $result->response()->getHeaderLine('Location'));
        $this->assertStringContainsString('term=' . $this->term, $result->response()->getHeaderLine('Location'));
    }

    public function testTheNextLevelSeesASelfReviewedEndorsement(): void
    {
        // The chairperson raised it and endorsed it themselves: the dean sees that on the row and in the dialog (D27).
        $chair = $this->also($this->chair, 'instructor');
        CourseFactory::assignInstructor($this->offering, $chair);
        $id = $this->ask($chair, $this->offering);
        $this->assertTrue($this->service->endorse($chair, $id, '')['success']);

        $html = $this->open($this->dean, 'approvals?tab=college');

        $this->assertStringContainsString('data-flag="self-reviewed"', $html, 'the row says so');
        $this->assertStringContainsString('Maria Chair raised this request and endorsed it as self-reviewed.', $html);
        $this->assertStringNotContainsString('You raised this', $html, 'the dean did not raise it');
    }

    public function testADecidedRowNamesTheStepOfEachSelfReview(): void
    {
        // Both steps self-reviewed: each badge names its step, so two never read the same (one rule: by step).
        $chair = $this->also($this->chair, 'instructor');
        CourseFactory::assignInstructor($this->offering, $chair);
        $id = $this->ask($chair, $this->offering);
        $this->assertTrue($this->service->endorse($chair, $id, '')['success']);
        $this->assertTrue($this->service->approve($this->dean, $id, '')['success']);
        db_connect()->table('grade_override_requests')->where('id', $id)->update(['decided_self' => 1]); // as if the dean had raised it

        $html = $this->open($this->dean, 'approvals?tab=college&view=decided');

        $this->assertMatchesRegularExpression('/>\s*Endorsement self-reviewed\s*</', $html);
        $this->assertMatchesRegularExpression('/>\s*Decision self-reviewed\s*</', $html);
        $this->assertDoesNotMatchRegularExpression('/>\s*Self-reviewed\s*</', $html);
    }

    public function testTheInstitutionSeesASelfReviewedEndorsement(): void
    {
        // No dean: a chairperson's own endorsed request goes on to the administrator, who sees the same banner.
        $bare       = DeanFactory::college('CAS', $this->institution);
        $department = DeanFactory::department($bare['college'], 'CAS');
        $offering   = $this->section(DeanFactory::program($department, 'CAS'), 'IT401');
        $chair      = $this->also(DeanFactory::chair($department, 'Nina'), 'instructor');
        CourseFactory::assignInstructor($offering, $chair);
        $this->enrol($offering, $other = PeopleFactory::person('student', 'Eli', 'Ong', null, $this->institution));
        $id = $this->ask($chair, $offering, $other);
        $this->assertTrue($this->service->endorse($chair, $id, '')['success']);
        $this->assertSame(OverrideRequestChain::AWAITING_INSTITUTION, $this->statusOf($id));

        $html = $this->open(PeopleFactory::person('institutional_admin', 'Ada', 'Admin', null, $this->institution), 'approvals?tab=institution');

        $this->assertStringContainsString('data-flag="self-reviewed"', $html);
        $this->assertStringContainsString('Nina Chair raised this request and endorsed it as self-reviewed.', $html);
    }

    public function testTheDialogSaysYouRequestedIt(): void
    {
        $dean = $this->also($this->dean, 'instructor');
        CourseFactory::assignInstructor($this->offering, $dean);
        $id = $this->ask($dean, $this->offering);
        $this->service->endorse($this->chair, $id, '');

        $html = $this->open($dean, 'approvals?tab=college');

        $this->assertStringContainsString('Requested by</dt><dd>You (', $html);
    }

    public function testBulkSignOffNamesTheSelfReview(): void
    {
        $dean = $this->also($this->dean, 'instructor');
        $own  = $this->section($this->program, 'IT150');
        CourseFactory::assignInstructor($own, $dean);
        $this->finalized($own);
        $other = $this->section($this->program, 'IT160');
        CourseFactory::assignInstructor($other, $this->teacher);
        $this->finalized($other);

        $html = $this->open($dean, 'signoff?tab=college');

        $this->assertStringContainsString('You teach 1 of these sections. Signing them off is recorded as self-reviewed.', $html);
        $this->assertStringContainsString('>Sign off 2 as self-reviewed<', $html);
    }

    public function testASelfReviewedSignOffShowsLater(): void
    {
        $dean = $this->also($this->dean, 'instructor');
        $own  = $this->section($this->program, 'IT170');
        CourseFactory::assignInstructor($own, $dean);
        $this->finalized($own);
        $this->assertTrue((new \App\Services\Courses\Grades\GradeSignoffService())->signOff($dean, $own, 'dean')['success']);

        $other = $this->section($this->program, 'IT180');
        CourseFactory::assignInstructor($other, $this->teacher);
        $this->finalized($other);
        $this->assertTrue((new \App\Services\Courses\Grades\GradeSignoffService())->signOff($dean, $other, 'dean')['success']);

        $html = $this->open($this->dean, 'signoff?tab=college');

        $this->assertSame(1, substr_count($html, 'data-flag="signed-self"'), 'only the self-reviewed sign-off');
    }

    public function testADeanWithNoCollegeSeesTheBlockedState(): void
    {
        $dean = PeopleFactory::person('dean', 'Ned', 'Nobody', null, $this->institution);

        foreach (['approvals', 'signoff'] as $page) {
            $this->assertStringContainsString('You are not assigned to a college yet', $this->open($dean, $page));
        }
    }
}
