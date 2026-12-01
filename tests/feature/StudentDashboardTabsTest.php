<?php

declare(strict_types=1);

use CodeIgniter\Shield\Entities\User;
use Tests\Support\CourseFactory;
use Tests\Support\DeanFactory;
use Tests\Support\GradeFactory;
use Tests\Support\RouteTestCase;

/**
 * The student's part of the one home (D22). Below lg the home is split into phone tabs "Needs you" + "Student"
 * (components/phone-tabs); every student widget sits in the Student panel. Multi-role tabs are in HomeTest.
 *
 * @internal
 */
final class StudentDashboardTabsTest extends RouteTestCase
{
    /** Each student widget, found by what it always prints (card headings are the text-xl spans). */
    private const HEADING = '//main//span[contains(concat(" ",@class," ")," text-xl ")][normalize-space()="%s"]';

    private const WIDGETS = [
        'key-metrics'    => '//main//span[normalize-space()="Courses Enrolled"]',
        'reminders'      => 'Reminders',
        'profile-card'   => '//main//*[@data-home-profile]',
        'my-courses'     => 'My Courses',
        'announcements'  => 'Announcements',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        // A real install always has the system-default grading scheme; reading grades copies it per course.
        GradeFactory::systemDefault();
    }

    private function xpath(string $html): DOMXPath
    {
        $doc = new DOMDocument();
        libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="utf-8"?>' . $html);

        return new DOMXPath($doc);
    }

    private function dashboard(User $as, string $path = '/'): DOMXPath
    {
        $this->loggedInAs($as);

        $result = $this->get($path);
        $result->assertStatus(200);

        return $this->xpath($result->response()->getBody());
    }

    private function quiz(int $offering, User $by, string $title, string $due): void
    {
        $id = CourseFactory::assessment($offering, $by, CourseFactory::module($offering));

        db_connect()->table('assessments')->where('id', $id)->update([
            'title' => $title, 'status' => 'Published',
            'available_from' => date('Y-m-d H:i:s', strtotime('-30 days')),
            'due_date' => date('Y-m-d H:i:s', strtotime($due)),
        ]);
    }

    /** The tab keys in order, and whether "Needs you" carries a dot. */
    private function assertTabs(DOMXPath $x, bool $needsDot): void
    {
        $tabs = $x->query('//*[@data-phone-tabs]//button[@role="tab"]');
        $this->assertSame(['needs', 'student'], array_map(static fn ($t) => $t->getAttribute('data-phone-tab'), iterator_to_array($tabs)));
        $this->assertSame(['Needs you', 'Student'], array_map(static fn ($t) => trim(explode('(', $t->textContent)[0]), iterator_to_array($tabs)));
        $this->assertSame('true', $tabs->item(0)->getAttribute('aria-selected'));

        $this->assertSame($needsDot ? 1 : 0, $x->query('//button[@data-phone-tab="needs"]//*[@data-phone-tab-dot]')->length);
        $this->assertSame(0, $x->query('//button[@data-phone-tab="student"]//*[@data-phone-tab-dot]')->length);
    }

    private function assertEveryWidgetInItsPanel(DOMXPath $x): void
    {
        foreach (self::WIDGETS as $slug => $marker) {
            $marker = str_starts_with($marker, '/') ? $marker : sprintf(self::HEADING, $marker);
            $this->assertSame(1, $x->query('//*[@data-phone-panel="student"]' . substr($marker, strlen('//main')))->length, "{$slug} sits in the Student panel");
            $this->assertSame(1, $x->query($marker)->length, "{$slug} is printed once");
        }

        // Only "Needs you" starts active (app.css hides the rest below lg).
        $this->assertSame(1, $x->query('//*[@data-phone-panel="needs"][@data-phone-active]')->length);
        $this->assertSame(0, $x->query('//*[@data-phone-panel][not(@data-phone-panel="needs")][@data-phone-active]')->length);
    }

    public function testTheStudentsHomeIsNeedsYouAndTheStudentTab(): void
    {
        $student = CourseFactory::user('student');
        $teacher = CourseFactory::user('instructor');
        $offering = CourseFactory::offering();
        CourseFactory::enroll($offering, $student);
        CourseFactory::assignInstructor($offering, $teacher);
        $this->quiz($offering, $teacher, 'Missed', '-2 days');
        $this->quiz($offering, $teacher, 'Soon', '+1 day');

        $x = $this->dashboard($student);

        $this->assertTabs($x, needsDot: true);
        $this->assertEveryWidgetInItsPanel($x);
        // H2: overdue work not handed in waits in Needs you (the Pending tasks card is gone).
        $this->assertSame(1, $x->query('//*[@data-phone-panel="needs"]//*[@data-needs-item][contains(.,"Missed")][contains(.,"Overdue")]')->length);
        $this->assertSame(1, $x->query('//*[@data-phone-panel="needs"]//*[@data-needs-item][contains(.,"Soon")]')->length, 'a deadline this week waits in Needs you');
    }

    public function testAStudentWithNoTasksCoursesOrTermStillGetsTheTabsAndEachEmptyState(): void
    {
        $x = $this->dashboard(CourseFactory::user('student'));

        $this->assertTabs($x, needsDot: false);
        $this->assertEveryWidgetInItsPanel($x);

        $copy = [
            'needs'   => ["You're all caught up"],
            'student' => ["You're all caught up", 'All caught up', 'No courses yet', 'No announcements'],
        ];

        foreach ($copy as $tab => $lines) {
            foreach ($lines as $line) {
                $this->assertSame(1, $x->query('//*[@data-phone-panel="' . $tab . '"]//span[normalize-space()="' . $line . '"]')->length, "\"{$line}\" in {$tab}");
            }
        }

        // No dean posts: the college strip prints nothing and takes no room.
        $this->assertSame(0, $x->query('//*[@data-college-strip]')->length);
    }

