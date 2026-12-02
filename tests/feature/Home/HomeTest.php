<?php

declare(strict_types=1);

use App\Controllers\Dashboard\DashboardController;
use App\Filters\AccountStateFilter;
use App\Services\Admin\PermissionMatrix;
use App\Services\Admin\Impersonation;
use App\Services\Dashboard\DashboardLayout;
use App\Services\Dashboard\NeedsYou;
use CodeIgniter\Config\Services;
use CodeIgniter\Shield\Entities\User;
use CodeIgniter\Shield\Models\UserModel;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\CourseFactory;
use Tests\Support\DeanFactory;
use Tests\Support\PeopleFactory;
use Tests\Support\RouteTestCase;

/**
 * The one home at `/` (D22): a profile card listing every role held, the top role's section beside it, "Needs you"
 * in the middle and the other role sections highest first; phone tabs "Needs you" + one per role. The old role
 * dashboards send people here; the system administrator keeps the Administration home.
 *
 * @internal
 */
final class HomeTest extends RouteTestCase
{
    private int $institution;

    protected function setUp(): void
    {
        parent::setUp();

        Services::resetSingle('settings');
        Services::resetSingle('auditLogger');

        $this->institution = PeopleFactory::institution('HOME', 'active', 'Home University');
    }

    private function home(User $user): string
    {
        $this->loggedInAs($user);

        $response = $this->call('GET', '/')->response();

        $this->assertSame(200, $response->getStatusCode());

        return (string) $response->getBody();
    }

    private function xpath(string $html): DOMXPath
    {
        $doc = new DOMDocument();
        libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="utf-8"?>' . $html);
        libxml_clear_errors();

        return new DOMXPath($doc);
    }

    /** @return list<string> the data-home-section values, in page order */
    private function sections(string $html): array
    {
        $out = [];

        foreach ($this->xpath($html)->query('//*[@data-home-section]') as $node) {
            $out[] = $node->getAttribute('data-home-section');
        }

        return $out;
    }

    private function refetch(User $user): User
    {
        return model(UserModel::class)->findById((int) $user->id);
    }

    public function testSingleRoleSeesOneSection(): void
    {
        $body = $this->home(PeopleFactory::person('student', 'Stu', 'Dent', null, $this->institution));

        $this->assertSame(['student'], $this->sections($body));
        $this->assertStringContainsString('data-home-needs', $body);
        $this->assertMatchesRegularExpression('/data-home-roles[^>]*>.*Student/s', $body);
        // The student's own widgets, drawn as the student.
        $this->assertStringContainsString('<!-- my courses -->', $body);
    }

    public function testDuplicateCardsAreGone(): void
    {
        // H2, H4, H5, H7, H8: Needs you is the one "to act on" list; these cards no longer exist.
        $home = DeanFactory::college('DUPC', $this->institution);
        $dean = DeanFactory::dean($this->institution, $home['college']);
        $dean->addGroup('instructor', 'chairperson', 'student');
        $body = $this->home($this->refetch($dean));

        foreach (['<!-- pending tasks card -->', '<!-- grading queue -->', '<!-- at-risk students -->', '<!-- content status -->', '<!-- needs attention (chairperson) -->', '<!-- needs attention (dean) -->'] as $card) {
            $this->assertStringNotContainsString($card, $body);
        }
    }

    public function testASavedLayoutWithRemovedCardsStillRenders(): void
    {
        $teacher = PeopleFactory::person('instructor', 'Tea', 'Cher', null, $this->institution);
        db_connect()->table('dashboard_layouts')->insert([
            'user_id'    => $teacher->id,
            'layout'     => json_encode(['order' => ['instructor:grading-queue', 'instructor:class-progress', 'instructor:teaching-load'], 'hidden' => ['instructor:content-status']]),
            'updated_at' => date('Y-m-d H:i:s'),
        ]);

        $body = $this->home($teacher);

        $this->assertStringNotContainsString('data-widget-error', $body);
        $this->assertStringNotContainsString('<!-- grading queue -->', $body);
        $this->assertNotSame([], $this->layoutKeys($this->editHome($teacher)));
    }

    public function testStudentMyCoursesUsesCourseCards(): void
    {
        // H3: the Courses page's card, compact, in a large card that leads the right column.
        $student  = PeopleFactory::person('student', 'Stu', 'Dent', null, $this->institution);
        $offering = CourseFactory::offering();
        CourseFactory::enroll($offering, $student);

        $x    = $this->xpath($this->home($student));
        $card = $x->query("//*[@data-home-others]//a[@aria-labelledby='course-title-{$offering}']");

        $this->assertSame(1, $card->length, 'a course card in the right column');
        $this->assertStringContainsString('student/courses/' . $offering . '/', $card->item(0)->getAttribute('href'));
        $this->assertSame(1, $x->query("//a[@aria-labelledby='course-title-{$offering}']//*[@role='progressbar'][@aria-label='Your progress']")->length);
        $this->assertSame(1, $x->query('//*[@data-home-others]//*[@data-home-tall][.//comment()[normalize-space()="my courses"]]')->length, 'the tall, wide cell');
    }

