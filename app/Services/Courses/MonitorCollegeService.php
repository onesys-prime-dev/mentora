<?php

declare(strict_types=1);

namespace App\Services\Courses;

use CodeIgniter\Shield\Entities\User;

/**
 * Monitor College: the chairperson's Monitor Program numbers for a whole
 * college, compared per department and per program.
 *
 * Nothing here recalculates a metric: the offerings, completion, grades,
 * grading turnaround and at-risk list come from MonitorProgramService (the same
 * calculations the chairperson's page and the institution's reports use), over
 * the programs under the dean's college. This class only groups them. Every
 * average is weighted by what it averages (students, graded submissions), so a
 * group's figure is the figure over all its people and work, not an average of
 * averages. Two columns are new here: grading progress (work graded out of work
 * submitted) and last activity (the latest content update, announcement or
 * grading).
 */
class MonitorCollegeService
{
    public function __construct(
        private readonly MonitorProgramService $monitor = new MonitorProgramService(),
        private readonly DeanAccessService $access = new DeanAccessService(),
        // The scope's programs when it is not the user's college: a chairperson's programs, or one program (the weekly snapshot).
        private readonly ?array $programs = null,
    ) {
    }

    /**
     * The programs in scope: the dean's college, narrowed by the department and
     * program filters. A program or department outside the college narrows to
     * nothing, never to someone else's data.
     *
     * @return list<int>
     */
    public function programIds(?User $user, MonitorCollegeFilters $filters): array
    {
        $ids = $this->scopeProgramIds($user);

        if ($filters->programId !== null) {
            $ids = in_array($filters->programId, $ids, true) ? [$filters->programId] : [];
        }

        if ($filters->departmentId !== null && $ids !== []) {
            $ids = array_map('intval', array_column(
                db_connect()->table('programs')->select('id')->where('department_id', $filters->departmentId)->whereIn('id', $ids)->get()->getResultArray(),
                'id'
            ));
        }

        return $ids;
    }

    /**
     * The college's audit log: what chairpersons changed in the college's courses, newest
     * first, within the filters: who did it, what, when and as which role. Whoever took the
     * action; the college's offerings are the boundary.
     *
     * @return array{rows: list<array<string, mixed>>, total: int}
     */
    public function auditLog(User $user, MonitorCollegeFilters $filters, int $page = 1, int $perPage = 10, ?int $actor = null): array
    {
        $offeringRows = $this->monitor->offeringRowsForPrograms($this->programIds($user, $filters), $filters->base);

        return $this->monitor->auditEntries($actor, $offeringRows, $filters->base, $page, $perPage);
    }

    /**
     * What each instructor of the college did in the filtered scope: sections, content updates,
     * announcements and grading turnaround (weighted by work graded). An instructor teaching in
     * two colleges only counts the sections of the dean's own. Sections without an instructor
     * are left out; most active first, then by name so the order is stable.
     *
     * @return list<array{instructor_id: int, name: string, sections: int, content_updates: int, announcements: int, graded_count: int, avg_grading_turnaround_hours: ?float}>
     */
    public function instructorActivity(User $user, MonitorCollegeFilters $filters): array
    {
        $offeringRows = $this->monitor->offeringRowsForPrograms($this->programIds($user, $filters), $filters->base);
        $activity     = $this->monitor->instructorActivity(
            array_map(static fn (array $row): int => (int) $row['offering_id'], $offeringRows),
            $filters->base
        );

        $byInstructor = [];

        foreach ($offeringRows as $row) {
            if (empty($row['instructor_id'])) {
                continue;
            }

            $id = (int) $row['instructor_id'];
            $a  = $activity[(int) $row['offering_id']] ?? null;

            $byInstructor[$id] ??= [
                'instructor_id' => $id, 'name' => trim((string) ($row['instructor_name'] ?? '')) ?: 'Unnamed instructor',
                'sections' => 0, 'content_updates' => 0, 'announcements' => 0, 'graded_count' => 0, 'turnaround_sum' => 0.0,
            ];

            $byInstructor[$id]['sections']++;
            $byInstructor[$id]['content_updates'] += $a['content_updates'] ?? 0;
            $byInstructor[$id]['announcements']   += $a['announcements'] ?? 0;

            if ($a !== null && $a['avg_grading_turnaround_hours'] !== null && $a['graded_count'] > 0) {
                $byInstructor[$id]['graded_count']    += $a['graded_count'];
                $byInstructor[$id]['turnaround_sum']  += $a['avg_grading_turnaround_hours'] * $a['graded_count'];
            }
        }

        $rows = array_map(static function (array $i): array {
            $sum = $i['turnaround_sum'];
            unset($i['turnaround_sum']);

            return $i + ['avg_grading_turnaround_hours' => $i['graded_count'] === 0 ? null : round($sum / $i['graded_count'], 1)];
        }, array_values($byInstructor));

        usort($rows, static function (array $a, array $b): int {
            $left  = $a['content_updates'] + $a['announcements'] + $a['graded_count'];
            $right = $b['content_updates'] + $b['announcements'] + $b['graded_count'];

            return $right <=> $left ?: strcasecmp($a['name'], $b['name']);
        });

        return $rows;
    }

