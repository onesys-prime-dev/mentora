<?php

declare(strict_types=1);

namespace App\Controllers\TeachingLoad;

use App\Controllers\BaseController;
use App\Services\Auth\RolePermissions;
use App\Services\Courses\DeanAccessService;
use App\Services\Courses\DeanCourseSearch;
use App\Services\Courses\MonitorProgramService;
use App\Services\Courses\TeachingLoadFilters;
use App\Services\Courses\TeachingLoadService;
use App\Services\Navigation\PageBlocks;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\Shield\Entities\User;

/**
 * The one Teaching load page (D31): each instructor with the sections, students, units, work waiting to be graded
 * and grading speed they carry in a term, a marker for a high load, and a page per instructor listing their
 * sections. College tab = the dean's college (as before); Department tab = the departments a chairperson chairs,
 * the same columns and rules narrowed to them. Tabs only with both. View only. An instructor outside the tab's
 * scope is a 404, so an id cannot be guessed.
 */
class TeachingLoadController extends BaseController
{
    /**
     * What each tab asks of its role. The dean's page never had a permission of its own (role:dean only), so it
     * still has none; the chairperson's is their other oversight read, program.monitor (Monitor's Program tab).
     */
    private const PERMISSIONS = ['college' => null, 'department' => 'program.monitor'];

    public function index(): string
    {
        $user = auth()->user();
        [$blocks, $active] = $this->blocks($user);
        $scope   = $active === null ? ['blocked' => 'no-role'] : $this->scope($user, $active['key']);
        $filters = TeachingLoadFilters::fromInput($this->request->getGet());

        $data = [
            'title'        => 'Teaching load',
            'page'         => 'teaching-load',
            'user'         => $user,
            'blocks'       => $blocks,
            'tabKey'       => $active['key'] ?? null,
            'blocked'      => $scope['blocked'] ?? null,
            'filters'      => $filters,
            'terms'        => [],
            'departments'  => [],
            'term'         => null,
            'highLoadUnits' => 0,
            'instructors'  => [],
            'loadAvatars'  => [],
            'loadError'    => false,
            'previousPage' => 'dashboard',
        ];

        if (isset($scope['blocked'])) {
            return view('pages/teaching-load/index', $data);
        }

        try {
            $service = $scope['service'];
            $result  = $service->load($user, $filters);

            $data = [
                'terms'         => $service->terms($user),
                'departments'   => $scope['departments'](),
                'term'          => $result['term'],
                'highLoadUnits' => $result['highLoadUnits'],
                'instructors'   => $result['rows'],
                // One lookup for the page; the names stay legal (an official workload view).
                'loadAvatars'   => (new \App\Services\Profiles\AvatarData())->forViewer($user, array_map('intval', array_column($result['rows'], 'id'))),
            ] + $data;
        } catch (\Throwable $e) {
            log_message('error', 'Teaching load failed to load: ' . $e->getMessage());
            $data['loadError'] = true;
        }

        return view('pages/teaching-load/index', $data);
    }

