<?php

declare(strict_types=1);

namespace App\Services\Courses;

/**
 * Work that has been handed in and is still waiting to be graded, counted per offering. The one
 * definition behind the dean's teaching-load page and dashboard, so the two never disagree: a
 * submission with a hand-in time and not graded. Optionally only work handed in before a moment,
 * which is what "overdue" means (the institution says how many days).
 */
final class UngradedWork
{
    /**
     * @param list<int> $offeringIds
     *
     * @return array<int, int> offering id => how many pieces of work wait
     */
    public static function countByOffering(array $offeringIds, ?string $handedInBefore = null): array
    {
        if ($offeringIds === []) {
            return [];
        }

        $builder = db_connect()->table('assessment_submissions s')
            ->select(['cm.offering_id', 'COUNT(*) AS waiting'], false)
            ->join('assessments a', 'a.id = s.assessment_id')
            ->join('course_modules cm', 'cm.id = a.module_id')
            ->whereIn('cm.offering_id', $offeringIds)
            ->where('s.submitted_at IS NOT NULL', null, false)
            ->where('s.is_graded', 0);

        if ($handedInBefore !== null) {
            $builder->where('s.submitted_at <', $handedInBefore);
        }

        $counts = [];

        foreach ($builder->groupBy('cm.offering_id')->get()->getResultArray() as $row) {
            $counts[(int) $row['offering_id']] = (int) $row['waiting'];
        }

        return $counts;
    }

    /**
     * Work waiting on the instructor per assessment, one query: what an instructor's "Needs you" lists ("Quiz 2: 24
     * to grade"). As the Grades page counts it: a student still on the roster, and only their latest handed-in
     * attempt (a graded resubmission clears the older one). An archived assessment is left out. Oldest first.
     *
     * @param list<int> $offeringIds
     *
     * @return list<array{assessment_id: int, offering_id: int, title: string, waiting: int, oldest: string}>
     */
    public static function byAssessment(array $offeringIds): array
    {
        if ($offeringIds === []) {
            return [];
        }

        $rows = db_connect()->table('assessment_submissions s')
            ->select(['a.id AS assessment_id', 'cm.offering_id', 'a.title', 'COUNT(*) AS waiting', 'MIN(s.submitted_at) AS oldest'], false)
            ->join('assessments a', 'a.id = s.assessment_id')
            ->join('course_modules cm', 'cm.id = a.module_id')
            ->join('enrollments e', "e.offering_id = cm.offering_id AND e.student_user_id = s.student_id AND e.status = 'enrolled'")
            ->whereIn('cm.offering_id', $offeringIds)
            ->where('s.submitted_at IS NOT NULL', null, false)
            ->where('s.is_graded', 0)
            ->where('a.status !=', 'Archived')
            // The latest handed-in attempt only: no later one by the same student on the same assessment.
            ->where('NOT EXISTS (SELECT 1 FROM ' . db_connect()->prefixTable('assessment_submissions') . ' s2 WHERE s2.assessment_id = s.assessment_id AND s2.student_id = s.student_id'
                . ' AND s2.submitted_at IS NOT NULL AND (s2.submitted_at > s.submitted_at OR (s2.submitted_at = s.submitted_at AND s2.id > s.id)))', null, false)
            ->groupBy(['a.id', 'cm.offering_id', 'a.title'])
            ->orderBy('oldest', 'ASC')
            ->get()->getResultArray();

        return array_map(static fn (array $r): array => [
            'assessment_id' => (int) $r['assessment_id'],
            'offering_id'   => (int) $r['offering_id'],
            'title'         => (string) $r['title'],
            'waiting'       => (int) $r['waiting'],
            'oldest'        => (string) $r['oldest'],
        ], $rows);
    }
}
