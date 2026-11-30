<?php

declare(strict_types=1);

use CodeIgniter\Shield\Entities\User;
use Tests\Support\CourseFactory;
use Tests\Support\DeanFactory;
use Tests\Support\GradeFactory;
use Tests\Support\RouteTestCase;

/**
 * The chairperson's part of the one home (D22). Below lg the home is split into phone tabs "Needs you" + one per
 * role (components/phone-tabs); every chairperson widget sits in the Chairperson panel.
 *
 * @internal
 */
final class ChairpersonDashboardTabsTest extends RouteTestCase
{
    /** Each widget, found by the comment its partial opens with. */
    private const WIDGETS = [
        'needs-attention'     => 'needs attention (chairperson)',
        'program-snapshot'    => 'program snapshot (chairperson)',
        'instructor-workload' => 'instructor workload (chairperson)',
        'announcements'       => 'announcements (chairperson)',
        'audit-highlights'    => 'audit highlights (chairperson)',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        GradeFactory::systemDefault();
    }

    private function dashboard(User $as, string $path = '/', ?string $role = null): DOMXPath
    {
        $this->loggedInAs($as);
        if ($role !== null) {
            $this->withSession(['active_role' => $role]);
        }

        $result = $this->get($path);
        $result->assertStatus(200);

        $doc = new DOMDocument();
        libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="utf-8"?>' . $result->response()->getBody());

        return new DOMXPath($doc);
    }

    private function chair(): User
    {
        $home = DeanFactory::college('A');

        return DeanFactory::chair(DeanFactory::department($home['college'], 'A'), 'Maria');
    }

    /** @param list<string> $keys */
    private function assertTabs(DOMXPath $x, array $keys, array $labels): void
    {
        $tabs = $x->query('//*[@data-phone-tabs]//button[@role="tab"]');
        $this->assertSame($keys, array_map(static fn ($t) => $t->getAttribute('data-phone-tab'), iterator_to_array($tabs)));
        $this->assertSame($labels, array_map(static fn ($t) => trim(explode('(', $t->textContent)[0]), iterator_to_array($tabs)));
        $this->assertSame('true', $tabs->item(0)->getAttribute('aria-selected'));
    }

    public function testTheChairpersonsHomeIsNeedsYouAndTheChairpersonTab(): void
    {
        $x = $this->dashboard($this->chair());

        $this->assertTabs($x, ['needs', 'chairperson'], ['Needs you', 'Chairperson']);
        // Nothing waits in an empty program, so no tab carries a dot.
        $this->assertSame(0, $x->query('//*[@data-phone-tab-dot]')->length);

        foreach (self::WIDGETS as $slug => $comment) {
            $marker = '//comment()[normalize-space()="' . $comment . '"]';
            $this->assertSame(1, $x->query('//*[@data-phone-panel="chairperson"]' . $marker)->length, "{$slug} sits in the Chairperson panel");
            $this->assertSame(1, $x->query('//main' . $marker)->length, "{$slug} is printed once");
        }
        $this->assertSame(1, $x->query('//*[@data-phone-panel="chairperson"]//*[@data-home-profile]')->length);

        // Only "Needs you" starts active (app.css hides the rest below lg).
        $this->assertSame(1, $x->query('//*[@data-phone-panel="needs"][@data-phone-active]')->length);
        $this->assertSame(0, $x->query('//*[@data-phone-panel][not(@data-phone-panel="needs")][@data-phone-active]')->length);

        // No dean posts: the strip prints nothing and takes no room.
        $this->assertSame(0, $x->query('//*[@data-college-strip]')->length);
    }

    public function testAQuietCourseIsListedInTheChairpersonsNeedsAttention(): void
    {
        // A section in the chair's department with no activity at all is a quiet course: one Needs Attention item.
        $offering   = CourseFactory::offering();
        $department = (int) db_connect()->table('course_offerings co')->select('programs.department_id')
            ->join('courses', 'courses.id = co.course_id')->join('programs', 'programs.id = courses.program_id')
            ->where('co.id', $offering)->get()->getRow('department_id');

        $x = $this->dashboard(DeanFactory::chair($department));

        $this->assertSame(1, $x->query('//*[@data-phone-panel="chairperson"]//span[normalize-space()="1 item"]')->length);
        $this->assertSame(0, $x->query('//button[@data-phone-tab="chairperson"]//*[@data-phone-tab-dot]')->length, 'the dot is for Needs you only');
    }

    public function testAChairpersonWhoTeachesGetsBothTabsWhateverTheSavedRole(): void
    {
        $chair = $this->chair();
        $chair->addGroup('instructor');

        $this->assertTabs($this->dashboard($chair, '/', 'chairperson'), ['needs', 'chairperson', 'instructor'], ['Needs you', 'Chairperson', 'Instructor']);
        $this->assertTabs($this->dashboard($chair, '/', 'instructor'), ['needs', 'chairperson', 'instructor'], ['Needs you', 'Chairperson', 'Instructor']);
    }
}
