<?php

declare(strict_types=1);

use App\Services\Parents\ParentPortal;
use CodeIgniter\Config\Services;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\Shield\Entities\User;
use Tests\Support\CourseFactory;
use Tests\Support\GradeFactory;
use Tests\Support\PeopleFactory;
use Tests\Support\RouteTestCase;

/**
 * A child's page is a glass dashboard (D30): the child's card with their average, Courses drawn with the shared
 * course card in "standing" mode, Needs attention (with the deadlines, H11); no child switcher; a way back home. A switched-off
 * portal and a parent linked to nobody are blocked states with no child data; another parent's child is still a 404.
 *
 * @internal
 */
final class ParentChildDashboardTest extends RouteTestCase
{
    private int $institution;

    private User $parent;

    private User $teacher;

    protected function setUp(): void
    {
        parent::setUp();

        Services::resetSingle('settings');
        helper(['url', 'icon', 'grade']);

        $this->institution = PeopleFactory::institution('PCD');
        $this->parent      = PeopleFactory::person('parent', 'Pam', 'Parent', null, $this->institution);
        $this->teacher     = PeopleFactory::person('instructor', 'Tina', 'Tan', null, $this->institution);
    }

    protected function tearDown(): void
    {
        Services::resetSingle('settings');

        parent::tearDown();
    }

    private function child(string $first, ?User $parent = null): User
    {
        $student = PeopleFactory::person('student', $first, 'Lee', null, $this->institution);

        db_connect()->table('parent_student_links')->insert([
            'institution_id' => $this->institution, 'parent_user_id' => ($parent ?? $this->parent)->id, 'student_user_id' => $student->id, 'created_at' => date('Y-m-d H:i:s'),
        ]);

        return $student;
    }

    /** A course with a published scheme and one gradebook quiz scored $score out of 10. */
    private function course(User $student, string $section, float $score): int
    {
        $offering = CourseFactory::offering($section);
        $module   = CourseFactory::module($offering);
        CourseFactory::assignInstructor($offering, $this->teacher);
        CourseFactory::enroll($offering, $student);

        $quiz = CourseFactory::assessment($offering, $this->teacher, $module);
        db_connect()->table('assessments')->where('id', $quiz)->update([
            'status' => 'Published', 'total_points' => 10, 'title' => 'Quiz ' . $section, 'due_date' => date('Y-m-d H:i:s', time() + 3 * 86400),
            'available_from' => date('Y-m-d H:i:s', time() - 60 * 86400), 'available_until' => null,
        ]);

        $scheme   = GradeFactory::scheme($offering, 75.0);
        $category = GradeFactory::category($scheme, 'Quizzes', 100);
        $item     = GradeFactory::item($scheme, $category, 'Quiz', 10, 1, $quiz);
        GradeFactory::score($offering, $student, $item, $score);
        db_connect()->table('grading_schemes')->where('id', $scheme)->update(['status' => 'Published', 'needs_recalculation' => 0]);

        return $offering;
    }

    /** @return array{int, string} the status code and the body, a missing page counting as its 404 */
    private function open(string $uri): array
    {
        try {
            $response = $this->call('GET', $uri)->response();

            return [$response->getStatusCode(), (string) $response->getBody()];
        } catch (PageNotFoundException) {
            return [404, ''];
        }
    }

    private function xpath(string $html): DOMXPath
    {
        $doc = new DOMDocument();
        libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="utf-8"?>' . $html);

        return new DOMXPath($doc);
    }

