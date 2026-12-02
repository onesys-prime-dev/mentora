<?php

declare(strict_types=1);

use CodeIgniter\Shield\Entities\User;
use Tests\Support\CourseFactory;
use Tests\Support\DeanFactory;
use Tests\Support\PeopleFactory;
use Tests\Support\RouteTestCase;

/**
 * The dean's College tab of the one Monitor page (D29, was Monitor College): the college's figures, the
 * comparison per department and per program, filters and sorting in the
 * address, the empty and no-assignment states, and nothing from another
 * college.
 *
 * @internal
 */
final class MonitorCollegePageTest extends RouteTestCase
{
    private int $institution;
    private int $college;
    private int $departmentA;
    private int $departmentB;
    private int $programA;
    private int $programB;
    private int $term;
    private User $dean;

    protected function setUp(): void
    {
        parent::setUp();

        $home              = DeanFactory::college('H');
        $this->institution = $home['institution'];
        $this->college  = $home['college'];
        $this->departmentA        = DeanFactory::department($this->college, 'A');
        $this->departmentB        = DeanFactory::department($this->college, 'B');
        $this->programA    = DeanFactory::program($this->departmentA, 'A');
        $this->programB    = DeanFactory::program($this->departmentB, 'B');
        $this->term        = DeanFactory::term($this->institution);
        $this->dean        = DeanFactory::dean($this->institution, $this->college);
    }

    private function page(string $query = ''): string
    {
        $this->loggedInAs($this->dean);

        $response = $this->call('GET', '/monitor?tab=college' . ($query === '' ? '' : '&' . ltrim($query, '?')))->response();

        $this->assertSame(200, $response->getStatusCode());

        return $response->getBody();
    }

    private function enrolled(int $offering, int $students): void
    {
        // Something published to do, so a student who has done none of it is silent (at risk).
        CourseFactory::items(CourseFactory::unit(CourseFactory::module($offering)), [['title' => 'One'], ['title' => 'Two']]);

        for ($i = 0; $i < $students; $i++) {
            $student = CourseFactory::user('student');
            db_connect()->table('user_profiles')->insert(['user_id' => $student->id, 'first_name' => 'Stu', 'last_name' => 'Dent' . $student->id]);
            CourseFactory::enroll($offering, $student);
        }
    }

    public function testAtRiskStudentsGetAvatarsFromOneLookupAndNoPlaceholder(): void
    {
        $it    = DeanFactory::offering($this->programA, $this->term, 'IT101', 'A', 'active', 'Intro to Computing');
        $count = function (): int {
            $queries = 0;
            $l       = static function () use (&$queries): void {
                $queries++;
            };
            \CodeIgniter\Events\Events::on('DBQuery', $l);
            $this->page();
            \CodeIgniter\Events\Events::removeListener('DBQuery', $l);

            return $queries;
        };

        // The first student belongs to no institution: the dean may not open their card.
        $this->enrolled($it, 1);
        $few = $count();
        $this->enrolled($it, 6);
        $ids = array_map('intval', array_column(db_connect()->table('enrollments')->select('student_user_id')->where('offering_id', $it)->orderBy('id')->get()->getResultArray(), 'student_user_id'));
        $hidden = array_shift($ids);
        foreach ($ids as $id) {
            db_connect()->table('institution_users')->insert(['institution_id' => $this->institution, 'user_id' => $id]);
        }
        $many = $count();
        $body = $this->page();

        $this->assertSame(7, substr_count($body, 'data-follow-up-link'));
        foreach ($ids as $id) {
            $this->assertStringContainsString('data-person-avatar="' . $id . '"', $body);
        }
        $this->assertStringNotContainsString('data-person-avatar="' . $hidden . '"', $body);
        $this->assertStringContainsString('Dent' . $hidden, $body, 'the hidden student keeps the name the page prints');
        $this->assertStringNotContainsString('placeholder/profile.png', $body);
        $this->assertLessThanOrEqual($few + 2, $many, 'avatars are fetched once for the page, not per row');
    }

