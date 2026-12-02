<?php

declare(strict_types=1);

use App\Services\Admin\PermissionMatrix;
use App\Services\Courses\FollowUpService;
use CodeIgniter\Shield\Entities\User;
use CodeIgniter\Shield\Models\UserModel;
use Tests\Support\CourseFactory;
use Tests\Support\DeanFactory;
use Tests\Support\PeopleFactory;
use Tests\Support\RouteTestCase;

/**
 * The one Follow-ups page (D31, D25): a tab per sending role held (As instructor, As dean, As chairperson), only
 * with two; each tab lists that role's own requests and sends as that role. The actions stay at the role's own
 * address and come back to its tab. The old pages send you here, keeping what they asked for.
 *
 * @internal
 */
final class CombinedFollowUpsTest extends RouteTestCase
{
    private int $institution;
    private int $department;
    private int $offering;
    private int $elsewhere;
    private User $dean;
    private User $chair;
    private User $teacher;

    protected function setUp(): void
    {
        parent::setUp();

        PermissionMatrix::flush();

        $home              = DeanFactory::college('CF');
        $this->institution = $home['institution'];
        $this->department  = DeanFactory::department($home['college'], 'CF');
        $this->dean        = DeanFactory::dean($this->institution, $home['college']);
        $this->chair       = DeanFactory::chair($this->department, 'Maria');
        $this->teacher     = PeopleFactory::person('instructor', 'Tess', 'Teacher', null, $this->institution);

        $this->offering = DeanFactory::offering(DeanFactory::program($this->department, 'CF'), DeanFactory::term($this->institution), 'IT101', 'A', 'active', 'Intro to Computing');
        CourseFactory::assignInstructor($this->offering, $this->teacher);
        // A section of another department of the college, where the chairperson may teach.
        $this->elsewhere = DeanFactory::offering(DeanFactory::program(DeanFactory::department($home['college'], 'CG'), 'CG'), DeanFactory::term($this->institution, 'Second'), 'MA101');
    }

    protected function tearDown(): void
    {
        PermissionMatrix::flush();

        parent::tearDown();
    }

    private function page(User $as, string $uri): string
    {
        $this->loggedInAs($as);
        $response = $this->call('GET', $uri)->response();

        $this->assertSame(200, $response->getStatusCode(), $uri);

        return html_entity_decode($response->getBody());
    }

    private function ask(User $from, User $to, string $title, ?int $offering = null): int
    {
        $result = (new FollowUpService())->send($from, ['offering_id' => $offering ?? $this->offering, 'recipient_id' => $to->id, 'title' => $title, 'message' => 'Please look.'], $from === $this->dean ? 'dean' : 'chairperson');
        $this->assertTrue($result['success'], $result['message']);

        return $result['id'];
    }

    /** The chairperson who also teaches a section of another department, where they are asked as its instructor. */
    private function chairWhoTeaches(): User
    {
        $this->chair->addGroup('instructor');
        CourseFactory::assignInstructor($this->elsewhere, $this->chair);

        return model(UserModel::class)->findById($this->chair->id);
    }

    public function testOneSendingRoleHasNoTabs(): void
    {
        $this->ask($this->dean, $this->teacher, 'Grading is late');

        $body = $this->page($this->teacher, 'follow-ups');

        $this->assertMatchesRegularExpression('#<h1[^>]*>.*?Follow-ups\s*</h1>#s', $body, 'the page is named Follow-ups (D31)');
        $this->assertStringContainsString('Grading is late', $body);
        $this->assertStringNotContainsString('As instructor', $body, 'one role, no tabs');
    }

    public function testEachTabListsOnlyThatRolesOwnRequests(): void
    {
        $both = $this->chairWhoTeaches();
        $this->ask($this->dean, $both, 'For the chair');
        $this->ask($this->dean, $this->teacher, 'For Tess');
        $this->ask($this->dean, $both, 'For the teacher', $this->elsewhere);

        $instructor = $this->page($both, 'follow-ups');
        $this->assertStringContainsString('follow-ups?tab=chairperson', $instructor, 'tabs for both roles');
        $this->assertStringContainsString('As instructor', $instructor);

        $chair = $this->page($both, 'follow-ups?tab=chairperson');
        $this->assertStringContainsString('For the chair', $chair);
        $this->assertStringContainsString('Pass on to an instructor', $chair);

        $this->assertStringContainsString('For the teacher', $instructor);
        $this->assertStringNotContainsString('For the teacher', $chair);

        $this->assertStringNotContainsString('For the chair', $instructor, 'the chair box is not the instructor box');
        $this->assertStringNotContainsString('For Tess', $chair);
    }

    public function testEachTabSendsAsItsRoleAndAsksItsPermission(): void
    {
        $both = $this->chairWhoTeaches();

        $chair = $this->page($both, 'follow-ups?tab=chairperson');
        $this->assertStringContainsString('New follow-up', $chair);
        $this->assertStringContainsString('action="' . site_url('follow-ups') . '"', $chair, 'the course picker stays on the page');
        $this->assertStringContainsString('name="tab" value="chairperson"', $chair);

        $this->assertStringNotContainsString('New follow-up', $this->page($both, 'follow-ups?tab=instructor'), 'an instructor only answers');

        $this->deny('chairperson', 'followups.manage');
        $this->assertStringNotContainsString('New follow-up', $this->page($both, 'follow-ups?tab=chairperson'));
    }

