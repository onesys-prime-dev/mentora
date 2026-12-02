<?php

declare(strict_types=1);

use App\Services\Admin\PermissionMatrix;
use CodeIgniter\Config\Services;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\Shield\Entities\User;
use CodeIgniter\Shield\Models\UserModel;
use Tests\Support\CourseFactory;
use Tests\Support\DeanFactory;
use Tests\Support\PeopleFactory;
use Tests\Support\RouteTestCase;

/**
 * One Grades page (D26): a tab per role block the person holds (My grades, My sections, Program, College, one per
 * child), tabs only with two or more; each block reads as its own role and asks that role's permission. The old
 * area indexes send their links here, with the same query.
 *
 * @internal
 */
final class CombinedGradesTest extends RouteTestCase
{
    private array $unit;
    private int $department;
    private int $program;
    private int $term;

    protected function setUp(): void
    {
        parent::setUp();

        Services::resetSingle('settings');
        Services::resetSingle('auditLogger');
        PermissionMatrix::flush();

        $this->unit       = DeanFactory::college('CGR');
        $this->department = DeanFactory::department($this->unit['college'], 'CGR');
        $this->program    = DeanFactory::program($this->department, 'CGR');
        $this->term       = DeanFactory::term($this->unit['institution']);
    }

    protected function tearDown(): void
    {
        PermissionMatrix::flush();
        Services::resetSingle('settings');

        parent::tearDown();
    }

    private function person(string $role, string $first): User
    {
        return PeopleFactory::person($role, $first, 'Tester', null, $this->unit['institution']);
    }

    private function page(User $user, string $uri): string
    {
        $this->loggedInAs($user);
        $result = $this->get($uri);
        $result->assertStatus(200);

        return (string) $result->getBody();
    }

    /** @return list<string> the $attribute of every node $query finds in $html */
    private function attributes(string $html, string $query, string $attribute): array
    {
        $dom = new DOMDocument();
        libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="utf-8"?>' . $html);
        libxml_clear_errors();

        $out = [];

        foreach ((new DOMXPath($dom))->query($query) as $node) {
            $out[] = $node->getAttribute($attribute);
        }

        return $out;
    }

    private function deny(string $role, string $permission): void
    {
        db_connect()->table('role_permissions')->insert(['institution_id' => $this->unit['institution'], 'role' => $role, 'permission' => $permission, 'granted' => 0]);
        PermissionMatrix::flush();
    }

    /** A student who also teaches: enrolled in TAK1, teaching TCH1. */
    private function studentWhoTeaches(): array
    {
        $taken  = DeanFactory::offering($this->program, $this->term, 'TAK1');
        $taught = DeanFactory::offering($this->program, $this->term, 'TCH1');

        $user = $this->person('student', 'Sam');
        $user->addGroup('instructor');
        CourseFactory::enroll($taken, $user);
        CourseFactory::assignInstructor($taught, $user);

        return [model(UserModel::class)->findById($user->id), $taken, $taught];
    }

    private function link(User $parent, User $child): void
    {
        db_connect()->table('parent_student_links')->insert([
            'institution_id' => $this->unit['institution'], 'parent_user_id' => $parent->id, 'student_user_id' => $child->id, 'created_at' => date('Y-m-d H:i:s'),
        ]);
    }

    /** A chairperson who also teaches a section of the program they chair (CHR1). */
    private function chairWhoTeaches(): array
    {
        $taught = DeanFactory::offering($this->program, $this->term, 'CHR1');

        $user = DeanFactory::chair($this->department, 'Cy');
        $user->addGroup('instructor');
        CourseFactory::assignInstructor($taught, $user);

        return [model(UserModel::class)->findById($user->id), $taught];
    }

    public function testAChairWhoTeachesLandsOnMySectionsFromTheOldPage(): void
    {
        [$user] = $this->chairWhoTeaches();
        $this->loggedInAs($user);

        $result = $this->get('chairperson/grades?term=7');

        $this->assertSame(302, $result->response()->getStatusCode());
        $this->assertSame(site_url('grades') . '?tab=my-sections&term=7', $result->response()->getHeaderLine('Location'));
    }

    public function testAChairWhoTeachesFinalizesOnMySectionsAndNotOnProgram(): void
    {
        [$user, $taught] = $this->chairWhoTeaches();

        $mine = $this->page($user, 'grades?tab=my-sections');

        $this->assertStringContainsString("data-section-card=\"{$taught}\"", $mine);
        $this->assertStringContainsString('data-open-finalize', $mine, 'their own section: they finalize it, as its instructor');
        $this->assertSame([site_url("instructor/api/courses/{$taught}")], $this->attributes($mine, '//*[@data-grades-grid]', 'data-api-base'));

        $program = $this->page($user, 'grades?tab=program');

        $this->assertStringContainsString('data-program-table', $program);
        $this->assertStringNotContainsString('data-open-finalize', $program, 'oversight never finalizes');
        $this->assertStringNotContainsString('data-finalize-ready', $program);
    }

