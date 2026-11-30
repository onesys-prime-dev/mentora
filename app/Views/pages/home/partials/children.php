<?php
/**
 * The parent's section: one row per linked child, opening that child's dashboard (D30), with how they stand
 * this term at a glance.
 *
 * @var array{children: list<array<string, mixed>>} $data each ParentDashboardService::forChild()
 */
$count = static fn (int $n, string $one): string => $n . ' ' . $one . ($n === 1 ? '' : 's');
?>

<!-- children (parent) -->
<div class="h-full min-h-0 flex flex-col bg-white/20 backdrop-blur-xl border border-white/30 shadow-xl rounded-3xl overflow-clip">

    <div class="shrink-0 flex items-center justify-between px-4 sm:px-6 py-3 bg-black/10">
        <span class="text-xl font-display" data-card-title>Your children</span>

        <a class="inline-flex items-center pointer-coarse:min-h-11 text-xs text-blue-800 font-medium hover:underline" href="<?= esc(site_url('calendar')) ?>">
            View calendar
        </a>
    </div>

    <div class="flex-1 min-h-0 overflow-y-auto scroll-area px-4 sm:px-6 py-4">
        <?php if ($data['children'] === []): ?>
            <?php // Every linked child's data failed to load (forChild() gave null): say so, not an empty list. ?>
            <?= view('components/empty-state', ['title' => 'Nothing to show yet', 'text' => "Your children's courses will appear here.", 'icon' => 'user'], ['saveData' => false]) ?>
        <?php else: ?>
        <ul class="flex flex-col gap-3">
            <?php foreach ($data['children'] as $child): ?>
                <li>
                    <a
                        class="flex items-center gap-3 p-4 bg-white/30 border border-black/5 shadow-md rounded-2xl transition hover:bg-white/50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand/50"
                        href="<?= esc(site_url('parent/children/' . (int) $child['child']['id'])) ?>"
                        data-home-child="<?= (int) $child['child']['id'] ?>">
                        <?= view('components/avatar', ['person' => ['id' => (int) $child['child']['id'], 'name' => (string) $child['child']['name']], 'size' => 'md'], ['saveData' => false]) ?>
                        <span class="flex flex-col min-w-0">
                            <span class="text-sm font-bold leading-tight truncate"><?= esc($child['child']['name']) ?></span>
                            <span class="text-xs text-gray-700">
                                <?= esc($count(count($child['courses']), 'course')) ?> · <?= esc($count(count($child['deadlines']), 'deadline')) ?>
                            </span>
                            <?php if ($child['attention'] !== []): ?>
                                <span class="flex items-center gap-1 text-xs font-semibold text-warn"><?= icon('attention', 'h-3.5 w-3.5') ?><?= esc($count(count($child['attention']), 'thing') . ' to look at') ?></span>
                            <?php endif; ?>
                        </span>
                    </a>
                </li>
            <?php endforeach; ?>
        </ul>
        <?php endif; ?>
    </div>

</div>
