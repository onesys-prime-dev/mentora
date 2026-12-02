<?php

declare(strict_types=1);

use App\Services\Navigation\PageBlocks;
use CodeIgniter\Shield\Entities\User;
use Tests\Support\CourseFactory;
use Tests\Support\DatabaseTestCase;
use Tests\Support\DeanFactory;
use Tests\Support\ParentScenario;
use Tests\Support\PeopleFactory;

/**
 * The blocks a combined page shows: one per role the person holds for that page.
 *
 * @internal
 */
final class PageBlocksTest extends DatabaseTestCase
{
    use ParentScenario;

    protected bool $isolateTests = true;

    /** @param list<string> $groups */
    private function userWith(array $groups): User
    {
        $user = CourseFactory::user($groups[0]);

        foreach (array_slice($groups, 1) as $group) {
            $user->addGroup($group);
        }

        return model(\CodeIgniter\Shield\Models\UserModel::class)->findById($user->id);
    }

    /** @return list<string> */
    private function keys(User $user, string $page): array
    {
        return array_column(PageBlocks::for($user, $page), 'key');
    }

    public function testSingleBlockNoTabs(): void
    {
        $blocks = PageBlocks::for($this->userWith(['student']), 'courses');

        $this->assertCount(1, $blocks);
        $this->assertSame(['key' => 'enrolled', 'label' => 'Enrolled', 'role' => 'student', 'url' => site_url('courses?tab=enrolled')], $blocks[0]);
    }

    public function testOwnWorkFirstThenRank(): void
    {
        $d = DeanFactory::college('PB1');
        $user = $this->userWith(['student', 'chairperson', 'instructor', 'dean']);
        db_connect()->table('dean_assignments')->insert([
            'college_id' => $d['college'], 'dean_user_id' => $user->id, 'status' => 'active',
            'active_marker' => 1, 'assigned_at' => date('Y-m-d H:i:s'),
        ]);

        $this->assertSame(['teaching', 'enrolled', 'college', 'department'], $this->keys($user, 'courses'));
        $this->assertSame(['my-grades', 'my-sections', 'college', 'program'], $this->keys($user, 'grades'));
        $this->assertSame(['instructor', 'dean', 'chairperson'], $this->keys($user, 'followups'));
    }

    public function testParentChildBlocksForGrades(): void
    {
        $this->buildParentScenario('PB2');
        $second = PeopleFactory::person('student', 'Abby', 'Child', null, $this->institution);
        $this->linkParent($this->parent, $second);

        $blocks = PageBlocks::for($this->parent, 'grades');

        $this->assertSame(['child-' . $second->id, 'child-' . $this->child->id], array_column($blocks, 'key'));
        $this->assertSame(['Abby', 'Kid'], array_column($blocks, 'label'));
        $this->assertSame('parent', $blocks[0]['role']);
        $this->assertSame([], $this->keys($this->parent, 'courses'));
    }

    public function testAChildWithNoNameIsLabelledChild(): void
    {
        $this->buildParentScenario('PB3');
        $nameless = PeopleFactory::person('student', '', '', null, $this->institution);
        $this->linkParent($this->parent, $nameless);

        $labels = array_column(PageBlocks::for($this->parent, 'grades'), 'label', 'key');

        $this->assertSame('Child', $labels['child-' . $nameless->id]);
        $this->assertSame('Kid', $labels['child-' . $this->child->id]);
    }

    public function testAnInstitutionCourseBlockIsNotOffered(): void
    {
        // There is no institution list of course offerings to open (its Courses page is the catalog).
        $this->assertSame([], $this->keys($this->userWith(['institutional_admin']), 'courses'));
    }

    public function testUnassignedDeanGetsNoCollegeBlock(): void
    {
        $this->assertSame(['teaching'], $this->keys($this->userWith(['dean', 'instructor']), 'courses'));
    }

    public function testUnknownPageIsEmpty(): void
    {
        $this->assertSame([], PageBlocks::for($this->userWith(['student']), 'nope'));
    }

    public function testEachTabNamesThePermissionItsPageAsks(): void
    {
        $this->assertSame('college.monitor', PageBlocks::permissionFor('monitor', 'college'));
        $this->assertSame('program.monitor', PageBlocks::permissionFor('monitor', 'program'));
        $this->assertSame('grades.approve', PageBlocks::permissionFor('approvals', 'college'));
        $this->assertSame('courses.view', PageBlocks::permissionFor('approvals', 'department'));
        $this->assertSame('grades.signoff', PageBlocks::permissionFor('signoff', 'institution'));
        $this->assertSame('courses.view', PageBlocks::permissionFor('grades', 'my-sections'));
        $this->assertSame('children.view', PageBlocks::permissionFor('grades', 'child-12'), 'every child tab asks what the children block asks');
        $this->assertSame('courses.view', PageBlocks::permissionFor('courses', 'enrolled'));
        $this->assertNull(PageBlocks::permissionFor('teachingload', 'college'), "the dean's Teaching load never had one");

        $dean = $this->userWith(['dean']);
        $this->assertTrue(PageBlocks::allows($dean, 'teachingload', 'college', 'dean'), 'no permission means allowed');
        $this->assertTrue(PageBlocks::allows($dean, 'monitor', 'college', 'dean'));
        $this->assertFalse(PageBlocks::allows($dean, 'monitor', 'program', 'dean'), 'asked of the role passed, which does not have it');
    }

    public function testDecidingRolesOnly(): void
    {
        $user = $this->userWith(['chairperson', 'institutional_admin']);

        $this->assertSame(['department', 'institution'], $this->keys($user, 'approvals'));
        $this->assertSame(['institution'], $this->keys($user, 'signoff'));
        // A chairperson's Teaching load is their department(s) (D31).
        $this->assertSame(['department'], $this->keys($user, 'teachingload'));
    }

    public function testPartialRendersTabsOnlyForTwoBlocks(): void
    {
        $two = [
            ['key' => 'teaching', 'label' => 'Teaching', 'role' => 'instructor', 'url' => '/courses?tab=teaching'],
            ['key' => 'enrolled', 'label' => 'Enrolled', 'role' => 'student', 'url' => '/courses?tab=enrolled'],
        ];

        $html = view('components/page-blocks', ['blocks' => $two, 'active' => 'enrolled', 'ariaLabel' => 'Courses'], ['saveData' => false]);
        $this->assertStringContainsString('data-tabs', $html);
        $this->assertSame(1, substr_count($html, 'aria-current="page"'));
        $this->assertMatchesRegularExpression('/aria-current="page"[^>]*>\s*Enrolled/', $html);

        $first = view('components/page-blocks', ['blocks' => $two], ['saveData' => false]);
        $this->assertMatchesRegularExpression('/aria-current="page"[^>]*>\s*Teaching/', $first);

        $unknown = view('components/page-blocks', ['blocks' => $two, 'active' => 'nope'], ['saveData' => false]);
        $this->assertSame(1, substr_count($unknown, 'aria-current="page"'), 'an unknown active key falls back to the first block');
        $this->assertMatchesRegularExpression('/aria-current="page"[^>]*>\s*Teaching/', $unknown);

        $bare = static fn (string $h): string => trim(preg_replace('/<!--.*?-->/s', '', $h));
        $this->assertSame('', $bare(view('components/page-blocks', ['blocks' => [$two[0]]], ['saveData' => false])));
        $this->assertSame('', $bare(view('components/page-blocks', ['blocks' => []], ['saveData' => false])));
    }
}
