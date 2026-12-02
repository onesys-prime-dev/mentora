<?php

declare(strict_types=1);

namespace App\Services\Institutions;

/**
 * What one person may not hold at once now that a person can hold several roles (D17-D19).
 *
 * Each check gives the words that follow the person's name ("Ann Lee is already teaching this
 * section"), or null when it is allowed; callers add the name and refuse in their own way.
 * Never enrolled in and teaching the same section (D17); never enrolled in a section of a
 * department you chair or a college you lead (D18), nor given that chair or deanship while
 * enrolled in a current-term section of it (D19). Queries only; existing pairs are listed by
 * existingConflicts() and never changed. The older whole-course rules (CourseRoleConflicts) still
 * apply after these.
 */
class RoleConflicts
{
    public const TEACHING = 'is already teaching this section';
    public const ENROLLED = 'is enrolled in this section';
    public const CHAIRS   = "chairs this section's department";
    public const LEADS    = "is the dean of this section's college";

    public function enrolBlockedReason(int $userId, int $offeringId): ?string
    {
        $place = $this->place($offeringId);

        if ($place === null) {
            return null;
        }

        $db = db_connect();

        if ($db->table('instructor_assignments')->where(['offering_id' => $offeringId, 'instructor_user_id' => $userId])->countAllResults() > 0) {
            return self::TEACHING;
        }

        if ($db->table('chairperson_assignments')->where(['chairperson_user_id' => $userId, 'department_id' => $place['department_id'], 'status' => 'active'])->countAllResults() > 0) {
            return self::CHAIRS;
        }

        return $db->table('dean_assignments')->where(['dean_user_id' => $userId, 'college_id' => $place['college_id'], 'status' => 'active'])->countAllResults() > 0 ? self::LEADS : null;
    }

    public function assignInstructorBlockedReason(int $userId, int $offeringId): ?string
    {
        $enrolled = db_connect()->table('enrollments')->where(['offering_id' => $offeringId, 'student_user_id' => $userId, 'status' => 'enrolled'])->countAllResults() > 0;

        return $enrolled ? self::ENROLLED : null;
    }

    public function assignChairBlockedReason(int $userId, int $departmentId): ?string
    {
        $n = $this->currentSections($userId, 'sd.id', $departmentId);

        return $n > 0 ? 'is enrolled in ' . $n . ($n === 1 ? ' current section' : ' current sections') . ' of this department' : null;
    }

    public function assignDeanBlockedReason(int $userId, int $collegeId): ?string
    {
        $n = $this->currentSections($userId, 'sd.college_id', $collegeId);

        return $n > 0 ? 'is enrolled in ' . $n . ($n === 1 ? ' current section' : ' current sections') . ' of this college' : null;
    }

    /**
     * Pairs that already exist, for the admin report. Reads only.
     *
     * @return list<array{user_id: int, name: string, email: string, offering_id: int, section: string, term: string, conflict: string}>
     */
    public function existingConflicts(int $institutionId): array
    {
        $db   = db_connect();
        $base = static fn () => db_connect()->table('enrollments e')
            ->select(['e.student_user_id AS user_id', 'co.id AS offering_id', 'c.course_code', 'c.course_title', 'co.section_code', 't.name AS term', 'up.first_name', 'up.last_name', 'ai.secret AS email'])
            ->join('course_offerings co', 'co.id = e.offering_id')
            ->join('courses c', 'c.id = co.course_id')
            ->join('programs p', 'p.id = c.program_id')
            ->join('departments sd', 'sd.id = p.department_id')
            ->join('colleges d', 'd.id = sd.college_id')
            ->join('academic_terms t', 't.id = co.term_id')
            ->join('user_profiles up', 'up.user_id = e.student_user_id', 'left')
            ->join('auth_identities ai', "ai.user_id = e.student_user_id AND ai.type = 'email_password'", 'left')
            ->where(['d.institution_id' => $institutionId, 'e.status' => 'enrolled']);

        $rows = [];
        $add  = static function (array $found, string $conflict) use (&$rows): void {
            foreach ($found as $r) {
                $rows[] = [
                    'user_id'     => (int) $r['user_id'],
                    'name'        => trim(($r['first_name'] ?? '') . ' ' . ($r['last_name'] ?? '')) ?: 'Unnamed person',
                    'email'       => (string) ($r['email'] ?? ''),
                    'offering_id' => (int) $r['offering_id'],
                    'section'     => $r['course_code'] . ' ' . $r['section_code'] . ' (' . $r['course_title'] . ')',
                    'term'        => (string) $r['term'],
                    'conflict'    => $conflict,
                ];
            }
        };

        $add($base()->join('instructor_assignments ia', 'ia.offering_id = e.offering_id AND ia.instructor_user_id = e.student_user_id')->get()->getResultArray(), 'Enrolled in and teaching this section');
        $add($base()->join('chairperson_assignments ca', "ca.department_id = sd.id AND ca.chairperson_user_id = e.student_user_id AND ca.status = 'active'")->get()->getResultArray(), 'Enrolled in a section of the department they chair');
        $add($base()->join('dean_assignments da', "da.college_id = d.id AND da.dean_user_id = e.student_user_id AND da.status = 'active'")->get()->getResultArray(), 'Enrolled in a section of the college they lead');

        usort($rows, static fn (array $a, array $b): int => [$a['name'], $a['section']] <=> [$b['name'], $b['section']]);

        return $rows;
    }

    /** Sections they are enrolled in now, in the current term of the unit's institution. */
    private function currentSections(int $userId, string $column, int $id): int
    {
        $db = db_connect();

        $institutionId = (int) ($column === 'sd.id'
            ? $db->table('departments sd')->select('d.institution_id')->join('colleges d', 'd.id = sd.college_id')->where('sd.id', $id)->get()->getRow('institution_id')
            : $db->table('colleges')->select('institution_id')->where('id', $id)->get()->getRow('institution_id'));

        $termId = $this->currentTermId($institutionId);

        if ($termId === null) {
            return 0;
        }

        return $db->table('enrollments e')
            ->join('course_offerings co', 'co.id = e.offering_id')
            ->join('courses c', 'c.id = co.course_id')
            ->join('programs p', 'p.id = c.program_id')
            ->join('departments sd', 'sd.id = p.department_id')
            ->where(['e.student_user_id' => $userId, 'e.status' => 'enrolled', 'co.term_id' => $termId, $column => $id])
            ->countAllResults();
    }

    /** The term containing today, else the one that began most recently (as ProfileReader and PlanLimits do). */
    private function currentTermId(int $institutionId): ?int
    {
        $today = date('Y-m-d');
        $t     = static fn () => db_connect()->table('academic_terms')->select('id')->where('institution_id', $institutionId)->where('start_date <=', $today)->orderBy('start_date', 'DESC');
        $id    = $t()->where('end_date >=', $today)->get()->getRow('id') ?? $t()->get()->getRow('id');

        return $id === null ? null : (int) $id;
    }

    /** @return array{department_id: int, college_id: int}|null */
    private function place(int $offeringId): ?array
    {
        $row = db_connect()->table('course_offerings co')
            ->select(['sd.id AS department_id', 'd.id AS college_id'])
            ->join('courses c', 'c.id = co.course_id')
            ->join('programs p', 'p.id = c.program_id')
            ->join('departments sd', 'sd.id = p.department_id')
            ->join('colleges d', 'd.id = sd.college_id')
            ->where('co.id', $offeringId)
            ->get()->getRowArray();

        return $row === null ? null : array_map('intval', $row);
    }
}
