<?php
/**
 * The institution's reports.
 *
 * @var array<string, mixed>                        $reportData
 * @var array<string, mixed>                        $reportOptions
 * @var \App\Services\Courses\MonitorProgramFilters $reportFilters
 * @var ?int                                        $reportCollege
 * @var ?int                                        $reportProgram
 * @var string                                      $reportSort
 * @var string                                      $reportDir
 * @var array<string, string>                       $reportExports
 * @var string                                      $reportTab      overview, courses or at-risk
 * @var bool                                        $loadError      the report could not be loaded ($reportData and $reportOptions are null)
 */
$base      = 'institution/reports';
$f         = $reportFilters;
$loadError = $loadError ?? false;
$d         = $reportData ?? ['rows' => [], 'comparison' => [], 'atRisk' => [], 'distribution' => []];
$reportOptions ??= ['terms' => [], 'colleges' => [], 'programs' => []];

$second = 'rounded-full border border-brand bg-white px-4 py-1.5 text-sm font-semibold text-brand transition hover:bg-brand-tint focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand/50';

$filtered = $f->isFiltered() || $reportCollege !== null || $reportProgram !== null;

$query = array_filter(array_merge($f->toQuery(), ['college' => $reportCollege, 'program' => $reportProgram]), static fn ($v): bool => $v !== null && $v !== '');

$sortUrl = static fn (string $column, string $next): string => site_url($base . '/courses') . '?' . http_build_query(array_merge($query, ['sort' => $column, 'dir' => $next]));

$termOptions = ['' => 'Any term'];

foreach ($reportOptions['terms'] as $t) {
    $termOptions[(string) $t['id']] = $t['name'] . ' ' . $t['academic_year'];
}

$collegeOptions = ['' => 'Any college'];

foreach ($reportOptions['colleges'] as $dep) {
    $collegeOptions[(string) $dep['id']] = $dep['name'];
}

$programOptions = ['' => 'Any program'];

foreach ($reportOptions['programs'] as $p) {
    if ($reportCollege === null || (int) $p['college_id'] === $reportCollege) {
        $programOptions[(string) $p['id']] = $p['code'] . ' · ' . $p['name'];
    }
}

$courseRows = [];

foreach ($d['comparison'] as $c) {
    $courseRows[] = [
        'id'    => $c['offering_id'],
        'label' => $c['course_code'] . ' ' . $c['section_code'],
        'cells' => [
            'course_code'  => ['html' => '<a class="font-semibold text-brand hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand/50 rounded" href="' . esc(site_url($base . '/offerings/' . $c['offering_id']) . ($f->isFiltered() ? '?' . http_build_query($f->toQuery()) : '')) . '">'
                . esc($c['course_code']) . ' ' . esc($c['section_code']) . '</a><span class="block text-xs text-neutral">' . esc($c['course_title']) . '</span>'],
            'program'      => $c['program_name'],
            'instructor'   => $c['instructor_name'] ?? 'No instructor',
            'enrolled'     => (string) $c['enrolled'],
            'completion_percentage' => $c['completion_percentage'] === null ? '—' : $c['completion_percentage'] . '%',
            'average_percentage'    => $c['average_percentage'] === null ? '—' : $c['average_percentage'] . '%',
            'avg_grading_turnaround_hours' => $c['avg_grading_turnaround_hours'] === null ? '—' : $c['avg_grading_turnaround_hours'] . ' h',
        ],
    ];
}

$riskRows = [];

foreach (array_slice($d['atRisk'], 0, 25) as $i => $s) {
    $riskRows[] = [
        'id'    => $i,
        'label' => $s['name'],
        'cells' => [
            'name'   => $s['name'],
            'course' => ['html' => '<a class="font-semibold text-brand hover:underline rounded focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand/50" href="' . esc(site_url($base . '/offerings/' . $s['offering_id'])) . '">' . esc($s['course_code']) . ' ' . esc($s['section_code']) . '</a>'],
            'why'    => ['html' => view('components/status-badge', ['label' => $s['reason'] === 'inactive' ? 'No recent activity' : 'Behind', 'tone' => $s['reason'] === 'inactive' ? 'danger' : 'warning'], ['saveData' => false])],
            'progress' => $s['progress'] . '%',
            'last'   => $s['days_since'] === null ? 'Never' : $s['days_since'] . ' days ago',
        ],
    ];
}

