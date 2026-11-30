<?php
/**
 * People who already hold both sides of a section (D17-D19), for the administrator to resolve by hand.
 *
 * @var list<array{user_id: int, name: string, email: string, offering_id: int, section: string, term: string, conflict: string}> $conflicts
 * @var bool $loadError
 */
$loadError = $loadError ?? false;
$rows = [];

foreach ($conflicts as $i => $c) {
    $rows[] = [
        'id'    => $i,
        'label' => $c['name'],
        'cells' => [
            'name'     => ['html' => esc($c['name']) . ($c['email'] === '' ? '' : '<span class="block text-xs text-neutral">' . esc($c['email']) . '</span>')],
            'section'  => ['html' => '<a class="font-semibold text-brand hover:underline rounded focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand/50" href="' . esc(site_url('institution/reports/offerings/' . $c['offering_id'])) . '">' . esc($c['section']) . '</a>'],
            'term'     => $c['term'],
            'conflict' => ['html' => view('components/status-badge', ['label' => $c['conflict'], 'tone' => 'warning'], ['saveData' => false])],
        ],
    ];
}
?>

<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>

<div class="py-3">

<?= view('components/back-link', ['backUrl' => site_url('institution/reports'), 'backLabel' => 'Back to reports'], ['saveData' => false]) ?>

<div class="flex flex-col gap-6 rounded-3xl bg-white p-5 shadow-sm sm:p-8" data-page-panel>

    <?= view('components/page-head', [
        'title'       => 'Role conflicts',
        'icon'        => 'attention',
        'description' => 'People enrolled in a section they also teach, chair or lead. Nothing is changed automatically: resolve each one in Enrolments or Offerings.',
    ], ['saveData' => false]) ?>

    <?php if ($loadError): ?>

        <?= view('components/error-state', [
            'title'    => 'We could not load the role conflicts',
            'text'     => 'Something went wrong on our side. Nothing has been changed.',
            'retryUrl' => site_url('institution/reports/role-conflicts'),
        ], ['saveData' => false]) ?>

    <?php else: ?>

    <div class="flex flex-col gap-3" data-panel-scroll="inner" data-report-role-conflicts>

        <?= view('components/data-table', [
            'caption'    => 'Role conflicts',
            'columns'    => [
                ['key' => 'name', 'label' => 'Person'],
                ['key' => 'section', 'label' => 'Section'],
                ['key' => 'term', 'label' => 'Term', 'priority' => 2],
                ['key' => 'conflict', 'label' => 'Conflict'],
            ],
            'rows'       => $rows,
            'fill'       => true,
            'emptyIcon'  => 'check',
            'emptyTitle' => 'No role conflicts',
            'emptyText'  => 'Nobody is enrolled in a section they also teach, chair or lead.',
        ], ['saveData' => false]) ?>

    </div>

    <?php endif; ?>

</div>

</div>

<?= $this->endSection() ?>
