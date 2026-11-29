<?php

/*
|--------------------------------------------------------------------------
| Page blocks — one tab per role block of a combined page (PageBlocks::for)
|--------------------------------------------------------------------------
| Params: blocks (required), active (key; the first block when missing or unknown), ariaLabel.
| A block may carry `count` (shown on its tab; null = none) and `countLabel` (read after it, e.g. "open").
| Renders nothing for fewer than two blocks: a single-role person sees no tabs.
|--------------------------------------------------------------------------
*/

if (count($blocks) < 2) {
    return;
}

$active = in_array($active ?? null, array_column($blocks, 'key'), true) ? $active : $blocks[0]['key'];
$tabs   = array_map(static fn (array $b): array => [
    'label'      => $b['label'],
    'href'       => $b['url'],
    'active'     => $b['key'] === $active,
    'count'      => $b['count'] ?? null,
    'countLabel' => $b['countLabel'] ?? null,
], $blocks);

echo view('components/tabs', ['tabs' => $tabs, 'ariaLabel' => $ariaLabel ?? 'Sections'], ['saveData' => false]);
