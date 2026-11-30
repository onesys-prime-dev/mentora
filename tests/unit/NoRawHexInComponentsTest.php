<?php

declare(strict_types=1);

use CodeIgniter\Test\CIUnitTestCase;

/**
 * Shared components colour with the tokens in resources/css/app.css (each has a dark value),
 * not raw-hex utility classes. The allowlist holds the few hex classes with no fitting token.
 *
 * @internal
 */
final class NoRawHexInComponentsTest extends CIUnitTestCase
{
    /** file => hex classes it may keep, and why. */
    private const ALLOWED = [
        // Solid red behind white text: bg-danger turns light pink in dark mode and loses contrast.
        'app-tile.php'    => ['bg-[#C33939]'],
        'confirm.php'     => ['bg-[#C33939]', 'hover:bg-[#A82E2E]'],
        // Solid green behind a white step number, same reason.
        'stepper.php'     => ['bg-[#2E7D4F]'],
        // Darker ink on a status tint; no token for the deeper shade.
        'alert.php'       => ['text-[#1F5A38]', 'text-[#6F4A00]', 'text-[#8E2424]'],
        // Card hairline; app.css gives this exact class its dark value.
        'metric-card.php' => ['border-[#A9A9A9]/50'],
    ];

    public function testComponentsUseColourTokensNotRawHex(): void
    {
        $offences = [];

        foreach (glob(APPPATH . 'Views/components/*.php') as $path) {
            $file  = basename($path);
            $found = [];
            preg_match_all('/[\w:\[\]&=.\/-]*-\[#[0-9A-Fa-f]{3,8}\](?:\/\d+)?/', file_get_contents($path), $m);

            foreach (array_unique($m[0]) as $class) {
                if (! in_array($class, self::ALLOWED[$file] ?? [], true)) {
                    $offences[] = $file . ': ' . $class;
                }
                $found[] = $class;
            }

            foreach (array_diff(self::ALLOWED[$file] ?? [], $found) as $stale) {
                $offences[] = $file . ': allowlisted ' . $stale . ' is gone; drop it from the allowlist';
            }
        }

        $this->assertSame([], $offences, "Raw-hex classes in app/Views/components (use a token from resources/css/app.css):\n" . implode("\n", $offences));
    }
}
