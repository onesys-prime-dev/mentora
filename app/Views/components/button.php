<?php

/*
|--------------------------------------------------------------------------
| Button — the one pill button (a link when it has an href)
|--------------------------------------------------------------------------
| Params: label (required), variant (primary|outline), size (sm|md), href (renders <a>),
| type (button|submit, default button; ignored with href), attrs (name => value; true = bare attribute).
| The focus ring is always there; on a touch screen the target grows to 44px.
|--------------------------------------------------------------------------
*/

$variant = $variant ?? 'primary';
$size    = $size ?? 'md';
$href    = $href ?? null;
$type    = $type ?? 'button';
$attrs   = $attrs ?? [];

$class = 'inline-flex items-center justify-center rounded-full font-semibold transition pointer-coarse:min-h-11 pointer-coarse:min-w-11 '
    . 'focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand/50 disabled:opacity-40 disabled:cursor-not-allowed '
    . ($size === 'sm' ? 'px-3 py-1 text-xs ' : 'px-5 py-2 text-sm ')
    . ($variant === 'outline' ? 'border border-brand text-brand hover:bg-brand/10' : 'bg-brand text-white hover:bg-brand-dark');

$extra = '';

foreach ($attrs as $name => $value) {
    $extra .= $value === true ? ' ' . esc((string) $name, 'attr') : ' ' . esc((string) $name, 'attr') . '="' . esc((string) $value) . '"';
}
?>
<?php if ($href !== null): ?>
<a href="<?= esc($href) ?>" class="<?= $class ?>"<?= $extra ?>><?= esc($label) ?></a>
<?php else: ?>
<button type="<?= $type === 'submit' ? 'submit' : 'button' ?>" class="<?= $class ?>"<?= $extra ?>><?= esc($label) ?></button>
<?php endif; ?>
