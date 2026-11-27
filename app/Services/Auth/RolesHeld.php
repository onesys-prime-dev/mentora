<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Models\Assignments\DeanAssignmentModel;
use App\Services\Profiles\RoleRank;
use CodeIgniter\Shield\Entities\User;

/**
 * Every institution role a person holds right now, highest first. Pure read: never touches
 * session or profile. Static, like RoleRank. Rule shared with MessagingContextResolver::usableRoles; keep in step.
 */
final class RolesHeld
{
    /**
     * A dean without an active assignment loses `dean` while holding another role; a dean with
     * nothing else keeps it (lands on the no-assignment page). Roles outside RoleRank (admin) are not returned.
     *
     * @return list<string>
     */
    public static function for(User $user): array
    {
        $groups = array_values(array_filter($user->getGroups() ?? [], 'is_string'));

        if (in_array('dean', $groups, true)) {
            $others = array_values(array_diff($groups, ['dean']));

            if ($others !== [] && (new DeanAssignmentModel())->collegeOfDean((int) $user->id) === null) {
                $groups = $others;
            }
        }

        return RoleRank::sort($groups);
    }

    public static function holds(User $user, string $role): bool
    {
        return in_array($role, self::for($user), true);
    }

    public static function highest(User $user): ?string
    {
        return self::for($user)[0] ?? null;
    }
}
