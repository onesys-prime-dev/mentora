<?php
/**
 * Courses block: what the person teaches (Teaching) or takes (Enrolled), this term's then past
 * ones. Cards open in the block's role (instructor/... or student/...).
 *
 * @var array{key:string,role:string,url:string} $active
 */
$role         = $active['role'];
$isInstructor = $role !== 'student';
$loadError    = $loadError ?? false;
?>

<?php if ($loadError): ?>

    <?= view('components/error-state', [
        'title'    => 'We could not load your courses',
        'text'     => 'Something went wrong on our side. Your courses have not gone anywhere.',
        'retryUrl' => $active['url'],
    ], ['saveData' => false]) ?>

<?php elseif ($courses === []): ?>

    <?= view('components/empty-state', [
        'icon'  => 'hat',
        'title' => 'No courses yet',
        'text'  => $isInstructor ? 'Courses assigned to you will appear here.' : 'Courses you are enrolled in will appear here.',
    ], ['saveData' => false]) ?>

<?php else: ?>

    <div class="@container w-full min-w-0">
    <ul class="grid grid-cols-1 gap-5 @md:grid-cols-2 @3xl:grid-cols-3 @5xl:grid-cols-4" aria-label="Your courses">
        <?php foreach ($courses as $course): ?>
            <li class="h-full min-w-0">
                <?= view('pages/courses/partials/course-card', ['course' => $course, 'userRole' => $role, 'isInstructor' => $isInstructor], ['saveData' => false]) ?>
            </li>
        <?php endforeach; ?>
    </ul>
    </div>

<?php endif; ?>

<?php if (! $loadError && ! empty($pastCourses)): ?>

    <section class="flex flex-col gap-3" aria-labelledby="past-courses" data-past-courses>
        <h2 id="past-courses" class="text-lg font-bold text-brand">Past courses</h2>
        <p class="text-sm text-[#3D3D3D]">Courses whose term has ended. You can still look at them and download what is there, but nothing in them can be changed.</p>

        <div class="@container w-full min-w-0">
        <ul class="grid grid-cols-1 gap-5 @md:grid-cols-2 @3xl:grid-cols-3 @5xl:grid-cols-4" aria-label="Past courses">
            <?php foreach ($pastCourses as $course): ?>
                <li class="h-full min-w-0">
                    <?= view('pages/courses/partials/course-card', ['course' => $course, 'userRole' => $role, 'isInstructor' => $isInstructor], ['saveData' => false]) ?>
                </li>
            <?php endforeach; ?>
        </ul>
        </div>
    </section>

<?php endif; ?>
