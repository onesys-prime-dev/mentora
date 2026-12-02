<?php
/**
 * The one Monitor page (D29): Monitor College's layout for every overseeing role, a tab per role held
 * (components/page-blocks, only with two or more): College (the dean's college, every department and program),
 * Program (the chairperson's programs). Pickers and filters live in the address (GET); every number is computed
 * server-side (MonitorCollegeService). Metric cards carry the change since last week's snapshot and a trend line
 * (MonitorTrends); Compare is an inline SVG bar chart with its table one click away. The page's script draws the
 * grade and activity charts and runs the table toggle.
 *
 * @var list<array{key:string,label:string,role:string,url:string}> $blocks
 * @var array{key:string,label:string,role:string,url:string}|null $active
 * @var App\Services\Courses\MonitorCollegeFilters|null $filters
 */
$active  = $active ?? null;
$tabKey  = $active['key'] ?? null;
$blocked = $blocked ?? null;
$base    = site_url('monitor');
$isDean  = $tabKey === 'college';
// The current term the page opened on is not a filter the person chose; anything else is.
$termDefaulted = $termDefaulted ?? false;
// The College tab narrowed to one of its programs names it (page-head escapes the description).
$programName = $isDean && $blocked === null && isset($filters) && $filters->programId !== null
    ? (array_column($programs ?? [], 'name', 'id')[$filters->programId] ?? null)
    : null;

$description = match (true) {
    $tabKey === null || $blocked !== null => 'How the sections you oversee are doing, week by week.',
    $programName !== null => $scopeName . ' · ' . $programName . ': how the sections of this program are doing.',
    $isDean => $scopeName . ': how its departments, programs and sections are doing.',
    default => $scopeName . ': how the sections of the programs you chair are doing.',
};
?>

<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>

<div class="py-3">

<?php // The way back stays on the background, above the panel, not in the box. ?>
<?= view('components/back-link', ['backUrl' => site_url('/'), 'backLabel' => 'Back to home'], ['saveData' => false]) ?>

<?php if ($tabKey === null || $blocked !== null): ?>

<div class="flex flex-col gap-6 rounded-3xl bg-white p-5 shadow-sm sm:p-8" data-page-panel>
    <?= view('components/page-head', ['title' => 'Monitor', 'icon' => 'score', 'description' => $description], ['saveData' => false]) ?>
    <?= view('components/page-blocks', ['blocks' => $blocks, 'active' => $tabKey, 'ariaLabel' => 'Monitor'], ['saveData' => false]) ?>

    <?php if ($tabKey === null): ?>
        <?= view('components/empty-state', [
            'icon'  => 'score',
            'title' => 'Nothing to monitor here',
            'text'  => "Monitor shows a dean their college and a chairperson their programs. Your institution's administrator assigns those roles and what they may do.",
        ], ['saveData' => false]) ?>
    <?php elseif ($blocked === 'no-college'): ?>
        <?= view('components/empty-state', [
            'icon'  => 'info',
            'title' => 'You are not assigned to a college yet',
            'text'  => "Your institution's administrator assigns a dean to a college. Once that is done, your college's numbers appear here.",
        ], ['saveData' => false]) ?>
    <?php else: ?>
        <?= view('components/empty-state', [
            'icon'  => 'info',
            'title' => 'You do not chair a department yet',
            'text'  => "Your institution's administrator assigns a chairperson to a department. Once that is done, its programs' numbers appear here.",
        ], ['saveData' => false]) ?>
    <?php endif; ?>
</div>

<?php else: ?>
<?php
// Every link keeps the tab and the filters; "Any term" travels as term=all, since no term means the current one.
// A term the page picked by itself stays out of the links, so they keep opening on the current term (not "narrowed").
$link = static function (array $override = []) use ($filters, $base, $tabKey, $termDefaulted): string {
    $keep  = $termDefaulted ? ['term' => null] : ($filters->base->termId === null ? ['term' => 'all'] : []);
    $query = ['tab' => $tabKey] + $filters->toQuery($override + $keep);

    return $base . '?' . http_build_query(array_filter($query, static fn ($v) => $v !== null && $v !== ''));
};

