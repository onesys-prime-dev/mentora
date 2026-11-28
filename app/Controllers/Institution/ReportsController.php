<?php

declare(strict_types=1);

namespace App\Controllers\Institution;

use App\Controllers\BaseController;
use App\Services\Courses\MonitorProgramFilters;
use App\Services\Institutions\InstitutionReports;
use App\Services\Institutions\InstitutionScope;
use App\Services\Institutions\RoleConflicts;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * The institution's reports: the overview and its two sub pages (courses, students
 * at risk), a course opened from them, and the CSV of each report. The routes
 * decide who may (reports.view); scope and the numbers are InstitutionReports
 * (and so Monitor Program).
 */
class ReportsController extends BaseController
{
    private InstitutionReports $reports;

    public function __construct()
    {
        $this->reports = new InstitutionReports();
    }

    /** The overview: the numbers and the grade picture. */
    public function index(): string
    {
        return $this->show('overview');
    }

    /** Every course side by side. */
    public function courses(): string
    {
        return $this->show('courses');
    }

    /** The students who have gone quiet or are falling behind. */
    public function atRisk(): string
    {
        return $this->show('at-risk');
    }

    /** People who are already both sides of a section (D17-D19): listed for the administrator, never changed. */
    public function roleConflicts(): string
    {
        return view('pages/institution/report-role-conflicts', [
            'title'     => 'Role conflicts',
            'page'      => 'institution-reports',
            'pageTitle' => 'Reports',
            'user'      => auth()->user(),
            'conflicts' => (new RoleConflicts())->existingConflicts((new InstitutionScope())->requireInstitutionId()),
        ]);
    }

    private function show(string $tab): string
    {
        $institutionId = (new InstitutionScope())->requireInstitutionId();
        [$filters, $college, $program] = $this->filters();

        $sort = (string) ($this->request->getGet('sort') ?? 'course_code');
        $dir  = (string) ($this->request->getGet('dir') ?? 'asc');

        return view('pages/institution/reports', [
            'title'          => 'Reports',
            'page'           => 'institution-reports',
            'pageTitle'      => 'Reports',
            'user'           => auth()->user(),
            'reportData'     => $this->reports->report($institutionId, $filters, $college, $program, $sort, $dir),
            'reportOptions'  => $this->reports->options($institutionId),
            'reportFilters'  => $filters,
            'reportCollege' => $college,
            'reportProgram'  => $program,
            'reportSort'     => $sort,
            'reportDir'      => $dir === 'desc' ? 'desc' : 'asc',
            'reportExports'  => InstitutionReports::EXPORTS,
            'reportTab'      => $tab,
        ]);
    }

    public function offering(int $id): string
    {
        $institutionId = (new InstitutionScope())->requireInstitutionId();
        [$filters] = $this->filters();

        $detail = $this->reports->offering($institutionId, $id, $filters);

        return view('pages/institution/report-offering', [
            'title'         => 'Course report',
            'page'          => 'institution-reports',
            'pageTitle'     => 'Reports',
            'user'          => auth()->user(),
            'offeringReport' => $detail,
            'reportFilters' => $filters,
        ]);
    }

    public function export(string $kind): ResponseInterface
    {
        if (! InstitutionReports::isExport($kind)) {
            throw PageNotFoundException::forPageNotFound();
        }

        $institutionId = (new InstitutionScope())->requireInstitutionId();
        [$filters, $college, $program] = $this->filters();

        $report = $this->reports->report($institutionId, $filters, $college, $program);
        $export = $this->reports->csv($kind, $report, $filters);

        // Taking data out is itself recorded.
        service('auditLogger')->log('institution.report_exported', auth()->user(), [
            'target_type'    => 'institution',
            'target_id'      => $institutionId,
            'institution_id' => $institutionId,
            'new'            => ['report' => $kind, 'rows' => $export['rows'], 'filters' => $filters->toQuery(['college' => $college, 'program' => $program])],
        ]);

        return $this->response
            ->setHeader('Content-Type', 'text/csv; charset=UTF-8')
            ->setHeader('Content-Disposition', 'attachment; filename="report-' . $kind . '-' . date('Y-m-d') . '.csv"')
            ->setBody("\xEF\xBB\xBF" . $export['csv']);
    }

    /**
     * @return array{0: MonitorProgramFilters, 1: ?int, 2: ?int}
     */
    private function filters(): array
    {
        $get = $this->request->getGet();
        $get = is_array($get) ? $get : [];

        $int = static fn (mixed $v): ?int => is_string($v) && preg_match('/^\d{1,9}$/', $v) === 1 && (int) $v > 0 ? (int) $v : null;

        return [MonitorProgramFilters::fromInput($get), $int($get['college'] ?? null), $int($get['program'] ?? null)];
    }
}
