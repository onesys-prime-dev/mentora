<?php
/**
 * The College tab (the dean) and the Institution tab (the administrator, for colleges with no dean who decides)
 * of /approvals: "Waiting for you" are the requests at that step; each opens a dialog with how the student's grade
 * is made up, and Approve (the grade is changed) or Reject (with a reason). "Decided" is the history. A request the
 * viewer raised says so, and its dialog says what approving it records (D27). The forms post to the tab's role's
 * own actions ({area}/approvals/...).
 *
 * @var App\Services\Courses\Grades\OverrideApprovalFilters $filters
 * @var list<array<string, mixed>> $requests
 * @var string $area 'dean' or 'institution'
 * @var string $tabKey 'college' or 'institution'
 */
use App\Services\Courses\Grades\OverrideRequestChain;

$base   = site_url('approvals');
$userId = (int) auth()->id();
$tab    = ['tab' => $tabKey];

$pct = static fn ($value): string => $value === null ? '—' : rtrim(rtrim(number_format((float) $value, 1), '0'), '.') . '%';

$age = static function (string $at): string {
    $days = (int) floor((time() - strtotime($at)) / 86400);

    return $days < 1 ? 'today' : $days . ' d';
};

$options = static function (array $rows, string $any): array {
    $list = ['' => $any];

    foreach ($rows as $row) {
        $list[(string) $row['id']] = trim((string) $row['name']);
    }

    return $list;
};

$url     = static fn (array $query): string => $base . '?' . http_build_query($tab + $query);
$decided = $filters->view === 'decided';
$tabLink = static fn (string $view): string => $url($filters->toQuery(['view' => $view === 'pending' ? null : $view]));
$isOwn   = static fn (array $r): bool => (int) ($r['requested_by'] ?? 0) === $userId;
$flags   = static fn (array $r): string => view('pages/approvals/partials/flags', ['row' => $r, 'own' => $isOwn($r)], ['saveData' => false]);

// Shown before the decision. The dean's step is final; nobody else is shown it, it is recorded in the audit log (decision 4).
$banner = $area === 'dean'
    ? 'You raised this request. Approving it is the final step; it is recorded as self-reviewed in the audit log.'
    : 'You raised this request. Approving it is recorded as self-reviewed.';

$rows = [];

foreach ($requests as $r) {
    $asked = $r['requested_percentage'] === null ? 'remove the override' : $pct($r['requested_percentage']);

    $cells = [
        'student'   => ['html' => esc(trim((string) $r['student_name']) ?: 'A student') . $flags($r)],
        'course'    => ['html' => esc($r['course_code'] . ' ' . $r['section_code']) . '<span class="block text-xs text-neutral">' . esc((string) $r['program_name']) . '</span>'],
        'requested' => ['html' => esc($pct($r['calculated_percentage'])) . ' → <strong>' . esc($asked) . '</strong>'],
        'requester' => ['html' => esc($isOwn($r) ? 'You' : (trim((string) $r['requester_name']) ?: '—')) . '<span class="block text-xs text-neutral">' . esc(ucfirst((string) $r['requester_role'])) . '</span>'],
    ];

    if ($decided) {
        $cells['age'] = ['html' => view('components/status-badge', ['label' => $r['status'] === OverrideRequestChain::APPROVED ? 'Approved' : 'Rejected', 'tone' => $r['status'] === OverrideRequestChain::APPROVED ? 'success' : 'danger'], ['saveData' => false])
            . (! empty($r['decided_self']) ? ' ' . view('components/status-badge', ['label' => 'Decision self-reviewed', 'tone' => 'neutral'], ['saveData' => false]) : '')
            . '<span class="block text-xs text-neutral">' . esc(date('M j, Y', strtotime((string) $r['decided_at']))) . '</span>'];
    } else {
        $cells['age'] = $age((string) $r['created_at']);
    }

    $rows[] = [
        'id'      => (int) $r['id'],
        'cells'   => $cells,
        'actions' => $decided ? '' : '<button type="button" data-dialog-open="review-' . (int) $r['id'] . '" class="rounded-full bg-brand px-4 py-1.5 text-xs font-semibold text-white transition hover:bg-brand-dark pointer-coarse:min-h-11">Review</button>',
    ];
}