    public function testTheDeanSeesTheCollegesTotalsComparisonAndAtRiskStudents(): void
    {
        $it = DeanFactory::offering($this->programA, $this->term, 'IT101', 'A', 'active', 'Intro to Computing');
        $lw = DeanFactory::offering($this->programB, $this->term, 'LW100', 'A', 'active', 'Intro to Law');
        $this->enrolled($it, 2);
        $this->enrolled($lw, 3);

        $body = html_entity_decode($this->page());

        $this->assertStringContainsString('College H', $body);
        $this->assertStringContainsString('data-section="totals"', $body);
        $this->assertMatchesRegularExpression('#Sections\s*</span>\s*<span class="[^"]*">\s*2\s*</span>#', $body, 'the Sections card counts both sections');
        $this->assertStringContainsString('5 students', $body);
        $this->assertStringContainsString('Department A', $body);
        $this->assertStringContainsString('Department B', $body);
        $this->assertStringContainsString('data-section="at-risk"', $body);
        $this->assertStringContainsString('never active', strtolower($body), 'enrolled students with no activity are at risk');
        $this->assertStringContainsString('href="' . site_url("dean/courses/{$it}/intro-to-computing") . '"', $body, 'at-risk students link to the read-only course');
        $this->assertStringContainsString('id="monitor-program-charts"', $body);
    }

    public function testNothingFromAnotherCollegeIsShown(): void
    {
        DeanFactory::offering($this->programA, $this->term, 'IT101', 'A', 'active', 'Intro to Computing');

        $other = DeanFactory::college('N', $this->institution);
        $offer = DeanFactory::offering(DeanFactory::program(DeanFactory::department($other['college'], 'N'), 'N'), $this->term, 'LAW900', 'A', 'active', 'Foreign Law');
        $this->enrolled($offer, 4);

        $body = $this->page();

        $this->assertStringNotContainsString('Foreign Law', $body);
        $this->assertStringNotContainsString('College N', $body);
        $this->assertStringNotContainsString('Department N', $body);
    }

    public function testComparingByProgramAndSortingKeepTheFilters(): void
    {
        DeanFactory::offering($this->programA, $this->term, 'IT101');
        DeanFactory::offering($this->programB, $this->term, 'LW100');

        $body = html_entity_decode($this->page('?compare=program&sort=students&dir=desc&department=' . $this->departmentA));

        $this->assertStringContainsString('data-compare-row="' . $this->programA . '"', $body);
        $this->assertStringNotContainsString('data-compare-row="' . $this->programB . '"', $body, 'the table is narrowed to department A (the filter list still offers every program)');
        preg_match_all('/href="([^"]*monitor\?[^"]*)"/', $body, $links);
        $keeping = array_filter($links[1], fn (string $href): bool => str_contains($href, 'compare=program') && str_contains($href, 'department=' . $this->departmentA));
        $this->assertNotEmpty($keeping, 'sort links keep the grouping and the department filter');
        $this->assertStringContainsString('aria-sort="descending"', $body);
        $this->assertStringContainsString('aria-current="true"', $body);
    }

    public function testNoCoursesAndNoMatchAreDifferentEmptyStates(): void
    {
        $this->assertStringContainsString('Nothing to monitor yet', $this->page());

        DeanFactory::offering($this->programA, $this->term, 'IT101');

        $this->assertStringContainsString('No sections match these filters', $this->page('?program=' . $this->programB));
    }

    public function testNonsenseInTheAddressIsIgnoredNotAnError(): void
    {
        DeanFactory::offering($this->programA, $this->term, 'IT101', 'A', 'active', 'Intro to Computing');

        $body = $this->page('?term=abc&from=never&to=-1&department=0&program=x&compare=all&sort=password&dir=up');

        $this->assertStringContainsString('data-section="totals"', $body);
    }

    public function testAnotherCollegesProgramInTheAddressShowsNothingOfIt(): void
    {
        DeanFactory::offering($this->programA, $this->term, 'IT101', 'A', 'active', 'Intro to Computing');
        $other   = DeanFactory::college('N', $this->institution);
        $foreign = DeanFactory::program(DeanFactory::department($other['college'], 'N'), 'N');
        $offer   = DeanFactory::offering($foreign, $this->term, 'LAW900', 'A', 'active', 'Foreign Law');
        $this->enrolled($offer, 2);

        $body = $this->page('?program=' . $foreign);

        $this->assertStringContainsString('No sections match these filters', $body);
        $this->assertStringNotContainsString('Foreign Law', $body);
    }

