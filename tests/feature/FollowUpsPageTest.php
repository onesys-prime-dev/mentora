<?php

declare(strict_types=1);

use App\Services\Courses\FollowUpService;
use CodeIgniter\Shield\Entities\User;
use Tests\Support\CourseFactory;
use Tests\Support\DeanFactory;
use Tests\Support\MovedPage;
use Tests\Support\PeopleFactory;
use Tests\Support\RouteTestCase;

/**
 * The follow-up pages of the dean, the chairperson and the instructor: each sees the right box, a new
 * request starts from a course (or from an attention item that links with it chosen), the actions answer
 * the dialogs, nothing leaks across colleges or roles, and a read-only institution only lets people look.
 *
 * @internal
 */
final class FollowUpsPageTest extends RouteTestCase
{
    use MovedPage;

    private int $institution;
    private int $college;
    private int $department;
    private int $offering;
    private User $dean;
    private User $chair;
    private User $teacher;
    private User $student;

    protected function setUp(): void
    {
        parent::setUp();

        $home              = DeanFactory::college('F');
        $this->institution = $home['institution'];
        $this->college  = $home['college'];
        $this->department         = DeanFactory::department($this->college, 'F');
        $program           = DeanFactory::program($this->department, 'F');

        $this->dean    = DeanFactory::dean($this->institution, $this->college);
        $this->chair   = DeanFactory::chair($this->department, 'Maria');
        $this->teacher = PeopleFactory::person('instructor', 'Tess', 'Teacher', null, $this->institution);
        $this->student = PeopleFactory::person('student', 'Stu', 'Dent', null, $this->institution);

        $this->offering = DeanFactory::offering($program, DeanFactory::term($this->institution), 'IT101', 'A', 'active', 'Intro to Computing');
        CourseFactory::assignInstructor($this->offering, $this->teacher);
        CourseFactory::enroll($this->offering, $this->student);
    }

    private function page(User $as, string $uri): string
    {
        $this->loggedInAs($as);

        // The role pages moved to a tab of the one Follow-ups page (D31): follow the 301 as a browser would.
        if (preg_match('#^(dean|chairperson|instructor)/follow-ups#', $uri) === 1) {
            $response = $this->getMoved($uri, 'follow-ups')->response();
        } else {
            $response = $this->call('get', $uri)->response();
        }

        $this->assertSame(200, $response->getStatusCode(), $uri);

        return html_entity_decode($response->getBody());
    }

    /** @param array<string, mixed> $data */
    private function send(User $as, string $uri, array $data = []): \CodeIgniter\Test\TestResponse
    {
        $this->loggedInAs($as);

        return $this->withHeaders(['Accept' => 'application/json'])->call('post', $uri, $data);
    }

    private function ask(User $to, array $over = []): int
    {
        $result = (new FollowUpService())->send($this->dean, $over + ['offering_id' => $this->offering, 'recipient_id' => $to->id, 'title' => 'Grading is late', 'message' => 'Please grade the quiz.']);

        $this->assertTrue($result['success'], $result['message']);

        return $result['id'];
    }

    public function testTheDeanSeesTheRequestsTheySentAndTheirStanding(): void
    {
        $this->ask($this->teacher);

        $body = $this->page($this->dean, 'dean/follow-ups');

        $this->assertStringContainsString('Grading is late', $body);
        $this->assertStringContainsString('Tess Teacher', $body);
        $this->assertStringContainsString('IT101 A', $body);
        $this->assertStringContainsString('New follow-up', $body);
        $this->assertStringContainsString('Open', $body);
        $this->assertStringNotContainsString('Sent to you', $body, 'a dean has only the one box');
    }

    public function testTheTabsFilterByStandingAndSayWhenNothingIsThere(): void
    {
        $id = $this->ask($this->teacher);

        $this->assertStringContainsString('Nothing is overdue', $this->page($this->dean, 'dean/follow-ups?tab=overdue'));
        $this->assertStringContainsString('Nothing is done yet', $this->page($this->dean, 'dean/follow-ups?tab=done'));

        (new FollowUpService())->markDone($this->teacher, $id);

        $this->assertStringContainsString('Grading is late', $this->page($this->dean, 'dean/follow-ups?tab=done'));
        $this->assertStringContainsString('No open follow-ups', $this->page($this->dean, 'dean/follow-ups'));
    }

