<?php
/** Same data as the shared announcements partial (DashboardService::getAnnouncementsData()). */
$userRole = esc(\App\Services\Auth\ActingRole::forPage($user, service('request')) ?: ($user->getGroups()[0] ?? ''));

$announcements = $data['announcements'] ?? [];
?>

<!-- announcements (chairperson) -->
<div class="flex flex-col bg-white/20 backdrop-blur-xl border border-white/30 shadow-xl rounded-3xl overflow-clip h-full max-lg:max-h-96">

    <div class="card-head flex items-center gap-2.5 px-5 py-4 bg-black/10">
        <?= icon('message', 'w-[17px] h-[17px] text-[#0040A6]') ?>
        <a class="card-head-link text-[15px] font-bold text-[#0A0F1E]" href="<?= site_url('announcements') ?>" data-card-title data-card-header>Announcements</a>
    </div>

    <?php if ($announcements === []): ?>

        <div class="flex flex-col items-center justify-center gap-1 text-center py-10 flex-1">
            <span class="text-sm font-medium text-[#2A3142]">No announcements</span>
            <span class="text-xs text-[#6B7488]">Posts from your instructors will appear here.</span>
        </div>

    <?php else: ?>

        <div class="flex flex-col flex-1 min-h-0 overflow-y-auto scroll-area">

            <?php foreach ($announcements as $announcement): ?>

                <a
                    href="<?= site_url($userRole . '/courses/' . $announcement['offering_id'] . '/' . $announcement['slug'] . '/announcements') ?>"
                    class="flex flex-col gap-0.5 px-5 py-3.5 border-b border-black/5 last:border-b-0 transition-colors hover:bg-white/40">

                    <span class="text-[13px] font-semibold text-[#1A1C1E] truncate"><?= esc($announcement['title']) ?></span>
                    <span class="flex items-center gap-1.5 text-xs text-[#6B7488]">
                        <?php // The row is a link, so the author's avatar is a plain picture beside the name, never a button. ?>
                        <?php if (($announcement['avatar'] ?? null) !== null): ?>
                            <?= view('components/avatar', ['person' => $announcement['avatar']['person'], 'size' => 'xs', 'decorative' => true], ['saveData' => false]) ?>
                        <?php endif; ?>
                        <span class="min-w-0 truncate"><?= esc($announcement['code']) ?> · <?= esc($announcement['author']) ?> · <?= esc($announcement['posted']) ?></span>
                    </span>

                </a>

            <?php endforeach; ?>

        </div>

    <?php endif; ?>

</div>
