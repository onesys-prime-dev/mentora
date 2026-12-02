<?php

declare(strict_types=1);

use CodeIgniter\Shield\Entities\User;
use CodeIgniter\Shield\Models\UserModel;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\CourseFactory;
use Tests\Support\DeanFactory;
use Tests\Support\ParentScenario;
use Tests\Support\PeopleFactory;
use Tests\Support\RouteTestCase;

/**
 * Who reaches which area without ever switching roles: a person with one role gets only their own area
 * (everything else is turned away with a redirect), a person with several gets the union of their
 * single-role rows, never more. One GET per area.
 *
 * @internal
 */
final class AccessMatrixTest extends RouteTestCase
{
    use ParentScenario;

    private const AREAS = [
        'student'     => '/student/courses',
        'instructor'  => '/instructor/courses',
        'chairperson' => '/chairperson/courses',
        'dean'        => '/dean/courses',
        'parent'      => '/parent/dashboard',
        'institution' => '/institution/dashboard',
    ];

    /** The roles a person holds, then the areas they reach. */
    public static function provideUsers(): iterable
    {
        yield 'student' => [['student'], ['student']];
        yield 'instructor' => [['instructor'], ['instructor']];
        yield 'chairperson' => [['chairperson'], ['chairperson']];
        yield 'dean' => [['dean'], ['dean']];
        yield 'parent' => [['parent'], ['parent']];
        yield 'institutional_admin' => [['institutional_admin'], ['institution']];
        yield 'chairperson + instructor' => [['chairperson', 'instructor'], ['chairperson', 'instructor']];
        yield 'dean + instructor + parent' => [['dean', 'instructor', 'parent'], ['dean', 'instructor', 'parent']];
        yield 'institutional_admin + instructor' => [['institutional_admin', 'instructor'], ['institution', 'instructor']];
        yield 'student + instructor' => [['student', 'instructor'], ['student', 'instructor']];
    }

    /**
     * @param list<string> $roles
     * @param list<string> $reached
     */
    #[DataProvider('provideUsers')]
    public function testEachAreaIsReachedOnlyByTheRolesHeld(array $roles, array $reached): void
    {
        $this->buildParentScenario('AM');
        $user = $this->personHolding($roles);

        $this->loggedInAs($user);

        foreach (self::AREAS as $area => $uri) {
            $response = $this->get($uri);

            if (in_array($area, $reached, true)) {
                // An area's old Courses list sends its person on to their tab of /courses (D25), its old dashboard to
                // the one home (D22): the filter let them in.
                $response->assertStatus(str_ends_with($uri, '/courses') || str_ends_with($uri, '/dashboard') ? 301 : 200, "{$uri} should open for " . implode('+', $roles));
            } else {
                $response->assertStatus(302, "{$uri} should turn away " . implode('+', $roles));
            }
        }
    }

    public function testTwoAreasInOneSessionDoNotInterfere(): void
    {
        $this->buildParentScenario('AM');

        $other     = DeanFactory::college('AMO', $this->institution);
        $otherDept = DeanFactory::department($other['college'], 'AMOS');
        $otherProg = DeanFactory::program($otherDept, 'AMOP');
        $taught    = DeanFactory::offering($otherProg, $this->term, 'TEACH9', 'A', 'active', 'Taught Elsewhere');
        DeanFactory::offering($this->program, $this->term, 'CHAIR9', 'A', 'active', 'Chaired Here');

        $this->chair->addGroup('instructor');
        $person = model(UserModel::class)->findById($this->chair->id);
        CourseFactory::assignInstructor($taught, $person);

        $this->loggedInAs($person);

        for ($i = 0; $i < 2; $i++) {
            $chair = $this->get('/courses?tab=department');
            $chair->assertStatus(200);
            $chair->assertSee('Chaired Here');
            $chair->assertDontSee('Taught Elsewhere');

            $teach = $this->get('/courses?tab=teaching');
            $teach->assertStatus(200);
            $teach->assertSee('Taught Elsewhere');
            $teach->assertDontSee('Chaired Here');
        }
    }

    /** @param list<string> $roles */
    private function personHolding(array $roles): User
    {
        $first = $roles[0];

        $user = match ($first) {
            'student'     => $this->child,
            'parent'      => $this->parent,
            'chairperson' => $this->chair,
            'dean'        => DeanFactory::dean($this->institution, $this->college),
            default       => PeopleFactory::person($first, 'Multi', 'Role', null, $this->institution),
        };

        foreach (array_slice($roles, 1) as $extra) {
            $user->addGroup($extra);

            if ($extra === 'parent') {
                $this->linkParent($user, $this->child);
            }
        }

        return model(UserModel::class)->findById($user->id);
    }
}