    public function testInstructorMySectionsAndAnnouncements(): void
    {
        // H6: Teaching Load and Class Progress are one card; Announcements takes the freed slot.
        $teacher  = PeopleFactory::person('instructor', 'Tea', 'Cher', null, $this->institution);
        $offering = CourseFactory::offering();
        CourseFactory::assignInstructor($offering, $teacher);
        CourseFactory::items(CourseFactory::unit(CourseFactory::module($offering)), [['title' => 'One'], ['title' => 'Two']]);
        CourseFactory::enroll($offering, PeopleFactory::person('student', 'Stu', 'Dent', null, $this->institution));

        $body = $this->home($teacher);
        $x    = $this->xpath($body);
        $row  = $x->query('//*[@data-section-row]');

        $this->assertSame(1, $row->length);
        // The Courses page's card (Phase 10): cover, class progress, and the roster against capacity.
        $this->assertSame(1, $x->query('.//img', $row->item(0))->length);
        $this->assertSame('Class progress', $x->query('.//*[@role="progressbar"]', $row->item(0))->item(0)->getAttribute('aria-label'));
        $this->assertMatchesRegularExpression('#^1 / \d+ students$#', trim($x->query('.//*[@data-course-roster]', $row->item(0))->item(0)->textContent));
        $this->assertSame('0', $x->query('.//*[@role="progressbar"]', $row->item(0))->item(0)->getAttribute('aria-valuenow'));
        // The tall card leads the wide column; the rail takes Announcements (first by default for that reason).
        $this->assertSame(1, $x->query('//*[@data-home-others]//*[@data-home-tall]//*[@data-section-row]')->length);
        $this->assertStringContainsString('<!-- announcements -->', $x->document->saveHTML($x->query('//*[@data-home-rail]')->item(0)));
        $this->assertStringContainsString('<!-- announcements -->', $body);

        foreach (['<!-- teaching load -->', '<!-- class progress -->'] as $old) {
            $this->assertStringNotContainsString($old, $body);
        }

        $this->assertStringContainsString("You're not teaching a section this term", $this->home(PeopleFactory::person('instructor', 'New', 'Hire', null, $this->institution)));
    }

    public function testMySectionsShowsTheClassProgressTheCoursesPageShows(): void
    {
        // Review I-2: the same card reads the same number on both pages (CourseService::classProgress, by item).
        $teacher  = PeopleFactory::person('instructor', 'Tea', 'Cher', null, $this->institution);
        $student  = PeopleFactory::person('student', 'Stu', 'Dent', null, $this->institution);
        $offering = CourseFactory::offering();
        CourseFactory::assignInstructor($offering, $teacher);
        CourseFactory::enroll($offering, $student);
        $done = CourseFactory::items(CourseFactory::unit(CourseFactory::module($offering)), [[], [], []]);
        CourseFactory::items(CourseFactory::unit(CourseFactory::module($offering, 'published', 2)), [[]]);

        foreach ($done as $item) {
            CourseFactory::progress($item, $student);
        }

        // 3 of 4 items: 75%, where an average of the two modules would read 50%.
        $bar = $this->xpath($this->home($teacher))->query('//*[@data-section-row]//*[@role="progressbar"]')->item(0);
        $this->assertSame('75', $bar->getAttribute('aria-valuenow'));
    }

    public function testTheRosterLineWarnsOnlyWhenFull(): void
    {
        // The database keeps capacity at 1 or more (chk_offerings_capacity); the card still never calls 0 "full".
        $roster = function (int $enrolled, int $capacity): DOMElement {
            $card = view('pages/courses/partials/course-card', ['course' => ['offering_id' => 1, 'slug' => 'x', 'course_code' => 'IT1', 'section_code' => 'A', 'course_title' => 'T', 'enrolled' => $enrolled, 'capacity' => $capacity], 'userRole' => 'instructor', 'isInstructor' => true, 'roster' => true], ['saveData' => false]);

            return $this->xpath($card)->query('//*[@data-course-roster]')->item(0);
        };

        $this->assertSame('40 / 40 students', trim($roster(40, 40)->textContent));
        $this->assertStringContainsString('text-warn', $roster(40, 40)->getAttribute('class'));
        $this->assertStringNotContainsString('text-warn', $roster(39, 40)->getAttribute('class'));
        $this->assertSame('1 student', trim($roster(1, 0)->textContent));
        $this->assertStringNotContainsString('text-warn', $roster(1, 0)->getAttribute('class'));
        $this->assertSame(0, $this->xpath(view('pages/courses/partials/course-card', ['course' => ['offering_id' => 1, 'course_code' => 'IT1', 'section_code' => 'A', 'course_title' => 'T', 'enrolled' => 3, 'capacity' => 4]], ['saveData' => false]))->query('//*[@data-course-roster]')->length, 'the Courses page passes no roster');
    }

