<?php

declare(strict_types=1);

use App\Services\Courses\MonitorCollegeFilters;
use App\Services\Courses\MonitorCollegeService;
use App\Services\Courses\MonitorProgramFilters;
use CodeIgniter\Shield\Entities\User;
use Tests\Support\AssessmentFactory;
use Tests\Support\CourseFactory;
use Tests\Support\DatabaseTestCase;
use Tests\Support\DeanFactory;
use Tests\Support\GradeFactory;
use Tests\Support\PeopleFactory;

/**
 * Monitor College: the college's numbers grouped per department and
 * per program. The fixture is one college with known numbers:
 *
 *   Department A: program A1 (IT101: 2 students, all items done, grades 80 and 90;
 *          3 submissions, 2 graded after 24 h and 48 h), program A2 (CS101: nobody yet)
 *   Department B: program B1 (LW100: 3 students, one never active; grades 80, 90, 100;
 *          1 submission graded after 12 h)
 *   Department C: no programs
 *
 * and a second college of the same institution, which must never be counted.
 *
 * @internal
 */
final class MonitorCollegeServiceTest extends DatabaseTestCase
{
    protected bool $isolateTests = true;

    private MonitorCollegeService $service;
    private int $institution;
    private int $college;
    private int $departmentA;
    private int $departmentB;
    private int $programA1;
    private int $programA2;
    private int $programB1;
    private int $term;
    private int $laterTerm;
    private int $it101;
    private int $lw100;
    private User $dean;

    protected function setUp(): void
    {
        parent::setUp();

        $home              = DeanFactory::college('H');
        $this->institution = $home['institution'];
        $this->college  = $home['college'];
        $this->departmentA        = DeanFactory::department($this->college, 'A');
        $this->departmentB        = DeanFactory::department($this->college, 'B');
        DeanFactory::department($this->college, 'C'); // holds no program
        $this->programA1   = DeanFactory::program($this->departmentA, 'A1');
        $this->programA2   = DeanFactory::program($this->departmentA, 'A2');
        $this->programB1   = DeanFactory::program($this->departmentB, 'B1');
        $this->term        = DeanFactory::term($this->institution);
        $this->laterTerm   = DeanFactory::term($this->institution, 'Second', '2027-01-10');
        $this->dean        = DeanFactory::dean($this->institution, $this->college);
        $this->service     = new MonitorCollegeService();

        $this->it101 = DeanFactory::offering($this->programA1, $this->term, 'IT101');
        DeanFactory::offering($this->programA2, $this->term, 'CS101'); // nobody enrolled yet
        $this->lw100 = DeanFactory::offering($this->programB1, $this->term, 'LW100');

        CourseFactory::assignInstructor($this->it101, PeopleFactory::person('instructor', 'Tess', 'Tan', null, $this->institution));
        CourseFactory::assignInstructor($this->lw100, PeopleFactory::person('instructor', 'Leo', 'Law', null, $this->institution));

        $teacher = PeopleFactory::person('instructor', 'Tom', 'Teacher', null, $this->institution);

        // IT101: two students, everything done, grades 80 and 90.
        $this->populate($this->it101, [2, 2], [8.0, 9.0], $teacher, [
            ['2026-09-02 08:00:00', '2026-09-03 08:00:00'],   // graded after 24 h
            ['2026-09-01 08:00:00', '2026-09-03 08:00:00'],   // graded after 48 h
            ['2026-09-04 08:00:00', null],                    // submitted, not graded yet
        ], '2026-09-01 10:00:00');

        // LW100: three students (the first never active), grades 80, 90, 100, one submission graded after 12 h.
        $this->populate($this->lw100, [0, 1, 1], [8.0, 9.0, 10.0], $teacher, [
            ['2026-10-05 00:00:00', '2026-10-05 12:00:00'],
        ], '2026-10-05 10:00:00');

        // Another college of the same institution: counted nowhere here.
        $other = DeanFactory::college('N', $this->institution);
        $next  = DeanFactory::offering(DeanFactory::program(DeanFactory::department($other['college'], 'N'), 'N'), $this->term, 'LAW900');
        $this->populate($next, [2, 2, 2, 2], [8.0, 8.0, 8.0, 8.0], $teacher, [], '2026-12-01 10:00:00');
    }

