<?php

declare(strict_types=1);

namespace App\Services\Courses;

use App\Models\Assignments\ChairpersonAssignmentModel;
use CodeIgniter\Database\BaseBuilder;
use CodeIgniter\Shield\Entities\User;

/**
 * The chairperson Courses page: every course offering across every
 * department the signed-in chairperson actively chairs, searchable,
 * filterable and sortable. Built on
 * ChairpersonAssignmentModel::chairedOfferingsBuilder(), so a program or
 * course added to their department later shows up here with no
 * further wiring.
 */
class ChairpersonCourseSearch
{
    private const SORT_COLUMNS = [
        'name'            => 'courses.course_code',
        'instructor'      => 'instructor_profiles.last_name',
        'enrollment'      => 'enrolled',
        'recent_activity' => 'recent_activity',
    ];

    protected ChairpersonAssignmentModel $assignments;

    /** @var array<string, bool> atRiskKept() by user and term, so one page asks once */
    private array $kept = [];

    public function __construct()
    {
        $this->assignments = new ChairpersonAssignmentModel();
    }

    /**
     * One page of offerings and the number matching in total.
     *
     * @return array{rows: list<array<string, mixed>>, total: int}
     */
    public function page(User $user, ChairpersonCourseFilters $filters): array
    {
        $total = $this->filtered($user, $filters)->countAllResults();

        $column = self::SORT_COLUMNS[$filters->sort];

        $rows = $this->filtered($user, $filters)
            ->orderBy($column, $filters->dir)
            ->orderBy('course_offerings.id', $filters->dir)
            ->limit($filters->perPage, ($filters->page - 1) * $filters->perPage)
            ->get()
            ->getResultArray();

        // The card's "Class progress" bar; same figure the instructor's card
        // shows, so the two never disagree about a section.
        $progress = (new CourseService())->classProgress($rows);

        foreach ($rows as &$row) {
            $row['progress'] = $progress[(int) $row['offering_id']] ?? 0;
        }
        unset($row);

        return ['rows' => $rows, 'total' => $total];
    }

    /**
     * How many offerings the My department tab holds for a term (null: every term): one COUNT query, no rows.
     */
    public function count(User $user, ?int $termId): int
    {
        return $this->filtered($user, new ChairpersonCourseFilters(termId: $termId))->countAllResults();
    }

    /**
     * The programs of the departments this chairperson chairs, for the filter.
     *
     * @return list<array{id: int, name: string}>
     */
    public function programs(User $user): array
    {
        return db_connect()->table('chairperson_assignments')
            ->select(['programs.id', 'programs.name'])
            ->join('programs', 'programs.department_id = chairperson_assignments.department_id')
            ->where('chairperson_assignments.chairperson_user_id', (int) $user->id)
            ->where('chairperson_assignments.status', 'active')
            ->distinct()
            ->orderBy('name', 'ASC')
            ->get()
            ->getResultArray();
    }

    /** Whether a weekly Monitor snapshot is kept yet for any of this chairperson's programs. */
    public function atRiskKept(User $user, ?int $termId = null): bool
    {
        return $this->kept[$user->id . ':' . $termId] ??= MonitorTrends::keptFor(array_map('intval', array_column($this->programs($user), 'id')), $termId);
    }

    /**
     * The terms this chairperson's courses actually run in, for the filter
     * dropdown — not every term in the institution, just the ones that
     * would return results. A lean query of its own rather than reusing
     * chairedOfferingsBuilder(), since its full select list would defeat
     * DISTINCT here.
     *
     * @return list<array{id: int, name: string, academic_year: string}>
     */
    public function terms(User $user): array
    {
        return $this->programScopedOfferings((int) $user->id)
            ->select(['academic_terms.id', 'academic_terms.name', 'academic_terms.academic_year', 'academic_terms.start_date'])
            ->join('academic_terms', 'academic_terms.id = course_offerings.term_id')
            ->distinct()
            ->orderBy('academic_terms.start_date', 'DESC')
            ->get()
            ->getResultArray();
    }

    /**
     * The instructors actually teaching this chairperson's courses, for the
     * filter dropdown.
     *
     * @return list<array{id: int, name: string}>
     */
    public function instructors(User $user): array
    {
        return $this->programScopedOfferings((int) $user->id)
            ->select(['users.id', "CONCAT(user_profiles.first_name, ' ', user_profiles.last_name) AS name"])
            ->join('instructor_assignments', 'instructor_assignments.offering_id = course_offerings.id')
            ->join('users', 'users.id = instructor_assignments.instructor_user_id')
            ->join('user_profiles', 'user_profiles.user_id = users.id')
            ->distinct()
            // Ordering by a column not in the SELECT list (DISTINCT name
            // only) is accepted by some MySQL configs and rejected by
            // others — order by the selected alias instead, not the raw
            // column, so this works everywhere.
            ->orderBy('name', 'ASC')
            ->get()
            ->getResultArray();
    }

    /** The bare join from chairperson_assignments down to course_offerings, with no select of its own. */
    private function programScopedOfferings(int $userId): BaseBuilder
    {
        return db_connect()->table('chairperson_assignments')
            ->join('departments', 'departments.id = chairperson_assignments.department_id')
            ->join('programs', 'programs.department_id = departments.id')
            ->join('courses', 'courses.program_id = programs.id')
            ->join('course_offerings', 'course_offerings.course_id = courses.id')
            ->where('chairperson_assignments.chairperson_user_id', $userId)
            ->where('chairperson_assignments.status', 'active');
    }

    private function filtered(User $user, ChairpersonCourseFilters $filters): BaseBuilder
    {
        $builder = $this->assignments->chairedOfferingsBuilder((int) $user->id, $filters->status)
            ->select(
                "(SELECT MAX(course_modules.updated_at)
                    FROM course_modules
                   WHERE course_modules.offering_id = course_offerings.id) AS recent_activity",
                false
            );

        if ($filters->termId !== null) {
            $builder->where('academic_terms.id', $filters->termId);
        }

        if ($filters->instructorId !== null) {
            $builder->where('users.id', $filters->instructorId);
        }

        if ($filters->programId !== null) {
            $builder->where('programs.id', $filters->programId);
        }

        // No snapshot kept yet: the toggle cannot narrow anything (the page says so).
        if ($filters->atRisk && $this->atRiskKept($user, $filters->termId)) {
            $builder->where(MonitorTrends::atRiskSql(), null, false);
        }

        if ($filters->q !== null) {
            $literal = db_connect()->escapeLikeString($filters->q);

            $builder->groupStart()
                ->like('courses.course_code', $literal, 'both', true)
                ->orLike('courses.course_title', $literal, 'both', true)
                ->orLike('course_offerings.section_code', $literal, 'both', true)
                ->groupEnd();
        }

        return $builder;
    }
}
