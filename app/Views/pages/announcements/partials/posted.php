<?php
/**
 * "Posted" on the one Announcements page: the dean's announcements to the college. "Showing" are the ones
 * people can read now; "Ended" are the ones the dean ended or whose last day has passed, kept as history.
 * A new one is aimed at the whole college, a department or a program, and at everyone, staff or students;
 * editing changes the wording and the last day but never who it is for. Every form posts to the dean's own
 * routes (permission:college.announce), as before.
 *
 * @var array{blocked?: bool, status?: string, list?: array{rows: list<array<string, mixed>>, counts: array{active: int, ended: int}}, scopes?: array<string, string>, autoOpen?: bool} $posted
 * @var string $query
 */
use App\Services\Courses\CollegeAnnouncementService;

if (! empty($posted['blocked'])) {
    echo view('components/empty-state', [
        'icon'  => 'info',
        'title' => 'You are not assigned to a college yet',
        'text'  => "Your institution's administrator assigns a dean to a college. Once that is done, you can announce to it here.",
    ], ['saveData' => false]);

    return;
}

$status = $posted['status'];
$list   = $posted['list'];
$scopes = $posted['scopes'];
$action = site_url('dean/announcements');
$page   = static fn (array $q): string => site_url('announcements') . '?' . http_build_query(array_filter(['level' => 'posted'] + $q + ['q' => $query ?? ''], static fn ($v) => $v !== ''));

$field = static fn (array $f): string => view('components/form-field', $f, ['saveData' => false]);

$primary = 'rounded-full bg-brand px-5 py-2 text-sm font-semibold text-white transition hover:bg-brand-dark focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand/55 focus-visible:ring-offset-2 inline-flex items-center pointer-coarse:min-h-11';
$ghost   = 'rounded-full border border-gray-300 px-5 py-2 text-sm font-semibold text-[#3D3D3D] transition hover:bg-gray-50 pointer-coarse:min-h-11';
$small   = 'rounded-full border border-gray-300 px-4 py-1.5 text-xs font-semibold text-[#3D3D3D] transition hover:bg-gray-50 pointer-coarse:min-h-11';

$pill = static fn (bool $on): string => 'inline-flex min-h-9 pointer-coarse:min-h-11 items-center gap-1.5 rounded-full border px-3.5 py-1 text-sm font-semibold transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand/55 '
    . ($on ? 'border-brand bg-white text-brand-dark ring-1 ring-brand' : 'border-[#E3E6EE] bg-white text-neutral hover:border-brand/40 hover:text-brand-dark');

$when = static fn (?string $at): string => $at === null || $at === '' ? '' : date('M j, Y', strtotime($at));

$rows = [];

foreach ($list['rows'] as $a) {
    $id = (int) $a['id'];

    $until = $a['status'] === 'ended'
        ? 'Ended ' . $when($a['ended_at'])
        : ($a['ends_on'] ? 'Until ' . $when($a['ends_on']) : 'No end date');

    $actions = '';

    if ($a['status'] === 'active' && $a['showing']) {
        $actions = '<div class="flex items-center gap-2"><button type="button" data-dialog-open="edit-' . $id . '" class="' . esc($small, 'attr') . '">Edit</button>'
            . '<button type="button" data-dialog-open="end-' . $id . '" class="' . esc($small, 'attr') . '">End</button></div>';
    }

    $rows[] = [
        'id'      => $id,
        'cells'   => [
            'title' => ['html' => '<span class="font-semibold text-[#1A1C1E]">' . esc($a['title']) . '</span><span class="mt-0.5 line-clamp-2 block text-xs text-neutral">' . esc($a['message']) . '</span>'],
            'for'   => ['html' => esc($a['scope_label']) . '<span class="block text-xs text-neutral">' . esc($a['audience_label']) . '</span>'],
            'reach' => $a['reach'] === null ? '—' : number_format((int) $a['reach']) . ($a['reach'] === 1 ? ' person' : ' people'),
            'until' => $until,
        ],
        'actions' => $actions,
    ];
}

$columns = [
    ['key' => 'title', 'label' => 'Announcement'],
    ['key' => 'for', 'label' => 'For'],
    ['key' => 'reach', 'label' => 'Reaches'],
    ['key' => 'until', 'label' => 'Shown'],
];

$audiences = CollegeAnnouncementService::AUDIENCES;
?>

<?php // Lists inside a level are the lighter pills (D26). ?>
<div class="flex flex-wrap items-center gap-2" role="group" aria-label="Showing or ended">
    <?php foreach (['active' => 'Showing', 'ended' => 'Ended'] as $key => $label): ?>
        <a href="<?= esc($page($key === 'ended' ? ['status' => 'ended'] : [])) ?>" <?= $status === $key ? 'aria-current="true"' : '' ?> class="<?= $pill($status === $key) ?>">
            <?= esc($label) ?> <span class="rounded-full px-2 py-0.5 text-xs font-bold <?= $status === $key ? 'bg-brand-tint text-brand-dark' : 'bg-neutral-tint text-neutral' ?>"><?= (int) $list['counts'][$key] ?></span>
        </a>
    <?php endforeach; ?>