    public function testMySectionsProgressLeavesOutModulesWithNothingInThem(): void
    {
        $teacher  = PeopleFactory::person('instructor', 'Tea', 'Cher', null, $this->institution);
        $student  = PeopleFactory::person('student', 'Stu', 'Dent', null, $this->institution);
        $offering = CourseFactory::offering();
        CourseFactory::assignInstructor($offering, $teacher);
        $items = CourseFactory::items(CourseFactory::unit(CourseFactory::module($offering)), [['title' => 'One'], ['title' => 'Two']]);
        CourseFactory::module($offering, 'published', 2);
        CourseFactory::enroll($offering, $student);
        CourseFactory::progress($items[0], $student);

        $x = $this->xpath($this->home($teacher));

        // Half of the one module with items is done: 50%, not pulled to 25% by the empty module.
        $this->assertSame('50', $x->query('//*[@data-section-row]//*[@role="progressbar"]')->item(0)->getAttribute('aria-valuenow'));
    }

    public function testStudentMyCoursesNameTheInstructor(): void
    {
        $student  = PeopleFactory::person('student', 'Stu', 'Dent', null, $this->institution);
        $offering = CourseFactory::offering();
        CourseFactory::assignInstructor($offering, PeopleFactory::person('instructor', 'Ina', 'Structor', null, $this->institution));
        CourseFactory::enroll($offering, $student);

        $this->assertStringContainsString('Instr. Ina Structor', $this->home($student));
    }

    public function testOnlyTheProfileCardsAvatarOpensTheProfile(): void
    {
        // Phase 10 (user correction): the card itself does nothing on hover or click; its avatar works as an avatar
        // does elsewhere (shared/person-card.js). The email shows under the name.
        $student = PeopleFactory::person('student', 'Stu', 'Dent', null, $this->institution);
        $x       = $this->xpath($this->home($student));
        $card    = $x->query('//*[@data-home-profile]')->item(0);

        $this->assertSame('div', $card->nodeName);
        $this->assertFalse($card->hasAttribute('data-person-avatar'));
        $this->assertFalse($card->hasAttribute('data-profile-menu-trigger'));
        $this->assertStringNotContainsString('cursor-pointer', $card->getAttribute('class'));

        $avatar = $x->query('.//button[@data-person-avatar]', $card);
        $this->assertSame(1, $avatar->length, 'the avatar is the only control');
        $this->assertSame((string) $student->id, $avatar->item(0)->getAttribute('data-person-avatar'));
        $this->assertSame("Open Stu Dent's profile", $avatar->item(0)->getAttribute('aria-label'));
        $this->assertSame(1, $x->query('.//button | .//a', $card)->length);

        // A student's card shows no email; anyone else's shows it under the name.
        $this->assertSame(0, $x->query('.//*[@data-home-email]', $card)->length);
        $teacher = PeopleFactory::person('instructor', 'Tea', 'Cher', null, $this->institution);
        $this->assertSame((string) $teacher->email, trim($this->xpath($this->home($teacher))->query('//*[@data-home-profile]//*[@data-home-email]')->item(0)->textContent));
        $this->assertSame(1, $x->query('.//*[@data-home-roles]//*[@data-home-role="student"]', $card)->length);
    }

    public function testThreeRolesInRankOrder(): void
    {
        $home = DeanFactory::college('HOMEC', $this->institution);
        $dean = DeanFactory::dean($this->institution, $home['college']);
        $dean->addGroup('parent');
        $dean->addGroup('instructor');
        $dean = $this->refetch($dean);

        $body = $this->home($dean);

        $this->assertSame(['dean', 'instructor', 'parent'], $this->sections($body));

        $roles = [];
        foreach ($this->xpath($body)->query('//*[@data-home-roles]//*[@data-home-role]') as $node) {
            $roles[] = $node->getAttribute('data-home-role');
        }
        $this->assertSame(['dean', 'instructor', 'parent'], $roles, 'the profile card lists every role, highest first');

        // H14: each role its own chip colour and icon, still labelled in words.
        foreach ($roles as $role) {
            $chip = $this->xpath($body)->query("//*[@data-home-roles]//*[@data-home-role='{$role}']")->item(0);
            $this->assertStringContainsString('role-chip-' . $role, $chip->getAttribute('class'));
            $this->assertSame(1, $chip->getElementsByTagName('svg')->length, "{$role} chip has an icon");
        }

        // The dean's section sits in the rail beside the profile; the others in the right column.
        $x = $this->xpath($body);
        $this->assertSame(1, $x->query('//*[@data-home-rail]//*[@data-home-section="dean"]')->length);
        $this->assertSame(1, $x->query('//*[@data-home-others]//*[@data-home-section="instructor"]')->length);
        $this->assertSame(1, $x->query('//*[@data-home-others]//*[@data-home-section="parent"]')->length);

        // Each section is drawn as its own role: the instructor's links go to the instructor area.
        $this->assertStringContainsString('<!-- my sections -->', $body);
        // A parent linked to nobody sees why, in the parent section.
        $this->assertSame(1, $x->query('//*[@data-home-section="parent"]//*[@data-home-blocked][contains(., "You are not linked to a student yet")]')->length);
    }

