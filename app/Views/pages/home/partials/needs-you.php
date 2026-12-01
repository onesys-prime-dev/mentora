<?php
/**
 * "Needs you" (D13, D22): what waits on this person across every role, ranked by NeedsYou. Tiers are quiet
 * sub-labels; each item carries the role chip the notifications list uses. The home shows the top items with
 * "See all (n)"; /needs-you shows them all (full = true, no card height cap, no "See all").
 *
 * @var array{items: list<array<string, mixed>>, total: int} $needs
 * @var bool                                                  $full
 */
use App\Services\Dashboard\NeedsYou;

$full ??= false;

$tiers = [1 => 'Waiting on you', 2 => 'Due this week', 3 => 'Heads-up'];

/** "Overdue · Nov 2" once past, "Thu 9:00 AM" within the week, else "Dec 4". */
$due = static function (?string $at): string {
    if ($at === null) {
        return '';
    }

    $time = strtotime($at);

    if ($time < time()) {
        return 'Overdue · ' . date('M j', $time);
    }

    return $time - time() < 6 * 86400 ? date('D g:i A', $time) : date('M j', $time);
};

$shown = null;

// Role chips only for someone with two or more roles, as on notifications (decision 3).
$viewer  = auth()->user();
$chips ??= $viewer !== null && \App\Services\Notifications\NotificationRoles::showsFor($viewer);
?>

<!-- needs you -->
<div class="<?= $full ? '' : 'h-full min-h-0 ' ?>flex flex-col bg-white/20 backdrop-blur-xl border border-white/30 shadow-xl rounded-3xl overflow-clip" aria-labelledby="needs-you-title">

    <div class="shrink-0 flex items-center justify-between px-4 sm:px-6 py-3 bg-black/10">
        <h2 id="needs-you-title" class="text-xl font-display font-normal">Needs you</h2>

        <?php if (! $full && $needs['total'] > 0): ?>
            <a class="inline-flex items-center pointer-coarse:min-h-11 text-xs text-blue-800 font-medium hover:underline" href="<?= esc(site_url('needs-you')) ?>" data-needs-all>
                See all (<?= (int) $needs['total'] ?>)
            </a>
        <?php endif; ?>
    </div>

    <div class="flex-1 min-h-0 overflow-y-auto scroll-area px-4 sm:px-6 py-4">

        <?php if ($needs['items'] === []): ?>

            <div class="h-full flex flex-col justify-center items-center gap-2 text-center py-10" data-needs-empty>
                <div class="w-12 h-12 flex justify-center items-center rounded-full bg-white/40 border border-black/5">
                    <?= icon('check', 'w-6 h-6 text-success') ?>
                </div>
                <span class="text-sm font-medium text-gray-700"><?= esc(NeedsYou::EMPTY) ?></span>
                <span class="text-xs text-gray-600 leading-snug">Nothing is waiting on you. New requests, deadlines and heads-ups appear here.</span>
            </div>

        <?php else: ?>

            <ul class="flex flex-col gap-2">
                <?php foreach ($needs['items'] as $item): ?>
                    <?php if ($item['tier'] !== $shown): ?>
                        <?php $shown = $item['tier']; ?>
                        <li class="px-1 pt-2 first:pt-0 text-xs font-semibold text-neutral" data-needs-tier="<?= (int) $item['tier'] ?>"><?= esc($tiers[$item['tier']] ?? '') ?></li>
                    <?php endif; ?>
                    <li>
                        <a
                            class="flex flex-col gap-1 p-3 bg-white/30 border border-black/5 shadow-md rounded-2xl transition hover:bg-white/50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand/50"
                            href="<?= esc($item['url']) ?>"
                            data-needs-item data-needs-role="<?= esc($item['role'], 'attr') ?>">
                            <span class="flex flex-wrap items-center gap-2">
                                <?php if ($chips): ?>
                                    <span class="rounded-full bg-brand-tint px-2 py-0.5 text-[10px] font-semibold text-brand" data-role="role-chip"><?= esc($item['label']) ?></span>
                                <?php endif; ?>
                                <?php if ($item['due'] !== null): ?>
                                    <span class="text-xs font-semibold text-warn"><?= esc($due($item['due'])) ?></span>
                                <?php endif; ?>
                            </span>
                            <span class="text-sm font-bold leading-snug"><?= esc($item['title']) ?></span>
                            <?php if ($item['meta'] !== ''): ?>
                                <span class="text-xs text-gray-700 leading-snug"><?= esc($item['meta']) ?></span>
                            <?php endif; ?>
                        </a>
                    </li>
                <?php endforeach; ?>
            </ul>

        <?php endif; ?>

    </div>

</div>