    public function testAFormPostsToItsRolesAddressAndComesBackToItsTab(): void
    {
        $id = $this->ask($this->dean, $this->chair, 'For the chair');

        $body = $this->page($this->chair, 'follow-ups');
        $this->assertStringContainsString('action="' . site_url("chairperson/follow-ups/{$id}/reply") . '"', $body);

        $this->loggedInAs($this->chair);
        $reply = $this->call('POST', "chairperson/follow-ups/{$id}/reply", ['body' => 'On it.'])->response();
        $this->assertSame(302, $reply->getStatusCode());
        $this->assertSame(site_url('follow-ups') . '?tab=chairperson', $reply->getHeaderLine('Location'));

        $sent = $this->withHeaders(['Accept' => 'application/json'])->call('POST', 'chairperson/follow-ups', [
            'offering_id' => $this->offering, 'recipient_id' => $this->teacher->id, 'title' => 'Check grades', 'message' => 'Please.',
        ])->response();
        $this->assertSame(200, $sent->getStatusCode(), $sent->getBody());
        $this->assertSame(site_url('follow-ups') . '?tab=chairperson&box=sent', json_decode($sent->getBody(), true)['redirect']);
    }

    public function testTheOldPagesMoveToTheirTabKeepingTheirFilters(): void
    {
        $this->loggedInAs($this->dean);
        $dean = $this->call('GET', '/dean/follow-ups', ['tab' => 'overdue', 'offering' => (string) $this->offering, 'reason' => 'at_risk'])->response();
        $this->assertSame(301, $dean->getStatusCode());
        $this->assertSame(site_url('follow-ups') . '?tab=dean&status=overdue&offering=' . $this->offering . '&reason=at_risk', $dean->getHeaderLine('Location'));

        $this->loggedInAs($this->chair);
        $chair = $this->call('GET', '/chairperson/follow-ups', ['box' => 'sent'])->response();
        $this->assertSame(301, $chair->getStatusCode());
        $this->assertSame(site_url('follow-ups') . '?tab=chairperson&box=sent', $chair->getHeaderLine('Location'));

        $this->loggedInAs($this->teacher);
        $teacher = $this->call('GET', '/instructor/follow-ups')->response();
        $this->assertSame(301, $teacher->getStatusCode());
        $this->assertSame(site_url('follow-ups') . '?tab=instructor', $teacher->getHeaderLine('Location'));
    }

    public function testTheStatusFilterIsKeptOnItsOwnName(): void
    {
        $id = $this->ask($this->dean, $this->teacher, 'Grading is late');
        (new FollowUpService())->markDone($this->teacher, $id);

        $done = $this->page($this->dean, 'follow-ups?status=done');
        $this->assertStringContainsString('Grading is late', $done);
        $this->assertStringContainsString('follow-ups?tab=dean&box=sent&status=overdue', $done, 'status links keep the tab');
        $this->assertStringContainsString('No open follow-ups', $this->page($this->dean, 'follow-ups'));
    }

    public function testSomeoneWithoutASendingRoleIsToldSo(): void
    {
        $body = $this->page(PeopleFactory::person('student', 'Sam', 'Student', null, $this->institution), 'follow-ups');

        $this->assertStringContainsString('No follow-ups here', $body);
    }

    public function testADeanWithoutACollegeIsToldWhoCanFixIt(): void
    {
        $this->assertStringContainsString('not assigned to a college yet', $this->page(PeopleFactory::person('dean', 'No', 'College', null, $this->institution), 'follow-ups'));
    }

    public function testTheTabYouAreNotOnShowsHowManyAreOpenThere(): void
    {
        $both = $this->chairWhoTeaches();
        $this->ask($this->dean, $both, 'For the chair');
        $this->ask($both, $this->teacher, 'Chair asks Tess');

        $body = $this->page($both, 'follow-ups');

        $this->assertStringContainsString('As instructor', $body, 'it opens on the instructor tab');
        // Received from the dean + sent to Tess, both as chairperson; read out as "2 open".
        $this->assertMatchesRegularExpression('#href="[^"]*follow-ups\?tab=chairperson"[^>]*>\s*As chairperson\s*<span[^>]*>2<span class="sr-only"> open</span></span>#', $body);
        $this->assertDoesNotMatchRegularExpression('#As instructor\s*<span#', $body, 'nothing open as instructor: no count');

        $this->assertStringNotContainsString('sr-only"> open', $this->page($this->teacher, 'follow-ups'), 'one role: no tabs, no count');
    }

    public function testTheErrorStateKeepsTheTabOnTryAgain(): void
    {
        $body = view('pages/follow-ups/index', [
            'title' => 'Follow-ups', 'page' => 'follow-ups', 'user' => $this->chair, 'blocks' => [], 'area' => 'chairperson', 'boxes' => ['received', 'sent'], 'box' => 'sent', 'status' => 'open',
            'list' => ['rows' => [], 'counts' => ['open' => 0, 'overdue' => 0, 'done' => 0]], 'received' => 0, 'offerings' => [], 'recipients' => [], 'prefill' => null, 'passTo' => [],
            'canSend' => true, 'loadError' => true,
        ]);

        $this->assertStringContainsString('role="alert"', $body);
        $this->assertStringContainsString(site_url('follow-ups') . '?tab=chairperson&amp;box=sent', $body);
    }

    private function deny(string $role, string $permission): void
    {
        db_connect()->table('role_permissions')->insert(['institution_id' => $this->institution, 'role' => $role, 'permission' => $permission, 'granted' => 0]);
        PermissionMatrix::flush();
    }
}
