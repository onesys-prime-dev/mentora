<?php

declare(strict_types=1);

use App\Services\Parents\ParentPortal;
use CodeIgniter\Config\Services;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\Shield\Entities\User;
use CodeIgniter\Shield\Models\UserModel;
use Tests\Support\CourseFactory;
use Tests\Support\PeopleFactory;
use Tests\Support\RouteTestCase;

/**
 * One Calendar (D28) at /calendar: the events of every role the person holds, each read as that role and tagged
 * with its source so a role chip can hide it (a chip per child for a parent). A parent sees their children's
 * deadlines and announcements, never their reminders. The old per-role pages move here.
 *
 * @internal
 */
final class CombinedCalendarTest extends RouteTestCase
{
    private const RANGE = '?from=2026-11-01+00:00:00&to=2026-11-30+23:59:59';

    private int $institution;
    private User $teacher;
    private User $child;
    private User $parent;
    private int $taught;
    private int $studied;

    protected function setUp(): void
    {
        parent::setUp();

        Services::resetSingle('settings');

        $this->institution = PeopleFactory::institution('CCT');
        $this->teacher     = PeopleFactory::person('instructor', 'Tess', 'Teacher', null, $this->institution);
        $this->child       = PeopleFactory::person('student', 'Ana', 'Lee', null, $this->institution);
        $this->parent      = PeopleFactory::person('parent', 'Pam', 'Lee', null, $this->institution);

        db_connect()->table('parent_student_links')->insert([
            'institution_id' => $this->institution, 'parent_user_id' => $this->parent->id, 'student_user_id' => $this->child->id, 'created_at' => date('Y-m-d H:i:s'),
        ]);

        $this->taught  = CourseFactory::offering('A');
        $this->studied = CourseFactory::offering('B');
        CourseFactory::assignInstructor($this->taught, $this->teacher);
        CourseFactory::assignInstructor($this->studied, PeopleFactory::person('instructor', 'Other', 'Teacher', null, $this->institution));
        CourseFactory::enroll($this->studied, $this->child);

        $this->quiz($this->taught, 'Quiz I set', '2026-11-10 17:00:00');
        $this->quiz($this->studied, 'Quiz Three', '2026-11-12 17:00:00');

        db_connect()->table('reminders')->insert([
            'user_id' => $this->child->id, 'title' => 'Buy a gift', 'remind_at' => '2026-11-10 09:00:00', 'status' => 'pending',
            'created_at' => date('Y-m-d H:i:s'), 'updated_at' => date('Y-m-d H:i:s'),
        ]);
    }

    protected function tearDown(): void
    {
        Services::resetSingle('settings');

        parent::tearDown();
    }

    private function quiz(int $offering, string $title, string $due): void
    {
        $id = CourseFactory::assessment($offering, $this->teacher, CourseFactory::module($offering));
        db_connect()->table('assessments')->where('id', $id)->update(['title' => $title, 'status' => 'Published', 'due_date' => $due]);
    }

    private function withRole(User $user, string $role): User
    {
        $user->addGroup($role);

        return model(UserModel::class)->findById($user->id);
    }

    /** @return array{int, string} */
    private function open(string $uri): array
    {
        try {
            $response = $this->call('GET', $uri)->response();

            return [$response->getStatusCode(), (string) $response->getBody()];
        } catch (PageNotFoundException) {
            return [404, ''];
        }
    }

    /** @return list<array<string, mixed>> */
    private function sources(string $body): array
    {
        $this->assertSame(1, preg_match('/data-sources="([^"]*)"/', $body, $m), 'the page lists its sources');

        return json_decode(html_entity_decode($m[1], ENT_QUOTES), true);
    }

    /** @return list<array<string, mixed>> */
    private function events(): array
    {
        [$status, $body] = $this->open('calendar/events' . self::RANGE);

        $this->assertSame(200, $status);

        return json_decode($body, true)['events'];
    }

    public function testASingleRoleGetsOneSourceAndNoChips(): void
    {
        $this->loggedInAs($this->teacher);

        [$status, $body] = $this->open('calendar');

        $this->assertSame(200, $status);
        $this->assertMatchesRegularExpression('/<h1[^>]*>.*Calendar/s', $body);
        $this->assertSame(['instructor'], array_column($this->sources($body), 'key'));
        $this->assertStringNotContainsString('data-role-chips', $body);
        $this->assertStringNotContainsString('aria-label="Show events of"', $body);
        $this->assertStringContainsString('data-role="instructor"', $body);
        $this->assertSame(['Quiz I set'], array_column($this->events(), 'title'));
    }

