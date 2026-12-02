<?php
/**
 * Shown to a parent who is not linked to any student yet: a blocked state (D13) naming who can fix it.
 */
?>

<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>

<div class="flex flex-col gap-6 py-3">

    <?= view('components/page-head', ['title' => 'Parent', 'icon' => 'user', 'backUrl' => site_url('/'), 'backLabel' => 'Back to home'], ['saveData' => false]) ?>

    <?= view('pages/home/partials/blocked', ['data' => [
        'icon'  => 'info',
        'title' => 'You are not linked to a student yet',
        'text'  => 'Your school links a parent to their child. Once that is done, your child\'s courses and grades appear here. Ask your institution\'s administrator if this is a mistake.',
        'attr'  => 'data-parent-blocked',
    ]], ['saveData' => false]) ?>

</div>

<?= $this->endSection() ?>
