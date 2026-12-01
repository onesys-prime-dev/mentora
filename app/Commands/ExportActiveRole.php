<?php

declare(strict_types=1);

namespace App\Commands;

use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

/**
 * Keeps a copy of `user_profiles.active_role` before the 2026-12-04-000006 migration drops it: `user_id,
 * active_role` (user_id is the table's key; it has no id column) for every row with a value, in
 * active_role-YYYYMMDD.csv (-2, -3... if that name is taken) in the database backups' folder (`backup.path`, else
 * writable/backups). Reads only. See docs/feature-development/single-identity/runbook-drop-active-role.md.
 *
 *   php spark profiles:export-active-role
 */
class ExportActiveRole extends BaseCommand
{
    protected $group       = 'Mentora';
    protected $name        = 'profiles:export-active-role';
    protected $description = 'Saves user_profiles.active_role to a CSV in the backups folder before the column is dropped.';
    protected $usage       = 'profiles:export-active-role';

    public function run(array $params)
    {
        $db = db_connect();
        $db->resetDataCache();

        if (! $db->fieldExists('active_role', 'user_profiles')) {
            CLI::error('Nothing to export: the user_profiles.active_role column is already gone (migration 2026-12-04-000006 has run).');

            return EXIT_ERROR;
        }

        // The same folder BackupService puts the database dumps in.
        $dir = rtrim((string) env('backup.path', WRITEPATH . 'backups'), '/\\');

        if (! is_dir($dir) && ! mkdir($dir, 0775, true)) {
            CLI::error("Could not create {$dir}.");

            return EXIT_ERROR;
        }

        $base = $dir . DIRECTORY_SEPARATOR . 'active_role-' . date('Ymd');
        $path = $base . '.csv';

        for ($n = 2; file_exists($path); $n++) {
            $path = "{$base}-{$n}.csv";
        }

        // 'x' fails rather than overwrite if the name was taken in the meantime.
        $out = @fopen($path, 'xb');

        if ($out === false) {
            CLI::error("Could not create {$path}.");

            return EXIT_ERROR;
        }

        fputcsv($out, ['user_id', 'active_role'], ',', '"', '');
        $count = 0;

        foreach ($db->table('user_profiles')->select('user_id, active_role')->where('active_role IS NOT NULL', null, false)->orderBy('user_id')->get()->getResultArray() as $row) {
            fputcsv($out, [$row['user_id'], $row['active_role']], ',', '"', '');
            $count++;
        }

        fclose($out);

        CLI::write(sprintf('Exported %d row(s) to %s', $count, $path), 'green');

        return EXIT_SUCCESS;
    }
}