    public function testAnInstructorWhoStudiesGetsBothSourcesTaggedWithTheirRole(): void
    {
        $both = $this->withRole($this->teacher, 'student');
        CourseFactory::enroll($this->studied, $both);
        db_connect()->table('reminders')->insert([
            'user_id' => $both->id, 'title' => 'Mine', 'remind_at' => '2026-11-11 09:00:00', 'status' => 'pending',
            'created_at' => date('Y-m-d H:i:s'), 'updated_at' => date('Y-m-d H:i:s'),
        ]);
        $this->loggedInAs($both);

        [, $body] = $this->open('calendar');

        $this->assertSame([['key' => 'instructor', 'role' => 'instructor', 'label' => 'Instructor'], ['key' => 'student', 'role' => 'student', 'label' => 'Student']], $this->sources($body));
        $this->assertStringContainsString('data-role-chips', $body);
        // Own work first; the reminders and Add actions are the instructor's, as on their old page.
        $this->assertStringContainsString('data-role="instructor"', $body);
        $this->assertStringContainsString('data-api-base="' . site_url('instructor/api/calendar') . '"', $body);
        $this->assertStringContainsString('data-events-url="' . site_url('calendar/events') . '"', $body);

        $bySource = array_column($this->events(), 'source', 'title');
        $this->assertSame(['Quiz I set' => 'instructor', 'Mine' => null, 'Quiz Three' => 'student'], $bySource, 'each event once, with its role; a reminder has none');
    }

    public function testTheChipsFollowOwnWorkFirstThenOversight(): void
    {
        $person = $this->withRole($this->withRole($this->teacher, 'chairperson'), 'student');
        $this->loggedInAs($person);

        $this->assertSame(['instructor', 'student', 'chairperson'], array_column($this->sources($this->open('calendar')[1]), 'key'));
    }

    /** @return array<int, array<string, mixed>> offering id => the course the forms offer */
    private function courses(string $body): array
    {
        $this->assertSame(1, preg_match('/data-courses="([^"]*)"/', $body, $m));

        return array_column(json_decode(html_entity_decode($m[1], ENT_QUOTES), true), null, 'offering_id');
    }

    public function testAChairWhoTeachesOutsideTheirProgramGetsThatSectionAsAnInstructor(): void
    {
        $home    = \Tests\Support\DeanFactory::college('CCX');
        $program = \Tests\Support\DeanFactory::program(\Tests\Support\DeanFactory::department($home['college'], 'CCX'), 'CCX');
        $term    = \Tests\Support\DeanFactory::term($home['institution']);
        $chaired = \Tests\Support\DeanFactory::offering($program, $term, 'IT101');
        $chair   = $this->withRole(\Tests\Support\DeanFactory::chair((int) db_connect()->table('programs')->where('id', $program)->get()->getRowArray()['department_id']), 'instructor');
        CourseFactory::assignInstructor($this->taught, $chair);
        $this->loggedInAs($chair);

        $courses = $this->courses($this->open('calendar')[1]);

        // D1: the course picks the role. Its forms and deadline edits go through that role's own API.
        $this->assertSame('instructor', $courses[$this->taught]['role']);
        $this->assertSame(site_url('instructor/api/courses'), $courses[$this->taught]['courses_api']);
        $this->assertSame(site_url('instructor/api/calendar'), $courses[$this->taught]['calendar_api']);
        $this->assertArrayHasKey('content', $courses[$this->taught]['abilities']);
        $this->assertSame('chairperson', $courses[$chaired]['role']);
        $this->assertSame(site_url('chairperson/api/courses'), $courses[$chaired]['courses_api']);
    }

    public function testAStudentWhoTeachesGetsBothTheirTaughtAndTheirEnrolledCourses(): void
    {
        $both = $this->withRole($this->teacher, 'student');
        CourseFactory::enroll($this->studied, $both);
        $this->loggedInAs($both);

        $courses = $this->courses($this->open('calendar')[1]);

        // Reminders take any course; assessments and announcements only a taught one (the abilities say which).
        $this->assertSame(['instructor', 'student'], [$courses[$this->taught]['role'], $courses[$this->studied]['role']]);
        $this->assertNotEmpty($courses[$this->taught]['abilities']);
        $this->assertArrayNotHasKey('abilities', $courses[$this->studied]);
        $this->assertSame(site_url('student/api/calendar'), $courses[$this->studied]['calendar_api']);
    }

