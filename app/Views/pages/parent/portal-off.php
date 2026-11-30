<?php
/**
 * Shown to a parent while the parent portal is switched off (by Mentora or by the institution): a blocked state
 * (D13) that says nothing about which, and carries no child data. Also the `parentportal` filter's page.
 */
?>

<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>

<div class="flex flex-col gap-6 py-3">

    <?= view('components/page-head', ['title' => 'Parent', 'icon' => 'user', 'backUrl' => site_url('/'), 'backLabel' => 'Back to home'], ['saveData' => false]) ?>

    <?= view('pages/home/partials/blocked', ['data' => [
        'icon'  => 'lock',
        'title' => 'The parent portal is switched off',
        'text'  => 'Your institution is not using the parent portal right now. Nothing has been lost. Ask your institution\'s administrator if this is a mistake.',
        'attr'  => 'data-parent-blocked',
    ]], ['saveData' => false]) ?>

</div>

<?= $this->endSection() ?>