    /**
     * The terms the college's courses run in, for the term filter.
     *
     * @return list<array<string, mixed>>
     */
    public function terms(?User $user): array
    {
        return $this->monitor->termsForPrograms($this->scopeProgramIds($user));
    }

    /** @return list<int> the scope's programs before any filter: the given ones, else the user's college's */
    private function scopeProgramIds(?User $user): array
    {
        return $this->programs ?? ($user === null ? [] : $this->access->programIds($user));
    }

    /**
     * Everything the page shows.
     *
     * @return array{
     *     totals: array<string, mixed>,
     *     groups: list<array<string, mixed>>,
     *     gradeDistribution: array<string, int>,
     *     atRisk: list<array<string, mixed>>,
     * }
     */
    public function overview(?User $user, MonitorCollegeFilters $filters): array
    {
        $programIds   = $this->programIds($user, $filters);
        $offeringRows = $this->monitor->offeringRowsForPrograms($programIds, $filters->base);
        $offeringIds  = array_map(static fn (array $row): int => (int) $row['offering_id'], $offeringRows);

        $facts = [
            'completion' => $this->monitor->enrollmentAndCompletion($offeringIds),
            'grades'     => $this->monitor->grades($offeringIds),
            'activity'   => $this->monitor->instructorActivity($offeringIds, $filters->base),
            'counts'     => $this->gradingCounts($offeringIds, $filters->base),
            'last'       => self::lastActivity($offeringIds),
            'quiet'      => [],
        ];

        // A running section with no content update, announcement or grading for the institution's "inactive" days
        // (the threshold the dashboards use) is inactive; the last activity is the one the Compare table shows.
        $thresholds = (new \App\Services\Institutions\AcademicDefaults())->thresholdsForOfferings($offeringIds);

        foreach ($thresholds as $id => $threshold) {
            $silentBefore       = date('Y-m-d H:i:s', strtotime('-' . $threshold['inactiveDays'] . ' days'));
            $facts['quiet'][$id] = ($facts['last'][$id] ?? null) === null || $facts['last'][$id] < $silentBefore;
        }

        $facts['overdue'] = self::overdueGrading($thresholds);

        $atRisk = $this->monitor->atRisk($offeringIds);

        $facts['atRiskByOffering'] = [];

        foreach ($atRisk as $student) {
            $facts['atRiskByOffering'][(int) $student['offering_id']] = ($facts['atRiskByOffering'][(int) $student['offering_id']] ?? 0) + 1;
        }

        $distribution = array_fill_keys(array_keys(MonitorProgramService::GRADE_BUCKETS), 0);

        foreach ($facts['grades'] as $grade) {
            foreach ($grade['distribution'] as $bucket => $count) {
                $distribution[$bucket] += $count;
            }
        }

        $labels = [];

        foreach ($offeringRows as $row) {
            $labels[(int) $row['offering_id']] = ['code' => $row['course_code'], 'section' => $row['section_code'], 'title' => $row['course_title']];
        }

        foreach ($atRisk as &$student) {
            $label                  = $labels[(int) $student['offering_id']] ?? [];
            $student['course_code']  = $label['code'] ?? null;
            $student['section_code'] = $label['section'] ?? null;
            $student['slug']         = isset($label['title']) ? url_title((string) $label['title'], '-', true) : null;
        }
        unset($student);

        return [
            'totals'            => ['name' => 'College'] + $this->metrics($offeringRows, $facts),
            'groups'            => $this->groups($user, $filters, $programIds, $offeringRows, $facts),
            'gradeDistribution' => $distribution,
            'atRisk'            => $atRisk,
        ];
    }

