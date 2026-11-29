<?php
/*
|--------------------------------------------------------------------------
| Schedule — static weekly calendar grid
|--------------------------------------------------------------------------
| The one Schedule (D28): the classes of every role the person holds, a
| role chip each when there are two or more (schedule.js, role-chips.js),
| in a management-page panel with its own <h1>. A phone gets the week as
| a stacked list of days instead of the grid.
|
| Day columns x time rows, built once per request from ScheduleService's
| grid math (grid.total_rows / grid.hour_marks / grid.by_day, each class
| carrying column + row_start + row_span and its role, `source`).
|
| Two layers share the same CSS grid tracks: faint background cells drawn
| for every (day, row) pair give the classic timetable gridlines, and the
| actual class blocks are placed on top of them with their own explicit
| grid-row/grid-column — the two layers don't need to agree on how many
| cells exist, only on the same row/column numbering.
*/

$modeTone = static fn (string $mode) => match ($mode) {
    'Online' => 'bg-role-chairperson-tint text-role-chairperson',
    'Hybrid' => 'bg-warn-tint text-warn',
    default  => 'bg-success-tint text-success',
};

$sources   = $sources ?? [];
$loadError = $loadError ?? false;
$chips     = count($sources) > 1;
$totalRows = $grid['total_rows'] ?? 0;

// The edge in the role's colour, when there are chips to read it by (the same classes as role-chips.js).
$edge = static fn (array $class): string => $chips ? 'border-l-2 border-role-' . $class['source'] : '';

$summary = '';

if (! $loadError && $sources !== []) {
    $summary = $weekLabel . ($hasAnyClasses
        ? ' · ' . (int) $sessionCount . ($sessionCount === 1 ? ' session' : ' sessions') . ' · ' . rtrim(rtrim(number_format($classHours, 1), '0'), '.') . ' hrs of class'
        : '');
}

// "80px" time-rail + 7 equal day columns.
$gridTemplateColumns = '80px repeat(7, minmax(0, 1fr))';
?>

<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>

