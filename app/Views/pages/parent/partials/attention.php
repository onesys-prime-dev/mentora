<?php
/**
 * "Needs attention" for the child, a glass card (D21): at-risk courses, work not handed in, final grades just
 * released, then what is due in the next 14 days (H11: the Deadlines card folded in here). Each line carries an
 * icon and words, never colour alone; a deadline never shows a score. Long lists scroll inside the card.
 *
 * @var list<array{kind: string, tone: string, text: string, offering_id: int}>         $items
 * @var list<array{title: string, course_code: string, due_ts: int, status: string}> $deadlines
 */
$deadlines ??= [];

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

    <?php // Text only (no links): focusable, so the keyboard can scroll it when the list is long. ?>
    <div class="flex-1 min-h-0 overflow-y-auto scroll-area px-4 sm:px-6 py-4 flex flex-col gap-4 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand/50" tabindex="0" role="region" aria-labelledby="parent-attention">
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

        <div class="flex flex-col gap-1" role="group" aria-labelledby="parent-due">
            <h3 id="parent-due" class="text-xs font-semibold text-neutral">Due in the next 14 days</h3>
            <?php if ($deadlines === []): ?>
                <p class="text-sm text-gray-700">Nothing due.</p>
            <?php else: ?>
                <ul class="flex flex-col divide-y divide-black/5">
                    <?php foreach ($deadlines as $deadline): ?>
                        <li class="flex flex-col gap-0.5 py-2 text-sm" data-parent-deadline>
                            <span class="min-w-0 break-words font-semibold"><?= esc($deadline['title']) ?> <span class="font-normal text-gray-700">· <?= esc($deadline['course_code']) ?></span></span>
                            <span class="flex flex-wrap items-center justify-between gap-x-3 text-xs text-gray-700">
                                <time datetime="<?= esc(date('c', $deadline['due_ts']), 'attr') ?>"><?= esc(date('D j M, g:i A', $deadline['due_ts'])) ?></time>
                                <span class="font-medium"><?= esc($deadline['status']) ?></span>
                            </span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </div>
    </div>
</section>
