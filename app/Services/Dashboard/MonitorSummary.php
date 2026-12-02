<?php

declare(strict_types=1);

namespace App\Services\Dashboard;

use App\Services\Courses\DeanAccessService;
use App\Services\Courses\MonitorCollegeFilters;
use App\Services\Courses\MonitorCollegeService;
use App\Services\Courses\MonitorProgramService;
use App\Services\Courses\MonitorTrends;
use App\Services\Navigation\PageBlocks;
use CodeIgniter\Shield\Entities\User;

/**
 * The Monitor summary card on the home (H9): the Monitor page's four top figures for the current term, scoped as
 * MonitorController scopes them (the dean's college, the chairperson's programs), with this week's change when the
 * weekly snapshots have a history, and the old snapshot card's counts for its footer.
 */
final class MonitorSummary
{
    /**
     * @return array{scope: string, totals: array<string, mixed>, trends: ?array<string, array{change: ?float, points: list<float>}>, term: string, url: string, departments: ?int, programs: int}|array{off: true}|null
     *         null when the role has no scope here (a dean with no college, a chairperson with no program);
     *         ['off' => true] when the institution has turned Monitor off for the role (the page's own permission)
     */
    public static function for(User $user, string $role): ?array
    {
        if (! PageBlocks::allows($user, 'monitor', $role === 'dean' ? 'college' : 'program', $role)) {
            return ['off' => true];
        }

        $access = new DeanAccessService();

        if ($role === 'dean') {
            $college = $access->collegeFor($user);

            if ($college === null) {
                return null;
            }

            $programs    = $access->programIds($user);
            $service     = new MonitorCollegeService();
            $target      = ['college', (int) $college['college_id']];
            $departments = db_connect()->table('departments')->where('college_id', (int) $college['college_id'])->countAllResults();
            $scope       = (string) (db_connect()->table('colleges')->select('name')->where('id', (int) $college['college_id'])->get()->getRow('name') ?? 'Your college');
        } else {
            $programs = (new MonitorProgramService())->chairedProgramIds($user);

            if ($programs === []) {
                return null;
            }

            $service     = new MonitorCollegeService(programs: $programs);
            // Trends are kept per college and per program (MonitorController::trends): one program has its own.
            $target      = count($programs) === 1 ? ['program', $programs[0]] : null;
            $departments = null;
            // The chaired departments' names, as the Monitor page's Program tab names its scope.
            $scope       = implode(', ', array_unique(array_column(db_connect()->table('programs p')->select('d.name')->join('departments d', 'd.id = p.department_id')
                ->whereIn('p.id', $programs)->orderBy('d.name')->get()->getResultArray(), 'name')));
        }

        $terms  = $service->terms($user);
        $termId = MonitorTrends::currentTermId($terms);
        $totals = $service->overview($user, MonitorCollegeFilters::fromInput(['term' => (string) ($termId ?? 'all')]))['totals'];
        $trends = $termId !== null && $target !== null
            ? MonitorTrends::cards($totals, (new MonitorTrends())->history($target[0], (int) $target[1], $termId))
            : null;

        $term = '';

        foreach ($terms as $row) {
            if ((int) $row['id'] === $termId) {
                $term = trim($row['academic_year'] . ' ' . $row['name']);
            }
        }

        return [
            'scope'       => $scope,
            'totals'      => $totals,
            'trends'      => $trends,
            'term'        => $term,
            'url'         => (string) (PageBlocks::urlFor('monitor', $role) ?? site_url('monitor')),
            'departments' => $departments,
            'programs'    => count($programs),
        ];
    }
}
