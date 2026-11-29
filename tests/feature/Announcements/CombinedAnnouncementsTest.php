<?php

declare(strict_types=1);

use App\Services\Admin\PermissionMatrix;
use App\Services\Admin\PlatformSettings;
use App\Services\Institutions\InstitutionAnnouncement;
use CodeIgniter\Shield\Entities\User;
use CodeIgniter\Shield\Models\UserModel;
use Tests\Support\CourseFactory;
use Tests\Support\DeanFactory;
use Tests\Support\PeopleFactory;
use Tests\Support\RouteTestCase;

/**
 * The one Announcements page (D31): what reaches the person across every role they hold, the dean's own college
 * posts beside it, and "New announcement" offering each level they may post at (a course they manage, their
 * college). Posting still goes to each level's own address. The old pages send you here, keeping their filters.
 *
 * @internal
 */
final class CombinedAnnouncementsTest extends RouteTestCase
{
    private int $institution;
    private int $department;
    private int $taught;
    private int $studied;
    private User $dean;
    private User $teacher;
    private User $student;

    protected function setUp(): void
    {
        parent::setUp();

        PermissionMatrix::flush();
        InstitutionAnnouncement::forget();
        (new PlatformSettings())->forget('announcement');

        $home              = DeanFactory::college('CA');
        $this->institution = $home['institution'];
        $this->department  = DeanFactory::department($home['college'], 'CA');
        $program           = DeanFactory::program($this->department, 'CA');
        $term              = DeanFactory::term($this->institution);
        $this->dean        = DeanFactory::dean($this->institution, $home['college']);
        $this->teacher     = PeopleFactory::person('instructor', 'Tess', 'Teacher', null, $this->institution);
        $this->student     = PeopleFactory::person('student', 'Stu', 'Dent', null, $this->institution);

        $this->taught  = DeanFactory::offering($program, $term, 'IT101', 'A', 'active', 'Intro to Computing');
        $this->studied = DeanFactory::offering($program, $term, 'MA201', 'B', 'active', 'Statistics');
        CourseFactory::assignInstructor($this->taught, $this->teacher);
        CourseFactory::enroll($this->taught, $this->student);
    }

    protected function tearDown(): void
    {
        PermissionMatrix::flush();
        InstitutionAnnouncement::forget();
        (new PlatformSettings())->forget('announcement');

        parent::tearDown();
    }

    private function page(User $as, string $uri = 'announcements'): string
    {
        $this->loggedInAs($as);
        $response = $this->call('GET', $uri)->response();

        $this->assertSame(200, $response->getStatusCode(), $uri);

        return html_entity_decode($response->getBody());
    }

    private function coursePost(int $offering, User $author, string $subject): void
    {
        db_connect()->table('announcements')->insert([
            'offering_id' => $offering, 'author_id' => $author->id, 'subject' => $subject, 'message' => '{"version":1,"blocks":[]}', 'is_pinned' => 0,
            'created_at' => date('Y-m-d H:i:s'), 'updated_at' => date('Y-m-d H:i:s'),
        ]);
    }

    private function deny(string $role, string $permission): void
    {
        db_connect()->table('role_permissions')->insert(['institution_id' => $this->institution, 'role' => $role, 'permission' => $permission, 'granted' => 0]);
        PermissionMatrix::flush();
    }

    /** The instructor who also studies MA201. */
    private function teacherWhoStudies(): User
    {
        $this->teacher->addGroup('student');
        CourseFactory::enroll($this->studied, $this->teacher);

        return model(UserModel::class)->findById($this->teacher->id);
    }

    public function testAStudentReadsTheirLevelsAndCannotPost(): void
    {
        $this->coursePost($this->taught, $this->teacher, 'Quiz moved');

        $body = $this->page($this->student, 'announcements?level=course');

        $this->assertStringContainsString('Quiz moved', $body);
        $this->assertStringContainsString('student/courses/' . $this->taught . '/intro-to-computing/announcements', $body);
        $this->assertStringNotContainsString('New announcement', $body, 'a student posts nowhere');
        $this->assertStringNotContainsString('data-level="posted"', $body);
    }

    public function testCoursesOfEveryRoleHeldAreListedEachInItsOwnArea(): void
    {
        $both = $this->teacherWhoStudies();
        $this->coursePost($this->taught, $this->teacher, 'Teaching post');
        $this->coursePost($this->studied, $this->dean, 'Studying post');

        $body = $this->page($both, 'announcements?level=course');

        $this->assertStringContainsString('Teaching post', $body);
        $this->assertStringContainsString('instructor/courses/' . $this->taught . '/', $body);
        $this->assertStringContainsString('Studying post', $body);
        $this->assertStringContainsString('student/courses/' . $this->studied . '/', $body);
    }

    public function testTheChooserOffersOnlyTheCoursesThePersonManages(): void
    {
        $both = $this->teacherWhoStudies();

        $body = $this->page($both);

        $this->assertStringContainsString('data-dialog-open="announcement-choose"', $body);
        $this->assertStringContainsString('data-post-level="course"', $body);
        $this->assertStringContainsString('instructor/courses/' . $this->taught . '/intro-to-computing/announcements', $body);
        $this->assertStringNotContainsString('courses/' . $this->studied . '/statistics/announcements', $body, 'a studied course is not one to post in');
        $this->assertStringNotContainsString('data-post-level="college"', $body, 'not a dean');
        $this->assertStringNotContainsString('data-post-level="department"', $body, 'no department announcements exist');

        $this->deny('instructor', 'announcements.manage');
        $this->assertStringNotContainsString('New announcement', $this->page($both), 'the course level needs announcements.manage');
    }

