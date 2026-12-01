<?php

declare(strict_types=1);

use App\Services\Admin\PermissionMatrix;
use App\Services\Courses\ChairpersonCourseSearch;
use App\Services\Courses\DeanCourseSearch;
use App\Services\Courses\MonitorTrends;
use CodeIgniter\Events\Events;
use CodeIgniter\Shield\Entities\User;
use CodeIgniter\Shield\Models\UserModel;
use Tests\Support\CourseFactory;
use Tests\Support\DeanFactory;
use Tests\Support\RouteTestCase;

/**
 * R25 (user decision 2): the Courses oversight tabs (My department, My college) get a program filter on
 * My department, a count on each tab, and an at-risk toggle that reads the weekly Monitor snapshot.
 *
 * @internal
 */
final class CombinedCoursesOversightTest extends RouteTestCase
{
    private array $college;
    private int $department;
    private int $programA;
    private int $programB;
    private int $term;

    protected function setUp(): void
    {
        parent::setUp();

        PermissionMatrix::flush();

        $this->college    = DeanFactory::college('OV');
        $this->department = DeanFactory::department($this->college['college'], 'OV');
        $this->programA   = DeanFactory::program($this->department, 'OVA');
        $this->programB   = DeanFactory::program($this->department, 'OVB');
        $this->term       = DeanFactory::term($this->college['institution']);

        DeanFactory::offering($this->programA, $this->term, 'AAA1');
        DeanFactory::offering($this->programA, $this->term, 'AAA2');
        DeanFactory::offering($this->programB, $this->term, 'BBB1');
    }

    protected function tearDown(): void
    {
        PermissionMatrix::flush();

        parent::tearDown();
    }

    private function page(User $user, string $uri): string
    {
        $this->loggedInAs($user);
        $result = $this->get($uri);
        $result->assertStatus(200);

        return (string) $result->getBody();
    }

    /** A chair of the department who also teaches AAA1, so the page has two tabs. */
    private function chairWhoTeaches(): User
    {
        $taught = DeanFactory::offering($this->programA, $this->term, 'TEA1');
        $chair  = DeanFactory::chair($this->department);
        $chair->addGroup('instructor');
        CourseFactory::assignInstructor($taught, $chair);

        return model(UserModel::class)->findById($chair->id);
    }

    private function dean(): User
    {
        return DeanFactory::dean($this->college['institution'], $this->college['college']);
    }

    private function snapshot(int $program, int $atRisk, string $week = '2026-11-23'): void
    {
        db_connect()->table('monitor_snapshots')->insert([
            'scope_type' => 'program', 'scope_id' => $program, 'term_id' => $this->term,
            'week_start' => $week, 'sections' => 2, 'avg_progress' => 50, 'at_risk' => $atRisk, 'inactive' => 0,
        ]);
    }

    /** The count shown on a tab, as the tabs component prints it. */
    private function tabCount(string $html, string $label): ?int
    {
        return preg_match('#>\s*' . preg_quote($label, '#') . '\s*<span[^>]*>(\d+)<span class="sr-only"> courses</span>#', $html, $m) === 1 ? (int) $m[1] : null;
    }

    public function testMyDepartmentHasAProgramFilterThatNarrowsTheList(): void
    {
        $chair = DeanFactory::chair($this->department);

        $all = $this->page($chair, 'courses?tab=department');
        $this->assertMatchesRegularExpression('#<select[^>]*name="program"#', $all);
        $this->assertStringContainsString('Program OVA', $all);
        $this->assertStringContainsString('Program OVB', $all);

        $html = $this->page($chair, 'courses?tab=department&program=' . $this->programB);
        $this->assertStringContainsString('BBB1', $html);
        $this->assertStringNotContainsString('AAA1', $html);
        $this->assertMatchesRegularExpression('#<option value="' . $this->programB . '"\s+selected#', $html);
    }

