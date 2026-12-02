<?php

declare(strict_types=1);

use App\Controllers\Courses\CombinedCoursesController;
use App\Services\Admin\PermissionMatrix;
use App\Services\Courses\ChairpersonCourseSearch;
use App\Services\Courses\CourseService;
use CodeIgniter\Shield\Entities\User;
use CodeIgniter\Shield\Models\UserModel;
use Tests\Support\CourseFactory;
use Tests\Support\DeanFactory;
use Tests\Support\RouteTestCase;

/** The one Courses page with one service of choice failing (CombinedCoursesErrorStateTest sets it). */
final class FailingBlockCoursesController extends CombinedCoursesController
{
    /** @var class-string|null */
    public static ?string $fails = null;

    protected function make(string $class): object
    {
        if ($class === self::$fails) {
            return new class () {
                public function __call(string $name, array $arguments): never
                {
                    throw new RuntimeException('The database went away.');
                }
            };
        }

        return parent::make($class);
    }
}

/**
 * A block whose service fails shows the error state with a way to try again; the page and its other blocks still
 * render (each block reads its own data, D25).
 *
 * @internal
 */
final class CombinedCoursesErrorStateTest extends RouteTestCase
{
    private User $chair;

    protected function setUp(): void
    {
        parent::setUp();

        PermissionMatrix::flush();

        $college    = DeanFactory::college('CE');
        $department = DeanFactory::department($college['college'], 'CE');
        $program    = DeanFactory::program($department, 'CE');
        $term       = DeanFactory::term($college['institution']);
        $taught     = DeanFactory::offering($program, $term, 'TEA1');
        DeanFactory::offering($program, $term, 'OVR1');

        $chair = DeanFactory::chair($department);
        $chair->addGroup('instructor');
        CourseFactory::assignInstructor($taught, $chair);
        $this->chair = model(UserModel::class)->findById($chair->id);

        $this->withRoutes([['GET', 'courses', '\\' . FailingBlockCoursesController::class . '::index']]);
    }

    protected function tearDown(): void
    {
        FailingBlockCoursesController::$fails = null;
        PermissionMatrix::flush();

        parent::tearDown();
    }

    private function page(string $uri): string
    {
        $this->loggedInAs($this->chair);
        $result = $this->get($uri);
        $result->assertStatus(200);

        return html_entity_decode((string) $result->getBody(), ENT_QUOTES);
    }

    public function testAFailingDepartmentBlockShowsTheErrorStateWhileTeachingStillLoads(): void
    {
        FailingBlockCoursesController::$fails = ChairpersonCourseSearch::class;

        $department = $this->page('courses?tab=department');

        $this->assertStringContainsString('We could not load your courses', $department);
        $this->assertMatchesRegularExpression('#href="' . preg_quote(site_url('courses'), '#') . '\?tab=department[^"]*"[^>]*>\s*Try again#', $department);
        $this->assertStringContainsString('data-tabs', $department, 'the other block is still there to open');
        $this->assertStringNotContainsString('OVR1', $department);

        $teaching = $this->page('courses?tab=teaching');

        $this->assertStringNotContainsString('We could not load your courses', $teaching);
        $this->assertStringContainsString('TEA1', $teaching);
    }

    public function testAFailingTeachingBlockShowsTheErrorStateWhileTheDepartmentStillLoads(): void
    {
        FailingBlockCoursesController::$fails = CourseService::class;

        $teaching = $this->page('courses?tab=teaching');

        $this->assertStringContainsString('We could not load your courses', $teaching);
        $this->assertMatchesRegularExpression('#href="' . preg_quote(site_url('courses?tab=teaching'), '#') . '"[^>]*>\s*Try again#', $teaching);

        $department = $this->page('courses?tab=department');

        $this->assertStringNotContainsString('We could not load your courses', $department);
        $this->assertStringContainsString('OVR1', $department);
    }
}