    public function testADeanWithoutACollegeSeesTheExplanation(): void
    {
        $this->loggedInAs(PeopleFactory::person('dean', 'No', 'College', null, $this->institution));

        $response = $this->call('GET', '/monitor')->response();

        $this->assertSame(200, $response->getStatusCode());
        $this->assertStringContainsString('not assigned to a college yet', $response->getBody());
    }

    private function chairAction(string $label, int $offering, string $method, string $at): void
    {
        \CodeIgniter\Config\Services::resetSingle('auditLogger');

        $chair = PeopleFactory::person('chairperson', 'Maria', 'Chair', $label, $this->institution);
        $id    = service('auditLogger')->log('course.chairperson_action', $chair, [
            'target_type' => 'offering', 'target_id' => $offering, 'acting_role' => 'chairperson', 'new' => ['method' => $method],
        ]);

        db_connect()->table('audit_logs')->where('id', $id)->update(['created_at' => $at]);
    }

    public function testTheAuditLogShowsWhoWhatWhenAndAsWhichRole(): void
    {
        $it = DeanFactory::offering($this->programA, $this->term, 'IT101', 'A', 'active', 'Intro to Computing');
        $this->chairAction('maria@dept.example', $it, 'PATCH', '2026-09-02 09:00:00');

        $elsewhere = DeanFactory::college('N', $this->institution);
        $foreign   = DeanFactory::offering(DeanFactory::program(DeanFactory::department($elsewhere['college'], 'N'), 'N'), $this->term, 'LAW900', 'A', 'active', 'Foreign Law');
        $this->chairAction('ines@elsewhere.example', $foreign, 'DELETE', '2026-09-03 09:00:00');

        $body = html_entity_decode($this->page());

        $this->assertStringContainsString('data-section="audit"', $body);
        $this->assertStringContainsString('maria@dept.example', $body);
        $this->assertStringContainsString('Updated something', $body);
        $this->assertStringContainsString('Chairperson', $body);
        $this->assertStringContainsString('2026-09-02 09:00:00', $body);
        $this->assertStringContainsString('href="' . site_url("dean/courses/{$it}/intro-to-computing") . '"', $body);
        $this->assertStringNotContainsString('ines@elsewhere.example', $body, 'another college is not in this log');
        $this->assertSame(1, substr_count($body, 'data-audit-entry'));
    }

    public function testTheAuditLogShowsTheActorsAvatarOpenOnlyWhereTheDeanMaySee(): void
    {
        $it = DeanFactory::offering($this->programA, $this->term, 'IT101', 'A', 'active', 'Intro to Computing');
        $this->chairAction('maria@dept.example', $it, 'PATCH', '2026-09-02 09:00:00');
        $this->chairAction('lone@dept.example', $it, 'PATCH', '2026-09-03 09:00:00');

        $actors = array_map('intval', array_column(db_connect()->table('audit_logs')->select('actor_user_id')->where('action', 'course.chairperson_action')->orderBy('id')->get()->getResultArray(), 'actor_user_id'));
        [$seen, $lone] = $actors;
        db_connect()->table('institution_users')->where('user_id', $lone)->delete();

        $body = $this->page();

        $this->assertStringContainsString('data-person-avatar="' . $seen . '"', $body);
        $this->assertStringNotContainsString('data-person-avatar="' . $lone . '"', $body);
        $this->assertStringContainsString('lone@dept.example', html_entity_decode($body), 'the name stays');
    }

    public function testTheAuditLogPagesAndKeepsTheFilters(): void
    {
        $it = DeanFactory::offering($this->programA, $this->term, 'IT101');

        for ($i = 1; $i <= 12; $i++) {
            $this->chairAction("chair{$i}@dept.example", $it, 'POST', sprintf('2026-09-%02d 09:00:00', $i));
        }

        $first  = html_entity_decode($this->page('?department=' . $this->departmentA));
        $second = html_entity_decode($this->page('?department=' . $this->departmentA . '&audit_page=2'));

        $this->assertSame(10, substr_count($first, 'data-audit-entry'));
        $this->assertStringContainsString('Page 1 of 2', $first);
        $this->assertMatchesRegularExpression('/href="[^"]*department=' . $this->departmentA . '[^"]*audit_page=2[^"]*"/', $first);
        $this->assertSame(2, substr_count($second, 'data-audit-entry'));
        $this->assertStringContainsString('Previous', $second);
    }

