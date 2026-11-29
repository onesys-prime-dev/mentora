<?php

declare(strict_types=1);

use App\Services\Admin\PermissionMatrix;
use CodeIgniter\Shield\Entities\User;
use CodeIgniter\Shield\Models\UserModel;
use Tests\Support\CourseFactory;
use Tests\Support\DeanFactory;
use Tests\Support\PeopleFactory;
use Tests\Support\RouteTestCase;

/**
 * The one Teaching load page (D31): the dean's college as before, and a chairperson's own department(s), tabs only
 * for a person who is both. Each tab asks its role's permission; the per-instructor page refuses anyone outside the
 * viewer's scope and says so when it cannot load. The dean's old pages send you here.
 *
 * @internal
 */
final class CombinedTeachingLoadTest extends RouteTestCase
{
    private int $institution;
    private int $departmentA;
    private int $departmentB;
    private int $term;
    private User $dean;
    private User $chair;
    private User $tess;
    private User $leo;

    protected function setUp(): void
    {
        parent::setUp();

        PermissionMatrix::flush();

        $home              = DeanFactory::college('TL');
        $this->institution = $home['institution'];
        $this->departmentA = DeanFactory::department($home['college'], 'TLA');
        $this->departmentB = DeanFactory::department($home['college'], 'TLB');
        $this->term        = DeanFactory::term($this->institution);
        $this->dean        = DeanFactory::dean($this->institution, $home['college']);
        $this->chair       = DeanFactory::chair($this->departmentA);

        $this->tess = PeopleFactory::person('instructor', 'Tess', 'Tan', null, $this->institution);
        $this->leo  = PeopleFactory::person('instructor', 'Leo', 'Law', null, $this->institution);

        CourseFactory::assignInstructor(DeanFactory::offering(DeanFactory::program($this->departmentA, 'TLA'), $this->term, 'IT101', 'A', 'active', 'Intro to Computing'), $this->tess);
        CourseFactory::assignInstructor(DeanFactory::offering(DeanFactory::program($this->departmentB, 'TLB'), $this->term, 'LW200', 'A', 'active', 'Law Heavy'), $this->leo);
    }

    protected function tearDown(): void
    {
        PermissionMatrix::flush();

        parent::tearDown();
    }

    private function page(User $as, string $uri): string
    {
        $this->loggedInAs($as);
        $response = $this->call('GET', $uri)->response();

        $this->assertSame(200, $response->getStatusCode(), $uri);

        return html_entity_decode($response->getBody());
    }

    private function deny(string $role, string $permission): void
    {
        db_connect()->table('role_permissions')->insert(['institution_id' => $this->institution, 'role' => $role, 'permission' => $permission, 'granted' => 0]);
        PermissionMatrix::flush();
    }

    private function deanWhoChairs(): User
    {
        $this->dean->addGroup('chairperson');
        db_connect()->table('chairperson_assignments')->where('chairperson_user_id', $this->chair->id)->update(['status' => 'ended', 'active_marker' => null]);
        db_connect()->table('chairperson_assignments')->insert([
            'department_id' => $this->departmentA, 'chairperson_user_id' => $this->dean->id, 'status' => 'active', 'assigned_at' => date('Y-m-d H:i:s'), 'active_marker' => 1,
        ]);

        return model(UserModel::class)->findById($this->dean->id);
    }

    public function testADeanSeesTheWholeCollegeWithNoTabs(): void
    {
        $body = $this->page($this->dean, 'teaching-load');

        $this->assertStringContainsString('Tess Tan', $body);
        $this->assertStringContainsString('Leo Law', $body);
        $this->assertStringContainsString('teaching-load/' . $this->leo->id . '?tab=college', $body);
        $this->assertStringContainsString('data-export="csv"', $body);
        $this->assertStringNotContainsString('data-tabs', $body, 'one role, no tabs');
    }

    public function testAChairSeesOnlyTheirDepartmentsInstructors(): void
    {
        $body = $this->page($this->chair, 'teaching-load');

        $this->assertStringContainsString('Tess Tan', $body);
        $this->assertStringNotContainsString('Leo Law', $body, 'another department stays out');
        $this->assertStringContainsString('in the departments you chair', $body);
        $this->assertStringNotContainsString('data-export="csv"', $body, 'the CSV is the dean report');
        $this->assertStringNotContainsString('data-tabs', $body);
    }

    public function testADeanWhoChairsGetsBothTabsEachReadAsItsRole(): void
    {
        $both = $this->deanWhoChairs();

        $college = $this->page($both, 'teaching-load');
        $this->assertStringContainsString('data-tabs', $college);
        $this->assertStringContainsString('teaching-load?tab=department', $college);
        $this->assertStringContainsString('Leo Law', $college, 'the College tab first (RoleRank)');

        $department = $this->page($both, 'teaching-load?tab=department');
        $this->assertStringContainsString('Tess Tan', $department);
        $this->assertStringNotContainsString('Leo Law', $department);
    }

    public function testTheDepartmentTabAsksProgramMonitorOfTheChairperson(): void
    {
        $this->deny('chairperson', 'program.monitor');

        $body = $this->page($this->chair, 'teaching-load?tab=department');
        $this->assertStringNotContainsString('Tess Tan', $body);
        $this->assertStringContainsString('Nothing to show here', $body);

        $this->assertStringContainsString('Leo Law', $this->page($this->dean, 'teaching-load'), 'the dean is not affected');
    }

