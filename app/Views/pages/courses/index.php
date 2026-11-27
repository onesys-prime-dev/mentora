<?php
$userRole = esc(\App\Services\Auth\ActingRole::forPage($user, service('request')) ?: ($user->getGroups()[0] ?? ''));
$isInstructor = $userRole === 'instructor';
$loadError = $loadError ?? false;
?>

<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>

<div class="flex flex-col lg:h-full lg:min-h-0">

<?= $this->include('components/back') ?>

<div class="flex flex-col gap-6 rounded-3xl bg-white p-5 shadow-sm sm:p-8 lg:min-h-0 lg:flex-1 lg:overflow-y-auto lg:overscroll-contain lg:scroll-smooth lg:[scrollbar-width:none] lg:[&::-webkit-scrollbar]:hidden" data-page-panel>

    <div class="flex flex-col gap-1">
        <h1 class="flex items-center gap-4 text-fluid-h1 lg:text-2xl font-bold text-brand">
            <?= icon('hat', 'h-6 w-6 shrink-0 text-brand') ?>
            Courses
        </h1>
        <p class="text-sm text-[#3D3D3D]">
            <?= $isInstructor ? 'The courses you teach this term.' : 'The courses you are enrolled in.' ?>
        </p>
    </div>

    <?php if ($loadError): ?>

        <div class="flex flex-col items-center justify-center gap-3 rounded-2xl border border-[#C33939]/30 bg-white px-8 py-14 text-center" role="alert">
            <?= icon('warning', 'h-10 w-10 text-[#C33939]') ?>
            <span class="text-sm font-semibold text-[#1A1C1E]">We could not load your courses</span>
            <span class="text-xs text-[#646464]">Something went wrong on our side. Your courses have not gone anywhere.</span>
            <a href="<?= site_url($userRole . '/courses') ?>" class="rounded-full bg-brand px-5 py-2 text-sm font-semibold text-white transition hover:bg-brand-dark focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand/55 focus-visible:ring-offset-2">Try again</a>
        </div>

    <?php elseif ($courses === []): ?>

        <div class="rounded-2xl bg-white/70">
            <?= view('components/empty-state', [
                'icon' => 'hat',
                'title' => 'No courses yet',
                'text' => $isInstructor
                    ? 'Courses assigned to you will appear here.'
                    : 'Courses you are enrolled in will appear here.',
            ], ['saveData' => false]) ?>
        </div>

    <?php else: ?>

        <div class="@container w-full min-w-0">
        <ul class="grid grid-cols-1 gap-5 @md:grid-cols-2 @3xl:grid-cols-3 @5xl:grid-cols-4" aria-label="Your courses">

            <?php foreach ($courses as $course): ?>
                <li class="h-full min-w-0">
                    <?= view('pages/courses/partials/course-card', [
                        'course' => $course,
                        'userRole' => $userRole,
                        'isInstructor' => $isInstructor,
                    ], ['saveData' => false]) ?>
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
                        <?= view('pages/courses/partials/course-card', [
                            'course' => $course,
                            'userRole' => $userRole,
                            'isInstructor' => $isInstructor,
                        ], ['saveData' => false]) ?>
                    </li>
                <?php endforeach; ?>
            </ul>
            </div>
        </section>

    <?php endif; ?>

</div>

</div>

<?= $this->endSection() ?>
