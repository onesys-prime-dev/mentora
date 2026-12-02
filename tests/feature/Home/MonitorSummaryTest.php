<?php

declare(strict_types=1);

use App\Services\Dashboard\MonitorSummary;
use CodeIgniter\Config\Services;
use CodeIgniter\Shield\Entities\User;
use Tests\Support\CourseFactory;
use Tests\Support\DeanFactory;
use Tests\Support\PeopleFactory;
use Tests\Support\RouteTestCase;

/**
 * The Monitor summary card (H9): the chairperson's and the dean's home show the Monitor page's four figures for the
 * current term in place of the old snapshot cards, the snapshot's counts in the footer, and a way into Monitor.
 *
 * @internal
 */
final class MonitorSummaryTest extends RouteTestCase
{
    private int $institution;
    private int $college;
    private int $department;
    private int $offering;

    protected function setUp(): void
    {
        parent::setUp();

        Services::resetSingle('settings');

        $home              = DeanFactory::college('MS');
        $this->institution = $home['institution'];
        $this->college     = $home['college'];
        $this->department  = DeanFactory::department($this->college, 'MS');
        $term              = DeanFactory::term($this->institution, 'First', date('Y-m-d', strtotime('-1 month')));
        $this->offering    = DeanFactory::offering(DeanFactory::program($this->department, 'MS'), $term, 'MS101');

        CourseFactory::enroll($this->offering, PeopleFactory::person('student', 'Stu', 'Dent', null, $this->institution));
    }

    private function home(User $user): DOMXPath
    {
        $this->loggedInAs($user);
        $response = $this->call('GET', '/')->response();
        $this->assertSame(200, $response->getStatusCode());

        $doc = new DOMDocument();
        libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="utf-8"?>' . $response->getBody());
        libxml_clear_errors();

        return new DOMXPath($doc);
    }

    private function figure(DOMXPath $x, string $metric): string
    {
        return trim($x->query("//*[@data-monitor-figure='{$metric}']//dd")->item(0)->textContent);
    }

    public function testTheDeanSeesTheCollegeFiguresInPlaceOfTheSnapshot(): void
    {
        $dean = DeanFactory::dean($this->institution, $this->college);
        $x    = $this->home($dean);

        $this->assertSame(1, $x->query('//*[@data-home-section="dean"]//*[@data-monitor-summary]')->length);
        $this->assertSame(0, $x->query('//comment()[normalize-space()="college snapshot (dean)"]')->length, 'the snapshot card is replaced');

        // The same figures the Monitor page works out for this college and term.
        $totals = MonitorSummary::for($dean, 'dean')['totals'];
        $this->assertSame('1', $this->figure($x, 'sections'));
        $this->assertSame((string) $totals['at_risk'], $this->figure($x, 'at_risk'));
        $this->assertSame((string) $totals['inactive'], $this->figure($x, 'inactive'));

        // No weekly snapshots yet: figures without a change line.
        $this->assertSame(0, $x->query('//*[@data-monitor-change]')->length);
        $this->assertStringContainsString('1 department', $x->query('//*[@data-monitor-footer]')->item(0)->textContent);
        $this->assertStringContainsString('1 student', $x->query('//*[@data-monitor-footer]')->item(0)->textContent);
        $this->assertSame(site_url('monitor?tab=college'), $x->query('//*[@data-monitor-summary]//a[@data-card-header]')->item(0)->getAttribute('href'));
    }

    public function testTheChairpersonSeesTheirProgramsFigures(): void
    {
        $chair = DeanFactory::chair($this->department, 'Cara');
        $x     = $this->home($chair);

        $this->assertSame(1, $x->query('//*[@data-home-section="chairperson"]//*[@data-monitor-summary]')->length);
        $this->assertSame(0, $x->query('//comment()[normalize-space()="program snapshot (chairperson)"]')->length);
        $this->assertSame('1', $this->figure($x, 'sections'));
        $this->assertStringContainsString('1 program', $x->query('//*[@data-monitor-footer]')->item(0)->textContent);
        $this->assertSame(site_url('monitor?tab=program'), $x->query('//*[@data-monitor-summary]//a[@data-card-header]')->item(0)->getAttribute('href'));
    }

    public function testAChangeShowsOnceTheWeeklySnapshotsHaveAHistory(): void
    {
        $dean = DeanFactory::dean($this->institution, $this->college);
        $term = (int) db_connect()->table('course_offerings')->select('term_id')->where('id', $this->offering)->get()->getRow('term_id');

        foreach (['-14 days' => 0, '-7 days' => 3] as $when => $sections) {
            db_connect()->table('monitor_snapshots')->insert([
                'scope_type' => 'college', 'scope_id' => $this->college, 'term_id' => $term,
                'week_start' => date('Y-m-d', strtotime('monday this week ' . $when)),
                'sections' => $sections, 'avg_progress' => null, 'at_risk' => 0, 'inactive' => 0,
            ]);
        }

        $x = $this->home($dean);

        $this->assertSame('Down 2 vs last week', trim($x->query("//*[@data-monitor-figure='sections']//*[@data-monitor-change]")->item(0)->textContent));
    }

    public function testMonitorSwitchedOffForTheRoleShowsNoFigures(): void
    {
        // Review I-3: the card follows the permission the Monitor page asks (college.monitor / program.monitor).
        foreach (['dean' => 'college.monitor', 'chairperson' => 'program.monitor'] as $role => $permission) {
            db_connect()->table('role_permissions')->insert(['institution_id' => $this->institution, 'role' => $role, 'permission' => $permission, 'granted' => 0]);
        }
        \App\Services\Admin\PermissionMatrix::flush();

        foreach ([DeanFactory::dean($this->institution, $this->college), DeanFactory::chair($this->department, 'Cara')] as $person) {
            $x = $this->home($person);

            $this->assertSame(0, $x->query('//*[@data-monitor-figure]')->length);
            $this->assertSame(0, $x->query('//*[@data-monitor-summary]//a')->length);
            $this->assertSame(1, $x->query('//*[@data-monitor-summary][contains(., "Monitor is turned off")]')->length);
        }
    }

    public function testADeanWithNoCollegeStillGetsTheNotice(): void
    {
        $dean = PeopleFactory::person('dean', 'No', 'College', null, $this->institution);

        $x = $this->home($dean);

        $this->assertSame(0, $x->query('//*[@data-monitor-summary]')->length);
        $this->assertSame(1, $x->query('//*[@data-home-blocked][contains(., "You are not assigned to a college yet")]')->length);
    }
}
