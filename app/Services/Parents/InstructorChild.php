<?php

declare(strict_types=1);

namespace App\Services\Parents;

/**
 * Single identity D7/D35: is this instructor the parent of this student? A parent_student_links row is the link
 * (removing it deletes the row), so "active" is "exists". Read live; the grade write points store the answer at grading time.
 */
final class InstructorChild
{
    public static function isParentOf(int $instructorId, int $studentId): bool
    {
        return db_connect()->table('parent_student_links')
            ->where(['parent_user_id' => $instructorId, 'student_user_id' => $studentId])
            ->countAllResults() > 0;
    }

    /**
     * The instructors of a section who are this student's parent, for the live note "Instructor is this student's parent".
     *
     * @return list<int>
     */
    public static function instructorParentsOf(int $offeringId, int $studentId): array
    {
        $rows = db_connect()->table('instructor_assignments ia')->select('ia.instructor_user_id')
            ->join('parent_student_links l', 'l.parent_user_id = ia.instructor_user_id')
            ->where(['ia.offering_id' => $offeringId, 'l.student_user_id' => $studentId])
            ->orderBy('ia.instructor_user_id')->get()->getResultArray();

        return array_values(array_unique(array_map('intval', array_column($rows, 'instructor_user_id'))));
    }
}
