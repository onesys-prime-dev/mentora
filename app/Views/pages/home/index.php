<?php
/**
 * The one home (D22, mockup home.html pick A).
 *
 *   lg up   12 columns: the rail (3) holds the profile card and the top role's section; "Needs you" (4) is the tall
 *           middle; the other role sections, highest first, stack in the right column (5), which scrolls inside
 *           itself. One role only: its first widget stays in the rail and the rest fill the right column;
 *           with nothing for the right column, "Needs you" spans it too.
 *   phones  tabs "Needs you" + one per role (components/phone-tabs); the columns dissolve (max-lg:contents) so a
 *           hidden tab's cards leave no gap.
 *
 * @var list<string>                                     $roles         held, highest first (RolesHeld)
 * @var array<string, list<array<string, mixed>>>        $sections      role => widgets (DashboardController::widgets)
 * @var array{items: list<array<string, mixed>>, total: int} $needs
 * @var array<string, mixed>                             $profile
 * @var array<string, mixed>                             $academic_term
 * @var bool                                             $readOnly      viewing as someone (D9)
 * @var string                                           $tab           the phone tab to open on ('needs' or a role)
 * @var bool                                             $editing       edit mode (D3): every card with Hide/Show, Move up/down
 */
use App\Controllers\Dashboard\DashboardController;

$top    = $roles[0];
// A role whose every card the person hid has no section (and no tab); the optional college strip alone is not one.
$others = array_values(array_filter(array_slice($roles, 1), static fn (string $role): bool => array_filter($sections[$role], static fn (array $w): bool => empty($w['optional'])) !== []));

// One role: the rail keeps its first card, the right column takes the rest (no empty column). Never the college
// strip: with the first card hidden it would come first and land in the narrow rail.
$lead        = key(array_filter($sections[$top], static fn (array $w): bool => empty($w['optional'])));
$railWidgets = $others === [] ? ($lead === null ? [] : [$sections[$top][$lead]]) : $sections[$top];
$restWidgets = $others === [] ? array_values(array_filter($sections[$top], static fn (int $i): bool => $i !== $lead, ARRAY_FILTER_USE_KEY)) : [];

// Nothing for the right column (one role with one card: a parent, a blocked role): "Needs you" takes its width.
$hasRight = $restWidgets !== [] || $others !== [];

$tabs = [['key' => 'needs', 'label' => 'Needs you', 'dot' => $needs['total'] > 0]];

foreach ([$top, ...$others] as $role) {
    $tabs[] = ['key' => $role, 'label' => DashboardController::label($role), 'dot' => false];
}

// A tab asked for that is not on the page (its role's cards all hidden) opens on "Needs you".
$tab = in_array($tab ?? 'needs', array_column($tabs, 'key'), true) ? ($tab ?? 'needs') : 'needs';

$section = fn (string $role, array $widgets, string $layout, bool $named = true): string => view('pages/home/partials/section', [
    'user' => $user, 'role' => $role, 'label' => DashboardController::label($role), 'widgets' => $widgets,
    'layout' => $layout, 'named' => $named, 'readOnly' => $readOnly, 'editing' => $editing, 'active' => $tab === $role,
], ['saveData' => false]);
?>

<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>

<div class="flex flex-col gap-5 lg:h-full lg:min-h-0" data-home<?= $readOnly ? ' data-home-readonly' : '' ?><?= $editing ? ' data-home-editing' : '' ?>>

    <?php if ($editing): ?>
        <?php // Every edit button posts here (form="home-layout"), so no form wraps a card that has its own forms. ?>
        <?php // tab: Reset without scripts comes back on the open tab (a card's change goes back to its own). ?>
        <form id="home-layout" method="post" action="<?= site_url('dashboard/layout') ?>" hidden><?= csrf_field() ?><input type="hidden" name="tab" value="<?= esc($tab, 'attr') ?>"></form>
        <p class="sr-only" role="status" data-layout-status></p>
    <?php endif; ?>

    <div class="flex flex-wrap justify-between items-center gap-3 shrink-0">

        <h1 class="flex flex-wrap items-center gap-x-3 text-fluid-h1 lg:text-3xl font-display">
            <?php if ($academic_term !== []): ?>
                <span class="font-bold">A.Y <?= esc($academic_term['academic_year']) ?></span>
                <span aria-hidden="true">-</span>
                <span><?= esc($academic_term['name']) ?></span>
            <?php else: ?>
                <?php // Between terms, or before the first one opens: a real state, not an error. ?>
                <span class="font-bold text-neutral">No active term</span>
            <?php endif; ?>
        </h1>

        <div class="flex flex-wrap items-center gap-3 max-sm:w-full">
            <?php if ($editing): ?>
                <p class="text-sm text-neutral" id="home-edit-hint">Hide, show or move your cards. &ldquo;Needs you&rdquo; stays first.</p>
                <?= view('components/button', ['label' => 'Reset to default', 'variant' => 'outline', 'size' => 'sm', 'type' => 'submit', 'attrs' => ['form' => 'home-layout', 'name' => 'reset', 'value' => '1']], ['saveData' => false]) ?>
                <?= view('components/button', ['label' => 'Done', 'size' => 'sm', 'href' => site_url('/')], ['saveData' => false]) ?>
            <?php elseif (! $readOnly): ?>
                <?= view('components/button', ['label' => 'Edit dashboard', 'variant' => 'outline', 'size' => 'sm', 'href' => site_url('/') . '?edit=1', 'attrs' => ['data-home-edit' => true]], ['saveData' => false]) ?>
            <?php endif; ?>

            <?= $this->include('components/search') ?>
        </div>

    </div>

    <?= view('components/phone-tabs', ['label' => 'Home sections', 'tabs' => $tabs, 'active' => $tab], ['saveData' => false]) ?>

    <div class="grid grid-cols-1 gap-5 lg:grid-cols-12 lg:flex-1 lg:min-h-0">

        <!-- Identity rail: who you are, every role you hold, then your top role's section. -->
        <div class="lg:col-span-3 flex flex-col gap-5 lg:min-h-0 lg:overflow-y-auto scroll-area max-lg:contents" data-home-rail>
            <div class="shrink-0" data-phone-panel="<?= esc($top, 'attr') ?>"<?= $tab === $top ? ' data-phone-active' : '' ?>>
                <?= view('pages/home/partials/identity', ['user' => $user, 'profile' => $profile, 'roles' => $roles], ['saveData' => false]) ?>
            </div>

            <?= $section($top, $railWidgets, 'stack') ?>
        </div>

        <!-- Needs you: the tall middle. -->
        <div class="<?= $hasRight ? 'lg:col-span-4' : 'lg:col-span-9' ?> lg:min-h-0" data-home-needs data-phone-panel="needs"<?= $tab === 'needs' ? ' data-phone-active' : '' ?>>
            <?= view('pages/home/partials/needs-you', ['needs' => $needs], ['saveData' => false]) ?>
        </div>

        <?php if ($hasRight): ?>
        <!-- The other roles, highest first. -->
        <div class="lg:col-span-5 flex flex-col gap-5 lg:min-h-0 lg:overflow-y-auto scroll-area max-lg:contents" data-home-others>
            <?php if ($restWidgets !== []): ?>
                <?= $section($top, $restWidgets, 'grid', false) ?>
            <?php endif; ?>

            <?php foreach ($others as $role): ?>
                <?= $section($role, $sections[$role], 'grid') ?>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>

    </div>

</div>

<?= $this->endSection() ?>