    public function testTheChairpersonHasABoxFromTheDeanWithPassOnAndABoxOfTheirOwn(): void
    {
        $this->ask($this->chair);

        $received = $this->page($this->chair, 'chairperson/follow-ups');

        $this->assertStringContainsString('From the dean', $received);
        $this->assertStringContainsString('Grading is late', $received);
        $this->assertStringContainsString('Pass on to an instructor', $received);
        $this->assertStringContainsString('Tess Teacher', $received);

        $sent = $this->page($this->chair, 'chairperson/follow-ups?box=sent');

        $this->assertStringContainsString('No open follow-ups', $sent);
        $this->assertStringNotContainsString('Pass on to an instructor', $sent);
    }

    public function testTheInstructorSeesTheirRequestsUnderThatNameAndCannotSend(): void
    {
        $this->ask($this->teacher);

        $body = $this->page($this->teacher, 'instructor/follow-ups');

        $this->assertMatchesRegularExpression('#<h1[^>]*>.*?Follow-ups\s*</h1>#s', $body, 'the page is named Follow-ups (D31)');
        $this->assertStringContainsString('Grading is late', $body);
        $this->assertStringNotContainsString('New follow-up', $body);
        $this->assertStringNotContainsString('Pass on to an instructor', $body);

        $this->loggedInAs($this->teacher);
        $this->expectException(\CodeIgniter\Exceptions\PageNotFoundException::class);
        $this->withHeaders(['Accept' => 'application/json'])->call('post', 'instructor/follow-ups', ['offering_id' => $this->offering]);
    }

    public function testTheStudentARequestIsAboutHasTheirGatedNameAndAvatar(): void
    {
        $hidden = PeopleFactory::person('student', 'Hal', 'Hidden', null, $this->institution);
        CourseFactory::enroll($this->offering, $hidden);
        db_connect()->table('user_profiles')->where('user_id', $this->student->id)->update(['preferred_first_name' => 'Jun']);
        db_connect()->table('user_profiles')->where('user_id', $hidden->id)->update(['preferred_first_name' => 'Zedekiah']);
        $this->ask($this->teacher, ['student_id' => $this->student->id]);
        $this->ask($this->teacher, ['student_id' => $hidden->id, 'title' => 'Another one']);
        // Hal left the institution: the instructor may no longer see his profile.
        db_connect()->table('institution_users')->where('user_id', $hidden->id)->delete();

        $lookups = 0;
        $l       = static function (\CodeIgniter\Database\Query $q) use (&$lookups): void {
            $lookups += str_contains($q->getQuery(), 'preferred_first_name') ? 1 : 0;
        };
        \CodeIgniter\Events\Events::on('DBQuery', $l);
        $body = $this->page($this->teacher, 'instructor/follow-ups');
        \CodeIgniter\Events\Events::removeListener('DBQuery', $l);

        $this->assertStringContainsString('data-person-avatar="' . $this->student->id . '"', $body);
        $this->assertStringContainsString('· Jun Dent', $body);
        $this->assertStringContainsString('· Hal Hidden', $body);
        $this->assertStringNotContainsString('data-person-avatar="' . $hidden->id . '"', $body);
        $this->assertStringNotContainsString('Zedekiah', $body);

        $third = PeopleFactory::person('student', 'Tom', 'Third', null, $this->institution);
        CourseFactory::enroll($this->offering, $third);
        $this->ask($this->teacher, ['student_id' => $third->id, 'title' => 'A third']);
        $more = 0;
        $m    = static function (\CodeIgniter\Database\Query $q) use (&$more): void {
            $more += str_contains($q->getQuery(), 'preferred_first_name') ? 1 : 0;
        };
        \CodeIgniter\Events\Events::on('DBQuery', $m);
        $this->page($this->teacher, 'instructor/follow-ups');
        \CodeIgniter\Events\Events::removeListener('DBQuery', $m);
        $this->assertLessThanOrEqual($lookups, $more, 'one avatar lookup for the page, not one per request');
    }

    public function testALinkFromAnAttentionItemOpensTheFormForThatCourseAndStudent(): void
    {
        $body = $this->page($this->dean, 'dean/follow-ups?' . http_build_query(['offering' => $this->offering, 'student' => $this->student->id, 'reason' => 'at_risk']));

        $this->assertStringContainsString('data-dialog-autoopen', $body);
        $this->assertStringContainsString('value="At-risk student: Stu Dent, IT101 A"', $body);
        $this->assertStringContainsString('Maria Chair (chairperson)', $body);
        $this->assertStringContainsString('Tess Teacher (instructor)', $body);
        $this->assertStringContainsString('name="student_id" value="' . $this->student->id . '"', $body);
    }