    /**
     * @param list<int>          $itemsDone items done per student (of 2)
     * @param list<float>        $scores    score per student out of 10
     * @param list<array{0: string, 1: ?string}> $submissions [submitted_at, graded_at]
     */
    private function populate(int $offering, array $itemsDone, array $scores, User $teacher, array $submissions, string $moduleUpdated): void
    {
        $module = CourseFactory::module($offering);
        $items  = CourseFactory::items(CourseFactory::unit($module), [['title' => 'One'], ['title' => 'Two']]);
        $scheme = GradeFactory::scheme($offering);
        db_connect()->table('grading_schemes')->where('id', $scheme)->update(['status' => 'Published']);
        $first = null;

        foreach ($itemsDone as $i => $done) {
            $student = CourseFactory::user('student');
            db_connect()->table('user_profiles')->insert(['user_id' => $student->id, 'first_name' => 'Stu', 'last_name' => 'Dent' . $student->id]);
            CourseFactory::enroll($offering, $student);
            $first ??= $student;

            for ($k = 0; $k < $done; $k++) {
                CourseFactory::progress($items[$k], $student);
            }

            db_connect()->table('gradebook_records')->insert([
                'course_offering_id'    => $offering,
                'student_id'            => $student->id,
                'grading_scheme_id'     => $scheme,
                'calculated_percentage' => $scores[$i] * 10,
                'is_override'           => 0,
            ]);
        }

        db_connect()->table('course_modules')->where('id', $module)->update(['updated_at' => $moduleUpdated]);

        if ($submissions === [] || $first === null) {
            return;
        }

        $assessment = CourseFactory::assessment($offering, $teacher, $module);

        foreach ($submissions as [$submittedAt, $gradedAt]) {
            AssessmentFactory::attempt($assessment, $first, $gradedAt === null ? 'Submitted' : 'Graded', 0.0, [
                'submitted_at' => $submittedAt,
                'graded_at'    => $gradedAt,
                'attempt_number' => (int) db_connect()->table('assessment_submissions')->where('assessment_id', $assessment)->countAllResults() + 1,
            ]);
        }
    }

    private function filters(array $input = []): MonitorCollegeFilters
    {
        return MonitorCollegeFilters::fromInput($input);
    }

    /** @param list<array<string, mixed>> $groups @return array<string, array<string, mixed>> keyed by name */
    private function byName(array $groups): array
    {
        return array_column($groups, null, 'name');
    }

    public function testTheCollegeTotalsAreWhatItsDepartmentsGiveTogether(): void
    {
        $overview = $this->service->overview($this->dean, $this->filters());
        $totals   = $overview['totals'];

        $this->assertSame(3, $totals['courses'], 'the other college is not counted');
        $this->assertSame(5, $totals['students']);
        $this->assertSame(2, $totals['instructors']);

        foreach (['courses', 'students', 'instructors', 'at_risk'] as $sum) {
            $this->assertSame($totals[$sum], array_sum(array_column($overview['groups'], $sum)), $sum);
        }
    }

    public function testAveragesAreWeightedByWhatTheyAverageNotAveragedAgain(): void
    {
        $totals = $this->service->overview($this->dean, $this->filters())['totals'];

        // Grades 80, 90 (IT101) and 80, 90, 100 (LW100): one mean over five students, not the mean of 85 and 90.
        $this->assertSame(88.0, $totals['average_grade']);
        // 24 h and 48 h (IT101) and 12 h (LW100): over three graded submissions, not the mean of 36 and 12.
        $this->assertSame(28.0, $totals['turnaround']);
        // IT101 is 100% complete for 2 students and LW100 33.3% for 3: weighted by students, (200 + 100) / 5.
        $this->assertSame(60.0, $totals['completion']);
        // 3 graded of 4 submitted.
        $this->assertSame(75.0, $totals['grading_progress']);
        $this->assertSame('2026-10-05 12:00:00', $totals['last_activity']);
    }

