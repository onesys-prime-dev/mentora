<?php

declare(strict_types=1);

use CodeIgniter\Config\Services;
use CodeIgniter\Shield\Entities\User;
use Tests\Support\CourseFactory;
use Tests\Support\DeanFactory;
use Tests\Support\PeopleFactory;
use Tests\Support\RouteTestCase;

/**
 * Phase 10: a home card's header is a link to the card's page (the whole bar; the title is the link and stretches
 * over it), and a header never holds a second link to the same place. Cards with no page keep a plain header.
 *
 * @internal
 */
final class CardHeaderTest extends RouteTestCase
{
    private int $institution;
    private int $college;
    private int $department;
    private int $offering;

    protected function setUp(): void
    {
        parent::setUp();

        Services::resetSingle('settings');

        $home              = DeanFactory::college('CH');
        $this->institution = $home['institution'];
        $this->college     = $home['college'];
        $this->department  = DeanFactory::department($this->college, 'CH');
        $term              = DeanFactory::term($this->institution, 'First', date('Y-m-d', strtotime('-1 month')));
        $this->offering    = DeanFactory::offering(DeanFactory::program($this->department, 'CH'), $term, 'CH101');
    }

    private function home(User $user, string $query = ''): DOMXPath
    {
        $this->loggedInAs($user);
        $response = $this->call('GET', '/' . $query)->response();
        $this->assertSame(200, $response->getStatusCode());

        $doc = new DOMDocument();
        libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="utf-8"?>' . $response->getBody());
        libxml_clear_errors();

        return new DOMXPath($doc);
    }

    /** @return array<string, string> card title => its header link's href */
    private function headers(DOMXPath $x): array
    {
        $out = [];

        foreach ($x->query('//a[@data-card-header]') as $link) {
            $out[trim(preg_replace('/\s+/', ' ', $link->textContent))] = $link->getAttribute('href');
        }

        return $out;
    }

    private function assertNoSecondLinkInAHeader(DOMXPath $x): void
    {
        foreach ($x->query('//a[@data-card-header]') as $link) {
            $bar  = $link->parentNode->nodeName === 'h2' ? $link->parentNode->parentNode : $link->parentNode;
            $same = $x->query('.//a[@href="' . $link->getAttribute('href') . '"]', $bar)->length;
            $this->assertSame(1, $same, 'one link to ' . $link->getAttribute('href') . ' in its header');
        }
    }

    public function testStudentCardsLinkToTheirPages(): void
    {
        $student = PeopleFactory::person('student', 'Stu', 'Dent', null, $this->institution);
        CourseFactory::enroll($this->offering, $student);
        $x = $this->home($student);

        $headers = $this->headers($x);
        $this->assertSame(site_url('needs-you'), $headers['Needs you'] ?? null);
        $this->assertStringContainsString('courses', $headers['My Courses'] ?? '');
        $this->assertSame(site_url('announcements'), $headers['Announcements'] ?? null);
        $this->assertSame(site_url('calendar'), $headers['Reminders'] ?? null);
        $this->assertNoSecondLinkInAHeader($x);
        // The reminder button still works above the stretched link.
        $this->assertSame(1, $x->query('//*[contains(@class, "card-head")]//button[@aria-label="Add a reminder"][contains(@class, "z-10")]')->length);
    }

    public function testInstructorCardsLinkToTheirPages(): void
    {
        $teacher = PeopleFactory::person('instructor', 'Tea', 'Cher', null, $this->institution);
        CourseFactory::assignInstructor($this->offering, $teacher);
        $headers = $this->headers($this->home($teacher));

        $this->assertStringContainsString('courses', $headers['My Sections'] ?? '');
        $this->assertSame(site_url('announcements'), $headers['Announcements'] ?? null);
    }

    public function testChairpersonAndDeanCardsLinkToTheirPages(): void
    {
        $x       = $this->home(DeanFactory::chair($this->department, 'Cara'));
        $headers = $this->headers($x);
        $this->assertSame(site_url('monitor?tab=program'), $headers['Monitor'] ?? null);
        $this->assertStringContainsString('teaching-load', $headers['Instructor workload'] ?? '');
        $this->assertSame(site_url('announcements'), $headers['Announcements'] ?? null);
        $this->assertNoSecondLinkInAHeader($x);

        $x       = $this->home(DeanFactory::dean($this->institution, $this->college));
        $headers = $this->headers($x);
        $this->assertSame(site_url('monitor?tab=college'), $headers['Monitor'] ?? null);
        $this->assertSame(site_url('dean/chairperson-review'), $headers['Chairperson activity'] ?? null);
        $this->assertSame(site_url('announcements') . '?level=posted', $headers['College announcements'] ?? null);
        $this->assertNoSecondLinkInAHeader($x);
    }

    public function testInEditModeAHeaderIsNotReachable(): void
    {
        $student = PeopleFactory::person('student', 'Stu', 'Dent', null, $this->institution);
        $x       = $this->home($student, '?edit=1');

        // The cards being arranged are inert (edit-cell.php), so their header links can't be reached or clicked;
        // Needs you is not arranged ("Needs you stays first") and stays a link.
        $this->assertGreaterThan(0, $x->query('//*[@data-layout-key]//a[@data-card-header]')->length);
        $this->assertSame(0, $x->query('//*[@data-layout-key]//a[@data-card-header][not(ancestor::*[@inert])]')->length);
    }
}