    public function testNoBlockMeansNothingToShow(): void
    {
        $body = $this->page($this->tess, 'teaching-load');

        $this->assertStringContainsString('Nothing to show here', $body);
        $this->assertStringNotContainsString('Leo Law', $body);
    }

    public function testAChairWithoutADepartmentIsToldWhoCanFixIt(): void
    {
        $stray = PeopleFactory::person('chairperson', 'No', 'Department', null, $this->institution);

        $this->assertStringContainsString('You do not chair a department yet', $this->page($stray, 'teaching-load'));
    }

    public function testTheChairOpensTheirInstructorButNotOneOutsideTheirDepartment(): void
    {
        $body = $this->page($this->chair, 'teaching-load/' . $this->tess->id);
        $this->assertStringContainsString('IT101 A', $body);
        $this->assertStringContainsString('chairperson/courses/', $body, 'sections open in the chairperson area');
        $this->assertStringContainsString('Back to teaching load', $body);

        $this->loggedInAs($this->chair);

        foreach ([$this->leo->id, 999999] as $id) {
            try {
                $status = $this->call('GET', 'teaching-load/' . $id)->response()->getStatusCode();
                $this->fail("instructor {$id} must be a 404 for the chair (got {$status})");
            } catch (\CodeIgniter\Exceptions\PageNotFoundException) {
                $this->addToAssertionCount(1);
            }
        }

        $this->assertStringContainsString('LW200 A', $this->page($this->dean, 'teaching-load/' . $this->leo->id), 'the dean may');
    }

    public function testWithoutCoursesViewTheDepartmentTabListsSectionsAsPlainText(): void
    {
        $this->deny('chairperson', 'courses.view');

        $body = $this->page($this->chair, 'teaching-load/' . $this->tess->id);

        $this->assertStringContainsString('IT101 A', $body);
        $this->assertStringNotContainsString('chairperson/courses/', $body, 'no link that would answer 403');
    }

    public function testADeanWhoChairsAnotherCollegesDepartmentOpensItsInstructorWithNoTab(): void
    {
        $other = DeanFactory::college('TX', $this->institution);
        $dept  = DeanFactory::department($other['college'], 'TXA');
        $zoe   = PeopleFactory::person('instructor', 'Zoe', 'Zed', null, $this->institution);
        CourseFactory::assignInstructor(DeanFactory::offering(DeanFactory::program($dept, 'TXA'), $this->term, 'ZZ300', 'A', 'active', 'Other College'), $zoe);

        $both = $this->deanWhoChairs();
        db_connect()->table('chairperson_assignments')->insert([
            'department_id' => $dept, 'chairperson_user_id' => $both->id, 'status' => 'active', 'assigned_at' => date('Y-m-d H:i:s'), 'active_marker' => null,
        ]);

        $body = $this->page($both, 'teaching-load/' . $zoe->id);

        $this->assertStringContainsString('ZZ300 A', $body, 'the department scope answers when the college does not');
    }

    public function testTheOldPagesMoveHereKeepingTheirQuery(): void
    {
        $this->loggedInAs($this->dean);

        $index = $this->call('GET', '/dean/teaching-load', ['term' => (string) $this->term, 'sort' => 'name'])->response();
        $this->assertSame(301, $index->getStatusCode());
        $this->assertSame(site_url('teaching-load') . '?tab=college&term=' . $this->term . '&sort=name', $index->getHeaderLine('Location'));

        $one = $this->call('GET', '/dean/teaching-load/' . $this->tess->id, ['term' => (string) $this->term])->response();
        $this->assertSame(301, $one->getStatusCode());
        $this->assertSame(site_url('teaching-load/' . $this->tess->id) . '?tab=college&term=' . $this->term, $one->getHeaderLine('Location'));
    }

    public function testTheInstructorPageShowsAnErrorStateWithRetry(): void
    {
        $body = view('pages/teaching-load/instructor', [
            'title' => 'Teaching load', 'page' => 'teaching-load', 'user' => $this->dean, 'blocks' => [], 'tabKey' => 'college',
            'loadError' => true, 'retryUrl' => site_url('teaching-load/5?tab=college'), 'backUrl' => site_url('teaching-load?tab=college'),
            'instructor' => ['id' => 5, 'name' => 'Instructor'], 'terms' => [], 'term' => null, 'highLoadUnits' => 30, 'sections' => [],
        ]);

        $this->assertStringContainsString('role="alert"', $body);
        $this->assertStringContainsString('We could not load this teaching load', $body);
        $this->assertStringContainsString('Try again', $body);
        $this->assertStringNotContainsString('data-section="totals"', $body);
    }

    public function testTheAppsMenuLinksBothRolesHere(): void
    {
        $this->assertStringContainsString(site_url('teaching-load?tab=college'), $this->page($this->dean, 'dean/dashboard'));
        $this->assertStringContainsString(site_url('teaching-load?tab=department'), $this->page($this->chair, 'chairperson/dashboard'));
    }
}
