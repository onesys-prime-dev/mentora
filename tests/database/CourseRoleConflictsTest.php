<?php

declare(strict_types=1);

use App\Services\Courses\CourseRoleConflicts;
use App\Services\Institutions\RoleConflicts;
use CodeIgniter\Shield\Entities\User;
use Tests\Support\CourseFactory;
use Tests\Support\DatabaseTestCase;
use Tests\Support\DeanFactory;
use Tests\Support\PeopleFactory;

/**
 * Nobody is both a student and staff of one course (audit decisions 9.2–9.5, D7, D10).
 *
 * @internal
 */
final class CourseRoleConflictsTest extends DatabaseTestCase
{
    protected bool $isolateTests = true;

    private int $institution;

    private int $college;

    private int $department;

    private int $term;

    private int $laterTerm;

    private int $offering;

    private CourseRoleConflicts $conflicts;

    protected function setUp(): void
    {
        parent::setUp();

        $home              = DeanFactory::college('CF');
        $this->institution = $home['institution'];
        $this->college  = $home['college'];
        $this->department         = DeanFactory::department($this->college, 'CF');
        $this->term        = DeanFactory::term($this->institution, 'First', '2026-08-01');
        $this->laterTerm   = DeanFactory::term($this->institution, 'Second', '2027-01-10');
        $this->offering    = DeanFactory::offering(DeanFactory::program($this->department, 'CF'), $this->term, 'IT110');
        $this->conflicts   = new CourseRoleConflicts();
    }

    private function person(string $role = 'student'): User
    {
        return PeopleFactory::person($role, 'Pat', 'Person', null, $this->institution);
    }

    /** Another section of the same course, in the given term. */
    private function section(int $term, string $code = 'B'): int
    {
        $course = (int) db_connect()->table('course_offerings')->where('id', $this->offering)->get()->getRow('course_id');
        db_connect()->table('course_offerings')->insert(['course_id' => $course, 'term_id' => $term, 'section_code' => $code, 'status' => 'active']);

        return (int) db_connect()->insertID();
    }

    public function testSomeoneWhoTeachesASectionCannotEnrolInAnother(): void
    {
        $person = $this->person('instructor');
        CourseFactory::assignInstructor($this->section($this->term), $person);

        $this->assertSame('teaches or has taught this course', $this->conflicts->forEnrolment((int) $person->id, $this->offering));
    }

    public function testSomeoneWhoTaughtTheCourseInAnEarlierTermCannotEnrol(): void
    {
        $person = $this->person('instructor');
        CourseFactory::assignInstructor($this->offering, $person);

        $this->assertSame('teaches or has taught this course', $this->conflicts->forEnrolment((int) $person->id, $this->section($this->laterTerm)));
    }

    /** The whole enrolment guard every writer runs: the present-tense D17-D19 rules, then the course rules. */
    private function enrolClash(int $userId): ?string
    {
        return (new RoleConflicts())->enrolBlockedReason($userId, $this->offering) ?? $this->conflicts->forEnrolment($userId, $this->offering);
    }

    public function testACurrentChairCannotEnrolInTheDepartmentsCourses(): void
    {
        $chair = DeanFactory::chair($this->department, 'Maria');

        $this->assertSame(RoleConflicts::CHAIRS, $this->enrolClash((int) $chair->id));
    }

    public function testAFormerChairMayEnrolInTheDepartmentsCourses(): void
    {
        $revoked = DeanFactory::chair(DeanFactory::department($this->college, 'CG'), 'Fred');
        db_connect()->table('chairperson_assignments')->insert(['department_id' => $this->department, 'chairperson_user_id' => $revoked->id, 'status' => 'revoked', 'assigned_at' => '2025-01-01 08:00:00']);
        $removed = $this->person('instructor');

        $this->assertNull($this->conflicts->forEnrolment((int) $revoked->id, $this->offering));
        $this->assertNull($this->enrolClash((int) $revoked->id));
        $this->assertNull($this->enrolClash((int) $removed->id), 'an assignment removed altogether leaves no tie');
    }

