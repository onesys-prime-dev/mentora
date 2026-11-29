<?php
/**
 * The one Sign-off page: a tab per role that signs off (components/page-blocks, only with two or more):
 * College (the dean: the college's sections) and Institution (the administrator: colleges with no dean
 * who signs off). For a term, sections grouped by program: Ready (the instructor finalized the grades, no
 * override request open), Blocked (and the page says why) or Signed off. Signing off asks for the password
 * again; "Sign off all ready" does a program's ready sections at once and says how many first. Reopening
 * needs a reason. A section the viewer teaches says so, and signing it off is named and recorded as
 * self-reviewed (D6, D27). The forms post to the tab's role's own actions ({area}/signoff/...).
 *
 * @var list<array{key:string,label:string,role:string,url:string}> $blocks
 * @var array{key:string,label:string,role:string,url:string}|null $active
 * @var array{terms: list<array<string, mixed>>, term: ?int, programs: list<array<string, mixed>>} $board
 */
use App\Services\Courses\Grades\GradeSignoffService;

$blocks ??= [];
$active ??= null;
$tabKey = $active['key'] ?? null;
$area ??= 'dean';
$board ??= ['terms' => [], 'term' => null, 'programs' => []];
$base   = site_url('signoff');
$tab    = ['tab' => (string) $tabKey];
$termId = $board['term'];
$selfReview = 'You teach this section. Signing it off is recorded as self-reviewed.';

// The administrators share the page: any of them may reopen what another signed off.
$reopener = $area === 'dean' ? 'only you can' : 'only an administrator can';
$scope    = $area === 'dean' ? "your college's sections" : 'the sections of colleges with no dean who signs off';

$termOptions = [];

foreach ($board['terms'] as $term) {
    $termOptions[(string) $term['id']] = $term['name'] . ' (' . $term['academic_year'] . ')';
}

$field = static fn (array $f): string => view('components/form-field', $f, ['saveData' => false]);
?>

<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>

<div class="py-3">

<?php // The way back stays on the background, above the panel, not in the box. ?>
<?= view('components/back-link', ['backUrl' => site_url('/'), 'backLabel' => 'Back to dashboard'], ['saveData' => false]) ?>

