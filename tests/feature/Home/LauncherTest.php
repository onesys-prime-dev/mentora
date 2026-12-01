<?php

declare(strict_types=1);

use App\Services\Admin\PermissionMatrix;
use CodeIgniter\Config\Services;
use CodeIgniter\Shield\Entities\User;
use CodeIgniter\Shield\Models\UserModel;
use Tests\Support\CourseFactory;
use Tests\Support\DeanFactory;
use Tests\Support\PeopleFactory;
use Tests\Support\RouteTestCase;

/**
 * The Apps launcher (D23): "Everyday" (Home, Courses, Grades, Calendar, Schedule, Messages) then "Your tools"
 * (Approvals, Sign-off, Monitor, Teaching load, Follow-ups, Chairperson review, Reports, one tile per child, Administration), with counts from
 * "Needs you". Each tile passes the check its page makes; a person with only everyday tiles has no tools group.
 * The account menu (D24): the name, every role held in RoleRank order, My profile, Account settings, Help
 * (disabled, "Coming soon") and Sign out.
 *
 * @internal
 */
final class LauncherTest extends RouteTestCase
{
    private int $institution;
    private int $college;
    private int $department;
    private int $program;
    private int $term;

    protected function setUp(): void
    {
        parent::setUp();

        Services::resetSingle('settings');
        Services::resetSingle('auditLogger');
        PermissionMatrix::flush();
        helper('navigation');

        $home              = DeanFactory::college('LN');
        $this->institution = $home['institution'];
        $this->college     = $home['college'];
        $this->department  = DeanFactory::department($this->college, 'LN');
        $this->program     = DeanFactory::program($this->department, 'LN');
        $this->term        = DeanFactory::term($this->institution);
        db_connect()->table('academic_terms')->where('id', $this->term)->update(['status' => 'active']);
    }

    protected function tearDown(): void
    {
        PermissionMatrix::flush();

        parent::tearDown();
    }

    /** One person at a time: whoever was signed in signs out first. */
    private function signIn(User $user): void
    {
        if (auth()->loggedIn()) {
            auth()->logout();
            $this->withSession([]);
        }

        $this->loggedInAs($user);
    }

    /** @return array{everyday: list<string>, tools: list<string>} the tile keys per group */
    private function keys(User $user): array
    {
        $this->signIn($user);
        $groups = launcher_groups($user);

        return ['everyday' => array_column($groups['everyday'], 'key'), 'tools' => array_column($groups['tools'], 'key')];
    }

    private function deanWhoTeachesAndIsAParent(): array
    {
        $dean = DeanFactory::dean($this->institution, $this->college, 'Mara');
        $dean->addGroup('instructor', 'parent', 'institutional_admin');
        $dean = model(UserModel::class)->findById($dean->id);

        $child = PeopleFactory::person('student', 'Ana', 'Reyes', null, $this->institution);
        db_connect()->table('parent_student_links')->insert(['institution_id' => $this->institution, 'parent_user_id' => $dean->id, 'student_user_id' => $child->id, 'created_at' => date('Y-m-d H:i:s')]);
        db_connect()->table('feature_flag_overrides')->insert(['flag_key' => 'parent.portal', 'institution_id' => null, 'enabled' => 1]);

        return [$dean, $child];
    }

    private function override(int $offering, User $requester): void
    {
        $student = PeopleFactory::person('student', 'Ove', 'Ride', null, $this->institution);

        db_connect()->table('grade_override_requests')->insert([
            'offering_id' => $offering, 'student_id' => $student->id, 'requested_percentage' => 90, 'calculated_percentage' => 80, 'reason' => 'Excused',
            'requested_by' => $requester->id, 'requester_role' => 'instructor', 'status' => 'awaiting_dean', 'open_marker' => 1,
            'created_at' => date('Y-m-d H:i:s', strtotime('-2 days')), 'updated_at' => date('Y-m-d H:i:s'),
        ]);
    }

    private function body(User $user, string $path = '/'): string
    {
        $this->signIn($user);
        $this->withSession();

        return (string) $this->step('GET', $path)->response()->getBody();
    }

    private function xpath(string $html): DOMXPath
    {
        $doc = new DOMDocument();
        libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="utf-8"?>' . $html);
        libxml_clear_errors();

        return new DOMXPath($doc);
    }

    public function testAStudentHasOnlyEverydayTiles(): void
    {
        $keys = $this->keys(CourseFactory::user('student'));

        $this->assertSame(['dashboard', 'courses', 'grades', 'calendar', 'schedule', 'announcements'], $keys['everyday']);
        $this->assertSame([], $keys['tools'], 'no "Your tools" group');
    }

