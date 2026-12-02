<?php

declare(strict_types=1);

namespace App\Services\Monitoring;

/**
 * The scheduled jobs and their heartbeats (audit decisions 6.2, 6.4).
 *
 * Each of the commands records when it last ran to the end (a setting,
 * `Monitoring.<job>At`), a run with nothing to do included; a dry run does not
 * count. A job is stale once it has not reported for longer than its allowed
 * gap, or never has. A job that has never reported but whose install the deploy
 * recorded (jobs:crontab, `Monitoring.jobsInstalledAt`) gets one gap from that
 * moment first, so a new weekly job is not "stopped" before its first run. The SIS jobs count only while some institution has an
 * enabled SIS connection; they still run, and report, everywhere else.
 *
 * The admin home and the monitoring page read this (SystemHealth), and so does
 * the hourly scheduler check that emails the system administrators.
 */
final class ScheduledJobs
{
    /** @var array<string, array{setting: string, gap: int, sisOnly: bool}> by command, in display order */
    public const JOBS = [
        'backup:run'                 => ['setting' => 'Monitoring.backupRunAt', 'gap' => 15 * 60, 'sisOnly' => false],
        'parents:notify'             => ['setting' => 'Monitoring.parentsNotifyAt', 'gap' => 45 * 60, 'sisOnly' => false],
        'exports:run'                => ['setting' => 'Monitoring.exportsRunAt', 'gap' => 15 * 60, 'sisOnly' => false],
        'subscriptions:sync'         => ['setting' => 'Monitoring.subscriptionSyncAt', 'gap' => 26 * 3600, 'sisOnly' => false],
        'institutions:purge-expired' => ['setting' => 'Monitoring.purgeExpiredAt', 'gap' => 26 * 3600, 'sisOnly' => false],
        'sis:sync'                   => ['setting' => 'Monitoring.sisSyncAt', 'gap' => 26 * 3600, 'sisOnly' => true],
        'sis:grades'                 => ['setting' => 'Monitoring.sisGradesAt', 'gap' => 26 * 3600, 'sisOnly' => true],
        'messages:sync-course-chats' => ['setting' => 'Monitoring.messagesSyncAt', 'gap' => 26 * 3600, 'sisOnly' => false],
        'messages:notify'            => ['setting' => 'Monitoring.messagesNotifyAt', 'gap' => 45 * 60, 'sisOnly' => false],
        // Weekly: late once a Monday run is missed by more than a day.
        'monitor:snapshot'           => ['setting' => 'Monitoring.monitorSnapshotAt', 'gap' => 8 * 24 * 3600, 'sisOnly' => false],
    ];

    public static function heartbeat(string $command, ?int $now = null): void
    {
        setting()->set(self::JOBS[$command]['setting'], $now ?? time());
    }

    /** Unix time of the last run, null when it never reported. */
    public static function lastRun(string $command): ?int
    {
        $value = setting(self::JOBS[$command]['setting']);

        return is_numeric($value) ? (int) $value : null;
    }

    /**
     * The commands that have missed their window (or never reported), in display order.
     *
     * @return list<string>
     */
    public static function stale(int $now): array
    {
        $stale = [];

        foreach (array_keys(self::JOBS) as $command) {
            if (! self::watched($command)) {
                continue;
            }

            if (self::late($command, $now)) {
                $stale[] = $command;
            }
        }

        return $stale;
    }

    /** Whether the job is checked at all: a SIS job only while some institution has an enabled SIS connection. */
    public static function watched(string $command): bool
    {
        if (! (self::JOBS[$command]['sisOnly'] ?? false)) {
            return true;
        }

        return db_connect()->table('sis_connections')->where('enabled', 1)->countAllResults() > 0;
    }

    /**
     * When the deploy installed the job, or null when it never recorded it (installed before that was kept).
     */
    public static function installedAt(string $command): ?int
    {
        $installed = json_decode((string) setting('Monitoring.jobsInstalledAt'), true);

        return is_array($installed) && is_numeric($installed[$command] ?? null) ? (int) $installed[$command] : null;
    }

    /**
     * Records the install time of each of these jobs the first time the deploy installs it; a time already kept stays.
     *
     * @param list<string> $commands
     */
    public static function recordInstalled(array $commands, int $now): void
    {
        $installed = json_decode((string) setting('Monitoring.jobsInstalledAt'), true);
        $installed = is_array($installed) ? $installed : [];
        $before    = $installed;

        foreach ($commands as $command) {
            if (isset(self::JOBS[$command])) {
                $installed[$command] ??= $now;
            }
        }

        if ($installed !== $before) {
            setting()->set('Monitoring.jobsInstalledAt', json_encode($installed));
        }
    }

    /** Past its gap since it last reported; never reported counts from its recorded install, else at once (as before). */
    private static function late(string $command, int $now): bool
    {
        $since = self::lastRun($command) ?? self::installedAt($command);

        return $since === null || $now - $since > self::JOBS[$command]['gap'];
    }

    /** @return array{status: string, detail: string} */
    public static function status(string $command, int $now): array
    {
        $last = self::lastRun($command);

        if ($last === null) {
            return self::late($command, $now)
                ? ['status' => SystemHealth::DEGRADED, 'detail' => "{$command} has not reported a run yet."]
                : ['status' => SystemHealth::UP, 'detail' => "{$command} was installed " . date('Y-m-d H:i', (int) self::installedAt($command)) . ' and has not had its first run yet.'];
        }

        $detail = "{$command} last ran " . date('Y-m-d H:i', $last) . '.';

        return $now - $last > self::JOBS[$command]['gap']
            ? ['status' => SystemHealth::DEGRADED, 'detail' => $detail . ' It is late.']
            : ['status' => SystemHealth::UP, 'detail' => $detail];
    }
}