    public function testACourseOutsideTheCollegeOpensNoFormAndAStrangerStudentIsDropped(): void
    {
        $elsewhere = DeanFactory::college('E', $this->institution);
        $foreign   = DeanFactory::offering(DeanFactory::program(DeanFactory::department($elsewhere['college'], 'E'), 'E'), DeanFactory::term($this->institution, 'Other'), 'LAW900', 'A', 'active', 'Foreign Law');

        $this->assertStringNotContainsString('data-dialog-autoopen', $this->page($this->dean, 'dean/follow-ups?offering=' . $foreign));
        $this->assertStringNotContainsString('LAW900', $this->page($this->dean, 'dean/follow-ups?offering=' . $foreign), 'it is not even offered in the picker');

        $stranger = PeopleFactory::person('student', 'Not', 'Enrolled', null, $this->institution);
        $body     = $this->page($this->dean, 'dean/follow-ups?' . http_build_query(['offering' => $this->offering, 'student' => $stranger->id, 'reason' => 'at_risk']));

        $this->assertStringContainsString('name="student_id" value="0"', $body);
    }

    public function testSendingAnswersTheDialogAndStoresTheRequest(): void
    {
        $response = $this->send($this->dean, 'dean/follow-ups', [
            'offering_id' => $this->offering, 'recipient_id' => $this->teacher->id, 'reason' => 'overdue_grading',
            'title' => 'Grading is late', 'message' => 'Please grade the quiz.',
        ])->response();

        $this->assertSame(200, $response->getStatusCode());
        $this->assertStringContainsString('Follow-up sent to Tess Teacher', $response->getBody());
        $this->assertSame(1, db_connect()->table('follow_ups')->countAllResults());
    }

    public function testASendThatBreaksARuleIsRefusedWithTheReasonInTheField(): void
    {
        $data = ['offering_id' => $this->offering, 'recipient_id' => $this->teacher->id, 'title' => 'Late', 'message' => 'Please.'];

        $this->assertSame(200, $this->send($this->dean, 'dean/follow-ups', $data)->response()->getStatusCode());

        $again = $this->send($this->dean, 'dean/follow-ups', $data)->response();

        $this->assertSame(422, $again->getStatusCode());
        $this->assertStringContainsString('already have an open request', $again->getBody());

        $outsider = PeopleFactory::person('instructor', 'Out', 'Sider', null, $this->institution);

        $this->assertSame(422, $this->send($this->dean, 'dean/follow-ups', ['recipient_id' => $outsider->id] + $data)->response()->getStatusCode());
        $this->assertSame(1, db_connect()->table('follow_ups')->countAllResults());
    }

    public function testRepliesAndDoneComeFromTheTwoSidesOnlyAndAThirdPersonIsRefused(): void
    {
        $id = $this->ask($this->teacher);

        $this->assertSame(200, $this->send($this->teacher, "instructor/follow-ups/{$id}/reply", ['body' => 'On it.'])->response()->getStatusCode());
        $this->assertSame(422, $this->send($this->chair, "chairperson/follow-ups/{$id}/reply", ['body' => 'Me too.'])->response()->getStatusCode());
        $this->assertSame(422, $this->send($this->chair, "chairperson/follow-ups/{$id}/done")->response()->getStatusCode());
        $this->assertSame('open', (new FollowUpService())->find($id)['status']);

        $this->assertSame(200, $this->send($this->teacher, "instructor/follow-ups/{$id}/done")->response()->getStatusCode());
        $this->assertSame('done', (new FollowUpService())->find($id)['status']);
        $this->assertStringContainsString('On it.', $this->page($this->dean, 'dean/follow-ups?tab=done'));
    }

    public function testAChairpersonPassesADeansRequestOnAndTheDeanSeesWhereItWent(): void
    {
        $id = $this->ask($this->chair);

        $response = $this->send($this->chair, "chairperson/follow-ups/{$id}/pass-down", ['instructor_id' => $this->teacher->id, 'note' => 'Please look.'])->response();

        $this->assertSame(200, $response->getStatusCode(), $response->getBody());
        $this->assertStringContainsString('Passed to Tess Teacher', $this->page($this->dean, 'dean/follow-ups'));
        $this->assertStringContainsString('Please look.', $this->page($this->teacher, 'instructor/follow-ups'));
        $this->assertSame(422, $this->send($this->chair, "chairperson/follow-ups/{$id}/pass-down", ['instructor_id' => $this->teacher->id])->response()->getStatusCode(), 'not twice');
    }

    public function testNobodyElseReachesThePages(): void
    {
        foreach ([
            [PeopleFactory::person('student', 'Sam', 'Student', null, $this->institution), 'dean/follow-ups'],
            [$this->teacher, 'dean/follow-ups'],
            [$this->chair, 'dean/follow-ups'],
            [$this->dean, 'chairperson/follow-ups'],
            [$this->dean, 'instructor/follow-ups'],
        ] as [$user, $uri]) {
            $this->loggedInAs($user);
            $this->assertNotSame(200, $this->call('get', $uri)->response()->getStatusCode(), $uri);
        }
    }

