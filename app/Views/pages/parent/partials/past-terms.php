<?php
/**
 * Courses that are over for the child (finished, dropped or withdrawn), at the foot of the Courses card, folded
 * away until opened. Each is the shared course card in standing mode, with its term and how it ended. Only drawn
 * when there are some.
 *
 * @var list<array<string, mixed>> $past    cards of ParentDashboardService
 * @var int                        $childId the child the dashboard is showing
 */
helper('url');
?>

<details class="rounded-2xl bg-white/30 border border-black/5 p-4" data-parent-past-terms>
    <summary class="flex cursor-pointer items-center pointer-coarse:min-h-11 rounded text-sm font-bold text-brand focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand/50">Past terms (<?= count($past) ?>)</summary>

    <div class="@container mt-4 w-full min-w-0"><ul class="grid grid-cols-1 gap-4 @md:grid-cols-2 @3xl:grid-cols-3">
        <?php foreach ($past as $course): ?>
            <li class="min-w-0"><?= view('pages/courses/partials/course-card', [
                'course' => $course,
                'mode'   => 'standing',
                'past'   => true,
                'href'   => site_url('parent/children/' . (int) $childId . '/courses/' . (int) $course['offering_id'] . '/' . url_title((string) $course['course_title'], '-', true)),
            ], ['saveData' => false]) ?></li>
        <?php endforeach; ?>
    </ul></div>
</details>
