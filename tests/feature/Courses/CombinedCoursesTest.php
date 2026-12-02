<?php

declare(strict_types=1);

use App\Services\Admin\PermissionMatrix;
use CodeIgniter\Shield\Entities\User;
use CodeIgniter\Shield\Models\UserModel;
use Tests\Support\CourseFactory;
use Tests\Support\DeanFactory;
use Tests\Support\RouteTestCase;

/**
 * One Courses page (D25): a tab per role block the person holds, tabs only with two or more;
 * each block's cards open the course in that block's role.
 *
 * @internal
 */
final class CombinedCoursesTest extends RouteTestCase
{
    private array $college;
    private int $department;
    private int $program;
    private int $term;

    protected function setUp(): void
    {
        parent::setUp();

        PermissionMatrix::flush();

        $this->college    = DeanFactory::college('CC');
        $this->department = DeanFactory::department($this->college['college'], 'CC');
        $this->program    = DeanFactory::program($this->department, 'CC');
        $this->term       = DeanFactory::term($this->college['institution']);
    }

    protected function tearDown(): void
    {
        PermissionMatrix::flush();

        parent::tearDown();
    }

    /** A chair of the department who also teaches one of its offerings. */
    private function chairWhoTeaches(): array
    {
        $taught = DeanFactory::offering($this->program, $this->term, 'TEA1');
        DeanFactory::offering($this->program, $this->term, 'OVR1');

        $chair = DeanFactory::chair($this->department);
        $chair->addGroup('instructor');
        CourseFactory::assignInstructor($taught, $chair);

        return [model(UserModel::class)->findById($chair->id), $taught];
    }

    private function page(User $user, string $uri): string
    {
        $this->loggedInAs($user);
        $result = $this->get($uri);
        $result->assertStatus(200);

        return (string) $result->getBody();
    }

    public function testSingleRoleNoTabs(): void
    {
        $offering = DeanFactory::offering($this->program, $this->term, 'ENR1');
        $student  = CourseFactory::user('student');
        CourseFactory::enroll($offering, $student);

        $html = $this->page($student, 'courses');

        $this->assertStringContainsString('ENR1', $html);
        $this->assertStringNotContainsString('data-tabs', $html);
        $this->assertStringContainsString(site_url("student/courses/{$offering}/course-enr1"), $html);
    }

    public function testChairAndInstructorTwoTabs(): void
    {
        [$chair] = $this->chairWhoTeaches();

        $html = $this->page($chair, 'courses');

        $this->assertStringContainsString('data-tabs', $html);
        $this->assertMatchesRegularExpression('/aria-current="page"[^>]*>\s*Teaching/', $html, 'own work first');
        $this->assertStringContainsString('My department', $html);
        $this->assertStringContainsString(esc(site_url('courses?tab=department')), $html);
        $this->assertStringContainsString('TEA1', $html);
        $this->assertStringNotContainsString('OVR1', $html, 'only the open tab is listed');
    }

    public function testCardInTabUsesThatRolesCourseUrl(): void
    {
        [$chair, $taught] = $this->chairWhoTeaches();

        $teaching = $this->page($chair, 'courses?tab=teaching');
        $this->assertStringContainsString(site_url("instructor/courses/{$taught}/course-tea1"), $teaching);

        $department = $this->page($chair, 'courses?tab=department');
        $this->assertStringContainsString(site_url("chairperson/courses/{$taught}/course-tea1"), $department);
        $this->assertStringContainsString('OVR1', $department);
        $this->assertStringNotContainsString('instructor/courses/', $department);
    }

    public function testCollegeTabUsesTheDeansCourseUrl(): void
    {
        $offering = DeanFactory::offering($this->program, $this->term, 'COL1');
        $dean     = DeanFactory::dean($this->college['institution'], $this->college['college']);

        $html = $this->page($dean, 'courses');

        $this->assertStringNotContainsString('data-tabs', $html);
        $this->assertStringContainsString(site_url("dean/courses/{$offering}/course-col1"), $html);
    }

    public function testUnknownTabOpensTheFirstBlock(): void
    {
        [$chair] = $this->chairWhoTeaches();

        $html = $this->page($chair, 'courses?tab=college');

        $this->assertMatchesRegularExpression('/aria-current="page"[^>]*>\s*Teaching/', $html);
        $this->assertStringContainsString('TEA1', $html);
    }

    /** @return iterable<string, array{string, string, string}> */
    public static function provideOldIndexes(): iterable
    {
        yield 'student'     => ['student', 'student/courses', 'enrolled'];
        yield 'instructor'  => ['instructor', 'instructor/courses', 'teaching'];
        yield 'chairperson' => ['chairperson', 'chairperson/courses', 'department'];
        yield 'dean'        => ['dean', 'dean/courses', 'college'];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('provideOldIndexes')]
    public function testOldIndexRedirectsToItsTab(string $role, string $old, string $tab): void
    {
        $user = $role === 'dean'
            ? DeanFactory::dean($this->college['institution'], $this->college['college'])
            : ($role === 'chairperson' ? DeanFactory::chair($this->department) : CourseFactory::user($role));

        $this->loggedInAs($user);
        $result = $this->get($old . '?q=abc&page=2');

        $this->assertSame(301, $result->response()->getStatusCode());
        $this->assertSame(site_url('courses') . '?tab=' . $tab . '&q=abc&page=2', $result->response()->getHeaderLine('Location'));
    }

    public function testOversightFiltersKeepTheTab(): void
    {
        [$chair] = $this->chairWhoTeaches();
        DeanFactory::offering($this->program, $this->term, 'OVR2');

        $html = $this->page($chair, 'courses?tab=department&q=OVR&per_page=1');

        $this->assertMatchesRegularExpression('/<input type="hidden" name="tab" value="department">/', $html);
        $this->assertStringContainsString('OVR1', $html);
        $this->assertStringNotContainsString('TEA1', $html, 'the search narrowed the list');
        $this->assertMatchesRegularExpression('#href="[^"]*courses\?[^"]*tab=department[^"]*page=2#', html_entity_decode($html), 'paging keeps the tab');
        $this->assertMatchesRegularExpression('#href="[^"]*courses\?[^"]*tab=department[^"]*sort=instructor#', html_entity_decode($html), 'sorting keeps the tab');
    }

    public function testABlockWithoutItsPermissionIsHidden(): void
    {
        [$chair] = $this->chairWhoTeaches();
        db_connect()->table('role_permissions')->insert(['institution_id' => $this->college['institution'], 'role' => 'chairperson', 'permission' => 'courses.view', 'granted' => 0]);
        PermissionMatrix::flush();

        $html = $this->page($chair, 'courses?tab=department');

        $this->assertStringNotContainsString('data-tabs', $html);
        $this->assertStringNotContainsString('My department', $html);
        $this->assertStringContainsString('TEA1', $html);
        $this->assertStringNotContainsString('OVR1', $html);
    }

    public function testEmptyBlockShowsTheEmptyState(): void
    {
        $html = $this->page(CourseFactory::user('instructor'), 'courses');

        $this->assertStringContainsString('No courses yet', $html);
        $this->assertStringContainsString('Courses assigned to you will appear here.', $html);
    }
}
