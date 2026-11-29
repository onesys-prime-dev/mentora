<?php
/**
 * The one Courses page (D25): a tab per role block (components/page-blocks, only with two or
 * more), the open block below it. Each block's cards open the course in that block's role.
 *
 * @var list<array{key:string,label:string,role:string,url:string}> $blocks
 * @var array{key:string,label:string,role:string,url:string}|null $active
 */
$active = $active ?? null;
$key    = $active['key'] ?? null;

$description = match ($key) {
    'teaching'   => 'The courses you teach this term.',
    'enrolled'   => 'The courses you are enrolled in.',
    'college'    => 'Every course in your college. You can look, not change.',
    'department' => 'Every course in the departments you chair.',
    default      => 'Your courses.',
};

// With several blocks, the page says what it holds; one block keeps its own words (D26: its name stands in).
if (count($blocks) > 1) {
    $description = 'Courses you teach or take, and the courses you oversee.';
}
?>

<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>

<div class="flex flex-col lg:h-full lg:min-h-0">

<?php // The way back stays on the background, above the panel, not in the box. ?>
<?= view('components/back-link', ['backUrl' => site_url('/'), 'backLabel' => 'Back to dashboard'], ['saveData' => false]) ?>

<div class="flex flex-col gap-6 rounded-3xl bg-white p-5 shadow-sm sm:p-8 lg:min-h-0 lg:flex-1 lg:overflow-y-auto lg:overscroll-contain lg:scroll-smooth lg:[scrollbar-width:none] lg:[&::-webkit-scrollbar]:hidden" data-page-panel>

    <?= view('components/page-head', [
        'title'       => 'Courses',
        'icon'        => 'hat',
        'description' => $description,
    ], ['saveData' => false]) ?>

    <?= view('components/page-blocks', ['blocks' => $blocks, 'active' => $key, 'ariaLabel' => 'Courses'], ['saveData' => false]) ?>

    <?php if ($active === null): ?>

        <?= view('components/empty-state', [
            'icon'  => 'hat',
            'title' => 'No courses here',
            'text'  => 'You have no courses to teach, take or oversee. Your institution\'s administrator assigns them.',
        ], ['saveData' => false]) ?>

    <?php elseif ($key === 'college'): ?>

        <?= $this->include('pages/courses/partials/college-block') ?>

    <?php elseif ($key === 'department'): ?>

        <?= $this->include('pages/courses/partials/department-block') ?>

    <?php else: ?>

        <?= $this->include('pages/courses/partials/own-block') ?>

    <?php endif; ?>

</div>

</div>

<?= $this->endSection() ?>
