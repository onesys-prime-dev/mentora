<?php
/**
 * "Needs you" (D13, D22): what waits on this person across every role, ranked by NeedsYou. Each tier is a
 * coloured group with an icon and a count (design A, Phase 10), and a due time says its urgency in words; each item carries the role chip the notifications list uses. The home shows the top items with
 * "See all (n)"; /needs-you shows them all (full = true, no card height cap, no "See all").
 *
 * @var array{items: list<array<string, mixed>>, total: int} $needs
 * @var bool                                                  $full
 */
use App\Services\Dashboard\NeedsYou;

$full ??= false;

// Design A (Phase 10): each group in its own tone with an icon and a count; colour is never the only cue.
// Literal class names, so Tailwind finds them.
$tiers = [
    1 => ['name' => 'Waiting on you', 'icon' => 'attention', 'tint' => 'bg-danger-tint text-danger', 'text' => 'text-danger', 'edge' => 'border-l-danger'],
    2 => ['name' => 'Due this week', 'icon' => 'clock', 'tint' => 'bg-warn-tint text-warn', 'text' => 'text-warn', 'edge' => 'border-l-warn'],
    3 => ['name' => 'Heads-up', 'icon' => 'bell', 'tint' => 'bg-neutral-tint text-neutral', 'text' => 'text-neutral', 'edge' => 'border-l-neutral/40'],
];

$perTier = array_count_values(array_map(static fn (array $item): int => (int) $item['tier'], $needs['items']));

/**
 * How urgent a due time is, in words and a tone: past is "Overdue · Nov 2", within a day "Today 3:00 PM" /
 * "Tomorrow 9:00 AM", within the week "Thu 9:00 AM", else "Dec 4".
 *
 * @return array{0: string, 1: string, 2: string} [label, urgency, pill classes]
 */
$due = static function (string $at): array {
    $time = strtotime($at);
    $now  = time();

    if ($time < $now) {
        return ['Overdue · ' . date('M j', $time), 'overdue', 'bg-danger-tint text-danger'];
    }

    // Named by calendar day; amber only within 24 hours (tomorrow evening is still "Tomorrow", in grey).
    $day = match (date('Y-m-d', $time)) {
        date('Y-m-d', $now)                       => 'Today ',
        date('Y-m-d', strtotime('+1 day', $now)) => 'Tomorrow ',
        default                                   => null,
    };

    if ($time - $now < 86400) {
        return [$day . date('g:i A', $time), 'soon', 'bg-warn-tint text-warn'];
    }

    return [$day !== null ? $day . date('g:i A', $time) : ($time - $now < 6 * 86400 ? date('D g:i A', $time) : date('M j', $time)), 'later', 'bg-neutral-tint text-neutral'];
};

$shown = null;

// Role chips only for someone with two or more roles, as on notifications (decision 3).
$viewer  = auth()->user();
$chips ??= $viewer !== null && \App\Services\Notifications\NotificationRoles::showsFor($viewer);
?>

<!-- needs you -->
<div class="<?= $full ? '' : 'h-full min-h-0 ' ?>flex flex-col bg-white/20 backdrop-blur-xl border border-white/30 shadow-xl rounded-3xl overflow-clip" aria-labelledby="needs-you-title">

    <div class="card-head shrink-0 flex items-center justify-between px-4 sm:px-6 py-3 bg-black/10">
        <h2 id="needs-you-title" class="text-xl font-display font-normal" data-card-title><?php if ($full): ?>Needs you<?php else: ?><a class="card-head-link" href="<?= esc(site_url('needs-you')) ?>" data-card-header>Needs you</a><?php endif; ?></h2>

        <?php if (! $full && $needs['total'] > 0): ?>
            <span class="inline-flex items-center gap-1 text-xs text-blue-800 font-medium" data-needs-all>
                See all (<?= (int) $needs['total'] ?>) <span aria-hidden="true">›</span>
            </span>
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
                    <?php $tier = $tiers[$item['tier']] ?? $tiers[3]; ?>
                    <?php if ($item['tier'] !== $shown): ?>
                        <?php $shown = $item['tier']; ?>
                        <li class="flex items-center gap-2 px-0.5 pt-3 first:pt-0" data-needs-tier="<?= (int) $item['tier'] ?>">
                            <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full <?= $tier['tint'] ?>"><?= icon($tier['icon'], 'h-3.5 w-3.5') ?></span>
                            <span class="text-sm font-bold <?= $tier['text'] ?>"><?= esc($tier['name']) ?></span>
                            <span class="ml-auto rounded-full px-2 py-0.5 text-xs font-bold <?= $tier['tint'] ?>" data-needs-tier-count><?= (int) ($perTier[$item['tier']] ?? 0) ?></span>
                        </li>
                    <?php endif; ?>
                    <?php
                    [$dueLabel, $urgency, $duePill] = $item['due'] !== null ? $due($item['due']) : ['', '', ''];
                    $quiet   = (int) $item['tier'] === 3;
                    // How long it has waited, for what has no date of its own (a dated item shows its date instead).
                    $waiting = (int) $item['tier'] === 1 && $item['due'] === null && ! empty($item['since']) ? (int) floor((time() - strtotime((string) $item['since'])) / 86400) : null;
                    // "New today" only for today's: yesterday evening's is a day old by the calendar.
                    $waiting = $waiting === 0 && date('Y-m-d', strtotime((string) $item['since'])) !== date('Y-m-d') ? 1 : $waiting;
                    ?>
                    <li>
                        <a
                            class="flex flex-col gap-1 border border-black/5 border-l-4 <?= $tier['edge'] ?> rounded-2xl transition hover:bg-white/50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand/50 <?= $quiet ? 'px-3 py-2.5 bg-white/20' : 'p-3 bg-white/30 shadow-md' ?>"
                            href="<?= esc($item['url']) ?>"
                            data-needs-item data-needs-role="<?= esc($item['role'], 'attr') ?>" data-needs-urgency="<?= esc($urgency, 'attr') ?>">
                            <?php if ($chips || $dueLabel !== '' || $waiting !== null): ?>
                                <span class="flex flex-wrap items-center gap-2">
                                    <?php if ($chips): ?>
                                        <span class="rounded-full bg-brand-tint px-2 py-0.5 text-[10px] font-semibold text-brand" data-role="role-chip"><?= esc($item['label']) ?></span>
                                    <?php endif; ?>
                                    <?php if ($dueLabel !== ''): ?>
                                        <span class="rounded-full px-2 py-0.5 text-[11px] font-semibold <?= $duePill ?>" data-needs-due><?= esc($dueLabel) ?></span>
                                    <?php endif; ?>
                                    <?php if ($waiting !== null): ?>
                                        <span class="rounded-full bg-danger-tint px-2 py-0.5 text-[11px] font-semibold text-danger" data-needs-waiting><?= $waiting < 1 ? 'New today' : 'Waiting ' . $waiting . ($waiting === 1 ? ' day' : ' days') ?></span>
                                    <?php endif; ?>
                                </span>
                            <?php endif; ?>
                            <span class="<?= $quiet ? 'text-[13px] font-semibold' : 'text-sm font-bold' ?> leading-snug"><?= esc($item['title']) ?></span>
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
