<?php

declare(strict_types=1);

use CodeIgniter\Shield\Entities\User;
use Tests\Support\CourseFactory;
use Tests\Support\DeanFactory;
use Tests\Support\MovedPage;
use Tests\Support\PeopleFactory;
use Tests\Support\RouteTestCase;

/**
 * The dean's Teaching load pages: the instructors of the college with what they carry in a term, the
 * high-load marker, the sort and the filters in the address, one instructor's sections, and that nothing of
 * another college or role gets through. View only: there is nothing to submit.
 *
 * @internal
 */
final class TeachingLoadPageTest extends RouteTestCase
{
    use MovedPage;

    private int $institution;
    private int $college;
    private int $departmentA;
    private int $term;
    private User $dean;
    private User $tess;
    private User $leo;

    protected function setUp(): void
    {
        parent::setUp();

        $home              = DeanFactory::college('L');
        $this->institution = $home['institution'];
        $this->college  = $home['college'];
        $this->departmentA        = DeanFactory::department($this->college, 'A');
        $departmentB              = DeanFactory::department($this->college, 'B');
        $this->term        = DeanFactory::term($this->institution);
        $this->dean        = DeanFactory::dean($this->institution, $this->college);

        $this->tess = PeopleFactory::person('instructor', 'Tess', 'Tan', null, $this->institution);
        $this->leo  = PeopleFactory::person('instructor', 'Leo', 'Law', null, $this->institution);

        $it = DeanFactory::offering(DeanFactory::program($this->departmentA, 'A'), $this->term, 'IT101', 'A', 'active', 'Intro to Computing');
        $lw = DeanFactory::offering(DeanFactory::program($departmentB, 'B'), $this->term, 'LW200', 'A', 'active', 'Law Heavy');
        db_connect()->table('courses')->where('course_code', 'LW200')->update(['units' => 33]);

        CourseFactory::assignInstructor($it, $this->tess);
        CourseFactory::assignInstructor($lw, $this->leo);
        CourseFactory::enroll($it, CourseFactory::user('student'));
    }

    private function page(string $uri, ?User $as = null): string
    {
        $this->loggedInAs($as ?? $this->dean);
        // The dean's pages moved to the College tab of the one Teaching load page (D31): follow the 301 as a browser would.
        $response = str_starts_with($uri, 'dean/teaching-load/')
            ? $this->getMoved($uri, substr($uri, 5, (strpos($uri, '?') ?: strlen($uri)) - 5))->response()
            : (str_starts_with($uri, 'dean/teaching-load') ? $this->getMoved($uri, 'teaching-load')->response() : $this->call('get', $uri)->response());

        $this->assertSame(200, $response->getStatusCode(), $uri);

        return html_entity_decode($response->getBody());
    }

    public function testTheDeanSeesEachInstructorWithWhatTheyCarryAndAHighLoadIsMarked(): void
    {
        $body = $this->page('dean/teaching-load');

        $this->assertStringContainsString('Tess Tan', $body);
        $this->assertStringContainsString('Leo Law', $body);
        $this->assertStringContainsString('High load', $body);
        $this->assertStringContainsString('A high load is 30 units or more', $body);
        $this->assertSame(1, substr_count($body, 'High load</span>') , 'only Leo (33 units) is marked');
        $this->assertStringContainsString('Waiting to be graded', $body);
        $this->assertStringContainsString('teaching-load/' . $this->leo->id . '?tab=college', $body, 'the name opens the instructor on the same tab');
    }

