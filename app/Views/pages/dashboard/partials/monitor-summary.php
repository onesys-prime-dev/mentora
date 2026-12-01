<?php
/**
 * The Monitor summary (H9) for the chairperson and the dean: the Monitor page's four top figures for the current
 * term, this week's change when the weekly snapshots have a history (the words carry it, the colour repeats it),
 * and the old snapshot card's counts as its footer. Data: App\Services\Dashboard\MonitorSummary::for().
 *
 * @var array{off: true}|array{scope: string, totals: array<string, mixed>, trends: ?array<string, array{change: ?float, points: list<float>}>, term: string, url: string, departments: ?int, programs: int}|array{none: true} $data
 */

// No figures to show: a chairperson with no program yet (MonitorSummary::for gave null), or Monitor turned off for
// the role by the institution (the page's own permission; no figures and no link to a page that would refuse).
if (isset($data['none']) || isset($data['off'])) {
    [$title, $text] = isset($data['off'])
        ? ['Monitor is turned off', "Your institution has turned off Monitor for your role. Ask your institution's administrator if this is a mistake."]
        : ['No program to monitor yet', 'Once you chair a department with programs, their figures appear here.'];

    echo '<!-- monitor summary --><div class="h-full min-h-0 flex flex-col justify-center items-center gap-1 text-center p-6 bg-white/20 backdrop-blur-xl border border-white/30 shadow-xl rounded-3xl" data-monitor-summary>'
        . '<span class="text-xl font-display" data-card-title>Monitor</span>'
        . '<span class="text-sm font-medium text-gray-700">' . esc($title) . '</span>'
        . '<span class="text-xs text-gray-600">' . esc($text) . '</span></div>';

    return;
}

$totals = $data['totals'];
$trends = $data['trends'];

$number  = static fn (float $v): string => rtrim(rtrim(number_format($v, 1), '0'), '.');
$percent = static fn ($v): string => $v === null ? '—' : $number((float) $v) . '%';

// "good" is the direction that is better news (as on the Monitor page).
$figures = [
    'sections'     => ['label' => 'Sections',      'value' => number_format((int) ($totals['courses'] ?? 0)), 'good' => null,   'unit' => ''],
    'avg_progress' => ['label' => 'Avg. progress', 'value' => $percent($totals['completion'] ?? null),       'good' => 'up',   'unit' => ' pts'],
    'at_risk'      => ['label' => 'At risk',       'value' => number_format((int) ($totals['at_risk'] ?? 0)), 'good' => 'down', 'unit' => '', 'warn' => (int) ($totals['at_risk'] ?? 0) > 0],
    'inactive'     => ['label' => 'Inactive',      'value' => number_format((int) ($totals['inactive'] ?? 0)), 'good' => 'down', 'unit' => ''],
];

$footer = array_filter([
    $data['departments'] === null ? null : $data['departments'] . ' ' . ($data['departments'] === 1 ? 'department' : 'departments'),
    $data['programs'] . ' ' . ($data['programs'] === 1 ? 'program' : 'programs'),
    number_format($n = (int) ($totals['instructors'] ?? 0)) . ($n === 1 ? ' instructor' : ' instructors'),
    number_format($n = (int) ($totals['students'] ?? 0)) . ($n === 1 ? ' student' : ' students'),
]);
?>

<!-- monitor summary -->
<div class="h-full min-h-0 flex flex-col bg-white/20 backdrop-blur-xl border border-white/30 shadow-xl rounded-3xl overflow-clip" data-monitor-summary>

    <div class="shrink-0 flex flex-wrap items-center justify-between gap-x-3 gap-y-1 px-4 sm:px-6 py-3 bg-black/10">
        <span class="flex flex-col">
            <span class="text-xl font-display" id="monitor-summary-heading" data-card-title>Monitor</span>
            <span class="text-xs text-gray-700" data-monitor-scope><?= esc(implode(' · ', array_filter([$data['scope'], $data['term']]))) ?></span>
        </span>
        <a class="inline-flex items-center pointer-coarse:min-h-11 text-xs text-blue-800 font-medium hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand/50 rounded" href="<?= esc($data['url']) ?>" data-monitor-open>Open Monitor</a>
    </div>

    <?php // Only figures (no links) inside: focusable, so the keyboard can scroll it when the card is short. ?>
    <div class="flex-1 min-h-0 overflow-y-auto scroll-area px-4 sm:px-6 py-4 flex flex-col gap-4 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand/50" tabindex="0" role="region" aria-labelledby="monitor-summary-heading">

        <dl class="grid grid-cols-2 gap-3">
            <?php foreach ($figures as $metric => $figure): ?>
                <?php
                $change = $trends[$metric]['change'] ?? null;
                $tone   = match (true) {
                    $change === null || $change == 0 || $figure['good'] === null => 'text-neutral',
                    ($change > 0) === ($figure['good'] === 'up')                 => 'text-success',
                    default                                                      => 'text-danger',
                };
                $words = match (true) {
                    $trends === null => null,
                    $change === null => 'No change to compare',
                    $change == 0     => 'Same as last week',
                    default          => ($change > 0 ? 'Up ' : 'Down ') . $number(abs((float) $change)) . $figure['unit'] . ' vs last week',
                };
                ?>
                <div class="flex flex-col gap-1 p-3 bg-white/30 border border-black/5 rounded-2xl min-w-0" data-monitor-figure="<?= esc($metric, 'attr') ?>">
                    <dt class="text-xs font-semibold text-gray-700"><?= esc($figure['label']) ?></dt>
                    <dd class="text-2xl font-bold leading-tight <?= ! empty($figure['warn']) ? 'text-warn' : '' ?>"><?= esc($figure['value']) ?></dd>
                    <?php if ($words !== null): ?>
                        <dd class="text-xs font-semibold <?= $tone ?>" data-monitor-change><?= esc($words) ?></dd>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </dl>

        <p class="mt-auto text-xs text-gray-700" data-monitor-footer><?= esc(implode(' · ', $footer)) ?></p>

    </div>

</div>
