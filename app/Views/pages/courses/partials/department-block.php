<?php
/**
 * Courses block "My department" (R6): search, filter, sort and page through every course
 * offering in the departments the person chairs. Filters live in the address (GET) with the
 * tab, so a filtered view can be bookmarked or shared and every sort/paging link keeps it.
 *
 * @var App\Services\Courses\ChairpersonCourseFilters $filters
 */
$loadError = $loadError ?? false;
$base      = site_url('courses');
$tab       = ['tab' => 'department'];

$link = static fn (array $override = []): string => $base . '?' . http_build_query($tab + $filters->toQuery($override));

$sortLink = static function (string $column) use ($filters, $link): string {
    $next = $filters->sort === $column && $filters->dir === 'asc' ? 'desc' : 'asc';

    return $link(['sort' => $column, 'dir' => $next, 'page' => null]);
};

$sortLabel = ['name' => 'Name', 'instructor' => 'Instructor', 'enrollment' => 'Enrollment', 'recent_activity' => 'Recent activity'];

$termOptions = ['' => 'Any term'];

foreach ($terms as $term) {
    $termOptions[(string) $term['id']] = $term['name'] . ' (' . $term['academic_year'] . ')';
}

$instructorOptions = ['' => 'Any instructor'];

foreach ($instructors as $instructor) {
    $instructorOptions[(string) $instructor['id']] = (string) $instructor['name'];
}

$programOptions = ['' => 'Any program'];

foreach ($programs as $program) {
    $programOptions[(string) $program['id']] = (string) $program['name'];
}

$statusOptions = ['' => 'Any status'];

foreach ($statuses as $status) {
    $statusOptions[$status] = ucfirst($status);
}
?>

<?= view('components/toolbar', [
    'action'   => $base,
    'hidden'   => $tab,
    'clearUrl' => $base . '?' . http_build_query($tab),
    'surface'  => 'tinted',
    'filtered' => $filters->isFiltered(),
    'fields'   => [
        ['type' => 'search', 'name' => 'q', 'label' => 'Search', 'placeholder' => 'Course code, title or section', 'value' => $filters->q ?? '', 'span' => 'sm:col-span-2'],
        ['type' => 'select', 'name' => 'term', 'label' => 'Term', 'options' => $termOptions, 'value' => (string) ($filters->termId ?? '')],
        ['type' => 'select', 'name' => 'program', 'label' => 'Program', 'options' => $programOptions, 'value' => (string) ($filters->programId ?? '')],
        ['type' => 'select', 'name' => 'instructor', 'label' => 'Instructor', 'options' => $instructorOptions, 'value' => (string) ($filters->instructorId ?? '')],
        ['type' => 'select', 'name' => 'status', 'label' => 'Status', 'options' => $statusOptions, 'value' => (string) ($filters->status ?? '')],
        ['type' => 'checkbox', 'name' => 'at_risk', 'label' => 'Only programs with students at risk', 'value' => $filters->atRisk, 'span' => 'sm:col-span-2'],
    ],
], ['saveData' => false]) ?>

<?= $this->include('pages/courses/partials/at-risk-note') ?>

<div class="flex flex-wrap items-center justify-between gap-3">
    <p class="text-sm text-neutral" aria-live="polite">
        <?= esc(number_format($total)) ?> <?= $total === 1 ? 'course' : 'courses' ?><?= $filters->isFiltered() ? ' match' : '' ?>
    </p>
    <div class="flex flex-wrap items-center gap-1 text-xs text-neutral">
        Sort:
        <?php foreach ($sortLabel as $column => $label): ?>
            <a href="<?= esc($sortLink($column)) ?>"
               <?= $filters->sort === $column ? 'aria-current="true"' : '' ?>
               class="inline-flex items-center rounded-full px-2 py-1 font-semibold pointer-coarse:min-h-11 <?= $filters->sort === $column ? 'bg-brand/10 text-brand' : 'hover:bg-gray-100' ?>">
                <?= esc($label) ?><?= $filters->sort === $column ? ($filters->dir === 'asc' ? ' ▲' : ' ▼') : '' ?>
            </a>
        <?php endforeach; ?>
    </div>
</div>

<?php if ($loadError): ?>

    <?= view('components/error-state', [
        'title'    => 'We could not load your courses',
        'text'     => 'Something went wrong on our side. Your courses have not gone anywhere.',
        'retryUrl' => $link(),
    ], ['saveData' => false]) ?>

<?php elseif ($courses === []): ?>

    <?= view('components/empty-state', [
        'icon'  => 'hat',
        'title' => $filters->isFiltered() ? 'No courses match these filters' : 'No courses yet',
        'text'  => $filters->isFiltered()
            ? 'Try a different search, term, program, instructor or status.'
            : 'Courses in the departments you chair will appear here.',
    ], ['saveData' => false]) ?>

<?php else: ?>

    <ul class="grid grid-cols-1 gap-5 sm:grid-cols-2 xl:grid-cols-3 2xl:grid-cols-4" aria-label="Courses in your departments">
        <?php foreach ($courses as $course): ?>
            <li class="h-full min-w-0">
                <?= view('pages/courses/partials/course-card', ['course' => $course, 'userRole' => 'chairperson', 'isInstructor' => true], ['saveData' => false]) ?>
            </li>
        <?php endforeach; ?>
    </ul>

    <?= view('components/pagination', ['page' => $filters->page, 'pages' => $pages, 'total' => $total, 'baseUrl' => $base, 'query' => $tab + $filters->toQuery(['page' => null])], ['saveData' => false]) ?>

<?php endif; ?>
