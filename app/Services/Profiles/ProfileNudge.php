<?php

declare(strict_types=1);

namespace App\Services\Profiles;

use App\Services\Admin\Impersonation;
use App\Services\Institutions\InstitutionAccess;
use CodeIgniter\Shield\Entities\User;

/**
 * The red dot on the header avatar and on "My profile" (D15, D24): the person teaches a section this term and their
 * consultation hours or office is empty. Reads the User Profile checklist's data and dismissal, never its own.
 * Drawn on every page, so the cheap checks go first: at most three or four queries.
 */
final class ProfileNudge
{
    public static function needsDot(User $user): bool
    {
        if (Impersonation::active() || $user->inGroup('admin')) {
            return false;
        }

        $id  = (int) $user->id;
        $row = db_connect()->table('user_profiles')->select('consultation_hours, office_location, checklist_dismissed_at')
            ->where('user_id', $id)->get()->getRowArray();

        $empty = static fn (string $k): bool => trim((string) ($row[$k] ?? '')) === '';

        if ($row === null || $row['checklist_dismissed_at'] !== null || (! $empty('consultation_hours') && ! $empty('office_location'))) {
            return false;
        }

        $teaching = db_connect()->table('instructor_assignments ia')
            ->join('course_offerings co', 'co.id = ia.offering_id')
            ->join('academic_terms t', 't.id = co.term_id')
            ->where('ia.instructor_user_id', $id)->where('t.status', 'active')
            ->countAllResults() > 0;

        return $teaching && (new InstitutionAccess())->canWrite($id);
    }
}
