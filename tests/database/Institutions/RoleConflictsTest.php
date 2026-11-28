<?php

declare(strict_types=1);

use App\Services\Institutions\ChairAssignmentService;
use App\Services\Institutions\DeanAssignmentService;
use App\Services\Institutions\EnrolmentService;
use App\Services\Institutions\OfferingService;
use App\Services\Institutions\RoleConflicts;
use App\Services\Institutions\StructureException;
use CodeIgniter\Config\Services;
use CodeIgniter\Shield\Entities\User;
use Tests\Support\CourseFactory;
use Tests\Support\DatabaseTestCase;
use Tests\Support\DeanFactory;
use Tests\Support\PeopleFactory;

/**
 * D17-D19: never enrolled in and teaching the same section, never enrolled in a section you
 * oversee, never made chairperson or dean over sections you are enrolled in now; existing
 * pairs are listed and left alone.
 *
 * @internal
 */
final class RoleConflictsTest extends DatabaseTestCase
{
    protected bool $isolateTests = true;

    private int $institution;

    private int $college;

    private int $department;

    private int $program;

    private int $term;

    private int $section;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Services::resetSingle('auditLogger');

        $c                 = DeanFactory::college('RC');
        $this->institution = $c['institution'];
        $this->college     = $c['college'];
        $this->department  = DeanFactory::department($this->college, 'RC');
        $this->program     = DeanFactory::program($this->department, 'RC');
        $this->term        = DeanFactory::term($this->institution, 'Now', date('Y-m-d', strtotime('-10 days')));
        $this->section     = DeanFactory::offering($this->program, $this->term, 'RC101');
        $this->admin       = PeopleFactory::person('institutional_admin', 'Ada', 'Admin', null, $this->institution);
    }

    private function person(string $role, string $first = 'Pat'): User
    {
        return PeopleFactory::person($role, $first, 'Person', strtolower($first) . '@rc.example', $this->institution);
    }

    private function refusal(callable $do): string
    {
        try {
            $do();
        } catch (StructureException $e) {
            return $e->getMessage();
        }

        $this->fail('Expected a refusal.');
    }

    public function testATeacherOfTheSectionCannotBeEnrolledInIt(): void
    {
        $pat = $this->person('student');
        db_connect()->table('auth_groups_users')->insert(['user_id' => $pat->id, 'group' => 'instructor', 'created_at' => date('Y-m-d H:i:s')]);
        CourseFactory::assignInstructor($this->section, $pat);

        $this->assertSame('is already teaching this section', (new RoleConflicts())->enrolBlockedReason((int) $pat->id, $this->section));

        $message = $this->refusal(fn () => (new EnrolmentService())->add($this->institution, $this->section, 'pat@rc.example', true, $this->admin));

        $this->assertStringContainsString('is already teaching this section', $message);
        $this->assertSame(0, db_connect()->table('enrollments')->countAllResults());
    }

    public function testAChairOrDeanCannotBeEnrolledInTheirOwnSection(): void
    {
        $chair = DeanFactory::chair($this->department, 'Cho');
        $dean  = DeanFactory::dean($this->institution, $this->college, 'Dee');

        $this->assertNotNull((new RoleConflicts())->enrolBlockedReason((int) $chair->id, $this->section));
        $this->assertNotNull((new RoleConflicts())->enrolBlockedReason((int) $dean->id, $this->section));
        $this->assertNull((new RoleConflicts())->enrolBlockedReason((int) $this->person('student')->id, $this->section));
    }

    public function testAStudentOfTheSectionCannotBeMadeItsInstructor(): void
    {
        $pat = $this->person('instructor');
        CourseFactory::enroll($this->section, $pat);

        $this->assertSame('is enrolled in this section', (new RoleConflicts())->assignInstructorBlockedReason((int) $pat->id, $this->section));

        $message = $this->refusal(fn () => (new OfferingService())->assignInstructor($this->institution, $this->section, (int) $pat->id, $this->admin));

        $this->assertStringContainsString('is enrolled in this section', $message);
        $this->assertSame(0, db_connect()->table('instructor_assignments')->countAllResults());
    }

    public function testAChairpersonEnrolledInTwoCurrentSectionsCannotBeAssigned(): void
    {
        $pat = $this->person('chairperson');
        CourseFactory::enroll($this->section, $pat);
        CourseFactory::enroll(DeanFactory::offering($this->program, $this->term, 'RC102'), $pat);

        $this->assertSame('is enrolled in 2 current sections of this department', (new RoleConflicts())->assignChairBlockedReason((int) $pat->id, $this->department));

        $message = $this->refusal(fn () => (new ChairAssignmentService())->assign($this->institution, $this->department, (int) $pat->id, $this->admin));

        $this->assertStringContainsString('is enrolled in 2 current sections of this department', $message);
    }

    public function testADeanEnrolledInCurrentSectionsCannotBeAssigned(): void
    {
        $pat = $this->person('dean');
        CourseFactory::enroll($this->section, $pat);
        CourseFactory::enroll(DeanFactory::offering($this->program, $this->term, 'RC102'), $pat);

        $this->assertSame('is enrolled in 2 current sections of this college', (new RoleConflicts())->assignDeanBlockedReason((int) $pat->id, $this->college));

        $message = $this->refusal(fn () => (new DeanAssignmentService())->assign($this->institution, $this->college, (int) $pat->id, $this->admin));

        $this->assertStringContainsString('is enrolled in 2 current sections of this college', $message);
    }

    public function testCurrentTermOnlyForAssignment(): void
    {
        $past = DeanFactory::term($this->institution, 'Old', date('Y-m-d', strtotime('-400 days')));
        $pat  = $this->person('chairperson');
        CourseFactory::enroll(DeanFactory::offering($this->program, $past, 'RC090'), $pat);

        $this->assertNull((new RoleConflicts())->assignChairBlockedReason((int) $pat->id, $this->department));
        $this->assertNull((new RoleConflicts())->assignDeanBlockedReason((int) $pat->id, $this->college));

        CourseFactory::enroll($this->section, $pat);

        $this->assertSame('is enrolled in 1 current section of this department', (new RoleConflicts())->assignChairBlockedReason((int) $pat->id, $this->department));
    }

    public function testExistingPairsListedNotChanged(): void
    {
        $pat = $this->person('student');
        CourseFactory::assignInstructor($this->section, $pat);
        CourseFactory::enroll($this->section, $pat);
        $chair = DeanFactory::chair($this->department, 'Cho');
        CourseFactory::enroll($this->section, $chair);

        $snapshot = static fn (): array => [
            db_connect()->table('enrollments')->get()->getResultArray(),
            db_connect()->table('instructor_assignments')->get()->getResultArray(),
            db_connect()->table('chairperson_assignments')->get()->getResultArray(),
        ];
        $before = $snapshot();

        $rows = (new RoleConflicts())->existingConflicts($this->institution);

        $this->assertSame(
            ['Cho Chair' => 'Enrolled in a section of the department they chair', 'Pat Person' => 'Enrolled in and teaching this section'],
            array_column($rows, 'conflict', 'name'),
        );
        $this->assertSame($before, $snapshot());
        $this->assertSame([], (new RoleConflicts())->existingConflicts($this->institution + 999));
    }
}