    public function testTheChildPageIsAGlassDashboard(): void
    {
        $ann      = $this->child('Ann');
        $this->child('Ben');
        $offering = $this->course($ann, 'A', 5.0);
        $this->loggedInAs($this->parent);

        [$status, $body] = $this->open('/parent/children/' . $ann->id);
        $x               = $this->xpath($body);

        $this->assertSame(200, $status);
        $this->assertStringContainsString('Ann', trim($x->query('//h1')->item(0)->textContent), 'the child names the page');
        $this->assertSame(1, $x->query('//*[@data-back-link]//a[@href="' . site_url('/') . '"]')->length, 'a way back to the home');
        $this->assertSame(0, $x->query('//*[@data-child-switcher]')->length, 'one tile per child, no switcher (D30)');
        $this->assertSame(1, $x->query('//a[contains(., "View calendar")]')->length);

        // Child card, Courses and Needs attention are glass cards (Deadlines is part of Needs attention, H11).
        foreach (['data-child-card', 'data-child-courses', 'data-parent-attention'] as $part) {
            $card = $x->query('//*[@' . $part . ']');
            $this->assertSame(1, $card->length, $part);
            $this->assertStringContainsString('backdrop-blur-xl', $card->item(0)->getAttribute('class'), $part);
        }

        $this->assertStringContainsString('Ann Lee', $x->query('//*[@data-child-card]')->item(0)->textContent);

        // The shared course card, in standing mode, opening the child's course.
        $card = $x->query('//*[@data-child-courses]//a[@data-parent-course="' . $offering . '"]');
        $this->assertSame(1, $card->length, 'the shared course card');
        $this->assertStringStartsWith(site_url('parent/children/' . $ann->id . '/courses/' . $offering . '/'), $card->item(0)->getAttribute('href'));
        $this->assertSame(0, $x->query('//*[@data-child-courses]//*[@role="progressbar"]')->length, 'standing, not class progress');
        $standing = $x->query('//*[@data-child-courses]//*[@data-course-standing]');
        $this->assertSame(1, $standing->length);
        $this->assertStringContainsString('So far', $standing->item(0)->textContent);
        $this->assertStringContainsString('50%', $standing->item(0)->textContent);
        $this->assertStringContainsString('At risk', $standing->item(0)->textContent);
    }

    public function testDeadlinesSitInNeedsAttention(): void
    {
        // H11: one card says what needs a look and what is due; the phone tabs are Attention and Courses.
        $ann = $this->child('Ann');
        $this->course($ann, 'A', 5.0);
        $this->loggedInAs($this->parent);

        [, $body] = $this->open('/parent/children/' . $ann->id);
        $x        = $this->xpath($body);

        $this->assertSame(0, $x->query('//*[@data-parent-deadlines]')->length, 'no separate Deadlines card');
        $due = $x->query('//*[@data-phone-panel="attention"]//*[@data-parent-attention]//*[@data-parent-deadline][contains(., "Quiz A")]');
        $this->assertSame(1, $due->length);
        $this->assertSame(1, $due->item(0)->getElementsByTagName('time')->length);
        $this->assertSame(['attention', 'courses'], array_map(static fn ($t) => $t->getAttribute('data-phone-tab'), iterator_to_array($x->query('//*[@data-phone-tabs]//button[@role="tab"]'))));
    }

    public function testTheChildCardShowsTheAverageOfTheGradedCourses(): void
    {
        $ann = $this->child('Ann');
        $this->course($ann, 'A', 5.0);
        $this->course($ann, 'B', 10.0);
        $this->loggedInAs($this->parent);

        [, $body] = $this->open('/parent/children/' . $ann->id);
        $card     = $this->xpath($body)->query('//*[@data-child-average]');

        $this->assertSame(1, $card->length);
        $this->assertSame('75%', trim($card->item(0)->textContent));
    }

    public function testNoAverageBeforeAnyCourseIsGraded(): void
    {
        $ann = $this->child('Ann');
        $this->loggedInAs($this->parent);

        [, $body] = $this->open('/parent/children/' . $ann->id);
        $x        = $this->xpath($body);

        $this->assertSame(0, $x->query('//*[@data-child-average]')->length);
        $this->assertStringContainsString('No grades yet', $x->query('//*[@data-child-card]')->item(0)->textContent);
    }

    public function testASwitchedOffPortalIsABlockedStateWithNoChildData(): void
    {
        $ann = $this->child('Ann');
        $this->course($ann, 'A', 5.0);
        (new ParentPortal())->setInstitutionOn($this->institution, false);
        $this->loggedInAs($this->parent);

        [$status, $body] = $this->open('/parent/children/' . $ann->id);
        $x               = $this->xpath($body);

        $this->assertSame(200, $status);
        $this->assertSame(1, $x->query('//*[@data-parent-blocked][contains(., "The parent portal is switched off")]')->length);
        $this->assertSame(1, $x->query('//*[@data-back-link]//a[@href="' . site_url('/') . '"]')->length);
        $this->assertStringNotContainsString('Ann Lee', $body);
        $this->assertStringNotContainsString('data-parent-course', $body);
    }