    public function testPhoneTabsAreNeedsYouThenOnePerRole(): void
    {
        $chair = DeanFactory::chair(DeanFactory::department(DeanFactory::college('HOMEP', $this->institution)['college'], 'HP'));
        $chair->addGroup('instructor');
        $body = $this->home($this->refetch($chair));
        $x    = $this->xpath($body);

        $tabs = [];
        foreach ($x->query('//*[@data-phone-tabs]//*[@data-phone-tab]') as $node) {
            $tabs[] = $node->getAttribute('data-phone-tab') . ':' . trim($node->textContent);
        }

        $this->assertSame(['needs:Needs you', 'chairperson:Chairperson', 'instructor:Instructor'], $tabs);
        $this->assertSame(1, $x->query('//*[@data-home-needs][@data-phone-panel="needs"][@data-phone-active]')->length, 'Needs you shows first on a phone');
        $this->assertSame(0, $x->query('//*[@data-home-section="instructor"][@data-phone-active]')->length);
        $this->assertGreaterThan(0, $x->query('//*[@data-phone-panel="instructor"]')->length);
    }

    public function testNeedsYouListsItsItemsWithRoleChipsAndSeeAll(): void
    {
        $items = [];
        foreach (range(1, 7) as $i) {
            $items[] = ['tier' => $i <= 2 ? 1 : ($i <= 5 ? 2 : 3), 'role' => 'dean', 'label' => $i === 7 ? 'Parent: Ana' : 'Dean', 'title' => "Item {$i}", 'meta' => "Meta {$i}", 'url' => site_url('approvals'), 'due' => null, 'since' => '', 'tool' => 'approvals', 'count' => 1];
        }

        $html = view('pages/home/partials/needs-you', ['needs' => ['items' => $items, 'total' => 12], 'chips' => true], ['saveData' => false]);
        $x    = $this->xpath($html);

        $this->assertSame(7, $x->query('//*[@data-needs-item]')->length);
        $this->assertSame(7, $x->query('//*[@data-needs-item]//*[@data-role="role-chip"]')->length);

        // Someone with one role sees no role chips (decision 3), but still every item.
        $single = $this->xpath(view('pages/home/partials/needs-you', ['needs' => ['items' => $items, 'total' => 12], 'chips' => false], ['saveData' => false]));
        $this->assertSame(7, $single->query('//*[@data-needs-item]')->length);
        $this->assertSame(0, $single->query('//*[@data-role="role-chip"]')->length);
        $this->assertSame(1, $x->query('//*[@data-role="role-chip"][normalize-space(.)="Parent: Ana"]')->length);
        $this->assertMatchesRegularExpression('/See all \(12\)/', $html);
        // The header is the link (Phase 10); "See all (n)" is its text, not a second link.
        $this->assertSame(1, $x->query('//a[@data-card-header][contains(@href, "needs-you")]')->length);
        $this->assertSame(0, $x->query('//a[@data-needs-all]')->length);
        // Each group is named once (design A: its header carries the name, an icon and its count).
        foreach (['Waiting on you', 'Due this week', 'Heads-up'] as $tier) {
            $this->assertSame(1, substr_count($html, $tier), $tier);
        }
    }

    public function testNeedsYouSaysAllCaughtUpWhenNothingWaits(): void
    {
        $body = $this->home(PeopleFactory::person('student', 'Calm', 'One', null, $this->institution));

        $this->assertStringContainsString(esc(NeedsYou::EMPTY), $body);
        $this->assertStringNotContainsString('data-needs-all', $body);
    }

    public function testTheFullListPageShowsEveryItem(): void
    {
        $parent = PeopleFactory::person('parent', 'Pam', 'Lone', null, $this->institution);
        $this->loggedInAs($parent);

        $response = $this->call('GET', 'needs-you')->response();

        $this->assertSame(200, $response->getStatusCode());
        $this->assertStringContainsString('You are not linked to a student yet', (string) $response->getBody());
        $this->assertStringContainsString('data-needs-item', (string) $response->getBody());
    }

    public function testAWidgetThatFailsShowsAnErrorOnlyForThatWidget(): void
    {
        $student = PeopleFactory::person('student', 'Err', 'One', null, $this->institution);
        $this->loggedInAs($student);

        $html = view('pages/home/partials/section', [
            'user'    => $student,
            'role'    => 'student',
            'label'   => 'Student',
            'widgets' => [
                ['partial' => 'pages/dashboard/partials/reminders', 'data' => ['reminders' => []]],
                ['partial' => 'pages/dashboard/partials/my-courses', 'data' => null],
            ],
            'readOnly' => false,
        ], ['saveData' => false]);

        $this->assertSame(1, substr_count($html, 'role="alert"'));
        $this->assertStringContainsString('<!-- reminders -->', $html);
    }

