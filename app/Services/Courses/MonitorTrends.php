<?php

declare(strict_types=1);

namespace App\Services\Courses;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Monitor's week-over-week trends (D29). Once a week `spark monitor:snapshot` keeps, for every college and every
 * program with a current term, the four numbers the Monitor page's metric cards show: sections, average progress
 * (completion), students at risk and inactive sections. They come from MonitorCollegeService, the page's own
 * service, so a trend can never disagree with the card above it. The page compares today's number with last
 * week's snapshot and draws the weeks kept as a small line.
 */
class MonitorTrends
{
    public const METRICS = ['sections', 'avg_progress', 'at_risk', 'inactive'];

    /** How many weeks a trend line shows. */
    private const WEEKS = 8;

    /** @var list<string> the scopes the last snapshotAll() could not keep, with why */
    public array $failed = [];

    /** The Monday of the week $now falls in (the app's time zone), as Y-m-d: a week runs Monday to Sunday. */
    public static function weekStart(?DateTimeImmutable $now = null): string
    {
        $now ??= new DateTimeImmutable('now', new DateTimeZone(config('App')->appTimezone));

        return $now->modify('monday this week')->format('Y-m-d');
    }

    /**
     * These sections narrowed to the term Monitor opens on (currentTermId of the scope's terms; all when there is
     * none), so a home count and the Monitor list its link opens agree.
     *
     * @param list<int>                  $offeringIds
     * @param list<array<string, mixed>> $terms the scope's terms, as MonitorCollegeService::terms gives them
     *
     * @return list<int>
     */
    public static function inCurrentTerm(array $offeringIds, array $terms): array
    {
        $term = self::currentTermId($terms);

        if ($term === null || $offeringIds === []) {
            return $offeringIds;
        }

        return array_map('intval', array_column(db_connect()->table('course_offerings')->select('id')
            ->whereIn('id', $offeringIds)->where('term_id', $term)->get()->getResultArray(), 'id'));
    }

    /**
     * The current term among a scope's terms (newest first, as termsForPrograms gives them): the one containing
     * today, else the one that began most recently (as ProfileReader and RoleConflicts pick it), else none.
     *
     * @param list<array<string, mixed>> $terms
     */
    public static function currentTermId(array $terms, ?string $today = null): ?int
    {
        $today ??= date('Y-m-d');
        $begun   = array_values(array_filter($terms, static fn (array $t): bool => (string) $t['start_date'] <= $today));

        foreach ($begun as $term) {
            if (($term['end_date'] ?? null) === null || (string) $term['end_date'] >= $today) {
                return (int) $term['id'];
            }
        }

        return isset($begun[0]) ? (int) $begun[0]['id'] : null;
    }

    /**
     * The four snapshot numbers out of MonitorCollegeService's totals.
     *
     * @param array<string, mixed> $totals
     *
     * @return array{sections: int, avg_progress: ?float, at_risk: int, inactive: int}
     */
    public static function fromTotals(array $totals): array
    {
        return [
            'sections'     => (int) ($totals['courses'] ?? 0),
            'avg_progress' => isset($totals['completion']) ? (float) $totals['completion'] : null,
            'at_risk'      => (int) ($totals['at_risk'] ?? 0),
            'inactive'     => (int) ($totals['inactive'] ?? 0),
        ];
    }

    /**
     * Writes this week's row for every college and program that has a current term, replacing the row it wrote
     * earlier this week. Writes nothing else.
     *
     * @return int the rows written
     */
    public function snapshotAll(?DateTimeImmutable $now = null): int
    {
        $db      = db_connect();
        $week    = self::weekStart($now);
        $written = 0;
        $scopes  = [];

        $byCollege = [];

        foreach ($db->table('programs p')->select(['p.id', 'sd.college_id'])->join('departments sd', 'sd.id = p.department_id')->orderBy('p.id')->get()->getResultArray() as $row) {
            $byCollege[(int) $row['college_id']][] = (int) $row['id'];
            $scopes[] = ['program', (int) $row['id'], [(int) $row['id']]];
        }

        foreach ($byCollege as $collegeId => $programIds) {
            $scopes[] = ['college', $collegeId, $programIds];
        }

        $this->failed = [];

        foreach ($scopes as [$type, $id, $programIds]) {
            // One bad scope is logged and skipped; the others are still kept.
            try {
                $written += $this->snapshotScope($type, $id, $programIds, $week) ? 1 : 0;
            } catch (\Throwable $e) {
                $this->failed[] = "{$type} {$id}: " . $e->getMessage();
                log_message('error', "monitor:snapshot skipped {$type} {$id}: " . $e->getMessage());
            }
        }

        return $written;
    }

