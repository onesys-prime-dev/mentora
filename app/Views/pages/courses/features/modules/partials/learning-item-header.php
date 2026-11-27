<?php 
$userRole = \App\Services\Courses\CourseViewer::seesInstructorView($user) ? 'instructor' : esc(\App\Services\Auth\ActingRole::forPage($user, service('request')) ?: ($user->getGroups()[0] ?? ''));
?>

<!-- header -->
<header class="flex flex-col gap-2 py-2">
    
    <span class="break-words text-fluid-h2 lg:text-3xl font-bold text-brand" data-item-header-title>
        <?= esc($currentItem['title']) ?>
    </span>

    <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
        <div class="flex justify-center items-center">
            <?= learning_item_icon($currentItem['item_type'], 'h-4 w-4') ?>
        </div>

        <span class="capitalize text-sm text-[#646464]">
            <?= esc($currentItem['item_type']) ?>

            •

            <?= esc($currentUnit['title']) ?>
        </span>

        <?php if ($userRole === 'student'): ?>
    
            <?php $isCompleted = !empty($currentItem['is_completed']); ?>

            <!-- both rendered; completion.js swaps them after "Mark as Completed" -->
            <span
                data-completion-badge="completed"
                class="shrink-0 px-3 py-1 rounded-full bg-[#E6F4EA] text-[#5C9F72] text-xs font-black <?= $isCompleted ? '' : 'hidden' ?>">
                Completed
            </span>

            <span
                data-completion-badge="pending"
                class="shrink-0 px-3 py-1 rounded-full bg-[#E0E5F2] text-brand-dark text-xs font-black <?= $isCompleted ? 'hidden' : '' ?>">
                <?= !empty($currentLock) ? 'Locked' : 'Not Yet Completed' ?>
            </span>
        
        <?php elseif ($userRole === 'instructor'): ?>

            <?php
            $hiddenBy = ($module['status'] ?? 'published') !== 'published'
                ? 'module'
                : (($currentUnit['status'] ?? 'published') !== 'published' ? 'unit' : null);
            ?>
            <?php if ($currentItem['status'] === 'published' && $hiddenBy !== null): ?>
                <span
                    title="This item is published, but students cannot see it until its <?= esc($hiddenBy) ?> is published."
                    class="rounded-full bg-[#FFF1D6] px-3 py-1 text-xs font-black text-[#946200]">
                    Hidden · <?= esc($hiddenBy) ?> is a draft
                </span>
            <?php else: ?>
                <span
                    class="capitalize rounded-full px-3 py-1 text-xs font-black
                        <?= $currentItem['status'] === 'published'
                            ? 'bg-[#E0E5F2] text-brand-dark'
                            : 'bg-gray-100 text-gray-600' ?>">
                    <?= esc($currentItem['status']) ?>
                </span>
            <?php endif; ?>

        <?php endif; ?>

    </div>

    <div class="flex flex-wrap items-center gap-2">
        <?php // Built for this viewer by ModuleService; no instructor, no byline. ?>
        <?php if (! empty($instructorAvatar)): ?>
            <?= view('components/avatar', $instructorAvatar + ['size' => 'sm', 'decorative' => true], ['saveData' => false]) ?>

            <span class="text-sm text-[#646464]" data-byline>
                Instructor: <?= esc($instructorAvatar['person']['name']) ?>
            </span>
        <?php endif; ?>
    </div>

</header>