    public function testViewAsIsReadOnly(): void
    {
        $student = PeopleFactory::person('student', 'Stu', 'Dent', 'stu@home.example', $this->institution);

        $this->assertStringContainsString('data-home-edit', $this->home($student), 'the edit button is there for the person');

        $admin = $this->refetch(CourseFactory::user('admin'));
        $this->loggedInAs($admin);
        $this->withSession();
        $_SESSION[AccountStateFilter::SIGNED_IN_AT] = time() - 60;
        $_SESSION['reauth']                         = ['user' => $admin->id, 'at' => time()];
        $this->withSession();
        Services::resetSingle('auth');
        $this->step('POST', "admin/users/{$student->id}/impersonate", ['reason' => 'Ticket 1']);
        $this->assertTrue(Impersonation::active());

        Services::resetSingle('auth');
        $response = $this->step('GET', '/')->response();
        $body     = (string) $response->getBody();

        $this->assertSame(200, $response->getStatusCode());
        $this->assertStringContainsString('data-home-readonly', $body);
        $this->assertStringNotContainsString('data-home-edit', $body);
        $this->assertStringNotContainsString('aria-label="Add a reminder"', $body);
    }

    public function testTheSystemAdministratorStillLandsOnTheAdministrationHome(): void
    {
        $this->loggedInAs($this->refetch(CourseFactory::user('admin')));

        $response = $this->call('GET', '/')->response();

        $this->assertSame(302, $response->getStatusCode());
        $this->assertStringEndsWith('admin/dashboard', $response->getHeaderLine('Location'));
    }

    public function testTheInstitutionalAdministratorSeesTheInstitutionSection(): void
    {
        PeopleFactory::person('student', 'Stu', 'One', null, $this->institution);

        $body = $this->home(PeopleFactory::person('institutional_admin', 'Ida', 'Admin', null, $this->institution));

        $this->assertSame(['institutional_admin'], $this->sections($body));
        $this->assertStringContainsString('Home University', $body);
        $this->assertStringContainsString('data-section="snapshot"', $body);
        $this->assertMatchesRegularExpression('/data-role-count="student">1</', $body);
        $this->assertMatchesRegularExpression('/data-phone-tab="institutional_admin"[^>]*>\s*Institution\s*</', $body);
    }

    /** @return iterable<string, array{string, string}> */
    public static function oldDashboards(): iterable
    {
        foreach (['student', 'instructor', 'chairperson', 'dean', 'parent', 'institution'] as $area) {
            yield "{$area}/dashboard" => [$area, "{$area}/dashboard"];
            yield "{$area} area root" => [$area, $area];
        }
    }

    #[DataProvider('oldDashboards')]
    public function testEveryOldDashboardSendsItsRoleHome(string $area, string $uri): void
    {
        $role   = $area === 'institution' ? 'institutional_admin' : $area;
        $person = match ($role) {
            'dean'        => DeanFactory::dean($this->institution, DeanFactory::college('HOMED', $this->institution)['college']),
            'chairperson' => DeanFactory::chair(DeanFactory::department(DeanFactory::college('HOMEH', $this->institution)['college'], 'HH')),
            default       => PeopleFactory::person($role, 'Old', 'Link', null, $this->institution),
        };

        $this->loggedInAs($person);
        $response = $this->call('GET', $uri)->response();

        $this->assertSame(301, $response->getStatusCode(), $uri);
        $this->assertSame(site_url('/'), $response->getHeaderLine('Location'));
        $this->assertSame(200, $this->call('GET', '/')->response()->getStatusCode());
    }

    public function testAnOldDashboardStillRefusesSomeoneWithoutTheRole(): void
    {
        $this->loggedInAs(PeopleFactory::person('student', 'Not', 'Dean', null, $this->institution));

        $status = $this->call('GET', 'dean/dashboard')->response()->getStatusCode();

        $this->assertNotSame(301, $status);
        $this->assertNotSame(200, $status);
    }

    private function parentWithChild(): User
    {
        $parent  = PeopleFactory::person('parent', 'Pam', 'Lee', null, $this->institution);
        $student = PeopleFactory::person('student', 'Ann', 'Lee', null, $this->institution);
        db_connect()->table('parent_student_links')->insert([
            'institution_id' => $this->institution, 'parent_user_id' => $parent->id, 'student_user_id' => $student->id, 'created_at' => date('Y-m-d H:i:s'),
        ]);

        return $parent;
    }

    public function testTheParentSectionFollowsChildrenView(): void
    {
        $parent = $this->parentWithChild();

        $this->assertStringContainsString('data-home-child=', $this->home($parent), 'with children.view the child is listed');

        // The institution switches following children off for parents, as the old parent dashboard's route asked.
        db_connect()->table('role_permissions')->insert(['institution_id' => $this->institution, 'role' => 'parent', 'permission' => 'children.view', 'granted' => 0]);
        PermissionMatrix::flush();

        $body = $this->home($parent);
        $x    = $this->xpath($body);

        $this->assertSame(1, $x->query('//*[@data-home-section="parent"]//*[@data-home-blocked][contains(., "Following your children is switched off")]')->length);
        $this->assertStringNotContainsString('data-home-child=', $body);
        $this->assertStringNotContainsString('Ann Lee', $body);
    }