    public function testEachInstructorHasAGatedAvatarBesideTheLegalNameFromOneLookup(): void
    {
        db_connect()->table('user_profiles')->where('user_id', $this->tess->id)->update(['preferred_first_name' => 'Tee']);
        db_connect()->table('user_profiles')->where('user_id', $this->leo->id)->update(['preferred_first_name' => 'Zedekiah']);
        // Leo left the institution: the dean may no longer open his card.
        db_connect()->table('institution_users')->where('user_id', $this->leo->id)->delete();

        $lookups = function (): array {
            $n = 0;
            $l = static function (\CodeIgniter\Database\Query $q) use (&$n): void {
                $n += str_contains($q->getQuery(), 'preferred_first_name') ? 1 : 0;
            };
            \CodeIgniter\Events\Events::on('DBQuery', $l);
            $body = $this->page('dean/teaching-load');
            \CodeIgniter\Events\Events::removeListener('DBQuery', $l);

            return [$n, $body];
        };
        [$few, $body] = $lookups();

        $this->assertStringContainsString('data-person-avatar="' . $this->tess->id . '"', $body);
        $this->assertStringNotContainsString('data-person-avatar="' . $this->leo->id . '"', $body);
        $this->assertStringContainsString('>Tess Tan</a>', $body, 'an official workload view keeps the legal name');
        $this->assertStringContainsString('>Leo Law</a>', $body);
        // The text a reader sees (no tags or attributes, so the avatar's own label does not count).
        $visible = html_entity_decode(strip_tags(preg_replace('#<(script|template)[ >].*?</(script|template)>#s', '', $body)));
        $this->assertStringContainsString('Tess Tan', $visible);
        $this->assertStringNotContainsString('Tee Tan', $visible);
        $this->assertStringNotContainsString('Zedekiah', $body);

        $it = (int) db_connect()->table('course_offerings')->select('course_offerings.id')->join('courses', 'courses.id = course_offerings.course_id')->where('course_code', 'IT101')->get()->getRow()->id;
        for ($i = 0; $i < 3; $i++) {
            CourseFactory::assignInstructor($it, PeopleFactory::person('instructor', 'More', 'No' . $i, null, $this->institution));
        }
        $this->assertLessThanOrEqual($few, $lookups()[0], 'one avatar lookup for the page, not one per instructor');
    }

    public function testTheHighLoadLineFollowsTheInstitutionsSetting(): void
    {
        db_connect()->table('institution_academic_defaults')->insert(['institution_id' => $this->institution, 'high_load_units' => 2]);

        $body = $this->page('dean/teaching-load');

        $this->assertStringContainsString('A high load is 2 units or more', $body);
        $this->assertSame(2, substr_count($body, 'High load</span>'), 'Tess (3 units) is marked now too');
    }

    public function testTheSortAndTheDepartmentAreInTheAddress(): void
    {
        $byName = $this->page('dean/teaching-load?sort=name');

        $this->assertLessThan(strpos($byName, 'Tess Tan'), strpos($byName, 'Leo Law'), 'A to Z by name');
        $this->assertStringContainsString('aria-sort', $byName);

        $narrow = $this->page('dean/teaching-load?department=' . $this->departmentA);

        $this->assertStringContainsString('Tess Tan', $narrow);
        $this->assertStringNotContainsString('Leo Law', $narrow);

        $this->assertStringNotContainsString('Tess Tan', $this->page('dean/teaching-load?department=999999'));
    }

    public function testAnInstructorsPageListsTheirSectionsAndOpensThemReadOnly(): void
    {
        $body = $this->page('dean/teaching-load/' . $this->tess->id);

        $this->assertStringContainsString('Tess Tan', $body);
        $this->assertStringContainsString('IT101 A', $body);
        $this->assertStringContainsString('Intro to Computing', $body);
        $this->assertStringContainsString('dean/courses/', $body);
        $this->assertStringNotContainsString('LW200', $body);
        $this->assertStringContainsString('Back to teaching load', $body);
    }

    public function testAnInstructorWhoTeachesNothingThisTermStillHasAPageSayingSo(): void
    {
        $earlier = DeanFactory::term($this->institution, 'Earlier', '2026-01-10');
        $old     = DeanFactory::offering(DeanFactory::program($this->departmentA, 'Z'), $earlier, 'OLD100');
        $retired = PeopleFactory::person('instructor', 'Rita', 'Retired', null, $this->institution);
        CourseFactory::assignInstructor($old, $retired);

        $this->assertStringContainsString('No sections this term', $this->page('dean/teaching-load/' . $retired->id));
    }

