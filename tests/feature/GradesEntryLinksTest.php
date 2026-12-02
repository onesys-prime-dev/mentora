<?php

declare(strict_types=1);

use App\Services\Admin\PermissionMatrix;
use App\Services\Courses\GradeService;
use CodeIgniter\Config\Services;
use CodeIgniter\Shield\Entities\User;
use Tests\Support\CourseFactory;
use Tests\Support\DeanFactory;
use Tests\Support\PeopleFactory;
use Tests\Support\RouteTestCase;

/**
 * The ways into the Grades page (spec §10, phase 5 decisions) and back: each course's Grades tab, the parent's
 * course tab, the Grades tile, and Monitor Program / Monitor College with
 * their back links. Each link carries the term the page it leaves shows, and none is drawn for someone whose
 * Grades page would not open for them.
 *
 * @internal
 */
final class GradesEntryLinksTest extends RouteTestCase
{
    private int $institution;

    private int $college;

    private int $department;

    private int $program;

    private int $term;

    private int $offering;

    protected function setUp(): void
    {
        parent::setUp();

        Services::resetSingle('auditLogger');
        Services::resetSingle('settings');
        PermissionMatrix::flush();

        ['institution' => $this->institution, 'college' => $this->college] = DeanFactory::college('GEL');
        $this->department      = DeanFactory::department($this->college, 'GEL');
        $this->program  = DeanFactory::program($this->department, 'GEL');
        $this->term     = DeanFactory::term($this->institution);
        $this->offering = DeanFactory::offering($this->program, $this->term, 'GEL101');
    }

    protected function tearDown(): void
    {
        PermissionMatrix::flush();

        parent::tearDown();
    }

    /** The Grades tab's fragment of the course, as the signed-in person gets it. */
    private function tab(string $area, ?int $prefix = null): DOMXPath
    {
        $uri = $area === 'parent'
            ? "parent/children/{$prefix}/api/courses/{$this->offering}/grades"
            : "{$area}/api/courses/{$this->offering}/grades";

        $response = $this->get($uri);
        $response->assertStatus(200);

        return $this->xpath((string) json_decode((string) $response->getJSON(), true)['html']);
    }

    private function page(string $uri): DOMXPath
    {
        $response = $this->get($uri);
        $response->assertStatus(200);

        return $this->xpath((string) $response->getBody());
    }

    private function xpath(string $html): DOMXPath
    {
        $dom = new DOMDocument();
        libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="utf-8"?>' . $html);
        libxml_clear_errors();

        return new DOMXPath($dom);
    }

    /** @return list<string> the hrefs of the links marked with $marker */
    private function hrefs(DOMXPath $x, string $marker): array
    {
        $out = [];

        foreach ($x->query("//a[@{$marker}]") as $node) {
            $out[] = html_entity_decode($node->getAttribute('href'));
        }

        return $out;
    }

    private function text(DOMXPath $x, string $marker): string
    {
        $node = $x->query("//a[@{$marker}]")->item(0);

        return $node === null ? '' : trim(preg_replace('/\s+/', ' ', $node->textContent));
    }

    private function clear(string $role, string $permission): void
    {
        db_connect()->table('role_permissions')->insert(['institution_id' => $this->institution, 'role' => $role, 'permission' => $permission, 'granted' => 0]);
        PermissionMatrix::flush();
    }

    // ---- the course's Grades tab ----

    public function testAStudentsCourseTabLinksToTheirGradesOfTheCoursesTerm(): void
    {
        $student = PeopleFactory::person('student', 'Ada', 'Lovelace', null, $this->institution);
        CourseFactory::enroll($this->offering, $student);
        $this->loggedInAs($student);

        $x = $this->tab('student');

        $this->assertSame([site_url('grades?tab=my-grades&term=' . $this->term)], $this->hrefs($x, 'data-all-grades'));
        $this->assertSame('All my grades →', $this->text($x, 'data-all-grades'));
    }

    public function testAnInstructorsCourseTabLinksToTheirSectionOnTheGradesPage(): void
    {
        $teacher = PeopleFactory::person('instructor', 'Tess', 'Teacher', null, $this->institution);
        CourseFactory::assignInstructor($this->offering, $teacher);
        $this->loggedInAs($teacher);

        $x = $this->tab('instructor');

        $this->assertSame([site_url('grades?tab=my-sections&term=' . $this->term . '&section=' . $this->offering)], $this->hrefs($x, 'data-all-grades'));
        $this->assertSame('All my sections →', $this->text($x, 'data-all-grades'));
    }

