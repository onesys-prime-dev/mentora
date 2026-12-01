<?php
/**
 * Courses block "My college": search, filter, sort and page through every course offering in
 * the dean's college. Filters live in the address (GET) with the tab, so a filtered view can be
 * bookmarked and every sort and paging link keeps it. Cards open in the dean's read-only view.
 *
 * @var App\Services\Courses\DeanCourseFilters $filters
 * @var list<array<string, mixed>> $courses
 */
if (! empty($noCollege)) {
    echo view('components/empty-state', [
        'icon'  => 'info',
        'title' => 'You are not assigned to a college yet',
        'text'  => 'Your institution\'s administrator assigns a dean to a college. Once that is done, your college\'s courses appear here.',
    ], ['saveData' => false]);

    return;
}

$base  = site_url('courses');
$tab   = ['tab' => 'college'];
$query = $tab + $filters->toQuery(['page' => null]);

$sortLink = static function (string $column) use ($filters, $base, $tab): string {
    $next = $filters->sort === $column && $filters->dir === 'asc' ? 'desc' : 'asc';

    return $base . '?' . http_build_query($tab + $filters->toQuery(['sort' => $column, 'dir' => $next, 'page' => null]));
};

$sortLabel = ['name' => 'Name', 'instructor' => 'Instructor', 'enrollment' => 'Enrollment', 'recent_activity' => 'Recent activity'];

$options = static function (array $rows, string $any, string $label = 'name'): array {
    $list = ['' => $any];

    foreach ($rows as $row) {
        $list[(string) $row['id']] = (string) $row[$label];
    }

    return $list;
};

$termOptions = ['' => 'Any term'];

foreach ($terms as $term) {
    $termOptions[(string) $term['id']] = $term['name'] . ' (' . $term['academic_year'] . ')';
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
    'surface'  => 'tinted', // it sits on the page's white panel, where a white card would not stand out
    'filtered' => $filters->isFiltered(),
    'fields'   => [
        ['type' => 'search', 'name' => 'q', 'label' => 'Search', 'placeholder' => 'Course code, title or section', 'value' => $filters->q ?? '', 'span' => 'sm:col-span-2'],
        ['type' => 'select', 'name' => 'term', 'label' => 'Term', 'options' => $termOptions, 'value' => (string) ($filters->termId ?? '')],
        ['type' => 'select', 'name' => 'department', 'label' => 'Department', 'options' => $options($departments, 'Any department'), 'value' => (string) ($filters->departmentId ?? '')],
        ['type' => 'select', 'name' => 'program', 'label' => 'Program', 'options' => $options($programs, 'Any program'), 'value' => (string) ($filters->programId ?? '')],
        ['type' => 'select', 'name' => 'instructor', 'label' => 'Instructor', 'options' => $options($instructors, 'Any instructor'), 'value' => (string) ($filters->instructorId ?? '')],
        ['type' => 'select', 'name' => 'status', 'label' => 'Status', 'options' => $statusOptions, 'value' => (string) ($filters->status ?? '')],
        ['type' => 'checkbox', 'name' => 'at_risk', 'label' => 'Only programs with students at risk', 'value' => $filters->atRisk, 'span' => 'sm:col-span-2'],
    ],
], ['saveData' => false]) ?>

<?= $this->include('pages/courses/partials/at-risk-note') ?>

<div class="flex flex-wrap items-center justify-between gap-3">
    <p class="text-sm text-neutral" aria-live="polite" data-course-count>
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

    <div data-load-error>
        <?= view('components/error-state', [
            'title'    => 'We could not load your college\'s courses',
            'text'     => 'Something went wrong on our side. Nothing has been lost.',
            'retryUrl' => $base . '?' . http_build_query($tab + $filters->toQuery()),
        ], ['saveData' => false]) ?>
    </div>

<?php elseif ($courses === []): ?>

    <?= view('components/empty-state', [
        'icon'  => 'hat',
        'title' => $filters->isFiltered() ? 'No courses match these filters' : 'No courses yet',
        'text'  => $filters->isFiltered()
            ? 'Try a different search, term, department, program, instructor or status.'
            : 'Courses in your college will appear here.',
    ], ['saveData' => false]) ?>

<?php else: ?>

    <ul class="grid grid-cols-1 gap-5 sm:grid-cols-2 xl:grid-cols-3 2xl:grid-cols-4" aria-label="Courses in your college">
        <?php foreach ($courses as $course): ?>
            <li class="h-full min-w-0">
                <?= view('pages/courses/partials/course-card', ['course' => $course, 'userRole' => 'dean', 'isInstructor' => true], ['saveData' => false]) ?>
            </li>
        <?php endforeach; ?>
    </ul>

    <?= view('components/pagination', ['page' => $filters->page, 'pages' => $pages, 'total' => $total, 'baseUrl' => $base, 'query' => $query], ['saveData' => false]) ?>

<?php endif; ?>