    public function testEveryDepartmentIsARowIncludingOneWithNothingInIt(): void
    {
        $groups = $this->byName($this->service->overview($this->dean, $this->filters())['groups']);

        $this->assertSame(['Department A', 'Department B', 'Department C'], array_keys($groups));
        $this->assertSame(2, $groups['Department A']['students']);
        $this->assertSame(2, $groups['Department A']['courses']);
        $this->assertSame(3, $groups['Department B']['students']);
        $this->assertSame(100.0, $groups['Department A']['completion']);
        $this->assertSame(85.0, $groups['Department A']['average_grade']);
        $this->assertSame(66.7, $groups['Department A']['grading_progress']);
        $this->assertSame(36.0, $groups['Department A']['turnaround']);
        $this->assertSame('2026-09-03 08:00:00', $groups['Department A']['last_activity'], 'the latest grading; a submission not graded yet is not activity');

        $empty = $groups['Department C'];
        $this->assertSame([0, 0, 0, 0], [$empty['courses'], $empty['students'], $empty['instructors'], $empty['at_risk']]);
        $this->assertNull($empty['completion']);
        $this->assertNull($empty['average_grade']);
        $this->assertNull($empty['grading_progress']);
        $this->assertNull($empty['turnaround']);
        $this->assertNull($empty['last_activity']);
    }

    public function testOverdueGradingCountsWorkWaitingPastTheThreshold(): void
    {
        // IT101's latest attempt (handed in 2026-09-04) is still ungraded, far past the overdue days; the graded ones are not.
        $overview = $this->service->overview($this->dean, $this->filters(['compare' => 'course']));
        $byName   = $this->byName($overview['groups']);

        $this->assertSame(1, $byName['IT101 A']['overdue_grading'] ?? null);
        $this->assertSame(0, $byName['LW100 A']['overdue_grading']);
        $this->assertSame(1, $overview['totals']['overdue_grading']);

        // Handed in yesterday is not overdue yet.
        $teacher = PeopleFactory::person('instructor', 'New', 'Work', null, $this->institution);
        $this->populate($this->lw100, [0], [5.0], $teacher, [[date('Y-m-d H:i:s', strtotime('-1 day')), null]], '2026-10-05 10:00:00');
        $this->assertSame(1, $this->service->overview($this->dean, $this->filters())['totals']['overdue_grading']);
    }

    public function testAClosedSectionHasNoOverdueGrading(): void
    {
        // Review I-1: counted over running sections, as Inactive and Needs you count them.
        db_connect()->table('course_offerings')->where('id', $this->it101)->update(['status' => 'completed']);

        $this->assertSame(0, $this->service->overview($this->dean, $this->filters())['totals']['overdue_grading']);
    }

    public function testSortingByOverdueGradingPutsTheMostFirst(): void
    {
        $names = fn (array $input) => array_column($this->service->overview($this->dean, $this->filters($input))['groups'], 'name');

        $this->assertSame(['Department A', 'Department B', 'Department C'], $names(['sort' => 'overdue_grading', 'dir' => 'desc']));
        $this->assertSame(['Department B', 'Department C', 'Department A'], $names(['sort' => 'overdue_grading']), 'B and C tie at none and keep name order');
    }

    public function testComparingByProgramListsEveryProgramWithItsDepartment(): void
    {
        $groups = $this->byName($this->service->overview($this->dean, $this->filters(['compare' => 'program']))['groups']);

        $this->assertSame(['Program A1', 'Program A2', 'Program B1'], array_keys($groups));
        $this->assertSame('Department A', $groups['Program A1']['context']);
        $this->assertSame(2, $groups['Program A1']['students']);
        $this->assertSame(0, $groups['Program A2']['students'], 'a program whose course has nobody yet');
        $this->assertSame(1, $groups['Program A2']['courses']);
        $this->assertNull($groups['Program A2']['completion']);
        $this->assertSame(1, $groups['Program B1']['at_risk'], 'the student who was never active');
    }

