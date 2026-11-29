<?php
/**
 * The one Announcements page (D31): everything that reaches this person through every role they hold, at four
 * levels and always in this order: the platform's, the institution's, their college's and their courses'. A level
 * with nothing to say still has its place. A dean who may announce also has "Posted", the college's own
 * announcements. "New announcement" offers each level the person may post at: their college (its form here) and
 * the courses they manage (each course's own Announcements, where the composer is).
 *
 * @var string $query   what was searched for, or an empty string
 * @var string $level   the level being shown: platform, institution, college, course or posted
 * @var array<string, int> $counts   how many announcements each level has
 * @var string $platform
 * @var string|null $institution
 * @var list<array<string, mixed>> $college
 * @var list<array<string, mixed>> $courses
 * @var array{course: list<array{label: string, url: string}>, college: bool} $posting   where they may post
 * @var array<string, mixed>|null $posted   the dean's "Posted" level (partials/posted), null without college.announce
 */
$posting = $posting ?? ['course' => [], 'college' => false];
$posted  = $posted ?? null;

$when = static fn (string $at): string => date('M j, Y', strtotime($at));

$section = static function (string $id, string $title, string $hint): string {
    return '<header class="flex flex-col gap-0.5"><h2 id="' . esc($id, 'attr') . '" class="text-base font-bold text-[#1A1C1E]">' . esc($title) . '</h2><p class="text-xs text-neutral">' . esc($hint) . '</p></header>';
};

$show = static fn (string $id): bool => $level === $id;

$quiet = static fn (string $text): string => $query !== ''
    ? view('components/empty-state', ['icon' => 'search', 'title' => 'Nothing here matches "' . $query . '"', 'text' => 'Try a different word, or look in another level.'], ['saveData' => false])
    : view('components/empty-state', ['icon' => 'inbox', 'title' => $text, 'text' => 'When something is posted here, it appears.'], ['saveData' => false]);

// A filter keeps the search and a search keeps the filter.
$link = static fn (string $key): string => site_url('announcements') . '?' . http_build_query(array_filter(['level' => $key, 'q' => $query], static fn ($v) => $v !== ''));

$levels = ['platform' => 'Platform', 'institution' => 'Institution', 'college' => 'College', 'course' => 'Courses'] + ($posted !== null ? ['posted' => 'Posted'] : []);

// "New announcement": straight to the college form when that is the only level; otherwise a choice of where.
$actions = '';

if (! $loadError && ($posting['college'] || $posting['course'] !== [])) {
    $actions = match (true) {
        // The college is the only place: its form here, or the Posted level that opens it from another level.
        $posting['course'] === [] && $level === 'posted' => view('components/button', ['label' => 'New announcement', 'attrs' => ['data-dialog-open' => 'announcement-new']], ['saveData' => false]),
        $posting['course'] === []                        => view('components/button', ['label' => 'New announcement', 'href' => site_url('announcements') . '?level=posted&new=college'], ['saveData' => false]),
        default                                          => view('components/button', ['label' => 'New announcement', 'attrs' => ['data-dialog-open' => 'announcement-choose']], ['saveData' => false]),
    };
}
?>

<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>

<div class="py-3">

<?php // The way back stays on the background, above the panel, not in the box. ?>
<?= view('components/back-link', ['backUrl' => site_url('/'), 'backLabel' => 'Back to dashboard'], ['saveData' => false]) ?>

