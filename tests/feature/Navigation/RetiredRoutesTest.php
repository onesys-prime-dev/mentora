<?php

declare(strict_types=1);

use App\Services\Notifications\NotificationService;
use CodeIgniter\Shield\Entities\User;
use CodeIgniter\Shield\Models\UserModel;
use Tests\Support\CourseFactory;
use Tests\Support\DeanFactory;
use Tests\Support\PeopleFactory;
use Tests\Support\RouteTestCase;

/**
 * Every page a combined page retired (R22): an old bookmark or a link stored in a notification lands on the new
 * place with the same record and query, never a 404. Detail pages, JSON and POST endpoints were not retired and
 * must not turn into redirects.
 *
 * @internal
 */
final class RetiredRoutesTest extends RouteTestCase
{
    /** @var array<string, User> */
    private array $people = [];
    private int $child;
    private int $program;
    private int $offering;
    private int $teacherId;
    private int $term;

    protected function setUp(): void
    {
        parent::setUp();

        $home        = DeanFactory::college('RET');
        $institution = $home['institution'];
        $department  = DeanFactory::department($home['college'], 'RET');
        $term        = DeanFactory::term($institution);
        $this->term  = $term;

        $this->program  = DeanFactory::program($department, 'RET');
        $this->offering = DeanFactory::offering($this->program, $term, 'RT101');

        $teacher = PeopleFactory::person('instructor', 'Tess', 'Teacher', null, $institution);
        $student = PeopleFactory::person('student', 'Ann', 'Lee', null, $institution);
        $parent  = PeopleFactory::person('parent', 'Pam', 'Lee', null, $institution);
        CourseFactory::assignInstructor($this->offering, $teacher);
        CourseFactory::enroll($this->offering, $student);

        db_connect()->table('parent_student_links')->insert([
            'institution_id' => $institution, 'parent_user_id' => $parent->id, 'student_user_id' => $student->id, 'created_at' => date('Y-m-d H:i:s'),
        ]);

        $this->child     = (int) $student->id;
        $this->teacherId = (int) $teacher->id;
        $this->people    = [
            'student'     => $student,
            'instructor'  => $teacher,
            'chairperson' => DeanFactory::chair($department, 'Maria'),
            'dean'        => DeanFactory::dean($institution, $home['college']),
            'institution' => PeopleFactory::person('institutional_admin', 'Ida', 'Admin', null, $institution),
            'parent'      => $parent,
            'admin'       => model(UserModel::class)->findById(CourseFactory::user('admin')->id),
        ];
    }

