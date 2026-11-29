<?php

declare(strict_types=1);

namespace App\Controllers\Monitor;

use App\Controllers\BaseController;
use App\Services\Auth\RolePermissions;
use App\Services\Courses\DeanAccessService;
use App\Services\Courses\DeanCourseSearch;
use App\Services\Courses\MonitorCollegeFilters;
use App\Services\Courses\MonitorCollegeService;
use App\Services\Courses\MonitorProgramService;
use App\Services\Courses\MonitorTrends;
use App\Services\Navigation\PageBlocks;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\Shield\Entities\User;

/**
 * The one Monitor page (D29): Monitor College's layout for the dean's college (College tab) and the chairperson's
 * programs (Program tab), tabs only with both. Each tab reads as its own role and asks that role's permission, as
 * its old page did (college.monitor, program.monitor). Metric cards carry the change since last week's snapshot
 * (MonitorTrends); the page's data endpoints stay on the old controllers.
 */
class MonitorController extends BaseController
{
    private const AUDIT_PER_PAGE = 10;

    private const PERMISSIONS = ['college' => 'college.monitor', 'program' => 'program.monitor'];

    public function index(): string
    {
        $user        = auth()->user();
        $permissions = new RolePermissions();
        $blocks      = array_values(array_filter(
            PageBlocks::for($user, 'monitor'),
            static fn (array $block): bool => $permissions->allows($user, self::PERMISSIONS[$block['key']], $block['role'])
        ));

        $tab    = query_str('tab');
        $active = current(array_filter($blocks, static fn (array $block): bool => $block['key'] === $tab)) ?: ($blocks[0] ?? null);

        $data = match ($active['key'] ?? null) {
            'college' => $this->college($user),
            'program' => $this->program($user, $permissions),
            default   => [],
        };

        return view('pages/monitor/index', $data + [
            'title'        => 'Monitor',
            'page'         => 'monitor',
            'user'         => $user,
            'blocks'       => $blocks,
            'active'       => $active,
            'previousPage' => 'dashboard',
        ]);
    }

    /** The old pages (dean/monitor-college, chairperson/monitor-program) open their tab, with the same query. */
    public function legacy(string $tab): RedirectResponse
    {
        $query = (array) $this->request->getGet();
        unset($query['tab']);

        return redirect()->to(site_url('monitor') . '?' . http_build_query(['tab' => $tab] + $query))->setStatusCode(301);
    }

    /** The dean's drill-down into one program: the College tab narrowed to it, its sections compared. */
    public function legacyProgram(int $programId): RedirectResponse
    {
        $query = (array) $this->request->getGet();
        unset($query['tab'], $query['program'], $query['compare']);

        return redirect()->to(site_url('monitor') . '?' . http_build_query(['tab' => 'college', 'program' => $programId, 'compare' => 'course'] + $query))->setStatusCode(301);
    }

    /** @return array<string, mixed> */
    private function college(User $user): array
    {
        $college = (new DeanAccessService())->collegeFor($user);

        if ($college === null) {
            return ['blocked' => 'no-college'];
        }

        $collegeId = (int) $college['college_id'];
        $name      = (string) (db_connect()->table('colleges')->select('name')->where('id', $collegeId)->get()->getRow('name') ?? 'Your college');
        $lists     = new DeanCourseSearch();

        return $this->scope($user, 'college', new MonitorCollegeService(), [
            'scopeName'   => $name,
            'collegeId'   => $collegeId,
            'programs'    => static fn (): array => $lists->programs($user),
            'departments' => static fn (): array => $lists->departments($user),
            'courseBase'  => 'dean',
            'actor'       => null,
            'gradesUrl'   => site_url('grades'),
            // Trends read only the college's own programs: ?program= of another college finds none.
            'scopeIds'    => (new DeanAccessService())->programIds($user),
        ]);
    }

    /** @return array<string, mixed> */
    private function program(User $user, RolePermissions $permissions): array
    {
        $ids = (new MonitorProgramService())->chairedProgramIds($user);

        if ($ids === []) {
            return ['blocked' => 'no-program'];
        }

        $rows = db_connect()->table('programs p')->select(['p.id', 'p.name', 'sd.name AS department'])
            ->join('departments sd', 'sd.id = p.department_id')->whereIn('p.id', $ids)->orderBy('p.name')->get()->getResultArray();

        return $this->scope($user, 'program', new MonitorCollegeService(programs: $ids), [
            'scopeName'   => implode(', ', array_unique(array_column($rows, 'department'))),
            'collegeId'   => null,
            'programs'    => static fn (): array => $rows,
            'departments' => static fn (): array => [],
            'courseBase'  => 'chairperson',
            // The chairperson's page listed their own actions; it still does.
            'actor'       => (int) $user->id,
            // The Grades page needs courses.view as chairperson; Monitor only program.monitor.
            'gradesUrl'   => $permissions->allows($user, 'courses.view', 'chairperson') ? site_url('grades') : null,
            'scopeIds'    => $ids,
        ]);
    }

