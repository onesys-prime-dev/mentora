<?php

declare(strict_types=1);

namespace App\Services\Auth;

use CodeIgniter\Shield\Entities\User;

final class RoleAuthorization
{
    public function allows(User $user, string $role): bool
    {
        return RolesHeld::holds($user, $role);
    }
}