    public function testAnInstructorWhoseSectionIsNotOpenGetsNoLinkToAPageThatWouldRefuseIt(): void
    {
        // The instructor's tab itself is only served for active and completed sections, so the guard is
        // exercised on the link logic directly, with an open section as the control.
        $teacher = PeopleFactory::person('instructor', 'Tess', 'Teacher', null, $this->institution);
        CourseFactory::assignInstructor($this->offering, $teacher);
        $this->loggedInAs($teacher);

        $link = new ReflectionMethod(GradeService::class, 'allGradesLink');
        $link->setAccessible(true);
        $service = new GradeService();
        $open    = ['id' => $this->offering, 'term_id' => $this->term, 'status' => 'active'];

        $this->assertNotNull($link->invoke($service, $teacher, $open), 'control: an open section gets its link');

        foreach (['archived', 'draft', 'cancelled'] as $status) {
            $this->assertNull($link->invoke($service, $teacher, ['status' => $status] + $open), $status);
        }
    }

    public function testAChairpersonActingInACourseTheyDoNotTeachGetsNoLink(): void
    {
        $chair = DeanFactory::chair($this->department);
        $this->loggedInAs($chair);

        $this->assertSame([], $this->hrefs($this->tab('chairperson'), 'data-all-grades'));
    }

    public function testAChairpersonWhoTeachesTheCourseButActsAsChairpersonGetsNoLink(): void
    {
        $chair = DeanFactory::chair($this->department);
        $chair->addGroup('instructor');
        CourseFactory::assignInstructor($this->offering, $chair);
        $this->loggedInAs($chair);

        $this->assertSame([], $this->hrefs($this->tab('chairperson'), 'data-all-grades'));
    }

    public function testADeanReadingACourseGetsNoLink(): void
    {
        $dean = DeanFactory::dean($this->institution, $this->college);
        $this->loggedInAs($dean);

        $this->assertSame([], $this->hrefs($this->tab('dean'), 'data-all-grades'));
    }

    public function testAParentsCourseTabLinksToTheChildsGradesOfTheCoursesTerm(): void
    {
        $parent = PeopleFactory::person('parent', 'Pam', 'Parent', null, $this->institution);
        $child  = PeopleFactory::person('student', 'Ann', 'Lee', null, $this->institution);
        db_connect()->table('parent_student_links')->insert([
            'institution_id' => $this->institution, 'parent_user_id' => $parent->id, 'student_user_id' => $child->id, 'created_at' => date('Y-m-d H:i:s'),
        ]);
        CourseFactory::enroll($this->offering, $child);
        $this->loggedInAs($parent);

        $x = $this->tab('parent', (int) $child->id);

        $this->assertSame([site_url("grades?tab=child-{$child->id}&term=" . $this->term)], $this->hrefs($x, 'data-all-grades'));
        $this->assertSame('All grades →', $this->text($x, 'data-all-grades'));
    }

    // ---- the Grades tile and following a link (D26: one page, a tab per role) ----

    public function testEachRolesGradesTileOpensItsTabOfTheOnePage(): void
    {
        $expect = [
            'student'     => site_url('grades?tab=my-grades'),
            'instructor'  => site_url('grades?tab=my-sections'),
            'chairperson' => site_url('grades'),
            'dean'        => site_url('grades?tab=college'),
            'parent'      => site_url('grades?tab=children'),
        ];

        foreach ($expect as $role => $url) {
            $person = match ($role) {
                'dean'        => DeanFactory::dean($this->institution, $this->college),
                'chairperson' => DeanFactory::chair($this->department),
                default       => PeopleFactory::person($role, 'Tile', 'Person', null, $this->institution),
            };
            auth()->logout();
            $this->loggedInAs($person);

            $this->assertSame($url, array_column(global_apps($role), 'url', 'key')['grades'] ?? null, $role);
        }
    }

    public function testTheParentsTileOpensTheFirstChildsTab(): void
    {
        $parent = PeopleFactory::person('parent', 'Pam', 'Parent', null, $this->institution);
        $child  = PeopleFactory::person('student', 'Ann', 'Lee', null, $this->institution);
        db_connect()->table('parent_student_links')->insert([
            'institution_id' => $this->institution, 'parent_user_id' => $parent->id, 'student_user_id' => $child->id, 'created_at' => date('Y-m-d H:i:s'),
        ]);
        CourseFactory::enroll($this->offering, $child);
        $this->loggedInAs($parent);

        $x = $this->page('grades?tab=children');

        $this->assertSame(1, $x->query("//*[@data-grades-row][@data-offering-id='{$this->offering}']")->length, "the child's grades");
    }

