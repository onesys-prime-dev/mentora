<?php

declare(strict_types=1);

namespace App\Controllers\Courses;

use App\Controllers\BaseController;
use App\Services\Courses\ChairpersonCourseFilters;
use App\Services\Courses\ChairpersonCourseSearch;
use App\Services\Courses\CourseService;
use App\Services\Courses\DeanAccessService;
use App\Services\Courses\DeanCourseFilters;
use App\Services\Courses\DeanCourseSearch;
use App\Services\Navigation\PageBlocks;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\Shield\Entities\User;

/**
 * The one Courses page (D25): a block per role the person holds (Teaching, Enrolled, My college,
 * My department), tabs only with two or more. `?tab=` picks the block; each block reads its
 * data, and opens its cards, as that block's role, never as the page's.
 */
class CombinedCoursesController extends BaseController
{
    public function index(): string
    {
        $user = auth()->user();

        // A block shows only when its role may open courses (what each area's Courses page asked).
        $blocks = array_values(array_filter(
            PageBlocks::for($user, 'courses'),
            static fn (array $block): bool => PageBlocks::allows($user, 'courses', $block['key'], $block['role'])
        ));

        // The oversight tabs carry their count for the chosen term, and keep that term when opened.
        $term   = DeanCourseFilters::fromInput($this->request->getGet())->termId;
        $blocks = array_map(fn (array $block): array => $this->counted($user, $block, $term), $blocks);

        $tab    = query_str('tab');
        $active = current(array_filter($blocks, static fn (array $block): bool => $block['key'] === $tab)) ?: ($blocks[0] ?? null);

        $data = [
            'title'        => 'Courses',
            'page'         => 'courses',
            'fullHeight'   => true,
            'user'         => $user,
            'blocks'       => $blocks,
            'active'       => $active,
            'mainGutter'   => 'px-4 sm:px-8 xl:px-20 2xl:px-40',
            'previousPage' => 'dashboard',
        ];

        $data += match ($active['key'] ?? null) {
            'teaching', 'enrolled' => $this->own($user, $active['role']),
            'college'    => $this->college($user),
            'department' => $this->department($user),
            default      => [],
        };

        return view('pages/courses/index', $data);
    }

    /** The old area indexes (student/courses, ...) open their block, with the same query. */
    public function legacy(string $tab): RedirectResponse
    {
        $query = http_build_query(['tab' => $tab] + (array) $this->request->getGet());

        return redirect()->to(site_url('courses') . '?' . $query)->setStatusCode(301);
    }

    /**
     * An oversight block with how many offerings it holds (one COUNT query); own-work blocks as they are.
     *
     * @param array<string, mixed> $block
     *
     * @return array<string, mixed>
     */
    private function counted(User $user, array $block, ?int $term): array
    {
        if (! in_array($block['key'], ['department', 'college'], true)) {
            return $block;
        }

        try {
            $count = match ($block['key']) {
                'department' => $this->make(ChairpersonCourseSearch::class)->count($user, $term),
                'college'    => (new DeanAccessService())->collegeFor($user) === null ? null : $this->make(DeanCourseSearch::class)->count($user, $term),
            };
        } catch (\Throwable $e) {
            // The block shows its own error state; the tab just goes without a number.
            log_message('error', 'Courses tab count failed: ' . $e->getMessage());
            $count = null;
        }

        // The left side of + wins: these keys replace the block's own (its url gains the term).
        return ['count' => $count, 'countLabel' => 'courses', 'url' => $term === null ? $block['url'] : $block['url'] . '&term=' . $term] + $block;
    }

    /** What they teach or take, as that role: this term's courses, then past ones. */
    private function own(User $user, string $role): array
    {
        $service   = $this->make(CourseService::class);
        $loadError = false;

        try {
            $courses = $service->getCourseOfferings($user, false, $role);
        } catch (\Throwable $e) {
            log_message('error', 'Courses page failed to load: ' . $e->getMessage());
            $courses   = [];
            $loadError = true;
        }

        // Courses whose term was closed: still there to look at.
        try {
            $past = $service->getCourseOfferings($user, true, $role);
        } catch (\Throwable $e) {
            log_message('error', 'Past courses failed to load: ' . $e->getMessage());
            $past = [];
        }

        return ['courses' => self::slugged($courses), 'pastCourses' => self::slugged($past), 'loadError' => $loadError];
    }

    /** Every course in the dean's college, searchable and paged. */
    private function college(User $user): array
    {
        if ((new DeanAccessService())->collegeFor($user) === null) {
            return ['noCollege' => true];
        }

        $search  = $this->make(DeanCourseSearch::class);
        $filters = DeanCourseFilters::fromInput($this->request->getGet());
        $data    = ['loadError' => false, 'courses' => [], 'total' => 0, 'terms' => [], 'departments' => [], 'programs' => [], 'instructors' => []];

        try {
            $result = $search->page($user, $filters);
            $data   = [
                'loadError'   => false,
                'courses'     => self::slugged($result['rows']),
                'total'       => $result['total'],
                'terms'       => $search->terms($user),
                'departments' => $search->departments($user),
                'programs'    => $search->programs($user),
                'instructors' => $search->instructors($user),
                'atRiskNote'  => $filters->atRisk && ! $search->atRiskKept($user, $filters->termId),
            ];
        } catch (\Throwable $e) {
            log_message('error', 'Dean courses page failed to load: ' . $e->getMessage());
            $data['loadError'] = true;
        }

        return $data + [
            'filters'  => $filters,
            'pages'    => max(1, (int) ceil($data['total'] / $filters->perPage)),
            'statuses' => DeanCourseFilters::STATUSES,
        ];
    }

    /** Every course in the departments they chair, searchable and paged. */
    private function department(User $user): array
    {
        $search  = $this->make(ChairpersonCourseSearch::class);
        $filters = ChairpersonCourseFilters::fromInput($this->request->getGet());
        $data    = ['loadError' => false, 'courses' => [], 'total' => 0, 'terms' => [], 'programs' => [], 'instructors' => []];

        try {
            $result = $search->page($user, $filters);
            $data   = [
                'loadError'   => false,
                'courses'     => self::slugged($result['rows']),
                'total'       => $result['total'],
                'terms'       => $search->terms($user),
                'programs'    => $search->programs($user),
                'instructors' => $search->instructors($user),
                'atRiskNote'  => $filters->atRisk && ! $search->atRiskKept($user, $filters->termId),
            ];
        } catch (\Throwable $e) {
            log_message('error', 'Chairperson courses page failed to load: ' . $e->getMessage());
            $data['loadError'] = true;
        }

        return $data + [
            'filters'  => $filters,
            'pages'    => max(1, (int) ceil($data['total'] / $filters->perPage)),
            'statuses' => ChairpersonCourseFilters::STATUSES,
        ];
    }

    /**
     * A block's service; a test makes one fail to see that block's error state.
     *
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    protected function make(string $class): object
    {
        return new $class();
    }

    /** @param list<array<string, mixed>> $courses */
    private static function slugged(array $courses): array
    {
        return array_map(static fn (array $course): array => $course + ['slug' => url_title((string) $course['course_title'], '-', true)], $courses);
    }
}
