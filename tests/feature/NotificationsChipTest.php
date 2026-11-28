<?php

declare(strict_types=1);

use App\Services\Notifications\NotificationService;
use CodeIgniter\Shield\Models\UserModel;
use Tests\Support\PeopleFactory;
use Tests\Support\RouteTestCase;

/**
 * The role chip on the notifications list (D11): shown to everyone, one role or several.
 *
 * @internal
 */
final class NotificationsChipTest extends RouteTestCase
{
    private function open(bool $twoRoles): string
    {
        $acme = PeopleFactory::institution('ACME', 'active', 'Acme University');
        $user = PeopleFactory::person('instructor', 'Some', 'One', 'chip@example.com', $acme);

        if ($twoRoles) {
            $user->addGroup('student');
            $user = model(UserModel::class)->findById((int) $user->id);
        }

        (new NotificationService())->send((int) $user->id, 'grade_override', 'Needs a look', 'Body', false, 'k', $acme, 'instructor/courses/1/x/grades');
        (new NotificationService())->send((int) $user->id, 'message', 'Plain one', 'Body', false, 'k2', $acme, 'messages/1');

        auth()->logout();
        $this->withSession([]);
        $this->loggedInAs($user);
        $this->withSession();

        return $this->step('GET', 'notifications')->response()->getBody();
    }

    public function testAChipNamesTheRoleWhenThePersonHoldsSeveral(): void
    {
        $body = $this->open(true);

        $this->assertSame(1, substr_count($body, 'data-role="role-chip"'), 'only the notification that has a role');
        $this->assertMatchesRegularExpression('/data-role="role-chip"[^>]*>\s*Instructor\s*</', $body);
    }

    public function testSomeoneWithOneRoleSeesTheChipToo(): void
    {
        $this->assertSame(1, substr_count($this->open(false), 'data-role="role-chip"'));
    }
}
