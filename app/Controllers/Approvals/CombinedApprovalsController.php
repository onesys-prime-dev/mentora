<?php

declare(strict_types=1);

namespace App\Controllers\Approvals;

use App\Controllers\BaseController;
use App\Services\Auth\RolePermissions;
use App\Services\Courses\DeanAccessService;
use App\Services\Courses\DeanCourseSearch;
use App\Services\Courses\Grades\GradeAuthority;
use App\Services\Courses\Grades\GradeOverrideRequestService;
use App\Services\Courses\Grades\GradeSignoffService;
use App\Services\Courses\Grades\OverrideApprovalFilters;
use App\Services\Courses\Grades\OverrideRequestChain;
use App\Services\Institutions\InstitutionScope;
use App\Services\Navigation\PageBlocks;
use App\Services\Parents\InstructorChild;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\Shield\Entities\User;

/**
 * The one Approvals page and the one Sign-off page (D27): a tab per deciding role the person holds
 * (Department = the chairperson's endorsements, College = the dean's decisions, Institution = the
 * administrator's), tabs only with two or more. Each tab reads as its own role and asks its own role's
 * permission, as its old page's route did. Only the pages merged: each tab's forms post to its role's
 * own action routes (R26), which send the browser back here (back()).
 */
class CombinedApprovalsController extends BaseController
{
    /** What each tab's old page asked, of the tab's role. Endorsing has no permission of its own: the chair's grade pages' one. */
    private const PERMISSIONS = [
        'approvals' => ['college' => 'grades.approve', 'department' => 'courses.view', 'institution' => 'grades.approve'],
        'signoff'   => ['college' => 'grades.signoff', 'institution' => 'grades.signoff'],
    ];

    public function approvals(): string
    {
        $user = auth()->user();
        [$blocks, $active] = $this->blocks($user, 'approvals');

        $data = match ($active['key'] ?? null) {
            'college'     => $this->decide($user, 'dean'),
            'institution' => $this->decide($user, 'institution'),
            'department'  => $this->endorse($user),
            default       => [],
        };

        return view('pages/approvals/index', $data + [
            'title'        => 'Approvals',
            'page'         => 'approvals',
            'user'         => $user,
            'blocks'       => $blocks,
            'active'       => $active,
            'loadError'    => false,
            'previousPage' => 'dashboard',
        ]);
    }

    public function signoff(): string
    {
        $user = auth()->user();
        [$blocks, $active] = $this->blocks($user, 'signoff');

        $data = match ($active['key'] ?? null) {
            'college'     => $this->board($user, 'dean'),
            'institution' => $this->board($user, 'institution'),
            default       => [],
        };

        return view('pages/signoff/index', $data + [
            'title'        => 'Sign-off',
            'page'         => 'signoff',
            'user'         => $user,
            'blocks'       => $blocks,
            'active'       => $active,
            'loadError'    => false,
            'reauthDialog' => true,
            'previousPage' => 'dashboard',
        ]);
    }

    /** The old pages (dean/approvals, chairperson/override-requests, ...) open their tab, with the same query. */
    public function legacy(string $page, string $tab): RedirectResponse
    {
        $query = (array) $this->request->getGet();
        unset($query['tab']);

        return redirect()->to(site_url($page) . '?' . http_build_query(['tab' => $tab] + $query))->setStatusCode(301);
    }

    /**
     * Where an action of a tab sends the browser back: the tab, with the filters of the page it was sent from
     * (only the query of our own page is kept, never the address), plus what the action adds (a term).
     *
     * @param array<string, int|string> $add
     */
    public static function back(string $page, string $tab, array $add = []): string
    {
        $query    = [];
        $referrer = service('request')->getHeaderLine('Referer');

        if ($referrer !== '' && str_starts_with($referrer, site_url($page) . '?')) {
            parse_str((string) parse_url($referrer, PHP_URL_QUERY), $query);
        }

        unset($query['tab']);

        return site_url($page) . '?' . http_build_query(['tab' => $tab] + $add + $query);
    }

    /** @return array{0: list<array<string, string>>, 1: array<string, string>|null} the tabs this person may open, and the open one */
    private function blocks(User $user, string $page): array
    {
        $permissions = new RolePermissions();

        $blocks = array_values(array_filter(
            PageBlocks::for($user, $page),
            static fn (array $block): bool => $permissions->allows($user, self::PERMISSIONS[$page][$block['key']], $block['role'])
        ));

        $tab    = query_str('tab');
        $active = current(array_filter($blocks, static fn (array $block): bool => $block['key'] === $tab)) ?: ($blocks[0] ?? null);

        return [$blocks, $active];
    }

