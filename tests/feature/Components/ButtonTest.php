<?php

declare(strict_types=1);

use CodeIgniter\Test\CIUnitTestCase;

/**
 * components/button: an <a> with an href, else a <button>; always a visible focus ring.
 *
 * @internal
 */
final class ButtonTest extends CIUnitTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // The shared renderer keeps data saved by earlier tests' pages (e.g. 'active'); start from none, as a request does.
        \CodeIgniter\Config\Services::resetSingle('renderer');
    }

    private function render(array $data): string
    {
        return view('components/button', $data, ['saveData' => false]);
    }

    public function testRendersAButtonByDefault(): void
    {
        $html = $this->render(['label' => 'Save']);
        $this->assertStringContainsString('<button type="button"', $html);
        $this->assertStringNotContainsString('<a ', $html);
        $this->assertStringContainsString('Save', $html);
        $this->assertStringContainsString('focus-visible:ring-2', $html);
    }

    public function testSubmitType(): void
    {
        $this->assertStringContainsString('type="submit"', $this->render(['label' => 'Go', 'type' => 'submit']));
    }

    public function testRendersALinkWithAnHref(): void
    {
        $html = $this->render(['label' => 'Open', 'href' => '/a?b=1&c=2']);
        $this->assertStringContainsString('<a ', $html);
        $this->assertStringContainsString('href="/a?b=1&amp;c=2"', $html);
        $this->assertStringNotContainsString('<button', $html);
        $this->assertStringContainsString('focus-visible:ring-2', $html);
    }

    public function testVariantsAndSizesDiffer(): void
    {
        $this->assertStringContainsString('bg-brand ', $this->render(['label' => 'a']));
        $this->assertStringContainsString('border-brand', $this->render(['label' => 'a', 'variant' => 'outline']));
        $this->assertStringContainsString('px-3', $this->render(['label' => 'a', 'size' => 'sm']));
    }

    public function testEscapesLabelAndAttrs(): void
    {
        $html = $this->render(['label' => '<i>x</i>', 'attrs' => ['data-x' => '"><script>', 'disabled' => true]]);
        $this->assertStringNotContainsString('<i>x', $html);
        $this->assertStringNotContainsString('"><script>', $html);
        $this->assertStringContainsString('data-x=', $html);
        $this->assertMatchesRegularExpression('/\sdisabled[\s>]/', $html);
    }
}
