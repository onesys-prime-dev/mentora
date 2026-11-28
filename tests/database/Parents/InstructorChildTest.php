<?php

declare(strict_types=1);

use App\Models\Assessments\GradeOverrideRequestModel;
use App\Services\Courses\Grades\GradeOverrideRequestService;
use App\Services\Courses\Grades\GradingEngineService;
use App\Services\Parents\InstructorChild;
use CodeIgniter\Config\Services;
use CodeIgniter\Shield\Entities\User;
use Tests\Support\CourseFactory;
use Tests\Support\DatabaseTestCase;
use Tests\Support\DeanFactory;
use Tests\Support\GradeFactory;
use Tests\Support\PeopleFactory;

/**
 * Single identity D7/D35: an instructor who grades their own child is recorded at grading time
 * ("Instructor's child (at grading)"); a link made later shows only as the live note.
 *
 * @internal
 */
final class InstructorChildTest extends DatabaseTestCase
{
    protected bool $isolateTests = true;

    private int $institution;
    private int $department;
    private int $offering;
    private User $teacher;
    private User $student;

    protected function setUp(): void
    {
        parent::setUp();

        Services::resetSingle('auditLogger');
        session()->destroy();

        $home              = DeanFactory::college('K');
        $this->institution = $home['institution'];
        $this->department  = DeanFactory::department($home['college'], 'K');
        $program           = DeanFactory::program($this->department, 'K');
        $this->offering    = DeanFactory::offering($program, DeanFactory::term($this->institution), 'IT201', 'A');
        DeanFactory::dean($this->institution, $home['college']);

        $this->teacher = PeopleFactory::person('instructor', 'Tess', 'Teacher', null, $this->institution);
        $this->student = PeopleFactory::person('student', 'Ann', 'Lee', null, $this->institution);

        CourseFactory::assignInstructor($this->offering, $this->teacher);
        CourseFactory::enroll($this->offering, $this->student);

        db_connect()->table('gradebook_records')->insert([
            'course_offering_id' => $this->offering, 'student_id' => $this->student->id,
            'grading_scheme_id' => GradeFactory::scheme($this->offering), 'calculated_percentage' => 80.0,
        ]);
    }

    private function link(User $parent, User $student): void
    {
        db_connect()->table('parent_student_links')->insert([
            'institution_id' => $this->institution, 'parent_user_id' => $parent->id, 'student_user_id' => $student->id,
            'created_by_user_id' => $parent->id, 'created_at' => date('Y-m-d H:i:s'),
        ]);
    }

    private function record(): array
    {
        return db_connect()->table('gradebook_records')->where('student_id', $this->student->id)->get()->getRowArray();
    }

    private function override(): void
    {
        $this->assertTrue((new GradingEngineService())->overrideFinalGrade($this->teacher, $this->offering, (int) $this->student->id, 90.0, 'Excused')['success']);
    }

    public function testFlagStoredWhenParentGrades(): void
    {
        $this->link($this->teacher, $this->student);
        $this->override();
        $this->assertSame(1, (int) $this->record()['graded_by_parent'], 'override');

        db_connect()->table('gradebook_records')->update(['graded_by_parent' => 0]);
        $engine = new GradingEngineService();
        $engine->freezeStudent($engine->context($this->offering), (int) $this->student->id, (int) $this->teacher->id, date('Y-m-d H:i:s'));
        $this->assertSame(1, (int) $this->record()['graded_by_parent'], 'finalization');

        $id = (new GradeOverrideRequestService())->request($this->teacher, $this->offering, (int) $this->student->id, 95.0, 'Appeal', 'instructor')['request']['id'];
        $this->assertSame(1, (int) (new GradeOverrideRequestModel())->find($id)['requester_is_parent'], 'request');
    }

    public function testFlagNotStoredWithoutLink(): void
    {
        $this->override();
        $this->assertSame(0, (int) $this->record()['graded_by_parent']);

        $id = (new GradeOverrideRequestService())->request($this->teacher, $this->offering, (int) $this->student->id, 95.0, 'Appeal', 'instructor')['request']['id'];
        $this->assertSame(0, (int) (new GradeOverrideRequestModel())->find($id)['requester_is_parent']);
    }

    public function testStoredFlagSurvivesUnlink(): void
    {
        $this->link($this->teacher, $this->student);
        $this->override();
        db_connect()->table('parent_student_links')->where('parent_user_id', $this->teacher->id)->delete();

        $this->assertSame(1, (int) $this->record()['graded_by_parent']);
        $this->assertFalse(InstructorChild::isParentOf((int) $this->teacher->id, (int) $this->student->id), 'the live check follows the link');

        $this->override();
        $this->assertSame(1, (int) $this->record()['graded_by_parent'], 'a later write without the link keeps it');
    }

    public function testLiveNoteWhenLinkAddedLater(): void
    {
        $this->override();
        $this->assertFalse(InstructorChild::isParentOf((int) $this->teacher->id, (int) $this->student->id));

        $this->link($this->teacher, $this->student);

        $this->assertTrue(InstructorChild::isParentOf((int) $this->teacher->id, (int) $this->student->id), 'live note now');
        $this->assertSame(0, (int) $this->record()['graded_by_parent'], 'but nothing was stored at grading');
    }

    public function testOnlyParentInstructorNamedWithCoInstructors(): void
    {
        $co = PeopleFactory::person('instructor', 'Cora', 'Co', null, $this->institution);
        CourseFactory::assignInstructor($this->offering, $co);
        $this->link($this->teacher, $this->student);

        $this->assertSame([(int) $this->teacher->id], InstructorChild::instructorParentsOf($this->offering, (int) $this->student->id));
    }

    public function testChairOverseeingOwnChildNotFlagged(): void
    {
        $chair = DeanFactory::chair($this->department, 'Maria');
        $this->link($chair, $this->student);

        $service = new GradeOverrideRequestService();
        $id      = $service->request($this->teacher, $this->offering, (int) $this->student->id, 95.0, 'Appeal', 'instructor')['request']['id'];
        $this->assertTrue($service->endorse($chair, $id, '')['success']);

        $this->assertSame(0, (int) (new GradeOverrideRequestModel())->find($id)['requester_is_parent'], 'the reviewer is not the grader');
        $this->assertSame(0, (int) $this->record()['graded_by_parent']);
    }
}