    public function testADeanPostsToTheCollegeAndManagesTheirPostsHere(): void
    {
        $this->loggedInAs($this->dean);
        $posted = $this->withHeaders(['Accept' => 'application/json'])->call('POST', 'dean/announcements', ['scope' => 'college', 'audience' => 'everyone', 'title' => 'Enrolment week', 'message' => 'See the registrar.'])->response();
        $this->assertSame(200, $posted->getStatusCode(), $posted->getBody());
        $this->assertSame(site_url('announcements') . '?level=posted', json_decode($posted->getBody(), true)['redirect']);

        $body = $this->page($this->dean);
        $this->assertStringContainsString('data-level="posted"', $body, 'a dean opens on their posts');
        $this->assertStringContainsString('Enrolment week', $body);
        $this->assertStringContainsString('action="' . site_url('dean/announcements') . '"', $body, 'the college form posts where it always did');
        $this->assertStringContainsString('data-dialog-open="announcement-new"', $body, 'one level: the button opens its form');
        $this->assertStringNotContainsString('data-dialog-open="announcement-choose"', $body);

        $this->deny('dean', 'college.announce');
        $refused = $this->page($this->dean);
        $this->assertStringNotContainsString('data-level="posted"', $refused);
        $this->assertStringNotContainsString('New announcement', $refused);
    }

    public function testADeanWhoTeachesChoosesBetweenTheirCollegeAndACourse(): void
    {
        $this->dean->addGroup('instructor');
        CourseFactory::assignInstructor($this->taught, $this->dean);
        $both = model(UserModel::class)->findById($this->dean->id);

        $body = $this->page($both);
        $this->assertStringContainsString('data-dialog-open="announcement-choose"', $body);
        $this->assertStringContainsString('data-post-level="college"', $body);
        $this->assertStringContainsString('data-post-level="course"', $body);

        // The college choice opens the college form straight away.
        $this->assertStringContainsString('data-dialog-autoopen', $this->page($both, 'announcements?level=posted&new=college'));
    }

    public function testACourseReachedThroughTwoRolesIsOfferedByTheRoleThatMayPost(): void
    {
        // The chairperson of the department also teaches IT101; their institution took posting away from instructors.
        $chair = DeanFactory::chair($this->department, 'Carla');
        $chair->addGroup('instructor');
        CourseFactory::assignInstructor($this->taught, $chair);
        $chair = model(UserModel::class)->findById($chair->id);
        $this->deny('instructor', 'announcements.manage');

        $body = $this->page($chair);

        $this->assertStringContainsString('data-post-level="course"', $body);
        $this->assertStringContainsString('chairperson/courses/' . $this->taught . '/intro-to-computing/announcements', $body, "the chairperson's composer");
        $this->assertStringNotContainsString('instructor/courses/' . $this->taught . '/intro-to-computing/announcements', $body);
    }

    public function testADeanWhoOnlyPostsToTheCollegeGoesStraightToItsFormFromAnyLevel(): void
    {
        $body = $this->page($this->dean, 'announcements?level=platform');

        $this->assertMatchesRegularExpression('#<a href="[^"]*announcements\?level=posted&new=college"[^>]*>New announcement</a>#', $body);
        $this->assertStringNotContainsString('data-dialog-open="announcement-choose"', $body, 'no one-option chooser');
    }

    public function testTheOldPagesMoveHereKeepingTheirFilters(): void
    {
        $this->loggedInAs($this->student);
        $old = $this->call('GET', '/student/announcements', ['level' => 'course', 'q' => 'quiz'])->response();
        $this->assertSame(301, $old->getStatusCode());
        $this->assertSame(site_url('announcements') . '?level=course&q=quiz', $old->getHeaderLine('Location'));

        $this->loggedInAs($this->teacher);
        $this->assertSame(site_url('announcements'), $this->call('GET', '/instructor/announcements')->response()->getHeaderLine('Location'));

        $this->loggedInAs($this->dean);
        $dean = $this->call('GET', '/dean/announcements', ['tab' => 'ended'])->response();
        $this->assertSame(301, $dean->getStatusCode());
        $this->assertSame(site_url('announcements') . '?level=posted&status=ended', $dean->getHeaderLine('Location'));
    }

    public function testTheErrorStateOffersTryAgain(): void
    {
        $body = view('pages/announcements/index', [
            'title' => 'Announcements', 'page' => 'announcements', 'user' => $this->student, 'loadError' => true, 'level' => 'platform', 'query' => '',
            'counts' => [], 'levels' => [], 'platform' => '', 'institution' => null, 'college' => [], 'courses' => [], 'posting' => ['course' => [], 'college' => false], 'posted' => null,
        ]);

        $this->assertStringContainsString('role="alert"', $body);
        $this->assertStringContainsString('Try again', $body);
    }
}