    public function testTheChairpersonsHomeHasItsOwnTabWithTheCollegeStripInIt(): void
    {
        // The chairperson must not inherit the student's tab; its own is in ChairpersonDashboardTabsTest.
        $home  = DeanFactory::college('A');
        $dean  = DeanFactory::dean($home['institution'], $home['college']);
        $chair = DeanFactory::chair(DeanFactory::department($home['college'], 'A'), 'Maria');

        $this->loggedInAs($dean);
        $this->withHeaders(['Accept' => 'application/json'])
            ->call('post', 'dean/announcements', ['scope' => 'college', 'audience' => 'everyone', 'title' => 'Enrolment week', 'message' => 'Please see the registrar.'])
            ->assertStatus(200);

        $x = $this->dashboard($chair);

        $this->assertSame(1, $x->query('//*[@data-college-strip]')->length, 'the dean post reaches the chairperson');
        $this->assertSame(0, $x->query('//*[@data-phone-tab="student"]')->length);
        $this->assertSame(1, $x->query('//*[@data-phone-panel="chairperson"]//*[@data-college-strip]')->length);
    }

    public function testAnnouncementsCapAtFiveBelowLgWithViewAllToTheAnnouncementsPage(): void
    {
        $student = CourseFactory::user('student');
        $this->loggedInAs($student);

        $rows = array_map(static fn ($i) => ['id' => $i, 'offering_id' => 1, 'slug' => 'c', 'code' => 'IT1 - A', 'title' => "A{$i}", 'author' => 'X', 'posted' => 'now'], range(1, 6));
        $x = $this->xpath(view('pages/dashboard/partials/announcements', ['user' => $student, 'data' => ['announcements' => $rows]], ['saveData' => false]));

        $hidden = array_map(static fn ($el) => str_contains(' ' . $el->getAttribute('class') . ' ', ' max-lg:hidden '), iterator_to_array($x->query('//*[@data-announcement-row]')));
        $this->assertSame([false, false, false, false, false, true], $hidden);

        $all = $x->query('//a[@data-view-all]');
        $this->assertSame(1, $all->length);
        $this->assertSame(site_url('announcements'), $all->item(0)->getAttribute('href'));
        $this->assertStringContainsString('lg:hidden', $all->item(0)->getAttribute('class'));
    }

    public function testAnAuthorWithABlankProfileIsBylinedAsInstructor(): void
    {
        $offering = CourseFactory::offering();
        $student  = CourseFactory::user('student');
        $author   = CourseFactory::user('instructor');
        db_connect()->table('user_profiles')->insert(['user_id' => $author->id, 'first_name' => '', 'last_name' => '']);
        CourseFactory::enroll($offering, $student);
        CourseFactory::members($offering, [$student, $author]);
        db_connect()->table('announcements')->insert(['offering_id' => $offering, 'author_id' => $author->id, 'subject' => 'Blank', 'message' => '{}', 'created_at' => date('Y-m-d H:i:s')]);

        $rows = $this->dashboard($student)->query('//a[@data-announcement-row]');

        $this->assertSame(1, $rows->length);
        $this->assertStringContainsString('Instructor', $rows->item(0)->textContent, 'never an empty byline');
    }

    public function testAnAnnouncementBylineShowsTheAuthorsGatedNameAndAPlainAvatar(): void
    {
        $offering = CourseFactory::offering();
        $student  = CourseFactory::user('student');
        $seen     = CourseFactory::user('instructor');
        $hidden   = CourseFactory::user('instructor');
        db_connect()->table('user_profiles')->insert(['user_id' => $seen->id, 'first_name' => 'Juan', 'last_name' => 'Dela Cruz', 'preferred_first_name' => 'Jun']);
        db_connect()->table('user_profiles')->insert(['user_id' => $hidden->id, 'first_name' => 'Hal', 'last_name' => 'Hidden', 'preferred_first_name' => 'Zedekiah']);
        CourseFactory::enroll($offering, $student);
        CourseFactory::members($offering, [$student, $seen]);
        // Not in the institution: the student may not see this author's profile.
        CourseFactory::members($offering, [$hidden], false);
        foreach ([$seen, $hidden] as $i => $author) {
            db_connect()->table('announcements')->insert(['offering_id' => $offering, 'author_id' => $author->id, 'subject' => 'Post ' . $i, 'message' => '{}', 'created_at' => date('Y-m-d H:i:s', time() - 60 * $i)]);
        }

        $x = $this->dashboard($student);

        $rows = $x->query('//a[@data-announcement-row]');
        $this->assertSame(2, $rows->length);
        $this->assertStringContainsString('Jun Dela Cruz', $rows->item(0)->textContent);
        $this->assertStringContainsString('Hal Hidden', $rows->item(1)->textContent);
        $this->assertSame(2, $x->query('//a[@data-announcement-row]//span[@data-avatar][@aria-hidden="true"]')->length, 'a plain picture inside the link');
        $this->assertSame(0, $x->query('//a[@data-announcement-row]//button')->length);
        $this->assertSame(0, $x->query('//a[@data-announcement-row]//*[contains(., "Zedekiah")]')->length);
    }
}
