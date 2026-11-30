<?php

declare(strict_types=1);

use Tests\Support\DeanFactory;
use Tests\Support\GradeFactory;
use Tests\Support\RouteTestCase;

/**
 * The page decides the role, not the saved active role: landing, header tiles and the institution menu follow the URL area.
 *
 * @internal
 */
final class PageRoleTest extends RouteTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        GradeFactory::systemDefault();
    }

    private function chairAndInstructor()
    {
        $home = DeanFactory::college('PR');
        $chair = DeanFactory::chair(DeanFactory::department($home['college'], 'PR'), 'Maria');
        $chair->addGroup('instructor');

        return model(\CodeIgniter\Shield\Models\UserModel::class)->findById($chair->id);
    }

    public function testLandingIsTheHomeWithTheHighestHeldRoleFirst(): void
    {
        $this->loggedInAs($this->chairAndInstructor());
        $this->withSession(['active_role' => 'instructor']);

        $result = $this->get('/');
        $result->assertStatus(200);
        $body = (string) $result->response()->getBody();

        // The saved role picks nothing: the chairperson section (highest) comes before the instructor's.
        $this->assertLessThan(strpos($body, 'data-home-section="instructor"'), strpos($body, 'data-home-section="chairperson"'));
    }

    public function testSystemAdminOnlyLandsOnAdminDashboard(): void
    {
        $this->loggedInAs(\Tests\Support\CourseFactory::user('admin'));
        $this->withSession(['active_role' => 'student']);

        $this->get('/')->assertRedirectTo(site_url('/admin/dashboard'));
    }

    public function testHeaderAppsFollowAreaNotSavedRole(): void
    {
        $this->loggedInAs($this->chairAndInstructor());
        $this->withSession(['active_role' => 'instructor']);

        $result = $this->get('/');
        $result->assertStatus(200);

        $this->assertMatchesRegularExpression('/data-role="chairperson"[^>]*aria-current="true"/s', $result->response()->getBody());
    }

    public function testInstitutionMenuOnlyInInstitutionArea(): void
    {
        $user = $this->chairAndInstructor();
        $user->addGroup('institutional_admin');
        $this->loggedInAs(model(\CodeIgniter\Shield\Models\UserModel::class)->findById($user->id));
        $this->withSession(['active_role' => 'instructor']);

        $this->assertStringContainsString('data-pinned-panel', $this->get('/institution/structure')->response()->getBody());
        $this->assertStringNotContainsString('data-pinned-panel', $this->get('/')->response()->getBody());
    }

    /** Groups ordered [student, instructor]: the URL area, not the first group, picks the course links and the page JS role. */
    private function studentFirstTeacher(): array
    {
        $teach = \Tests\Support\CourseFactory::offering();
        $learn = \Tests\Support\CourseFactory::offering();
        db_connect()->table('course_offerings')->whereIn('id', [$teach, $learn])->update(['status' => 'active']);
        $user = \Tests\Support\CourseFactory::user('student');
        $user->addGroup('instructor');
        $user = model(\CodeIgniter\Shield\Models\UserModel::class)->findById($user->id);
        // the course list joins the profile and the email identity
        db_connect()->table('user_profiles')->insert(['user_id' => $user->id, 'first_name' => 'Two', 'last_name' => 'Roles']);
        db_connect()->table('auth_identities')->insert(['user_id' => $user->id, 'type' => 'email_password', 'secret' => 'two' . $user->id . '@example.test', 'secret2' => 'x']);
        \Tests\Support\CourseFactory::assignInstructor($teach, $user);
        \Tests\Support\CourseFactory::enroll($learn, $user);
        $this->assertSame('student', $user->getGroups()[0]);

        return [$user, $teach, $learn];
    }

    /** The course page path from a card link (slug plus overview tab). */
    private function cardPath(string $html, string $prefix): string
    {
        $this->assertSame(1, preg_match("#" . preg_quote($prefix, "#") . "/[^\"]+#", $html, $m));

        return "/" . $m[0] . "/overview";
    }

    public function testCourseListAndPageFollowAreaForStudentFirstUser(): void
    {
        [$user, $teach, $learn] = $this->studentFirstTeacher();
        $this->loggedInAs($user);

        $list = $this->get('/courses?tab=teaching')->response()->getBody();
        $this->assertStringContainsString("instructor/courses/{$teach}/", $list);
        $this->assertStringNotContainsString("student/courses/{$teach}/", $list);

        $page = $this->get($this->cardPath($list, "instructor/courses/{$teach}"))->response()->getBody();
        $this->assertMatchesRegularExpression('/"role":\s*"instructor"/', $page);

        $list = $this->get('/courses?tab=enrolled')->response()->getBody();
        $this->assertStringContainsString("student/courses/{$learn}/", $list);
        $this->assertStringNotContainsString("instructor/courses/{$learn}/", $list);

        $page = $this->get($this->cardPath($list, "student/courses/{$learn}"))->response()->getBody();
        $this->assertMatchesRegularExpression('/"role":\s*"student"/', $page);
    }
}