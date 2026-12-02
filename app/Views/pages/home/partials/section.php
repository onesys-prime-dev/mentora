<?php
/**
 * One role's section of the home: a quiet role label, then that role's widgets, each drawn as the role
 * (ActingRole::within) so its links and wording are that role's. A widget whose data could not be worked out
 * (data null), or that fails to draw, shows an error in its own card; the rest of the section is unaffected.
 *
 * @var \CodeIgniter\Shield\Entities\User $user
 * @var string                            $role
 * @var string                            $label
 * @var list<array{partial: string, data: ?array, optional?: bool, strip?: bool, tall?: bool}> $widgets
 * @var string                            $layout   'stack' (the rail) or 'grid' (the right column)
 * @var bool                              $named    false for the second half of a one-role home (no second label)
 * @var bool                              $readOnly
 * @var bool                              $active   its phone tab is the selected one (data-phone-active)
 * @var bool                              $editing  edit mode (D3): each keyed card gets Hide/Show, Move up, Move down
 */
use App\Services\Auth\ActingRole;

$layout ??= 'grid';
$named  ??= true;
$editing ??= false;
$active  ??= false;

$errorCard = static fn (): string => '<div class="h-full min-h-0 flex flex-col justify-center bg-white/20 backdrop-blur-xl border border-white/30 shadow-xl rounded-3xl overflow-clip p-4" data-widget-error>'
    . view('components/error-state', ['title' => 'We could not load this card', 'text' => 'Something went wrong on our side. Nothing has been lost.', 'retryUrl' => site_url('/')], ['saveData' => false])
    . '</div>';

$cells = ActingRole::within($role, static function () use ($widgets, $user, $readOnly, $errorCard): array {
    $out = [];

    foreach ($widgets as $widget) {
        if ($widget['data'] === null) {
            $out[] = ['html' => $errorCard(), 'wide' => false, 'tall' => false, 'widget' => $widget];

            continue;
        }

        try {
            $html = view($widget['partial'], ['user' => $user, 'data' => $widget['data'], 'readOnly' => $readOnly], ['saveData' => false]);
        } catch (\Throwable $e) {
            log_message('error', 'Home widget failed to draw: ' . $e->getMessage());
            $html = $errorCard();
        }

        // An optional strip with nothing to say takes no room (strip_tags: CI_DEBUG wraps a view in comments).
        if (! empty($widget['optional']) && trim(strip_tags($html)) === '') {
            continue;
        }

        // A strip (the college's posts, a row of pills) runs full width at its own height.
        // A tall card (the student's My courses, H3) runs full width too, at a taller fixed height from lg up.
        $out[] = ['html' => $html, 'wide' => ! empty($widget['optional']) || ! empty($widget['strip']) || ! empty($widget['tall']), 'tall' => ! empty($widget['tall']), 'widget' => $widget];
    }

    return $out;
});

// The right column is 5/12 of the page: one card per row (mockup A) until 3xl: below it two cards would squeeze their text (the admin sidebar takes 16rem).
$grid = $layout === 'stack' ? 'flex flex-col gap-5' : 'grid grid-cols-1 gap-5 md:grid-cols-2 lg:grid-cols-1 3xl:grid-cols-2';
$wide = $layout === 'stack' ? '' : ' md:col-span-2 lg:col-span-1 3xl:col-span-2';
?>

<?php if ($cells === []) {
    return; // every card hidden (the top role's rail keeps just the profile card): no empty labelled section
} ?>
<section class="flex flex-col gap-3 shrink-0" data-phone-panel="<?= esc($role, 'attr') ?>"<?= $active ? ' data-phone-active' : '' ?><?= $named ? ' id="home-section-' . esc($role, 'attr') . '" data-home-section="' . esc($role, 'attr') . '" aria-label="' . esc($label, 'attr') . '"' : ' aria-label="' . esc($label, 'attr') . ', more"' ?>>
    <?php if ($named): ?>
        <h2 class="px-1 text-sm font-semibold text-neutral max-lg:sr-only"><?= esc($label) ?></h2>
    <?php endif; ?>

    <div class="<?= $grid ?>">
        <?php foreach ($cells as $cell): ?>
            <?php // A fixed card height from lg up, so long lists scroll inside their card; on a phone a card sizes to its content. ?>
            <?php $key = $editing ? ($cell['widget']['key'] ?? null) : null; ?>
            <?php if ($key === null): ?>
                <div class="min-w-0<?= $cell['tall'] ? $wide . ' lg:h-[34rem]' : ($cell['wide'] ? $wide : ' lg:h-80') ?>"<?= $cell['tall'] ? ' data-home-tall' : '' ?>><?= $cell['html'] ?></div>
            <?php else: ?>
                <?= view('pages/home/partials/edit-cell', ['key' => $key, 'label' => $label, 'cell' => $cell, 'class' => 'min-w-0 flex flex-col gap-2' . ($cell['wide'] ? $wide : '')], ['saveData' => false]) ?>
            <?php endif; ?>
        <?php endforeach; ?>
    </div>
</section>