<div class="flex flex-col gap-8 rounded-3xl bg-white p-5 shadow-sm sm:p-8" data-page-panel>

    <?= view('components/page-head', [
        'title'       => 'Announcements',
        'icon'        => 'announcement',
        'description' => $posted !== null
            ? 'Everything that reaches you, and what you have announced to your college.'
            : 'Everything that reaches you, from the whole platform down to your own courses.',
        'actions'     => $actions,
    ], ['saveData' => false]) ?>

    <?php if (! $loadError): ?>
        <div class="flex flex-col gap-3 rounded-2xl border border-brand/20 bg-brand-tint p-3 sm:flex-row sm:items-center sm:justify-between">
        <?php // Below lg the levels are one sideways-scrolling strip (shared/scroll-x.js); from lg up they wrap as before. ?>
        <nav aria-label="Filter announcements" class="flex flex-wrap items-center gap-2 max-lg:flex-nowrap" data-level-filter data-scroll-x data-scroll-current>
            <?php foreach ($levels as $key => $label): ?>
                <a href="<?= esc($link($key)) ?>"
                   class="shrink-0 whitespace-nowrap rounded-full pointer-coarse:inline-flex pointer-coarse:items-center px-4 py-1.5 text-sm font-semibold transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand/55 <?= $level === $key ? 'bg-brand text-white' : 'bg-white text-brand-dark shadow-sm hover:bg-white/70' ?>"
                   <?= $level === $key ? 'aria-current="page"' : '' ?>><?= esc($label) ?> <span class="ml-1 rounded-full px-2 py-0.5 text-xs font-bold <?= $level === $key ? 'bg-white/25 text-white' : 'bg-brand-tint text-brand-dark' ?>" data-level-count="<?= esc($key) ?>"><?= (int) ($counts[$key] ?? 0) ?></span></a>
            <?php endforeach; ?>
        </nav>
        <form method="get" action="<?= esc(site_url('announcements')) ?>" role="search" class="flex w-full gap-2 sm:w-auto" data-announcement-search>
            <input type="hidden" name="level" value="<?= esc($level) ?>">
            <label class="sr-only" for="announcement-q">Search announcements</label>
            <span class="relative flex min-w-0 flex-1">
                <?= icon('search', 'pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-gray-400') ?>
            <input id="announcement-q" type="search" name="q" data-auto-search value="<?= esc($query) ?>" maxlength="100" placeholder="Search announcements"
                   class="min-w-0 flex-1 rounded-lg border border-gray-300 bg-white py-2 pl-9 pr-3 text-base sm:text-sm pointer-coarse:min-h-11 focus:outline-none focus:ring-2 focus:ring-brand/55 sm:w-64">
            </span>
        </form>
        </div>
    <?php endif; ?>

    <?php if ($loadError): ?>

        <?= view('components/error-state', [
            'title'    => 'We could not load your announcements',
            'text'     => 'Something went wrong on our side. Nothing has been lost.',
            'retryUrl' => $link($level),
        ], ['saveData' => false]) ?>

    <?php else: ?>

        <?php if ($show('platform')): ?>
        <section class="flex flex-col gap-3" aria-labelledby="level-platform" data-level="platform">
            <?= $section('level-platform', 'Platform', 'From the Mentora team, for everyone.') ?>
            <?= $platform !== '' ? '<p class="rounded-2xl bg-brand px-5 py-4 text-sm text-white">' . esc($platform) . '</p>' : $quiet('Nothing from the platform right now.') ?>
        </section>

        <?php endif; ?>

        <?php if ($show('institution')): ?>
        <section class="flex flex-col gap-3" aria-labelledby="level-institution" data-level="institution">
            <?= $section('level-institution', 'Your institution', 'From your institution\'s administrators.') ?>
            <?= $institution !== null ? '<p class="rounded-2xl bg-brand-tint px-5 py-4 text-sm text-brand-dark">' . esc($institution) . '</p>' : $quiet('Nothing from your institution right now.') ?>
        </section>

        <?php endif; ?>

        <?php if ($show('college')): ?>
        <section class="flex flex-col gap-3" aria-labelledby="level-college" data-level="college">
            <?= $section('level-college', 'Your college', 'From the dean, for the college, department or program you belong to.') ?>

            <?php if ($college === []): ?>
                <?= $quiet('Nothing from your college right now.') ?>
            <?php else: ?>
                <ul class="flex flex-col gap-3">
                    <?php foreach ($college as $a): ?>
                        <li class="flex flex-col gap-1 rounded-2xl border border-[#E3E6EE] bg-[#F6F7FA] px-5 py-4 shadow-md" data-college-announcement>
                            <span class="text-sm font-bold text-[#1A1C1E]"><?= esc($a['title']) ?></span>
                            <p class="whitespace-pre-line text-sm text-[#3D3D3D]"><?= esc($a['message']) ?></p>
                            <span class="flex flex-wrap items-center gap-x-1.5 text-xs text-neutral">
                                <?php if (($a['avatar'] ?? null) !== null): ?>
                                    <?= view('components/avatar', $a['avatar'] + ['size' => 'xs', 'decorative' => true], ['saveData' => false]) ?>
                                <?php endif; ?>
                                <?= esc($a['author'] !== '' ? $a['author'] . ' · ' : '') ?><?= esc($a['scope_label']) ?> · <?= esc($when($a['created_at'])) ?><?= $a['ends_on'] ? ' · until ' . esc($when($a['ends_on'])) : '' ?>
                            </span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>

        <?php endif; ?>

        <?php if ($show('course')): ?>
        <section class="flex flex-col gap-3" aria-labelledby="level-course" data-level="course">
            <?= $section('level-course', 'Your courses', 'The latest posts in the courses you are in.') ?>

            <?php if ($courses === []): ?>
                <?= $quiet('No posts in your courses yet.') ?>
            <?php else: ?>
                <ul class="flex flex-col divide-y divide-[#E3E6EE] overflow-hidden rounded-2xl border border-[#E3E6EE] bg-[#F6F7FA] shadow-md">
                    <?php foreach ($courses as $c): ?>
                        <li>
                            <a href="<?= esc($c['url']) ?>" class="flex flex-col gap-0.5 px-5 py-3 transition hover:bg-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand/50" data-course-announcement>
                                <span class="text-sm font-semibold text-[#1A1C1E]"><?= esc($c['subject']) ?></span>
                                <?php // The row is a link, so the author's avatar is a plain picture beside the name, never a button. ?>
                                <span class="flex items-center gap-1.5 text-xs text-neutral"><?php if (($c['avatar'] ?? null) !== null): ?><?= view('components/avatar', ['person' => $c['avatar']['person'], 'size' => 'xs', 'decorative' => true], ['saveData' => false]) ?><?php endif; ?><span><?= esc($c['code']) ?> · <?= esc($c['author']) ?> · <?= esc($when($c['created_at'])) ?></span></span>
                            </a>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>
        <?php endif; ?>

        <?php if ($posted !== null && $show('posted')): ?>
        <section class="flex flex-col gap-4" aria-labelledby="level-posted" data-level="posted">
            <?= $section('level-posted', 'Posted to your college', 'What has been announced to your college, a department or a program. Edit or end one here.') ?>
            <?= view('pages/announcements/partials/posted', ['posted' => $posted, 'query' => $query], ['saveData' => false]) ?>
        </section>
        <?php endif; ?>

        <?php if ($posting['college'] || $posting['course'] !== []): ?>
            <?php
            $choose = '<div class="flex flex-col gap-5"><p class="text-sm text-[#3D3D3D]">Where should it go? Each place reaches its own people.</p>';

            if ($posting['college']) {
                $choose .= '<section class="flex flex-col gap-2" data-post-level="college" aria-labelledby="post-college"><h3 id="post-college" class="text-sm font-bold text-[#1A1C1E]">Your college</h3>'
                    . '<p class="text-xs text-neutral">The whole college, one department or one program; everyone, staff or students.</p>'
                    . '<div class="flex max-sm:*:flex-1">' . view('components/button', ['label' => 'Write a college announcement', 'variant' => 'outline', 'href' => site_url('announcements') . '?level=posted&new=college'], ['saveData' => false]) . '</div></section>';
            }

            if ($posting['course'] !== []) {
                $items = '';

                foreach ($posting['course'] as $course) {
                    $items .= '<li><a href="' . esc($course['url'], 'attr') . '" class="flex items-center justify-between gap-3 px-4 py-3 text-sm font-semibold text-[#1A1C1E] transition hover:bg-brand-tint focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-brand/50 pointer-coarse:min-h-11"><span class="min-w-0 truncate">' . esc($course['label']) . '</span><span class="shrink-0 text-xs font-semibold text-brand">Write</span></a></li>';
                }

                $choose .= '<section class="flex flex-col gap-2" data-post-level="course" aria-labelledby="post-course"><h3 id="post-course" class="text-sm font-bold text-[#1A1C1E]">One of your courses</h3>'
                    . '<p class="text-xs text-neutral">Opens the course\'s Announcements, where you write it for its students.</p>'
                    . '<ul class="max-h-72 divide-y divide-[#E3E6EE] overflow-y-auto rounded-2xl border border-[#E3E6EE]">' . $items . '</ul></section>';
            }

            $choose .= '<div class="flex justify-end"><button type="button" data-dialog-close class="rounded-full border border-gray-300 px-5 py-2 text-sm font-semibold text-[#3D3D3D] transition hover:bg-gray-50 pointer-coarse:min-h-11">Cancel</button></div></div>';
            ?>
            <?= view('components/dialog', ['id' => 'announcement-choose', 'title' => 'New announcement', 'body' => $choose, 'size' => 'lg'], ['saveData' => false]) ?>
        <?php endif; ?>

    <?php endif; ?>

</div>

</div>

<?= $this->endSection() ?>
