<?php

declare(strict_types=1);

use CodeIgniter\Config\Services;
use CodeIgniter\Shield\Entities\User;
use Tests\Support\DeanFactory;
use Tests\Support\PeopleFactory;
use Tests\Support\RouteTestCase;

/**
 * The dean's Chairperson review page: what chairpersons changed in the college's courses, its tabs and
 * filters, the "reviewed" marks, that the course opens read-only from a row, and that nothing of another
 * college, role or read-only institution gets through.
 *
 * @internal
 */
final class ChairpersonReviewPageTest extends RouteTestCase
{
    private int $institution;
    private int $college;
    private int $offering;
    private User $dean;
    private User $chair;

    protected function setUp(): void
    {
        parent::setUp();

        $home              = DeanFactory::college('R');
        $this->institution = $home['institution'];
        $this->college  = $home['college'];
        $department               = DeanFactory::department($this->college, 'A');
        $this->offering    = DeanFactory::offering(DeanFactory::program($department, 'A'), DeanFactory::term($this->institution), 'IT101', 'A', 'active', 'Intro to Computing');
        $this->dean        = DeanFactory::dean($this->institution, $this->college);
        $this->chair       = DeanFactory::chair($department, 'Ana');
    }

    private function action(int $offering, string $at = '2026-10-10 09:00:00'): int
    {
        Services::resetSingle('auditLogger');

        $id = service('auditLogger')->log('course.chairperson_action', $this->chair, [
            'target_type' => 'course_offering', 'target_id' => $offering, 'acting_role' => 'chairperson',
            'new'         => ['method' => 'POST', 'path' => "/chairperson/api/courses/{$offering}/announcements"],
        ]);

        db_connect()->table('audit_logs')->where('id', $id)->update(['created_at' => $at]);

        return $id;
    }

    private function page(string $query = '', ?User $as = null): string
    {
        $this->loggedInAs($as ?? $this->dean);
        $response = $this->call('get', 'dean/chairperson-review' . $query)->response();

        $this->assertSame(200, $response->getStatusCode());

        return html_entity_decode($response->getBody());
    }

    /** @param array<string, mixed> $data */
    private function send(array $data, ?User $as = null): \CodeIgniter\Test\TestResponse
    {
        $this->loggedInAs($as ?? $this->dean);

        return $this->withHeaders(['Accept' => 'application/json'])->call('post', 'dean/chairperson-review/reviewed', $data);
    }

    public function testTheDeanSeesWhatTheChairpersonChangedAndCanOpenTheCourse(): void
    {
        $this->action($this->offering);

        $body = $this->page();

        $this->assertStringContainsString('Created an announcement', $body);
        $this->assertStringContainsString('IT101 A', $body);
        $this->assertStringContainsString('Department A', $body);
        $this->assertStringContainsString('ana.chair', $body);
        $this->assertStringContainsString('dean/courses/' . $this->offering . '/intro-to-computing', $body);
        $this->assertStringContainsString('data-mark-reviewed', $body);
        $this->assertStringContainsString('To review', $body);
    }

    public function testTheChairpersonColumnShowsTheActorsAvatarFromOneLookup(): void
    {
        $lookups = function (): int {
            $n = 0;
            $l = static function (\CodeIgniter\Database\Query $q) use (&$n): void {
                $n += str_contains($q->getQuery(), 'preferred_first_name') ? 1 : 0;
            };
            \CodeIgniter\Events\Events::on('DBQuery', $l);
            $this->page();
            \CodeIgniter\Events\Events::removeListener('DBQuery', $l);

            return $n;
        };

        $this->action($this->offering);
        $this->page(); // the header's own profile is cached after the first request
        $few = $lookups();
        foreach (range(1, 4) as $day) {
            $this->action($this->offering, "2026-10-1{$day} 09:00:00");
        }

        $body = $this->page();

        $this->assertStringContainsString('data-person-avatar="' . $this->chair->id . '"', $body);
        $this->assertStringContainsString("Open Ana Chair's profile", $body);
        $this->assertSame($few, $lookups(), 'avatars are looked up once for the page, not per row');
    }

    public function testItSaysSoWhenNothingNeedsReviewAndWhenFiltersFindNothing(): void
    {
        $this->assertStringContainsString('Nothing to review', $this->page());

        $this->action($this->offering);

        $this->assertStringContainsString('No changes match these filters', $this->page('?from=2030-01-01'));
        $this->assertStringContainsString('Nothing reviewed yet', $this->page('?view=reviewed'));
    }