$sortLink = static function (string $column) use ($filters, $link): string {
    $next = $filters->sort === $column && $filters->dir === 'asc' ? 'desc' : 'asc';

    return $link(['sort' => $column, 'dir' => $next]);
};

$number  = static fn (?float $value): string => $value === null ? '—' : rtrim(rtrim(number_format($value, 1), '0'), '.');
$percent = static fn (?float $value): string => $value === null ? '—' : $number($value) . '%';

$duration = static function (?float $hours) use ($number): string {
    if ($hours === null) {
        return '—';
    }

    return $hours < 24 ? $number($hours) . ' h' : $number($hours / 24) . ' days';
};

$when = static fn (?string $at): string => $at === null ? '—' : date('M j, Y', strtotime($at));

$options = static function (array $rows, string $any): array {
    $list = ['' => $any];

    foreach ($rows as $row) {
        $list[(string) $row['id']] = (string) $row['name'];
    }

    return $list;
};

$termOptions = ['all' => 'Any term'];

foreach ($terms as $term) {
    $termOptions[(string) $term['id']] = $term['name'] . ' (' . $term['academic_year'] . ')';
}

$compareModes = array_filter([
    'department' => $isDean ? 'Departments' : null,
    'program'    => $isDean || count($programs) > 1 ? 'Programs' : null,
    'course'     => 'Sections',
]);
$groupLabel = ['department' => 'Department', 'program' => 'Program', 'course' => 'Section'][$filters->compare];
$groupWord  = strtolower($groupLabel);

$columns = [
    'name'             => $groupLabel,
    'students'         => 'Students',
    'completion'       => 'Progress',
    'average_grade'    => 'Avg. grade',
    'grading_progress' => 'Graded',
    'turnaround'       => 'Grading turnaround',
    'overdue_grading'  => 'Overdue grading',
    'at_risk'          => 'At risk',
    'inactive'         => 'Inactive',
    'last_activity'    => 'Last activity',
];

$hasCourses = (int) ($totals['courses'] ?? 0) > 0;

$narrowed      = $filters->departmentId !== null || $filters->programId !== null || $filters->base->from !== null || $filters->base->to !== null
    || ($filters->base->termId !== null && ! $termDefaulted);

// "View grade records", for the term shown: the Grades tab that goes with this one (none when it is closed).
$gradesLink = $gradesUrl === null ? null : $gradesUrl . '?' . http_build_query(array_filter([
    'tab' => $isDean ? 'college' : 'program', 'program' => $isDean ? $filters->programId : null, 'term' => $filters->base->termId,
]));
$actions = $gradesLink === null ? '' : view('components/button', ['label' => 'View grade records →', 'variant' => 'outline', 'href' => $gradesLink, 'attrs' => ['data-grade-records' => true]], ['saveData' => false]);

// The college report leaves the app as it is on screen (the same filters); it is the dean's.
if ($isDean && ! $loadError) {
    $exportQuery = http_build_query($filters->toQuery());
    $actions .= view('components/button', ['label' => 'Download CSV', 'href' => site_url('dean/reports/export/monitor') . ($exportQuery === '' ? '' : '?' . $exportQuery), 'attrs' => ['data-export' => 'csv']], ['saveData' => false]);
    $actions .= view('components/button', ['label' => 'Print view', 'variant' => 'outline', 'href' => site_url('dean/reports/print') . ($exportQuery === '' ? '' : '?' . $exportQuery), 'attrs' => ['data-export' => 'print', 'target' => '_blank', 'rel' => 'noopener']], ['saveData' => false]);
}