    public function testSortingPutsMissingValuesLastAndTiesInNameOrder(): void
    {
        $names = fn (array $input) => array_column($this->service->overview($this->dean, $this->filters($input))['groups'], 'name');

        $this->assertSame(['Department A', 'Department B', 'Department C'], $names([]));
        $this->assertSame(['Department C', 'Department B', 'Department A'], $names(['dir' => 'desc']));
        $this->assertSame(['Department A', 'Department B', 'Department C'], $names(['sort' => 'completion', 'dir' => 'desc']), 'Department C has no completion yet and stays last');
        $this->assertSame(['Department B', 'Department A', 'Department C'], $names(['sort' => 'completion']), 'still last when ascending');
        $this->assertSame(['Department A', 'Department C', 'Department B'], $names(['sort' => 'at_risk']), 'A and C tie at none and keep name order');
        $this->assertSame(['Department B', 'Department A', 'Department C'], $names(['sort' => 'at_risk', 'dir' => 'desc']));
        $this->assertSame(['Department B', 'Department A', 'Department C'], $names(['sort' => 'last_activity', 'dir' => 'desc']));
    }

    public function testEachFilterNarrowsWhatIsCounted(): void
    {
        DeanFactory::offering($this->programB1, $this->laterTerm, 'LW200');

        $totals = static fn (MonitorCollegeService $s, User $d, array $input) => $s->overview($d, MonitorCollegeFilters::fromInput($input))['totals'];

        $this->assertSame(4, $totals($this->service, $this->dean, [])['courses']);
        $this->assertSame(1, $totals($this->service, $this->dean, ['term' => (string) $this->laterTerm])['courses']);
        $this->assertSame(1, $totals($this->service, $this->dean, ['program' => (string) $this->programA1])['courses']);
        $this->assertSame(2, $totals($this->service, $this->dean, ['department' => (string) $this->departmentA])['courses']);
        $this->assertSame(1, $totals($this->service, $this->dean, ['department' => (string) $this->departmentA, 'program' => (string) $this->programA1])['courses']);
        $this->assertSame(0, $totals($this->service, $this->dean, ['department' => (string) $this->departmentB, 'program' => (string) $this->programA1])['courses'], 'a program not in that department');
    }

    public function testTheDateRangeNarrowsWhatWasSubmittedAndGraded(): void
    {
        $totals = $this->service->overview($this->dean, $this->filters(['from' => '2026-09-01', 'to' => '2026-09-30']))['totals'];

        // Only IT101's three submissions fall in September: 2 graded of 3, the two graded after 24 h and 48 h.
        $this->assertEqualsWithDelta(66.7, $totals['grading_progress'], 0.05);
        $this->assertSame(36.0, $totals['turnaround']);
    }

    public function testADepartmentOrProgramFilterAlsoNarrowsTheComparisonRows(): void
    {
        $departments     = array_column($this->service->overview($this->dean, $this->filters(['department' => (string) $this->departmentB]))['groups'], 'name');
        $programs = array_column($this->service->overview($this->dean, $this->filters(['compare' => 'program', 'department' => (string) $this->departmentA]))['groups'], 'name');
        $byProgram = array_column($this->service->overview($this->dean, $this->filters(['program' => (string) $this->programB1]))['groups'], 'name');

        $this->assertSame(['Department B'], $departments);
        $this->assertSame(['Program A1', 'Program A2'], $programs);
        $this->assertSame(['Department B'], $byProgram);
    }

