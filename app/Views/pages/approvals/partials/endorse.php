<?php
/**
 * The Department tab of /approvals (the chairperson): what waits for them to endorse or send back, or every
 * request in the departments they chair to read. A student's work and grades are not shown, only the numbers
 * asked for and the reason. Their own request waits for them too: its dialog says what endorsing records and
 * who sees it (D27, D32). The forms post to the chairperson's own actions (chairperson/override-requests/...).
 *
 * @var string $view 'pending' or 'all'
 * @var list<array<string, mixed>> $requests each with next_step (where an endorsement sends it) and child_now
 */
use App\Services\Courses\Grades\OverrideRequestChain;

$base   = site_url('approvals');
$userId = (int) auth()->id();
$tab    = ['tab' => 'department'];

$percent = static fn ($value): string => $value === null ? 'remove the override' : rtrim(rtrim(number_format((float) $value, 1), '0'), '.') . '%';

$age = static function (string $at): string {
    $days = (int) floor((time() - strtotime($at)) / 86400);

    return $days < 1 ? 'today' : $days . ' d';
};

$statusBadge = static function (string $status): string {
    [$label, $tone] = match ($status) {
        OverrideRequestChain::AWAITING_CHAIR       => ['Waiting for the chairperson', 'warning'],
        OverrideRequestChain::AWAITING_DEAN        => ['Waiting for the dean', 'info'],
        OverrideRequestChain::AWAITING_INSTITUTION => ["Waiting for the institution's administrator", 'info'],
        OverrideRequestChain::RETURNED             => ['Sent back', 'warning'],
        OverrideRequestChain::APPROVED             => ['Approved', 'success'],
        OverrideRequestChain::REJECTED             => ['Rejected', 'danger'],
        default                                    => ['Withdrawn', 'neutral'],
    };

    return view('components/status-badge', ['label' => $label, 'tone' => $tone], ['saveData' => false]);
};

// Their own request waits for them too: they endorse it as self-reviewed (D32).
$waitsForMe = static fn (array $r): bool => $r['status'] === OverrideRequestChain::AWAITING_CHAIR;
$isOwn      = static fn (array $r): bool => (int) $r['requested_by'] === $userId;
$flags      = static fn (array $r, bool $own): string => view('pages/approvals/partials/flags', ['row' => $r, 'own' => $own], ['saveData' => false]);

// Who an endorsement goes on to: the dean, or the institution's administrator in a college with no dean.
$toDean = static fn (array $r): bool => ($r['next_step'] ?? OverrideRequestChain::AWAITING_DEAN) === OverrideRequestChain::AWAITING_DEAN;

$rows = [];

foreach ($requests as $r) {
    $actions = '';

    if ($waitsForMe($r)) {
        $actions = '<button type="button" data-dialog-open="send-back-' . (int) $r['id'] . '" class="rounded-full border border-gray-300 px-4 py-1.5 text-xs font-semibold text-[#3D3D3D] transition hover:bg-gray-50 pointer-coarse:min-h-11">Send back…</button> '
            . '<button type="button" data-dialog-open="endorse-' . (int) $r['id'] . '" class="rounded-full bg-brand px-4 py-1.5 text-xs font-semibold text-white transition hover:bg-brand-dark pointer-coarse:min-h-11">' . ($isOwn($r) ? 'Endorse as self-reviewed' : 'Endorse') . '</button>';
    }

    $rows[] = [
        'id'    => (int) $r['id'],
        'cells' => [
            'student'   => ['html' => esc(trim((string) $r['student_name']) ?: 'A student') . $flags($r, $isOwn($r))],
            'course'    => $r['course_code'] . ' ' . $r['section_code'],
            'grade'     => ['html' => esc($r['calculated_percentage'] === null ? '—' : $percent($r['calculated_percentage'])) . ' → <strong>' . esc($percent($r['requested_percentage'])) . '</strong>'],
            'reason'    => ['html' => '<span class="line-clamp-2" title="' . esc((string) $r['reason'], 'attr') . '">' . esc((string) $r['reason']) . '</span>'],
            'requester' => $isOwn($r) ? 'You' : (trim((string) $r['requester_name']) ?: '—'),
            'status'    => ['html' => $view === 'all' ? $statusBadge((string) $r['status']) : esc($age((string) $r['created_at']))],
        ],
        'actions' => $actions,
    ];
}
?>

<?php // The lists inside the tab, as light pills (lighter than the tabs above them, D26). ?>
<div class="flex flex-wrap items-center gap-2" role="group" aria-label="Show">
    <?php foreach (['pending' => 'Waiting for you', 'all' => 'All requests'] as $mode => $label): ?>
        <a href="<?= esc($base . '?' . http_build_query($tab + ($mode === 'all' ? ['view' => 'all'] : []))) ?>"
           <?= $view === $mode ? 'aria-current="true"' : '' ?>
           class="inline-flex min-h-9 pointer-coarse:min-h-11 items-center gap-1.5 rounded-full border px-3.5 py-1 text-sm font-semibold transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand/55 <?= $view === $mode ? 'border-brand bg-white text-brand-dark ring-1 ring-brand' : 'border-[#E3E6EE] bg-white text-neutral hover:border-brand/40 hover:text-brand-dark' ?>">
            <?= esc($label) ?>
        </a>
    <?php endforeach; ?>