// The four cards (D29): today's number, the change since last week's snapshot and the weeks kept as a line.
// "good" is the direction that is better news; the words say which way it went, the colour only repeats it.
$cards = [
    'sections'     => ['label' => 'Sections', 'value' => number_format((int) ($totals['courses'] ?? 0)), 'detail' => number_format((int) ($totals['students'] ?? 0)) . ' students · ' . number_format((int) ($totals['instructors'] ?? 0)) . ' instructors', 'icon' => 'modules', 'good' => null, 'unit' => ''],
    'avg_progress' => ['label' => 'Avg. progress', 'value' => $percent($totals['completion'] ?? null), 'detail' => 'Learning items finished · avg. grade ' . $percent($totals['average_grade'] ?? null), 'icon' => 'tasks', 'good' => 'up', 'unit' => ' pts'],
    'at_risk'      => ['label' => 'At risk', 'value' => number_format((int) ($totals['at_risk'] ?? 0)), 'detail' => 'Students behind or silent', 'icon' => 'attention', 'good' => 'down', 'unit' => '', 'tone' => (int) ($totals['at_risk'] ?? 0) > 0 ? 'warning' : 'neutral'],
    'inactive'     => ['label' => 'Inactive', 'value' => number_format((int) ($totals['inactive'] ?? 0)), 'detail' => 'Running sections with no recent activity', 'icon' => 'time-mono', 'good' => 'down', 'unit' => ''],
];

$noTrend = match ($trendNote) {
    'term'  => 'Pick a term to see its trend',
    'scope' => 'Trends are kept per college and program',
    default => 'No trend yet',
};

$trendHtml = static function (string $metric, array $card) use ($trends, $noTrend, $number): string {
    if ($trends === null) {
        return '<p class="text-xs text-neutral" data-trend-none>' . esc($noTrend) . '</p>';
    }

    $change = $trends[$metric]['change'];
    $points = $trends[$metric]['points'];
    $tone   = match (true) {
        $change === null || $change == 0 || $card['good'] === null => 'text-neutral',
        ($change > 0) === ($card['good'] === 'up')                 => 'text-success',
        default                                                    => 'text-danger',
    };

    $words = match (true) {
        $change === null => 'No change to compare',
        $change == 0     => 'Same as last week',
        default          => ($change > 0 ? 'Up ' : 'Down ') . $number(abs($change)) . $card['unit'] . ' vs last week',
    };
    $arrow = $change === null || $change == 0 ? '' : '<svg class="h-3 w-3 shrink-0" viewBox="0 0 12 12" aria-hidden="true" focusable="false"><path fill="currentColor" d="' . ($change > 0 ? 'M6 2l4 5H7v3H5V7H2z' : 'M6 10L2 5h3V2h2v3h3z') . '"/></svg>';

    $html = '<p class="flex items-center gap-1 text-xs font-semibold ' . $tone . '" data-trend-change>' . $arrow . esc($words) . '</p>';

    if (count($points) >= 2) {
        $min  = min($points);
        $span = (max($points) - $min) ?: 1;
        $step = 100 / (count($points) - 1);
        $xy   = [];

        foreach ($points as $i => $value) {
            $xy[] = round($i * $step, 1) . ',' . round(22 - ($value - $min) / $span * 20, 1);
        }

        $summary = $card['label'] . ', the last ' . count($points) . ' weeks: ' . implode(', ', array_map($number, $points));
        $html .= '<svg class="h-6 w-full text-brand" viewBox="0 0 100 24" preserveAspectRatio="none" data-sparkline role="img" aria-label="' . esc($summary, 'attr') . '">'
            . '<title>' . esc($summary) . '</title>'
            . '<polyline fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" vector-effect="non-scaling-stroke" points="' . implode(' ', $xy) . '"/></svg>';
    }

    return $html;
};

// The Compare chart: one bar per row of the comparison, on the chosen measure.
$metrics     = ['completion' => 'Progress', 'at_risk' => 'At risk', 'inactive' => 'Inactive', 'courses' => 'Sections'];
$chartValues = array_map(static fn (array $g): ?float => $g[$filters->metric] === null ? null : (float) $g[$filters->metric], $groups);
$chartMax    = $filters->metric === 'completion' ? 100.0 : max([1.0, ...array_filter($chartValues, static fn ($v) => $v !== null)]);

