<?php
/*
|--------------------------------------------------------------------------
| Course card — the one way a course is shown (Courses page, child dashboard).
| Params: course, userRole, isInstructor, linked (default true: false shows
| the same card as plain, non-clickable content), mode ('progress', the
| default: class/your progress; 'standing': a child's grade so far + tag, D30),
| href (overrides the link; the child dashboard opens the parent's course page),
| past (standing mode: the course is over; shows its term and how it ended),
| compact (the home's My courses card, H3: a shorter cover, less padding, a
| smaller title; same content), roster (the home's My sections, Phase 10:
| "32 / 40 students" from enrolled and capacity, warn when full; "32 students"
| when no capacity is set).
|
| The cover is purely decorative and no text sits on it, so readability
| never depends on the artwork. It uses the same banner image as the Course
| Workspace (a per-course $course['banner_image'] can override it later).
|
| Every card is the same size whatever the text: the title takes two lines and
| is cut after that, one long word breaks instead of widening the card, and
| each detail line is one line, cut with an ellipsis (the title attribute holds the whole text).
|--------------------------------------------------------------------------
*/

$mode = ($mode ?? 'progress') === 'standing' ? 'standing' : 'progress';
$standing = $mode === 'standing';
$past = $standing && ($past ?? false);
$progress = max(0, min(100, (int) ($course['progress'] ?? 0)));
$cover = $course['banner_image'] ?? base_url('assets/images/placeholder/course-tech-1-card.jpg');
$progressLabel = ($isInstructor ?? false) ? 'Class progress' : 'Your progress';
$titleId = 'course-title-' . (int) $course['offering_id'];
$linked = $linked ?? true;
$compact = $compact ?? false;
$roster = ($roster ?? false) && isset($course['enrolled']);
$href = $href ?? site_url(($userRole ?? '') . '/courses/' . $course['offering_id'] . '/' . ($course['slug'] ?? ''));
$cardClass = 'group flex h-full min-w-0 flex-col overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-sm';
$linkClass = 'transition duration-200 ease-out
           hover:-translate-y-0.5 hover:border-brand/40 hover:shadow-lg
           active:translate-y-0 active:scale-[0.99]
           focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand/55 focus-visible:ring-offset-2
           motion-reduce:transition-none motion-reduce:hover:translate-y-0 motion-reduce:active:scale-100';
?>

