<?php

declare(strict_types=1);

use CodeIgniter\Test\CIUnitTestCase;

/**
 * Nothing but the role switcher itself, the resolver, Messages and the stored column may read the saved
 * "active role". Everything else asks where it is (ActingRole) or what the person holds (RolesHeld).
 * The allowlist shrinks in Phases 6 and 7.
 *
 * @internal
 */
final class NoActiveRoleOutsideCoreTest extends CIUnitTestCase
{
    private const PATTERN = '/active_role|ActiveRoleService|preferredRole\(|usableGroups\(/';

    /** Files (relative to the repo root, forward slashes) that may use the tokens anywhere. */
    private const FILES = [
        'app/Services/Auth/RolesHeld.php',
        'app/Services/Auth/ActingRole.php',
        'app/Services/Auth/ActiveRoleService.php',
        'app/Helpers/active_role_helper.php',
        'app/Config/Autoload.php',
        'app/Models/Users/UserProfileModel.php',
        'app/Database/Migrations/2026-10-09-000002_AddActiveRoleToUserProfiles.php',
        'app/Filters/MessagesFilter.php',
    ];

    /** Folders that may use the tokens anywhere (Messages). */
    private const FOLDERS = [
        'app/Services/Messaging/',
        'app/Controllers/Messaging/',
        'app/Views/pages/messages/',
        'resources/js/pages/messages/',
    ];

    public function testNoCodeOutsideTheCoreReadsTheActiveRole(): void
    {
        $root     = realpath(__DIR__ . '/../../..');
        $offences = [];

        foreach (['app', 'resources/js'] as $dir) {
            $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root . '/' . $dir, \FilesystemIterator::SKIP_DOTS));

            foreach ($files as $file) {
                $path = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));

                if (! preg_match('/\.(php|js|vue|ts)$/', $path) || $this->allowedFile($path)) {
                    continue;
                }

                $lines = file($file->getPathname(), FILE_IGNORE_NEW_LINES);

                foreach ($lines as $i => $line) {
                    if (preg_match(self::PATTERN, $line) && ! $this->allowedLine($path, $lines, $i)) {
                        $offences[] = $path . ':' . ($i + 1) . '  ' . trim($line);
                    }
                }
            }
        }

        $this->assertSame([], $offences, "These lines read the active role outside the allowlist:\n" . implode("\n", $offences));
    }

    private function allowedFile(string $path): bool
    {
        if (in_array($path, self::FILES, true)) {
            return true;
        }

        foreach (self::FOLDERS as $folder) {
            if (str_starts_with($path, $folder)) {
                return true;
            }
        }

        return false;
    }

    /** The two files that are allowed only in one place: the switchRole action, the header's switcher block. */
    private function allowedLine(string $path, array $lines, int $i): bool
    {
        if ($path === 'app/Controllers/Auth/RedirectController.php') {
            return trim($lines[$i]) === 'use App\Services\Auth\ActiveRoleService;' || $this->insideBlock($lines, $i, '/function switchRole\(/', '/^    }$/');
        }

        if ($path === 'app/Views/layouts/partials/header.php') {
            return $this->insideBlock($lines, $i, '/<\?php if \(\$canSwitchRole\): \?>/', '/<\?php endif; \?>/');
        }

        return false;
    }

    /** True when line $i lies between the nearest earlier $open line and the first $close line after it. */
    private function insideBlock(array $lines, int $i, string $open, string $close): bool
    {
        for ($start = $i; $start >= 0; $start--) {
            if (preg_match($close, $lines[$start]) && $start < $i && ! preg_match($open, $lines[$start])) {
                return false;
            }

            if (preg_match($open, $lines[$start])) {
                for ($end = $start + 1; $end < $i; $end++) {
                    if (preg_match($close, $lines[$end])) {
                        return false;
                    }
                }

                return true;
            }
        }

        return false;
    }
}
