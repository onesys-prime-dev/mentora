<?php

use CodeIgniter\Test\CIUnitTestCase;

/**
 * The Needs you card's look (Phase 10, design A): each group says how many it holds, and an item's due time says how
 * urgent it is in words (Overdue, Today/Tomorrow, a weekday), with a tone to match.
 *
 * @internal
 */
final class NeedsYouCardTest extends CIUnitTestCase
{
    /** @param array<string, mixed> $over */
    private function item(int $tier, array $over = []): array
    {
        return $over + ['tier' => $tier, 'role' => 'instructor', 'label' => 'Instructor', 'title' => 'Thing ' . $tier, 'meta' => '', 'url' => 'https://example.test/x', 'due' => null, 'since' => null, 'tool' => 'calendar', 'count' => 0];
    }

    /** @param list<array<string, mixed>> $items */
    private function render(array $items): DOMXPath
    {
        helper(['url', 'icon']);
        $html = view('pages/home/partials/needs-you', ['needs' => ['items' => $items, 'total' => count($items)], 'full' => false, 'chips' => false], ['saveData' => false]);
        $doc  = new DOMDocument();
        @$doc->loadHTML('<?xml encoding="utf-8"?>' . $html);

        return new DOMXPath($doc);
    }

    private function text(DOMXPath $x, string $query): string
    {
        $node = $x->query($query)->item(0);

        return $node === null ? '' : trim(preg_replace('/\s+/', ' ', $node->textContent));
    }

    public function testEachGroupSaysHowManyItHolds(): void
    {
        $x = $this->render([$this->item(1), $this->item(1, ['title' => 'Other']), $this->item(3)]);

        $this->assertSame('2', $this->text($x, '//*[@data-needs-tier="1"]//*[@data-needs-tier-count]'));
        $this->assertSame('1', $this->text($x, '//*[@data-needs-tier="3"]//*[@data-needs-tier-count]'));
        $this->assertStringContainsString('Waiting on you', $this->text($x, '//*[@data-needs-tier="1"]'));
    }

    public function testTheDueTimeSaysHowUrgentItIs(): void
    {
        $x = $this->render([
            $this->item(2, ['title' => 'Late', 'due' => date('Y-m-d H:i:s', strtotime('-1 day'))]),
            $this->item(2, ['title' => 'Soon', 'due' => date('Y-m-d H:i:s', strtotime('+3 hours'))]),
            $this->item(2, ['title' => 'Later', 'due' => date('Y-m-d H:i:s', strtotime('+4 days'))]),
        ]);

        $pill = fn (string $title): string => $this->text($x, '//a[@data-needs-item][contains(., "' . $title . '")]//*[@data-needs-due]');
        $urgency = fn (string $title): string => $x->query('//a[@data-needs-item][contains(., "' . $title . '")]')->item(0)->getAttribute('data-needs-urgency');

        $this->assertSame(['overdue', 'soon', 'later'], [$urgency('Late'), $urgency('Soon'), $urgency('Later')]);
        $this->assertStringStartsWith('Overdue · ', $pill('Late'));
        $this->assertMatchesRegularExpression('/^(Today|Tomorrow) \d{1,2}:\d{2} (AM|PM)$/', $pill('Soon'));
        $this->assertSame(date('D g:i A', strtotime('+4 days')), $pill('Later'));
    }

    public function testSomethingWaitingOnYouSaysForHowLong(): void
    {
        $x = $this->render([$this->item(1, ['since' => date('Y-m-d H:i:s', strtotime('-3 days -1 hour'))])]);

        $this->assertSame('Waiting 3 days', $this->text($x, '//*[@data-needs-waiting]'));
    }

    public function testTomorrowSaysTomorrowAtAnyHour(): void
    {
        // Review M-3: tomorrow at 23:59 is more than a day away most of today, and still reads "Tomorrow".
        $x = $this->render([$this->item(2, ['due' => date('Y-m-d', strtotime('+1 day')) . ' 23:59:00'])]);

        $this->assertSame('Tomorrow 11:59 PM', $this->text($x, '//*[@data-needs-due]'));
    }

    public function testWorkHandedInYesterdayIsNotNewToday(): void
    {
        // Review M-4: under 24 hours ago, but on another day.
        $x = $this->render([$this->item(1, ['since' => date('Y-m-d', strtotime('-1 day')) . ' 23:59:00'])]);

        $this->assertSame('Waiting 1 day', $this->text($x, '//*[@data-needs-waiting]'));
    }

    public function testSomethingWithADueDateShowsTheDateNotTheWait(): void
    {
        $x = $this->render([$this->item(1, ['since' => date('Y-m-d H:i:s', strtotime('-3 days')), 'due' => date('Y-m-d H:i:s', strtotime('+2 days'))])]);

        $this->assertSame(0, $x->query('//*[@data-needs-waiting]')->length);
        $this->assertSame(1, $x->query('//*[@data-needs-due]')->length);
    }

    public function testAnItemWithNoDueTimeHasNoUrgency(): void
    {
        $x = $this->render([$this->item(3)]);

        $this->assertSame('', $x->query('//a[@data-needs-item]')->item(0)->getAttribute('data-needs-urgency'));
        $this->assertSame(0, $x->query('//*[@data-needs-due]')->length);
    }
}