    /**
     * One tab's figures: the filters (the current term unless one is chosen, "all" for any), the totals with
     * their trends, the comparison, the charts' data, the at-risk students and the recent actions.
     *
     * @param array<string, mixed> $scope
     *
     * @return array<string, mixed>
     */
    private function scope(User $user, string $tab, MonitorCollegeService $service, array $scope): array
    {
        $get       = (array) $this->request->getGet();
        $auditPage = max(1, (int) ($get['audit_page'] ?? 1));
        $data      = [
            'tab'         => $tab,
            'scopeName'   => $scope['scopeName'],
            'courseBase'  => $scope['courseBase'],
            'gradesUrl'   => $scope['gradesUrl'],
            'loadError'   => false,
            'terms'       => [],
            'programs'    => [],
            'departments' => [],
            'totals'      => [],
            'groups'      => [],
            'gradeDistribution'  => array_fill_keys(array_keys(MonitorProgramService::GRADE_BUCKETS), 0),
            'atRisk'      => [],
            'instructorActivity' => [],
            'audit'       => ['rows' => [], 'total' => 0],
            'auditPage'   => $auditPage,
            'auditPages'  => 1,
            'avatars'     => [],
            'trends'      => null,
            'trendNote'   => null,
            // Always set: the view renderer keeps data from an earlier render in the same process.
            'termDefaulted' => false,
        ];

        try {
            $data['terms'] = $service->terms($user);

            // No term in the address: the current one (the term the weekly snapshot keeps); "all" asks for any.
            if (! array_key_exists('term', $get)) {
                $get['term']           = (string) (MonitorTrends::currentTermId($data['terms']) ?? 'all');
                $data['termDefaulted'] = true;
            }

            // The chairperson's page compared sections; it still does unless asked otherwise.
            if ($tab === 'program' && ! array_key_exists('compare', $get)) {
                $get['compare'] = 'course';
            }

            $filters = MonitorCollegeFilters::fromInput($get);
            $data['filters'] = $filters;

            $data['programs']    = ($scope['programs'])();
            $data['departments'] = ($scope['departments'])();

            $overview = $service->overview($user, $filters);
            $data     = [
                'totals'             => $overview['totals'],
                'groups'             => $overview['groups'],
                'gradeDistribution'  => $overview['gradeDistribution'],
                'atRisk'             => $overview['atRisk'],
                'instructorActivity' => $service->instructorActivity($user, $filters),
                'audit'              => $audit = $service->auditLog($user, $filters, $auditPage, self::AUDIT_PER_PAGE, $scope['actor']),
                'auditPages'         => max(1, (int) ceil($audit['total'] / self::AUDIT_PER_PAGE)),
            ] + $data;

            [$data['trends'], $data['trendNote']] = $this->trends($filters, $overview['totals'], $scope);
        } catch (\Throwable $e) {
            log_message('error', 'Monitor (' . $tab . ') failed to load: ' . $e->getMessage());
            $data['loadError'] = true;
            $data['filters'] ??= MonitorCollegeFilters::fromInput($get);
        }

        // One avatar lookup for the page: the at-risk students and the actors of the recent actions together.
        $data['avatars'] = (new \App\Services\Profiles\AvatarData())->forViewer($user, array_values(array_unique(array_filter(array_map('intval', [
            ...array_column($data['atRisk'], 'student_id'),
            ...array_column($data['audit']['rows'] ?? [], 'actor_id'),
        ])))));

        return $data;
    }

    /**
     * The cards' trends, or why there are none: trends are kept per college and per program for one term.
     *
     * @param array<string, mixed> $totals
     * @param array<string, mixed> $scope
     *
     * @return array{0: array<string, mixed>|null, 1: string|null} the trends, else 'term' | 'scope' | 'new'
     */
    private function trends(MonitorCollegeFilters $filters, array $totals, array $scope): array
    {
        $termId = $filters->base->termId;
        $ids    = $scope['scopeIds'] ?? null;

        $target = match (true) {
            $filters->programId !== null && ($ids === null || in_array($filters->programId, $ids, true)) => ['program', $filters->programId],
            $filters->departmentId !== null, $filters->programId !== null => null,
            $scope['collegeId'] !== null => ['college', $scope['collegeId']],
            count($ids ?? []) === 1      => ['program', $ids[0]],
            default                      => null,
        };

        if ($termId === null) {
            return [null, 'term'];
        }

        if ($target === null) {
            return [null, 'scope'];
        }

        $cards = MonitorTrends::cards($totals, (new MonitorTrends())->history($target[0], (int) $target[1], $termId));

        return [$cards, $cards === null ? 'new' : null];
    }
}
