<?php

declare(strict_types=1);

use App\Services\Courses\MonitorProgramFilters;
use CodeIgniter\Config\Services;
use CodeIgniter\Shield\Entities\User;
use Tests\Support\DeanFactory;
use Tests\Support\PeopleFactory;
use Tests\Support\RouteTestCase;

/**
 * The reports screens in the shared design language (Phase 5, Task 5.3): the institution's reports (overview,
 * courses, students at risk, role conflicts, one course) and the dean's print page. Each has one <h1>, says when
 * there is nothing, shows the error state when its data cannot be loaded, and its view carries no raw hex
 * colour classes. The print page stands alone (no app layout) and keeps its print stylesheet.
 *
 * @internal
 */
final class ReportsPageTest extends RouteTestCase
{
    private const VIEWS = ['institution/reports', 'institution/report-offering', 'institution/report-role-conflicts', 'dean/report-print'];

    private int $institution;
    private int $program;
    private int $term;
    private User $admin;
    private User $dean;

    protected function setUp(): void
    {
        parent::setUp();

        Services::resetSingle('settings');
        Services::resetSingle('auditLogger');

        $home              = DeanFactory::college('RP');
        $this->institution = $home['institution'];
        $this->program     = DeanFactory::program(DeanFactory::department($home['college'], 'RP'), 'RP');
        $this->term        = DeanFactory::term($this->institution);
        $this->admin       = PeopleFactory::person('institutional_admin', 'Ada', 'Admin', null, $this->institution);
        $this->dean        = DeanFactory::dean($this->institution, $home['college']);
    }

    private function body(User $user, string $uri): string
    {
        if (auth()->loggedIn()) {
            auth()->logout();
            Services::resetSingle('auth');
            $this->withSession([]);
        }

        $this->loggedInAs($user);
        $this->withSession();

        $response = $this->step('GET', $uri)->response();
        $this->assertSame(200, $response->getStatusCode(), $uri);

        return html_entity_decode((string) $response->getBody());
    }

    /** A view rendered on its own, as the controller renders it when loading fails. */
    private function render(string $view, array $data): string
    {
        $level = ob_get_level();
        $html  = view($view, $data + ['title' => 'Reports', 'page' => 'institution-reports', 'pageTitle' => 'Reports', 'user' => $this->admin, 'loadError' => true]);

        while (ob_get_level() > $level) {
            ob_end_clean();
        }

        return $html;
    }

    public function testNoReportViewCarriesRawHexColourClasses(): void
    {
        foreach (self::VIEWS as $view) {
            $this->assertDoesNotMatchRegularExpression('/(?:text|bg|border)-\[#/', file_get_contents(APPPATH . 'Views/pages/' . $view . '.php'), $view);
        }
    }

    public function testEachInstitutionReportHasOneHeading(): void
    {
        $offering = DeanFactory::offering($this->program, $this->term, 'RP101', 'A', 'active', 'Report Course');

        foreach (['institution/reports' => 'Reports', 'institution/reports/courses' => 'Reports', 'institution/reports/at-risk' => 'Reports', 'institution/reports/role-conflicts' => 'Role conflicts', 'institution/reports/offerings/' . $offering => 'RP101 A'] as $uri => $title) {
            $body = $this->body($this->admin, $uri);

            $this->assertSame(1, substr_count($body, '<h1'), $uri);
            $this->assertMatchesRegularExpression('/<h1[^>]*>(?:(?!<\/h1>).)*' . preg_quote($title, '/') . '/s', $body, $uri);
        }
    }

    public function testTheInstitutionReportsSayWhenThereIsNothing(): void
    {
        $this->assertStringContainsString('No courses to report on yet', $this->body($this->admin, 'institution/reports'));
        $this->assertStringContainsString('No role conflicts', $this->body($this->admin, 'institution/reports/role-conflicts'));

        $offering = DeanFactory::offering($this->program, $this->term, 'RP102');
        $body     = $this->body($this->admin, 'institution/reports/offerings/' . $offering);
        $this->assertStringContainsString('Nobody needs attention', $body);
        $this->assertStringContainsString('No instructor is assigned yet.', $body);
    }

    public function testALoadFailureRendersTheErrorStateOnEachInstitutionReport(): void
    {
        $this->loggedInAs($this->admin);
        $filters = MonitorProgramFilters::fromInput([]);
        $pages   = [];

        foreach (['overview', 'courses', 'at-risk'] as $tab) {
            $pages[$tab] = $this->render('pages/institution/reports', ['reportData' => null, 'reportOptions' => null, 'reportFilters' => $filters, 'reportCollege' => null, 'reportProgram' => null, 'reportSort' => 'course_code', 'reportDir' => 'asc', 'reportExports' => [], 'reportTab' => $tab]);
        }

        $pages['role-conflicts'] = $this->render('pages/institution/report-role-conflicts', ['conflicts' => []]);
        $pages['offering']       = $this->render('pages/institution/report-offering', ['offeringReport' => null, 'reportFilters' => $filters]);

        foreach ($pages as $name => $html) {
            $this->assertStringContainsString('role="alert"', $html, $name);
            $this->assertStringContainsString('Try again', $html, $name);
            $this->assertSame(1, substr_count($html, '<h1'), $name);
            $this->assertStringNotContainsString('data-export=', $html, $name . ': nothing to export when nothing loaded');
        }
    }

    public function testThePrintPageStandsAloneWithItsPrintStylesheet(): void
    {
        $body = $this->body($this->dean, 'dean/reports/print');

        $this->assertStringStartsWith('<!doctype html>', ltrim(preg_replace('/<!-- DEBUG-VIEW[^>]*-->/', '', $body)), 'its own document');
        $this->assertStringContainsString('@media print', $body);
        $this->assertSame(1, substr_count($body, '<h1'));
        $this->assertStringContainsString('college report</h1>', $body);
        $this->assertStringNotContainsString('id="app-menu-panel"', $body, 'no app header');
        $this->assertStringNotContainsString('data-page-panel', $body, 'no app panel');
    }

    public function testThePrintPageSaysWhenAPartIsEmpty(): void
    {
        $body = $this->body($this->dean, 'dean/reports/print');

        $this->assertStringContainsString('No courses match these filters.', $body);
        $this->assertStringContainsString('No instructors teach in this term.', $body);
        $this->assertStringContainsString('No sections to sign off.', $body);
    }

    public function testThePrintPageShowsItsErrorStateWithoutTheAppLayout(): void
    {
        $level = ob_get_level();
        $html  = view('pages/dean/report-print', ['report' => null, 'sections' => [], 'loadError' => true]);

        while (ob_get_level() > $level) {
            ob_end_clean();
        }

        $this->assertStringContainsString('role="alert"', $html);
        $this->assertStringContainsString('Try again', $html);
        $this->assertSame(1, substr_count($html, '<h1'));
        $this->assertStringContainsString('@media print', $html);
        $this->assertStringNotContainsString('Print or save as PDF', $html, 'nothing to print');
        $this->assertStringNotContainsString('id="app-menu-panel"', $html);
        $this->assertStringNotContainsString('data-part=', $html);
    }
}