<<?= $linked ? 'a' : 'div' ?>
    <?php if ($linked): ?>href="<?= esc($href) ?>"<?php endif; ?>
    <?php if ($standing): ?>data-parent-course="<?= (int) $course['offering_id'] ?>"<?php endif; ?>
    aria-labelledby="<?= $titleId ?>"
    class="<?= $cardClass ?> <?= $linked ? $linkClass : '' ?>">

    <img
        src="<?= esc($cover, 'attr') ?>"
        alt=""
        loading="lazy"
        decoding="async"
        class="<?= $compact ? 'h-16 w-full object-cover' : 'h-28 w-full object-cover xs:h-32' ?>">

    <div class="flex flex-1 flex-col <?= $compact ? 'gap-3 p-4' : 'gap-4 p-5' ?>">

        <div class="flex flex-col gap-1">

            <span class="truncate text-xs font-semibold uppercase tracking-wide text-[#646464]">
                <?= esc($course['course_code']) ?> · <?= esc($course['section_code']) ?>
            </span>

            <div class="flex min-w-0 items-start justify-between gap-3">
                <span id="<?= $titleId ?>" title="<?= esc($course['course_title'], 'attr') ?>" class="line-clamp-2 min-w-0 flex-1 break-words font-bold text-[#1A1C1E] <?= $compact ? 'h-12 text-base leading-6' : 'h-14 text-xl leading-7' ?>">
                    <?= esc($course['course_title']) ?>
                </span>
                <?php if ($linked): ?>
                <svg class="mt-1.5 h-5 w-5 shrink-0 text-[#767676] transition group-hover:translate-x-0.5 group-hover:text-brand" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" /></svg>
                <?php endif; ?>
            </div>

        </div>

        <div class="flex min-w-0 flex-col gap-0.5">
            <?php if (! $standing): ?>
            <span class="truncate text-sm font-medium text-[#1A1C1E]"><?= esc($course['schedule'] ?? '' ?: 'No schedule set') ?></span>
            <span class="truncate text-xs text-[#646464]"><?= esc($course['room'] ?? '--') ?></span>
            <?php elseif ($past): ?>
            <span class="truncate text-xs text-neutral"><?= esc($course['term_name'] ?? '') ?></span>
            <?php endif; ?>
            <?php if (!empty($course['instructor_name'])): ?>
                <span class="block truncate text-xs text-[#646464]">
                    Instr. <?= esc($course['instructor_name']) ?><?php if ((int) ($course['instructor_count'] ?? 1) > 1): ?> +<?= (int) $course['instructor_count'] - 1 ?> more<?php endif; ?>
                </span>
            <?php elseif (array_key_exists('instructor_count', $course)): ?>
                <span class="text-xs text-[#646464]">No instructor assigned</span>
            <?php endif; ?>
            <?php if ($roster): ?>
                <?php
                $enrolled = (int) $course['enrolled'];
                $capacity = (int) ($course['capacity'] ?? 0);
                $full     = $capacity > 0 && $enrolled >= $capacity;
                ?>
                <span class="truncate text-xs <?= $full ? 'font-semibold text-warn' : 'text-[#646464]' ?>" data-course-roster><?= $capacity > 0 ? $enrolled . ' / ' . $capacity . ' students' : $enrolled . ($enrolled === 1 ? ' student' : ' students') ?></span>
            <?php endif; ?>
            <?php if (!empty($course['chairperson_name'])): ?>
                <span class="truncate text-xs text-[#646464]">Chair <?= esc($course['chairperson_name']) ?></span>
            <?php endif; ?>
        </div>

        <?php if ($standing): ?>
        <?php
        // The standing the student sees on their own Grades tab (ParentDashboardService), never a single item's score.
        helper('grade');
        $look = grade_tag_look((string) ($course['tag'] ?? ''));
        $ending = match ($course['enrollment_status'] ?? '') {
            'dropped'   => 'Dropped',
            'withdrawn' => 'Withdrawn',
            default     => 'Completed',
        };
        ?>
        <div class="mt-auto flex flex-col gap-2 border-t border-gray-100 pt-4" data-course-standing>
            <div class="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1 text-xs text-neutral">
                <?php if (! empty($course['graded'])): ?>
                    <span><?= ! empty($course['is_final']) ? 'Final' : 'So far' ?></span>
                    <span class="flex items-baseline gap-2">
                        <span class="font-display text-lg font-bold text-brand"><?= esc(grade_percent($course['percentage'] ?? null)) ?></span>
                        <?php if (($course['band'] ?? '') !== '' && $course['band'] !== null): ?>
                            <span class="font-semibold text-neutral" data-course-band><?= esc((string) $course['band']) ?></span>
                        <?php endif; ?>
                    </span>
                <?php else: ?>
                    <span>Not graded yet</span>
                <?php endif; ?>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <?= view('components/status-badge', ['label' => (string) ($course['tag'] ?? ''), 'tone' => $look['tone'], 'icon' => $look['icon']], ['saveData' => false]) ?>
                <?php if ($past): ?>
                    <?= view('components/status-badge', ['label' => $ending, 'tone' => 'neutral'], ['saveData' => false]) ?>
                <?php endif; ?>
            </div>
        </div>
        <?php else: ?>
        <div class="mt-auto flex flex-col gap-1.5 border-t border-gray-100 <?= $compact ? 'pt-3' : 'pt-4' ?>">
            <div class="flex justify-between text-xs text-[#646464]">
                <span><?= $progressLabel ?></span>
                <span class="font-semibold text-[#1A1C1E]"><?= $progress ?>%</span>
            </div>
            <div
                class="h-1.5 overflow-hidden rounded-full bg-gray-200"
                role="progressbar"
                aria-label="<?= $progressLabel ?>"
                aria-valuemin="0"
                aria-valuemax="100"
                aria-valuenow="<?= $progress ?>">
                <div class="h-full rounded-full bg-brand" style="width: <?= $progress ?>%;"></div>
            </div>
        </div>
        <?php endif; ?>

    </div>
</<?= $linked ? 'a' : 'div' ?>>