    public function testThePageSaysYourGradesOnlyWithGradesOfTheirOwn(): void
    {
        [$user] = $this->chairWhoTeaches();

        $html = $this->page($user, 'grades');

        $this->assertStringContainsString('The grades of what you teach and oversee, a tab for each.', $html);
        $this->assertStringNotContainsString('Your grades', $html);

        [$student] = $this->studentWhoTeaches();

        $this->assertStringContainsString('Your grades, and the grades of what you teach and oversee, a tab for each.', $this->page($student, 'grades'));
    }

    public function testAParentWithoutChildrenViewIsToldItIsNotAllowedNotThatNoChildIsLinked(): void
    {
        $parent = $this->person('parent', 'Pam');
        $this->link($parent, $this->person('student', 'Ann'));
        $this->deny('parent', 'children.view');

        $html = $this->page($parent, 'grades');

        $this->assertStringContainsString('data-blocked-permission', $html);
        $this->assertStringContainsString("You cannot see your children's grades", $html);
        $this->assertStringNotContainsString('You are not linked to a student yet', $html);
    }

    public function testSingleRoleNoTabs(): void
    {
        $offering = DeanFactory::offering($this->program, $this->term, 'ONE1');
        $student  = $this->person('student', 'Sol');
        CourseFactory::enroll($offering, $student);

        $html = $this->page($student, 'grades');

        $this->assertStringNotContainsString('data-tabs', $html);
        $this->assertStringContainsString("data-offering-id=\"{$offering}\"", $html);
        $this->assertStringContainsString('Your grades in every course, as they stand now.', $html);
    }

    public function testStudentAndInstructorTwoTabs(): void
    {
        [$user, $taken, $taught] = $this->studentWhoTeaches();

        $html = $this->page($user, 'grades');

        $this->assertStringContainsString('data-tabs', $html);
        $this->assertMatchesRegularExpression('/aria-current="page"[^>]*>\s*My grades/', $html, 'own grades first');
        $this->assertStringContainsString(esc(site_url('grades?tab=my-sections')), $html);
        $this->assertStringContainsString("data-offering-id=\"{$taken}\"", $html);
        $this->assertStringNotContainsString("data-section-card=\"{$taught}\"", $html, 'only the open tab is drawn');

        $html = $this->page($user, 'grades?tab=my-sections');

        $this->assertMatchesRegularExpression('/aria-current="page"[^>]*>\s*My sections/', $html);
        $this->assertStringContainsString("data-section-card=\"{$taught}\"", $html);
        $this->assertSame([site_url("instructor/api/courses/{$taught}")], $this->attributes($html, '//*[@data-grades-grid]', 'data-api-base'), 'the grid reads as the instructor');
        $this->assertStringNotContainsString("data-offering-id=\"{$taken}\"", $html);
        // The lists inside the tab are the light pills, and they keep the tab.
        $this->assertMatchesRegularExpression('#data-grades-sub="to-grade"#', $html);
        $this->assertMatchesRegularExpression('#href="[^"]*grades\?tab=my-sections&amp;sub=to-grade#', $html);
    }

    public function testParentWithTwoChildrenGetsATabPerChildWithThatChildsGrades(): void
    {
        $parent = $this->person('parent', 'Pam');
        $ann    = $this->person('student', 'Ann');
        $ben    = $this->person('student', 'Ben');
        $this->link($parent, $ann);
        $this->link($parent, $ben);

        $annCourse = DeanFactory::offering($this->program, $this->term, 'ANN1');
        $benCourse = DeanFactory::offering($this->program, $this->term, 'BEN1');
        CourseFactory::enroll($annCourse, $ann);
        CourseFactory::enroll($benCourse, $ben);

        $first = $this->page($parent, 'grades');

        $this->assertStringContainsString('data-tabs', $first);
        $this->assertStringContainsString(esc(site_url("grades?tab=child-{$ann->id}")), $first);
        $this->assertStringContainsString(esc(site_url("grades?tab=child-{$ben->id}")), $first);

        $html = $this->page($parent, "grades?tab=child-{$ben->id}");

        $this->assertMatchesRegularExpression('/aria-current="page"[^>]*>\s*Ben/', $html);
        $this->assertStringContainsString("data-offering-id=\"{$benCourse}\"", $html);
        $this->assertStringNotContainsString("data-offering-id=\"{$annCourse}\"", $html);
        $this->assertSame([site_url("parent/children/{$ben->id}/api/grades/courses")], $this->attributes($html, '//*[@data-grades-rows]', 'data-breakdown-base'), 'read through the parent boundary');

        $html = $this->page($parent, "grades?tab=child-{$ann->id}");

        $this->assertStringContainsString("data-offering-id=\"{$annCourse}\"", $html);
        $this->assertStringNotContainsString("data-offering-id=\"{$benCourse}\"", $html);
    }