    public function show(int $instructorId): string
    {
        $user = auth()->user();
        [$blocks, $active] = $this->blocks($user);
        $scope   = $active === null ? ['blocked' => 'no-role'] : $this->scope($user, $active['key']);

        // No ?tab: a dean who also chairs may follow a link to an instructor of their department outside the college.
        if (query_str('tab') === '' && ($active['key'] ?? null) === 'college' && isset($scope['service'])) {
            $department = current(array_filter($blocks, static fn (array $block): bool => $block['key'] === 'department'));

            try {
                if ($department !== false && ! $scope['service']->teachesInCollege($user, $instructorId)) {
                    $other = $this->scope($user, 'department');

                    if (isset($other['service']) && $other['service']->teachesInCollege($user, $instructorId)) {
                        [$active, $scope] = [$department, $other];
                    }
                }
            } catch (\Throwable $e) {
                log_message('error', 'Teaching load failed to load: ' . $e->getMessage());
            }
        }

        $filters = TeachingLoadFilters::fromInput($this->request->getGet());
        $tab     = $active['key'] ?? null;
        $back    = site_url('teaching-load') . '?' . http_build_query(array_filter(['tab' => $tab, 'term' => $filters->termId]));

        $data = [
            'title'        => 'Teaching load',
            'page'         => 'teaching-load',
            'user'         => $user,
            'blocks'       => $blocks,
            'tabKey'       => $tab,
            'blocked'      => $scope['blocked'] ?? null,
            'backUrl'      => $back,
            'retryUrl'     => current_url() . '?' . http_build_query(array_filter(['tab' => $tab, 'term' => $filters->termId])),
            'loadError'    => false,
            'instructor'   => ['id' => $instructorId, 'name' => 'Teaching load'],
            'terms'        => [],
            'term'         => null,
            'highLoadUnits' => 0,
            'sections'     => [],
            'previousPage' => 'dashboard',
        ];

        if (isset($scope['blocked'])) {
            return view('pages/teaching-load/instructor', $data);
        }

        /** @var TeachingLoadService $service */
        $service = $scope['service'];

        try {
            $teaches = $service->teachesInCollege($user, $instructorId);
        } catch (\Throwable $e) {
            log_message('error', 'Teaching load failed to load: ' . $e->getMessage());

            return view('pages/teaching-load/instructor', ['loadError' => true] + $data);
        }

        // Outside the tab's scope (the chair's departments, the dean's college): not found, as before.
        if (! $teaches) {
            throw PageNotFoundException::forPageNotFound();
        }

        try {
            $detail = $service->instructor($user, $instructorId, $filters->termId);

            // They teach in the scope, just not in this term.
            if ($detail === null) {
                $name   = db_connect()->table('user_profiles')->select("TRIM(CONCAT_WS(' ', first_name, last_name)) AS name", false)->where('user_id', $instructorId)->get()->getRow('name');
                $detail = [
                    'instructor'    => ['id' => $instructorId, 'name' => (string) ($name ?? 'Instructor'), 'sections' => 0, 'students' => 0, 'units' => 0.0, 'ungraded' => 0, 'turnaround' => null, 'high_load' => false],
                    'term'          => $service->termFor($user, $filters->termId),
                    'highLoadUnits' => $service->load($user, $filters)['highLoadUnits'],
                    'sections'      => [],
                ];
            }

            $data = [
                'terms'         => $service->terms($user),
                'term'          => $detail['term'],
                'highLoadUnits' => $detail['highLoadUnits'],
                'instructor'    => $detail['instructor'],
                'sections'      => $detail['sections'],
            ] + $data;
        } catch (\Throwable $e) {
            log_message('error', 'Teaching load failed to load: ' . $e->getMessage());
            $data['loadError'] = true;
        }

        return view('pages/teaching-load/instructor', $data);
    }

    /** The dean's old page (dean/teaching-load) opens the College tab, with the same query. */
    public function legacy(): RedirectResponse
    {
        return $this->moved(site_url('teaching-load'));
    }

    /** The dean's old page for one instructor opens the same instructor on the College tab. */
    public function legacyShow(int $instructorId): RedirectResponse
    {
        return $this->moved(site_url('teaching-load/' . $instructorId));
    }

    private function moved(string $to): RedirectResponse
    {
        $query = (array) $this->request->getGet();
        unset($query['tab']);

        return redirect()->to($to . '?' . http_build_query(['tab' => 'college'] + $query))->setStatusCode(301);
    }

    /**
     * The tabs this person may open, each asked of its own role, and the one the address picks (else the first).
     *
     * @return array{0: list<array<string, string>>, 1: array<string, string>|null}
     */
    private function blocks(User $user): array
    {
        $permissions = new RolePermissions();
        $blocks      = array_values(array_filter(
            PageBlocks::for($user, 'teachingload'),
            static fn (array $block): bool => self::PERMISSIONS[$block['key']] === null || $permissions->allows($user, self::PERMISSIONS[$block['key']], $block['role'])
        ));

        $tab = query_str('tab');

        return [$blocks, current(array_filter($blocks, static fn (array $block): bool => $block['key'] === $tab)) ?: ($blocks[0] ?? null)];
    }

    /**
     * One tab's scope: its service and department list, or why it has none.
     *
     * @return array{service: TeachingLoadService, departments: callable(): list<array<string, mixed>>}|array{blocked: string}
     */
    private function scope(User $user, string $tab): array
    {
        if ($tab === 'college') {
            if ((new DeanAccessService())->collegeFor($user) === null) {
                return ['blocked' => 'no-college'];
            }

            return ['service' => new TeachingLoadService(), 'departments' => static fn (): array => (new DeanCourseSearch())->departments($user)];
        }

        $ids = (new MonitorProgramService())->chairedProgramIds($user);

        if ($ids === []) {
            return ['blocked' => 'no-department'];
        }

        return [
            'service'     => new TeachingLoadService(programs: $ids),
            // The departments they chair; the picker shows only with two or more.
            'departments' => static fn (): array => db_connect()->table('departments d')->select(['d.id', 'd.name'])->distinct()
                ->join('programs p', 'p.department_id = d.id')->whereIn('p.id', $ids)->orderBy('d.name')->get()->getResultArray(),
        ];
    }
}
