<?php

declare(strict_types=1);

use App\Models\Users\UserProfileModel;
use App\Services\Auth\RoleAuthorization;
use CodeIgniter\Shield\Entities\User;
use Tests\Support\CourseFactory;
use Tests\Support\DatabaseTestCase;

final class RoleAuthorizationTest extends DatabaseTestCase
{
    protected bool $isolateTests = true;

    public function testBothHeldRolesAllowedWithoutSwitch(): void
    {
        $user = $this->dualRoleUser();
        $authorization = new RoleAuthorization();

        $this->assertTrue($authorization->allows($user, 'chairperson'));
        $this->assertTrue($authorization->allows($user, 'instructor'));
    }

    public function testUnheldRoleRefused(): void
    {
        $user = $this->withProfile(CourseFactory::user('student'));

        $this->assertFalse((new RoleAuthorization())->allows($user, 'instructor'));
        $this->assertFalse((new RoleAuthorization())->allows($this->dualRoleUser(), 'student'));
    }

    public function testDeanWithoutCollegeRefusedWhenAnotherRoleIsHeld(): void
    {
        $user = $this->withProfile(CourseFactory::user('instructor'));
        $user->addGroup('dean');

        $this->assertFalse((new RoleAuthorization())->allows($user, 'dean'));
        $this->assertTrue((new RoleAuthorization())->allows($user, 'instructor'));
    }

    private function dualRoleUser(): User
    {
        $user = $this->withProfile(CourseFactory::user('chairperson'));
        $user->addGroup('instructor');

        return $user;
    }

    private function withProfile(User $user): User
    {
        (new UserProfileModel())->insert([
            'user_id' => $user->id,
            'first_name' => 'Test',
            'last_name' => 'User',
        ]);

        return $user;
    }
}