    public function testTheProgramFilterCannotReachAnotherDepartment(): void
    {
        $other        = DeanFactory::department($this->college['college'], 'OX');
        $otherProgram = DeanFactory::program($other, 'OXP');
        DeanFactory::offering($otherProgram, $this->term, 'XXX1');

        $html = $this->page(DeanFactory::chair($this->department), 'courses?tab=department&program=' . $otherProgram);

        $this->assertStringNotContainsString('XXX1', $html);
        $this->assertStringNotContainsString('Program OXP', $html, 'only the chaired programs are offered');
        $this->assertStringContainsString('No courses match these filters', $html);
    }

    public function testTheDepartmentTabCountMatchesItsList(): void
    {
        $chair = $this->chairWhoTeaches();

        $html = $this->page($chair, 'courses?tab=department');

        $this->assertSame(4, $this->tabCount($html, 'My department'));
        $this->assertStringContainsString('4 courses', $html);
        $this->assertNull($this->tabCount($html, 'Teaching'), 'own-work tabs carry no count');
    }

    public function testTheCollegeTabCountMatchesItsList(): void
    {
        $dean   = $this->dean();
        $taught = DeanFactory::offering($this->programA, $this->term, 'TEA2');
        $dean->addGroup('instructor');
        CourseFactory::assignInstructor($taught, $dean);
        $dean = model(UserModel::class)->findById($dean->id);

        $html = $this->page($dean, 'courses?tab=college');

        $this->assertSame(4, $this->tabCount($html, 'My college'));
        $this->assertStringContainsString('4 courses', $html);
    }

    public function testTabCountsFollowTheSelectedTermAndTheTabsKeepIt(): void
    {
        $chair = $this->chairWhoTeaches();
        $later = DeanFactory::term($this->college['institution'], 'Second', '2027-01-10');
        DeanFactory::offering($this->programB, $later, 'LAT1');

        $html = $this->page($chair, 'courses?tab=department&term=' . $later);

        $this->assertSame(1, $this->tabCount($html, 'My department'));
        $this->assertStringContainsString('1 course match', $html);
        $this->assertStringContainsString('LAT1', $html);
        $this->assertStringContainsString(esc(site_url('courses?tab=department&term=' . $later)), $html, 'the tab keeps the term its count is for');

        $this->assertSame(5, $this->tabCount($this->page($chair, 'courses?tab=teaching'), 'My department'), 'no term chosen: every term');
    }

    public function testAtRiskToggleKeepsOnlyTheSnapshotsAtRiskPrograms(): void
    {
        $this->snapshot($this->programA, 3);
        $this->snapshot($this->programB, 4, '2026-11-16');
        $this->snapshot($this->programB, 0); // B's latest week has no one at risk

        $html = $this->page(DeanFactory::chair($this->department), 'courses?tab=department&at_risk=1');

        $this->assertMatchesRegularExpression('#<input type="checkbox" name="at_risk" value="1"[^>]*checked#', $html);
        $this->assertStringContainsString('Only programs with students at risk', $html);
        $this->assertStringContainsString('AAA1', $html);
        $this->assertStringContainsString('AAA2', $html);
        $this->assertStringNotContainsString('BBB1', $html);
        $this->assertStringNotContainsString('After the first weekly snapshot', $html);
    }

    public function testAtRiskToggleOnMyCollege(): void
    {
        $this->snapshot($this->programB, 2);

        $html = $this->page($this->dean(), 'courses?tab=college&at_risk=1');

        $this->assertStringContainsString('BBB1', $html);
        $this->assertStringNotContainsString('AAA1', $html);
    }

