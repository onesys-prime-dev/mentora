<?php

declare(strict_types=1);

use CodeIgniter\Config\Services;
use CodeIgniter\Shield\Entities\User;
use Tests\Support\CourseFactory;
use Tests\Support\DeanFactory;
use Tests\Support\PeopleFactory;
use Tests\Support\RouteTestCase;

/**
 * The admin's role-conflicts report: lists existing enrolled-and-teaching and enrolled-in-what-you-oversee
 * pairs, is reachable from the reports page, shows nothing of another institution, and is closed to other roles.
 *
 * @internal
 */
final class RoleConflictsReportTest extends RouteTestCase
{
    private int $institution;

    private int $section;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Services::resetSingle('settings');
        Services::resetSingle('auditLogger');

        $c                 = DeanFactory::college('RR');
        $this->institution = $c['institution'];
        $department        = DeanFactory::department($c['college'], 'RR');
        $term              = DeanFactory::term($this->institution, 'Now', date('Y-m-d', strtotime('-10 days')));
        $this->section     = DeanFactory::offering(DeanFactory::program($department, 'RR'), $term, 'RR101');
        $this->admin       = PeopleFactory::person('institutional_admin', 'Ada', 'Admin', 'ada@rr.example', $this->institution);

        $both = PeopleFactory::person('student', 'Both', 'Roles', 'both@rr.example', $this->institution);
        CourseFactory::assignInstructor($this->section, $both);
        CourseFactory::enroll($this->section, $both);
        CourseFactory::enroll($this->section, DeanFactory::chair($department, 'Cho'));

        $other = DeanFactory::college('RO');
        $oDep  = DeanFactory::department($other['college'], 'RO');
        $oSec  = DeanFactory::offering(DeanFactory::program($oDep, 'RO'), DeanFactory::term($other['institution'], 'Now', date('Y-m-d', strtotime('-10 days'))), 'RO101');
        $stray = PeopleFactory::person('student', 'Stray', 'Pair', null, $other['institution']);
        CourseFactory::assignInstructor($oSec, $stray);
        CourseFactory::enroll($oSec, $stray);

        $this->signIn($this->admin);
    }

    private function signIn(User $user): void
    {
        auth()->logout();
        Services::resetSingle('auth');
        $this->withSession([]);
        $this->loggedInAs($user);
        $this->withSession();
    }

    public function testItListsTheExistingPairsOfThisInstitutionOnly(): void
    {
        $body = $this->step('GET', 'institution/reports/role-conflicts')->response()->getBody();

        $this->assertStringContainsString('Both Roles', $body);
        $this->assertStringContainsString('Enrolled in and teaching this section', $body);
        $this->assertStringContainsString('Cho Chair', $body);
        $this->assertStringContainsString('Enrolled in a section of the department they chair', $body);
        $this->assertStringContainsString('RR101', $body);
        $this->assertStringNotContainsString('Stray Pair', $body);
    }

    public function testNothingIsChangedByLookingAtIt(): void
    {
        $before = db_connect()->table('enrollments')->countAllResults();
        $this->step('GET', 'institution/reports/role-conflicts');

        $this->assertSame($before, db_connect()->table('enrollments')->countAllResults());
        $this->assertSame(1, db_connect()->table('instructor_assignments')->where('offering_id', $this->section)->countAllResults());
    }

    public function testTheReportsPageLinksToIt(): void
    {
        $body = $this->step('GET', 'institution/reports')->response()->getBody();

        $this->assertStringContainsString('institution/reports/role-conflicts', $body);
    }

    public function testNoOtherRoleCanUseIt(): void
    {
        foreach (['student', 'instructor', 'chairperson'] as $role) {
            $this->signIn(PeopleFactory::person($role, 'Some', 'One', "{$role}@rr.example", $this->institution));

            $this->assertSame(302, $this->step('GET', 'institution/reports/role-conflicts')->response()->getStatusCode(), $role);
        }
    }
}
