<?php

declare(strict_types=1);

use App\Services\Admin\PermissionMatrix;
use App\Services\Courses\MonitorTrends;
use CodeIgniter\Shield\Models\UserModel;
use CodeIgniter\Shield\Entities\User;
use Tests\Support\CourseFactory;
use Tests\Support\DeanFactory;
use Tests\Support\RouteTestCase;

/**
 * The one Monitor page (D29): a dean's college, a chairperson's program, both as tabs for a person who is both;
 * each tab asks its own role's permission. Metric cards show the change since last week's snapshot and a trend
 * line, or "No trend yet"; Compare is a bar chart with its table one click away. The old pages send you here.
 *
 * @internal
 */
final class CombinedMonitorTest extends RouteTestCase
{
    private int $institution;
    private int $college;
    private int $department;
    private int $otherDepartment;
    private int $program;
    private int $otherProgram;
    private int $term;
    private User $dean;
    private User $chair;

    protected function setUp(): void
    {
        parent::setUp();

        PermissionMatrix::flush();

        $home                  = DeanFactory::college('CM');
        $this->institution     = $home['institution'];
        $this->college         = $home['college'];
        $this->department      = DeanFactory::department($this->college, 'CMA');
        $this->otherDepartment = DeanFactory::department($this->college, 'CMB');
        $this->program         = DeanFactory::program($this->department, 'CMA');
        $this->otherProgram    = DeanFactory::program($this->otherDepartment, 'CMB');
        $this->term            = DeanFactory::term($this->institution, 'Now', date('Y-m-d', strtotime('-30 days')));
        DeanFactory::offering($this->program, $this->term, 'CMA101');
        DeanFactory::offering($this->otherProgram, $this->term, 'CMB101');
        $this->dean  = DeanFactory::dean($this->institution, $this->college);
        $this->chair = DeanFactory::chair($this->department);
    }

    protected function tearDown(): void
    {
        PermissionMatrix::flush();

        parent::tearDown();
    }

    private function page(User $user, string $query = ''): string
    {
        $this->loggedInAs($user);
        $response = $this->call('GET', '/monitor' . $query)->response();
        $this->assertSame(200, $response->getStatusCode());

        return $response->getBody();
    }

    private function snapshot(string $type, int $id, string $week, int $sections, ?float $progress, int $atRisk, int $inactive): void
    {
        db_connect()->table('monitor_snapshots')->insert([
            'scope_type' => $type, 'scope_id' => $id, 'term_id' => $this->term, 'week_start' => $week,
            'sections' => $sections, 'avg_progress' => $progress, 'at_risk' => $atRisk, 'inactive' => $inactive,
        ]);
    }

    private function deny(string $role, string $permission): void
    {
        db_connect()->table('role_permissions')->insert(['institution_id' => $this->institution, 'role' => $role, 'permission' => $permission, 'granted' => 0]);
        PermissionMatrix::flush();
    }

    private function deanWhoChairs(): User
    {
        $this->dean->addGroup('chairperson');
        db_connect()->table('chairperson_assignments')->where('chairperson_user_id', $this->chair->id)->update(['status' => 'ended', 'active_marker' => null]);
        db_connect()->table('chairperson_assignments')->insert([
            'department_id' => $this->department, 'chairperson_user_id' => $this->dean->id, 'status' => 'active', 'assigned_at' => date('Y-m-d H:i:s'), 'active_marker' => 1,
        ]);

        return model(UserModel::class)->findById($this->dean->id);
    }

    public function testADeanSeesTheirCollege(): void
    {
        $body = $this->page($this->dean);

        $this->assertStringContainsString('data-scope="college"', $body);
        $this->assertStringContainsString('College CM', $body);
        $this->assertStringContainsString('CMA', $body);
        $this->assertStringContainsString('CMB', $body, 'every program of the college');
        $this->assertStringNotContainsString('data-tabs', $body, 'one role, no tabs');
    }

    public function testAChairpersonSeesTheirProgramOnly(): void
    {
        $body = $this->page($this->chair);

        $this->assertStringContainsString('data-scope="program"', $body);
        $this->assertStringContainsString('CMA101', $body);
        $this->assertStringNotContainsString('CMB101', $body, 'another department stays out');
    }