    public function testAOneCardHomeLetsNeedsYouTakeTheRightColumn(): void
    {
        $x = $this->xpath($this->home($this->parentWithChild()));

        $this->assertSame(0, $x->query('//*[@data-home-others]')->length, 'no empty right column');
        $this->assertSame(1, $x->query('//*[@data-home-needs][contains(concat(" ", @class, " "), " lg:col-span-9 ")]')->length);

        // With a right column, Needs you keeps its middle width.
        $x = $this->xpath($this->home(PeopleFactory::person('student', 'Wide', 'One', null, $this->institution)));
        $this->assertSame(1, $x->query('//*[@data-home-others]')->length);
        $this->assertSame(1, $x->query('//*[@data-home-needs][contains(concat(" ", @class, " "), " lg:col-span-4 ")]')->length);
    }

    public function testABlockedRoleNoticeOpensItsSectionOnTheHome(): void
    {
        $body = $this->home(PeopleFactory::person('parent', 'Pat', 'Alone', null, $this->institution));

        $this->assertStringContainsString('id="home-section-parent"', $body);
        $this->assertStringContainsString('href="' . esc(site_url('/') . '#home-section-parent') . '"', $body, 'the notice leads to the explanation, not round to the same page top');
    }

    public function testAnOverdueDeadlineSaysSo(): void
    {
        $item = ['tier' => 2, 'role' => 'student', 'label' => 'Student', 'title' => 'Late quiz', 'meta' => '', 'url' => site_url('courses'), 'due' => date('Y-m-d H:i:s', strtotime('-20 days')), 'since' => '', 'tool' => 'calendar', 'count' => 1];

        $html = view('pages/home/partials/needs-you', ['needs' => ['items' => [$item], 'total' => 1]], ['saveData' => false]);

        $this->assertStringContainsString('Overdue · ' . date('M j', strtotime('-20 days')), $html);
    }

    public function testTheFullListSendsSomeoneWithoutAHomeRoleHome(): void
    {
        $this->loggedInAs($this->refetch(CourseFactory::user('admin')));

        $response = $this->call('GET', 'needs-you')->response();

        $this->assertSame(302, $response->getStatusCode());
    }

    /** @return list<string> the data-layout-key values, in page order */
    private function layoutKeys(string $html): array
    {
        $out = [];

        foreach ($this->xpath($html)->query('//*[@data-layout-key]') as $node) {
            $out[] = $node->getAttribute('data-layout-key');
        }

        return $out;
    }

    private function editHome(User $user): string
    {
        $this->loggedInAs($user);
        $response = $this->call('GET', '/', ['edit' => '1'])->response();
        $this->assertSame(200, $response->getStatusCode());

        return (string) $response->getBody();
    }

    public function testEditModeGivesEveryWidgetButNeedsYouItsButtons(): void
    {
        $student = PeopleFactory::person('student', 'Stu', 'Dent', null, $this->institution);

        $this->assertMatchesRegularExpression('/<a href="[^"]*\?edit=1"[^>]*data-home-edit/', $this->home($student), 'Edit dashboard opens edit mode');

        $body = $this->editHome($student);
        $x    = $this->xpath($body);
        $keys = $this->layoutKeys($body);

        // The college strip prints nothing without posts, so it has no card to edit.
        $this->assertSame(['student:key-metrics', 'student:my-courses', 'student:announcements', 'student:reminders'], $keys);

        foreach ($keys as $key) {
            foreach (['Hide', 'Move up', 'Move down'] as $label) {
                $this->assertSame(1, $x->query("//*[@data-layout-key='{$key}']//button[@form='home-layout'][@name='op'][normalize-space(.)='{$label}']")->length, "{$label} on {$key}");
            }
        }

        $this->assertSame(0, $x->query('//*[@data-home-needs]//button[@name="op"]')->length, 'Needs you is pinned');
        $this->assertSame(1, $x->query("//*[@data-layout-key='student:key-metrics']//button[normalize-space(.)='Move up'][@disabled]")->length, 'the first card cannot go up');
        $this->assertSame(1, $x->query("//*[@data-layout-key='student:reminders']//button[normalize-space(.)='Move down'][@disabled]")->length, 'the last card cannot go down');
        $this->assertSame(1, $x->query('//form[@id="home-layout"][@method="post"]//input[@name="csrf_test_name"]')->length);
        $this->assertSame(1, $x->query('//button[@form="home-layout"][@name="reset"][normalize-space(.)="Reset to default"]')->length);
        $this->assertSame(1, $x->query('//a[normalize-space(.)="Done"]')->length);
    }

    public function testHidingAndMovingAreSavedAndShown(): void
    {
        $student = PeopleFactory::person('student', 'Stu', 'Dent', null, $this->institution);
        $this->loggedInAs($student);

        $response = $this->step('POST', 'dashboard/layout', ['op' => 'toggle|student:reminders'])->response();
        $this->assertSame(303, $response->getStatusCode());
        $this->assertStringEndsWith('?edit=1&tab=student', $response->getHeaderLine('Location'));

        $this->step('POST', 'dashboard/layout', ['op' => 'up|student:my-courses']);

        $this->assertStringNotContainsString('<!-- reminders -->', $this->home($student), 'a hidden card is not on the home');

        $body = $this->editHome($student);
        $this->assertSame(['student:my-courses', 'student:key-metrics', 'student:announcements', 'student:reminders'], $this->layoutKeys($body));
        $x = $this->xpath($body);
        $this->assertSame(1, $x->query("//*[@data-layout-key='student:reminders'][@data-layout-hidden]//button[normalize-space(.)='Show']")->length, 'edit mode lists it with Show');
        $this->assertSame(1, $x->query("//*[@data-layout-key='student:reminders']//*[@data-status-badge][normalize-space(.)='Hidden']")->length);

        $this->step('POST', 'dashboard/layout', ['reset' => '1']);
        $this->assertSame(0, db_connect()->table('dashboard_layouts')->where('user_id', $student->id)->countAllResults());
    }

