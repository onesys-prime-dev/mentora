<?php

declare(strict_types=1);

use CodeIgniter\Shield\Entities\User;
use Tests\Support\DeanFactory;
use Tests\Support\RouteTestCase;

/**
 * The dean's part of the one home (D22). Below lg the home is split into phone tabs "Needs you" + "Dean"
 * (components/phone-tabs); every dean widget sits in the Dean panel. A widget that cannot be worked out shows an
 * error in its own card; the rest of the section stays.
 *
 * @internal
 */
final class DeanDashboardTabsTest extends RouteTestCase
{
    /** Each widget, found by the comment its partial opens with. */
    private const WIDGETS = [
        'needs-attention'      => 'needs attention (dean)',
        'college-snapshot'     => 'college snapshot (dean)',
        'chairperson-activity' => 'chairperson activity (dean)',
        'announcements'        => 'college announcements (dean)',
    ];

    private function xpath(string $html): DOMXPath
    {
        $doc = new DOMDocument();
        libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="utf-8"?>' . $html);

        return new DOMXPath($doc);
    }

    private function home(User $dean): DOMXPath
    {
        $this->loggedInAs($dean);

        $result = $this->get('/');
        $result->assertStatus(200);

        return $this->xpath((string) $result->response()->getBody());
    }

    public function testTheDeansHomeIsNeedsYouAndTheDeanTab(): void
    {
        $home = DeanFactory::college('DT');
        $x    = $this->home(DeanFactory::dean($home['institution'], $home['college']));

        $tabs = iterator_to_array($x->query('//*[@data-phone-tabs]//button[@role="tab"]'));
        $this->assertSame(['needs', 'dean'], array_map(static fn ($t) => $t->getAttribute('data-phone-tab'), $tabs));
        $this->assertSame(['Needs you', 'Dean'], array_map(static fn ($t) => trim(explode('(', $t->textContent)[0]), $tabs));
        $this->assertSame('true', $tabs[0]->getAttribute('aria-selected'));
        // Nothing waits in an empty college, so no tab carries a dot.
        $this->assertSame(0, $x->query('//*[@data-phone-tab-dot]')->length);

        foreach (self::WIDGETS as $slug => $comment) {
            $marker = '//comment()[normalize-space()="' . $comment . '"]';
            $this->assertSame(1, $x->query('//*[@data-phone-panel="dean"]' . $marker)->length, "{$slug} sits in the Dean panel");
            $this->assertSame(1, $x->query('//main' . $marker)->length, "{$slug} is printed once");
        }

        // Only "Needs you" starts active (app.css hides the rest below lg).
        $this->assertSame(1, $x->query('//*[@data-phone-panel="needs"][@data-phone-active]')->length);
        $this->assertSame(0, $x->query('//*[@data-phone-panel][not(@data-phone-panel="needs")][@data-phone-active]')->length);
    }

    public function testAWidgetThatCannotBeWorkedOutShowsAnErrorWithTryAgainAndTheRestStays(): void
    {
        $home = DeanFactory::college('DE');
        $dean = DeanFactory::dean($home['institution'], $home['college']);
        $this->loggedInAs($dean);

        $x = $this->xpath(view('pages/home/partials/section', [
            'user'     => $dean,
            'role'     => 'dean',
            'label'    => 'Dean',
            'widgets'  => [
                ['partial' => 'pages/dashboard/partials/dean/college-snapshot', 'data' => null],
                ['partial' => 'pages/dashboard/partials/dean/needs-attention', 'data' => ['items' => []]],
            ],
            'readOnly' => false,
        ], ['saveData' => false]));

        $this->assertSame(1, $x->query('//*[@data-phone-panel="dean"]//*[@data-widget-error]//*[@role="alert"]')->length);
        $this->assertSame(1, $x->query('//comment()[normalize-space()="needs attention (dean)"]')->length, 'the other card is still there');
        $this->assertStringContainsString('pointer-coarse:min-h-11', $x->query('//*[@data-widget-error]//a')->item(0)->getAttribute('class'), 'Try again is 44px on touch');
    }
}