$groupLink = static function (array $group) use ($filters, $link, $courseBase): ?string {
    return match ($filters->compare) {
        'program' => $link(['program' => (int) $group['id'], 'department' => null, 'compare' => 'course', 'sort' => null, 'dir' => null, 'audit_page' => null]),
        'course'  => site_url($courseBase . '/courses/' . (int) $group['id'] . '/' . url_title((string) ($group['context'] ?? 'course'), '-', true)),
        default   => null,
    };
};

$fields = [['type' => 'select', 'name' => 'term', 'label' => 'Term', 'options' => $termOptions, 'value' => (string) ($filters->base->termId ?? 'all')]];

if ($isDean) {
    $fields[] = ['type' => 'select', 'name' => 'department', 'label' => 'Department', 'options' => $options($departments, 'Any department'), 'value' => (string) ($filters->departmentId ?? '')];
}

if ($isDean || count($programs) > 1) {
    $fields[] = ['type' => 'select', 'name' => 'program', 'label' => 'Program', 'options' => $options($programs, 'All programs'), 'value' => (string) ($filters->programId ?? '')];
}

$fields[] = ['type' => 'date', 'name' => 'from', 'label' => 'From', 'value' => $filters->base->from ?? ''];
$fields[] = ['type' => 'date', 'name' => 'to', 'label' => 'To', 'value' => $filters->base->to ?? ''];

$pill = static fn (bool $on): string => 'inline-flex items-center rounded-full px-3 py-1.5 font-semibold pointer-coarse:min-h-11 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand/50 ' . ($on ? 'bg-brand text-white' : 'bg-gray-100 text-[#3D3D3D] hover:bg-gray-200');
?>

