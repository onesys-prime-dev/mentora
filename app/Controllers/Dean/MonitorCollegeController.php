<?php

declare(strict_types=1);

namespace App\Controllers\Dean;

use App\Controllers\BaseController;
use App\Services\Courses\DeanAccessService;
use App\Services\Courses\MonitorCollegeFilters;
use App\Services\Courses\MonitorCollegeService;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Monitor College's data endpoints. The page itself moved to the one Monitor page (D29,
 * Monitor\MonitorController); these JSON sections stay, read by the same service and filters.
 */
class MonitorCollegeController extends BaseController
{
    /**
     * The page's numbers as JSON, one section per call: totals, groups (the comparison rows),
     * grade-distribution, instructor-activity, at-risk. The same filters and the same service as
     * the page, so the two can never disagree; the dean's college is the only scope.
     */
    public function data(string $section): ResponseInterface
    {
        $user    = auth()->user();
        $service = new MonitorCollegeService();

        if ((new DeanAccessService())->collegeFor($user) === null) {
            return $this->response->setStatusCode(403)->setJSON(['error' => 'No college is assigned to you.']);
        }

        if (! in_array($section, ['totals', 'groups', 'grade-distribution', 'instructor-activity', 'at-risk'], true)) {
            throw PageNotFoundException::forPageNotFound();
        }

        $filters = MonitorCollegeFilters::fromInput($this->request->getGet());

        try {
            if ($section === 'instructor-activity') {
                return $this->response->setJSON($service->instructorActivity($user, $filters));
            }

            $overview = $service->overview($user, $filters);
        } catch (\Throwable $e) {
            log_message('error', 'Monitor College data failed to load: ' . $e->getMessage());

            return $this->response->setStatusCode(500)->setJSON(['error' => 'Could not load this data right now.']);
        }

        return $this->response->setJSON(match ($section) {
            'totals'             => $overview['totals'],
            'groups'             => $overview['groups'],
            'grade-distribution' => $overview['gradeDistribution'],
            default              => $overview['atRisk'],
        });
    }
}
