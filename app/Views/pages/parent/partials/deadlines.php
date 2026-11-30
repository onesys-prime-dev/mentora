<?php
/**
 * What is due in the next 14 days, a glass card (D21): title, course, when, and whether the child has handed it
 * in. Never a score. Long lists scroll inside the card.
 *
 * @var list<array{title: string, course_code: string, due_ts: int, status: string}> $deadlines
 */
?>

<section class="h-full min-h-0 flex flex-col bg-white/20 backdrop-blur-xl border border-white/30 shadow-xl rounded-3xl overflow-clip" aria-labelledby="parent-deadlines" data-parent-deadlines>
    <div class="shrink-0 flex items-center justify-between gap-3 px-4 sm:px-6 py-3 bg-black/10">
        <h2 id="parent-deadlines" class="text-xl font-display">Deadlines</h2>
        <span class="text-xs text-gray-700">Next 14 days</span>
    </div>

    <div class="flex-1 min-h-0 overflow-y-auto scroll-area px-4 sm:px-6 py-4">
        <?php if ($deadlines === []): ?>
            <p class="text-sm text-gray-700">No deadlines in the next 14 days.</p>
        <?php else: ?>
            <ul class="flex flex-col divide-y divide-black/5">
                <?php foreach ($deadlines as $deadline): ?>
                    <li class="flex flex-col gap-0.5 py-2 text-sm">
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
</section>