<div class="flex flex-col gap-6 rounded-3xl bg-white p-5 shadow-sm sm:p-8" data-page-panel data-scope="<?= esc($isDean ? 'college' : 'program') ?>">

    <?= view('components/page-head', [
        'title'       => 'Monitor',
        'icon'        => 'score',
        'description' => $description,
        'actions'     => $actions === '' ? null : '<div class="flex flex-wrap items-center gap-2">' . $actions . '</div>',
    ], ['saveData' => false]) ?>

    <?= view('components/page-blocks', ['blocks' => $blocks, 'active' => $tabKey, 'ariaLabel' => 'Monitor'], ['saveData' => false]) ?>

    <?= view('components/toolbar', [
        'surface'  => 'tinted', // on the page's white panel a white card would not stand out
        'inline'   => true, // term, department, program and both dates stay on one row from xl
        'action'   => $base,
        'hidden'   => ['tab' => $tabKey] + ($filters->compare !== ($isDean ? 'department' : 'course') ? ['compare' => $filters->compare] : []),
        'filtered' => $narrowed,
        'clearUrl' => $base . '?tab=' . $tabKey,
        'fields'   => $fields,
    ], ['saveData' => false]) ?>

    <?php if ($loadError): ?>

        <?= view('components/error-state', [
            'title'    => $isDean ? "We could not load the college's numbers" : "We could not load your program's numbers",
            'text'     => 'Something went wrong on our side. Nothing has been lost.',
            'retryUrl' => $link(),
        ], ['saveData' => false]) ?>

    <?php elseif (! $hasCourses): ?>

        <?= view('components/empty-state', [
            'icon'  => 'score',
            'title' => match (true) {
                $narrowed                          => 'No sections match these filters',
                $filters->base->termId !== null    => 'Nothing to monitor this term',
                default                            => 'Nothing to monitor yet',
            },
            'text'  => match (true) {
                $narrowed                       => 'Try a different term, date range' . ($isDean ? ', department or program.' : ' or program.'),
                $filters->base->termId !== null => 'Choose another term above, or "Any term", to see other sections.',
                default                         => $isDean ? 'Sections in your college will appear here.' : 'Sections in the programs you chair will appear here.',
            },
        ], ['saveData' => false]) ?>

    <?php else: ?>

        <div class="grid grid-cols-1 gap-4 min-[420px]:grid-cols-2 lg:grid-cols-4" data-section="totals">
            <?php foreach ($cards as $metric => $card): ?>
                <?= view('components/metric-card', [
                    'label'      => $card['label'],
                    'value'      => $card['value'],
                    'detail'     => $card['detail'],
                    'icon'       => $card['icon'],
                    'tone'       => $card['tone'] ?? 'neutral',
                    'extra_html' => '<div class="mt-auto flex flex-col gap-1" data-trend="' . esc($metric, 'attr') . '">' . $trendHtml($metric, $card) . '</div>',
                ], ['saveData' => false]) ?>
            <?php endforeach; ?>
        </div>

        <section class="flex flex-col gap-4 rounded-2xl border border-gray-100 bg-white p-5" aria-labelledby="compare-heading" data-section="compare">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 id="compare-heading" class="text-sm font-semibold text-[#1A1C1E]">Compare</h2>
                <div class="flex flex-wrap items-center gap-2 text-xs">
                    <?php if (count($compareModes) > 1): ?>
                        <div class="flex flex-wrap items-center gap-1" role="group" aria-label="Compare by">
                            <?php foreach ($compareModes as $mode => $label): ?>
                                <a href="<?= esc($link(['compare' => $mode, 'sort' => null, 'dir' => null])) ?>" <?= $filters->compare === $mode ? 'aria-current="true"' : '' ?> class="<?= $pill($filters->compare === $mode) ?>"><?= esc($label) ?></a>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                    <?= view('components/button', ['label' => 'Show as table', 'variant' => 'outline', 'size' => 'sm', 'attrs' => ['data-compare-toggle' => true, 'aria-pressed' => 'false', 'aria-controls' => 'compare-table']], ['saveData' => false]) ?>
                </div>
            </div>

            <div class="flex flex-col gap-3" id="compare-chart" data-compare-chart>
                <div class="flex flex-wrap items-center gap-1 text-xs" role="group" aria-label="Measure">
                    <?php foreach ($metrics as $metric => $label): ?>
                        <a href="<?= esc($link(['metric' => $metric])) ?>" <?= $filters->metric === $metric ? 'aria-current="true"' : '' ?> class="<?= $pill($filters->metric === $metric) ?>"><?= esc($label) ?></a>
                    <?php endforeach; ?>
                </div>

                <figure class="flex flex-col gap-2">
                    <figcaption class="text-xs text-neutral"><?= esc($metrics[$filters->metric]) ?> per <?= esc($groupWord) ?><?= $filters->metric === 'completion' ? ': the share of learning items finished.' : '.' ?></figcaption>
                    <?php if ($groups === []): ?>
                        <p class="py-6 text-center text-sm text-neutral">Nothing to compare in this scope.</p>
                    <?php else: ?>
                        <ul class="flex flex-col gap-2.5">
                            <?php foreach ($groups as $i => $group): ?>
                                <?php $value = $chartValues[$i]; $width = $value === null ? 0 : round(min(100, $value / $chartMax * 100), 1); ?>
                                <li class="grid grid-cols-[minmax(0,1fr)_auto] items-center gap-x-3 gap-y-1 text-sm sm:grid-cols-[minmax(0,12rem)_minmax(0,1fr)_4.5rem]" data-compare-bar="<?= (int) $group['id'] ?>">
                                    <span class="truncate text-[#1A1C1E]" title="<?= esc((string) $group['name'], 'attr') ?>"><?= esc((string) $group['name']) ?></span>
                                    <span class="order-last col-span-2 block overflow-hidden rounded-full sm:order-none sm:col-span-1">
                                        <svg class="block h-2.5 w-full" viewBox="0 0 100 10" preserveAspectRatio="none" aria-hidden="true" focusable="false">
                                            <rect class="text-neutral-tint" fill="currentColor" width="100" height="10"/>
                                            <rect class="<?= $filters->metric === 'completion' || $filters->metric === 'courses' ? 'text-brand' : 'text-warn' ?>" fill="currentColor" width="<?= $width ?>" height="10"/>
                                        </svg>
                                    </span>
                                    <span class="text-right font-semibold tabular-nums text-[#1A1C1E]"><?= esc($filters->metric === 'completion' ? $percent($value) : $number($value)) ?></span>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </figure>
            </div>

            <?php // The chart's table (the accessible alternative), behind "Show as table": the one data-table, so a phone gets its rows. ?>
            <div id="compare-table" hidden data-college-comparison>
                <?= view('components/data-table', [
                    'id'      => 'compare',
                    'caption' => 'Figures per ' . $groupWord,
                    'sort'    => $filters->sort,
                    'dir'     => $filters->dir,
                    'sortUrl' => static fn (string $column): string => $sortLink($column),
                    'columns' => array_map(static fn (string $key, string $label): array => ['key' => $key, 'label' => $label, 'sortable' => true] + ($key === 'name' ? ['role' => 'primary'] : ($key === 'students' ? ['role' => 'secondary'] : [])), array_keys($columns), $columns),
                    'rows'    => array_map(static function (array $group) use ($groupLink, $filters, $percent, $duration, $when): array {
                        $name = esc($group['name']);

                        if (($href = $groupLink($group)) !== null) {
                            $name = '<a ' . ($filters->compare === 'program' ? 'data-program-link' : 'data-course-comparison-link') . ' class="text-brand hover:underline pointer-coarse:inline-flex pointer-coarse:min-h-11 pointer-coarse:min-w-11 pointer-coarse:items-center" href="' . esc($href, 'attr') . '">' . $name . '</a>';
                        }

                        if (! empty($group['context'])) {
                            $name .= '<span class="block text-xs font-normal text-neutral">' . esc($group['context']) . '</span>';
                        }

                        $name = '<span data-compare-row="' . (int) $group['id'] . '">' . $name . '</span>';

                        return [
                            'id'    => (int) $group['id'],
                            'label' => (string) $group['name'],
                            'cells' => [
                                'name'             => ['html' => $name],
                                'students'         => number_format((int) $group['students']),
                                'completion'       => $percent($group['completion']),
                                'average_grade'    => $percent($group['average_grade']),
                                'grading_progress' => $percent($group['grading_progress']),
                                'turnaround'       => $duration($group['turnaround']),
                                // Work handed in past the overdue days and not graded yet (what Needs you counts).
                                'overdue_grading'  => (int) ($group['overdue_grading'] ?? 0) > 0
                                    ? ['html' => '<span class="font-semibold text-warn" data-overdue-grading>' . (int) $group['overdue_grading'] . '</span>']
                                    : '0',
                                'at_risk'          => (string) $group['at_risk'],
                                'inactive'         => (string) $group['inactive'],
                                'last_activity'    => $when($group['last_activity']),
                            ],
                        ];
                    }, $groups),
                ], ['saveData' => false]) ?>
            </div>
        </section>

        <div
            id="monitor-program-charts"
            class="grid grid-cols-1 gap-5 lg:grid-cols-2"
            data-grade-distribution="<?= esc(json_encode($gradeDistribution), 'attr') ?>"
            data-instructor-activity="<?= esc(json_encode(array_map(static fn (array $i) => ['label' => $i['name'], 'content' => $i['content_updates'], 'announcements' => $i['announcements']], $instructorActivity)), 'attr') ?>">
            <div class="min-w-0 rounded-2xl border border-gray-100 bg-white p-5">
                <p class="text-sm font-semibold text-[#1A1C1E]">Grade distribution</p>
                <p class="mb-3 text-xs text-neutral">Students per grade band.</p>
                <div class="relative h-64"><canvas id="monitor-program-grade-chart" class="max-w-full" role="img" aria-label="Students per grade band: <?= esc(implode(', ', array_map(static fn ($band, $n) => $band . ': ' . $n, array_keys($gradeDistribution), $gradeDistribution)), 'attr') ?>"></canvas></div>
            </div>
            <div class="min-w-0 rounded-2xl border border-gray-100 bg-white p-5">
                <p class="text-sm font-semibold text-[#1A1C1E]">Instructor activity</p>
                <p class="mb-3 text-xs text-neutral">Content updates and announcements per instructor in the chosen period.</p>
                <?php if ($instructorActivity === []): ?>
                    <p class="py-10 text-center text-sm text-neutral" data-instructor-activity-empty>No instructors teach in this scope yet.</p>
                <?php else: ?>
                    <div class="relative h-64"><canvas id="monitor-program-activity-chart" class="max-w-full" role="img" aria-label="Content updates and announcements per instructor"></canvas></div>
                <?php endif; ?>
            </div>
        </div>

        <section class="flex flex-col gap-3" aria-labelledby="risk-heading" data-section="at-risk">
            <h2 id="risk-heading" class="text-sm font-semibold text-[#1A1C1E]">At-risk students</h2>
            <?= view('components/data-table', [
                'id'         => 'at-risk',
                'caption'    => 'Students behind or silent, with their section',
                'emptyTitle' => 'Nobody is at risk right now',
                'emptyText'  => 'Students who fall behind or go silent appear here.',
                'emptyIcon'  => 'check',
                'columns'    => [
                    ['key' => 'student', 'label' => 'Student', 'role' => 'primary'],
                    ['key' => 'course', 'label' => 'Section', 'role' => 'secondary'],
                    ['key' => 'reason', 'label' => 'Why', 'role' => 'status'],
                ],
                'rows' => array_map(static fn (array $student): array => [
                    'id'      => (int) $student['offering_id'] . '-' . (int) $student['student_id'],
                    'label'   => (string) $student['name'],
                    'person'  => $avatars[(int) ($student['student_id'] ?? 0)] ?? null,
                    'cells'   => [
                        'student' => ['html' => '<a class="font-semibold text-brand hover:underline pointer-coarse:inline-flex pointer-coarse:min-h-11 pointer-coarse:items-center" href="' . esc(site_url($courseBase . '/courses/' . $student['offering_id'] . '/' . ($student['slug'] ?? 'course')), 'attr') . '">' . esc((string) $student['name']) . '</a>'],
                        'course'  => trim($student['course_code'] . ' ' . $student['section_code']),
                        'reason'  => ['html' => view('components/status-badge', $student['reason'] === 'inactive'
                            ? ['label' => $student['days_since'] === null ? 'Never active' : $student['days_since'] . ' days silent', 'tone' => 'danger', 'icon' => 'time-mono']
                            : ['label' => $student['progress'] . '% complete', 'tone' => 'warning', 'icon' => 'attention'], ['saveData' => false])],
                    ],
                    'actions' => '<a data-follow-up-link class="inline-flex items-center justify-center pointer-coarse:min-h-11 pointer-coarse:min-w-11 text-xs font-semibold text-brand hover:underline" href="' . esc(site_url('follow-ups') . '?' . http_build_query(['tab' => $courseBase, 'offering' => (int) $student['offering_id'], 'student' => (int) $student['student_id'], 'reason' => 'at_risk']), 'attr') . '">Follow up</a>',
                ], $atRisk),
            ], ['saveData' => false]) ?>
        </section>

        <section class="flex flex-col gap-3" aria-labelledby="audit-heading" data-section="audit">
            <div class="flex flex-col gap-0.5">
                <h2 id="audit-heading" class="text-sm font-semibold text-[#1A1C1E]">Recent activity</h2>
                <p class="text-xs text-neutral"><?= $isDean ? "What chairpersons changed in your college's courses: who, what, when and as which role." : 'What you changed in your programs\' courses, newest first.' ?></p>
            </div>

            <?php if ($audit['rows'] === []): ?>
                <p class="text-sm text-neutral" data-audit-empty>No changes recorded<?= $narrowed ? ' for these filters' : ' yet' ?>.</p>
            <?php else: ?>
                <?php // components/data-table: phone rows (What over Who and Course), Acting as and When in the row sheet. ?>
                <?= view('components/data-table', [
                    'id'      => 'audit-log',
                    'caption' => 'Recent changes in these courses, newest first',
                    'avatar'  => false,
                    'columns' => [
                        ['key' => 'who', 'label' => 'Who', 'role' => 'status', 'class' => 'max-md:text-xs'],
                        ['key' => 'what', 'label' => 'What', 'role' => 'primary'],
                        ['key' => 'course', 'label' => 'Course', 'role' => 'secondary'],
                        ['key' => 'acting', 'label' => 'Acting as'],
                        ['key' => 'when', 'label' => 'When'],
                    ],
                    'rows' => array_map(static fn (array $entry): array => [
                        'id'    => $entry['id'] ?? null,
                        'label' => $entry['description'] . ', ' . ($entry['actor'] ?? '—') . ', ' . $entry['created_at'],
                        'cells' => [
                            'who'    => ['html' => (isset($avatars[(int) ($entry['actor_id'] ?? 0)])
                                ? '<span class="mr-2 inline-flex align-middle">' . view('components/avatar', $avatars[(int) $entry['actor_id']] + ['size' => 'xs', 'decorative' => true], ['saveData' => false]) . '</span>'
                                : '') . esc((string) ($entry['actor'] ?? '—'))],
                            // The hook sits in a cell the row sheet never copies, so each entry is counted once. The hidden
                            // words name the ⋯ button "Details for <what>, <who>, <when>" (data-table names it after this cell).
                            'what'   => ['html' => '<span data-audit-entry title="' . esc((string) $entry['description'], 'attr') . '">' . esc((string) $entry['description']) . '</span>'
                                . '<span class="sr-only">, ' . esc((string) ($entry['actor'] ?? '—')) . ', ' . esc((string) $entry['created_at']) . '</span>'],
                            'course' => $entry['offering_id'] !== null && $entry['slug'] !== null
                                ? ['html' => '<a class="font-semibold text-brand hover:underline pointer-coarse:inline-flex pointer-coarse:min-h-11 pointer-coarse:min-w-11 pointer-coarse:items-center" href="' . esc(site_url($courseBase . '/courses/' . $entry['offering_id'] . '/' . $entry['slug']), 'attr') . '">' . esc((string) $entry['course_code']) . ' ' . esc((string) $entry['section_code']) . '</a>']
                                : '—',
                            'acting' => ucfirst((string) ($entry['acting_role'] ?? '—')),
                            'when'   => (string) $entry['created_at'],
                        ],
                    ], $audit['rows']),
                ], ['saveData' => false]) ?>

                <nav class="flex items-center justify-between text-sm" aria-label="Recent activity pages">
                    <span class="text-gray-600">Page <?= esc((string) $auditPage) ?> of <?= esc((string) $auditPages) ?> · <?= esc(number_format($audit['total'])) ?> in all</span>
                    <span class="flex gap-3">
                        <?php if ($auditPage > 1): ?>
                            <a class="font-semibold text-brand hover:underline pointer-coarse:inline-flex pointer-coarse:min-h-11 pointer-coarse:min-w-11 pointer-coarse:items-center" href="<?= esc($link(['audit_page' => $auditPage > 2 ? $auditPage - 1 : null])) ?>">Previous</a>
                        <?php endif; ?>
                        <?php if ($auditPage < $auditPages): ?>
                            <a class="font-semibold text-brand hover:underline pointer-coarse:inline-flex pointer-coarse:min-h-11 pointer-coarse:min-w-11 pointer-coarse:items-center" href="<?= esc($link(['audit_page' => $auditPage + 1])) ?>">Next</a>
                        <?php endif; ?>
                    </span>
                </nav>
            <?php endif; ?>
        </section>

    <?php endif; ?>

</div>

<?php endif; ?>

</div>

<?= $this->endSection() ?>