    public function testAStudentWhoTeachesAddsAReminderToACourseTheyStudyAndOneTheyTeach(): void
    {
        $both = $this->withRole($this->teacher, 'student');
        CourseFactory::enroll($this->studied, $both);
        $this->loggedInAs($both);

        // The page files a reminder through its course's calendar API (calendar.js calendarApi), as that course's
        // role: the page's own API (the highest role's) refuses a course they only take.
        $courses = $this->courses($this->open('calendar')[1]);

        foreach ([$this->studied, $this->taught] as $offering) {
            $api      = substr($courses[$offering]['calendar_api'], strlen(site_url()));
            $response = $this->withBodyFormat('json')->call('POST', $api . '/reminders', [
                'offering_id' => $offering, 'title' => 'Bring notes ' . $offering, 'remind_at' => '2026-11-20 09:00:00',
            ])->response();

            $this->assertSame(201, $response->getStatusCode(), $offering . ': ' . $response->getBody());
        }

        $this->assertSame(2, db_connect()->table('reminders')->where('user_id', $both->id)->countAllResults());
    }

    public function testAParentWithOneChildIsToldWhoseCalendarItIs(): void
    {
        $this->loggedInAs($this->parent);

        $body = html_entity_decode($this->open('calendar')[1], ENT_QUOTES);

        $this->assertStringContainsString("Ana's deadlines and announcements", $body);
    }

    public function testAParentSeesTheirChildsEventsButNeverTheirReminders(): void
    {
        $this->loggedInAs($this->parent);

        [$status, $body] = $this->open('calendar');

        $this->assertSame(200, $status);
        $this->assertSame([['key' => 'child-' . $this->child->id, 'role' => 'parent', 'label' => 'Parent: Ana']], $this->sources($body));
        $this->assertStringContainsString('data-role="parent"', $body, 'read-only');
        $this->assertStringNotContainsString('Buy a gift', $body);

        $events = $this->events();
        $this->assertSame(['Quiz Three'], array_column($events, 'title'));
        $this->assertSame(['child-' . $this->child->id], array_column($events, 'source'));
        $this->assertStringContainsString('Ana', (string) $events[0]['course'], 'the child is named on the event');
    }

    public function testAParentWhoTeachesGetsAChipForTheirChild(): void
    {
        $both = $this->withRole($this->parent, 'instructor');
        CourseFactory::assignInstructor($this->taught, $both);
        $this->loggedInAs($both);

        [, $body] = $this->open('calendar');

        $this->assertSame(['instructor', 'child-' . $this->child->id], array_column($this->sources($body), 'key'));
        $this->assertSame(['Quiz I set' => 'instructor', 'Quiz Three' => 'child-' . $this->child->id], array_column($this->events(), 'source', 'title'));
        $this->assertStringNotContainsString('Buy a gift', json_encode($this->events()));
    }

    public function testAParentNeverGetsAnotherFamilysChild(): void
    {
        $other  = PeopleFactory::person('parent', 'Olga', 'Other', null, $this->institution);
        $theirs = PeopleFactory::person('student', 'Tom', 'Tan', null, $this->institution);
        db_connect()->table('parent_student_links')->insert(['institution_id' => $this->institution, 'parent_user_id' => $other->id, 'student_user_id' => $theirs->id, 'created_at' => date('Y-m-d H:i:s')]);
        $own = CourseFactory::offering('C');
        CourseFactory::enroll($own, $theirs);
        $this->quiz($own, 'Toms quiz', '2026-11-13 17:00:00');
        $this->loggedInAs($this->parent);

        $this->assertSame(404, $this->open('parent/children/' . $theirs->id . '/calendar')[0], 'the old address keeps its filter');
        $this->assertSame(404, $this->open('parent/children/' . $theirs->id . '/api/calendar/events' . self::RANGE)[0]);
        $this->assertNotContains('Toms quiz', array_column($this->events(), 'title'));
    }