$columns = [
    ['key' => 'student', 'label' => 'Student', 'sortable' => true],
    ['key' => 'course', 'label' => 'Course', 'sortable' => true],
    ['key' => 'requested', 'label' => 'Calculated → requested', 'sortable' => true],
    ['key' => 'requester', 'label' => 'Requested by', 'sortable' => true],
    ['key' => 'age', 'label' => $decided ? 'Outcome' : 'Age', 'sortable' => true],
];

// A header sorts by that column, keeping the tab, the list and the filters; clicking it again reverses it.
$sortUrl = static fn (string $column, string $next): string => $url($filters->toQuery(['sort' => $column === 'age' ? null : $column, 'dir' => $next]));
?>

<?php // The lists inside the tab, as light pills (lighter than the tabs above them, D26). ?>
<div class="flex flex-wrap items-center gap-2" role="group" aria-label="Show">
    <?php foreach (['pending' => 'Waiting for you', 'decided' => 'Decided'] as $mode => $label): ?>
        <?php $on = $decided === ($mode === 'decided'); ?>
        <a href="<?= esc($tabLink($mode)) ?>" <?= $on ? 'aria-current="true"' : '' ?>
           class="inline-flex min-h-9 pointer-coarse:min-h-11 items-center gap-1.5 rounded-full border px-3.5 py-1 text-sm font-semibold transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand/55 <?= $on ? 'border-brand bg-white text-brand-dark ring-1 ring-brand' : 'border-gray-300 bg-white text-neutral hover:border-brand/40 hover:text-brand-dark' ?>"><?= esc($label) ?><?php if ($mode === 'pending'): ?> <span class="rounded-full px-2 py-0.5 text-xs font-bold <?= $on ? 'bg-brand-tint text-brand-dark' : 'bg-gray-100 text-neutral' ?>" data-pending-count><?= (int) $pending ?></span><?php endif; ?></a>
    <?php endforeach; ?>
</div>

<?= view('components/toolbar', [
    'surface'  => 'tinted', // on the page's white panel a white card would not stand out
    'action'   => $base,
    'filtered' => $filters->isFiltered(),
    'clearUrl' => $url($decided ? ['view' => 'decided'] : []),
    'hidden'   => $tab + ($decided ? ['view' => 'decided'] : []) + ($filters->sort !== 'age' ? ['sort' => $filters->sort] : []) + ($filters->dir !== null ? ['dir' => $filters->dir] : []),
    'fields'   => [
        ['type' => 'search', 'name' => 'q', 'label' => 'Search', 'placeholder' => 'Student or course', 'value' => $filters->q ?? '', 'span' => 'sm:col-span-2'],
        ['type' => 'select', 'name' => 'program', 'label' => 'Program', 'options' => $options($programs, 'Any program'), 'value' => (string) ($filters->programId ?? '')],
        ['type' => 'select', 'name' => 'requested_by', 'label' => 'Requested by', 'options' => $options($requesters, 'Anyone'), 'value' => (string) ($filters->requesterId ?? '')],
    ],
], ['saveData' => false]) ?>

<?php if ($loadError): ?>

    <div data-load-error>
        <?= view('components/error-state', [
            'title'    => 'We could not load the requests',
            'text'     => 'Something went wrong on our side. Nothing has been decided.',
            'retryUrl' => $url($filters->toQuery([])),
        ], ['saveData' => false]) ?>
    </div>