    public function testACurrentDeanCannotEnrolInTheCollegesCourses(): void
    {
        $dean = DeanFactory::dean($this->institution, $this->college);

        $this->assertSame(RoleConflicts::LEADS, $this->enrolClash((int) $dean->id));
    }

    public function testAFormerDeanMayEnrolInTheCollegesCourses(): void
    {
        $former = $this->person('instructor');
        db_connect()->table('dean_assignments')->insert(['college_id' => $this->college, 'dean_user_id' => $former->id, 'status' => 'ended', 'active_marker' => null, 'assigned_at' => '2025-01-01 08:00:00', 'ended_at' => '2025-06-01 08:00:00']);

        $this->assertNull($this->conflicts->forEnrolment((int) $former->id, $this->offering));
        $this->assertNull($this->enrolClash((int) $former->id));
    }

    public function testSomeoneWhoTaughtAnySectionInAPastTermStillCannotEnrol(): void
    {
        $person = $this->person('instructor');
        CourseFactory::assignInstructor($this->section(DeanFactory::term($this->institution, 'Earlier', '2025-08-01'), 'C'), $person);

        $this->assertSame(CourseRoleConflicts::TAUGHT, $this->enrolClash((int) $person->id));
    }

    public function testAnAdministratorCannotEnrolInTheInstitutionsCourses(): void
    {
        $admin = $this->person('institutional_admin');

        $this->assertSame('is an administrator of this institution', $this->conflicts->forEnrolment((int) $admin->id, $this->offering));
    }

    public function testSomeoneWithNoTieMayEnrol(): void
    {
        $this->assertNull($this->conflicts->forEnrolment((int) $this->person()->id, $this->offering));
    }

    public function testAFinishedEnrolmentClashesOnlyWithTeachingItThatTerm(): void
    {
        $person = $this->person('instructor');
        $later  = $this->section($this->laterTerm);
        CourseFactory::assignInstructor($later, $person);

        $this->assertNull($this->conflicts->forExistingEnrolment((int) $person->id, $this->offering, 'completed'), 'taught it later: a former student');
        $this->assertSame(CourseRoleConflicts::TAUGHT, $this->conflicts->forExistingEnrolment((int) $person->id, $later, 'completed'));
        $this->assertSame(CourseRoleConflicts::TAUGHT, $this->conflicts->forExistingEnrolment((int) $person->id, $this->offering, 'enrolled'));
    }

    public function testAStudentCannotTeachTheCourseInTheSameTerm(): void
    {
        $person = $this->person();
        CourseFactory::enroll($this->offering, $person);

        $this->assertSame('is enrolled in this course this term', $this->conflicts->forTeaching((int) $person->id, $this->section($this->term)));
    }

    public function testAFormerStudentMayTeachTheCourseInALaterTerm(): void
    {
        $person = $this->person();
        CourseFactory::enroll($this->offering, $person, 'completed');

        $this->assertNull($this->conflicts->forTeaching((int) $person->id, $this->section($this->laterTerm)));
    }

    public function testAnEnrolledStudentCannotBecomeChairDeanOrAdministratorThere(): void
    {
        $person = $this->person();
        CourseFactory::enroll($this->offering, $person);

        $this->assertSame('is enrolled in a course of this department', $this->conflicts->forChairing((int) $person->id, $this->department));
        $this->assertSame('is enrolled in a course of this college', $this->conflicts->forDean((int) $person->id, $this->college));
        $this->assertSame('is enrolled in a course of this institution', $this->conflicts->forAdministrator((int) $person->id, $this->institution));
    }

    public function testAnEnrolmentEndedInAPastTermBlocksNoStaffRole(): void
    {
        $person = $this->person();
        CourseFactory::enroll($this->offering, $person, 'completed');

        $this->assertNull($this->conflicts->forChairing((int) $person->id, $this->department));
        $this->assertNull($this->conflicts->forDean((int) $person->id, $this->college));
        $this->assertNull($this->conflicts->forAdministrator((int) $person->id, $this->institution));
    }
}