    public function testTheMockupsDeanGetsBothGroupsInOrderWithOneTilePerChild(): void
    {
        [$dean, $child] = $this->deanWhoTeachesAndIsAParent();

        $keys = $this->keys($dean);

        $this->assertSame(['dashboard', 'courses', 'grades', 'calendar', 'schedule', 'announcements'], $keys['everyday']);
        $this->assertSame(['approvals', 'signoff', 'monitor', 'teaching-load', 'follow-ups', 'chairperson-review', 'reports', 'child-' . $child->id, 'administration'], $keys['tools']);

        $tools = array_column(launcher_groups($dean)['tools'], null, 'key');
        $this->assertSame('Ana', $tools['child-' . $child->id]['label']);
        $this->assertSame(site_url('parent/children/' . $child->id), $tools['child-' . $child->id]['url']);
        $this->assertSame(site_url('approvals?tab=college'), $tools['approvals']['url'], 'the first block the person holds');
        $this->assertStringContainsString('/institution/', (string) $tools['administration']['url']);
        $this->assertSame(site_url('monitor?tab=college'), $tools['reports']['url'], 'the higher role\'s reports (dean before institutional_admin): never institution reports for a dean who is also an admin');
    }

    public function testToolsCarryTheCountsOfNeedsYou(): void
    {
        [$dean] = $this->deanWhoTeachesAndIsAParent();
        $offering = DeanFactory::offering($this->program, $this->term, 'LN101');
        $teacher  = PeopleFactory::person('instructor', 'Tess', 'Teacher', null, $this->institution);
        $this->override($offering, $teacher);
        $this->override($offering, $teacher);

        $this->loggedInAs($dean);
        $tools = array_column(launcher_groups($dean)['tools'], null, 'key');

        $this->assertSame(2, $tools['approvals']['badge']);
        $this->assertSame('2 waiting on you', $tools['approvals']['badge_label']);
        $this->assertArrayNotHasKey('badge', $tools['teaching-load'], 'nothing waits there');
    }

    public function testTheAppsButtonHasADotWhenATileHasABadge(): void
    {
        // H12: a count inside the launcher shows on its button too, so it is seen without opening it.
        [$dean] = $this->deanWhoTeachesAndIsAParent();
        $this->override(DeanFactory::offering($this->program, $this->term, 'LN102'), PeopleFactory::person('instructor', 'Tess', 'Teacher', null, $this->institution));

        $x = $this->xpath($this->body($dean));
        $this->assertSame(1, $x->query('//button[@id="app-menu-button"]//*[@data-apps-dot]')->length);
        $this->assertSame('Apps, something needs you', $x->query('//button[@id="app-menu-button"]')->item(0)->getAttribute('aria-label'));
        // A phone reaches the launcher through the More menu: it carries the dot and says why.
        $this->assertStringContainsString('something needs you', $x->query('//button[starts-with(@aria-label,"More:")]')->item(0)->getAttribute('aria-label'));

        $x = $this->xpath($this->body(CourseFactory::user('student')));
        $this->assertSame(0, $x->query('//button[@id="app-menu-button"]//*[@data-apps-dot]')->length);
        $this->assertSame('Apps', $x->query('//button[@id="app-menu-button"]')->item(0)->getAttribute('aria-label'));
    }

    public function testATileGoesWithThePermissionItsPageAsks(): void
    {
        $dean = DeanFactory::dean($this->institution, $this->college, 'Dana');
        $this->assertContains('approvals', $this->keys($dean)['tools']);

        db_connect()->table('role_permissions')->insert(['institution_id' => $this->institution, 'role' => 'dean', 'permission' => 'grades.approve', 'granted' => 0]);
        PermissionMatrix::flush();

        $keys = $this->keys(model(UserModel::class)->findById($dean->id));
        $this->assertNotContains('approvals', $keys['tools']);
        $this->assertContains('signoff', $keys['tools']);
    }

    public function testADeanWithNoCollegeGetsNoChairpersonReviewTile(): void
    {
        $dean = PeopleFactory::person('dean', 'Una', 'Assigned', null, $this->institution);

        $this->assertNotContains('chairperson-review', $this->keys($dean)['tools'], 'it would open "no college assigned"');
    }

    public function testTheReportsTileGoesToTheReportsThePersonCanOpen(): void
    {
        $dean  = DeanFactory::dean($this->institution, $this->college, 'Rhea');
        $tools = array_column(launcher_groups($this->signedIn($dean))['tools'], null, 'key');
        $this->assertSame(site_url('monitor?tab=college'), $tools['reports']['url'], 'Monitor\'s college tab holds the CSVs and the print view');

        $admin = PeopleFactory::person('institutional_admin', 'Ria', 'Admin', null, $this->institution);
        $tools = array_column(launcher_groups($this->signedIn($admin))['tools'], null, 'key');
        $this->assertSame(site_url('institution/reports'), $tools['reports']['url']);

        $this->assertNotContains('reports', $this->keys(CourseFactory::user('student'))['tools']);
        $this->assertNotContains('reports', $this->keys(CourseFactory::user('instructor'))['tools']);
        $this->assertNotContains('reports', $this->keys(PeopleFactory::person('dean', 'Una', 'Assigned', null, $this->institution))['tools'], 'no college: nothing to report');
    }