    public function testADeanWithoutACollegeSeesTheExplanation(): void
    {
        $body = $this->page(PeopleFactory::person('dean', 'No', 'College', null, $this->institution), 'dean/follow-ups');

        $this->assertStringContainsString('not assigned to a college yet', $body);
    }

    public function testAReadOnlyInstitutionLetsPeopleLookButNotSendReplyOrClose(): void
    {
        $id = $this->ask($this->teacher);
        db_connect()->table('institutions')->where('id', $this->institution)->update(['status' => 'read_only']);

        $this->assertStringContainsString('Grading is late', $this->page($this->dean, 'dean/follow-ups'));
        $this->assertSame(403, $this->send($this->dean, 'dean/follow-ups', ['offering_id' => $this->offering, 'recipient_id' => $this->chair->id, 'title' => 'x', 'message' => 'y'])->response()->getStatusCode());
        $this->assertSame(403, $this->send($this->teacher, "instructor/follow-ups/{$id}/reply", ['body' => 'hello'])->response()->getStatusCode());
        $this->assertSame(403, $this->send($this->teacher, "instructor/follow-ups/{$id}/done")->response()->getStatusCode());
        $this->assertSame('open', (new FollowUpService())->find($id)['status']);
    }

    public function testTheAppsMenuHasTheTileForEachRole(): void
    {
        // Each role's tile opens its tab of the one Follow-ups page (D31).
        $this->assertStringContainsString(site_url('follow-ups?tab=dean'), html_entity_decode($this->page($this->dean, '/')));
        $this->assertStringContainsString(site_url('follow-ups?tab=chairperson'), html_entity_decode($this->page($this->chair, '/')));
        $this->assertStringContainsString(site_url('follow-ups?tab=instructor'), html_entity_decode($this->page($this->teacher, '/')));
    }

    public function testTheSignOffAndMonitorPagesLinkAnAttentionItemToANewFollowUp(): void
    {
        $this->assertStringContainsString('data-follow-up-link', $this->page($this->dean, 'signoff?tab=college'));
    }

    public function testThePageHasOneHeadingAnEmptyStateAndNoRawHexColours(): void
    {
        $this->assertDoesNotMatchRegularExpression('/(?:text|bg|border|ring)-\[#/', file_get_contents(APPPATH . 'Views/pages/follow-ups/index.php'));

        $body = $this->page($this->teacher, 'follow-ups');

        $this->assertSame(1, substr_count($body, '<h1'));
        $this->assertStringContainsString('Nothing is waiting for you', $body);
    }

    public function testALoadFailureRendersTheErrorState(): void
    {
        $this->loggedInAs($this->teacher);
        $level = ob_get_level();
        $html  = view('pages/follow-ups/index', [
            'title' => 'Follow-ups', 'page' => 'follow-ups', 'previousPage' => 'dashboard', 'user' => $this->teacher,
            'blocks' => [], 'area' => 'instructor', 'blocked' => null, 'boxes' => ['received'], 'box' => 'received', 'status' => 'open',
            'received' => 0, 'offerings' => [], 'recipients' => [], 'prefill' => null, 'passTo' => [], 'canSend' => false, 'loadError' => true,
        ]);

        while (ob_get_level() > $level) {
            ob_end_clean();
        }

        $this->assertStringContainsString('role="alert"', $html);
        $this->assertStringContainsString('We could not load the requests', $html);
        $this->assertStringContainsString('Try again', $html);
        $this->assertStringContainsString('<h1', $html);
    }

    public function testRoleTabsAppearOnlyForTwoSendingRolesAndCarryTheirOpenCounts(): void
    {
        $this->assertStringNotContainsString('As instructor', $this->page($this->teacher, 'follow-ups'), 'one role, no tabs');

        $this->chair->addGroup('instructor');
        CourseFactory::assignInstructor(DeanFactory::offering(DeanFactory::program(DeanFactory::department($this->college, 'G'), 'G'), DeanFactory::term($this->institution, 'Second'), 'MA101'), $this->chair);
        $result = (new FollowUpService())->send($this->dean, ['offering_id' => $this->offering, 'recipient_id' => $this->chair->id, 'title' => 'For the chair', 'message' => 'Please look.'], 'dean');
        $this->assertTrue($result['success'], $result['message']);

        $body = $this->page($this->chair, 'follow-ups');

        $this->assertStringContainsString('As instructor', $body);
        $this->assertMatchesRegularExpression('#As chairperson\s*<span[^>]*>1<span class="sr-only"> open</span>#', $body);
    }
}
