<?php

declare(strict_types=1);

use App\Services\Notifications\NotificationRoles;
use App\Services\Notifications\NotificationService;
use CodeIgniter\Config\Services;
use CodeIgniter\Events\Events;
use CodeIgniter\Shield\Entities\User;
use CodeIgniter\Shield\Models\UserModel;
use Tests\Support\DatabaseTestCase;
use Tests\Support\FakeEmail;
use Tests\Support\PeopleFactory;

/**
 * The role label on a notification (D11, R20, decision 3): "Parent: <child>", and the "[Label] "
 * in front of an emailed subject, both only for a person who holds two or more roles.
 *
 * @internal
 */
final class NotificationRoleLabelTest extends DatabaseTestCase
{
    protected bool $isolateTests = true;

    private FakeEmail $mailer;

    private int $acme;

    protected function setUp(): void
    {
        parent::setUp();

        Services::resetSingle('settings');
        $this->mailer = FakeEmail::install();
        $this->acme   = PeopleFactory::institution('ACME', 'active', 'Acme University');
    }

    protected function tearDown(): void
    {
        Services::resetSingle('email');
        Services::resetSingle('settings');

        parent::tearDown();
    }

    private function twoRoles(): User
    {
        $user = PeopleFactory::person('instructor', 'Two', 'Roles', 'two@acme.example', $this->acme);
        $user->addGroup('student');

        return model(UserModel::class)->findById((int) $user->id);
    }

    public function testAParentChipNamesTheChildFromTheLink(): void
    {
        $child = PeopleFactory::person('student', 'Ana', 'Cruz', 'ana@acme.example', $this->acme);

        $this->assertSame('Parent: Ana', NotificationRoles::labelFor(['type' => 'parent.missing', 'link' => 'parent/children/' . $child->id . '/courses/4/x/assessments']));
        $this->assertSame('Parent', NotificationRoles::labelFor(['type' => 'parent.missing', 'link' => 'parent/children/999999/x']));
    }

    public function testLabelsShowOnlyForAPersonWithSeveralRoles(): void
    {
        $rows = [['id' => 1, 'type' => 'ai.questions_ready', 'link' => 'instructor/x']];
        $one  = PeopleFactory::person('instructor', 'One', 'Role', 'one@acme.example', $this->acme);

        $this->assertSame([1 => 'Instructor'], NotificationRoles::labelsFor($rows, $this->twoRoles()));
        $this->assertSame([], NotificationRoles::labelsFor($rows, $one));
    }

    public function testAParentWithNoOtherRoleSeesNoChip(): void
    {
        $ana    = PeopleFactory::person('student', 'Ana', 'Cruz', 'ana@acme.example', $this->acme);
        $parent = PeopleFactory::person('parent', 'Pat', 'Cruz', 'pat@acme.example', $this->acme);

        $this->assertSame([], NotificationRoles::labelsFor([['id' => 1, 'type' => 'parent.missing', 'link' => "parent/children/{$ana->id}/x"]], $parent));
    }

    public function testEachChildsFirstNameIsNamed(): void
    {
        $ana = PeopleFactory::person('student', 'Ana', 'Cruz', 'ana@acme.example', $this->acme);
        $ben = PeopleFactory::person('student', 'Ben', 'Cruz', 'ben@acme.example', $this->acme);
        $rows = [
            ['id' => 1, 'type' => 'parent.missing', 'link' => "parent/children/{$ana->id}/courses/4/x/assessments"],
            ['id' => 2, 'type' => 'parent.final', 'link' => "parent/children/{$ben->id}/courses/4/x/grades"],
        ];

        $this->assertSame([1 => 'Parent: Ana', 2 => 'Parent: Ben'], NotificationRoles::labelsFor($rows, $this->twoRoles()));
    }

    public function testTheListCostsTheSameQueriesForOneOrManyParentRows(): void
    {
        $kid  = PeopleFactory::person('student', 'Ana', 'Cruz', 'ana@acme.example', $this->acme);
        $make = static fn (int $n): array => array_map(static fn (int $i): array => ['id' => $i, 'type' => 'parent.missing', 'link' => "parent/children/{$kid->id}/courses/{$i}/x/assessments"], range(1, $n));
        $cost = function (int $n) use ($make): int {
            $count = 0;
            $l     = static function () use (&$count): void { $count++; };
            Events::on('DBQuery', $l);
            NotificationRoles::labelsFor($make($n));
            Events::removeListener('DBQuery', $l);

            return $count;
        };

        $this->assertSame($cost(1), $cost(30), 'child names come in one query, not one per row');
    }

    public function testTheEmailSubjectCarriesTheLabelOnlyForSeveralRoles(): void
    {
        $two = (int) $this->twoRoles()->id;
        $one = (int) PeopleFactory::person('instructor', 'One', 'Role', 'one@acme.example', $this->acme)->id;
        $now = new DateTimeImmutable('2026-10-10 08:00:00');

        (new NotificationService())->send($two, 'ai.questions_failed', 'Failed', 'Body', true, 'k1', $this->acme, 'instructor/x', $now);
        (new NotificationService())->send($one, 'ai.questions_failed', 'Failed', 'Body', true, 'k2', $this->acme, 'instructor/x', $now);
        (new NotificationService())->send($two, 'message', 'Hello', 'Body', true, 'k3', $this->acme, 'messages/1', $now);

        $this->assertSame(['[Instructor] Mentora: Failed', 'Mentora: Failed', 'Mentora: Hello'], array_column($this->mailer->sent, 'subject'));
    }

    public function testATitleThatAlreadyCarriesTheLabelIsNotPrefixedTwice(): void
    {
        $one = (int) $this->twoRoles()->id;

        (new NotificationService())->send($one, 'ai.questions_failed', '[Instructor] Failed', 'Body', true, 'k1', $this->acme, 'instructor/x', new DateTimeImmutable('2026-10-10 08:00:00'));

        $this->assertSame(['Mentora: [Instructor] Failed'], array_column($this->mailer->sent, 'subject'));
    }
}