<div class="flex flex-col py-3 lg:h-full lg:min-h-0">

    <?php // The way back stays on the background, above the panel, as on the other management pages. ?>
    <?= view('components/back-link', ['backUrl' => site_url('/'), 'backLabel' => 'Back to dashboard'], ['saveData' => false]) ?>

    <div data-page-panel class="flex flex-col gap-6 rounded-3xl bg-white p-5 shadow-sm sm:p-8 sm:pb-4 lg:min-h-0 lg:flex-1">

        <?= view('components/page-head', [
            'title'       => 'Schedule',
            'icon'        => 'clock',
            'description' => $summary,
            'actions'     => isset($todayLabel) ? '<span class="text-sm font-semibold text-neutral">' . esc($todayLabel) . '</span>' : '',
        ], ['saveData' => false]) ?>

        <?php if ($chips && ! $loadError): ?>
            <div data-role-chips data-sources="<?= esc(json_encode($sources), 'attr') ?>" role="group" aria-label="Show classes of" class="-mt-2 flex flex-wrap gap-2"></div>
        <?php endif; ?>

        <?php if ($loadError): ?>

            <?= view('components/error-state', ['title' => 'Your schedule could not be loaded', 'text' => 'Nothing was lost. Try again in a moment.', 'retryUrl' => site_url('schedule')], ['saveData' => false]) ?>

        <?php elseif ($sources === []): ?>

            <?= view('components/empty-state', [
                'icon'  => 'clock',
                'title' => 'No classes to show',
                'text'  => "Your schedule shows the classes you teach or take. Your institution's administrator assigns sections and enrolments.",
            ], ['saveData' => false]) ?>

        <?php elseif (! $hasAnyCourses): ?>

            <?= view('components/empty-state', [
                'icon'  => 'clock',
                // Named by every role held, not the first one only.
                'title' => match (count($roles ?? [$role]) > 1 ? 'several' : $role) {
                    'several'     => "You aren't teaching or taking any sections yet",
                    'instructor'  => "You aren't teaching any sections yet",
                    'chairperson' => 'There are no sections in your program yet',
                    default       => "You aren't enrolled in any courses yet",
                },
                'text'  => 'Your weekly timetable will show up here once that changes.',
            ], ['saveData' => false]) ?>

        <?php elseif (! $hasAnyClasses): ?>

            <?= view('components/empty-state', [
                'icon'  => 'clock',
                'title' => 'No meeting times set yet',
                'text'  => $role !== 'student' ? "Your sections don't have a schedule set. Add one from the course's overview." : "Your courses don't have a schedule set yet.",
            ], ['saveData' => false]) ?>

        <?php else: ?>

            <?php // A grid table (scroll-x.js): the hour rail is pinned and the day row sticks; below lg the box has its own
                  // height so the day row sticks there too. A phone gets the stacked day list below instead. ?>
            <div
                class="flex flex-col overflow-auto max-sm:hidden max-lg:max-h-[75dvh] lg:min-h-0 lg:flex-1 [scrollbar-width:none] [&::-webkit-scrollbar]:hidden"
                tabindex="0" role="region" aria-label="Weekly schedule"
                data-scroll-x data-sticky-first data-scroll-current>

                <div class="flex min-w-180 flex-1 flex-col">

                    <!-- Day header row -->
                    <div class="sticky top-0 z-10 grid bg-white" style="grid-template-columns: <?= esc($gridTemplateColumns) ?>;">

                        <div class="sticky left-0 z-1 bg-white" data-sticky-col></div>

                        <?php foreach ($days as $day): ?>
                            <div <?= $day === $today ? 'aria-current="date" ' : '' ?>class="flex flex-col items-center gap-1 border-b border-[#A9A9A9]/30 pb-2.5 <?= $day === $today ? 'text-brand' : 'text-[#5B6577]' ?>">
                                <span class="text-[11px] font-semibold uppercase tracking-wider"><?= esc(substr($dayLabels[$day], 0, 3)) ?></span>
                                <span class="flex h-8 w-8 items-center justify-center rounded-full text-base font-semibold <?= $day === $today ? 'bg-brand font-bold text-white' : 'text-[#1B2433]' ?>">
                                    <?= (int) $weekDates[$day] ?>
                                </span>
                            </div>
                        <?php endforeach; ?>

                    </div>

                    <!-- Time grid -->
                    <div
                        class="relative grid flex-1 pt-2"
                        style="grid-template-columns: <?= esc($gridTemplateColumns) ?>; grid-template-rows: repeat(<?= (int) $totalRows ?>, minmax(1.75rem, 1fr));">

                        <!-- Hour labels, left rail: pinned over an opaque rail so the classes scroll under it -->
                        <div class="sticky left-0 z-2 bg-white" data-sticky-col style="grid-column: 1; grid-row: 1 / span <?= (int) $totalRows ?>;"></div>

                        <?php foreach ($grid['hour_marks'] as $mark): ?>
                            <div
                                class="sticky left-0 z-3 -translate-y-2 pr-2 text-right text-[11px] text-[#767676]"
                                style="grid-column: 1; grid-row: <?= (int) $mark['row'] ?>;">
                                <?= esc($mark['label']) ?>
                            </div>
                        <?php endforeach; ?>

                        <!-- Background cells: hour gridlines across every day column -->
                        <?php for ($row = 1; $row <= $totalRows; $row++): ?>
                            <?php foreach ($days as $i => $day): ?>
                                <div
                                    class="<?= $row % 2 === 1 ? 'border-t border-[#A9A9A9]/20' : '' ?> <?= $day === $today ? 'bg-brand/5' : '' ?>"
                                    style="grid-column: <?= $i + 2 ?>; grid-row: <?= $row ?>;"></div>
                            <?php endforeach; ?>
                        <?php endfor; ?>

                        <!-- "Now" line across today's column. The server runs in UTC, so the script
                             below places it with the browser's own clock and hides it outside the axis. -->
                        <?php $todayIndex = array_search($today, $days, true); ?>
                        <?php if ($todayIndex !== false): ?>
                            <div
                                class="pointer-events-none relative z-1 hidden"
                                style="grid-column: <?= $todayIndex + 2 ?>; grid-row: 1 / span <?= (int) $totalRows ?>;"
                                aria-hidden="true"
                                data-now-line
                                data-start="<?= (int) $grid['start_minutes'] ?>"
                                data-end="<?= (int) $grid['end_minutes'] ?>">
                                <div class="absolute inset-x-0 h-0.5 bg-brand" data-now-marker>
                                    <span class="absolute -left-1 -top-1 h-2.5 w-2.5 rounded-full bg-brand"></span>
                                </div>
                            </div>
                        <?php endif; ?>

                        <!-- Class blocks -->
                        <?php foreach ($grid['by_day'] as $classes): ?>
                            <?php foreach ($classes as $class): ?>

                                <?php $tone = $modeTone($class['mode']); ?>

                                <a
                                    href="<?= esc($class['url']) ?>"
                                    data-source="<?= esc($class['source']) ?>"
                                    class="group m-0.5 flex flex-col justify-between overflow-hidden rounded-[10px] px-2.5 py-1.5 text-[11px] leading-tight transition hover:shadow-sm <?= $tone ?> <?= $edge($class) ?>"
                                    style="grid-column: <?= (int) $class['column'] + 1 ?>; grid-row: <?= (int) $class['row_start'] ?> / span <?= (int) $class['row_span'] ?>;">

                                    <div class="flex flex-col">
                                        <span class="truncate text-xs font-bold group-hover:underline">
                                            <?= esc($class['course_code']) ?> – <?= esc($class['section_code']) ?>
                                        </span>
                                        <span class="truncate"><?= esc($class['time']) ?></span>
                                    </div>

                                    <?php if ($class['row_span'] > 2): ?>
                                        <span class="truncate">
                                            <?= esc(trim($class['room'] . ' · ' . $class['mode'], ' ·')) ?>
                                        </span>
                                    <?php endif; ?>

                                </a>

                            <?php endforeach; ?>
                        <?php endforeach; ?>

                    </div>

                </div>

            </div>

            <!-- Phone: the week as a stacked list of days (the days with classes, and today) -->
            <ol data-schedule-days class="flex flex-col gap-5 sm:hidden" aria-label="This week's classes">
                <?php foreach ($days as $day): ?>
                    <?php
                    $list = $grid['by_day'][$day];
                    usort($list, static fn (array $a, array $b): int => $a['start_minutes'] <=> $b['start_minutes']);

                    if ($list === [] && $day !== $today) {
                        continue;
                    }
                    ?>
                    <li class="flex flex-col gap-2">
                        <h2 <?= $day === $today ? 'aria-current="date" ' : '' ?>class="flex items-center gap-2 text-sm font-semibold <?= $day === $today ? 'text-brand' : 'text-[#1B2433]' ?>">
                            <?= esc($dayLabels[$day]) ?>
                            <span class="text-xs font-normal text-neutral"><?= (int) $weekDates[$day] ?></span>
                            <?php if ($day === $today): ?>
                                <span class="rounded-full bg-brand px-2 py-0.5 text-[10px] font-semibold text-white">Today</span>
                            <?php endif; ?>
                        </h2>

                        <?php if ($list === []): ?>
                            <p class="text-xs text-neutral">No classes today.</p>
                        <?php endif; ?>

                        <?php foreach ($list as $class): ?>
                            <a
                                href="<?= esc($class['url']) ?>"
                                data-source="<?= esc($class['source']) ?>"
                                class="flex items-center justify-between gap-3 rounded-2xl px-4 py-3 text-sm pointer-coarse:min-h-11 <?= $modeTone($class['mode']) ?> <?= $edge($class) ?>">
                                <span class="flex min-w-0 flex-col">
                                    <span class="truncate font-bold"><?= esc($class['course_code']) ?> – <?= esc($class['section_code']) ?></span>
                                    <span class="truncate text-xs"><?= esc(trim($class['room'] . ' · ' . $class['mode'], ' ·')) ?></span>
                                </span>
                                <span class="shrink-0 text-xs font-semibold"><?= esc($class['time']) ?></span>
                            </a>
                        <?php endforeach; ?>
                    </li>
                <?php endforeach; ?>
            </ol>

            <!-- Legend -->
            <div class="-mt-3 flex flex-wrap items-center gap-3 text-[11px] text-neutral">
                <span class="flex items-center gap-1.5">
                    <span class="h-3 w-3 rounded <?= $modeTone('On-site') ?>"></span>
                    On-site
                </span>
                <span class="flex items-center gap-1.5">
                    <span class="h-3 w-3 rounded <?= $modeTone('Hybrid') ?>"></span>
                    Hybrid
                </span>
                <span class="flex items-center gap-1.5">
                    <span class="h-3 w-3 rounded <?= $modeTone('Online') ?>"></span>
                    Online
                </span>
            </div>

        <?php endif; ?>

    </div>

</div>

<script>
(function () {
    var line = document.querySelector('[data-now-line]');
    var marker = line && line.querySelector('[data-now-marker]');

    if (!line || !marker) {
        return;
    }

    var start = Number(line.dataset.start);
    var end = Number(line.dataset.end);

    function place() {
        var now = new Date();
        var minutes = now.getHours() * 60 + now.getMinutes();
        var inside = end > start && minutes >= start && minutes <= end;

        line.classList.toggle('hidden', !inside);

        if (inside) {
            marker.style.top = ((minutes - start) / (end - start) * 100) + '%';
        }
    }

    place();
    setInterval(place, 60000);
})();
</script>

<?= $this->endSection() ?>