</div>

<?php if ($loadError): ?>

    <div data-load-error>
        <?= view('components/error-state', [
            'title'    => 'We could not load the requests',
            'text'     => 'Something went wrong on our side. Nothing has been endorsed or sent back.',
            'retryUrl' => $base . '?' . http_build_query($tab + ($view === 'all' ? ['view' => 'all'] : [])),
        ], ['saveData' => false]) ?>
    </div>

<?php else: ?>

    <?= view('components/data-table', [
        'caption'    => $view === 'all' ? 'Every grade-override request in your departments' : 'Grade-override requests waiting for you',
        'columns'    => [
            ['key' => 'student', 'label' => 'Student'],
            ['key' => 'course', 'label' => 'Course'],
            ['key' => 'grade', 'label' => 'Calculated → requested'],
            ['key' => 'reason', 'label' => 'Reason'],
            ['key' => 'requester', 'label' => 'Requested by'],
            ['key' => 'status', 'label' => $view === 'all' ? 'Status' : 'Age'],
        ],
        'rows'       => $rows,
        'emptyTitle' => $view === 'all' ? 'No requests yet' : 'Nothing waiting for you',
        'emptyText'  => $view === 'all' ? 'Requests from instructors in your departments will appear here.' : 'When an instructor asks to change a final grade, it appears here.',
        'emptyIcon'  => 'tasks',
    ], ['saveData' => false]) ?>

<?php endif; ?>

<?php
$buttons = static fn (string $label): string => '<div class="flex flex-wrap items-center justify-end gap-3">'
    . '<button type="button" data-dialog-close class="rounded-full border border-gray-300 px-5 py-2 text-sm font-semibold text-[#3D3D3D] transition hover:bg-gray-50 pointer-coarse:min-h-11">Cancel</button>'
    . '<button type="submit" data-dialog-label class="rounded-full bg-brand px-5 py-2 text-sm font-semibold text-white transition hover:bg-brand-dark pointer-coarse:min-h-11">' . esc($label) . '</button></div>';

$field = static fn (array $f): string => view('components/form-field', $f, ['saveData' => false]);
?>

<?php foreach (array_filter($requests, $waitsForMe) as $r): ?>
    <?php
    $id      = (int) $r['id'];
    $student = trim((string) $r['student_name']) ?: 'the student';
    $course  = $r['course_code'] . ' ' . $r['section_code'];
    $own     = $isOwn($r);
    $next    = $toDean($r) ? 'the dean' : 'the institutional administrator';
    $summary = esc($student) . ', ' . esc($course) . ': ' . esc($r['calculated_percentage'] === null ? '—' : $percent($r['calculated_percentage'])) . ' → ' . esc($percent($r['requested_percentage'])) . '.';

    $endorseBody = '<form method="post" action="' . esc(site_url("chairperson/override-requests/{$id}/endorse"), 'attr') . '" data-dialog-form class="flex flex-col gap-4">' . csrf_field()
        . ($own ? '<div data-self-review-banner>' . view('components/alert', ['tone' => 'warning', 'text' => 'You raised this request. Endorsing it is recorded as self-reviewed and shown to ' . $next . '.'], ['saveData' => false]) . '</div>' : '')
        . $flags($r, false)
        . '<p class="text-sm text-[#3D3D3D]">' . $summary . ' Endorsing sends it on to ' . esc($next) . ' to decide. The grade does not change yet.</p>'
        . $field(['name' => 'comment', 'label' => 'Comment', 'type' => 'textarea', 'maxlength' => 2000, 'help' => 'Optional. The requester and ' . ($toDean($r) ? 'the dean' : 'the administrator') . ' can read it.'])
        . '<p class="text-xs font-medium text-[#C33939]" data-form-error hidden></p>' . $buttons($own ? 'Endorse as self-reviewed' : 'Endorse') . '</form>';

    $sendBackBody = '<form method="post" action="' . esc(site_url("chairperson/override-requests/{$id}/send-back"), 'attr') . '" data-dialog-form class="flex flex-col gap-4">' . csrf_field()
        . '<p class="text-sm text-[#3D3D3D]">' . $summary . ' The requester will see your comment and can edit the request and send it again, or withdraw it.</p>'
        . $field(['name' => 'comment', 'label' => 'What needs to change', 'type' => 'textarea', 'required' => true, 'maxlength' => 2000])
        . '<p class="text-xs font-medium text-[#C33939]" data-form-error hidden></p>' . $buttons('Send back') . '</form>';
    ?>
    <?= view('components/dialog', ['id' => "endorse-{$id}", 'title' => 'Endorse this request', 'body' => $endorseBody], ['saveData' => false]) ?>
    <?= view('components/dialog', ['id' => "send-back-{$id}", 'title' => 'Send this request back', 'body' => $sendBackBody], ['saveData' => false]) ?>
<?php endforeach; ?>