    /** @return array<string, array{0: string, 1: string, 2: string}> role, old URI, new URI ({child}, {program}, {teacher} are filled in) */
    public static function retired(): array
    {
        $cases = [
            // Announcements (D31): every old list is the one page; the dean's old list is its Posted level.
            ['student', 'student/announcements?level=platform', 'announcements?level=platform'],
            ['instructor', 'instructor/announcements?level=course&q=quiz', 'announcements?level=course&q=quiz'],
            ['chairperson', 'chairperson/announcements?level=platform', 'announcements?level=platform'],
            ['dean', 'dean/announcements', 'announcements?level=posted'],
            ['dean', 'dean/announcements?tab=ended&q=x', 'announcements?level=posted&status=ended&q=x'],
            // Courses (D25)
            ['student', 'student/courses?term=3', 'courses?tab=enrolled&term=3'],
            ['instructor', 'instructor/courses?q=it', 'courses?tab=teaching&q=it'],
            ['dean', 'dean/courses?q=it&page=2', 'courses?tab=college&q=it&page=2'],
            ['chairperson', 'chairperson/courses?q=it', 'courses?tab=department&q=it'],
            // Grades (D26)
            ['student', 'student/grades?term=3', 'grades?tab=my-grades&term=3'],
            ['student', 'student/grades?term={term}', 'grades?tab=my-grades&term={term}'],
            ['instructor', 'instructor/grades?term={term}&section={offering}', 'grades?tab=my-sections&term={term}&section={offering}'],
            ['instructor', 'instructor/grades?tab=at-risk&term=3', 'grades?tab=my-sections&sub=at-risk&term=3'],
            ['instructor', 'instructor/grades', 'grades?tab=my-sections'],
            ['dean', 'dean/grades?term=3', 'grades?tab=college&term=3'],
            ['chairperson', 'chairperson/grades?tab=program&term=3', 'grades?tab=program&term=3'],
            ['chairperson', 'chairperson/grades?tab=mine', 'grades?tab=my-sections'],
            // No tab: My sections when they have it; this chairperson teaches nothing, so Program.
            ['chairperson', 'chairperson/grades', 'grades?tab=program'],
            ['parent', 'parent/grades?term=3', 'grades?tab=child-{child}&term=3'],
            ['parent', 'parent/children/{child}/grades?term=3', 'grades?tab=child-{child}&term=3'],
            // Approvals and Sign-off (D27)
            ['dean', 'dean/approvals?status=pending', 'approvals?tab=college&status=pending'],
            ['chairperson', 'chairperson/override-requests?status=pending', 'approvals?tab=department&status=pending'],
            ['institution', 'institution/approvals', 'approvals?tab=institution'],
            ['dean', 'dean/signoff?term=3', 'signoff?tab=college&term=3'],
            ['institution', 'institution/signoff', 'signoff?tab=institution'],
            // Calendar and Schedule (D28)
            ['student', 'student/calendar?month=2026-11', 'calendar?month=2026-11'],
            ['instructor', 'instructor/calendar', 'calendar'],
            ['chairperson', 'chairperson/calendar', 'calendar'],
            ['parent', 'parent/calendar', 'calendar'],
            ['parent', 'parent/children/{child}/calendar', 'calendar?child={child}'],
            ['student', 'student/schedule?term=3', 'schedule?term=3'],
            ['instructor', 'instructor/schedule', 'schedule'],
            ['chairperson', 'chairperson/schedule', 'schedule'],
            // Monitor (D29)
            ['dean', 'dean/monitor-college?term=3', 'monitor?tab=college&term=3'],
            ['dean', 'dean/monitor-college/programs/{program}?term=3', 'monitor?tab=college&program={program}&compare=course&term=3'],
            ['chairperson', 'chairperson/monitor-program?term=3', 'monitor?tab=program&term=3'],
            // Follow-ups (D31): the old status filter `tab` is `status`
            ['instructor', 'instructor/follow-ups?tab=open', 'follow-ups?tab=instructor&status=open'],
            ['chairperson', 'chairperson/follow-ups', 'follow-ups?tab=chairperson'],
            ['dean', 'dean/follow-ups?tab=done&q=x', 'follow-ups?tab=dean&status=done&q=x'],
            // Teaching load (D31)
            ['dean', 'dean/teaching-load?term=3', 'teaching-load?tab=college&term=3'],
            ['dean', 'dean/teaching-load/{teacher}?term=3', 'teaching-load/{teacher}?tab=college&term=3'],
            // Links stored in notification rows before Phase 3 (a row keeps its link forever): the grade-override,
            // sign-off and follow-up triggers wrote these bare paths (or the same as a full address, which is the
            // same request: NotificationService::href).
            ['chairperson', 'chairperson/override-requests', 'approvals?tab=department'],
            ['dean', 'dean/approvals', 'approvals?tab=college'],
            ['dean', 'dean/signoff', 'signoff?tab=college'],
            ['instructor', 'instructor/follow-ups', 'follow-ups?tab=instructor'],
            ['dean', 'dean/follow-ups', 'follow-ups?tab=dean'],
            // The role dashboards (D22): every one is the one home.
            ['student', 'student/dashboard', '/'],
            ['student', 'student', '/'],
            ['instructor', 'instructor/dashboard', '/'],
            ['instructor', 'instructor', '/'],
            ['chairperson', 'chairperson/dashboard', '/'],
            ['chairperson', 'chairperson', '/'],
            ['dean', 'dean/dashboard', '/'],
            ['dean', 'dean', '/'],
            ['parent', 'parent/dashboard', '/'],
            ['parent', 'parent', '/'],
            ['institution', 'institution/dashboard', '/'],
            ['institution', 'institution', '/'],
        ];

        $named = [];

        foreach ($cases as [$role, $old, $new]) {
            $named["{$role}: {$old}"] = [$role, $old, $new];
        }

        return $named;
    }

