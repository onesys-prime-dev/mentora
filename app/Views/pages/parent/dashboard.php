<?php
/**
 * One child's glass dashboard (D30, mockup child.html pick A), built like the home (D21 glass, D22 grid).
 *
 *   lg up   12 columns: the child's card (3), Courses (6) with past terms at its foot, then Needs attention and
 *           Deadlines stacked (3). Long lists scroll inside their card once the shell locks to the viewport.
 *   phones  the child's card, then tabs Attention / Courses / Deadlines (components/phone-tabs); the right column
 *           dissolves (max-lg:contents) so a hidden tab's card leaves no gap.
 *
 * No child switcher: the home has one tile per child (D23).
 *
 * @var array<string, mixed> $dashboard ParentDashboardService::forChild()
 * @var string               $program   the child's programme name ('' when none)
 * @var array<string, mixed> $term      the active academic term ([] between terms)
 */
helper(['grade', 'url']);

$child   = $dashboard['child'];
$childId = (int) $child['id'];
$first   = strtok((string) $child['name'], ' ') ?: 'Your child';

// The child's average: the mean of the courses this term that already show a grade (the same standing each card shows).
$graded  = array_filter(array_column($dashboard['courses'], 'percentage'), static fn ($p): bool => $p !== null);
$average = $graded === [] ? null : array_sum($graded) / count($graded);

$glass  = 'flex flex-col bg-white/20 backdrop-blur-xl border border-white/30 shadow-xl rounded-3xl overflow-clip';
$band   = 'shrink-0 flex items-center justify-between gap-3 px-4 sm:px-6 py-3 bg-black/10';
$scroll = 'flex-1 min-h-0 overflow-y-auto scroll-area px-4 sm:px-6 py-4';
?>

<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>

<div class="flex flex-col gap-5 lg:h-full lg:min-h-0" data-child-dashboard>

    <div class="shrink-0">
        <?= view('components/back-link', ['backUrl' => site_url('/'), 'backLabel' => 'Back to home'], ['saveData' => false]) ?>

        <div class="flex flex-wrap justify-between items-center gap-3">
            <h1 class="flex flex-wrap items-center gap-x-3 text-fluid-h1 lg:text-3xl font-display">
                <span class="font-bold"><?= esc($first) ?></span>
                <?php if ($term !== []): ?>
                    <?php // A phone puts the term on its own line, so the dot never ends a line. ?>
                    <span class="max-sm:hidden" aria-hidden="true">·</span>
                    <span class="max-sm:basis-full"><?= esc($term['name'] . ' ' . $term['academic_year']) ?></span>
                <?php endif; ?>
            </h1>

            <?= view('components/button', ['label' => 'View calendar', 'variant' => 'outline', 'size' => 'sm', 'href' => site_url('calendar')], ['saveData' => false]) ?>
        </div>
    </div>

    <?= view('components/phone-tabs', ['label' => 'Dashboard sections', 'active' => 'attention', 'tabs' => [
        ['key' => 'attention', 'label' => 'Attention', 'dot' => $dashboard['attention'] !== []],
        ['key' => 'courses', 'label' => 'Courses', 'dot' => false],
        ['key' => 'deadlines', 'label' => 'Deadlines', 'dot' => false],
    ]], ['saveData' => false]) ?>

    <div class="grid grid-cols-1 gap-5 lg:grid-cols-12 lg:flex-1 lg:min-h-0">

        <!-- The child: who they are and how they stand. -->
        <div class="lg:col-span-3 lg:self-start">
            <section class="<?= $glass ?> items-center gap-1 p-6 text-center" aria-label="<?= esc($child['name'], 'attr') ?>" data-child-card>
                <?= view('components/avatar', ['person' => ['id' => $childId, 'name' => (string) $child['name']], 'size' => 'xl', 'decorative' => true], ['saveData' => false]) ?>
                <span class="mt-2 text-lg font-bold leading-tight break-words"><?= esc($child['name']) ?></span>
                <?php if ($program !== ''): ?>
                    <span class="text-xs text-gray-700 leading-snug"><?= esc(str_replace('Bachelor of Science in', 'BS in', $program)) ?></span>
                <?php endif; ?>

                <div class="mt-3 flex flex-col items-center">
                    <?php if ($average !== null): ?>
                        <span class="font-display text-3xl font-bold text-brand" data-child-average><?= esc(grade_percent($average)) ?></span>
                        <span class="text-xs text-gray-700">Average so far</span>
                    <?php else: ?>
                        <span class="text-sm text-gray-700">No grades yet</span>
                    <?php endif; ?>
                </div>
            </section>
        </div>

        <!-- Courses this term, each with the child's standing; past terms at the foot. -->
        <div class="lg:col-span-6 lg:min-h-0" data-phone-panel="courses">
            <section class="<?= $glass ?> h-full min-h-0" aria-labelledby="parent-courses" data-child-courses>
                <div class="<?= $band ?>">
                    <h2 id="parent-courses" class="text-xl font-display">Courses</h2>
                    <a class="inline-flex items-center pointer-coarse:min-h-11 text-xs text-blue-800 font-medium hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand/50 rounded" href="<?= esc(site_url('grades') . '?tab=child-' . $childId) ?>">View grades</a>
                </div>

                <div class="<?= $scroll ?> flex flex-col gap-4">
                    <?php if ($dashboard['courses'] === []): ?>
                        <?= view('components/empty-state', [
                            'icon'  => 'hat',
                            'title' => $first . ' is not enrolled in any course this term',
                            'text'  => 'Courses appear here once your child is enrolled.',
                        ], ['saveData' => false]) ?>
                    <?php else: ?>
                        <div class="@container w-full min-w-0"><ul class="grid grid-cols-1 gap-4 @md:grid-cols-2 @3xl:grid-cols-3" aria-label="Courses this term">
                            <?php foreach ($dashboard['courses'] as $course): ?>
                                <li class="min-w-0"><?= view('pages/courses/partials/course-card', [
                                    'course' => $course,
                                    'mode'   => 'standing',
                                    'href'   => site_url('parent/children/' . $childId . '/courses/' . (int) $course['offering_id'] . '/' . url_title((string) $course['course_title'], '-', true)),
                                ], ['saveData' => false]) ?></li>
                            <?php endforeach; ?>
                        </ul></div>
                    <?php endif; ?>

                    <?php if ($dashboard['past'] !== []): ?>
                        <?= view('pages/parent/partials/past-terms', ['past' => $dashboard['past'], 'childId' => $childId], ['saveData' => false]) ?>
                    <?php endif; ?>
                </div>
            </section>
        </div>

        <!-- What needs a look, and what is due. -->
        <div class="lg:col-span-3 flex flex-col gap-5 lg:min-h-0 max-lg:contents">
            <div class="lg:flex-1 lg:min-h-0" data-phone-panel="attention" data-phone-active>
                <?= view('pages/parent/partials/attention', ['items' => $dashboard['attention']], ['saveData' => false]) ?>
            </div>

            <div class="lg:flex-1 lg:min-h-0" data-phone-panel="deadlines">
                <?= view('pages/parent/partials/deadlines', ['deadlines' => $dashboard['deadlines']], ['saveData' => false]) ?>
            </div>
        </div>

    </div>

</div>

<?= $this->endSection() ?>