    public function testAnEmptyAuditLogSaysSo(): void
    {
        DeanFactory::offering($this->programA, $this->term, 'IT101');

        $this->assertStringContainsString('No changes recorded yet', $this->page());
    }

    public function testInProgramModeEachProgramNarrowsToItsSectionsCarryingTheFilters(): void
    {
        DeanFactory::offering($this->programA, $this->term, 'IT101');

        $body = html_entity_decode($this->page('?compare=program&term=' . $this->term));

        $this->assertStringContainsString('data-program-link', $body);
        $this->assertStringContainsString("monitor?tab=college&term={$this->term}&program={$this->programA}&compare=course", $body, 'a program opens narrowed to it, its sections compared');

        $departments = html_entity_decode($this->page());
        $this->assertStringNotContainsString('data-program-link', $departments, 'a department row has no drill-down');
    }

    public function testOneProgramComparesItsSectionsReadOnlyForTheDean(): void
    {
        $it = DeanFactory::offering($this->programA, $this->term, 'IT101', 'A', 'active', 'Intro to Computing');
        DeanFactory::offering($this->programB, $this->term, 'LW100', 'A', 'active', 'Intro to Law');
        $this->enrolled($it, 2);
        $this->chairAction('maria@dept.example', $it, 'POST', '2026-09-02 09:00:00');

        $body = html_entity_decode($this->page("?program={$this->programA}&compare=course"));

        $this->assertStringContainsString('data-compare-row="' . $it . '"', $body, 'one row per section');
        $this->assertStringContainsString('IT101', $body);
        $this->assertStringNotContainsString('LW100', $body, 'only this program');
        $this->assertStringContainsString('href="' . site_url("dean/courses/{$it}/intro-to-computing") . '"', $body, 'courses open in the dean read-only view');
        $this->assertStringNotContainsString('chairperson/courses', $body);
        $this->assertStringContainsString('Recent activity', $body);
        $this->assertStringContainsString('maria@dept.example', $body, 'the dean sees who');
        $this->assertStringContainsString('id="monitor-program-charts"', $body);
    }

    public function testOneProgramGivesAtRiskStudentsAndActorsTheirGatedAvatars(): void
    {
        $it = DeanFactory::offering($this->programA, $this->term, 'IT101', 'A', 'active', 'Intro to Computing');
        $this->enrolled($it, 2);
        $this->chairAction('maria@dept.example', $it, 'POST', '2026-09-02 09:00:00');
        [$seen, $hidden] = array_map('intval', array_column(db_connect()->table('enrollments')->select('student_user_id')->where('offering_id', $it)->orderBy('id')->get()->getResultArray(), 'student_user_id'));
        db_connect()->table('institution_users')->insert(['institution_id' => $this->institution, 'user_id' => $seen]);
        $actor = (int) db_connect()->table('audit_logs')->where('action', 'course.chairperson_action')->get()->getRowArray()['actor_user_id'];

        $body = $this->page("?program={$this->programA}&compare=course");

        $this->assertStringContainsString('data-person-avatar="' . $seen . '"', $body);
        $this->assertStringContainsString('data-person-avatar="' . $actor . '"', $body);
        $this->assertStringNotContainsString('data-person-avatar="' . $hidden . '"', $body);
        $this->assertStringContainsString('Dent' . $hidden, $body, 'the hidden student keeps the name the page prints');
    }

    public function testOneProgramKeepsItsFiltersInItsLinks(): void
    {
        DeanFactory::offering($this->programA, $this->term, 'IT101');

        $body = html_entity_decode($this->page("?program={$this->programA}&compare=course&term={$this->term}"));

        $this->assertMatchesRegularExpression('#monitor\?tab=college&term=' . $this->term . '&program=' . $this->programA . '&compare=course[^"]*sort=#', $body, 'sort links stay on the program');
        $this->assertStringContainsString('name="term"', $body);
    }

