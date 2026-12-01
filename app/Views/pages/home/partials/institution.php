<?php
/**
 * The Institution section of the home (D8, D31: the institutional administrator's old home as glass cards), in
 * three cards: the institution (status, what needs attention, the snapshot), plan and people, recent activity
 * and quick access. The setup tools stay in the Administration area with its side menu.
 *
 * @var array<string, mixed> $data InstitutionHome::for() + part (overview|plan|activity)
 */
$institution = $data['institution'];
$snapshot    = $data['snapshot'];
$usage       = $data['usage'];

$statusTone  = ['active' => 'success', 'pending' => 'info', 'read_only' => 'warning', 'past' => 'danger'];
$statusLabel = ['active' => 'Active', 'pending' => 'Pending', 'read_only' => 'Read-only', 'past' => 'Past'];
$status      = (string) $institution['status'];

$roleLabels = ['student' => 'Students', 'instructor' => 'Instructors', 'chairperson' => 'Chairpersons', 'dean' => 'Deans', 'institutional_admin' => 'Administrators', 'parent' => 'Parents'];
$term       = $snapshot['activeTerm'];
$canExport  = in_array($status, ['read_only', 'past'], true);

// The alert below already says an institution is read-only or past; do not say it twice.
$attention = array_values(array_filter($data['attention'], static fn (array $item): bool => ! ($item['key'] === 'subscription' && in_array($status, ['read_only', 'past'], true))));

$toneSurface = [
    'danger'  => 'border-danger/30 bg-danger-tint',
    'warning' => 'border-warn/30 bg-warn-tint',
    'info'    => 'border-brand/20 bg-brand-tint',
];
$toneIcon = ['danger' => 'warning', 'warning' => 'attention', 'info' => 'info'];
$toneWord = ['danger' => 'Problem', 'warning' => 'Warning', 'info' => 'Note'];

$card = 'h-full min-h-0 flex flex-col bg-white/20 backdrop-blur-xl border border-white/30 shadow-xl rounded-3xl overflow-clip';
$head = 'shrink-0 flex flex-wrap items-center justify-between gap-2 px-4 sm:px-6 py-3 bg-black/10';
$body = 'flex-1 min-h-0 overflow-y-auto scroll-area px-4 sm:px-6 py-4';
// A scrolling body with nothing focusable in it must take focus itself, or a keyboard cannot scroll it (axe scrollable-region-focusable).
$region = 'focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-brand/50';
?>

<?php if ($data['part'] === 'overview'): ?>

