<?php
/**
 * The flags of one grade-override request (D27, D35), for its row and its dialog: "You raised this" when the
 * viewer asked; "Instructor's child (at grading)" when the request stored the parent link at the time it was
 * raised; else the live note "Instructor is this student's parent" when an instructor of the section is the
 * student's parent now; "Endorsement self-reviewed" when the endorsement was (the requester endorsed their own,
 * shown to the next level, R27). Nothing when none applies.
 *
 * @var array<string, mixed> $row
 * @var bool                 $own
 */
$flags = [];

if ($own) {
    $flags[] = '<span data-flag="self">' . view('components/status-badge', ['label' => 'You raised this', 'tone' => 'warning', 'icon' => 'user'], ['saveData' => false]) . '</span>';
}

if (! $own && ! empty($row['endorsed_self'])) {
    $flags[] = '<span data-flag="self-reviewed">' . view('components/status-badge', ['label' => 'Endorsement self-reviewed', 'tone' => 'neutral'], ['saveData' => false]) . '</span>';
}

if (! empty($row['requester_is_parent'])) {
    $flags[] = '<span data-flag="child">' . view('components/status-badge', ['label' => "Instructor's child (at grading)", 'tone' => 'info', 'icon' => 'info'], ['saveData' => false]) . '</span>';
} elseif (! empty($row['child_now'])) {
    $flags[] = '<span class="inline-flex items-center gap-1 text-xs font-medium text-neutral" data-flag="child-now">' . icon('info', 'h-3 w-3 text-current') . esc("Instructor is this student's parent") . '</span>';
}

if ($flags !== []) {
    echo '<span class="mt-1 flex flex-wrap items-center gap-1.5" data-flags>' . implode('', $flags) . '</span>';
}
