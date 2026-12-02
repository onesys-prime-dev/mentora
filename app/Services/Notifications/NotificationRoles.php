<?php

declare(strict_types=1);

namespace App\Services\Notifications;

use App\Services\Auth\ActingRole;
use App\Services\Auth\RolesHeld;
use App\Services\Users\UserFilters;
use CodeIgniter\Shield\Entities\User;

/**
 * Which of a person's roles a notification is for (single identity, D11): a map from the
 * notification type to a role, so old rows are labelled too and nothing is stored. A type several
 * roles receive (LINK) takes the role of the area its link points into; a type that is for anyone
 * or for the system administrator (null) has no label. A test fails for a type sent in code
 * that is missing here. The label is shown only to a person who holds two or more roles (decision 3).
 */
final class NotificationRoles
{
    /** The role is the area of the stored link. */
    public const LINK = 'link';

    public const MAP = [
        'backup.failed' => null, 'backup.none' => null, 'backup.stale' => null, 'backup.offsite_failed' => null,
        'subscription.expiring' => null, 'subscription.grace' => null, 'subscription.read_only' => null, 'subscription.expired' => null,
        'limit.reached' => null, 'limit.near' => null,
        'sis.sync_failed' => null,
        'jobs.recovered' => null, 'jobs.stale' => null,
        'term.ending' => 'institutional_admin', 'term.no_instructor' => 'institutional_admin', 'invitation.expiring' => 'institutional_admin',
        'institution.export' => 'institutional_admin',
        'ai.questions_ready' => 'instructor', 'ai.questions_failed' => 'instructor',
        'college_announcement' => self::LINK,
        'follow_up' => self::LINK, 'grades_reopened' => self::LINK, 'grade_override' => self::LINK, 'grade_signoff' => self::LINK,
        'groups.placed' => 'student', 'groups.member_changed' => 'student', 'groups.leader' => 'student', 'groups.submitted' => 'student',
        'groups.graded' => 'student', 'groups.extended' => 'student', 'groups.window_closing' => 'student',
        'groups.proposal' => self::LINK, 'groups.unlocked' => self::LINK, 'groups.window_closed' => self::LINK,
        'chairperson' => 'chairperson',
        'dean' => 'dean',
        'account_update' => null,
        'profile.field' => null, 'profile.photo' => null,
        'profile.correction_requested' => null, 'profile.correction_approved' => null, 'profile.correction_rejected' => null,
        'parent.final' => 'parent', 'parent.inc' => 'parent', 'parent.withdrawn' => 'parent', 'parent.at_risk' => 'parent',
        'parent.missing' => 'parent', 'parent.announcement' => 'parent',
        'message' => null, 'message_pause' => null, // for whichever role the chat is in; Messages code is not touched here
    ];

    /** Whether this person sees role chips and the "[Role]" email prefix: only with two or more roles (decision 3). */
    public static function showsFor(User $user): bool
    {
        return count(RolesHeld::for($user)) >= 2;
    }

    /**
     * @param array<string, mixed>    $notification a notifications row (type, link)
     * @param array<int, string>|null $names        child id => first name, when the caller already fetched them
     */
    public static function labelFor(array $notification, ?array $names = null): ?string
    {
        $role = self::MAP[(string) ($notification['type'] ?? '')] ?? null;
        $link = (string) ($notification['link'] ?? '');

        if ($role === self::LINK) {
            $role = $link === '' ? null : ActingRole::roleOfArea(self::areaOf($link));
        }

        if ($role === null) {
            return null;
        }

        if ($role !== 'parent') {
            return UserFilters::ROLE_LABELS[$role] ?? null;
        }

        $id    = self::childOf($link);
        $names ??= self::namesOf([$id]);

        return ($names[$id] ?? '') === '' ? 'Parent' : 'Parent: ' . $names[$id];
    }

    /**
     * The chips for a list: notification id => label (D11). Given the person reading it, none when
     * they hold one role (decision 3). The child names of all the parent rows come in one query.
     *
     * @param list<array<string, mixed>> $rows
     *
     * @return array<int, string>
     */
    public static function labelsFor(array $rows, ?User $reader = null): array
    {
        if ($reader !== null && ! self::showsFor($reader)) {
            return [];
        }

        $names  = self::namesOf(array_map(static fn (array $r): int => str_starts_with((string) ($r['type'] ?? ''), 'parent.') ? self::childOf((string) ($r['link'] ?? '')) : 0, $rows));
        $labels = [];

        foreach ($rows as $row) {
            $label = self::labelFor($row, $names);

            if ($label !== null) {
                $labels[(int) $row['id']] = $label;
            }
        }

        return $labels;
    }

    /** The child in a parent link (parent/children/{id}/...); 0 when it names none. */
    public static function childOf(string $link): int
    {
        return preg_match('#(?:^|/)parent/children/(\d+)#', $link, $m) === 1 ? (int) $m[1] : 0;
    }

    /**
     * @param list<int> $ids
     *
     * @return array<int, string> child id => first name
     */
    private static function namesOf(array $ids): array
    {
        $ids = array_values(array_unique(array_filter($ids)));

        if ($ids === []) {
            return [];
        }

        $names = [];

        foreach (db_connect()->table('user_profiles')->select('user_id, first_name')->whereIn('user_id', $ids)->get()->getResultArray() as $row) {
            $names[(int) $row['user_id']] = (string) $row['first_name'];
        }

        return $names;
    }

    private static function areaOf(string $link): string
    {
        $path = (string) parse_url($link, PHP_URL_PATH);
        $base = rtrim((string) parse_url(base_url(), PHP_URL_PATH), '/');

        if ($base !== '' && str_starts_with($path, $base . '/')) {
            $path = substr($path, strlen($base));
        }

        $segments = explode('/', ltrim($path, '/'));

        return $segments[0] === 'index.php' ? ($segments[1] ?? '') : $segments[0];
    }
}
