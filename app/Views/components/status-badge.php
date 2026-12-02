<?php

/*
|--------------------------------------------------------------------------
| Status badge — one pill for every status in the Course Workspace
|--------------------------------------------------------------------------
| Params: label (required), tone (success|warning|danger|info|neutral),
| icon (registry name — status never relies on colour alone).
|--------------------------------------------------------------------------
*/

$tone = $tone ?? 'neutral';
$icon = $icon ?? null;

$classes = match ($tone) {
    'success' => 'bg-success-tint text-success',
    'warning' => 'bg-warn-tint text-warn',
    'danger'  => 'bg-danger-tint text-danger',
    'info'    => 'bg-brand/10 text-brand-dark',
    default   => 'bg-gray-100 text-neutral',
};
?>

<span class="inline-flex shrink-0 items-center gap-1 rounded-full px-3 py-1 text-xs font-bold <?= $classes ?>" data-status-badge>
    <?php if ($icon !== null): ?>
        <?= icon($icon, 'h-3 w-3 text-current') ?>
    <?php endif; ?>
    <?= esc($label) ?>
</span>
