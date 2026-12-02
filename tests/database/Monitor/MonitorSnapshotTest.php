<?php

declare(strict_types=1);

use App\Services\Courses\MonitorCollegeFilters;
use App\Services\Courses\MonitorCollegeService;
use App\Services\Courses\MonitorTrends;
use App\Services\Monitoring\CrontabBlock;
use App\Services\Monitoring\ScheduledJobs;
use CodeIgniter\Database\Exceptions\DatabaseException;
use CodeIgniter\Shield\Entities\User;
use Tests\Support\CourseFactory;
use Tests\Support\DatabaseTestCase;
use Tests\Support\DeanFactory;

/**
 * `spark monitor:snapshot` (D29): once a week, one row per program and per college with a current term, holding
 * the four numbers the Monitor page shows for it, from the page's own service. Running it again in the same week
 * updates that row; it never adds a second one and writes nothing else.
 *
 * @internal
 */
final class MonitorSnapshotTest extends DatabaseTestCase
{
    protected bool $isolateTests = true;

    private int $college;
    private int $programA;
    private int $programB;
    private int $programEmpty;
    private int $term;
    private int $offering;
    private User $dean;

    protected function setUp(): void
    {
        parent::setUp();

        $home               = DeanFactory::college('SN');
        $this->college      = $home['college'];
        $department         = DeanFactory::department($this->college, 'SN');
        $this->programA     = DeanFactory::program($department, 'SNA');
        $this->programB     = DeanFactory::program($department, 'SNB');
        $this->programEmpty = DeanFactory::program($department, 'SNE');
        // A term that contains today, whatever day the suite runs.
        $this->term     = DeanFactory::term($home['institution'], 'Now', date('Y-m-d', strtotime('-30 days')));
        $this->offering = DeanFactory::offering($this->programA, $this->term, 'SN101');
        DeanFactory::offering($this->programB, $this->term, 'SN201');
        $this->dean = DeanFactory::dean($home['institution'], $this->college);

        CourseFactory::items(CourseFactory::unit(CourseFactory::module($this->offering)), [['title' => 'One'], ['title' => 'Two']]);
        CourseFactory::enroll($this->offering, CourseFactory::user('student'));
    }

    private function snap(): string
    {
        ob_start();
        command('monitor:snapshot');

        return (string) ob_get_clean();
    }

    /** @return list<array<string, mixed>> */
    private function rows(): array
    {
        return db_connect()->table('monitor_snapshots')->orderBy('scope_type')->orderBy('scope_id')->get()->getResultArray();
    }

    public function testItWritesOneRowPerScopeForThisWeek(): void
    {
        $this->snap();

        $scopes = array_map(static fn (array $r): string => $r['scope_type'] . ':' . $r['scope_id'], $this->rows());

        $this->assertSame(['college:' . $this->college, 'program:' . $this->programA, 'program:' . $this->programB], $scopes, 'a program without a term has nothing to snapshot');

        foreach ($this->rows() as $row) {
            $this->assertSame($this->term, (int) $row['term_id']);
            $this->assertSame(MonitorTrends::weekStart(), $row['week_start']);
        }
    }

    public function testTheWeekStartsOnMonday(): void
    {
        $this->assertSame('2026-11-23', MonitorTrends::weekStart(new DateTimeImmutable('2026-11-28 15:00')), 'a Saturday belongs to the week of the Monday before');
        $this->assertSame('2026-11-23', MonitorTrends::weekStart(new DateTimeImmutable('2026-11-23 00:00')));
        $this->assertSame('2026-11-23', MonitorTrends::weekStart(new DateTimeImmutable('2026-11-29 23:59')), 'Sunday ends the week');

        $this->snap();

        $this->assertSame('1', date('N', strtotime($this->rows()[0]['week_start'])));
    }

    public function testRunningTwiceInAWeekUpdatesAndNeverDuplicates(): void
    {
        $this->snap();
        $before = $this->rows();

        DeanFactory::offering($this->programA, $this->term, 'SN102');
        $this->snap();

        $after = $this->rows();
        $this->assertCount(count($before), $after);
        $this->assertSame((int) $before[0]['sections'] + 1, (int) $after[0]['sections'], 'the college row now counts the new section');
        $this->assertSame(array_column($before, 'id'), array_column($after, 'id'), 'the same rows, updated in place');
    }

