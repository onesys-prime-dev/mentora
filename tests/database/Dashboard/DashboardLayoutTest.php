<?php

declare(strict_types=1);

use App\Services\Dashboard\DashboardLayout;
use CodeIgniter\Shield\Entities\User;
use CodeIgniter\Shield\Models\UserModel;
use Tests\Support\DatabaseTestCase;
use Tests\Support\PeopleFactory;

/**
 * The person's own home layout (D3): one saved order + hidden list across every role held, merged with the
 * widgets they have today (a new role's widgets at their default place, a lost role's dropped).
 *
 * @internal
 */
final class DashboardLayoutTest extends DatabaseTestCase
{
    protected bool $isolateTests = true;

    private const STUDENT = ['student:key-metrics', 'student:upcoming-tasks', 'student:my-courses', 'student:announcements', 'student:reminders'];

    private function student(): User
    {
        return PeopleFactory::person('student', 'Stu', 'Dent', null, PeopleFactory::institution('LAY', 'active', 'Layout U'));
    }

    protected function tearDown(): void
    {
        session()->remove(['impersonator_id', 'impersonation']);

        parent::tearDown();
    }

    public function testWithNothingSavedTheDefaultOrderShows(): void
    {
        $user = $this->student();

        $this->assertSame(self::STUDENT, DashboardLayout::catalogue($user));
        $this->assertSame(self::STUDENT, DashboardLayout::for($user));
        $this->assertSame([], DashboardLayout::hidden($user));
    }

    public function testMovingAndHidingIsSavedForThePerson(): void
    {
        $user = $this->student();

        DashboardLayout::apply($user, 'up', 'student:my-courses');
        DashboardLayout::apply($user, 'toggle', 'student:reminders');

        $this->assertSame(['student:key-metrics', 'student:my-courses', 'student:upcoming-tasks', 'student:announcements'], DashboardLayout::for($user));
        $this->assertSame(['student:reminders'], DashboardLayout::hidden($user));

        DashboardLayout::apply($user, 'toggle', 'student:reminders');
        $this->assertSame([], DashboardLayout::hidden($user));
        $this->assertSame(1, db_connect()->table('dashboard_layouts')->where('user_id', $user->id)->countAllResults());
    }

    public function testTheEndsDoNotMove(): void
    {
        $user = $this->student();

        DashboardLayout::apply($user, 'up', 'student:key-metrics');
        DashboardLayout::apply($user, 'down', 'student:reminders');

        $this->assertSame(self::STUDENT, DashboardLayout::for($user));
    }

    public function testANewRoleArrivesInItsDefaultPlaceAndALostWidgetIsDropped(): void
    {
        $user = $this->student();
        DashboardLayout::save($user, ['student:reminders', ...array_values(array_diff(self::STUDENT, ['student:reminders']))], ['student:announcements']);

        // A layout saved while the home still had quick access (now in the launcher): that key is dropped.
        $saved = json_decode((string) db_connect()->table('dashboard_layouts')->where('user_id', $user->id)->get()->getRow()->layout, true);
        db_connect()->table('dashboard_layouts')->where('user_id', $user->id)->update(['layout' => json_encode(['order' => [...$saved['order'], 'student:quick-access'], 'hidden' => $saved['hidden']])]);

        // Instructor ranks above student: its widgets come first.
        $user->addGroup('instructor');
        $user = model(UserModel::class)->findById((int) $user->id);

        $this->assertSame([
            'instructor:teaching-load', 'instructor:grading-queue', 'instructor:at-risk-students', 'instructor:class-progress', 'instructor:content-status',
            'student:reminders', 'student:key-metrics', 'student:upcoming-tasks', 'student:my-courses',
        ], DashboardLayout::for($user));
        $this->assertSame(['student:announcements'], DashboardLayout::hidden($user));
    }

    public function testUnknownKeysAreRefused(): void
    {
        $user = $this->student();

        $this->expectException(InvalidArgumentException::class);
        DashboardLayout::save($user, [...self::STUDENT, 'dean:college-snapshot'], []);
    }

    public function testAnUnknownMoveIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        DashboardLayout::apply($this->student(), 'toggle', 'instructor:grading-queue');
    }

    public function testResetGoesBackToTheDefault(): void
    {
        $user = $this->student();
        DashboardLayout::apply($user, 'toggle', 'student:reminders');

        DashboardLayout::reset($user);

        $this->assertSame(self::STUDENT, DashboardLayout::for($user));
        $this->assertSame(0, db_connect()->table('dashboard_layouts')->where('user_id', $user->id)->countAllResults());
    }

    public function testNothingIsSavedDuringViewAs(): void
    {
        $user = $this->student();
        session()->set(['impersonator_id' => 1, 'impersonation' => ['target_id' => $user->id, 'expires_at' => time() + 600]]);

        foreach ([static fn () => DashboardLayout::apply($user, 'toggle', 'student:reminders'), static fn () => DashboardLayout::reset($user)] as $write) {
            try {
                $write();
                $this->fail('a write went through during view as');
            } catch (RuntimeException $e) {
                $this->assertStringContainsString('view', $e->getMessage());
            }
        }

        $this->assertSame(0, db_connect()->table('dashboard_layouts')->countAllResults());
    }
}
