<?php

declare(strict_types=1);

use App\Services\Institutions\DeanAssignmentService;
use CodeIgniter\Shield\Entities\User;
use Tests\Support\CourseFactory;
use Tests\Support\PeopleFactory;
use Tests\Support\RouteTestCase;

/**
 * The dean's area: who lands there, who is turned away, and what a dean
 * with no college sees.
 *
 * @internal
 */
final class DeanRoleRoutesTest extends RouteTestCase
{
    private int $institution;
    private int $college;

    protected function setUp(): void
    {
        parent::setUp();

        $this->institution = PeopleFactory::institution('DRR');
        db_connect()->table('colleges')->insert(['institution_id' => $this->institution, 'code' => 'CC', 'name' => 'College of Computing']);
        $this->college = (int) db_connect()->insertID();
    }

    private function assignedDean(string $role = 'instructor'): User
    {
        $person = PeopleFactory::person($role, 'Dana', 'Dean', null, $this->institution);
        (new DeanAssignmentService())->assign($this->institution, $this->college, (int) $person->id);

        return model(CodeIgniter\Shield\Models\UserModel::class)->findById($person->id);
    }

    public function testASignedInDeanIsSentToTheDeanDashboard(): void
    {
        $dean = $this->assignedDean();
        $dean->removeGroup('instructor');
        $this->loggedInAs($dean);

        $response = $this->call('GET', '/')->response();

        // The one home (D22), with the dean's section.
        $this->assertSame(200, $response->getStatusCode());
        $this->assertStringContainsString('data-home-section="dean"', (string) $response->getBody());
    }

    public function testADeanSeesTheirCollegeOnTheDashboard(): void
    {
        $dean = $this->assignedDean();
        $dean->removeGroup('instructor');
        $this->loggedInAs($dean);

        $response = $this->call('GET', '/')->response();

        $this->assertSame(200, $response->getStatusCode());
        $this->assertStringContainsString('College of Computing', $response->getBody());
    }

    public function testADeanWithoutAnAssignmentSeesAnExplanationAndNoData(): void
    {
        $dean = CourseFactory::user('dean');
        $this->loggedInAs($dean);

        $response = $this->call('GET', '/')->response();

        $this->assertSame(200, $response->getStatusCode());
        $this->assertStringContainsString('not assigned to a college yet', $response->getBody());
        $this->assertStringNotContainsString('College of Computing', $response->getBody());
    }

    public function testADeanWhoAlsoTeachesReachesBothAreasWithoutSwitching(): void
    {
        $this->loggedInAs($this->assignedDean());

        // Both old dashboards let them in (301 to the one home, not a refusal) and the home holds both sections.
        $this->assertSame(301, $this->call('GET', '/dean/dashboard')->response()->getStatusCode());
        $this->assertSame(301, $this->call('GET', '/instructor/dashboard')->response()->getStatusCode());
        $body = (string) $this->call('GET', '/')->response()->getBody();
        $this->assertStringContainsString('data-home-section="dean"', $body);
        $this->assertStringContainsString('data-home-section="instructor"', $body);
    }

    public function testDeanWithoutCollegeRefusedAtDeanButTeaches(): void
    {
        $person = CourseFactory::user('instructor');
        $person->addGroup('dean');
        $this->loggedInAs(model(CodeIgniter\Shield\Models\UserModel::class)->findById($person->id));

        $atDean = $this->call('GET', '/dean/dashboard')->response();
        $this->assertSame(302, $atDean->getStatusCode());
        $this->assertStringNotContainsString('/dean/dashboard', $atDean->getHeaderLine('Location'));
        $this->assertSame(301, $this->call('GET', '/instructor/dashboard')->response()->getStatusCode());
    }

    public function testAnInstructorCannotSwitchToDean(): void
    {
        $this->loggedInAs(CourseFactory::user('instructor'));

        $response = $this->post('role/switch', ['role' => 'dean'])->response();

        $this->assertSame(422, $response->getStatusCode());
        $this->assertNull(session('active_role'));
    }

    public function testAForgedDeanRoleInTheSessionDoesNotOpenTheDeanArea(): void
    {
        $this->loggedInAs(CourseFactory::user('instructor'));
        $_SESSION['active_role'] = 'dean';

        $response = $this->call('GET', '/dean/dashboard')->response();

        $this->assertSame(302, $response->getStatusCode());
        $this->assertStringNotContainsString('/dean/dashboard', $response->getHeaderLine('Location'));
    }
}
