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
        'profile-card'     => '//*[@data-home-profile]',
        'my-sections'      => 'My Sections',
        'announcements'    => 'Announcements',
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
            'instructor' => ["You're not teaching a section this term"],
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
}
