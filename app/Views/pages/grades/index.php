<?php
/**
 * The one Grades page (D26): the way back on the background, one white panel, the page head, then a tab per role
 * block the person holds (components/page-blocks: My grades, My sections, Program, College, one per child; no tab
 * bar with fewer than two), the open block's pickers in a row beneath, its lists as light pills, then the list.
 * Every choice is in the query string, so a view can be bookmarked and Back works; every link keeps the tab.
 *
 * My grades and a child's tab are the student's page (area "student" or "parent"): the term's line with "Change
 * term", the summary, the term's courses (partials/student), from rows, summary, bar
 * (StudentGradesOverview::barLine), hasScale and where its links go (courseBase, breakdownBase, reportBase).
 *
 * My sections is the instructor's workbench (area "instructor"; tab is its list: gradebook, to-grade or
 * at-risk), or the chairperson's (area "chairperson", tab "mine", list in sub) without finalizing. Program is
 * partials/chairperson (program, state, termEnd, canNudge), its lists Sections and At risk. College is the
 * same in its dean form: the program picker (programs, programId; "All programs" first) beside the term, the
 * strip with stripLinks, a Signed off column, canOpen. A chairperson's or dean's single block shows its name
 * where the tabs would be.
 *
 * @var list<array{key:string,label:string,role:string,url:string}> $blocks
 * @var array{key:string,label:string,role:string,url:string}|null $active
 * @var string|null                $area     the open block's area (null: no block at all)
 * @var string                     $base     this page's address, without a query
 * @var string                     $tab      the instructor's list; the chairperson's mine/program; the dean's college
 * @var list<array<string, mixed>> $terms
 * @var int|null                   $termId
 * @var list<array<string, mixed>> $sections
 * @var array<string, mixed>|null  $selected the section whose grid is shown
 * @var array<string, int>         $counts   what each list shows beside its name
 * @var string|null                $reason   the At risk reason picked
 * @var list<array<string, mixed>> $queue
 * @var list<string>               $types
 * @var array<string, mixed>       $filters  the To grade filters: qsection, type, late
 * @var bool                       $loadError
 * @var bool|null                  $noCollege a dean no college is assigned to (the blocked state)
 * @var bool|null                  $noPermission a parent who may not follow their children (the blocked state)
 * @var string|null                $backTo   the way back; the home when not given (not $backUrl, which page-head would also draw)
 */

$blocks    = $blocks ?? [];
$active    = $active ?? null;
$tabKey    = $active['key'] ?? null;
$base      = $base ?? site_url('grades');
$termId    = $termId ?? null;
$programId = $programId ?? null;
$isDean    = $area === 'dean';

// The student's page, for the student or for a parent looking at their child.
$studentShaped = $area === 'student' || $area === 'parent';

// The instructor's lists are the chairperson's My sections lists: one workbench, drawn once below.
if ($area === 'instructor') {
    $sub = $tab;
    $tab = 'mine';
}

// One block keeps its own words; several say what the page holds.
$roles       = array_values(array_unique(array_column($blocks, 'role')));
$description = match (true) {
    ! empty($noPermission) => "Your children's grades in every course.",
    count($blocks) < 2     => match ($area) {
        'student'     => 'Your grades in every course, as they stand now.',
        'parent'      => "Your child's grades in every course.",
        'chairperson' => "Your sections and your program's.",
        'dean'        => 'Every section in your college.',
        'instructor'  => 'Every section you teach.',
        default       => 'Your grades.',
    },
    $roles === ['parent']             => "Your children's grades in every course.",
    $roles === ['chairperson']        => "Your sections and your program's.",
    // "Your grades" only when some of them are theirs (or their children's).
    in_array('student', $roles, true) => 'Your grades, and the grades of what you teach and oversee, a tab for each.',
    in_array('parent', $roles, true)  => "Your children's grades, and the grades of what you teach and oversee, a tab for each.",
    default                           => 'The grades of what you teach and oversee, a tab for each.',
};

// A link to this page: the tab and its list first, then the term (and the dean's program), then what the link is for.
$kept = $isDean ? ['program' => $programId] : [];
$link = static function (array $params = []) use ($base, $termId, $tabKey, $kept): string {
    unset($params['tab']); // the tab is the block's, always
    $params  = array_merge(['term' => $termId] + $kept, $params);
    $ordered = ['tab' => $tabKey] + array_intersect_key($params, ['sub' => true]) + ['term' => $params['term']] + array_intersect_key($params, $kept) + $params;

    return $base . '?' . http_build_query(array_filter($ordered, static fn ($value): bool => $value !== null && $value !== '' && $value !== false));
};

