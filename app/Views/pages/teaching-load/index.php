<?php
/**
 * The one Teaching load page (D31): each instructor of the dean's college (College tab) or of the departments a
 * chairperson chairs (Department tab) with what they carry in a term. Tabs only with both. View only. An
 * instructor carrying the institution's high-load number of units or more is marked. The name opens the
 * instructor's own page, which lists their sections.
 *
 * @var list<array<string, string>> $blocks
 * @var string|null $tabKey   college|department, null when no tab is open to this person
 * @var string|null $blocked  no-role|no-college|no-department
 * @var App\Services\Courses\TeachingLoadFilters $filters
 * @var list<array<string, mixed>> $instructors
 * @var list<array<string, mixed>> $terms
 * @var list<array<string, mixed>> $departments
 * @var int $highLoadUnits
 * @var array<int, array> $loadAvatars AvatarData::forViewer() entries by instructor id
 */
$blocks  = $blocks ?? [];
$tabKey  = $tabKey ?? 'college';
$blocked = $blocked ?? null;
$isDean  = $tabKey === 'college';
$base    = site_url('teaching-load');
// Every link of the page stays on its tab.
$at = static fn (string $path, array $query = []): string => $path . '?' . http_build_query(['tab' => $tabKey] + $query);

$units = static fn (float $value): string => rtrim(rtrim(number_format($value, 1), '0'), '.');

$duration = static function (?float $hours): string {
    if ($hours === null) {
        return '—';
    }

    return $hours < 24 ? rtrim(rtrim(number_format($hours, 1), '0'), '.') . ' h' : rtrim(rtrim(number_format($hours / 24, 1), '0'), '.') . ' days';
};

$termOptions = [];

foreach ($terms as $t) {
    $termOptions[(string) $t['id']] = $t['name'] . ' (' . $t['academic_year'] . ')';
}

$departmentOptions = ['' => 'Any department'];

foreach ($departments as $sd) {
    $departmentOptions[(string) $sd['id']] = (string) $sd['name'];
}

$carry = $filters->toQuery(['sort' => null, 'dir' => null]);

$rows = [];

foreach ($instructors as $i) {
    $rows[] = [
        'id'     => (int) $i['id'],
        'person' => ($loadAvatars ?? [])[(int) $i['id']] ?? null,
        'cells'  => [
            'name'       => ['html' => '<a class="font-semibold text-brand hover:underline pointer-coarse:inline-flex pointer-coarse:min-h-11 pointer-coarse:min-w-11 pointer-coarse:items-center" href="' . esc($at($base . '/' . (int) $i['id'], array_filter(['term' => $term]))) . '">' . esc($i['name']) . '</a>'
                . ($i['high_load'] ? '<span class="mt-1 block">' . view('components/status-badge', ['label' => 'High load', 'tone' => 'warning', 'icon' => 'attention'], ['saveData' => false]) . '</span>' : '')],
            'sections'   => (string) $i['sections'],
            'students'   => number_format((int) $i['students']),
            'units'      => $units((float) $i['units']),
            'ungraded'   => (string) $i['ungraded'],
            'turnaround' => $duration($i['turnaround']),
        ],
    ];
}

$columns = [
    ['key' => 'name', 'label' => 'Instructor', 'sortable' => true],
    ['key' => 'sections', 'label' => 'Sections', 'sortable' => true],
    ['key' => 'students', 'label' => 'Students', 'sortable' => true],
    ['key' => 'units', 'label' => 'Units', 'sortable' => true],
    ['key' => 'ungraded', 'label' => 'Waiting to be graded', 'sortable' => true],
    ['key' => 'turnaround', 'label' => 'Grading turnaround', 'sortable' => true],
];

$sortUrl = static fn (string $column, string $next): string => $at($base, $carry + ['sort' => $column, 'dir' => $next]);

$scopeWords = $isDean ? 'your college' : 'the departments you chair';

$description = $blocked !== null
    ? 'What each instructor teaches in a term.'
    : 'What each instructor in ' . $scopeWords . ' teaches in a term. You can look, not change. A high load is ' . $highLoadUnits . ' units or more; your institution sets that number.';