<!-- institution (administrator) -->
<div class="<?= $card ?>">
    <div class="<?= $head ?>">
        <span id="home-institution-title" class="text-xl font-display truncate" title="<?= esc((string) $institution['name'], 'attr') ?>" data-card-title><?= esc((string) $institution['name']) ?></span>
        <?= view('components/status-badge', ['label' => $statusLabel[$status] ?? ucfirst($status), 'tone' => $statusTone[$status] ?? 'neutral'], ['saveData' => false]) ?>
    </div>

    <div class="<?= $body ?> <?= $region ?> flex flex-col gap-4" tabindex="0" role="region" aria-labelledby="home-institution-title">
        <?php if ($status === 'read_only'): ?>
            <?= view('components/alert', ['tone' => 'warning', 'title' => 'Read-only', 'text' => 'The subscription has ended. You can still look at everything and take a full export of your data.'], ['saveData' => false]) ?>
        <?php elseif ($status === 'past'): ?>
            <?= view('components/alert', ['tone' => 'danger', 'title' => 'No longer active', 'text' => 'This institution is past. You can still take a full export of your data.'], ['saveData' => false]) ?>
        <?php endif; ?>

        <section class="flex flex-col gap-2" aria-labelledby="home-attention" data-section="attention">
            <h3 id="home-attention" class="text-xs font-semibold text-neutral">Needs attention</h3>

            <?php if ($attention === []): ?>
                <p class="flex items-center gap-2 text-sm text-gray-700" data-attention-empty><?= icon('check', 'h-4 w-4 text-success') ?> Nothing needs your attention right now.</p>
            <?php else: ?>
                <ul class="flex flex-col gap-2">
                    <?php foreach ($attention as $item): ?>
                        <li class="flex flex-wrap items-start justify-between gap-2 rounded-2xl border px-3 py-2 text-sm <?= esc($toneSurface[$item['tone']] ?? $toneSurface['info']) ?>" data-attention="<?= esc($item['key']) ?>">
                            <div class="flex min-w-0 items-start gap-2">
                                <?= icon($toneIcon[$item['tone']] ?? 'info', 'mt-0.5 h-4 w-4 shrink-0 text-current') ?>
                                <div class="min-w-0">
                                    <p class="font-semibold text-[#1A1C1E]"><span class="sr-only"><?= esc($toneWord[$item['tone']] ?? 'Note') ?>: </span><?= esc($item['title']) ?></p>
                                    <p class="text-xs text-gray-700"><?= esc($item['text']) ?></p>
                                </div>
                            </div>
                            <?= view('components/button', ['label' => (string) $item['action'], 'variant' => 'outline', 'size' => 'sm', 'href' => site_url($item['url'])], ['saveData' => false]) ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>

        <section class="flex flex-col gap-2" aria-labelledby="home-snapshot" data-section="snapshot">
            <h3 id="home-snapshot" class="text-xs font-semibold text-neutral">Snapshot</h3>

            <dl class="grid grid-cols-2 gap-2">
                <?php foreach ([
                    ['People', number_format($snapshot['peopleTotal']), number_format($snapshot['people']['student']) . ' students, ' . number_format($snapshot['people']['instructor']) . ' instructors'],
                    ['Courses', number_format($snapshot['courses']), 'Not archived'],
                    ['Offerings this term', number_format($snapshot['offerings']), $term === null ? 'No term is active' : $term['name'] . ' ' . $term['academic_year']],
                    ['Enrolments this term', number_format($snapshot['enrolments']), 'Students currently enrolled'],
                ] as [$label, $value, $detail]): ?>
                    <div class="flex flex-col gap-0.5 rounded-2xl bg-white/30 border border-black/5 p-3">
                        <dt class="text-xs text-gray-700"><?= esc($label) ?></dt>
                        <dd class="text-2xl font-display leading-tight"><?= esc($value) ?></dd>
                        <dd class="text-[11px] text-gray-600 leading-snug"><?= esc($detail) ?></dd>
                    </div>
                <?php endforeach; ?>
            </dl>
        </section>
    </div>
</div>

<?php elseif ($data['part'] === 'plan'): ?>

<!-- plan and people (administrator) -->
<div class="<?= $card ?>" data-section="plan">
    <div class="<?= $head ?>">
        <span id="home-plan-title" class="text-xl font-display" data-card-title>Plan and usage</span>
        <span class="text-xs text-gray-700" data-plan-name><?= $usage['plan'] !== null ? esc((string) $usage['plan']) : 'No plan yet' ?></span>
    </div>

    <div class="<?= $body ?> <?= $region ?> flex flex-col gap-4" tabindex="0" role="region" aria-labelledby="home-plan-title">
        <?= view('components/usage-bar', ['label' => 'Student seats', 'used' => $usage['seats']['used'], 'limit' => $usage['seats']['limit']], ['saveData' => false]) ?>
        <?= view('components/usage-bar', ['label' => 'Storage', 'used' => $usage['storage']['used_mb'], 'limit' => $usage['storage']['limit_mb'], 'unitLabel' => 'MB'], ['saveData' => false]) ?>
        <?= view('components/usage-bar', ['label' => 'AI generations this term', 'used' => $usage['ai']['used'], 'limit' => $usage['ai']['limit']], ['saveData' => false]) ?>

        <section class="flex flex-col gap-1" aria-labelledby="home-people" data-section="people">
            <h3 id="home-people" class="text-xs font-semibold text-neutral">People by role</h3>
            <ul class="flex flex-col divide-y divide-black/5 text-sm">
                <?php foreach ($roleLabels as $role => $label): ?>
                    <li class="flex items-center justify-between py-1.5">
                        <span class="text-gray-700"><?= esc($label) ?></span>
                        <span class="font-semibold text-[#1A1C1E]" data-role-count="<?= esc($role) ?>"><?= esc(number_format($snapshot['people'][$role])) ?></span>
                    </li>
                <?php endforeach; ?>
            </ul>
        </section>
    </div>
