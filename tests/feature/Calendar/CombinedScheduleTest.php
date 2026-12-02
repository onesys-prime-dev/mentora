<?php

declare(strict_types=1);

use CodeIgniter\Shield\Entities\User;
use CodeIgniter\Shield\Models\UserModel;
use Tests\Support\CourseFactory;
use Tests\Support\PeopleFactory;
use Tests\Support\RouteTestCase;

/**
 * One Schedule (D28) at /schedule: the weekly classes of every role the person holds, each block tagged with its
 * role for the chips; a management page (panel, <h1>), a stacked day list on a phone, and an error state.
 *
 * @internal
 */
final class CombinedScheduleTest extends RouteTestCase
{
    private int $institution;
    private User $teacher;
    private int $taught;
    private int $studied;

    protected function setUp(): void
    {
        parent::setUp();

        $this->institution = PeopleFactory::institution('CST');
        $this->teacher     = PeopleFactory::person('instructor', 'Tess', 'Teacher', null, $this->institution);
        $this->taught      = CourseFactory::offering('A');
        $this->studied     = CourseFactory::offering('B');
        CourseFactory::assignInstructor($this->taught, $this->teacher);

        foreach ([[$this->taught, 'tue'], [$this->studied, 'wed']] as [$offering, $day]) {
            db_connect()->table('course_schedules')->insert([
                'offering_id' => $offering, 'day_of_week' => $day, 'start_time' => '09:00:00', 'end_time' => '10:30:00', 'room' => 'Room 1', 'delivery_mode' => 'onsite',
            ]);
        }
    }

    private function page(User $user): string
    {
        $this->loggedInAs($user);
        $response = $this->call('GET', 'schedule')->response();

        $this->assertSame(200, $response->getStatusCode());

        return (string) $response->getBody();
    }

    public function testASingleRoleGetsAHeadedPanelAndNoChips(): void
    {
        $body = $this->page($this->teacher);

        $this->assertMatchesRegularExpression('/<h1[^>]*>.*Schedule/s', $body);
        $this->assertStringContainsString('data-page-panel', $body);
        $this->assertStringNotContainsString('data-role-chips', $body);
        $this->assertSame(2, substr_count($body, 'data-source="instructor"'), 'the block in the grid and in the phone list');
        $this->assertStringContainsString('data-schedule-days', $body, 'the phone day list');
        $this->assertStringContainsString('instructor/courses/' . $this->taught . '/', $body);
    }

    public function testAnInstructorWhoStudiesGetsBothRolesWithChips(): void
    {
        $this->teacher->addGroup('student');
        $both = model(UserModel::class)->findById($this->teacher->id);
        CourseFactory::enroll($this->studied, $both);

        $body = $this->page($both);

        $this->assertStringContainsString('data-role-chips', $body);
        $this->assertSame(1, preg_match('/data-sources="([^"]*)"/', $body, $m));
        $this->assertSame(['instructor', 'student'], array_column(json_decode(html_entity_decode($m[1], ENT_QUOTES), true), 'key'));
        $this->assertSame(2, substr_count($body, 'data-source="instructor"'));
        $this->assertSame(2, substr_count($body, 'data-source="student"'));
        $this->assertStringContainsString('student/courses/' . $this->studied . '/', $body, 'each block links into its own role\'s area');
    }

    public function testTheEmptyStateNamesEveryRoleHeld(): void
    {
        $both = $this->withStudent(PeopleFactory::person('instructor', 'New', 'Teacher', null, $this->institution));

        $body = html_entity_decode($this->page($both), ENT_QUOTES);

        $this->assertStringContainsString("You aren't teaching or taking any sections yet", $body);
        $this->assertStringNotContainsString("You aren't teaching any sections yet", $body);
    }

    private function withStudent(User $user): User
    {
        $user->addGroup('student');

        return model(UserModel::class)->findById($user->id);
    }

    public function testSomeoneWithNoScheduleRoleGetsAnEmptyState(): void
    {
        $body = $this->page(PeopleFactory::person('parent', 'Pam', 'Parent', null, $this->institution));

        $this->assertMatchesRegularExpression('/<h1[^>]*>.*Schedule/s', $body);
        $this->assertStringContainsString('No classes to show', $body);
    }

    public function testALoadFailureShowsTheErrorState(): void
    {
        $this->loggedInAs($this->teacher);

        $body = view('pages/schedule/index', ['title' => 'Schedule', 'page' => 'schedule', 'user' => $this->teacher, 'loadError' => true, 'sources' => []]);

        $this->assertMatchesRegularExpression('/<h1[^>]*>.*Schedule/s', $body);
        $this->assertStringContainsString('role="alert"', $body);
        $this->assertStringContainsString('Your schedule could not be loaded', $body);
        $this->assertStringContainsString('href="' . site_url('schedule') . '"', $body, 'Try again');
    }
}