$tabs = [
    ['key' => 'overview', 'label' => 'Overview', 'path' => ''],
    ['key' => 'courses', 'label' => 'Courses', 'path' => '/courses'],
    ['key' => 'at-risk', 'label' => 'Students at risk', 'path' => '/at-risk', 'count' => count($d['atRisk']) ?: null],
];

$here = site_url($base . ($reportTab === 'overview' ? '' : '/' . $reportTab));

$tabQuery = $query === [] ? '' : '?' . http_build_query($query);

$maxBucket = max([1, ...array_values($d['distribution'])]);
$gradedAny = array_sum($d['distribution']) > 0;
?>

<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>

<div class="py-3">

<?php // The way back stays on the background, above the panel, not in the box. ?>
<?= view('components/back-link', ['backUrl' => site_url('/'), 'backLabel' => 'Back to home'], ['saveData' => false]) ?>

<div class="flex flex-col gap-6 rounded-3xl bg-white p-5 shadow-sm sm:p-8" data-page-panel>

    <?= view('components/page-head', [
        'title'       => 'Reports',
        'icon'        => 'score',
        'description' => 'How your courses are doing: enrolment, grades, grading and who needs attention.',
        // One menu for the four CSVs; each is the same scope as the page (the filters travel in the link). Nothing to export when nothing loaded.
        'actions'     => $loadError ? '' : '<details class="relative" data-menu><summary class="' . $second . ' flex cursor-pointer list-none items-center gap-2 pointer-coarse:min-h-11">Export CSV <span aria-hidden="true">&#9662;</span></summary>'
            . '<div class="absolute right-0 z-20 mt-2 flex w-64 flex-col rounded-2xl border border-gray-200 bg-white p-1.5 shadow-lg">'
            . implode('', array_map(
                static fn (string $kind, string $label): string => '<a class="flex items-center rounded-lg px-3 py-2 pointer-coarse:min-h-11 text-sm text-gray-900 transition hover:bg-brand-tint focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand/50" href="' . esc(site_url($base . '/export/' . $kind) . $tabQuery) . '" data-export="' . esc($kind) . '">' . esc($label) . ' (CSV)</a>',
                array_keys($reportExports),
                array_values($reportExports),
            ))
            . '</div></details>',
    ], ['saveData' => false]) ?>

    <?= view('components/tabs', ['ariaLabel' => 'Reports', 'tabs' => array_map(
        static fn (array $t): array => [
            'label'  => $t['label'],
            'href'   => site_url($base . $t['path']) . $tabQuery,
            'active' => $t['key'] === $reportTab,
            'count'  => $t['count'] ?? null,
        ],
        $tabs,
    )], ['saveData' => false]) ?>

    <?php if ($loadError): ?>

        <?= view('components/error-state', [
            'title'    => 'We could not load the reports',
            'text'     => 'Something went wrong on our side. Try again in a moment.',
            'retryUrl' => $here . $tabQuery,
        ], ['saveData' => false]) ?>

    <?php else: ?>

    <?= view('components/toolbar', [
        'surface'  => 'tinted', // on the page's white panel a white card would not stand out
        'inline'   => true,
        'action'   => $here,
        'filtered' => $filtered,
        'fields'   => [
            ['type' => 'select', 'name' => 'term', 'label' => 'Term', 'options' => $termOptions, 'value' => $f->termId !== null ? (string) $f->termId : ''],
            ['type' => 'select', 'name' => 'college', 'label' => 'College', 'options' => $collegeOptions, 'value' => $reportCollege !== null ? (string) $reportCollege : ''],
            ['type' => 'select', 'name' => 'program', 'label' => 'Program', 'options' => $programOptions, 'value' => $reportProgram !== null ? (string) $reportProgram : '', 'attrs' => ['data-programs' => json_encode($reportOptions['programs'], JSON_UNESCAPED_UNICODE)]],
            ['type' => 'date', 'name' => 'from', 'label' => 'Activity from', 'value' => (string) $f->from],
            ['type' => 'date', 'name' => 'to', 'label' => 'Activity to', 'value' => (string) $f->to],
        ],
    ], ['saveData' => false]) ?>

    <?php if ($d['rows'] === []): ?>

        <div class="rounded-2xl border border-gray-200 bg-gray-50">
            <?= view('components/empty-state', [
                'icon'  => 'score',
                'title' => $filtered ? 'No courses match these filters' : 'No courses to report on yet',
                'text'  => $filtered ? 'Try a different term, college or program.' : 'Reports fill in as offerings, enrolments and grades are added.',
            ], ['saveData' => false]) ?>
        </div>

    <?php else: ?>

        <?php if ($reportTab === 'overview'): ?>

            <?php // The numbers and the grade picture scroll together when the screen is short (lg and up). ?>
            <div class="flex flex-col gap-6" data-panel-scroll>

        <div class="grid grid-cols-2 gap-4 lg:grid-cols-5" data-report-totals>
            <?= view('components/metric-card', ['label' => 'Courses', 'value' => (string) $d['snapshot']['courses'], 'icon' => 'hat', 'tone' => 'neutral'], ['saveData' => false]) ?>
            <?= view('components/metric-card', ['label' => 'Instructors', 'value' => (string) $d['snapshot']['instructors'], 'icon' => 'user', 'tone' => 'neutral'], ['saveData' => false]) ?>
            <?= view('components/metric-card', ['label' => 'Students', 'value' => number_format($d['snapshot']['students']), 'icon' => 'user', 'tone' => 'neutral'], ['saveData' => false]) ?>
            <?= view('components/metric-card', ['label' => 'Need attention', 'value' => (string) count($d['atRisk']), 'icon' => 'attention', 'tone' => $d['atRisk'] === [] ? 'success' : 'warning', 'detail' => 'No recent activity, or behind'], ['saveData' => false]) ?>
            <?= view('components/metric-card', ['label' => 'Graded', 'value' => $d['grading']['percent'] === null ? '—' : $d['grading']['percent'] . '%', 'icon' => 'grades', 'tone' => 'neutral', 'detail' => $d['grading']['turnaround'] === null ? 'Published grades only' : 'Typically ' . $d['grading']['turnaround'] . ' h to grade'], ['saveData' => false]) ?>
        </div>


        <section class="@container rounded-2xl border border-gray-200 bg-gray-50 p-6 shadow-md" aria-labelledby="distribution" data-report-distribution>
            <div class="flex flex-wrap items-baseline justify-between gap-2">
                <h2 id="distribution" class="text-sm font-bold text-brand">Grade distribution</h2>
                <?php if ($d['grading']['average'] !== null): ?>
                    <span class="text-xs text-neutral">Average <?= esc((string) $d['grading']['average']) ?>%</span>
                <?php endif; ?>
            </div>

            <?php if (! $gradedAny): ?>
                <p class="mt-3 text-sm text-neutral">No published grades yet in these courses.</p>
            <?php else: ?>
                <ul class="mt-4 flex flex-col gap-2">
                    <?php foreach ($d['distribution'] as $bucket => $count): ?>
                        <li class="flex items-center gap-3 text-sm">
                            <span class="w-12 shrink-0 text-xs font-semibold text-neutral @xs:w-16"><?= esc((string) $bucket) ?></span>
                            <span class="h-3 flex-1 overflow-hidden rounded-full bg-gray-100" role="presentation">
                                <span class="block h-full rounded-full bg-brand" style="width: <?= (int) round($count / $maxBucket * 100) ?>%"></span>
                            </span>
                            <span class="w-10 shrink-0 text-right text-xs font-semibold text-gray-900" data-bucket="<?= esc((string) $bucket) ?>"><?= esc((string) $count) ?></span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>


                <div class="grid gap-4 sm:grid-cols-2">
                    <a class="flex flex-col gap-1 rounded-2xl border border-gray-200 bg-white p-5 transition hover:border-brand/40 hover:bg-brand-tint focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand/50" href="<?= esc(site_url($base . '/courses') . $tabQuery) ?>" data-report-link="courses">
                        <span class="text-sm font-bold text-brand">Courses compared</span>
                        <span class="text-sm text-neutral">Enrolment, completion, average grade and grading time for every course.</span>
                        <span class="mt-2 text-sm font-semibold text-brand">See all courses &rarr;</span>
                    </a>
                    <a class="flex flex-col gap-1 rounded-2xl border border-gray-200 bg-white p-5 transition hover:border-brand/40 hover:bg-brand-tint focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand/50" href="<?= esc(site_url($base . '/at-risk') . $tabQuery) ?>" data-report-link="at-risk">
                        <span class="text-sm font-bold text-brand">Students who need attention</span>
                        <span class="text-sm text-neutral">Students who have gone quiet or are falling behind.</span>
                        <span class="mt-2 text-sm font-semibold text-brand">See the students &rarr;</span>
                    </a>
                    <a class="flex flex-col gap-1 rounded-2xl border border-gray-200 bg-white p-5 transition hover:border-brand/40 hover:bg-brand-tint focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand/50 sm:col-span-2" href="<?= esc(site_url($base . '/role-conflicts')) ?>" data-report-link="role-conflicts">
                        <span class="text-sm font-bold text-brand">Role conflicts</span>
                        <span class="text-sm text-neutral">People enrolled in a section they also teach, chair or lead.</span>
                        <span class="mt-2 text-sm font-semibold text-brand">See the list &rarr;</span>
                    </a>
                </div>

            </div>

        <?php elseif ($reportTab === 'courses'): ?>

            <?php // Only the rows scroll, under their heading row (lg and up). ?>
            <div class="flex flex-col gap-3" data-panel-scroll="inner">

            <h2 id="courses-heading" class="text-sm font-bold text-brand">Courses compared</h2>

            <?= view('components/data-table', [
                'caption' => 'Courses compared',
                'columns' => [
                    ['key' => 'course_code', 'label' => 'Course', 'sortable' => true],
                    ['key' => 'program', 'label' => 'Program'],
                    ['key' => 'instructor', 'label' => 'Instructor'],
                    ['key' => 'enrolled', 'label' => 'Enrolled', 'sortable' => true],
                    ['key' => 'completion_percentage', 'label' => 'Completion', 'sortable' => true],
                    ['key' => 'average_percentage', 'label' => 'Average grade', 'sortable' => true],
                    ['key' => 'avg_grading_turnaround_hours', 'label' => 'Grading time', 'sortable' => true, 'priority' => 2],
                ],
                'rows'    => $courseRows,
                'fill'    => true,
                'sort'    => $reportSort,
                'dir'     => $reportDir,
                'sortUrl' => $sortUrl,
            ], ['saveData' => false]) ?>


            </div>

        <?php else: ?>

            <?php // Only the rows scroll, under their heading row (lg and up). ?>
            <div class="flex flex-col gap-3" data-panel-scroll="inner" data-report-at-risk>

            <div class="flex flex-wrap items-baseline justify-between gap-2">
                <h2 id="risk-heading" class="text-sm font-bold text-brand">Students who need attention</h2>
                <?php if (count($d['atRisk']) > 25): ?>
                    <span class="text-xs text-neutral">The 25 who have been silent longest, of <?= esc((string) count($d['atRisk'])) ?>. The export has everyone.</span>
                <?php endif; ?>
            </div>

            <?= view('components/data-table', [
                'caption'    => 'Students who need attention',
                'columns'    => [
                    ['key' => 'name', 'label' => 'Student'],
                    ['key' => 'course', 'label' => 'Course'],
                    ['key' => 'why', 'label' => 'Why'],
                    ['key' => 'progress', 'label' => 'Progress'],
                    ['key' => 'last', 'label' => 'Last activity'],
                ],
                'rows'       => $riskRows,
                'fill'       => true,
                'emptyIcon'  => 'check',
                'emptyTitle' => 'Nobody needs attention',
                'emptyText'  => 'Every student in these courses has been active and is keeping up.',
            ], ['saveData' => false]) ?>


            </div>

        <?php endif; ?>

    <?php endif; ?>

    <?php endif; ?>

</div>

</div>

<?= $this->endSection() ?>