    public function testADeanWhoChairsGetsBothTabsEachReadAsItsRole(): void
    {
        $both = $this->deanWhoChairs();

        $college = $this->page($both);
        $this->assertStringContainsString('data-tabs', $college);
        $this->assertStringContainsString('data-scope="college"', $college, 'the dean block first (RoleRank)');
        $this->assertStringContainsString('monitor?tab=program', $college);

        $program = $this->page($both, '?tab=program');
        $this->assertStringContainsString('data-scope="program"', $program);
        $this->assertStringNotContainsString('CMB101', $program);
    }

    public function testEachTabAsksItsOwnRolesPermission(): void
    {
        $both = $this->deanWhoChairs();
        $this->deny('dean', 'college.monitor');

        $body = $this->page($both);
        $this->assertStringContainsString('data-scope="program"', $body, 'only the tab still allowed');
        $this->assertStringNotContainsString('data-tabs', $body);

        $this->deny('chairperson', 'program.monitor');
        $none = $this->page($both);
        $this->assertStringContainsString('Nothing to monitor here', $none);
        $this->assertStringNotContainsString('data-scope=', $none);
    }

    public function testADeanWithoutPermissionGetsNoCollegeEvenByAddress(): void
    {
        $this->deny('dean', 'college.monitor');

        $body = $this->page($this->dean, '?tab=college');

        $this->assertStringNotContainsString('data-scope="college"', $body);
        $this->assertStringContainsString('Nothing to monitor here', $body);
    }

    public function testAnInstructorHasNothingToMonitor(): void
    {
        $this->assertStringContainsString('Nothing to monitor here', $this->page(CourseFactory::user('instructor')));
    }

    public function testTheOldPagesMoveHereKeepingTheirQuery(): void
    {
        $this->loggedInAs($this->dean);
        $old = $this->call('GET', '/dean/monitor-college', ['term' => (string) $this->term, 'compare' => 'program'])->response();
        $this->assertSame(301, $old->getStatusCode());
        $this->assertSame(site_url('monitor') . '?tab=college&term=' . $this->term . '&compare=program', $old->getHeaderLine('Location'));

        $drill = $this->call('GET', "/dean/monitor-college/programs/{$this->program}", ['term' => (string) $this->term])->response();
        $this->assertSame(301, $drill->getStatusCode());
        $this->assertSame(site_url('monitor') . '?tab=college&program=' . $this->program . '&compare=course&term=' . $this->term, $drill->getHeaderLine('Location'));

        $this->loggedInAs($this->chair);
        $chair = $this->call('GET', '/chairperson/monitor-program', ['term' => (string) $this->term, 'from' => '2026-09-01'])->response();
        $this->assertSame(301, $chair->getStatusCode());
        $this->assertSame(site_url('monitor') . '?tab=program&term=' . $this->term . '&from=2026-09-01', $chair->getHeaderLine('Location'));
    }

    public function testTheDataEndpointsStayWhereTheyAre(): void
    {
        $this->loggedInAs($this->dean);
        $this->assertSame(200, $this->call('GET', '/dean/api/monitor-college/totals')->response()->getStatusCode());

        $this->loggedInAs($this->chair);
        $this->assertSame(200, $this->call('GET', '/chairperson/api/monitor-program/snapshot')->response()->getStatusCode());
    }

    public function testWithFewerThanTwoSnapshotsThereIsNoTrendYet(): void
    {
        $this->snapshot('college', $this->college, MonitorTrends::weekStart(), 2, 10.0, 0, 2);

        $body = $this->page($this->dean);

        $this->assertStringContainsString('No trend yet', $body);
        $this->assertStringNotContainsString('vs last week', $body);
    }

    public function testWithTwoSnapshotsEachCardShowsTheChangeAndATrendLine(): void
    {
        $thisWeek = MonitorTrends::weekStart();
        $lastWeek = date('Y-m-d', strtotime($thisWeek . ' -7 days'));
        $this->snapshot('college', $this->college, date('Y-m-d', strtotime($thisWeek . ' -14 days')), 1, null, 0, 0);
        $this->snapshot('college', $this->college, $lastWeek, 1, null, 3, 0);

        $body = $this->page($this->dean);

        $this->assertStringNotContainsString('No trend yet', $body);
        $this->assertStringContainsString('Up 1 vs last week', $body, 'two sections now, one a week ago');
        $this->assertStringContainsString('Down 3 vs last week', $body, 'no one at risk now, three a week ago');
        $this->assertStringContainsString('data-sparkline', $body);
        $this->assertMatchesRegularExpression('/<svg[^>]*data-sparkline[^>]*role="img"/', $body);
    }

