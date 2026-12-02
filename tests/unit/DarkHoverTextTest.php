<?php

declare(strict_types=1);

use CodeIgniter\Test\CIUnitTestCase;

/**
 * A grey hover on text (hover:text-gray-*) turns dark on the dark theme unless app.css maps it
 * (decision 9). Every one used in a view or script needs its dark rule.
 *
 * @internal
 */
final class DarkHoverTextTest extends CIUnitTestCase
{
    public function testEveryGreyTextHoverHasADarkRule(): void
    {
        $css   = file_get_contents(ROOTPATH . 'resources/css/app.css');
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(APPPATH . 'Views', FilesystemIterator::SKIP_DOTS));
        $paths = array_merge(iterator_to_array($files, false), iterator_to_array(new RecursiveIteratorIterator(new RecursiveDirectoryIterator(ROOTPATH . 'resources/js', FilesystemIterator::SKIP_DOTS)), false));
        $missing = [];

        foreach ($paths as $file) {
            preg_match_all('/hover:text-gray-(\d{3})\b/', file_get_contents((string) $file), $m);

            foreach (array_unique($m[1]) as $shade) {
                if (! str_contains($css, 'html[data-theme="dark"] .hover\:text-gray-' . $shade . ':hover')) {
                    $missing[] = basename((string) $file) . ': hover:text-gray-' . $shade;
                }
            }
        }

        $this->assertSame([], $missing, 'add a html[data-theme="dark"] rule in resources/css/app.css');
    }
}
