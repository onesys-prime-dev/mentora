<?php
/**
 * "Needs attention" for the child, a glass card (D21): at-risk courses, work not handed in, final grades just
 * released. Each line carries an icon and words, never colour alone. Long lists scroll inside the card.
 *
 * @var list<array{kind: string, tone: string, text: string, offering_id: int}> $items
 */
$tones = [
    'warning' => ['attention', 'text-warn'],
    'danger'  => ['attention', 'text-danger'],
    'success' => ['check', 'text-success'],
];
?>

<section class="h-full min-h-0 flex flex-col bg-white/20 backdrop-blur-xl border border-white/30 shadow-xl rounded-3xl overflow-clip" aria-labelledby="parent-attention" data-parent-attention>
    <div class="shrink-0 flex items-center justify-between gap-3 px-4 sm:px-6 py-3 bg-black/10">
        <h2 id="parent-attention" class="text-xl font-display">Needs attention</h2>
        <?php if ($items !== []): ?>
            <span class="text-xs text-gray-700"><?= count($items) ?></span>
        <?php endif; ?>
    </div>

    <div class="flex-1 min-h-0 overflow-y-auto scroll-area px-4 sm:px-6 py-4">
        <?php if ($items === []): ?>
            <p class="flex items-center gap-2 text-sm text-gray-700">
                <?= icon('check', 'h-4 w-4 shrink-0 text-success') ?>
                Nothing needs attention right now.
            </p>
        <?php else: ?>
            <ul class="flex flex-col gap-3">
                <?php foreach ($items as $item): ?>
                    <?php [$symbol, $colour] = $tones[$item['tone']] ?? $tones['warning']; ?>
                    <li class="flex items-start gap-2 text-sm" data-attention="<?= esc($item['kind']) ?>">
                        <?= icon($symbol, 'mt-0.5 h-4 w-4 shrink-0 ' . $colour) ?>
                        <span><?= esc($item['text']) ?></span>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </div>
</section>