// The CSV is part of the dean's college report (college.monitor); the chairperson's tab has none.
$actions = $isDean && $blocked === null && ! $loadError
    ? view('components/button', ['label' => 'Download CSV', 'href' => site_url('dean/reports/export/teaching-load') . '?' . http_build_query($filters->toQuery(['term' => $term])), 'attrs' => ['data-export' => 'csv']], ['saveData' => false])
    : '';
?>

<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>

<div class="py-3">

<?php // The way back stays on the background, above the panel, not in the box. ?>
<?= view('components/back-link', ['backUrl' => site_url('/'), 'backLabel' => 'Back to dashboard'], ['saveData' => false]) ?>

<div class="flex flex-col gap-6 rounded-3xl bg-white p-5 shadow-sm sm:p-8" data-page-panel>

    <?= view('components/page-head', [
        'title'       => 'Teaching load',
        'icon'        => 'modules',
        'description' => $description,
        'actions'     => $actions,
    ], ['saveData' => false]) ?>

    <?= view('components/page-blocks', ['blocks' => $blocks, 'active' => $tabKey, 'ariaLabel' => 'Teaching load'], ['saveData' => false]) ?>

    <?php if ($blocked === 'no-role'): ?>

        <?= view('components/empty-state', [
            'icon'  => 'modules',
            'title' => 'Nothing to show here',
            'text'  => "Teaching load shows a dean their college's instructors and a chairperson their department's. Your institution's administrator assigns those roles and what they may do.",
        ], ['saveData' => false]) ?>

    <?php elseif ($blocked === 'no-college'): ?>

        <?= view('components/empty-state', [
            'icon'  => 'info',
            'title' => 'You are not assigned to a college yet',
            'text'  => "Your institution's administrator assigns a dean to a college. Once that is done, its instructors appear here.",
        ], ['saveData' => false]) ?>

    <?php elseif ($blocked === 'no-department'): ?>

        <?= view('components/empty-state', [
            'icon'  => 'info',
            'title' => 'You do not chair a department yet',
            'text'  => "Your institution's administrator assigns chairpersons to departments. Once that is done, its instructors appear here.",
        ], ['saveData' => false]) ?>

    <?php else: ?>

        <?php
        $fields = [['type' => 'select', 'name' => 'term', 'label' => 'Term', 'options' => $termOptions === [] ? ['' => 'No terms yet'] : $termOptions, 'value' => (string) ($term ?? '')]];

        // A chairperson of one department has nothing to pick between.
        if ($isDean || count($departments) > 1) {
            $fields[] = ['type' => 'select', 'name' => 'department', 'label' => 'Department', 'options' => $departmentOptions, 'value' => (string) ($filters->departmentId ?? '')];
        }
        ?>
        <?= view('components/toolbar', [
            'action'   => $base,
            'surface'  => 'tinted', // it sits on the page's white panel, where a white card would not stand out
            'filtered' => $filters->departmentId !== null,
            'clearUrl' => $at($base, array_filter(['term' => $term])),
            'hidden'   => ['tab' => $tabKey] + $filters->toQuery(['term' => null, 'department' => null]),
            'fields'   => $fields,
        ], ['saveData' => false]) ?>

        <?php if ($loadError): ?>

            <?= view('components/error-state', [
                'title'    => 'We could not load the teaching load',
                'text'     => 'Something went wrong on our side. Nothing has been lost.',
                'retryUrl' => $at($base, $filters->toQuery()),
            ], ['saveData' => false]) ?>

        <?php else: ?>

            <?= view('components/data-table', [
                'caption'    => 'Teaching load per instructor',
                'columns'    => $columns,
                'rows'       => $rows,
                'sort'       => $filters->sort,
                'dir'        => $filters->dir,
                'sortUrl'    => $sortUrl,
                'emptyTitle' => $term === null ? 'No terms yet' : ($filters->departmentId !== null ? 'No instructors in this department' : 'No instructors teach this term'),
                'emptyText'  => $term === null
                    ? ($isDean ? 'When your college has' : 'When your departments have') . ' courses running in a term, the instructors appear here.'
                    : 'Instructors appear here once they are assigned to a section of ' . $scopeWords . '. Try another term above.',
                'emptyIcon'  => 'modules',
            ], ['saveData' => false]) ?>

        <?php endif; ?>

    <?php endif; ?>

</div>

</div>

<?= $this->endSection() ?>