    public function testAChangeComesBackOnThePhoneTabOfItsCard(): void
    {
        $student = PeopleFactory::person('student', 'Stu', 'Dent', null, $this->institution);
        $this->loggedInAs($student);

        $response = $this->step('POST', 'dashboard/layout', ['op' => 'down|student:my-courses'])->response();
        $this->assertSame(303, $response->getStatusCode());
        $this->assertStringEndsWith('?edit=1&tab=student', $response->getHeaderLine('Location'));

        $response = $this->call('GET', '/', ['edit' => '1', 'tab' => 'student'])->response();
        $x        = $this->xpath((string) $response->getBody());

        $this->assertSame(1, $x->query('//*[@data-phone-tab="student"][@aria-selected="true"]')->length);
        $this->assertSame(1, $x->query('//*[@data-phone-tab="needs"][@aria-selected="false"]')->length);
        $this->assertSame(0, $x->query('//*[@data-phone-panel="needs"][@data-phone-active]')->length);
        $this->assertSame(1, $x->query('//*[@data-home-section="student"][@data-phone-active]')->length);
    }

    public function testATabThePersonDoesNotHaveOpensOnNeedsYou(): void
    {
        $this->loggedInAs(PeopleFactory::person('student', 'Stu', 'Dent', null, $this->institution));

        $x = $this->xpath((string) $this->call('GET', '/', ['tab' => 'dean'])->response()->getBody());

        $this->assertSame(1, $x->query('//*[@data-phone-tab="needs"][@aria-selected="true"]')->length);
        $this->assertSame(1, $x->query('//*[@data-phone-panel="needs"][@data-phone-active]')->length);
    }

    public function testAMalformedChangeIsRefused(): void
    {
        $this->loggedInAs(PeopleFactory::person('student', 'Stu', 'Dent', null, $this->institution));

        $this->assertSame(422, $this->step('POST', 'dashboard/layout', ['op' => ['toggle|student:reminders']])->response()->getStatusCode());
        $this->assertSame(422, $this->step('POST', 'dashboard/layout', [])->response()->getStatusCode());
    }

    /** The edit catalogue names the same cards the home draws (DashboardController::WIDGETS; the tools are in the launcher). */
    public function testTheCatalogueMatchesTheHomesCards(): void
    {
        foreach (DashboardController::WIDGETS as $role => $widgets) {
            $names = array_map(static fn (string $partial): string => basename($partial), array_keys($widgets));

            $this->assertSame($names, DashboardLayout::WIDGETS[$role], $role);
        }

        $chair = DeanFactory::chair(DeanFactory::department(DeanFactory::college('HOMEK', $this->institution)['college'], 'HK'));
        $chair->addGroup('instructor');
        $chair = $this->refetch($chair);

        $keys = $this->layoutKeys($this->editHome($chair));
        sort($keys);
        $all = DashboardLayout::catalogue($chair);
        sort($all);
        $this->assertSame($all, $keys, 'every card in the catalogue is drawn with its edit buttons');
    }

    /** The dean's, the institution's and the parent's cards are built by hand in the controller: the same guard. */
    public function testTheCatalogueMatchesTheHandBuiltCards(): void
    {
        $home   = DeanFactory::college('HOMED', $this->institution);
        $person = DeanFactory::dean($this->institution, $home['college']);
        $person->addGroup('institutional_admin', 'parent');
        $child = PeopleFactory::person('student', 'Kid', 'Lee', null, $this->institution);
        db_connect()->table('parent_student_links')->insert(['institution_id' => $this->institution, 'parent_user_id' => $person->id, 'student_user_id' => $child->id, 'created_at' => date('Y-m-d H:i:s')]);
        $person = $this->refetch($person);

        $keys = $this->layoutKeys($this->editHome($person));
        sort($keys);
        $all = DashboardLayout::catalogue($person);
        sort($all);
        $this->assertSame(['dean', 'institutional_admin', 'parent'], array_values(array_unique(array_map(static fn (string $k): string => strstr($k, ':', true), $all))));
        $this->assertSame($all, $keys, 'every card in the catalogue is drawn with its edit buttons');
    }

    public function testEditButtonsNameTheCardsOwnTitle(): void
    {
        $x = $this->xpath($this->editHome(PeopleFactory::person('student', 'Stu', 'Dent', null, $this->institution)));

        // The title the card shows ("My Courses"), not one made from its key ("My courses").
        $this->assertSame(1, $x->query("//*[@data-layout-key='student:my-courses']//button[@aria-label='Hide: My Courses (Student)']")->length);
        $this->assertSame(0, $x->query("//*[@aria-label='Hide: My courses (Student)']")->length);
        // A card with no title of its own keeps the name from its key.
        $this->assertSame(1, $x->query("//*[@data-layout-key='student:key-metrics']//button[@aria-label='Hide: Key metrics (Student)']")->length);
    }

