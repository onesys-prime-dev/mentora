<?php

declare(strict_types=1);

use CodeIgniter\Test\CIUnitTestCase;

/**
 * components/error-state: what failed, plus a "Try again" link.
 *
 * @internal
 */
final class ErrorStateTest extends CIUnitTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // The shared renderer keeps data saved by earlier tests' pages (e.g. 'active'); start from none, as a request does.
        \CodeIgniter\Config\Services::resetSingle('renderer');
    }

    private function render(array $data = []): string
    {
        return view('components/error-state', $data + ['title' => 'Could not load', 'text' => 'Nothing was lost.', 'retryUrl' => '/x?a=1&b=2'], ['saveData' => false]);
    }

    public function testAnnouncesTheFailureWithTitleAndText(): void
    {
        $html = $this->render();
        $this->assertStringContainsString('role="alert"', $html);
        $this->assertStringContainsString('Could not load', $html);
        $this->assertStringContainsString('Nothing was lost.', $html);
        $this->assertStringContainsString('aria-hidden="true"', $html);
    }

    public function testRetryIsALinkWithAFocusRing(): void
    {
        $html = $this->render();
        $this->assertMatchesRegularExpression('#<a [^>]*href="/x\?a=1&amp;b=2"[^>]*>\s*Try again#', $html);
        $this->assertStringContainsString('focus-visible:ring-2', $html);
    }

    public function testEscapesTitleAndText(): void
    {
        $html = $this->render(['title' => '<script>x</script>', 'text' => '<b>y</b>']);
        $this->assertStringNotContainsString('<script>x', $html);
        $this->assertStringNotContainsString('<b>y', $html);
    }
}