    public function testMarkingReviewedMovesAnEntryToTheReviewedTab(): void
    {
        $id = $this->action($this->offering);

        $response = $this->send(['id' => $id])->response();

        $this->assertSame(200, $response->getStatusCode());
        $this->assertStringContainsString('Marked as reviewed', $response->getBody());
        $this->assertStringContainsString('Nothing to review', $this->page());
        $this->assertStringContainsString('Created an announcement', $this->page('?view=reviewed'));
        $this->assertStringNotContainsString('data-mark-reviewed', $this->page('?view=reviewed'));
    }

    public function testTheWholePageCanBeMarkedAtOnce(): void
    {
        $a = $this->action($this->offering, '2026-10-10 09:00:00');
        $b = $this->action($this->offering, '2026-10-11 09:00:00');

        $this->assertStringContainsString('Mark these 2 reviewed', $this->page());

        $response = $this->send(['ids' => [$a, $b]])->response();

        $this->assertSame(200, $response->getStatusCode());
        $this->assertStringContainsString('2 marked as reviewed', $response->getBody());
    }

    public function testAnotherCollegesEntryCannotBeMarkedAndIsNeverListed(): void
    {
        $elsewhere = DeanFactory::college('X', $this->institution);
        $foreign   = DeanFactory::offering(DeanFactory::program(DeanFactory::department($elsewhere['college'], 'X'), 'X'), DeanFactory::term($this->institution, 'Other'), 'LAW900', 'A', 'active', 'Foreign Law');
        $id        = $this->action($foreign);

        $this->assertStringNotContainsString('LAW900', $this->page());
        $this->assertSame(422, $this->send(['id' => $id])->response()->getStatusCode());
        $this->assertSame(0, db_connect()->table('chairperson_action_reviews')->countAllResults());
    }

    public function testMarkingWithoutChoosingAnythingSaysSo(): void
    {
        $response = $this->send([])->response();

        $this->assertSame(422, $response->getStatusCode());
        $this->assertStringContainsString('Choose what you have reviewed', $response->getBody());
    }

    public function testNobodyButADeanReachesIt(): void
    {
        $id = $this->action($this->offering);

        foreach ([$this->chair, PeopleFactory::person('student', 'Sam', 'Student', null, $this->institution)] as $user) {
            $this->loggedInAs($user);
            $this->assertNotSame(200, $this->call('get', 'dean/chairperson-review')->response()->getStatusCode());
            $this->assertNotSame(200, $this->send(['id' => $id], $user)->response()->getStatusCode());
        }

        $this->assertSame(0, db_connect()->table('chairperson_action_reviews')->countAllResults());
    }

    public function testADeanWithoutACollegeSeesTheExplanation(): void
    {
        $this->assertStringContainsString('not assigned to a college yet', $this->page('', PeopleFactory::person('dean', 'No', 'College', null, $this->institution)));
    }

    public function testAReadOnlyInstitutionLetsTheDeanLookButNotMark(): void
    {
        $id = $this->action($this->offering);
        db_connect()->table('institutions')->where('id', $this->institution)->update(['status' => 'read_only']);

        $this->assertStringContainsString('Created an announcement', $this->page());
        $this->assertSame(403, $this->send(['id' => $id])->response()->getStatusCode());
        $this->assertSame(0, db_connect()->table('chairperson_action_reviews')->countAllResults());
    }

    public function testThePageHasOneHeadingAndNoRawHexColours(): void
    {
        $this->assertDoesNotMatchRegularExpression('/(?:text|bg|border)-\[#/', file_get_contents(APPPATH . 'Views/pages/dean/chairperson-review.php'));

        $this->action($this->offering);

        $this->assertSame(1, substr_count($this->page(), '<h1'));
    }

    public function testALoadFailureRendersTheErrorState(): void
    {
        $this->loggedInAs($this->dean);
        $level = ob_get_level();
        $html  = view('pages/dean/chairperson-review', [
            'title' => 'Chairperson review', 'page' => 'chairperson-review', 'previousPage' => 'dashboard', 'user' => $this->dean,
            'filters' => \App\Services\Courses\ChairpersonReviewFilters::fromInput([]), 'entries' => [], 'actorAvatars' => [], 'total' => 0,
            'counts' => ['unreviewed' => 0, 'reviewed' => 0], 'pageNumber' => 1, 'pages' => 1, 'chairpersons' => [], 'departments' => [], 'loadError' => true,
        ]);

        while (ob_get_level() > $level) {
            ob_end_clean();
        }

        $this->assertStringContainsString('role="alert"', $html);
        $this->assertStringContainsString('We could not load the changes', $html);
        $this->assertStringContainsString('data-load-error', $html, 'the same hook as the other load errors');
        $this->assertStringContainsString('Try again', $html);
        $this->assertStringContainsString('<h1', $html);
    }

    public function testTheAppsMenuHasTheTile(): void
    {
        $this->loggedInAs($this->dean);

        $this->assertStringContainsString('dean/chairperson-review', html_entity_decode($this->call('get', '/')->response()->getBody()));
    }
}