    /** The dean's (College) or the administrator's (Institution) requests to approve or reject, and the decided ones. */
    private function decide(User $user, string $area): array
    {
        $institution = $area === 'institution' ? (new InstitutionScope())->institutionId() : null;

        if ($area === 'dean' ? (new DeanAccessService())->collegeFor($user) === null : $institution === null) {
            return ['area' => $area, 'noCollege' => $area === 'dean', 'noInstitution' => $area === 'institution'];
        }

        $service = new GradeOverrideRequestService();
        $filters = OverrideApprovalFilters::fromInput($this->request->getGet());
        $data    = ['area' => $area, 'filters' => $filters, 'requests' => [], 'programs' => [], 'requesters' => [], 'pending' => 0, 'loadError' => false];

        try {
            if ($area === 'dean') {
                $requests   = $service->listForDean($user, $filters);
                $programs   = (new DeanCourseSearch())->programs($user);
                $requesters = $service->requestersForDean($user);
                $pending    = $filters->view === 'pending' && ! $filters->isFiltered() ? count($requests) : $service->pendingCountForDean($user);
            } else {
                $requests   = $service->listForInstitution($user, $filters);
                $programs   = $this->programsOf($institution);
                $requesters = $service->requestersForInstitution($user);
                $pending    = $filters->view === 'pending' && ! $filters->isFiltered() ? count($requests) : count($service->listForInstitution($user, new OverrideApprovalFilters()));
            }

            // What a decision is judged by: how the student's grade is made up, for what still waits.
            if ($filters->view === 'pending') {
                foreach ($requests as &$row) {
                    $row['breakdown'] = $service->breakdown((int) $row['offering_id'], (int) $row['student_id']);
                }
                unset($row);
            }

            $data = ['requests' => self::flagged($requests), 'programs' => $programs, 'requesters' => $requesters, 'pending' => $pending] + $data;
        } catch (\Throwable $e) {
            log_message('error', ucfirst($area) . ' approvals failed to load: ' . $e->getMessage());
            $data['loadError'] = true;
        }

        return $data;
    }

    /** The chairperson's requests to endorse or send back, or every request of their departments. */
    private function endorse(User $user): array
    {
        $view = $this->request->getGet('view') === 'all' ? 'all' : 'pending';

        try {
            $requests = (new GradeOverrideRequestService())->listForChair($user, $view);
        } catch (\Throwable $e) {
            log_message('error', 'Chairperson override requests failed to load: ' . $e->getMessage());

            return ['view' => $view, 'requests' => [], 'loadError' => true];
        }

        // Who an endorsement goes on to: the college's dean, or the administrator where there is none (the banner says which).
        $deans = [];

        foreach ($requests as &$row) {
            $college           = (int) $row['college_id'];
            $deans[$college] ??= GradeAuthority::deanFor($college, 'grades.approve');
            $row['next_step']  = OverrideRequestChain::afterChair($deans[$college]);
        }
        unset($row);

        return ['view' => $view, 'requests' => self::flagged($requests), 'loadError' => false];
    }

    /** The dean's college (College) or the administrator's colleges with no dean (Institution), for a term. */
    private function board(User $user, string $area): array
    {
        if ($area === 'dean' && (new DeanAccessService())->collegeFor($user) === null) {
            return ['area' => $area, 'noCollege' => true];
        }

        $service = new GradeSignoffService();
        $term    = $this->request->getGet('term');
        $termId  = is_string($term) && ctype_digit($term) ? (int) $term : null;

        try {
            $board = $area === 'dean'
                ? $service->board($user, $termId)
                : $service->boardFor($service->adminProgramIds($user), $termId, 'institution', (int) $user->id);
        } catch (\Throwable $e) {
            log_message('error', ucfirst($area) . ' sign-off failed to load: ' . $e->getMessage());

            return ['area' => $area, 'board' => ['terms' => [], 'term' => null, 'programs' => []], 'loadError' => true];
        }

        return ['area' => $area, 'board' => $board, 'loadError' => false];
    }

    /**
     * The live "Instructor is this student's parent" note (D35): a parent link to an instructor of the section now,
     * on a request that did not store the flag when it was raised.
     *
     * @param list<array<string, mixed>> $rows
     *
     * @return list<array<string, mixed>>
     */
    private static function flagged(array $rows): array
    {
        foreach ($rows as &$row) {
            $row['child_now'] = empty($row['requester_is_parent'])
                && InstructorChild::instructorParentsOf((int) $row['offering_id'], (int) $row['student_id']) !== [];
        }
        unset($row);

        return $rows;
    }

    /** @return list<array<string, mixed>> the institution's programs, for the filter */
    private function programsOf(int $institutionId): array
    {
        return db_connect()->table('programs p')
            ->select(['p.id', 'p.name', 'p.department_id'])
            ->join('departments sd', 'sd.id = p.department_id')
            ->join('colleges d', 'd.id = sd.college_id')
            ->where('d.institution_id', $institutionId)
            ->orderBy('p.name', 'ASC')
            ->get()->getResultArray();
    }
}