    /**
     * The comparison rows for the chosen grouping, sorted. Every department or program in
     * scope is a row, including one with no courses yet (zeros and dashes, not a missing row).
     *
     * @param list<int>                $programIds
     * @param list<array<string, mixed>> $offeringRows
     * @param array<string, mixed>     $facts
     *
     * @return list<array<string, mixed>>
     */
    private function groups(?User $user, MonitorCollegeFilters $filters, array $programIds, array $offeringRows, array $facts): array
    {
        $db = db_connect();

        if ($filters->compare === 'course') {
            $definitions = array_map(static fn (array $row): array => [
                'id' => (int) $row['offering_id'], 'name' => $row['course_code'] . ' ' . $row['section_code'], 'context' => $row['course_title'],
            ], $offeringRows);
            $key = 'offering_id';
        } elseif ($filters->compare === 'program') {
            $definitions = $programIds === [] ? [] : $db->table('programs p')
                ->select(['p.id', 'p.name', 'sd.name AS context'])
                ->join('departments sd', 'sd.id = p.department_id')
                ->whereIn('p.id', $programIds)->get()->getResultArray();
            $key = 'program_id';
        } else {
            $college     = $this->programs === null && $user !== null ? $this->access->collegeFor($user) : null;
            $scope       = $this->scopeProgramIds($user);
            $definitions = match (true) {
                $college !== null => $db->table('departments')->select(['id', 'name'])->where('college_id', (int) $college['college_id'])->get()->getResultArray(),
                // A chairperson's scope: the departments that hold its programs.
                $this->programs !== null && $scope !== [] => $db->table('departments')->select(['id', 'name'])->whereIn('id', $db->table('programs')->select('department_id')->whereIn('id', $scope))->get()->getResultArray(),
                default => [],
            };

            // Narrowed by a department or a program: only the departments that hold what is in scope.
            if ($filters->departmentId !== null) {
                $definitions = array_filter($definitions, static fn (array $d): bool => (int) $d['id'] === $filters->departmentId);
            } elseif ($filters->programId !== null) {
                $holding     = array_unique(array_map('intval', array_column($offeringRows, 'department_id')));
                $inProgram   = $programIds === [] ? [] : array_map('intval', array_column($db->table('programs')->select('department_id')->whereIn('id', $programIds)->get()->getResultArray(), 'department_id'));
                $definitions = array_filter($definitions, static fn (array $d): bool => in_array((int) $d['id'], array_merge($holding, $inProgram), true));
            }

            $key = 'department_id';
        }

        $rows = [];

        foreach ($definitions as $definition) {
            $members = array_values(array_filter($offeringRows, static fn (array $row): bool => (int) $row[$key] === (int) $definition['id']));

            $rows[] = ['id' => (int) $definition['id'], 'name' => (string) $definition['name'], 'context' => $definition['context'] ?? null] + $this->metrics($members, $facts);
        }

        return RowSort::by($rows, $filters->sort, $filters->dir);
    }

    /**
     * One group's numbers, from its offerings. Averages are weighted by what they average.
     *
     * @param list<array<string, mixed>> $rows
     * @param array<string, mixed>       $facts
     *
     * @return array<string, mixed>
     */
    private function metrics(array $rows, array $facts): array
    {
        $students = 0;
        $instructors = [];
        $completionSum = 0.0;
        $completionWeight = 0;
        $gradeSum = 0.0;
        $gradeWeight = 0;
        $turnaroundSum = 0.0;
        $turnaroundWeight = 0;
        $submitted = 0;
        $graded = 0;
        $atRisk = 0;
        $overdue = 0;
        $inactive = 0;
        $last = null;

        foreach ($rows as $row) {
            $id = (int) $row['offering_id'];

            $students += (int) ($facts['completion'][$id]['enrolled'] ?? $row['enrolled']);

            if (! empty($row['instructor_id'])) {
                $instructors[(int) $row['instructor_id']] = true;
            }

            $completion = $facts['completion'][$id] ?? null;

            if ($completion !== null && $completion['completion_percentage'] !== null && $completion['enrolled'] > 0) {
                $completionSum    += $completion['completion_percentage'] * $completion['enrolled'];
                $completionWeight += $completion['enrolled'];
            }

            $grade = $facts['grades'][$id] ?? null;

            if ($grade !== null && $grade['average_percentage'] !== null && $grade['graded_count'] > 0) {
                $gradeSum    += $grade['average_percentage'] * $grade['graded_count'];
                $gradeWeight += $grade['graded_count'];
            }

            $activity = $facts['activity'][$id] ?? null;

            if ($activity !== null && $activity['avg_grading_turnaround_hours'] !== null && $activity['graded_count'] > 0) {
                $turnaroundSum    += $activity['avg_grading_turnaround_hours'] * $activity['graded_count'];
                $turnaroundWeight += $activity['graded_count'];
            }

            $submitted += $facts['counts'][$id]['submitted'] ?? 0;
            $graded    += $facts['counts'][$id]['graded'] ?? 0;
            $atRisk    += $facts['atRiskByOffering'][$id] ?? 0;
            // Running sections only, as Inactive and Needs you count them.
            $overdue   += ($row['offering_status'] ?? null) === 'active' ? ($facts['overdue'][$id] ?? 0) : 0;
            $inactive  += ($row['offering_status'] ?? null) === 'active' && ($facts['quiet'][$id] ?? false) ? 1 : 0;

            $when = $facts['last'][$id] ?? null;

            if ($when !== null && ($last === null || $when > $last)) {
                $last = $when;
            }
        }

        return [
            'courses'          => count($rows),
            'instructors'      => count($instructors),
            'students'         => $students,
            'completion'       => $completionWeight === 0 ? null : round($completionSum / $completionWeight, 1),
            'average_grade'    => $gradeWeight === 0 ? null : round($gradeSum / $gradeWeight, 1),
            'grading_progress' => $submitted === 0 ? null : round($graded / $submitted * 100, 1),
            'turnaround'       => $turnaroundWeight === 0 ? null : round($turnaroundSum / $turnaroundWeight, 1),
            'overdue_grading'  => $overdue,
            'at_risk'          => $atRisk,
            'inactive'         => $inactive,
            'last_activity'    => $last,
        ];
    }