<?php else: ?>

    <?= view('components/data-table', [
        'caption'    => $decided ? 'Grade-override requests you decided' : 'Grade-override requests waiting for you',
        'columns'    => $columns,
        'rows'       => $rows,
        'sort'       => $filters->sort,
        'dir'        => $filters->direction(),
        'sortUrl'    => $sortUrl,
        'emptyTitle' => $filters->isFiltered() ? 'No requests match these filters' : ($decided ? 'Nothing decided yet' : 'Nothing waiting for you'),
        'emptyText'  => $filters->isFiltered() ? 'Try a different search, program or requester.' : ($decided ? 'Requests you approve or reject are listed here.' : ($area === 'dean' ? 'When a chairperson endorses a request to change a final grade in your college, it appears here.' : 'When a request to change a final grade waits for an administrator, it appears here.')),
        'emptyIcon'  => 'tasks',
    ], ['saveData' => false]) ?>

<?php endif; ?>

<?php if (! $decided && ! $loadError): ?>
    <?php
    $field = static fn (array $f): string => view('components/form-field', $f, ['saveData' => false]);

    $approveClass = 'rounded-full bg-brand px-5 py-2 text-sm font-semibold text-white transition hover:bg-brand-dark pointer-coarse:min-h-11';
    $rejectClass  = 'rounded-full border border-danger/50 px-5 py-2 text-sm font-semibold text-danger transition hover:bg-danger-tint pointer-coarse:min-h-11';

    $closeButton = '<button type="button" data-dialog-close class="rounded-full border border-gray-300 px-5 py-2 text-sm font-semibold text-gray-700 transition hover:bg-gray-50 pointer-coarse:min-h-11">Cancel</button>';
    ?>

    <?php foreach ($requests as $r): ?>
        <?php
        $id       = (int) $r['id'];
        $own      = $isOwn($r);
        $student  = trim((string) $r['student_name']) ?: 'the student';
        $course   = $r['course_code'] . ' ' . $r['section_code'];
        $removal  = $r['requested_percentage'] === null;
        $asked    = $pct($r['requested_percentage']);
        $was      = $pct($r['calculated_percentage']);
        $now      = $pct($r['current_calculated']);
        $approveLabel = $own ? 'Approve as self-reviewed' : ($removal ? 'Approve removal' : 'Approve ' . $asked);

        $consequence = $removal
            ? 'Approve removing the override for ' . $student . ' in ' . $course . '? The grade returns to the calculated ' . $now . '.'
            : 'Approve ' . $asked . ' for ' . $student . ' in ' . $course . '? This replaces the calculated ' . $now . '.';

        $breakdown = '';

        foreach ($r['breakdown'] ?? [] as $part) {
            $breakdown .= '<li class="flex justify-between gap-3"><span>' . esc($part['name']) . '</span><span class="font-semibold">' . esc($pct($part['percentage'])) . '</span></li>';
        }

        $endorsed = $r['endorsed_by'] !== null
            ? esc(trim((string) $r['endorser_name'])) . (! empty($r['endorsed_self']) ? ' (self-reviewed)' : '') . ($r['endorse_comment'] ? ': “' . esc((string) $r['endorse_comment']) . '”' : '')
            : 'Nobody: no chairperson to ask';

        $details = '<dl class="grid grid-cols-[auto_1fr] gap-x-4 gap-y-1 text-sm">'
            . '<dt class="text-neutral">Calculated</dt><dd class="font-semibold">' . esc($now) . '</dd>'
            . '<dt class="text-neutral">Requested</dt><dd class="font-semibold">' . esc($removal ? 'remove the override' : $asked) . '</dd>'
            . '<dt class="text-neutral">Reason</dt><dd>' . esc((string) $r['reason']) . '</dd>'
            . '<dt class="text-neutral">Requested by</dt><dd>' . esc($own ? 'You' : trim((string) $r['requester_name'])) . ' (' . esc((string) $r['requester_role']) . ')</dd>'
            . '<dt class="text-neutral">Endorsed by</dt><dd>' . $endorsed . '</dd>'
            . '</dl>';

        $drift = $r['calculated_percentage'] !== null && $r['current_calculated'] !== null && abs((float) $r['calculated_percentage'] - (float) $r['current_calculated']) >= 0.05
            ? '<p class="rounded-xl bg-warn-tint px-3 py-2 text-xs font-medium text-[#6F4A00]" data-drift>The calculated grade changed from ' . esc($was) . ' to ' . esc($now) . ' since this was asked.</p>'
            : '';

        // The next level sees an earlier self-reviewed step on the request (D27, R27).
        $earlier = ! $own && ! empty($r['endorsed_self'])
            ? (trim((string) $r['requester_name']) ?: 'The requester') . ' raised this request and endorsed it as self-reviewed.'
            : '';

        $body = '<div class="flex flex-col gap-4">'
            . ($own ? '<div data-self-review-banner>' . view('components/alert', ['tone' => 'warning', 'text' => $banner], ['saveData' => false]) . '</div>' : '')
            . ($earlier !== '' ? '<div data-self-review-banner>' . view('components/alert', ['tone' => 'warning', 'text' => $earlier], ['saveData' => false]) . '</div>' : '')
            . $flags(['requested_by' => 0, 'endorsed_self' => 0] + $r)
            . $details . $drift
            . ($breakdown !== '' ? '<div><p class="mb-1 text-xs font-semibold uppercase tracking-wide text-neutral">How the grade is made up</p><ul class="flex flex-col gap-1 rounded-xl bg-gray-50 px-3 py-2 text-sm" data-breakdown>' . $breakdown . '</ul></div>' : '')

            . '<form id="review-' . $id . '-approve" method="post" action="' . esc(site_url("{$area}/approvals/{$id}/approve"), 'attr') . '" data-dialog-form class="flex flex-col gap-3 border-t border-gray-100 pt-4">' . csrf_field()
            . '<p class="text-sm font-medium text-gray-900">' . esc($consequence) . '</p>'
            . '<p class="text-xs font-medium text-danger" data-form-error hidden></p>'
            . '<div class="flex justify-end max-sm:hidden"><button type="submit" data-dialog-label class="' . $approveClass . '">' . esc($approveLabel) . '</button></div>'
            . '</form>'

            . '<form id="review-' . $id . '-reject" method="post" action="' . esc(site_url("{$area}/approvals/{$id}/reject"), 'attr') . '" data-dialog-form class="flex flex-col gap-3 border-t border-gray-100 pt-4">' . csrf_field()
            . $field(['name' => 'reason', 'label' => 'Or reject, and say why', 'type' => 'textarea', 'maxlength' => 2000, 'help' => esc(trim((string) $r['requester_name']) ?: 'The requester') . ' will read this. The grade stays as it is.'])
            . '<p class="text-xs font-medium text-danger" data-form-error hidden></p>'
            . '<div class="flex flex-wrap items-center justify-end gap-3 max-sm:hidden">' . $closeButton . '<button type="submit" data-dialog-label class="' . $rejectClass . '">Reject</button></div>'
            . '</form></div>'

            // Two forms, so no one row can be pinned: on a phone both submits sit in one bar pinned to the bottom (app.css), above the keyboard.
            . '<div data-dialog-actions class="flex items-center justify-end gap-3 sm:hidden">'
            . '<button type="submit" form="review-' . $id . '-reject" class="' . $rejectClass . '">Reject</button>'
            . '<button type="submit" form="review-' . $id . '-approve" class="' . $approveClass . '">' . esc($approveLabel) . '</button></div>';
        ?>
        <?= view('components/dialog', ['id' => "review-{$id}", 'title' => $student . ', ' . $course, 'body' => $body, 'size' => 'lg'], ['saveData' => false]) ?>
    <?php endforeach; ?>
<?php endif; ?>