    public function testTheUniqueKeyRefusesASecondRowForTheSameWeek(): void
    {
        $this->snap();
        $row = $this->rows()[0];
        unset($row['id']);

        try {
            $inserted = db_connect()->table('monitor_snapshots')->insert($row);
        } catch (DatabaseException) {
            $inserted = false;
        }

        $this->assertFalse($inserted);
        $this->assertCount(1, db_connect()->table('monitor_snapshots')->where(['scope_type' => $row['scope_type'], 'scope_id' => $row['scope_id']])->get()->getResultArray());
    }

    public function testTheNumbersAreThePagesOwn(): void
    {
        $this->snap();

        $filters = MonitorCollegeFilters::fromInput(['term' => (string) $this->term]);
        $college = (new MonitorCollegeService())->overview($this->dean, $filters)['totals'];
        $program = (new MonitorCollegeService(programs: [$this->programA]))->overview(null, $filters)['totals'];

        $byScope = [];

        foreach ($this->rows() as $row) {
            $byScope[$row['scope_type'] . ':' . $row['scope_id']] = $row;
        }

        foreach (['college:' . $this->college => $college, 'program:' . $this->programA => $program] as $key => $totals) {
            $expected = MonitorTrends::fromTotals($totals);
            $row      = $byScope[$key];

            $this->assertSame($expected['sections'], (int) $row['sections'], $key);
            $this->assertSame($expected['avg_progress'], $row['avg_progress'] === null ? null : (float) $row['avg_progress'], $key);
            $this->assertSame($expected['at_risk'], (int) $row['at_risk'], $key);
            $this->assertSame($expected['inactive'], (int) $row['inactive'], $key);
        }

        $this->assertSame(2, (int) $byScope['college:' . $this->college]['sections']);
        $this->assertSame(2, (int) $byScope['college:' . $this->college]['inactive'], 'nothing changed in either section lately');
    }

    public function testItWritesNoOtherTable(): void
    {
        $db     = db_connect();
        $counts = static function () use ($db): array {
            $out = [];

            foreach ($db->listTables() as $table) {
                // The snapshot itself, and the scheduled jobs' heartbeat (a setting) every job records.
                if (in_array($table, [$db->DBPrefix . 'monitor_snapshots', $db->DBPrefix . 'settings'], true)) {
                    continue;
                }

                $out[$table] = $db->table($table)->countAllResults();
            }

            return $out;
        };

        $before = $counts();
        $this->snap();

        $this->assertSame($before, $counts());
        $this->assertNotSame([], $this->rows());
    }

    public function testItIsAWeeklyScheduledJob(): void
    {
        $this->assertArrayHasKey('monitor:snapshot', ScheduledJobs::JOBS);
        $this->assertSame([], CrontabBlock::missing(CrontabBlock::render(CrontabBlock::template(), '/site', 'php')));
        $this->assertMatchesRegularExpression('/^\S+\s+\S+\s+\*\s+\*\s+1\s+cd .*spark monitor:snapshot/m', CrontabBlock::template(), 'once a week, on Monday');

        $this->snap();

        $this->assertNotNull(ScheduledJobs::lastRun('monitor:snapshot'));
    }

    public function testOneScopeThatThrowsDoesNotStopTheRunOrTheHeartbeat(): void
    {
        $bad    = $this->programA;
        $trends = new class ($bad) extends MonitorTrends {
            public function __construct(private int $bad)
            {
            }

            protected function snapshotScope(string $type, int $id, array $programIds, string $week): bool
            {
                if ($type === 'program' && $id === $this->bad) {
                    throw new RuntimeException('boom');
                }

                return parent::snapshotScope($type, $id, $programIds, $week);
            }
        };

        $command = new class (service('logger'), service('commands'), $trends) extends \App\Commands\MonitorSnapshot {
            public function __construct($logger, $commands, private MonitorTrends $trends)
            {
                parent::__construct($logger, $commands);
            }

            protected function trends(): MonitorTrends
            {
                return $this->trends;
            }
        };

        ob_start();
        $code = $command->run([]);
        ob_get_clean();

        $scopes = array_map(static fn (array $r): string => $r['scope_type'] . ':' . $r['scope_id'], $this->rows());

        $this->assertSame(['college:' . $this->college, 'program:' . $this->programB], $scopes, 'the other scopes are kept');
        $this->assertCount(1, $trends->failed);
        $this->assertStringContainsString('program ' . $bad, $trends->failed[0], 'the failure is reported (the command prints each one)');
        $this->assertSame(EXIT_ERROR, $code);
        $this->assertNotNull(ScheduledJobs::lastRun('monitor:snapshot'), 'the heartbeat is still written');
    }
}