    /**
     * @param list<int> $programIds
     *
     * @return bool whether a row was kept (false: the scope has no current term)
     */
    protected function snapshotScope(string $type, int $id, array $programIds, string $week): bool
    {
        $db      = db_connect();
        $service = new MonitorCollegeService(programs: $programIds);
        $termId  = self::currentTermId($service->terms(null));

        if ($termId === null) {
            return false;
        }

        $totals = $service->overview(null, new MonitorCollegeFilters(new MonitorProgramFilters(termId: $termId)))['totals'];
        $key    = ['scope_type' => $type, 'scope_id' => $id, 'term_id' => $termId, 'week_start' => $week];
        $row    = $db->table('monitor_snapshots')->select('id')->where($key)->get()->getRow('id');

        if ($row === null) {
            $db->table('monitor_snapshots')->insert($key + self::fromTotals($totals));
        } else {
            $db->table('monitor_snapshots')->where('id', (int) $row)->update(self::fromTotals($totals));
        }

        return true;
    }

    /**
     * The scope's kept weeks for a term, oldest first (the last WEEKS of them).
     *
     * @return list<array<string, mixed>>
     */
    public function history(string $scopeType, int $scopeId, int $termId): array
    {
        return array_reverse(db_connect()->table('monitor_snapshots')
            ->where(['scope_type' => $scopeType, 'scope_id' => $scopeId, 'term_id' => $termId])
            ->orderBy('week_start', 'DESC')->limit(self::WEEKS)->get()->getResultArray());
    }

    /**
     * Whether any weekly snapshot is kept yet for these programs, in this term when one is given (the Courses
     * at-risk toggle reads them).
     *
     * @param list<int> $programIds
     */
    public static function keptFor(array $programIds, ?int $termId = null): bool
    {
        if ($programIds === []) {
            return false;
        }

        $builder = db_connect()->table('monitor_snapshots')->where('scope_type', 'program')->whereIn('scope_id', $programIds);

        if ($termId !== null) {
            $builder->where('term_id', $termId);
        }

        return $builder->countAllResults() > 0;
    }

    /**
     * A WHERE condition for an offering query (joins courses and course_offerings): the offering's program counted
     * students at risk in the latest snapshot kept for the offering's term. Snapshots are kept per program, so
     * every section of such a program matches; nothing is computed live.
     */
    public static function atRiskSql(): string
    {
        return "EXISTS (SELECT 1 FROM monitor_snapshots ms
                 WHERE ms.scope_type = 'program' AND ms.scope_id = courses.program_id
                   AND ms.term_id = course_offerings.term_id AND ms.at_risk > 0
                   AND ms.week_start = (SELECT MAX(latest.week_start) FROM monitor_snapshots latest
                                         WHERE latest.scope_type = 'program' AND latest.scope_id = ms.scope_id
                                           AND latest.term_id = ms.term_id))";
    }

    /**
     * Each card's trend: the change from last week's snapshot to today's number, and the line through the weeks
     * kept before this one plus today. No trend (null) while fewer than two snapshots are kept.
     *
     * @param array<string, mixed>       $totals  MonitorCollegeService's totals, today
     * @param list<array<string, mixed>> $history history()
     *
     * @return array<string, array{change: ?float, points: list<float>}>|null by metric
     */
    public static function cards(array $totals, array $history, ?string $thisWeek = null): ?array
    {
        $thisWeek ??= self::weekStart();
        $earlier    = array_values(array_filter($history, static fn (array $row): bool => (string) $row['week_start'] < $thisWeek));

        if (count($history) < 2 || $earlier === []) {
            return null;
        }

        $live  = self::fromTotals($totals);
        $cards = [];

        foreach (self::METRICS as $metric) {
            $before = end($earlier)[$metric];
            $points = array_map('floatval', array_values(array_filter(array_column($earlier, $metric), static fn ($v): bool => $v !== null)));

            if ($live[$metric] !== null) {
                $points[] = (float) $live[$metric];
            }

            $cards[$metric] = [
                'change' => $before === null || $live[$metric] === null ? null : round((float) $live[$metric] - (float) $before, 1),
                'points' => $points,
            ];
        }

        return $cards;
    }
}