    /**
     * Work submitted and work graded, per offering, for what was submitted in the date range.
     *
     * @param list<int> $offeringIds
     *
     * @return array<int, array{submitted: int, graded: int}>
     */
    private function gradingCounts(array $offeringIds, MonitorProgramFilters $filters): array
    {
        if ($offeringIds === []) {
            return [];
        }

        $builder = db_connect()->table('assessment_submissions s')
            ->select(['cm.offering_id', 'COUNT(*) AS submitted', 'SUM(CASE WHEN s.is_graded = 1 THEN 1 ELSE 0 END) AS graded'], false)
            ->join('assessments a', 'a.id = s.assessment_id')
            ->join('course_modules cm', 'cm.id = a.module_id')
            ->whereIn('cm.offering_id', $offeringIds)
            ->where('s.submitted_at IS NOT NULL', null, false);

        if ($filters->fromTimestamp() !== null) {
            $builder->where('s.submitted_at >=', $filters->fromTimestamp());
        }

        if ($filters->untilTimestamp() !== null) {
            $builder->where('s.submitted_at <', $filters->untilTimestamp());
        }

        $counts = [];

        foreach ($builder->groupBy('cm.offering_id')->get()->getResultArray() as $row) {
            $counts[(int) $row['offering_id']] = ['submitted' => (int) $row['submitted'], 'graded' => (int) $row['graded']];
        }

        return $counts;
    }

    /**
     * Work handed in more than each section's overdueGradingDays ago and still not graded (UngradedWork, the
     * definition Needs you counts), in sections whose term has begun.
     *
     * @param array<int, array{overdueGradingDays: int}> $thresholds offering id => its thresholds
     *
     * @return array<int, int> offering id => pieces overdue
     */
    private static function overdueGrading(array $thresholds): array
    {
        $begun  = array_flip(\App\Models\Courses\OfferingDetail::started(array_keys($thresholds)));
        $byDays = [];

        foreach ($thresholds as $id => $threshold) {
            if (isset($begun[$id])) {
                $byDays[$threshold['overdueGradingDays']][] = $id;
            }
        }

        $counts = [];

        foreach ($byDays as $days => $ids) {
            $counts += UngradedWork::countByOffering($ids, date('Y-m-d H:i:s', strtotime('-' . $days . ' days')));
        }

        return $counts;
    }

    /**
     * The latest content update, announcement or grading of each offering (not limited to the date range).
     *
     * @param list<int> $offeringIds
     *
     * @return array<int, string>
     */
    public static function lastActivity(array $offeringIds): array
    {
        if ($offeringIds === []) {
            return [];
        }

        $db   = db_connect();
        $last = [];

        $sources = [
            $db->table('course_modules')->select(['offering_id', 'MAX(updated_at) AS at'])->whereIn('offering_id', $offeringIds)->groupBy('offering_id'),
            $db->table('announcements')->select(['offering_id', 'MAX(created_at) AS at'])->whereIn('offering_id', $offeringIds)->groupBy('offering_id'),
            $db->table('assessment_submissions s')->select(['cm.offering_id', 'MAX(s.graded_at) AS at'], false)
                ->join('assessments a', 'a.id = s.assessment_id')->join('course_modules cm', 'cm.id = a.module_id')
                ->whereIn('cm.offering_id', $offeringIds)->groupBy('cm.offering_id'),
        ];

        foreach ($sources as $query) {
            foreach ($query->get()->getResultArray() as $row) {
                $at = $row['at'];

                if ($at !== null && ($last[(int) $row['offering_id']] ?? '') < $at) {
                    $last[(int) $row['offering_id']] = $at;
                }
            }
        }

        return $last;
    }
}