<div class="flex flex-col gap-6 rounded-3xl bg-white p-5 shadow-sm sm:p-8" data-page-panel>

    <?= view('components/page-head', [
        'title'       => 'Term-end sign-off',
        'icon'        => 'check',
        'description' => count($blocks) > 1
            ? 'Sign off final grades, a tab for each place you sign off. Instructors finalize first; you then sign them off.'
            : 'Sign off the final grades of ' . $scope . '. Instructors finalize first; you then sign them off, and ' . $reopener . ' reopen a sign-off.',
        'actions'     => $active === null || ! empty($noCollege) || $loadError || $board['term'] === null || $area !== 'dean' ? '' : '<a data-export="csv" href="' . esc(site_url('dean/reports/export/signoff') . '?term=' . (int) $board['term'], 'attr') . '" class="inline-flex items-center pointer-coarse:min-h-11 rounded-full bg-brand px-5 py-2 text-sm font-semibold text-white transition hover:bg-brand-dark focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand/55 focus-visible:ring-offset-2">Download CSV</a>',
    ], ['saveData' => false]) ?>

    <?= view('components/page-blocks', ['blocks' => $blocks, 'active' => $tabKey, 'ariaLabel' => 'Sign-off'], ['saveData' => false]) ?>

    <?php if ($termOptions !== []): ?>
        <?= view('components/toolbar', [
            'surface'  => 'tinted', // on the page's white panel a white card would not stand out
            'action'   => $base,
            'filtered' => false,
            'hidden'   => $tab,
            'fields'   => [['type' => 'select', 'name' => 'term', 'label' => 'Term', 'options' => $termOptions, 'value' => (string) $termId]],
        ], ['saveData' => false]) ?>
    <?php endif; ?>

    <?php if ($active === null): ?>

        <?= view('components/empty-state', [
            'icon'  => 'check',
            'title' => 'Nothing to sign off here',
            'text'  => 'Final grades are signed off by a dean, or by an institutional administrator where a college has no dean. Your institution\'s administrator assigns those roles and what they may do.',
        ], ['saveData' => false]) ?>

    <?php elseif (! empty($noCollege)): ?>

        <?= view('components/empty-state', [
            'icon'  => 'info',
            'title' => 'You are not assigned to a college yet',
            'text'  => 'Your institution\'s administrator assigns a dean to a college. Once that is done, your college\'s sections appear here.',
        ], ['saveData' => false]) ?>

    <?php elseif ($loadError): ?>

        <div data-load-error>
            <?= view('components/error-state', [
                'title'    => 'We could not load the sections',
                'text'     => 'Something went wrong on our side. Nothing was signed off.',
                'retryUrl' => $base . '?' . http_build_query($tab + ($termId !== null ? ['term' => $termId] : [])),
            ], ['saveData' => false]) ?>
        </div>

    <?php elseif ($board['programs'] === []): ?>

        <?= view('components/empty-state', [
            'icon'  => 'check',
            'title' => 'No sections to sign off',
            'text'  => ucfirst($scope) . ' appear here, term by term, once there are some.',
        ], ['saveData' => false]) ?>

    <?php else: ?>

        <?php foreach ($board['programs'] as $program): ?>
            <?php $ready = (int) $program['counts'][GradeSignoffService::READY]; ?>

            <section class="flex flex-col gap-3 rounded-2xl bg-white p-5 shadow-sm" aria-labelledby="program-<?= (int) $program['id'] ?>" data-program="<?= (int) $program['id'] ?>">

                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h2 id="program-<?= (int) $program['id'] ?>" class="text-base font-bold text-brand"><?= esc($program['name']) ?></h2>
                        <p class="text-xs text-neutral" data-program-counts>
                            <?= (int) $program['counts'][GradeSignoffService::READY] ?> ready · <?= (int) $program['counts'][GradeSignoffService::BLOCKED] ?> blocked · <?= (int) $program['counts'][GradeSignoffService::SIGNED_OFF] ?> signed off
                        </p>
                    </div>

                    <?php if ($ready > 0): ?>
                        <button type="button" data-dialog-open="signoff-program-<?= (int) $program['id'] ?>" data-signoff-all class="pointer-coarse:min-h-11 rounded-full bg-brand px-5 py-2 text-sm font-semibold text-white transition hover:bg-brand-dark">
                            Sign off all <?= $ready ?> ready
                        </button>
                    <?php endif; ?>
                </div>

                <ul class="flex flex-col divide-y divide-gray-100">
                    <?php foreach ($program['sections'] as $section): ?>
                        <li class="flex flex-wrap items-center justify-between gap-3 py-3" data-section="<?= (int) $section['offering_id'] ?>" data-state="<?= esc($section['state'], 'attr') ?>">

                            <div class="flex min-w-0 flex-col gap-0.5">
                                <span class="text-sm font-semibold text-[#1A1C1E]">
                                    <?= esc($section['course_code'] . ' ' . $section['section_code']) ?>
                                    <span class="font-normal text-neutral">· <?= esc($section['course_title']) ?></span>
                                </span>
                                <span class="text-xs text-neutral">
                                    <?= esc($section['instructor'] ?? 'No instructor assigned') ?> · <?= (int) $section['students'] ?> <?= $section['students'] === 1 ? 'student' : 'students' ?>
                                </span>

                                <?php if (! empty($section['self_review'])): ?>
                                    <span class="mt-0.5 flex" data-flag="self"><?= view('components/status-badge', ['label' => 'You teach this section', 'tone' => 'warning', 'icon' => 'user'], ['saveData' => false]) ?></span>
                                <?php endif; ?>

                                <?php if ($section['state'] === GradeSignoffService::BLOCKED): ?>
                                    <span class="text-xs text-[#946200]" data-blockers><?= esc(implode(' ', $section['blockers'])) ?></span>
                                    <span class="flex flex-wrap gap-3 text-xs font-semibold" data-blocker-links>
                                        <a class="text-brand hover:underline pointer-coarse:inline-flex pointer-coarse:min-h-11 pointer-coarse:min-w-11 pointer-coarse:items-center" href="<?= esc($section['grades_url']) ?>">See the grades (view only)</a>
                                        <?php if ((int) $section['counts']['open_requests'] > 0): ?>
                                            <a class="text-brand hover:underline pointer-coarse:inline-flex pointer-coarse:min-h-11 pointer-coarse:min-w-11 pointer-coarse:items-center" href="<?= esc(site_url('approvals') . '?tab=' . ($area === 'dean' ? 'college' : 'institution')) ?>">Decide the open requests</a>
                                        <?php endif; ?>
                                        <?php if ($area === 'dean'): ?><a data-follow-up-link class="text-brand hover:underline pointer-coarse:inline-flex pointer-coarse:min-h-11 pointer-coarse:min-w-11 pointer-coarse:items-center" href="<?= esc(site_url('follow-ups') . '?' . http_build_query(['tab' => 'dean', 'offering' => (int) $section['offering_id'], 'reason' => 'blocked_signoff'])) ?>">Send a follow-up</a><?php endif; ?>
                                    </span>
                                <?php elseif ($section['state'] === GradeSignoffService::SIGNED_OFF): ?>
                                    <span class="text-xs text-[#2B7549]" data-signed-by>
                                        Signed off <?= esc(date('M j, Y', strtotime((string) $section['signed_at']))) ?><?= $section['signed_by_name'] ? ' by ' . esc($section['signed_by_name']) : '' ?>
                                    </span>
                                    <?php if (! empty($section['signed_self'])): ?>
                                        <span class="mt-0.5 flex" data-flag="signed-self"><?= view('components/status-badge', ['label' => 'Self-reviewed', 'tone' => 'neutral'], ['saveData' => false]) ?></span>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </div>

                            <div class="flex items-center gap-3">
                                <?= view('components/status-badge', match ($section['state']) {
                                    GradeSignoffService::READY      => ['label' => 'Ready', 'tone' => 'info', 'icon' => 'check'],
                                    GradeSignoffService::SIGNED_OFF => ['label' => 'Signed off', 'tone' => 'success', 'icon' => 'lock'],
                                    default                         => ['label' => 'Blocked', 'tone' => 'warning', 'icon' => 'attention'],
                                }, ['saveData' => false]) ?>

                                <?php if ($section['state'] === GradeSignoffService::READY): ?>
                                    <button type="button" data-dialog-open="signoff-<?= (int) $section['offering_id'] ?>" class="rounded-full border border-brand px-4 py-1.5 text-xs font-semibold text-brand transition hover:bg-brand-tint pointer-coarse:min-h-11"><?= empty($section['self_review']) ? 'Sign off' : 'Sign off as self-reviewed' ?></button>
                                <?php elseif ($section['state'] === GradeSignoffService::SIGNED_OFF): ?>
                                    <button type="button" data-dialog-open="reopen-<?= (int) $section['offering_id'] ?>" class="rounded-full border border-gray-300 px-4 py-1.5 text-xs font-semibold text-[#3D3D3D] transition hover:bg-gray-50 pointer-coarse:min-h-11">Reopen…</button>
                                <?php endif; ?>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </section>
        <?php endforeach; ?>

        <?php foreach ($board['programs'] as $program): ?>
            <?php
            $ready = (int) $program['counts'][GradeSignoffService::READY];
            // The ready sections the viewer teaches: signing them off with the rest is self-reviewed too (R27).
            $mine = count(array_filter($program['sections'], static fn (array $s): bool => $s['state'] === GradeSignoffService::READY && ! empty($s['self_review'])));
            ?>

            <?php if ($ready > 0): ?>
                <?= view('components/confirm', [
                    'banner'       => $mine > 0 ? '<div data-self-review-banner>' . view('components/alert', ['tone' => 'warning', 'text' => 'You teach ' . $mine . ' of these sections. Signing them off is recorded as self-reviewed.'], ['saveData' => false]) . '</div>' : '',
                    'id'           => 'signoff-program-' . (int) $program['id'],
                    'title'        => 'Sign off all ready sections',
                    'text'         => 'Sign off the grades of ' . $ready . ($ready === 1 ? ' ready section' : ' ready sections') . ' in ' . $program['name'] . '? Sections that are not ready are left as they are. ' . ucfirst($reopener) . ' reopen a sign-off.',
                    'action'       => site_url($area . '/signoff/program/' . (int) $program['id'] . '/' . (int) $termId),
                    'confirmLabel' => 'Sign off ' . $ready . ($mine > 0 ? ' as self-reviewed' : ''),
                    'ajax'         => true,
                ], ['saveData' => false]) ?>
            <?php endif; ?>

            <?php foreach ($program['sections'] as $section): ?>
                <?php $label = $section['course_code'] . ' ' . $section['section_code']; ?>

                <?php if ($section['state'] === GradeSignoffService::READY): ?>
                    <?php $own = ! empty($section['self_review']); ?>
                    <?= view('components/confirm', [
                        'id'           => 'signoff-' . (int) $section['offering_id'],
                        'title'        => 'Sign off ' . $label,
                        'banner'       => $own ? '<div data-self-review-banner>' . view('components/alert', ['tone' => 'warning', 'text' => $selfReview], ['saveData' => false]) . '</div>' : '',
                        'text'         => 'Sign off the final grades of ' . $label . ' (' . (int) $section['students'] . ' ' . ($section['students'] === 1 ? 'student' : 'students') . ')? The instructor and chairperson can no longer reopen them: ' . $reopener . '.',
                        'action'       => site_url($area . '/signoff/' . (int) $section['offering_id']),
                        'confirmLabel' => $own ? 'Sign off as self-reviewed' : 'Sign off',
                        'ajax'         => true,
                    ], ['saveData' => false]) ?>
                <?php elseif ($section['state'] === GradeSignoffService::SIGNED_OFF): ?>
                    <?php
                    $reopenBody = '<form method="post" action="' . esc(site_url($area . '/signoff/' . (int) $section['offering_id'] . '/reopen'), 'attr') . '" data-dialog-form class="flex flex-col gap-4">' . csrf_field()
                        . '<p class="text-sm text-[#3D3D3D]">This ends the sign-off of ' . esc($label) . '. The grades stay finalized, and the instructor and chairperson are told why.</p>'
                        . $field(['name' => 'reason', 'label' => 'Why are you reopening it?', 'type' => 'textarea', 'required' => true, 'maxlength' => 2000])
                        . '<p class="text-xs font-medium text-[#C33939]" data-form-error hidden></p>'
                        . '<div class="flex flex-wrap items-center justify-end gap-3"><button type="button" data-dialog-close class="rounded-full border border-gray-300 px-5 py-2 text-sm font-semibold text-[#3D3D3D] transition hover:bg-gray-50 pointer-coarse:min-h-11">Cancel</button>'
                        . '<button type="submit" data-dialog-label class="rounded-full bg-brand px-5 py-2 text-sm font-semibold text-white transition hover:bg-brand-dark pointer-coarse:min-h-11">Reopen</button></div></form>';
                    ?>
                    <?= view('components/dialog', ['id' => 'reopen-' . (int) $section['offering_id'], 'title' => 'Reopen ' . $label, 'body' => $reopenBody], ['saveData' => false]) ?>
                <?php endif; ?>
            <?php endforeach; ?>
        <?php endforeach; ?>

    <?php endif; ?>

</div>

</div>

<?= $this->endSection() ?>
