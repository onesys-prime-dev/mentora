<?php

declare(strict_types=1);

namespace App\Services\Dashboard;

use App\Services\Admin\Impersonation;
use App\Services\Auth\RolesHeld;
use CodeIgniter\Shield\Entities\User;
use InvalidArgumentException;
use RuntimeException;

/**
 * A person's own home layout (D3): which widgets show and in what order, over every role they hold. Saved as one
 * row per person ({"order": [...], "hidden": [...]}); no row is the default. A widget key is "role:name"
 * (DashboardController::arrange gives each card its key; the college strip and a blocked role's notice have none). What is saved is merged with the widgets the person has
 * today: a new role's widgets appear at their default place, keys of a role or widget they lost are dropped.
 * It is a setting, never a role choice; "Needs you" is not a widget here, so it cannot move or hide.
 */
final class DashboardLayout
{
    /** Each role's widgets in their default order (DashboardController::widgets). */
    public const WIDGETS = [
        'dean'                => ['college-snapshot', 'needs-attention', 'chairperson-activity', 'announcements'],
        'chairperson'         => ['program-snapshot', 'needs-attention', 'instructor-workload', 'announcements', 'audit-highlights'],
        'instructor'          => ['teaching-load', 'grading-queue', 'at-risk-students', 'class-progress', 'content-status'],
        'institutional_admin' => ['overview', 'plan', 'activity'],
        'student'             => ['key-metrics', 'upcoming-tasks', 'my-courses', 'announcements', 'reminders'],
        'parent'              => ['children'],
    ];

    /**
     * Every widget key the person has today, in the default order (roles highest first).
     *
     * @return list<string>
     */
    public static function catalogue(User $user): array
    {
        $keys = [];

        foreach (RolesHeld::for($user) as $role) {
            foreach (self::WIDGETS[$role] ?? [] as $name) {
                $keys[] = $role . ':' . $name;
            }
        }

        return $keys;
    }

    /**
     * The visible widget keys, in the person's order.
     *
     * @return list<string>
     */
    public static function for(User $user): array
    {
        [$order, $hidden] = self::state($user);

        return array_values(array_diff($order, $hidden));
    }

    /**
     * Every widget key, hidden ones included, in the person's order (edit mode lists them all).
     *
     * @return list<string>
     */
    public static function order(User $user): array
    {
        return self::state($user)[0];
    }

    /** @return list<string> the keys the person hid */
    public static function hidden(User $user): array
    {
        return self::state($user)[1];
    }

    /**
     * Saves the whole layout. Every key must be one of the person's widgets today.
     *
     * @param list<string> $order
     * @param list<string> $hidden
     */
    public static function save(User $user, array $order, array $hidden): void
    {
        self::refuseDuringViewAs();

        $known = self::catalogue($user);

        foreach ([...$order, ...$hidden] as $key) {
            if (! in_array($key, $known, true)) {
                throw new InvalidArgumentException('Not one of your widgets: ' . (is_string($key) ? $key : gettype($key)));
            }
        }

        db_connect()->table('dashboard_layouts')->replace([
            'user_id'    => (int) $user->id,
            'layout'     => json_encode(['order' => array_values(array_unique($order)), 'hidden' => array_values(array_unique($hidden))]),
            'updated_at' => date('Y-m-d H:i:s'),
        ]);
    }

    /**
     * One edit-mode button: toggle (hide/show), up or down (within the widget's own role section).
     */
    public static function apply(User $user, string $op, string $key): void
    {
        self::refuseDuringViewAs();

        [$order, $hidden] = self::state($user);
        $at               = array_search($key, $order, true);

        if ($at === false || ! in_array($op, ['toggle', 'up', 'down'], true)) {
            throw new InvalidArgumentException('Unknown change: ' . $op . ' ' . $key);
        }

        if ($op === 'toggle') {
            $hidden = in_array($key, $hidden, true) ? array_values(array_diff($hidden, [$key])) : [...$hidden, $key];
        } else {
            // The neighbour in the same role section; the first and last stay put.
            $role = strstr($key, ':', true) . ':';
            $step = $op === 'up' ? -1 : 1;

            for ($i = $at + $step; isset($order[$i]); $i += $step) {
                if (str_starts_with($order[$i], $role)) {
                    [$order[$at], $order[$i]] = [$order[$i], $order[$at]];

                    break;
                }
            }
        }

        self::save($user, $order, $hidden);
    }

    /** Back to the default layout. */
    public static function reset(User $user): void
    {
        self::refuseDuringViewAs();

        db_connect()->table('dashboard_layouts')->where('user_id', (int) $user->id)->delete();
    }

    /**
     * The saved layout merged with today's widgets, in one read: [every key in order, the hidden keys].
     *
     * @return array{0: list<string>, 1: list<string>}
     */
    public static function state(User $user): array
    {
        $catalogue = self::catalogue($user);
        $row       = db_connect()->table('dashboard_layouts')->select('layout')->where('user_id', (int) $user->id)->get()->getRowArray();
        $saved     = $row === null ? [] : (json_decode((string) $row['layout'], true) ?: []);

        $order  = array_values(array_intersect(array_values((array) ($saved['order'] ?? [])), $catalogue));
        $hidden = array_values(array_intersect($catalogue, (array) ($saved['hidden'] ?? [])));

        // A widget not in the saved order goes right after the widget before it in the default order.
        foreach ($catalogue as $i => $key) {
            if (in_array($key, $order, true)) {
                continue;
            }

            $after = -1;

            for ($j = $i - 1; $j >= 0; $j--) {
                $found = array_search($catalogue[$j], $order, true);

                if ($found !== false) {
                    $after = $found;

                    break;
                }
            }

            array_splice($order, $after + 1, 0, [$key]);
        }

        return [$order, $hidden];
    }

    private static function refuseDuringViewAs(): void
    {
        if (Impersonation::active()) {
            throw new RuntimeException('The layout cannot be changed while you view as someone.');
        }
    }
}
