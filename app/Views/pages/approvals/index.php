<?php
/**
 * The one Approvals page (D27): a tab per deciding role the person holds (components/page-blocks, only with two
 * or more): College (the dean approves or rejects), Department (the chairperson endorses or sends back),
 * Institution (the administrator decides for colleges with no dean). Each tab is a data-table with a review dialog;
 * its forms post to that role's own actions.
 *
 * @var list<array{key:string,label:string,role:string,url:string}> $blocks
 * @var array{key:string,label:string,role:string,url:string}|null $active
 */
$active = $active ?? null;
$tabKey = $active['key'] ?? null;

$description = match ($tabKey) {
    'college'     => 'Requests to change a final grade in your college. Approving changes the grade; rejecting leaves it as it is.',
    'institution' => 'Requests to change a final grade in a college with no dean who decides them. Approving changes the grade; rejecting leaves it as it is.',
    'department'  => 'Requests to change a final grade in the departments you chair. Endorse one to send it on, or send it back with what needs to change.',
    default       => 'Grade changes waiting for your decision.',
};

// With several tabs, the page says what it holds; one tab keeps its own words (D26: its name stands in).
if (count($blocks) > 1) {
    $description = 'Grade changes waiting for your decision, a tab for each place you decide.';
}
?>

<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>

<div class="py-3">

<?php // The way back stays on the background, above the panel, not in the box. ?>
<?= view('components/back-link', ['backUrl' => site_url('/'), 'backLabel' => 'Back to dashboard'], ['saveData' => false]) ?>

<div class="flex flex-col gap-6 rounded-3xl bg-white p-5 shadow-sm sm:p-8" data-page-panel>

    <?= view('components/page-head', [
        'title'       => 'Approvals',
        'icon'        => 'tasks',
        'description' => $description,
    ], ['saveData' => false]) ?>

    <?= view('components/page-blocks', ['blocks' => $blocks, 'active' => $tabKey, 'ariaLabel' => 'Approvals'], ['saveData' => false]) ?>

    <?php if ($active === null): ?>

        <?= view('components/empty-state', [
            'icon'  => 'tasks',
            'title' => 'Nothing to decide here',
            'text'  => 'Grade-override requests reach a chairperson, a dean or an institutional administrator. Your institution\'s administrator assigns those roles and what they may do.',
        ], ['saveData' => false]) ?>

    <?php elseif (! empty($noCollege)): ?>

        <?= view('components/empty-state', [
            'icon'  => 'info',
            'title' => 'You are not assigned to a college yet',
            'text'  => 'Your institution\'s administrator assigns a dean to a college. Once that is done, your college\'s requests appear here.',
        ], ['saveData' => false]) ?>

    <?php elseif (! empty($noInstitution)): ?>

        <?= view('components/empty-state', [
            'icon'  => 'info',
            'title' => 'Your account is not linked to an institution',
            'text'  => 'The platform\'s administrator links an administrator to their institution. Once that is done, its requests appear here.',
        ], ['saveData' => false]) ?>

    <?php elseif ($tabKey === 'department'): ?>

        <?= $this->include('pages/approvals/partials/endorse') ?>

    <?php else: ?>

        <?= view('pages/approvals/partials/decide', $this->getData() + ['tabKey' => $tabKey], ['saveData' => false]) ?>

    <?php endif; ?>

</div>

</div>

<?= $this->endSection() ?>