    public function testAnotherCollegesProgramOrDepartmentFindsNothing(): void
    {
        $elsewhere = DeanFactory::college('Z', $this->institution);
        $department       = DeanFactory::department($elsewhere['college'], 'Z');
        $program   = DeanFactory::program($department, 'Z');
        DeanFactory::offering($program, $this->term, 'ZZ999');

        foreach ([['program' => (string) $program], ['department' => (string) $department]] as $input) {
            $overview = $this->service->overview($this->dean, $this->filters($input));

            $this->assertSame(0, $overview['totals']['courses'], json_encode($input));
            $this->assertSame([], $overview['atRisk']);
            $this->assertSame([], $this->service->programIds($this->dean, $this->filters($input)));
        }
    }

    public function testTheGradeDistributionAndTheAtRiskListAreCollegeWide(): void
    {
        $overview = $this->service->overview($this->dean, $this->filters());

        $this->assertSame(5, array_sum($overview['gradeDistribution']));
        $this->assertCount(1, $overview['atRisk']);
        $this->assertSame('LW100', $overview['atRisk'][0]['course_code']);
        $this->assertSame('inactive', $overview['atRisk'][0]['reason']);
        $this->assertNotNull($overview['atRisk'][0]['slug']);
    }

    public function testInstructorActivityIsPerInstructorOfTheCollegeOnly(): void
    {
        $rows = array_column($this->service->instructorActivity($this->dean, $this->filters()), null, 'name');

        $names = array_keys($rows);
        sort($names);

        $this->assertSame(['Leo Law', 'Tess Tan'], $names, 'the two instructors of the college, nobody from the other college');
        $this->assertSame(1, $rows['Tess Tan']['sections']);
        $this->assertSame(2, $rows['Tess Tan']['graded_count']);
        $this->assertSame(36.0, $rows['Tess Tan']['avg_grading_turnaround_hours']);
        $this->assertSame(12.0, $rows['Leo Law']['avg_grading_turnaround_hours']);
        $this->assertGreaterThanOrEqual(1, $rows['Tess Tan']['content_updates']);
    }

    public function testInstructorActivityFollowsTheFiltersAndAnEndedDeanshipSeesNothing(): void
    {
        $narrow = $this->service->instructorActivity($this->dean, $this->filters(['program' => (string) $this->programB1]));

        $this->assertSame(['Leo Law'], array_column($narrow, 'name'));
        $this->assertSame([], $this->service->instructorActivity($this->dean, $this->filters(['term' => (string) $this->laterTerm])));

        db_connect()->table('dean_assignments')->where('dean_user_id', $this->dean->id)->update(['status' => 'ended', 'active_marker' => null]);

        $this->assertSame([], $this->service->instructorActivity($this->dean, $this->filters()));
    }

    public function testADeanWithoutAnActiveAssignmentSeesNothing(): void
    {
        $overview = $this->service->overview(PeopleFactory::person('dean', 'No', 'College', null, $this->institution), $this->filters());

        $this->assertSame(0, $overview['totals']['courses']);
        $this->assertSame([], $overview['groups']);
        $this->assertSame([], $overview['atRisk']);

        db_connect()->table('dean_assignments')->where('dean_user_id', $this->dean->id)->update(['status' => 'ended', 'active_marker' => null]);

        $this->assertSame(0, $this->service->overview($this->dean, $this->filters())['totals']['courses'], 'an ended deanship takes effect at once');
        $this->assertSame([], $this->service->terms($this->dean));
    }

    /** A chairperson's action on an offering, as ChairpersonCourseAudit records it. @return int audit id */
    private function chairAction(User $chair, int $offering, string $method, string $at): int
    {
        \CodeIgniter\Config\Services::resetSingle('auditLogger');

        $id = service('auditLogger')->log('course.chairperson_action', $chair, [
            'target_type' => 'offering', 'target_id' => $offering, 'acting_role' => 'chairperson', 'new' => ['method' => $method],
        ]);

        db_connect()->table('audit_logs')->where('id', $id)->update(['created_at' => $at]);

        return $id;
    }

