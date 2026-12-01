<?php
/**
 * My sections (H6): Teaching Load and Class Progress in one card. One row per section taught this term: the
 * course, when and where it meets, how full it is, and how far the class has got (the average of its modules'
 * completion, as Class Progress worked it out; none until the section has students and published items).
 * Data: DashboardService::getMySectionsData().
 *
 * @var array{sections: list<array{offering_id: int, slug: string, course_code: string, section_code: string, course_title: string, enrolled: int, capacity: int, schedule: string, room: string, completion: ?int}>} $data
 */
$userRole = esc(\App\Services\Auth\ActingRole::forPage($user, service('request')) ?: ($user->getGroups()[0] ?? ''));
$sections = $data['sections'] ?? [];
?>

<!-- my sections -->
<div class="h-full min-h-0 flex flex-col bg-white/20 backdrop-blur-xl border border-white/30 shadow-xl rounded-3xl overflow-clip">

    <div class="shrink-0 flex items-center justify-between px-4 sm:px-6 py-3 bg-black/10">
        <span class="text-xl font-display" data-card-title>My Sections</span>

        <a
            class="inline-flex items-center justify-center pointer-coarse:min-h-11 pointer-coarse:min-w-11 text-xs text-blue-800 font-medium hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand/50 rounded"
            href="<?= \App\Services\Navigation\PageBlocks::urlFor('courses', $userRole) ?? site_url($userRole . '/courses') ?>">
            View all
        </a>
    </div>

    <div class="flex-1 min-h-0 overflow-y-auto scroll-area px-4 sm:px-6 py-4">

        <?php if ($sections === []): ?>

            <div class="h-full flex flex-col justify-center items-center gap-1 text-center py-6">
                <span class="text-sm font-medium text-gray-700">You're not teaching a section this term</span>
                <span class="text-xs text-gray-600">Sections you teach appear here once you're assigned.</span>
            </div>

        <?php else: ?>

            <ul class="flex flex-col gap-3">
                <?php foreach ($sections as $section): ?>
                    <?php
                    // No capacity set (0) is not "full".
                    $full     = (int) $section['capacity'] > 0 && (int) $section['enrolled'] >= (int) $section['capacity'];
                    $label    = 'Class progress, ' . $section['course_code'] . ' ' . $section['section_code'];
                    ?>
                    <li>
                        <a
                            class="group flex flex-col gap-2.5 p-4 bg-white/30 border border-black/5 shadow-md rounded-2xl transition hover:bg-white/50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand/50"
                            href="<?= site_url($userRole . '/courses/' . $section['offering_id'] . '/' . $section['slug']) ?>"
                            data-section-row>

                            <span class="flex items-start justify-between gap-3 min-w-0">
                                <span class="flex flex-col min-w-0">
                                    <span class="text-xs text-gray-600"><span class="font-bold"><?= esc($section['course_code']) ?></span> · <?= esc($section['section_code']) ?></span>
                                    <span class="text-sm font-bold leading-snug truncate group-hover:text-blue-900" title="<?= esc($section['course_title'], 'attr') ?>"><?= esc($section['course_title']) ?></span>
                                </span>
                                <span class="shrink-0 text-xs font-semibold <?= $full ? 'text-warn' : 'text-gray-700' ?>" data-section-load><?= (int) $section['enrolled'] ?>/<?= (int) $section['capacity'] ?></span>
                            </span>

                            <span class="text-xs text-gray-700 truncate"><?= esc($section['schedule']) ?> · <?= esc($section['room']) ?></span>

                            <?php if ($section['completion'] !== null): ?>
                                <span class="flex items-center gap-2">
                                    <span class="flex-1 h-1.5 bg-black/10 rounded-full overflow-clip" role="progressbar" aria-label="<?= esc($label, 'attr') ?>" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?= (int) $section['completion'] ?>">
                                        <span class="block h-full bg-brand rounded-full" style="width: <?= (int) $section['completion'] ?>%;"></span>
                                    </span>
                                    <span class="shrink-0 text-xs font-semibold text-gray-700"><?= (int) $section['completion'] ?>%</span>
                                </span>
                            <?php else: ?>
                                <span class="text-xs text-gray-600">No progress to show yet</span>
                            <?php endif; ?>
                        </a>
                    </li>
                <?php endforeach; ?>
            </ul>

        <?php endif; ?>

    </div>

</div>