    // ---- Monitor (its Program and College tabs) and back ----

    public function testMonitorProgramLinksToTheProgramTabOfTheSameTerm(): void
    {
        $chair = DeanFactory::chair($this->department);
        $this->loggedInAs($chair);

        $this->assertSame([site_url('grades?tab=program&term=' . $this->term)], $this->hrefs($this->page('monitor?tab=program&term=' . $this->term), 'data-grade-records'));
        $this->assertSame('View grade records →', $this->text($this->page('monitor?tab=program&term=' . $this->term), 'data-grade-records'));
        $this->assertSame([site_url('grades?tab=program')], $this->hrefs($this->page('monitor?tab=program&term=all'), 'data-grade-records'), 'any term: the Grades page picks its own');
    }

    public function testMonitorProgramDrawsNoGradeRecordsLinkWithoutCoursesViewAsChairperson(): void
    {
        $chair = DeanFactory::chair($this->department);
        $this->clear('chairperson', 'courses.view');
        $this->loggedInAs($chair);

        $x = $this->page('monitor?tab=program&term=' . $this->term);

        $this->assertSame([], $this->hrefs($x, 'data-grade-records'), 'the Grades page would refuse them');
    }

    public function testMonitorCollegeLinksToTheCollegeViewOfTheSameTerm(): void
    {
        $dean = DeanFactory::dean($this->institution, $this->college);
        $this->loggedInAs($dean);

        $x = $this->page('monitor?tab=college&term=' . $this->term);

        $this->assertSame([site_url('grades?tab=college&term=' . $this->term)], $this->hrefs($x, 'data-grade-records'));
        $this->assertSame('View grade records →', $this->text($x, 'data-grade-records'));
        $this->assertSame([site_url('grades?tab=college')], $this->hrefs($this->page('monitor?tab=college&term=all'), 'data-grade-records'));
    }

    public function testTheDeansDrillDownIntoOneProgramLinksToTheDeansGradesNotTheChairpersons(): void
    {
        $dean = DeanFactory::dean($this->institution, $this->college);
        $this->loggedInAs($dean);

        $x = $this->page("monitor?tab=college&program={$this->program}&compare=course&term=" . $this->term);

        $this->assertSame([site_url("grades?tab=college&program={$this->program}&term=" . $this->term)], $this->hrefs($x, 'data-grade-records'));
    }

    public function testTheProgramTabLinksBackToMonitorProgramWithItsTerm(): void
    {
        $chair = DeanFactory::chair($this->department);
        $this->loggedInAs($chair);

        foreach (['', '&sub=at-risk'] as $department) {
            $x = $this->page('grades?tab=program&term=' . $this->term . $department);

            $this->assertSame([site_url('monitor?tab=program&term=' . $this->term)], $this->hrefs($x, 'data-view-analytics'), $department);
            $this->assertSame('View analytics →', $this->text($x, 'data-view-analytics'));
        }
    }

    public function testMyTeachingSectionsHaveNoAnalyticsLinkAndNeitherDoesAChairpersonWithoutMonitorProgram(): void
    {
        $chair = DeanFactory::chair($this->department);
        $chair->addGroup('instructor');
        CourseFactory::assignInstructor($this->offering, $chair);
        $this->loggedInAs($chair);

        $this->assertSame([], $this->hrefs($this->page('grades?tab=my-sections&term=' . $this->term), 'data-view-analytics'), 'My sections is not analytics');

        $this->clear('chairperson', 'program.monitor');

        $this->assertSame([], $this->hrefs($this->page('grades?term=' . $this->term), 'data-view-analytics'));
    }

    public function testTheDeansPageLinksBackToMonitorCollegeWithItsTermAndKeepsItThere(): void
    {
        $dean = DeanFactory::dean($this->institution, $this->college);
        $this->loggedInAs($dean);

        $back = $this->hrefs($this->page('grades?tab=college&term=' . $this->term), 'data-view-analytics');

        $this->assertSame([site_url('monitor?tab=college&term=' . $this->term)], $back);

        // And from there the way forward carries the same term: the round trip keeps it.
        $forward = $this->hrefs($this->page('monitor?tab=college&term=' . $this->term), 'data-grade-records');

        $this->assertSame([site_url('grades?tab=college&term=' . $this->term)], $forward);
    }
}
