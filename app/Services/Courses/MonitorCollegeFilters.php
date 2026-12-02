<?php

declare(strict_types=1);

namespace App\Services\Courses;

/**
 * Monitor College's filters, sort and comparison choice, read safely from
 * a query string. The term and date range are Monitor Program's own
 * (MonitorProgramFilters); the college page adds a department, a
 * program, which grouping the comparison table shows, and its sort. Anything
 * not valid is dropped or replaced by its default, so a hand-edited address
 * can never produce an error or an unexpected query.
 */
final class MonitorCollegeFilters
{
    public const COMPARE = ['department', 'program', 'course'];

    /** What the Compare bar chart measures (D29). */
    public const METRICS = ['completion', 'at_risk', 'inactive', 'courses'];

    public const SORTABLE = ['name', 'students', 'completion', 'average_grade', 'grading_progress', 'turnaround', 'overdue_grading', 'at_risk', 'inactive', 'last_activity'];

    public function __construct(
        public readonly MonitorProgramFilters $base = new MonitorProgramFilters(),
        public readonly ?int $departmentId = null,
        public readonly ?int $programId = null,
        public readonly string $compare = 'department',
        public readonly string $sort = 'name',
        public readonly string $dir = 'asc',
        public readonly string $metric = 'completion',
    ) {
    }

    /** @param array<string, mixed> $input usually $request->getGet() */
    public static function fromInput(array $input): self
    {
        $compare = is_string($input['compare'] ?? null) ? $input['compare'] : '';
        $sort    = is_string($input['sort'] ?? null) ? $input['sort'] : '';
        $dir     = is_string($input['dir'] ?? null) ? strtolower($input['dir']) : '';
        $metric  = is_string($input['metric'] ?? null) ? $input['metric'] : '';

        return new self(
            base: MonitorProgramFilters::fromInput($input),
            departmentId: self::positiveInt($input['department'] ?? null),
            programId: self::positiveInt($input['program'] ?? null),
            compare: in_array($compare, self::COMPARE, true) ? $compare : 'department',
            sort: in_array($sort, self::SORTABLE, true) ? $sort : 'name',
            dir: $dir === 'desc' ? 'desc' : 'asc',
            metric: in_array($metric, self::METRICS, true) ? $metric : 'completion',
        );
    }

    /**
     * The filters as query-string parameters, leaving out anything at its
     * default, with $override applied on top. For links that keep the filters.
     *
     * @param array<string, int|string|null> $override
     *
     * @return array<string, int|string>
     */
    public function toQuery(array $override = []): array
    {
        $query = $this->base->toQuery() + [
            'department' => $this->departmentId,
            'program'        => $this->programId,
            'compare'        => $this->compare !== 'department' ? $this->compare : null,
            'sort'           => $this->sort !== 'name' ? $this->sort : null,
            'dir'            => $this->dir !== 'asc' ? $this->dir : null,
            'metric'         => $this->metric !== 'completion' ? $this->metric : null,
        ];

        return array_filter(array_merge($query, $override), static fn ($value) => $value !== null && $value !== '');
    }

    /** True when any filter (not the comparison or sort) narrows the result. */
    public function isFiltered(): bool
    {
        return $this->base->isFiltered() || $this->departmentId !== null || $this->programId !== null;
    }

    /** @param mixed $value */
    private static function positiveInt($value): ?int
    {
        if (is_int($value)) {
            return $value > 0 ? $value : null;
        }

        if (is_string($value) && preg_match('/^\d{1,9}$/', $value) === 1 && (int) $value > 0) {
            return (int) $value;
        }

        return null;
    }
}
