<?php

declare(strict_types=1);

namespace App\Commands;

use App\Services\Courses\MonitorTrends;
use App\Services\Monitoring\ScheduledJobs;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

/**
 * Keeps this week's Monitor numbers for every college and program with a current term (D29), so the Monitor
 * page can show week-over-week trends. Running it again in the same week replaces that week's rows.
 *
 * Meant to run once a week (Monday) from the server's scheduler:
 *
 *   php spark monitor:snapshot
 */
class MonitorSnapshot extends BaseCommand
{
    protected $group       = 'Mentora';
    protected $name        = 'monitor:snapshot';
    protected $description = "Keeps this week's Monitor numbers for each college and program, for the trends.";
    protected $usage       = 'monitor:snapshot';

    public function run(array $params)
    {
        $trends = $this->trends();

        try {
            $written = $trends->snapshotAll();
        } catch (\Throwable $e) {
            CLI::error('Could not keep the snapshot: ' . $e->getMessage());

            return EXIT_ERROR;
        }

        CLI::write(sprintf('Kept %d snapshot(s) for the week of %s.', $written, MonitorTrends::weekStart()), 'green');

        foreach ($trends->failed as $failure) {
            CLI::write('Skipped ' . $failure, 'red');
        }

        // The scheduler check watches for this job going quiet (6.2): it ran, even if a scope was skipped.
        ScheduledJobs::heartbeat($this->name);

        return $trends->failed === [] ? EXIT_SUCCESS : EXIT_ERROR;
    }

    protected function trends(): MonitorTrends
    {
        return new MonitorTrends();
    }
}