    public function testAChildsOldCalendarOpensWithOnlyThatChildsChipPressed(): void
    {
        $ben = PeopleFactory::person('student', 'Ben', 'Lee', null, $this->institution);
        db_connect()->table('parent_student_links')->insert(['institution_id' => $this->institution, 'parent_user_id' => $this->parent->id, 'student_user_id' => $ben->id, 'created_at' => date('Y-m-d H:i:s')]);
        $this->loggedInAs($this->parent);

        $moved = $this->call('GET', 'parent/children/' . $ben->id . '/calendar?view=month')->response();

        $this->assertSame(301, $moved->getStatusCode());
        $this->assertSame(site_url('calendar') . '?child=' . $ben->id . '&view=month', $moved->getHeaderLine('Location'));

        [$status, $body] = $this->open('calendar?child=' . $ben->id);

        $this->assertSame(200, $status);
        $this->assertSame(['child-' . $this->child->id, 'child-' . $ben->id], array_column($this->sources($body), 'key'), 'every chip is still there');
        $this->assertStringContainsString('data-only-source="child-' . $ben->id . '"', $body);

        // A child who is not theirs, or no number, presses nothing out.
        $stranger = PeopleFactory::person('student', 'Zed', 'Tan', null, $this->institution);

        foreach (['calendar?child=' . $stranger->id, 'calendar?child=x', 'calendar'] as $uri) {
            [$status, $body] = $this->open($uri);

            $this->assertSame(200, $status, $uri);
            $this->assertStringNotContainsString('data-only-source', $body, $uri);
        }
    }

    public function testAParentOnlyPersonGetsTheExplanationWhenThereIsNothingToShow(): void
    {
        $this->loggedInAs(PeopleFactory::person('parent', 'Lone', 'Parent', null, $this->institution));
        $this->assertStringContainsString('not linked to a student yet', $this->open('calendar')[1]);

        (new ParentPortal())->setInstitutionOn($this->institution, false);
        $this->loggedInAs($this->parent);
        [$status, $body] = $this->open('calendar');

        $this->assertSame(200, $status);
        $this->assertStringContainsString('parent portal is switched off', $body);
        $this->assertSame([], $this->events());
    }

    public function testSomeoneWithNoCalendarRoleGetsAnEmptyState(): void
    {
        $this->loggedInAs(PeopleFactory::person('institutional_admin', 'Ada', 'Admin', null, $this->institution));

        [$status, $body] = $this->open('calendar');

        $this->assertSame(200, $status);
        $this->assertStringContainsString('Nothing to show on a calendar', $body);
        $this->assertSame([], $this->events());
    }

    public function testAnInvalidRangeIsA400(): void
    {
        $this->loggedInAs($this->teacher);

        $this->assertSame(400, $this->open('calendar/events?from=nope&to=never')[0]);
    }

    public function testEachOldPageMovesHereKeepingTheQuery(): void
    {
        $chair = PeopleFactory::person('chairperson', 'Cara', 'Chair', null, $this->institution);

        foreach ([
            [$this->child, 'student/calendar'], [$this->teacher, 'instructor/calendar'], [$chair, 'chairperson/calendar'],
            [$this->parent, 'parent/calendar'], [$this->parent, 'parent/children/' . $this->child->id . '/calendar'],
            [$this->child, 'student/schedule'], [$this->teacher, 'instructor/schedule'], [$chair, 'chairperson/schedule'],
        ] as [$user, $old]) {
            $this->loggedInAs($user);
            $page = str_ends_with($old, 'schedule') ? 'schedule' : 'calendar';

            $moved = $this->call('GET', $old . '?view=month&x=1')->response();
            // A child's old page names the child, so their chip is the one pressed.
            $child = str_starts_with($old, 'parent/children/') ? 'child=' . $this->child->id . '&' : '';

            $this->assertSame(301, $moved->getStatusCode(), $old);
            $this->assertSame(site_url($page) . '?' . $child . 'view=month&x=1', $moved->getHeaderLine('Location'), $old);
            $this->assertSame(200, $this->open($page . '?view=month&x=1')[0], $old);
        }
    }

    public function testTheOldPagesKeepTheirRoleFilters(): void
    {
        $this->loggedInAs($this->child);

        foreach (['instructor/calendar', 'chairperson/schedule', 'parent/calendar', 'parent/children/' . $this->child->id . '/calendar'] as $old) {
            $this->assertNotSame(301, $this->open($old)[0], $old);
        }
    }

    public function testALoggedOutVisitorIsSentToLogin(): void
    {
        foreach (['calendar', 'calendar/events' . self::RANGE, 'schedule'] as $uri) {
            $this->assertContains($this->open($uri)[0], [302, 303, 401, 403], $uri);
        }
    }
}
