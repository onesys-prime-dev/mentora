<?php

declare(strict_types=1);

namespace App\Services\Institutions;

use App\Models\Academic\InstitutionModel;
use App\Services\Audit\AuditLogFilters;
use App\Services\Subscriptions\EffectiveStatus;
use App\Services\Subscriptions\PlanLimits;
use CodeIgniter\Shield\Entities\User;
use DateTimeImmutable;

/**
 * The Institution section of the home (D8, D31; the institutional administrator's old home): whose institution
 * this is, what needs attention, how big it is, where it stands against its plan, and what has just happened in
 * it. Read-only, so it also works while the institution is read-only or past.
 */
final class InstitutionHome
{
    /**
     * Null when the administrator's account is linked to no institution.
     *
     * @return array{institution: array<string, mixed>, snapshot: array<string, mixed>, usage: array<string, mixed>, attention: list<array<string, mixed>>, activity: list<array<string, mixed>>, canAudit: bool, shortcuts: list<array{label: string, icon: string, url: string}>}|null
     */
    public static function for(User $user): ?array
    {
        $institutionId = (new InstitutionScope($user))->institutionId();
        $institution   = $institutionId === null ? null : (new InstitutionModel())->find($institutionId);

        if ($institution === null) {
            return null;
        }

        $id = (int) $institution['id'];

        // The status the banner and the export go by: the subscription dates count before the nightly job runs (6.1).
        $institution['status'] = EffectiveStatus::of($id);

        // What the signed-in administrator is allowed to open; the section offers nothing else.
        $canAudit = $user->can('institution.audit');

        return [
            'institution' => $institution,
            'snapshot'    => (new InstitutionSnapshot())->for($id),
            'usage'       => (new PlanLimits())->report($id),
            'attention'   => (new InstitutionAttention())->items($id, new DateTimeImmutable()),
            'activity'    => $canAudit ? (new InstitutionAuditLog($id))->page(new AuditLogFilters(perPage: 6))['rows'] : [],
            'canAudit'    => $canAudit,
            'shortcuts'   => self::shortcuts($user),
        ];
    }

    /**
     * The quick actions this administrator may use right now: what needs a permission they hold, and what writes
     * only while the institution is not read-only.
     *
     * @return list<array{label: string, icon: string, url: string, writes?: bool}>
     */
    private static function shortcuts(User $user): array
    {
        $canWrite  = (new InstitutionAccess())->canWrite((int) $user->id);
        $shortcuts = [];

        if ($canWrite && $user->can('people.manage')) {
            $shortcuts[] = ['label' => 'Invite a person', 'icon' => 'user', 'url' => site_url('institution/people'), 'writes' => true];
            $shortcuts[] = ['label' => 'Upload a CSV', 'icon' => 'folder', 'url' => site_url('institution/people/upload'), 'writes' => true];
        }

        if ($canWrite && $user->can('offerings.manage')) {
            $shortcuts[] = ['label' => 'Add an offering', 'icon' => 'modules', 'url' => site_url('institution/offerings'), 'writes' => true];
        }

        if ($user->can('reports.view')) {
            $shortcuts[] = ['label' => 'See reports', 'icon' => 'score', 'url' => site_url('institution/reports')];
        }

        return $shortcuts;
    }
}
