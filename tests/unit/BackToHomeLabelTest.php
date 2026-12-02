<?php

declare(strict_types=1);

use CodeIgniter\Test\CIUnitTestCase;

/**
 * A back link to the home (`/`) names it the way the home names itself: its title is "Home".
 *
 * @internal
 */
final class BackToHomeLabelTest extends CIUnitTestCase
{
    public function testEveryBackLinkToTheHomeSaysBackToHome(): void
    {
        $offences = [];
        $files    = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(APPPATH . 'Views', \FilesystemIterator::SKIP_DOTS));

        foreach ($files as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }
            // 'backUrl' => site_url('/') ... 'backLabel' => '<label>' within one array.
            preg_match_all("/'backUrl'\\s*=>\\s*site_url\\('\\/'\\)\\s*,\\s*'backLabel'\\s*=>\\s*'([^']*)'/", file_get_contents($file->getPathname()), $m);

            foreach ($m[1] as $label) {
                if ($label !== 'Back to home') {
                    $offences[] = basename(dirname($file->getPathname())) . '/' . $file->getFilename() . ': ' . $label;
                }
            }
        }

        $this->assertSame([], $offences, "Back links to / must say \"Back to home\":\n" . implode("\n", $offences));
    }
}