// Finger-sized on touch, 16px on a phone (no zoom on focus).
$select = 'min-h-10 rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm text-[#1A1C1E] pointer-coarse:min-h-11 max-sm:text-base focus:border-brand/60 focus:outline-none focus:ring-2 focus:ring-brand/40';

$tabLabels = ['mine' => 'My sections', 'program' => 'Program', 'college' => 'College'];
$subLabels = [
    'mine'    => ['gradebook' => 'Gradebook', 'to-grade' => 'To grade', 'at-risk' => 'At risk'],
    'program' => ['sections' => 'Sections', 'at-risk' => 'At risk'],
    'college' => ['sections' => 'Sections', 'at-risk' => 'At risk'],
];
?>

<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>

<div class="py-3">

<?php // The way back stays on the background, above the panel, not in the box. ?>
<?= view('components/back-link', ['backUrl' => $backTo ?? site_url('/'), 'backLabel' => ($backTo ?? site_url('/')) === site_url('/') ? 'Back to home' : 'Back to dashboard'], ['saveData' => false]) ?>

<div class="flex flex-col gap-6 rounded-3xl bg-white p-5 shadow-sm sm:p-8" data-page-panel>

    <?= view('components/page-head', [
        'title'       => 'Grades',
        'icon'        => 'grades',
        'description' => $description,
    ], ['saveData' => false]) ?>

    <?php // A tab per role block, only with two or more (it scrolls on a phone). ?>
    <?= view('components/page-blocks', ['blocks' => $blocks, 'active' => $tabKey, 'ariaLabel' => 'Grades'], ['saveData' => false]) ?>

    <?php if (! empty($noPermission)): ?>

        <div data-blocked-permission>
            <?= view('components/empty-state', [
                'icon'  => 'info',
                'title' => "You cannot see your children's grades",
                'text'  => "You do not have the necessary permission to see this. Ask your institution's administrator if this is a mistake.",
            ], ['saveData' => false]) ?>
        </div>

    <?php elseif ($active === null): ?>

        <?= view('components/empty-state', [
            'icon'  => 'grades',
            'title' => 'No grades here',
            'text'  => 'You have no grades to see, give or oversee. Your institution\'s administrator assigns courses and roles.',
        ], ['saveData' => false]) ?>

    <?php elseif (! empty($noCollege)): ?>

        <?= view('components/empty-state', [
            'icon'  => 'info',
            'title' => 'You are not assigned to a college yet',
            'text'  => 'Your institution\'s administrator assigns a dean to a college. Once that is done, your college\'s grades appear here.',
        ], ['saveData' => false]) ?>

    <?php elseif ($loadError): ?>

        <div data-load-error>
            <?= view('components/error-state', [
                'title'    => $area === 'parent' ? "We could not load your child's grades" : 'We could not load your grades',
                'text'     => 'Something went wrong on our side. Nothing has been lost.',
                'retryUrl' => $link(['sub' => $sub ?? null]),
            ], ['saveData' => false]) ?>
        </div>

    <?php elseif ($studentShaped): ?>

        <?php if ($bar !== null): ?>
            <?php
            $plural = static fn (float|int $n, string $word): string => grade_number($n) . ' ' . $word . ((float) $n === 1.0 ? '' : 's');
            $line   = array_filter([$plural($bar['courses'], 'course'), $plural($bar['units'], 'unit'), $bar['ends']]);
            ?>

            <?php // The term's line on the left, "Change term" on the right; no lists, no filters. ?>
            <div class="flex flex-col gap-3 rounded-2xl border border-brand/20 bg-brand-tint p-3 sm:flex-row sm:items-center sm:justify-between">

                <p class="px-1 text-sm text-brand-dark" data-term-line>
                    <strong class="font-bold"><?= esc($bar['name']) ?></strong> · <?= esc(implode(' · ', $line)) ?>
                </p>

                <?php // The picker reads "Change term"; the term shown is marked in the list. ?>
                <label class="sr-only" for="grades-term">Change term</label>
                <select id="grades-term" data-select-link data-term-select class="<?= $select ?> w-full sm:w-56">
                    <option value="" selected disabled hidden>Change term</option>
                    <?php foreach ($terms as $term): ?>
                        <option value="<?= esc($link(['term' => $term['id']])) ?>"><?= esc($term['name'] . ' (' . $term['academic_year'] . ')' . ($term['id'] === $termId ? ' · shown' : '')) ?></option>
                    <?php endforeach; ?>
                </select>

            </div>
        <?php endif; ?>

        <?php $data = compact('rows', 'summary', 'hasScale', 'courseBase', 'breakdownBase', 'reportBase', 'area') + ['hasTerms' => $terms !== []]; ?>

        <?php if ($rows !== []): ?>
            <?= view('pages/grades/partials/student/summary', $data, ['saveData' => false]) ?>
        <?php endif; ?>

        <?= view('pages/grades/partials/student/rows', $data, ['saveData' => false]) ?>

    <?php else: ?>

        <?php
        $isInstructor = $area === 'instructor';
        $firstSub     = array_key_first($subLabels[$tab]);

        // The open list's own links (a section card, a table row, a page, a sort): its list, then the rest. The
        // instructor's cards open the Gradebook, as they always have.
        $listLink = $isInstructor ? $link : static fn (array $params = []): string => $link(['sub' => $sub === $firstSub ? null : $sub] + $params);

        // Program (chairperson) and College (dean) are the same table: the program's sections, or the college's.
        $isTable   = $tab === 'program' || $tab === 'college';
        $searching = $isTable && $sub === 'sections' && $termId !== null;
        $listTotal = $isTable ? ($program['tracker'] ?? $program['strip'])['total'] : 0;

        // The list's own filters, on the right of the list pills: To grade's and At risk's.
        $hasFilters = ($tab === 'mine' && $sub !== 'gradebook' && $sections !== [])
            || ($isTable && $sub === 'at-risk' && $listTotal > 0);

        // A chairperson's or dean's single block shows its name where the tabs would be (D26).
        $label = ! $isInstructor && count($blocks) < 2 ? $tabLabels[$tab] : null;
        ?>

        <?php // The pickers, in a row under the tabs (they wrap on a phone). ?>
        <div class="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between" data-grades-pickers>

            <?php if ($label !== null): ?>
                <h2 class="px-1 text-sm font-bold text-brand-dark" data-grades-tab-label><?= esc($label) ?></h2>
            <?php endif; ?>

            <div class="flex flex-col gap-2 sm:flex-row sm:flex-wrap sm:items-center lg:ml-auto">

                <?php if ($isDean && ($programs ?? []) !== []): ?>
                    <?php // The dean's program picker: every program of the college first; the list, the term and the search stay. ?>
                    <label class="sr-only" for="grades-program">Program</label>
                    <select id="grades-program" data-select-link data-program-select class="<?= $select ?> sm:max-w-64">
                        <option value="<?= esc($link(['sub' => $sub === $firstSub ? null : $sub, 'program' => null])) ?>" <?= $programId === null ? 'selected' : '' ?>>All programs</option>
                        <?php foreach ($programs as $choice): ?>
                            <option value="<?= esc($link(['sub' => $sub === $firstSub ? null : $sub, 'program' => $choice['id']])) ?>" <?= $choice['id'] === $programId ? 'selected' : '' ?>><?= esc($choice['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                <?php endif; ?>

                <?php if ($terms !== []): ?>
                    <label class="sr-only" for="grades-term">Term</label>
                    <select id="grades-term" data-select-link data-term-select class="<?= $select ?>">
                        <?php foreach ($terms as $term): ?>
                            <option value="<?= esc($link(['sub' => $sub === $firstSub ? null : $sub, 'term' => $term['id']])) ?>" <?= $term['id'] === $termId ? 'selected' : '' ?>><?= esc($term['name'] . ' (' . $term['academic_year'] . ')') ?></option>
                        <?php endforeach; ?>
                    </select>
                <?php endif; ?>

                <?php if ($isTable): ?>
                    <?php // Back to the analytics page of the same term. The Program tab exists only with program.monitor and the
                          // dean's page only with college.monitor, the permissions of the pages this goes to. ?>
                    <a href="<?= esc(site_url('monitor') . '?tab=' . ($isDean ? 'college' : 'program') . ($termId === null ? '' : '&term=' . (int) $termId)) ?>"
                       class="inline-flex min-h-10 pointer-coarse:min-h-11 items-center justify-center rounded-lg px-2 text-sm font-semibold text-brand transition hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand/55" data-view-analytics>View analytics →</a>
                <?php endif; ?>

                <?php if ($searching): ?>
                    <?php // Searches as you type (shared/auto-search.js); the filter and the sort stay, the page starts over. ?>
                    <form method="get" action="<?= esc($base) ?>" role="search" class="flex" data-program-search>
                        <input type="hidden" name="tab" value="<?= esc($tabKey, 'attr') ?>">
                        <input type="hidden" name="term" value="<?= (int) $termId ?>">
                        <?php if ($programId !== null): ?><input type="hidden" name="program" value="<?= (int) $programId ?>"><?php endif; ?>
                        <?php if ($state['nf']): ?><input type="hidden" name="nf" value="1"><?php endif; ?>
                        <?php if ($state['sort'] !== null): ?><input type="hidden" name="sort" value="<?= esc($state['sort']) ?>"><?php endif; ?>
                        <?php if ($state['dir'] !== null): ?><input type="hidden" name="dir" value="<?= esc($state['dir']) ?>"><?php endif; ?>
                        <label class="sr-only" for="program-q">Search sections</label>
                        <span class="relative flex min-w-0 flex-1">
                            <?= icon('search', 'pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-gray-400') ?>
                            <input id="program-q" type="search" name="q" data-auto-search value="<?= esc($state['q']) ?>" maxlength="100" placeholder="Search sections"
                                   class="min-h-10 min-w-0 flex-1 rounded-lg border border-gray-300 bg-white py-2 pl-9 pr-3 text-sm pointer-coarse:min-h-11 max-sm:text-base focus:border-brand/60 focus:outline-none focus:ring-2 focus:ring-brand/40 sm:w-56">
                        </span>
                    </form>
                <?php endif; ?>

            </div>

        </div>

        <?php // The lists inside the tab, as light pills (lighter than the tabs above them); the list's filters on the right. ?>
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">

            <nav aria-label="<?= esc($active['label'] !== '' && count($blocks) > 1 ? $active['label'] : $tabLabels[$tab], 'attr') ?> lists" class="flex flex-wrap items-center gap-2" data-grades-subs>
                <?php foreach ($subLabels[$tab] as $key => $text): ?>
                    <?php $on = $sub === $key; ?>
                    <a href="<?= esc($link(['sub' => $key === $firstSub ? null : $key, 'section' => $tab === 'mine' && $key === 'gradebook' ? ($selected['offering_id'] ?? null) : null])) ?>"
                       class="inline-flex min-h-9 pointer-coarse:min-h-11 items-center gap-1.5 rounded-full border px-3.5 py-1 text-sm font-semibold transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand/55 <?= $on ? 'border-brand bg-white text-brand-dark ring-1 ring-brand' : 'border-[#E3E6EE] bg-white text-neutral hover:border-brand/40 hover:text-brand-dark' ?>"
                       data-grades-sub="<?= esc($key) ?>"
                       <?= $on ? 'aria-current="page"' : '' ?>><span data-department-label><?= esc($text) ?></span><?php if (isset($counts[$key])): ?><span class="rounded-full px-2 py-0.5 text-xs font-bold <?= $on ? 'bg-brand-tint text-brand-dark' : 'bg-[#F1F3F7] text-neutral' ?>" data-department-count="<?= esc($key) ?>"><?= (int) $counts[$key] ?></span><?php endif; ?></a>
                <?php endforeach; ?>
            </nav>

            <?php if ($hasFilters): ?>
                <div class="flex flex-col gap-2 sm:flex-row sm:flex-wrap sm:items-center">
                    <?= view('pages/grades/partials/instructor/filters', [
                        'for'  => $sub,
                        'list' => ['sub' => $sub],
                    ] + compact('sections', 'types', 'filters', 'reason', 'select', 'link'), ['saveData' => false]) ?>
                </div>
            <?php endif; ?>

        </div>

        <?php if ($tab === 'mine'): ?>

            <?php // The instructor's workbench; through the chairperson area, without finalizing (the instructor's). ?>
            <?php $data = compact('area', 'termId', 'sections', 'selected', 'summary', 'counts', 'canManage', 'atRisk', 'reason', 'queue', 'filters') + ['link' => $listLink, 'finalizing' => $isInstructor]; ?>

            <?php if ($sections !== []): ?>
                <?= view('pages/grades/partials/instructor/cards', $data, ['saveData' => false]) ?>
            <?php endif; ?>

            <?= view('pages/grades/partials/instructor/' . $sub, $data, ['saveData' => false]) ?>

        <?php elseif ($sub === 'sections'): ?>

            <?= view('pages/grades/partials/chairperson/program', compact('area', 'base', 'termId', 'program', 'state', 'termEnd', 'selected', 'canManage', 'canNudge') + [
                'link'       => $listLink,
                // The address that names this list, for the pager: the tab and term, and the dean's program.
                'listQuery'  => ['tab' => $tabKey, 'term' => $termId] + $kept,
                'canOpen'    => $canOpen ?? true,
                'stripLinks' => $stripLinks ?? [],
                'programId'  => $programId,
            ], ['saveData' => false]) ?>

        <?php else: ?>

            <?= view('pages/grades/partials/chairperson/program-at-risk', compact('area', 'atRisk', 'reason') + ['canOpen' => $canOpen ?? true], ['saveData' => false]) ?>

        <?php endif; ?>

    <?php endif; ?>

</div>

</div>

<?= $this->endSection() ?>