    public function testAnInstructorOutsideTheCollegeIsNotFound(): void
    {
        $elsewhere = DeanFactory::college('X', $this->institution);
        $stranger  = PeopleFactory::person('instructor', 'Out', 'Sider', null, $this->institution);
        CourseFactory::assignInstructor(DeanFactory::offering(DeanFactory::program(DeanFactory::department($elsewhere['college'], 'X'), 'X'), $this->term, 'LAW900'), $stranger);

        $this->loggedInAs($this->dean);

        foreach ([$stranger->id, 999999] as $id) {
            try {
                $this->assertSame(301, $this->call('get', 'dean/teaching-load/' . $id)->response()->getStatusCode(), 'the old address moved');
                $status = $this->call('get', 'teaching-load/' . $id . '?tab=college')->response()->getStatusCode();
                $this->fail("instructor {$id} must be a 404 (got {$status})");
            } catch (\CodeIgniter\Exceptions\PageNotFoundException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testItSaysSoWhenTheCollegeHasNoCoursesYet(): void
    {
        $empty = DeanFactory::college('E', $this->institution);
        $dean  = DeanFactory::dean($this->institution, $empty['college'], 'Eve');

        $body = $this->page('dean/teaching-load', $dean);

        $this->assertStringContainsString('No terms yet', $body);
        $this->assertStringNotContainsString('Tess Tan', $body);
    }

    public function testNobodyButADeanReachesIt(): void
    {
        foreach ([$this->tess, DeanFactory::chair($this->departmentA), PeopleFactory::person('student', 'Sam', 'Student', null, $this->institution)] as $user) {
            $this->loggedInAs($user);

            foreach (['dean/teaching-load', 'dean/teaching-load/' . $this->tess->id] as $uri) {
                $this->assertNotSame(200, $this->call('get', $uri)->response()->getStatusCode(), $uri);
            }
        }
    }

    public function testADeanWithoutACollegeSeesTheExplanation(): void
    {
        $stray = PeopleFactory::person('dean', 'No', 'College', null, $this->institution);

        foreach (['dean/teaching-load', 'dean/teaching-load/' . $this->tess->id] as $uri) {
            $this->assertStringContainsString('not assigned to a college yet', $this->page($uri, $stray));
        }
    }

    public function testAReadOnlyInstitutionStillLetsTheDeanLook(): void
    {
        db_connect()->table('institutions')->where('id', $this->institution)->update(['status' => 'read_only']);

        $this->assertStringContainsString('Tess Tan', $this->page('dean/teaching-load'));
    }

    public function testTheAppsMenuHasTheTile(): void
    {
        $this->assertStringContainsString(site_url('teaching-load?tab=college'), $this->page('/'));
    }

    public function testThePageHasItsHeadingAndNoRawHexColours(): void
    {
        // The shared components carry their own colours; this screen's own markup must have none.
        foreach (['index', 'instructor'] as $view) {
            $this->assertDoesNotMatchRegularExpression('/(?:text|bg|border)-\[#/', file_get_contents(APPPATH . 'Views/pages/teaching-load/' . $view . '.php'), $view);
        }

        foreach (['teaching-load', 'teaching-load/' . $this->tess->id . '?tab=college'] as $uri) {
            $body = $this->page($uri);

            $this->assertSame(1, substr_count($body, '<h1'), $uri);
            $this->assertStringContainsString('Teaching load', $body);
        }
    }

    public function testALoadFailureRendersTheErrorStateOnBothPages(): void
    {
        $this->loggedInAs($this->dean);
        $level = ob_get_level();
        $user  = $this->dean;
        $base  = ['title' => 'Teaching load', 'page' => 'teaching-load', 'previousPage' => 'dashboard', 'user' => $user, 'blocks' => [], 'tabKey' => 'college', 'blocked' => null, 'terms' => [], 'term' => null, 'highLoadUnits' => 0, 'loadError' => true];
        $index = view('pages/teaching-load/index', $base + ['filters' => \App\Services\Courses\TeachingLoadFilters::fromInput([]), 'departments' => [], 'instructors' => [], 'loadAvatars' => []]);
        $show  = view('pages/teaching-load/instructor', $base + ['instructor' => ['id' => 1, 'name' => 'Teaching load'], 'sections' => [], 'backUrl' => '/teaching-load', 'retryUrl' => '/teaching-load/1']);

        while (ob_get_level() > $level) {
            ob_end_clean();
        }

        foreach ([$index, $show] as $html) {
            $this->assertStringContainsString('role="alert"', $html);
            $this->assertStringContainsString('Try again', $html);
            $this->assertStringContainsString('<h1', $html);
        }
    }
}
