<?php
/**
 * One card in edit mode (D3): its name, "Hidden" when hidden, and Hide/Show, Move up, Move down. Each button posts
 * to the page's #home-layout form (no form inside a card; cards may hold their own). The card itself is inert:
 * a click or Tab lands on the edit buttons only. A hidden card stays listed, dimmed, so it can be shown again.
 *
 * @var string               $key    "role:name" (DashboardLayout)
 * @var string               $label  the role section's name
 * @var array<string, mixed> $cell   ['html', 'wide', 'tall', 'widget' => [..., 'hidden', 'first', 'last']]
 * @var string               $class
 */
$widget = $cell['widget'];
$hidden = ! empty($widget['hidden']);
// The title the card itself shows (its data-card-title); a card with none (or an error card) is named from its key.
$name = preg_match('/<(\w+)[^>]*\sdata-card-title[^>]*>(.*?)<\/\1>/s', $cell['html'], $m) === 1 ? trim(html_entity_decode(strip_tags($m[2]), ENT_QUOTES)) : '';
$name = $name !== '' ? $name : ucfirst(str_replace('-', ' ', substr($key, strpos($key, ':') + 1)));
$button = static fn (string $text, string $op, bool $off = false): string => view('components/button', [
    'label' => $text, 'variant' => 'outline', 'size' => 'sm', 'type' => 'submit',
    'attrs' => ['form' => 'home-layout', 'name' => 'op', 'value' => $op . '|' . $key, 'aria-label' => "{$text}: {$name} ({$label})"] + ($off ? ['disabled' => true] : []),
], ['saveData' => false]);
?>
<div class="<?= esc($class, 'attr') ?>" data-layout-key="<?= esc($key, 'attr') ?>"<?= $hidden ? ' data-layout-hidden' : '' ?>>
    <div class="flex flex-wrap items-center gap-2 px-1">
        <span class="text-sm font-semibold"><?= esc($name) ?></span>
        <?php if ($hidden): ?>
            <?= view('components/status-badge', ['label' => 'Hidden'], ['saveData' => false]) ?>
        <?php endif; ?>
        <span class="ml-auto flex flex-wrap gap-2">
            <?= $button($hidden ? 'Show' : 'Hide', 'toggle') ?>
            <?= $button('Move up', 'up', ! empty($widget['first'])) ?>
            <?= $button('Move down', 'down', ! empty($widget['last'])) ?>
        </span>
    </div>
    <div class="rounded-3xl outline-2 outline-dashed outline-brand/40 outline-offset-2<?= ! empty($cell['tall']) ? ' lg:h-[34rem]' : ($cell['wide'] ? '' : ' lg:h-80') ?><?= $hidden ? ' opacity-50' : '' ?>" inert><?= $cell['html'] ?></div>
</div>