    /** @return iterable<string, array{string, string, string}> */
    public static function provideOldIndexes(): iterable
    {
        yield 'student'           => ['student', 'student/grades?term=7&x=1', 'grades?tab=my-grades&term=7&x=1'];
        yield 'instructor'        => ['instructor', 'instructor/grades?term=7', 'grades?tab=my-sections&term=7'];
        yield 'instructor list'   => ['instructor', 'instructor/grades?tab=to-grade&term=7&late=1', 'grades?tab=my-sections&sub=to-grade&term=7&late=1'];
        yield 'chairperson'       => ['chairperson', 'chairperson/grades?tab=program&term=7&page=2', 'grades?tab=program&term=7&page=2'];
        yield 'chairperson mine'  => ['chairperson', 'chairperson/grades?tab=mine&sub=at-risk', 'grades?tab=my-sections&sub=at-risk'];
        yield 'chairperson plain' => ['chairperson', 'chairperson/grades?term=7', 'grades?tab=program&term=7'];
        yield 'dean'              => ['dean', 'dean/grades?program=3&term=7', 'grades?tab=college&program=3&term=7'];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('provideOldIndexes')]
    public function testOldIndexRedirectsToItsTab(string $role, string $old, string $new): void
    {
        $user = match ($role) {
            'dean'        => DeanFactory::dean($this->unit['institution'], $this->unit['college']),
            'chairperson' => DeanFactory::chair($this->department),
            default       => $this->person($role, 'Old'),
        };

        $this->loggedInAs($user);
        $result = $this->get($old);

        // A chairperson with no tab: the target depends on who asks, so not cached.
        $this->assertSame($role === 'chairperson' && ! str_contains($old, 'tab=') ? 302 : 301, $result->response()->getStatusCode());
        $this->assertSame(site_url('grades') . substr($new, strlen('grades')), $result->response()->getHeaderLine('Location'));
    }

    public function testTheParentsOldPagesRedirectToTheChildsTab(): void
    {
        $parent = $this->person('parent', 'Pam');
        $ann    = $this->person('student', 'Ann');
        $this->link($parent, $ann);
        $this->loggedInAs($parent);

        $menu = $this->get('parent/grades');
        $this->assertSame(302, $menu->response()->getStatusCode());
        $this->assertSame(site_url('grades') . "?tab=child-{$ann->id}", $menu->response()->getHeaderLine('Location'));

        $child = $this->get("parent/children/{$ann->id}/grades?term=7");
        $this->assertSame(301, $child->response()->getStatusCode());
        $this->assertSame(site_url('grades') . "?tab=child-{$ann->id}&term=7", $child->response()->getHeaderLine('Location'));
    }

    public function testAParentIsStillRefusedAnotherFamilysChild(): void
    {
        $parent   = $this->person('parent', 'Pam');
        $ann      = $this->person('student', 'Ann');
        $stranger = $this->person('student', 'Zed');
        $this->link($parent, $ann);

        $theirs = DeanFactory::offering($this->program, $this->term, 'ZED1');
        CourseFactory::enroll($theirs, $stranger);

        $this->loggedInAs($parent);

        try {
            $this->get("parent/children/{$stranger->id}/grades");
            $this->fail('another family\'s child is a 404, not a redirect');
        } catch (PageNotFoundException) {
            $this->addToAssertionCount(1);
        }

        // Naming them on the new page opens nothing of theirs: the tab is unknown, so the first (own) child shows.
        $html = $this->page($parent, "grades?tab=child-{$stranger->id}");

        $this->assertStringNotContainsString("data-offering-id=\"{$theirs}\"", $html);
        $this->assertStringNotContainsString("child-{$stranger->id}", $html);
        $this->assertStringNotContainsString('Zed', $html);
    }

    public function testABlockIsHiddenWhenItsPermissionIsDenied(): void
    {
        [$user, $taken, $taught] = $this->studentWhoTeaches();
        $this->deny('instructor', 'courses.view');

        $html = $this->page($user, 'grades?tab=my-sections');

        $this->assertStringNotContainsString('data-tabs', $html);
        $this->assertStringNotContainsString("data-section-card=\"{$taught}\"", $html);
        $this->assertStringContainsString("data-offering-id=\"{$taken}\"", $html, 'the block they may open shows instead');
    }

    public function testADeanWithoutACollegeSeesTheBlockedState(): void
    {
        $dean = $this->person('dean', 'Dee');

        $html = $this->page($dean, 'grades');

        $this->assertStringContainsString('You are not assigned to a college yet', $html);
        $this->assertStringNotContainsString('data-program-table', $html);
    }

    public function testNoBlockAtAllShowsTheEmptyState(): void
    {
        $student = $this->person('student', 'Nia');
        $this->deny('student', 'courses.view');

        $html = $this->page($student, 'grades');

        $this->assertStringContainsString('No grades here', $html);
    }
}
