<?php
/** Same data as the shared audit-highlights partial (DashboardService::getAuditHighlightsData()). */
$userRole = esc(\App\Services\Auth\ActingRole::forPage($user, service('request')) ?: ($user->getGroups()[0] ?? ''));

$entries = $data['entries'] ?? [];
?>

<!-- audit highlights (chairperson) -->
<div class="flex flex-col bg-white/20 backdrop-blur-xl border border-white/30 shadow-xl rounded-3xl overflow-clip h-full max-lg:max-h-96">

    <div class="flex items-center gap-2.5 px-5 py-4 bg-black/10">
        <?= icon('check', 'w-[17px] h-[17px] text-[#0040A6]') ?>
        <span class="text-[15px] font-bold text-[#0A0F1E]" data-card-title>Your Recent Actions</span>
    </div>

    <?php if ($entries === []): ?>

        <div class="flex flex-col items-center justify-center gap-1 text-center py-10 flex-1">
            <span class="text-sm font-medium text-[#2A3142]">No activity yet</span>
            <span class="text-xs text-[#6B7488]">Changes you make across your program will show up here.</span>
        </div>

    <?php else: ?>

        <div class="flex flex-col flex-1 min-h-0 overflow-y-auto scroll-area">

            <?php foreach ($entries as $entry): ?>

                <?php if ($entry['offering_id'] !== null && $entry['slug'] !== null): ?>

                    <a
                        class="flex items-center justify-between gap-3 px-5 py-3.5 border-b border-[#F6F7FA] last:border-b-0 transition-colors hover:bg-[#F8FAFF]"
                        href="<?= site_url($userRole . '/courses/' . $entry['offering_id'] . '/' . $entry['slug']) ?>">
                        <span class="text-[13px] text-[#1A1C1E] truncate">
                            <?= esc($entry['action']) ?> · <?= esc($entry['course_code'] . ' ' . $entry['section_code']) ?>
                        </span>
                        <span class="text-xs text-[#646464] shrink-0 whitespace-nowrap"><?= esc($entry['when']) ?></span>
                    </a>

                <?php else: ?>

                    <div class="flex items-center justify-between gap-3 px-5 py-3.5 border-b border-[#F6F7FA] last:border-b-0">
                        <span class="text-[13px] text-[#1A1C1E]"><?= esc($entry['action']) ?></span>
                        <span class="text-xs text-[#646464] shrink-0 whitespace-nowrap"><?= esc($entry['when']) ?></span>
                    </div>

                <?php endif; ?>

            <?php endforeach; ?>

        </div>

    <?php endif; ?>

</div>