    public function testTheOldDrillDownMovesToTheProgramAndAnotherCollegesProgramShowsNothing(): void
    {
        $other   = DeanFactory::college('N', $this->institution);
        $foreign = DeanFactory::program(DeanFactory::department($other['college'], 'N'), 'N');
        DeanFactory::offering($foreign, $this->term, 'LAW900', 'A', 'active', 'Foreign Law');
        DeanFactory::offering($this->programA, $this->term, 'IT101');
        $this->loggedInAs($this->dean);

        $old = $this->call('GET', "/dean/monitor-college/programs/{$foreign}")->response();
        $this->assertSame(301, $old->getStatusCode());
        $this->assertSame(site_url('monitor') . "?tab=college&program={$foreign}&compare=course", $old->getHeaderLine('Location'));

        $body = $this->page("?program={$foreign}&compare=course");
        $this->assertStringContainsString('No sections match these filters', $body);
        $this->assertStringNotContainsString('LAW900', $body);
    }

    public function testADeanWithoutACollegeSeesTheExplanationForOneProgramToo(): void
    {
        $this->loggedInAs(PeopleFactory::person('dean', 'No', 'College', null, $this->institution));

        $response = $this->call('GET', "/monitor?tab=college&program={$this->programA}")->response();

        $this->assertSame(200, $response->getStatusCode());
        $this->assertStringContainsString('not assigned to a college yet', $response->getBody());
    }

    public function testAChairpersonGetsTheirOwnTabNotTheDeans(): void
    {
        // One PHP process renders every test, and the view renderer keeps data between renders;
        // a real request is a fresh process. Start this page from a clean renderer.
        \CodeIgniter\Config\Services::resetSingle('renderer');

        $chair = DeanFactory::chair($this->departmentA);
        DeanFactory::offering($this->programA, $this->term, 'IT101');
        $this->loggedInAs($chair);

        $body = $this->call('GET', '/monitor')->response()->getBody();

        $this->assertStringContainsString('data-scope="program"', $body);
        $this->assertStringContainsString('IT101', $body);
        $this->assertStringNotContainsString('dean/courses', $body);
    }

    public function testTheAppsMenuHasAMonitorCollegeTile(): void
    {
        helper('navigation');
        $this->loggedInAs($this->dean);

        $this->assertContains(site_url('monitor?tab=college'), array_column(global_apps('dean'), 'url'));
    }

    public function testTheDataEndpointsGiveTheSameNumbersAsThePage(): void
    {
        $it = DeanFactory::offering($this->programA, $this->term, 'IT101', 'A', 'active', 'Intro to Computing');
        $this->enrolled($it, 2);
        $this->loggedInAs($this->dean);

        foreach (['totals', 'groups', 'grade-distribution', 'instructor-activity', 'at-risk'] as $section) {
            $response = $this->call('GET', '/dean/api/monitor-college/' . $section)->response();

            $this->assertSame(200, $response->getStatusCode(), $section);
            $this->assertIsArray(json_decode($response->getBody(), true), $section);
        }

        $totals = json_decode($this->call('GET', '/dean/api/monitor-college/totals')->response()->getBody(), true);

        $this->assertSame(2, $totals['students']);
        $this->assertSame(1, $totals['courses']);
    }

    public function testTheDataEndpointsRefuseAnUnknownSectionAndOtherRoles(): void
    {
        $this->loggedInAs($this->dean);

        try {
            $this->call('GET', '/dean/api/monitor-college/secrets');
            $this->fail('an unknown section must be a 404');
        } catch (\CodeIgniter\Exceptions\PageNotFoundException) {
            $this->addToAssertionCount(1);
        }

        $this->loggedInAs(CourseFactory::user('student'));
        $this->assertNotSame(200, $this->call('GET', '/dean/api/monitor-college/totals')->response()->getStatusCode());
    }

    public function testTheInstructorActivityChartIsOnThePage(): void
    {
        $it = DeanFactory::offering($this->programA, $this->term, 'IT101', 'A', 'active', 'Intro to Computing');
        $this->enrolled($it, 1);
        CourseFactory::assignInstructor($it, PeopleFactory::person('instructor', 'Tess', 'Tan', null, $this->institution));

        $body = html_entity_decode($this->page());

        $this->assertStringContainsString('monitor-program-activity-chart', $body);
        $this->assertStringContainsString('Tess Tan', $body);
    }
}
