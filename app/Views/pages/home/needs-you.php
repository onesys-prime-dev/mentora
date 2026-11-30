<?php
/**
 * Everything that waits on this person (the home's "See all"), with the same items as the home's card.
 *
 * @var array{items: list<array<string, mixed>>, total: int} $needs
 */
?>

<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>

<div class="flex flex-col gap-6 py-3">

    <?= view('components/page-head', [
        'title'       => 'Needs you',
        'icon'        => 'tasks',
        'description' => 'What waits on you across every role you hold, most urgent first.',
        'backUrl'     => site_url('/'),
        'backLabel'   => 'Back to home',
    ], ['saveData' => false]) ?>

    <?= view('pages/home/partials/needs-you', ['needs' => $needs, 'full' => true], ['saveData' => false]) ?>

</div>

<?= $this->endSection() ?>
