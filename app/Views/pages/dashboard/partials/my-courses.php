<?php
/**
 * Direct entry into each enrolled course, the most common reason a student opens the home: the large card that
 * leads the right column (H3), drawn with the Courses page's course card in its compact size.
 * Data: DashboardService::getMyCoursesData() (offering_id, slug, course_code, section_code, course_title,
 * progress, schedule, room, instructor_name).
 */
$userRole = esc(\App\Services\Auth\ActingRole::forPage($user, service('request')) ?: ($user->getGroups()[0] ?? ''));

$courses = $data['courses'] ?? [];
?>

<!-- my courses -->
<div class="h-full min-h-0 flex flex-col bg-white/20 backdrop-blur-xl border border-white/30 shadow-xl rounded-3xl overflow-clip">

    <div class="shrink-0 flex items-center justify-between px-4 sm:px-6 py-3 bg-black/10">
        <span class="text-xl font-display" data-card-title>My Courses</span>

        <a
            class="inline-flex items-center pointer-coarse:min-h-11 text-xs text-blue-800 font-medium hover:underline"
            href="<?= \App\Services\Navigation\PageBlocks::urlFor('courses', $userRole) ?? site_url($userRole . '/courses') ?>">
            View all
        </a>
    </div>

    <div class="flex-1 min-h-0 overflow-y-auto scroll-area px-4 sm:px-6 py-4">

        <?php if ($courses === []): ?>

            <div class="h-full flex flex-col justify-center items-center gap-1 text-center py-6">
                <span class="text-sm font-medium text-gray-700">No courses yet</span>
                <span class="text-xs text-gray-600">Courses appear here once you're enrolled this term.</span>
            </div>

        <?php else: ?>

            <?php // The Courses page's card, compact (H3); phones list the first five, the header's "View all" leads to the rest. ?>
            <div class="@container w-full min-w-0">
                <ul class="grid grid-cols-1 gap-4 @md:grid-cols-2 @3xl:grid-cols-3" aria-label="Your courses this term">
                    <?php foreach ($courses as $index => $course): ?>
                        <li class="min-w-0<?= $index >= 5 ? ' max-lg:hidden' : '' ?>" data-course-row>
                            <?= view('pages/courses/partials/course-card', ['course' => $course, 'userRole' => $userRole, 'compact' => true], ['saveData' => false]) ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>

        <?php endif; ?>

    </div>

</div>
