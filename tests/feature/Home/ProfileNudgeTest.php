<?php

declare(strict_types=1);

use App\Services\Profiles\ProfileNudge;
use CodeIgniter\Config\Services;
use CodeIgniter\Events\Events;
use CodeIgniter\Shield\Entities\User;
use Tests\Support\CourseFactory;
use Tests\Support\DeanFactory;
use Tests\Support\PeopleFactory;
use Tests\Support\RouteTestCase;

/**
 * The red dot on the avatar and on "My profile" (D15, D24): someone teaching a section this term with no
 * consultation hours or no office. Dismissing the profile checklist or filling both clears it; never while
 * viewing as someone, in a read-only institution, or for the system administrator.
 *
 * @internal
 */
final class ProfileNudgeTest extends RouteTestCase
{
    private int $institution;
    private int $program;
    private int $term;

    protected function setUp(): void
    {
        parent::setUp();

        Services::resetSingle('settings');
        Services::resetSingle('auditLogger');

        $home              = DeanFactory::college('PN');
        $this->institution = $home['institution'];
        $this->program     = DeanFactory::program(DeanFactory::department($home['college'], 'PN'), 'PN');
        $this->term        = DeanFactory::term($this->institution);
        db_connect()->table('academic_terms')->where('id', $this->term)->update(['status' => 'active']);
    }

    private function teacher(?string $hours = null, ?string $office = null): User
    {
        $teacher = PeopleFactory::person('instructor', 'Tess', 'Teacher', null, $this->institution);
        CourseFactory::assignInstructor(DeanFactory::offering($this->program, $this->term, 'PN' . $teacher->id), $teacher);
        db_connect()->table('user_profiles')->where('user_id', $teacher->id)->update(['consultation_hours' => $hours, 'office_location' => $office]);

        return $teacher;
    }

    public function testATeacherMissingHoursOrOfficeGetsTheDot(): void
    {
        $this->assertTrue(ProfileNudge::needsDot($this->teacher()));
        $this->assertTrue(ProfileNudge::needsDot($this->teacher('Mon 9-11', null)));
        $this->assertTrue(ProfileNudge::needsDot($this->teacher(null, 'Room 204')));
        $this->assertTrue(ProfileNudge::needsDot($this->teacher('  ', 'Room 204')), 'blank is empty');
    }

    public function testFillingBothOrDismissingTheChecklistClearsIt(): void
    {
        $this->assertFalse(ProfileNudge::needsDot($this->teacher('Mon 9-11', 'Room 204')));

        $teacher = $this->teacher();
        db_connect()->table('user_profiles')->where('user_id', $teacher->id)->update(['checklist_dismissed_at' => date('Y-m-d H:i:s')]);
        $this->assertFalse(ProfileNudge::needsDot($teacher));
    }

    public function testOnlyForSomeoneTeachingThisTerm(): void
    {
        $this->assertFalse(ProfileNudge::needsDot(PeopleFactory::person('instructor', 'No', 'Sections', null, $this->institution)));
        $this->assertFalse(ProfileNudge::needsDot(PeopleFactory::person('student', 'Stu', 'Dent', null, $this->institution)));

        // A section in a term that is not the running one does not count.
        $past    = DeanFactory::term($this->institution, 'Old', '2025-01-01');
        $teacher = PeopleFactory::person('instructor', 'Old', 'Hand', null, $this->institution);
        CourseFactory::assignInstructor(DeanFactory::offering($this->program, $past, 'PNOLD'), $teacher);
        $this->assertFalse(ProfileNudge::needsDot($teacher));
    }

    public function testNeverWhileViewingAsInAReadOnlyInstitutionOrForTheSystemAdministrator(): void
    {
        $teacher = $this->teacher();

        session()->set('impersonator_id', 1);
        session()->set('impersonation', ['target_id' => (int) $teacher->id, 'reason' => 'Checking', 'started_at' => time(), 'expires_at' => time() + 600]);
        $this->assertFalse(ProfileNudge::needsDot($teacher));
        session()->remove(['impersonator_id', 'impersonation']);

        db_connect()->table('institutions')->where('id', $this->institution)->update(['status' => 'read_only']);
        $this->assertFalse(ProfileNudge::needsDot($teacher));
        db_connect()->table('institutions')->where('id', $this->institution)->update(['status' => 'active']);

        $admin = PeopleFactory::person('admin', 'Sys', 'Admin');
        $this->assertFalse(ProfileNudge::needsDot($admin));
    }

    public function testItIsCheap(): void
    {
        $teacher = $this->teacher();
        $queries = 0;
        $count   = static function () use (&$queries): void {
            $queries++;
        };

        Events::on('DBQuery', $count);
        ProfileNudge::needsDot($teacher);
        Events::removeListener('DBQuery', $count);

        $this->assertLessThanOrEqual(5, $queries);
    }

    public function testTheHeaderShowsTheDotOnTheAvatarAndOnMyProfile(): void
    {
        $teacher = $this->teacher();
        $this->loggedInAs($teacher);
        $this->withSession();
        $body = (string) $this->step('GET', 'calendar')->response()->getBody();

        $this->assertMatchesRegularExpression('/id="profile-menu-button"[^>]*aria-label="Account menu, profile incomplete"|aria-label="Account menu, profile incomplete"[^>]*id="profile-menu-button"/s', $body);
        $this->assertMatchesRegularExpression('#<button[^>]*id="profile-menu-button"(?:(?!</button>).)*data-profile-dot#s', $body);
        $this->assertMatchesRegularExpression('#href="[^"]*/profile"[^>]*>(?:(?!</a>).)*My profile(?:(?!</a>).)*data-profile-dot#s', $body);

        // Filled in: no dot, the plain label.
        db_connect()->table('user_profiles')->where('user_id', $teacher->id)->update(['consultation_hours' => 'Mon 9-11', 'office_location' => 'Room 204']);
        $body = (string) $this->step('GET', 'calendar')->response()->getBody();
        $this->assertStringNotContainsString('data-profile-dot', $body);
        $this->assertStringNotContainsString('profile incomplete', $body);
    }
}