    /** @dataProvider retired */
    public function testEveryRetiredRouteRedirects(string $role, string $old, string $new): void
    {
        $fill = fn (string $uri): string => strtr($uri, [
            '{child}' => (string) $this->child, '{program}' => (string) $this->program, '{teacher}' => (string) $this->teacherId,
            '{term}'  => (string) $this->term, '{offering}' => (string) $this->offering,
        ]);

        $this->loggedInAs($this->people[$role]);

        $response = $this->call('GET', $fill($old));

        // Where the target depends on who asks (not just on the URL), browsers must not cache it: 302.
        $perUser = ['chairperson/grades', 'parent/grades?term=3'];
        $this->assertSame(in_array($old, $perUser, true) ? 302 : 301, $response->response()->getStatusCode(), $old);
        $this->assertSame(site_url($fill($new)), $response->response()->getHeaderLine('Location'), $old);

        $followed = $this->call('GET', substr($response->response()->getHeaderLine('Location'), strlen(site_url())));

        $this->assertSame(200, $followed->response()->getStatusCode(), "{$old} lands on a page");
    }

    /** A link stored as a full address (site_url form) is opened as is, and lands like the bare path. */
    public function testAStoredFullAddressLinkLandsOnTheNewPage(): void
    {
        $href = NotificationService::href(site_url('dean/signoff?term=3'));

        $this->assertSame(site_url('dean/signoff?term=3'), $href);

        $this->loggedInAs($this->people['dean']);

        $response = $this->call('GET', substr($href, strlen(site_url())));

        $this->assertSame(301, $response->response()->getStatusCode());
        $this->assertSame(site_url('signoff?tab=college&term=3'), $response->response()->getHeaderLine('Location'));
        $this->assertSame(200, $this->call('GET', 'signoff?tab=college&term=3')->response()->getStatusCode());
    }

    /** @return array<string, array{0: string, 1: string}> */
    public static function stillServed(): array
    {
        $cases = [
            ['student', 'student/api/calendar/events?from=2026-11-01&to=2026-11-30'],
            ['student', 'calendar/events?from=2026-11-01&to=2026-11-30'],
            ['parent', 'parent/children/{child}/api/calendar/events?from=2026-11-01&to=2026-11-30'],
            ['dean', 'dean/api/monitor-college/totals'],
            ['dean', 'dean/chairperson-review'],
            ['dean', 'dean/grades/download-college'],
            ['instructor', 'instructor/grades/download'],
            ['institution', 'institution/courses'],
            ['instructor', 'instructor/courses/{offering}/rt101/assessments'],
            ['student', 'student/courses/{offering}/rt101'],
            ['dean', 'dean/approvals/999999/approve:POST'],
            ['dean', 'dean/signoff/999999/reopen:POST'],
            ['instructor', 'instructor/follow-ups/999999/reply:POST'],
            ['chairperson', 'chairperson/override-requests/999999/endorse:POST'],
            ['dean', 'dean/announcements/999999/end:POST'],
            // The system administrator keeps the Administration home (R34).
            ['admin', 'admin/dashboard'],
        ];

        $named = [];

        foreach ($cases as [$role, $uri]) {
            $named["{$role}: {$uri}"] = [$role, $uri];
        }

        return $named;
    }

    /** @dataProvider stillServed */
    public function testRoutesThatWereNotRetiredAreNotRedirected(string $role, string $uri): void
    {
        $this->loggedInAs($this->people[$role]);

        $verb = str_ends_with($uri, ':POST') ? 'POST' : 'GET';
        $uri  = strtr((string) preg_replace('/:POST$/', '', $uri), ['{child}' => (string) $this->child, '{offering}' => (string) $this->offering]);

        $status = $this->call($verb, $uri)->response()->getStatusCode();

        $this->assertNotSame(301, $status, $uri);
        $this->assertNotSame(404, $status, $uri);
    }

    /** @return array<string, array{0: string, 1: string}> */
    public static function refused(): array
    {
        return [
            'student, dean approvals'         => ['student', 'dean/approvals'],
            'student, instructor grades'      => ['student', 'instructor/grades'],
            'instructor, chairperson courses' => ['instructor', 'chairperson/courses'],
            'student, dean monitor'           => ['student', 'dean/monitor-college'],
            'instructor, institution signoff' => ['instructor', 'institution/signoff'],
            'dean, parent grades'             => ['dean', 'parent/grades'],
            'student, dean dashboard'         => ['student', 'dean/dashboard'],
            'instructor, institution home'    => ['instructor', 'institution/dashboard'],
        ];
    }

    /** @dataProvider refused */
    public function testAnOldPageStillRefusesWhoMayNotOpenIt(string $role, string $uri): void
    {
        $this->loggedInAs($this->people[$role]);

        $response = $this->call('GET', $uri)->response();

        $this->assertNotSame(301, $response->getStatusCode(), $uri);
        $this->assertNotSame(200, $response->getStatusCode(), $uri);
    }
}
