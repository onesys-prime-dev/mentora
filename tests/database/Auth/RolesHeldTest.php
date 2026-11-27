<?php

declare(strict_types=1);

use App\Models\Users\UserProfileModel;
use App\Services\Auth\RolesHeld;
use App\Services\Profiles\RoleRank;
use App\Services\Messaging\MessagingContextResolver;
use CodeIgniter\Shield\Entities\User;
use Tests\Support\CourseFactory;
use Tests\Support\DatabaseTestCase;
use Tests\Support\DeanFactory;

/**
 * Every role a person holds, in rank order: the one read that replaces "the active role".
 *
 * @internal
 */
final class RolesHeldTest extends DatabaseTestCase
{
    protected bool $isolateTests = true;

    /** @param list<string> $groups */
    private function userWith(array $groups): User
    {
        $user = CourseFactory::user($groups[0]);

        foreach (array_slice($groups, 1) as $group) {
            $user->addGroup($group);
        }

        return model(\CodeIgniter\Shield\Models\UserModel::class)->findById($user->id);
    }

    private function withAssignment(User $user): User
    {
        $c = DeanFactory::college('RH' . $user->id);
        db_connect()->table('dean_assignments')->insert([
            'college_id' => $c['college'], 'dean_user_id' => $user->id, 'status' => 'active',
            'active_marker' => 1, 'assigned_at' => date('Y-m-d H:i:s'),
        ]);

        return $user;
    }

    public function testRolesInRankOrder(): void
    {
        $user = $this->userWith(['instructor', 'parent', 'chairperson']);

        $this->assertSame(['chairperson', 'instructor', 'parent'], RolesHeld::for($user));
        $this->assertTrue(RolesHeld::holds($user, 'parent'));
        $this->assertFalse(RolesHeld::holds($user, 'student'));
        $this->assertSame('chairperson', RolesHeld::highest($user));
    }

    public function testUnassignedDeanWithOtherRoleDropsDean(): void
    {
        $user = $this->userWith(['dean', 'instructor']);

        $this->assertSame(['instructor'], RolesHeld::for($user));
        $this->assertFalse(RolesHeld::holds($user, 'dean'));
    }

    public function testAssignedDeanKeepsDean(): void
    {
        $user = $this->withAssignment($this->userWith(['dean', 'instructor']));

        $this->assertSame(['dean', 'instructor'], RolesHeld::for($user));
    }

    public function testDeanOnlyKeepsDeanWithoutAssignment(): void
    {
        $user = $this->userWith(['dean']);

        $this->assertSame(['dean'], RolesHeld::for($user));
        $this->assertSame('dean', RolesHeld::highest($user));
    }

    public function testNeverWritesSessionOrProfile(): void
    {
        session()->destroy();
        $user = $this->userWith(['chairperson', 'instructor']);
        (new UserProfileModel())->insert(['user_id' => $user->id, 'first_name' => 'Test', 'last_name' => 'User', 'active_role' => 'instructor']);

        RolesHeld::for($user);
        RolesHeld::holds($user, 'chairperson');
        RolesHeld::highest($user);

        $this->assertNull(session('active_role'));
        $this->assertSame('instructor', (new UserProfileModel())->find($user->id)['active_role']);
    }

    public function testSystemAdminHoldsNoInstitutionRole(): void
    {
        $user = $this->userWith(['admin']);

        $this->assertSame([], RolesHeld::for($user));
        $this->assertNull(RolesHeld::highest($user));
        $this->assertFalse(RolesHeld::holds($user, 'admin'));
    }

    public function testMatchesMessagingRoles(): void
    {
        $fixtures = [
            'single'                 => $this->userWith(['student']),
            'chair+instructor'       => $this->userWith(['chairperson', 'instructor']),
            'dean assigned+instr'    => $this->withAssignment($this->userWith(['dean', 'instructor'])),
            'dean unassigned+instr'  => $this->userWith(['dean', 'instructor']),
            'dean only'              => $this->userWith(['dean']),
            'admin+institutional'    => $this->userWith(['admin', 'institutional_admin']),
        ];

        foreach ($fixtures as $label => $user) {
            // Messages also lists Shield `admin`; RolesHeld only returns institution roles (RoleRank).
            $messages = array_values(array_intersect((new MessagingContextResolver())->roles($user), RoleRank::ORDER));
            $held     = RolesHeld::for($user);
            sort($messages);
            $sorted = $held;
            sort($sorted);

            $this->assertSame($messages, $sorted, $label);
        }
    }
}
