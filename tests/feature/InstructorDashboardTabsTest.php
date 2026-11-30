<?php

declare(strict_types=1);

use CodeIgniter\Shield\Entities\User;
use Tests\Support\CourseFactory;
use Tests\Support\DeanFactory;
use Tests\Support\GradeFactory;
use Tests\Support\RouteTestCase;

/**
 * The instructor's part of the one home (D22). Below lg the home is split into phone tabs "Needs you" + "Instructor"
 * (components/phone-tabs); every instructor widget sits in the Instructor panel. The chairperson's tab is in
 * ChairpersonDashboardTabsTest.
 *
 * @internal
 */
final class InstructorDashboardTabsTest extends RouteTestCase
{
    /** Each widget, found by what it always prints (card headings are the text-xl spans). */
    private const HEADING = '//span[contains(concat(" ",@class," ")," text-xl ")][normalize-space()="%s"]';

    private const WIDGETS = [
        'grading-queue'    => 'Grading Queue',
        'at-risk-students' => 'Needs Your Attention',
        'profile-card'     => '//*[@data-home-profile]',
        'teaching-load'    => 'Teaching Load',
        'class-progress'   => 'Class Progress',
        'content-status'   => 'Unpublished',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        GradeFactory::systemDefault();
    }

    private function xpath(string $html): DOMXPath
    {
        $doc = new DOMDocument();
        libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="utf-8"?>' . $html);

        return new DOMXPath($doc);
    }

    private function dashboard(User $as, string $path = '/'): DOMXPath
    {
        $this->loggedInAs($as);

        $result = $this->get($path);
        $result->assertStatus(200);

        return $this->xpath($result->response()->getBody());
    }

    private function assertTabs(DOMXPath $x): void
    {
        $tabs = $x->query('//*[@data-phone-tabs]//button[@role="tab"]');
        $this->assertSame(['needs', 'instructor'], array_map(static fn ($t) => $t->getAttribute('data-phone-tab'), iterator_to_array($tabs)));
        $this->assertSame(['Needs you', 'Instructor'], array_map(static fn ($t) => trim(explode('(', $t->textContent)[0]), iterator_to_array($tabs)));
        $this->assertSame('true', $tabs->item(0)->getAttribute('aria-selected'));
        $this->assertSame(0, $x->query('//button[@data-phone-tab="instructor"]//*[@data-phone-tab-dot]')->length);
    }

    private function assertEveryWidgetInItsPanel(DOMXPath $x): void
    {
        foreach (self::WIDGETS as $slug => $marker) {
            $marker = str_starts_with($marker, '/') ? $marker : sprintf(self::HEADING, $marker);
            $this->assertSame(1, $x->query('//*[@data-phone-panel="instructor"]' . $marker)->length, "{$slug} sits in the Instructor panel");
            $this->assertSame(1, $x->query('//main' . $marker)->length, "{$slug} is printed once");
        }

        // Only "Needs you" starts active (app.css hides the rest below lg).
        $this->assertSame(1, $x->query('//*[@data-phone-panel="needs"][@data-phone-active]')->length);
        $this->assertSame(0, $x->query('//*[@data-phone-panel][not(@data-phone-panel="needs")][@data-phone-active]')->length);
    }

    public function testTheInstructorsHomeIsNeedsYouAndTheInstructorTab(): void
    {
        $teacher  = CourseFactory::user('instructor');
        $offering = CourseFactory::offering();
        CourseFactory::assignInstructor($offering, $teacher);
        CourseFactory::enroll($offering, CourseFactory::user('student'));

        $x = $this->dashboard($teacher);

        $this->assertTabs($x);
        $this->assertEveryWidgetInItsPanel($x);
    }

    public function testAnInstructorWithNothingToGradeGetsNoDotAndEachEmptyState(): void
    {
        $x = $this->dashboard(CourseFactory::user('instructor'));

        $this->assertTabs($x);
        $this->assertSame(0, $x->query('//button[@data-phone-tab="needs"]//*[@data-phone-tab-dot]')->length);
        $this->assertEveryWidgetInItsPanel($x);

        $copy = [
            'needs'      => ["You're all caught up"],
            'instructor' => ['Nothing to grade', "Everyone's on track", 'Nothing to measure yet', "Everything's published"],
        ];

        foreach ($copy as $tab => $lines) {
            foreach ($lines as $line) {
                $this->assertSame(1, $x->query('//*[@data-phone-panel="' . $tab . '"]//span[normalize-space()="' . $line . '"]')->length, "\"{$line}\" in {$tab}");
            }
        }

        // With no dean posts the college strip prints nothing and takes no room.
        $this->assertSame(0, $x->query('//*[@data-college-strip]')->length);
    }

    public function testTheChairpersonsHomeHasItsOwnTabNotTheInstructors(): void
    {
        $home  = DeanFactory::college('A');
        $chair = DeanFactory::chair(DeanFactory::department($home['college'], 'A'), 'Maria');

        $x = $this->dashboard($chair);

        // Its tab is in ChairpersonDashboardTabsTest.
        $this->assertSame(0, $x->query('//*[@data-phone-tab="instructor"]')->length);
        $this->assertSame(0, $x->query('//*[@data-phone-panel="instructor"]')->length);
    }

    public function testTheGradingQueueAndAtRiskListsCapAtFiveBelowLgWithViewAll(): void
    {
        $teacher = CourseFactory::user('instructor');
        CourseFactory::assignInstructor(CourseFactory::offering(), $teacher);
        $this->loggedInAs($teacher);

        $queue = array_map(static fn ($i) => [
            'offering_id' => 1, 'slug' => 'c', 'assessment_id' => $i, 'course_code' => 'IT1', 'section_code' => 'A', 'title' => "Q{$i}",
            'type' => 'quiz', 'ungraded' => 2, 'submitted' => 4, 'waiting_days' => 1,
        ], range(1, 6));
        $students = array_map(static fn ($i) => [
            'offering_id' => 1, 'slug' => 'c', 'student_id' => $i, 'name' => "S{$i}", 'reason' => 'behind',
            'section' => 'A', 'last_active' => 'today', 'progress' => 10,
        ], range(1, 6));

        $cases = [
            ['grading-queue', ['queue' => $queue], 'data-queue-row', 'to-grade'],
            ['at-risk-students', ['students' => $students], 'data-at-risk-row', 'at-risk'],
        ];

        foreach ($cases as [$partial, $data, $row, $tab]) {
            $x = $this->xpath(view('pages/dashboard/partials/' . $partial, ['user' => $teacher, 'data' => $data], ['saveData' => false]));

            $hidden = array_map(static fn ($el) => str_contains(' ' . $el->getAttribute('class') . ' ', ' max-lg:hidden '), iterator_to_array($x->query("//*[@{$row}]")));
            $this->assertSame([false, false, false, false, false, true], $hidden, $partial);

            $all = $x->query('//a[@data-view-all]');
            $this->assertSame(1, $all->length, $partial);
            $this->assertSame(site_url('grades?tab=my-sections&sub=' . $tab), $all->item(0)->getAttribute('href'));
            $this->assertStringContainsString('lg:hidden', $all->item(0)->getAttribute('class'));
        }
    }
}