    public function testTheAuditLogListsChairpersonActionsInTheCollegesCoursesOnly(): void
    {
        $chair = PeopleFactory::person('chairperson', 'Maria', 'Chair', 'maria@dept.example', $this->institution);
        $this->chairAction($chair, $this->it101, 'POST', '2026-09-01 09:00:00');
        $this->chairAction($chair, $this->lw100, 'PATCH', '2026-09-02 09:00:00');

        $elsewhere = DeanFactory::college('N', $this->institution);
        $foreign   = DeanFactory::offering(DeanFactory::program(DeanFactory::department($elsewhere['college'], 'N'), 'N'), $this->term, 'LAW900');
        $this->chairAction($chair, $foreign, 'DELETE', '2026-09-03 09:00:00');

        $log = $this->service->auditLog($this->dean, $this->filters());

        $this->assertSame(2, $log['total'], "another college's course is not listed");
        $this->assertSame(['LW100', 'IT101'], array_column($log['rows'], 'course_code'), 'newest first');
        $this->assertSame('maria@dept.example', $log['rows'][0]['actor']);
        $this->assertSame('chairperson', $log['rows'][0]['acting_role']);
        $this->assertSame('Updated something', $log['rows'][0]['description']);
        $this->assertSame('Created something', $log['rows'][1]['description']);
        $this->assertSame('2026-09-02 09:00:00', $log['rows'][0]['created_at']);
    }

    public function testTheAuditLogFollowsTheFiltersAndPages(): void
    {
        $chair = PeopleFactory::person('chairperson', 'Maria', 'Chair', null, $this->institution);

        foreach (['2026-09-01', '2026-09-02', '2026-09-03'] as $day) {
            $this->chairAction($chair, $this->it101, 'POST', "{$day} 09:00:00");
        }
        $this->chairAction($chair, $this->lw100, 'POST', '2026-10-05 09:00:00');

        $this->assertSame(4, $this->service->auditLog($this->dean, $this->filters())['total']);
        $this->assertSame(1, $this->service->auditLog($this->dean, $this->filters(['program' => (string) $this->programB1]))['total']);
        $this->assertSame(3, $this->service->auditLog($this->dean, $this->filters(['department' => (string) $this->departmentA]))['total']);
        $this->assertSame(2, $this->service->auditLog($this->dean, $this->filters(['from' => '2026-09-02', 'to' => '2026-09-03']))['total'], 'both end days count');

        $second = $this->service->auditLog($this->dean, $this->filters(), 2, 3);

        $this->assertSame(4, $second['total']);
        $this->assertCount(1, $second['rows'], 'the fourth entry is alone on page two of three-a-page');
    }

    public function testTheAuditLogIsEmptyForADeanWithoutACollegeAndAfterTheDeanshipEnds(): void
    {
        $chair = PeopleFactory::person('chairperson', 'Maria', 'Chair', null, $this->institution);
        $this->chairAction($chair, $this->it101, 'POST', '2026-09-01 09:00:00');

        $this->assertSame(0, $this->service->auditLog(PeopleFactory::person('dean', 'No', 'College', null, $this->institution), $this->filters())['total']);

        db_connect()->table('dean_assignments')->where('dean_user_id', $this->dean->id)->update(['status' => 'ended', 'active_marker' => null]);

        $this->assertSame(0, $this->service->auditLog($this->dean, $this->filters())['total']);
    }

    public function testTheTermFilterListsOnlyTheCollegesTerms(): void
    {
        $terms = array_column($this->service->terms($this->dean), 'name');

        $this->assertSame(['First'], $terms, 'only terms with courses in this college');
    }

    public function testTheMonitorProgramFiltersAreTheOnesThePageUses(): void
    {
        $filters = $this->filters(['term' => '7', 'from' => '2026-09-01']);

        $this->assertInstanceOf(MonitorProgramFilters::class, $filters->base);
        $this->assertSame(7, $filters->base->termId);
    }
}