</div>

<?php else: ?>

<!-- activity and quick access (administrator) -->
<div class="<?= $card ?>" data-section="activity">
    <div class="card-head <?= $head ?>">
        <?php if ($data['canAudit']): ?>
            <a class="card-head-link text-xl font-display" href="<?= esc(site_url('institution/audit')) ?>" data-card-title data-card-header>Recent activity</a>
            <span class="inline-flex items-center gap-1 text-xs text-blue-800 font-medium">Open the audit log <span aria-hidden="true">›</span></span>
        <?php else: ?>
            <span class="text-xl font-display" data-card-title>Recent activity</span>
        <?php endif; ?>
    </div>

    <div class="<?= $body ?> flex flex-col gap-4">
        <?php if (! $data['canAudit']): ?>
            <p class="text-sm text-gray-700">You do not have access to the audit log.</p>
        <?php elseif ($data['activity'] === []): ?>
            <p class="text-sm text-gray-700" data-activity-empty>Nothing has been recorded yet. What people do in your institution appears here.</p>
        <?php else: ?>
            <ul class="flex flex-col divide-y divide-black/5 text-sm">
                <?php foreach ($data['activity'] as $entry): ?>
                    <li class="flex flex-wrap items-baseline justify-between gap-2 py-1.5" data-activity>
                        <span class="min-w-0 wrap-anywhere text-[#1A1C1E]">
                            <span class="font-semibold"><?= esc((string) $entry['action_label']) ?></span>
                            <span class="text-gray-700">by <?= esc((string) $entry['actor']) ?></span>
                        </span>
                        <time class="shrink-0 text-xs text-gray-600" datetime="<?= esc((string) $entry['created_at']) ?>"><?= esc(date('j M Y H:i', strtotime((string) $entry['created_at']))) ?></time>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>

        <section class="flex flex-col gap-1" aria-labelledby="home-shortcuts" data-section="shortcuts">
            <h3 id="home-shortcuts" class="text-xs font-semibold text-neutral">Quick access</h3>
            <ul class="flex flex-col gap-1">
                <?php // Viewing as someone (D9) writes nothing, so the shortcuts that only lead to a write are left out. ?>
                <?php foreach (array_filter($data['shortcuts'], static fn (array $s): bool => ! (($readOnly ?? false) && ! empty($s['writes']))) as $shortcut): ?>
                    <li>
                        <a class="flex min-h-10 pointer-coarse:min-h-11 items-center gap-3 rounded-xl px-3 py-2 text-sm font-semibold text-brand transition hover:bg-white/40 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand/50" href="<?= esc($shortcut['url']) ?>">
                            <?= icon($shortcut['icon'], 'h-4 w-4') ?><?= esc($shortcut['label']) ?>
                        </a>
                    </li>
                <?php endforeach; ?>
                <li>
                    <a class="flex min-h-10 pointer-coarse:min-h-11 items-center gap-3 rounded-xl px-3 py-2 text-sm font-semibold text-brand transition hover:bg-white/40 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand/50" href="<?= esc(site_url('institution/export')) ?>">
                        <?= icon('folder', 'h-4 w-4') ?>Data export
                    </a>
                    <?php if (! $canExport): ?>
                        <p class="px-3 text-xs text-gray-600">A full export of your data opens when the subscription ends.</p>
                    <?php endif; ?>
                </li>
            </ul>
        </section>
    </div>
</div>

<?php endif; ?>