</div>

<?= view('components/data-table', [
    'caption'    => $status === 'ended' ? 'Announcements that ended' : 'Announcements people can read now',
    'columns'    => $columns,
    'rows'       => $rows,
    'emptyTitle' => $status === 'ended' ? 'Nothing has ended yet' : 'No announcements showing',
    'emptyText'  => $status === 'ended' ? 'Announcements you end, or whose last day has passed, are kept here.' : 'Use “New announcement” to tell your college something.',
    'emptyIcon'  => 'announcement',
], ['saveData' => false]) ?>

<?php
$new = '<form method="post" action="' . esc($action, 'attr') . '" data-dialog-form class="flex flex-col gap-3">' . csrf_field()
    . $field(['name' => 'scope', 'label' => 'Who is it for', 'type' => 'select', 'options' => $scopes, 'required' => true, 'help' => 'The whole college, one department or one program.'])
    . $field(['name' => 'audience', 'label' => 'Who should read it', 'type' => 'select', 'options' => $audiences, 'value' => 'everyone'])
    . $field(['name' => 'title', 'label' => 'Title', 'maxlength' => CollegeAnnouncementService::MAX_TITLE, 'required' => true])
    . $field(['name' => 'message', 'label' => 'Message', 'type' => 'textarea', 'maxlength' => CollegeAnnouncementService::MAX_MESSAGE, 'required' => true, 'help' => 'Plain text.'])
    . $field(['name' => 'ends_on', 'label' => 'Last day it is shown (optional)', 'type' => 'date', 'help' => 'Without one it stays until you end it.'])
    . '<p class="text-xs font-medium text-danger" data-form-error hidden></p>'
    . '<div class="flex justify-end gap-3"><button type="button" data-dialog-close class="' . esc($ghost, 'attr') . '">Cancel</button><button type="submit" data-dialog-label class="' . esc($primary, 'attr') . '">Post announcement</button></div></form>';
?>
<?= view('components/dialog', ['id' => 'announcement-new', 'title' => 'New college announcement', 'body' => $new, 'size' => 'lg', 'autoOpen' => ! empty($posted['autoOpen'])], ['saveData' => false]) ?>

<?php foreach ($list['rows'] as $a): ?>
    <?php if ($a['status'] !== 'active' || ! $a['showing']) { continue; } ?>
    <?php
    $id = (int) $a['id'];

    $edit = '<form method="post" action="' . esc("{$action}/{$id}", 'attr') . '" data-dialog-form class="flex flex-col gap-3">' . csrf_field()
        . '<p class="rounded-xl bg-gray-50 px-3 py-2 text-xs text-neutral">For ' . esc($a['scope_label']) . ' · ' . esc($a['audience_label']) . '. Who it is for cannot change; end it and post a new one for someone else.</p>'
        . $field(['name' => 'title', 'label' => 'Title', 'value' => $a['title'], 'maxlength' => CollegeAnnouncementService::MAX_TITLE, 'required' => true])
        . $field(['name' => 'message', 'label' => 'Message', 'type' => 'textarea', 'value' => $a['message'], 'maxlength' => CollegeAnnouncementService::MAX_MESSAGE, 'required' => true])
        . $field(['name' => 'ends_on', 'label' => 'Last day it is shown (optional)', 'type' => 'date', 'value' => (string) ($a['ends_on'] ?? '')])
        . '<p class="text-xs font-medium text-danger" data-form-error hidden></p>'
        . '<div class="flex justify-end gap-3"><button type="button" data-dialog-close class="' . esc($ghost, 'attr') . '">Cancel</button><button type="submit" data-dialog-label class="' . esc($primary, 'attr') . '">Save changes</button></div></form>';
    ?>
    <?= view('components/dialog', ['id' => "edit-{$id}", 'title' => 'Edit announcement', 'body' => $edit, 'size' => 'lg'], ['saveData' => false]) ?>

    <?= view('components/confirm', [
        'id'           => "end-{$id}",
        'title'        => 'End this announcement?',
        'text'         => '“' . $a['title'] . '” stops showing to ' . ($a['reach'] === null ? 'everyone it was for' : number_format((int) $a['reach']) . ($a['reach'] === 1 ? ' person' : ' people')) . ' at once. It stays in your Ended list.',
        'action'       => "{$action}/{$id}/end",
        'confirmLabel' => 'End announcement',
        'tone'         => 'danger',
        'ajax'         => true,
    ], ['saveData' => false]) ?>
<?php endforeach; ?>