    public function testATrendIsKeptForTheChairsProgramToo(): void
    {
        $thisWeek = MonitorTrends::weekStart();
        $this->snapshot('program', $this->program, date('Y-m-d', strtotime($thisWeek . ' -14 days')), 3, null, 0, 0);
        $this->snapshot('program', $this->program, date('Y-m-d', strtotime($thisWeek . ' -7 days')), 3, null, 0, 0);

        $this->assertStringContainsString('Down 2 vs last week', $this->page($this->chair));
    }

    public function testTrendsNeverReadAnotherCollegesProgram(): void
    {
        $other   = DeanFactory::college('CX', $this->institution);
        $foreign = DeanFactory::program(DeanFactory::department($other['college'], 'CX'), 'CX');
        $sql     = [];
        $listen  = static function ($query) use (&$sql): void {
            $sql[] = (string) $query;
        };

        \CodeIgniter\Events\Events::on('DBQuery', $listen);
        $this->page($this->dean, '?program=' . $foreign);
        $this->page($this->dean, '?program=' . $this->program);
        \CodeIgniter\Events\Events::removeListener('DBQuery', $listen);

        $reads = array_values(array_filter($sql, static fn (string $q): bool => str_contains($q, 'monitor_snapshots')));

        $this->assertCount(1, $reads, 'only the own program has its trend read');
        $this->assertStringContainsString((string) $this->program, $reads[0]);
    }

    public function testAPageOpenedOnTheCurrentTermIsNotNarrowedByItsOwnLinks(): void
    {
        $opened = html_entity_decode($this->page($this->dean));

        // The page's own navigation (sort, Compare and Measure pills, pages): links back to /monitor itself.
        preg_match_all('/href="(' . preg_quote(site_url('monitor?'), '/') . '[^"]*)"/', $opened, $links);
        $this->assertNotEmpty($links[1]);

        foreach ($links[1] as $href) {
            $this->assertStringNotContainsString('term=', $href, 'the term the page picked stays out of its links');
        }

        // The export takes what is on screen, the current term included.
        $this->assertMatchesRegularExpression('#href="[^"]*dean/reports/export/monitor\?[^"]*term=' . $this->term . '#', $opened);

        $this->assertDoesNotMatchRegularExpression('#>\s*Clear\s*<#', $opened, 'nothing to clear');

        $chosen = html_entity_decode($this->page($this->dean, '?term=' . $this->term));
        $this->assertStringContainsString('term=' . $this->term, $chosen, 'a term the person chose is kept');
        $this->assertMatchesRegularExpression('#>\s*Clear\s*<#', $chosen);
    }

    public function testOneProgramOfTheCollegeIsNamedInTheDescription(): void
    {
        $body = html_entity_decode($this->page($this->dean, '?program=' . $this->program));

        $this->assertStringContainsString('College CM · Program CMA: how the sections of this program are doing.', $body);
    }

    public function testCompareIsABarChartWithItsTableOneClickAway(): void
    {
        $body = $this->page($this->dean, '?compare=program');

        $this->assertStringContainsString('data-compare-chart', $body);
        $this->assertMatchesRegularExpression('/<button[^>]*data-compare-toggle[^>]*aria-pressed="false"/', $body);
        $this->assertStringContainsString('Show as table', $body);
        $this->assertStringContainsString('data-college-comparison', $body, 'the table is on the page for the toggle');
        $this->assertMatchesRegularExpression('/data-college-comparison.*?data-phone-rows/s', $body, 'the table is the data-table, with phone rows');
    }

    public function testADeanWithoutACollegeSeesWhoCanFixIt(): void
    {
        db_connect()->table('dean_assignments')->where('dean_user_id', $this->dean->id)->update(['status' => 'ended', 'active_marker' => null]);

        $body = $this->page($this->dean);

        $this->assertStringNotContainsString('data-scope="college"', $body);
        $this->assertStringContainsString('You are not assigned to a college yet', $body);
    }
}
