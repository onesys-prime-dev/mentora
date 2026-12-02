<?php

declare(strict_types=1);

use CodeIgniter\Test\CIUnitTestCase;

/**
 * The home's cards draw their item separators and hovers as the student and instructor cards do (black/5, white/40):
 * the chairperson's and dean's near-white hex lines vanished on the light glass (H10).
 *
 * @internal
 */
final class DashboardSeparatorsTest extends CIUnitTestCase
{
    public function testNoNearWhiteSeparatorsOrHoversInTheHomesCards(): void
    {
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(APPPATH . 'Views/pages/dashboard/partials', FilesystemIterator::SKIP_DOTS));
        $found = [];

        foreach ($files as $file) {
            if (preg_match_all('/(?:border|divide|hover:bg)-\[#(?:F6F7FA|F1F3F8|F8FAFF)\]/i', file_get_contents((string) $file), $m) > 0) {
                $found[] = basename((string) $file) . ': ' . implode(', ', array_unique($m[0]));
            }
        }

        $this->assertSame([], $found);
    }
}