    public function testOneRoleWithItsFirstCardHiddenKeepsTheCollegeStripOutOfTheRail(): void
    {
        $home     = DeanFactory::college('HOMES', $this->institution);
        $offering = DeanFactory::offering(DeanFactory::program(DeanFactory::department($home['college'], 'HS'), 'HS'), DeanFactory::term($this->institution), 'HS101');
        $student  = PeopleFactory::person('student', 'Stu', 'Strip', null, $this->institution);
        CourseFactory::enroll($offering, $student);
        db_connect()->table('college_announcements')->insert([
            'institution_id' => $this->institution, 'college_id' => $home['college'], 'created_by' => $student->id, 'scope_type' => 'college', 'scope_id' => $home['college'],
            'audience' => 'everyone', 'title' => 'Enrolment week', 'message' => 'See the registrar.', 'status' => 'active', 'created_at' => date('Y-m-d H:i:s'),
        ]);
        DashboardLayout::save($student, DashboardLayout::catalogue($student), ['student:key-metrics']);

        $x = $this->xpath($this->home($student));

        $this->assertSame(0, $x->query('//*[@data-home-rail]//*[@data-college-strip]')->length, 'not squeezed into the narrow rail');
        $this->assertSame(1, $x->query('//*[@data-home-others]//*[@data-college-strip]')->length);
        $this->assertSame(1, $x->query('//*[@data-home-rail]//*[@data-home-section="student"]')->length, 'the next card leads the rail');
    }

    public function testResetWithoutScriptsComesBackOnTheSameTab(): void
    {
        $student = PeopleFactory::person('student', 'Stu', 'Dent', null, $this->institution);
        $this->loggedInAs($student);
        $x = $this->xpath((string) $this->call('GET', '/', ['edit' => '1', 'tab' => 'student'])->response()->getBody());

        $this->assertSame('student', $x->query('//form[@id="home-layout"]//input[@name="tab"]')->item(0)?->getAttribute('value'));

        $response = $this->step('POST', 'dashboard/layout', ['reset' => '1', 'tab' => 'student'])->response();
        $this->assertSame(303, $response->getStatusCode());
        $this->assertStringEndsWith('?edit=1&tab=student', $response->getHeaderLine('Location'));

        // A tab that is not one of the person's roles is not passed on.
        $response = $this->step('POST', 'dashboard/layout', ['reset' => '1', 'tab' => 'dean'])->response();
        $this->assertStringEndsWith('?edit=1', $response->getHeaderLine('Location'));
    }

    public function testAnUnknownWidgetIsRefused(): void
    {
        $student = PeopleFactory::person('student', 'Stu', 'Dent', null, $this->institution);
        $this->loggedInAs($student);

        $response = $this->step('POST', 'dashboard/layout', ['op' => 'toggle|dean:monitor-summary'])->response();

        $this->assertSame(422, $response->getStatusCode());
        $this->assertSame(0, db_connect()->table('dashboard_layouts')->countAllResults());
    }

    public function testARoleWithEveryCardHiddenLeavesNoEmptySection(): void
    {
        $person = PeopleFactory::person('instructor', 'Ina', 'Both', null, $this->institution);
        $person->addGroup('student');
        $person = $this->refetch($person);

        $students =array_values(array_filter(DashboardLayout::catalogue($person), static fn (string $k): bool => str_starts_with($k, 'student:')));
        DashboardLayout::save($person, DashboardLayout::catalogue($person), $students);

        $body = $this->home($person);
        $this->assertSame(['instructor'], $this->sections($body));
        $this->assertStringNotContainsString('data-phone-tab="student"', $body);
    }

    public function testNothingIsChangedOrEditableDuringViewAs(): void
    {
        $student = PeopleFactory::person('student', 'Stu', 'Dent', 'stu2@home.example', $this->institution);

        $admin = $this->refetch(CourseFactory::user('admin'));
        $this->loggedInAs($admin);
        $this->withSession();
        $_SESSION[AccountStateFilter::SIGNED_IN_AT] = time() - 60;
        $_SESSION['reauth']                         = ['user' => $admin->id, 'at' => time()];
        $this->withSession();
        Services::resetSingle('auth');
        $this->step('POST', "admin/users/{$student->id}/impersonate", ['reason' => 'Ticket 1']);
        $this->assertTrue(Impersonation::active());

        Services::resetSingle('auth');
        $body = (string) $this->step('GET', '/', ['edit' => '1'])->response()->getBody();
        $this->assertSame([], $this->layoutKeys($body), 'no edit mode while viewing as');

        Services::resetSingle('auth');
        $response = $this->step('POST', 'dashboard/layout', ['op' => 'toggle|student:reminders'])->response();
        $this->assertNotSame(303, $response->getStatusCode());
        $this->assertSame(0, db_connect()->table('dashboard_layouts')->countAllResults());
    }
}