    public function testWithoutASnapshotTheToggleShowsANoteAndDoesNotFilter(): void
    {
        $html = $this->page(DeanFactory::chair($this->department), 'courses?tab=department&at_risk=1');

        $this->assertStringContainsString('At-risk data appears after the first weekly snapshot', $html);
        $this->assertStringContainsString('AAA1', $html);
        $this->assertStringContainsString('BBB1', $html);

        $dean = $this->page($this->dean(), 'courses?tab=college&at_risk=1');
        $this->assertStringContainsString('At-risk data appears after the first weekly snapshot', $dean);
        $this->assertStringContainsString('BBB1', $dean);
    }

    public function testASnapshotOfAnotherTermDoesNotEmptyTheChosenTerm(): void
    {
        $this->snapshot($this->programA, 3);
        $later = DeanFactory::term($this->college['institution'], 'Second', '2027-01-10');
        DeanFactory::offering($this->programB, $later, 'LAT1');

        $html = $this->page(DeanFactory::chair($this->department), 'courses?tab=department&at_risk=1&term=' . $later);

        $this->assertStringContainsString('At-risk data appears after the first weekly snapshot', $html);
        $this->assertStringContainsString('LAT1', $html);
    }

    public function testTheNoteShowsOnlyWhenTheToggleIsOn(): void
    {
        $html = $this->page(DeanFactory::chair($this->department), 'courses?tab=department');

        $this->assertStringNotContainsString('At-risk data appears', $html);
        $this->assertDoesNotMatchRegularExpression('#name="at_risk" value="1"[^>]*checked#', $html);
    }

    public function testAnotherScopesSnapshotDoesNotCount(): void
    {
        $other        = DeanFactory::department($this->college['college'], 'OY');
        $otherProgram = DeanFactory::program($other, 'OYP');
        $this->snapshot($otherProgram, 5);

        $html = $this->page(DeanFactory::chair($this->department), 'courses?tab=department&at_risk=1');

        $this->assertStringContainsString('At-risk data appears after the first weekly snapshot', $html);
        $this->assertStringContainsString('BBB1', $html);
    }

    /** @return list<string> the SQL run by $work */
    private function queriesOf(callable $work): array
    {
        $sql      = [];
        $listener = static function ($query) use (&$sql): void {
            $sql[] = (string) $query->getQuery();
        };

        Events::on('DBQuery', $listener);
        $work();
        Events::removeListener('DBQuery', $listener);

        return $sql;
    }

    public function testTheCountsAreOneCountQueryAndLoadNoRows(): void
    {
        $chair = DeanFactory::chair($this->department);
        $dean  = $this->dean();

        foreach ([[new ChairpersonCourseSearch(), $chair], [new DeanCourseSearch(), $dean]] as [$search, $user]) {
            $count   = null;
            $queries = $this->queriesOf(static function () use ($search, $user, &$count): void {
                $count = $search->count($user, null);
            });

            $offeringQueries = array_values(array_filter($queries, static fn (string $q): bool => str_contains($q, 'course_offerings')));

            $this->assertSame(3, $count);
            $this->assertCount(1, $offeringQueries, $search::class . ': one query over the offerings');
            $this->assertMatchesRegularExpression('/^SELECT COUNT\(\*\)/i', $offeringQueries[0]);
        }
    }

    public function testTheAtRiskSqlReadsOnlyTheLatestWeek(): void
    {
        $this->snapshot($this->programA, 1, '2026-11-16');
        $this->snapshot($this->programA, 0);

        $this->assertTrue(MonitorTrends::keptFor([$this->programA]));
        $this->assertFalse(MonitorTrends::keptFor([999999]));
        $this->assertFalse(MonitorTrends::keptFor([]));
        $this->assertFalse(MonitorTrends::keptFor([$this->programA], $this->term + 1000));
        $this->assertTrue(MonitorTrends::keptFor([$this->programA], $this->term));

        $rows = db_connect()->table('course_offerings')
            ->join('courses', 'courses.id = course_offerings.course_id')
            ->where(MonitorTrends::atRiskSql(), null, false)
            ->countAllResults();

        $this->assertSame(0, $rows);
    }
}