    public function testAParentLinkedToNobodyGetsABlockedStateWithNoData(): void
    {
        $stranger = PeopleFactory::person('student', 'Zed', 'Stranger', null, $this->institution);
        $this->loggedInAs($this->parent);

        $bodies = [];

        foreach ([(string) $stranger->id, '99999999'] as $id) {
            [$status, $body] = $this->open('/parent/children/' . $id);
            $x               = $this->xpath($body);

            $this->assertSame(200, $status, $id);
            $this->assertSame(1, $x->query('//*[@data-parent-blocked][contains(., "You are not linked to a student yet")]')->length, $id);
            $this->assertStringNotContainsString('Zed', $body, $id);
            // Less what differs per request anyway: the debug view counters and the CSRF token.
            $bodies[] = preg_replace(['/<!-- DEBUG-VIEW [^>]*-->/', '/[0-9a-f]{32}/'], '', $body);
        }

        // The same page whatever the id: nothing tells a real student from a missing one.
        $this->assertSame($bodies[0], $bodies[1]);
    }

    public function testTheNotLinkedExceptionBelongsToTheDashboardRouteNotTheAddressShape(): void
    {
        $this->loggedInAs($this->parent);
        $request = new \CodeIgniter\HTTP\IncomingRequest(config('App'), new \CodeIgniter\HTTP\URI('http://example.com/parent/children/5'), null, new \CodeIgniter\HTTP\UserAgent());

        // The dashboard route names its exception; the same address shape on any other route is a 404.
        $this->assertNull((new \App\Filters\ParentChildFilter())->before($request, ['dashboard']));
        $this->expectException(PageNotFoundException::class);
        (new \App\Filters\ParentChildFilter())->before($request);
    }

    public function testSomeoneElsesChildIsStillRefused(): void
    {
        $this->child('Ann');
        $other  = PeopleFactory::person('parent', 'Olga', 'Other', null, $this->institution);
        $theirs = $this->child('Tom', $other);
        $this->loggedInAs($this->parent);

        [$status, $body] = $this->open('/parent/children/' . $theirs->id);

        $this->assertSame(404, $status);
        $this->assertStringNotContainsString('Tom Lee', $body);

        // A parent linked to nobody is not let into anything but the dashboard's blocked state.
        $lonely = PeopleFactory::person('parent', 'Lou', 'Lonely', null, $this->institution);
        $this->loggedInAs($lonely);
        [$status] = $this->open('/parent/children/' . $theirs->id . '/courses/1/x/overview');
        $this->assertSame(404, $status);
        [$status] = $this->open('/parent/children/' . $theirs->id . '/courses/1/x');
        $this->assertSame(404, $status, 'a child course page');
        [$status] = $this->open('/parent/children/' . $theirs->id . '/grades');
        $this->assertSame(404, $status, "the child's grades");
    }

    public function testTheCourseCardKeepsProgressByDefaultAndShowsStandingOnRequest(): void
    {
        $course = ['offering_id' => 7, 'slug' => 'net', 'course_code' => 'IT1', 'section_code' => 'A', 'course_title' => 'Networks', 'progress' => 40];

        $default = view('pages/courses/partials/course-card', ['course' => $course, 'userRole' => 'student', 'isInstructor' => false], ['saveData' => false]);
        $this->assertStringContainsString('role="progressbar"', $default);
        $this->assertStringContainsString('Your progress', $default);
        $this->assertStringNotContainsString('data-course-standing', $default);
        $this->assertStringContainsString(site_url('student/courses/7/net'), $default);

        $standing = view('pages/courses/partials/course-card', ['mode' => 'standing', 'href' => site_url('parent/children/2/courses/7/networks'), 'course' => $course + [
            'instructor_name' => 'Tina Tan', 'term_name' => 'T1', 'graded' => true, 'percentage' => 93.0, 'band' => '1.25', 'tag' => 'On track', 'is_final' => false, 'enrollment_status' => 'enrolled',
        ]], ['saveData' => false]);
        $this->assertStringNotContainsString('role="progressbar"', $standing);
        $this->assertStringContainsString('data-course-standing', $standing);
        $this->assertStringContainsString('93%', $standing);
        $this->assertStringContainsString('On track', $standing);
        $this->assertStringContainsString(site_url('parent/children/2/courses/7/networks'), $standing);

        $this->assertFileDoesNotExist(APPPATH . 'Views/pages/parent/partials/course-card.php', 'the parent card is retired');
        $this->assertFileDoesNotExist(APPPATH . 'Views/pages/parent/partials/child-switcher.php', 'no child switcher (D30)');
    }
}
