<?php

declare(strict_types=1);

use CodeIgniter\Test\CIUnitTestCase;

/**
 * The role switcher is gone (Phase 6): nothing reads or writes the saved "active role" any more. Everything asks
 * where it is (ActingRole) or what the person holds (RolesHeld). The column itself was dropped in Phase 7; only the
 * migrations that add and drop it and the export command that saves its values first may still name it.
 *
 * @internal
 */
final class NoActiveRoleOutsideCoreTest extends CIUnitTestCase
{
    private const PATTERN = '/active_role|ActiveRoleService|preferredRole\(|usableGroups\(/';

    /** Files (relative to the repo root, forward slashes) that may use the tokens anywhere. */
    private const FILES = [
        // Must still build the column on a fresh database, so that the drop below has something to drop.
        'app/Database/Migrations/2026-10-09-000002_AddActiveRoleToUserProfiles.php',
        'app/Database/Migrations/2026-12-04-000006_DropActiveRoleFromUserProfiles.php',
        'app/Commands/ExportActiveRole.php',
    ];

    public function testNoCodeOutsideTheCoreReadsTheActiveRole(): void
    {
        $root     = realpath(__DIR__ . '/../../..');
        $offences = [];

        foreach (['app', 'resources/js'] as $dir) {
            $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root . '/' . $dir, \FilesystemIterator::SKIP_DOTS));

            foreach ($files as $file) {
                $path = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));

                if (! preg_match('/\.(php|js|vue|ts)$/', $path) || in_array($path, self::FILES, true)) {
                    continue;
                }

                foreach (file($file->getPathname(), FILE_IGNORE_NEW_LINES) as $i => $line) {
                    if (preg_match(self::PATTERN, $line)) {
                        $offences[] = $path . ':' . ($i + 1) . '  ' . trim($line);
                    }
                }
            }
        }

        $this->assertSame([], $offences, "These lines read the active role outside the allowlist:\n" . implode("\n", $offences));
    }
}
