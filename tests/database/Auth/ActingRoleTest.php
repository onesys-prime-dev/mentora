<?php

declare(strict_types=1);

use App\Services\Auth\ActingRole;
use CodeIgniter\HTTP\SiteURI;
use CodeIgniter\HTTP\UserAgent;
use CodeIgniter\Shield\Entities\User;
use Config\App;
use Tests\Support\CourseFactory;
use Tests\Support\DatabaseTestCase;
use Tests\Support\ParentScenario;

/**
 * The place picks the acting role. Needs the database: RolesHeld reads dean assignments, roleIn and links are rows.
 *
 * @internal
 */
final class ActingRoleTest extends DatabaseTestCase
{
    use ParentScenario;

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

    private function requestAt(string $path): \CodeIgniter\HTTP\IncomingRequest
    {
        $config = new App();

        return new \CodeIgniter\HTTP\IncomingRequest($config, new SiteURI($config, $path), null, new UserAgent());
    }

    public function testAreaRoleOnlyWhenHeld(): void
    {
        $user = $this->userWith(['instructor', 'student']);

        $this->assertSame('student', ActingRole::forArea($user, 'student'));
        $this->assertSame('instructor', ActingRole::forArea($user, 'instructor'));
        $this->assertNull(ActingRole::forArea($user, 'chairperson'));
        $this->assertNull(ActingRole::forArea($user, 'nonsense'));
    }

    public function testInstitutionSegmentMapsToInstitutionalAdmin(): void
    {
        $this->assertSame('institutional_admin', ActingRole::forArea($this->userWith(['institutional_admin']), 'institution'));
        $this->assertNull(ActingRole::forArea($this->userWith(['student']), 'institution'));
    }

    public function testNoAreaFallsBackToHighestHeld(): void
    {
        $user = $this->userWith(['student', 'instructor']);

        $this->assertSame('instructor', ActingRole::forRequest($user, $this->requestAt('/calendar')));
        $this->assertSame('student', ActingRole::forRequest($user, $this->requestAt('/student/dashboard')));
        $this->assertSame('instructor', ActingRole::forRequest($user, $this->requestAt('/chairperson/dashboard')));
    }

    public function testCourseRoleIsRoleIn(): void
    {
        $this->buildParentScenario('AR');

        $this->assertSame('student', ActingRole::forCourse($this->child, $this->offering));
        $this->assertSame('instructor', ActingRole::forCourse($this->instructor, $this->offering));
        $this->assertNull(ActingRole::forCourse($this->parent, $this->offering));
    }

    public function testChildRoleNeedsActiveLink(): void
    {
        $this->buildParentScenario('AC');

        $this->assertSame('parent', ActingRole::forChild($this->parent, (int) $this->child->id));

        $this->unlinkParent($this->parent, $this->child);

        $this->assertNull(ActingRole::forChild($this->parent, (int) $this->child->id));
    }
}
