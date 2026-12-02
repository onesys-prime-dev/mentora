<?php
/**
 * One instructor's teaching load in a term: their totals and each section they teach in the tab's scope (the dean's
 * college, or the departments a chairperson chairs), every section opening in that role's own course view. View only.
 *
 * @var string|null $tabKey   college|department
 * @var string|null $blocked  no-role|no-college|no-department
 * @var string $backUrl
 * @var string $retryUrl
 * @var bool $loadError
 * @var array<string, mixed> $instructor
 * @var list<array<string, mixed>> $sections
 * @var list<array<string, mixed>> $terms
 * @var int $highLoadUnits
 */
$tabKey     = $tabKey ?? 'college';
$blocked    = $blocked ?? null;
$isDean     = $tabKey === 'college';
$courseBase = $isDean ? 'dean' : 'chairperson';
// The chairperson's course pages ask courses.view (as chairperson), more than this tab does: plain text without it.
$canOpen    = $isDean || (($user ?? null) !== null && (new \App\Services\Auth\RolePermissions())->allows($user, 'courses.view', 'chairperson'));
$scopeWords = $isDean ? 'your college' : 'the departments you chair';
$backUrl    = $backUrl ?? site_url('teaching-load?tab=' . $tabKey);
$loadError  = $loadError ?? false;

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

$rows = [];

foreach ($sections as $s) {
    $rows[] = [
        'id'    => (int) $s['offering_id'],
        'cells' => [
            'course'     => ['html' => ($canOpen
                ? '<a class="font-semibold text-brand hover:underline pointer-coarse:inline-flex pointer-coarse:min-h-11 pointer-coarse:min-w-11 pointer-coarse:items-center" href="' . esc(site_url($courseBase . '/courses/' . (int) $s['offering_id'] . '/' . $s['slug'])) . '">' . esc(trim($s['course_code'] . ' ' . $s['section_code'])) . '</a>'
                : '<span class="font-semibold">' . esc(trim($s['course_code'] . ' ' . $s['section_code'])) . '</span>') . '<span class="block text-xs text-neutral">' . esc((string) $s['course_title']) . '</span>'],
            // The phone row shows this column under the title: name the number there (the table header does it from md).
            'students'   => ['html' => count($s['student_ids']) . '<span class="md:hidden"> ' . (count($s['student_ids']) === 1 ? 'student' : 'students') . '</span>'],
            'units'      => $units((float) $s['units']),
            'ungraded'   => (string) $s['ungraded'],
            'turnaround' => $duration($s['turnaround']),
        ],
    ];
}

$columns = [
    ['key' => 'course', 'label' => 'Section'],
    ['key' => 'students', 'label' => 'Students'],
    ['key' => 'units', 'label' => 'Units'],
    ['key' => 'ungraded', 'label' => 'Waiting to be graded'],
    ['key' => 'turnaround', 'label' => 'Grading turnaround'],
];

$ready = $blocked === null && ! $loadError && isset($instructor['units']);
?>

<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>

<div class="py-3">

<?php // The way back stays on the background, above the panel, not in the box. ?>
<?= view('components/back-link', ['backUrl' => $backUrl, 'backLabel' => 'Back to teaching load'], ['saveData' => false]) ?>

<div class="flex flex-col gap-6 rounded-3xl bg-white p-5 shadow-sm sm:p-8" data-page-panel>

    <?= view('components/page-head', [
        'title'       => $ready ? (string) $instructor['name'] : 'Teaching load',
        'icon'        => 'user',
        'backUrl'     => null, // the back link sits above the panel; without this the page's own $backUrl leaks in
        'description' => 'Their sections in ' . $scopeWords . ' this term. You can look, not change.',
    ], ['saveData' => false]) ?>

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

    <?php elseif ($loadError): ?>

        <?= view('components/error-state', [
            'title'    => 'We could not load this teaching load',
            'text'     => 'Something went wrong on our side. Nothing has been lost.',
            'retryUrl' => $retryUrl ?? '',
        ], ['saveData' => false]) ?>

    <?php else: ?>

        <?php if (count($termOptions) > 1): ?>
            <?= view('components/toolbar', [
                'surface'  => 'tinted', // on the page's white panel a white card would not stand out
                'action'   => site_url('teaching-load/' . (int) $instructor['id']),
                'filtered' => false,
                'hidden'   => ['tab' => $tabKey],
                'fields'   => [['type' => 'select', 'name' => 'term', 'label' => 'Term', 'options' => $termOptions, 'value' => (string) ($term ?? '')]],
            ], ['saveData' => false]) ?>
        <?php endif; ?>

        <div class="grid grid-cols-2 gap-4 lg:grid-cols-4" data-section="totals">
            <?= view('components/metric-card', ['label' => 'Units', 'value' => $units((float) $instructor['units']), 'detail' => $instructor['high_load'] ? 'High load: ' . $highLoadUnits . ' or more' : 'High load starts at ' . $highLoadUnits, 'icon' => 'modules', 'tone' => $instructor['high_load'] ? 'warning' : 'neutral'], ['saveData' => false]) ?>
            <?= view('components/metric-card', ['label' => 'Sections', 'value' => (string) $instructor['sections'], 'detail' => number_format((int) $instructor['students']) . ' students', 'icon' => 'hat'], ['saveData' => false]) ?>
            <?= view('components/metric-card', ['label' => 'Waiting to be graded', 'value' => (string) $instructor['ungraded'], 'detail' => 'Handed in, not graded yet', 'icon' => 'tasks'], ['saveData' => false]) ?>
            <?= view('components/metric-card', ['label' => 'Grading turnaround', 'value' => $duration($instructor['turnaround']), 'detail' => 'From handed in to graded', 'icon' => 'clock'], ['saveData' => false]) ?>
        </div>

        <?= view('components/data-table', [
            'caption'    => 'Sections taught by ' . $instructor['name'] . ' in ' . $scopeWords,
            'columns'    => $columns,
            'rows'       => $rows,
            'emptyTitle' => 'No sections this term',
            'emptyText'  => 'They teach in ' . $scopeWords . ', but not in this term. Choose another term above.',
            'emptyIcon'  => 'hat',
        ], ['saveData' => false]) ?>

    <?php endif; ?>

</div>

</div>

<?= $this->endSection() ?>
