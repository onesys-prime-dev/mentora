<?php
/**
 * My sections (H6): Teaching Load and Class Progress in one card. One Courses page card per section taught this term
 * (Phase 10): the course, when and where it meets, how full it is, and how far the class has got (the average of its
 * modules' completion, as Class Progress worked it out; 0% until the section has students and published items).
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

            <?php // The Courses page's card, compact, as My courses shows it (H3); phones list the first five. ?>
            <div class="@container w-full min-w-0">
                <ul class="grid grid-cols-1 gap-4 @md:grid-cols-2 @3xl:grid-cols-3" aria-label="Sections you teach this term">
                    <?php foreach ($sections as $index => $section): ?>
                        <li class="min-w-0<?= $index >= 5 ? ' max-lg:hidden' : '' ?>" data-section-row>
                            <?= view('pages/courses/partials/course-card', [
                                // No progress yet shows 0%, as the Courses page shows it.
                                'course'       => ['progress' => $section['completion'] ?? 0] + $section,
                                'userRole'     => $userRole,
                                'isInstructor' => true,
                                'compact'      => true,
                                'roster'       => true,
                            ], ['saveData' => false]) ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>

        <?php endif; ?>

    </div>

</div>