    public function testTheReportsTileGoesWithThePermissionItsPageAsks(): void
    {
        $admin = PeopleFactory::person('institutional_admin', 'Rex', 'Admin', null, $this->institution);
        $dean  = DeanFactory::dean($this->institution, $this->college, 'Dov');

        db_connect()->table('role_permissions')->insertBatch([
            ['institution_id' => $this->institution, 'role' => 'institutional_admin', 'permission' => 'reports.view', 'granted' => 0],
            ['institution_id' => $this->institution, 'role' => 'dean', 'permission' => 'college.monitor', 'granted' => 0],
        ]);
        PermissionMatrix::flush();

        $this->assertNotContains('reports', $this->keys($admin)['tools']);
        $this->assertNotContains('reports', $this->keys(model(UserModel::class)->findById($dean->id))['tools']);
    }

    private function signedIn(User $user): User
    {
        $this->signIn($user);

        return $user;
    }

    public function testTheRolesLineListsOnlyTheRolesHeld(): void
    {
        // A dean with no college who teaches holds instructor only (RolesHeld drops the dean).
        $person = PeopleFactory::person('dean', 'Ivo', 'Lapsed', null, $this->institution);
        $person->addGroup('instructor');

        $x = $this->xpath($this->body(model(UserModel::class)->findById($person->id), 'calendar'));

        $this->assertSame('Instructor', trim((string) $x->query('//*[@data-profile-roles]')->item(0)?->textContent));
    }

    public function testAnAdministratorReachesTheSetupToolsThroughAdministration(): void
    {
        $admin = PeopleFactory::person('institutional_admin', 'Ada', 'Admin', null, $this->institution);
        $keys  = $this->keys($admin);

        $this->assertSame(['dashboard'], $keys['everyday']);
        $this->assertContains('administration', $keys['tools']);
        $this->assertContains('approvals', $keys['tools']);

        // The Institution side menu is still there on the home, and the launcher too.
        $body = $this->body($admin);
        $this->assertStringContainsString('id="nav-menu"', $body);
        $this->assertStringContainsString('id="app-menu-panel"', $body);
    }

    public function testTheSystemAdministratorKeepsTheAdministrationTiles(): void
    {
        $admin = CourseFactory::user('admin');
        $this->loggedInAs($admin);

        $this->assertSame(['everyday' => global_apps('admin'), 'tools' => []], launcher_groups($admin));
    }

    public function testTheHeaderDrawsBothGroupsWithSpokenCounts(): void
    {
        [$dean] = $this->deanWhoTeachesAndIsAParent();
        $offering = DeanFactory::offering($this->program, $this->term, 'LN102');
        $this->override($offering, PeopleFactory::person('instructor', 'Tess', 'Teacher', null, $this->institution));

        $x = $this->xpath($this->body($dean, 'calendar'));

        $panel = "//*[@id='app-menu-panel']";
        $this->assertSame(1, $x->query($panel . "//nav[@aria-label='Everyday']//*[@data-app-tile='courses']")->length);
        $this->assertSame(1, $x->query($panel . "//nav[@aria-label='Your tools']//a[@data-app-tile='approvals']")->length);
        $this->assertSame('1 waiting on you', $x->query($panel . "//*[@data-app-tile='approvals']//*[@data-app-badge]")->item(0)?->getAttribute('aria-label'));
    }

    public function testAStudentsHeaderHasNoToolsGroup(): void
    {
        $x = $this->xpath($this->body(CourseFactory::user('student'), 'calendar'));

        $this->assertSame(0, $x->query("//nav[@aria-label='Your tools']")->length);
        $this->assertSame(1, $x->query("//*[@id='app-menu-panel']//*[@data-app-tile='courses']")->length);
    }

    public function testTheAccountMenuListsEveryRoleAndItsFourItems(): void
    {
        [$dean] = $this->deanWhoTeachesAndIsAParent();

        $x = $this->xpath($this->body($dean, 'calendar'));

        $this->assertSame('Dean · Instructor · Institutional administrator · Parent', trim((string) $x->query('//*[@data-profile-roles]')->item(0)?->textContent));

        $nav = "//*[@id='profile-menu-panel']//nav[@aria-label='Account']";
        $this->assertStringEndsWith('/profile', (string) $x->query($nav . "//a[normalize-space(.)='My profile']")->item(0)?->getAttribute('href'));
        $this->assertStringEndsWith('/settings', (string) $x->query($nav . "//a[normalize-space(.)='Account settings']")->item(0)?->getAttribute('href'));
        $this->assertSame(1, $x->query($nav . "//button[@type='submit'][normalize-space(.)='Sign out']")->length);

        // Help is shown but cannot be used: disabled, saying so, and not a link.
        $help = $x->query($nav . "//*[@aria-disabled='true'][contains(normalize-space(.), 'Help')]");
        $this->assertSame(1, $help->length);
        $this->assertStringContainsString('Coming soon', $help->item(0)->textContent);
        $this->assertSame(0, $x->query($nav . "//a[contains(normalize-space(.), 'Help')]")->length);

        // No role switcher (Phase 6): the place picks the role.
        $this->assertSame(0, $x->query('//*[@data-role-switch] | //*[@data-role-switch-button]')->length);
    }
}
