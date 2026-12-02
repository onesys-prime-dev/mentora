<?php

declare(strict_types=1);

use App\Models\Flags\FeatureFlagOverrideModel;
use App\Services\Admin\PermissionMatrix;
use App\Services\Dashboard\NeedsYou;
use CodeIgniter\Events\Events;
use CodeIgniter\Shield\Entities\User;
use CodeIgniter\Shield\Models\UserModel;
use Tests\Support\AssessmentFactory;
use Tests\Support\CourseFactory;
use Tests\Support\DatabaseTestCase;
use Tests\Support\DeanFactory;
use Tests\Support\PeopleFactory;

/**
 * "Needs you" (D13, D22): what waits on a person across every role they hold, ranked. The fixture is the
 * mockup's persona, in college NY: Mara is its dean, teaches IT312 and is Ana's parent.
 *
 *   tier 1  a follow-up a chair sent Mara as instructor, due in 2 days; an override request on IT312 waiting
 *           for the dean, raised 3 days ago
 *   tier 2  two IT312 assessments due in 1 and 3 days (and one in 10 days, outside the week)
 *   tier 3  2 students at risk in IT312 (seen as dean and as instructor); a "not handed in" alert about Ana
 *
 * @internal
 */
final class NeedsYouTest extends DatabaseTestCase
{
    protected bool $isolateTests = true;

    private int $institution;
    private int $college;
    private int $department;
    private int $program;
    private int $term;
    private int $it312;
    private int $module;
    private User $mara;
    private User $teacher;
    private User $chair;
    private User $ana;

    protected function setUp(): void
    {
        parent::setUp();

        $home              = DeanFactory::college('NY');
        $this->institution = $home['institution'];
        $this->college     = $home['college'];
        $this->department  = DeanFactory::department($this->college, 'NY');
        $this->program     = DeanFactory::program($this->department, 'NY');
        $this->term        = DeanFactory::term($this->institution, 'First', date('Y-m-d', strtotime('-1 month')));
        $this->it312       = DeanFactory::offering($this->program, $this->term, 'IT312');
        $this->teacher     = PeopleFactory::person('instructor', 'Tess', 'Teacher', null, $this->institution);
        $this->chair       = DeanFactory::chair($this->department, 'Cara');
        $this->ana         = PeopleFactory::person('student', 'Ana', 'Reyes', null, $this->institution);

        $this->mara = DeanFactory::dean($this->institution, $this->college, 'Mara');
        $this->mara->addGroup('instructor', 'parent');
        $this->mara = model(UserModel::class)->findById($this->mara->id);

        CourseFactory::assignInstructor($this->it312, $this->mara);
        $this->module = CourseFactory::module($this->it312);
        // A course being taught has a recent edit (the factory leaves updated_at empty, which reads as a quiet course).
        db_connect()->table('course_modules')->where('id', $this->module)->update(['updated_at' => date('Y-m-d H:i:s')]);

        // Two students who have done nothing of what is published: at risk.
        CourseFactory::items(CourseFactory::unit($this->module), [['title' => 'One'], ['title' => 'Two']]);

        foreach ([1, 2] as $n) {
            CourseFactory::enroll($this->it312, PeopleFactory::person('student', 'Stu', 'Dent' . $n, null, $this->institution));
        }

        $this->override($this->teacher, '-3 days');
        $this->followUp($this->chair, 'Please check the midterm', '+2 days', '-1 day');
        $this->assessmentDue('+1 day', 'Midterm');
        $this->assessmentDue('+3 days', 'Lab 4');
        $this->assessmentDue('+10 days', 'Project');

        db_connect()->table('parent_student_links')->insert(['institution_id' => $this->institution, 'parent_user_id' => $this->mara->id, 'student_user_id' => $this->ana->id, 'created_at' => date('Y-m-d H:i:s')]);
        (new FeatureFlagOverrideModel())->insert(['flag_key' => 'parent.portal', 'institution_id' => null, 'enabled' => 1]);
        $this->alert($this->mara, $this->ana, 'Missed quiz heads-up');
    }

    protected function tearDown(): void
    {
        PermissionMatrix::flush();

        parent::tearDown();
    }

    public function testTiersThenDeadlineThenAge(): void
    {
        $list  = NeedsYou::for($this->mara, 50);
        $items = $list['items'];

        $this->assertSame([1, 1, 2, 2, 3, 3, 3], array_column($items, 'tier'));
        $this->assertSame(7, $list['total']);

        // Tier 1: the follow-up has a deadline, so it comes before the undated request.
        $this->assertSame(['instructor', 'dean'], [$items[0]['role'], $items[1]['role']]);
        $this->assertSame('Instructor', $items[0]['label']);
        $this->assertStringContainsString('Please check the midterm', $items[0]['title']);
        $this->assertNotNull($items[0]['due']);
        $this->assertSame('1 grade override to decide', $items[1]['title']);
        $this->assertNull($items[1]['due']);
        $this->assertSame(site_url('approvals?tab=college'), $items[1]['url']);

        // Tier 2: own deadlines in the week, soonest first; the one in 10 days is not there.
        $this->assertStringContainsString('Midterm', $items[2]['title']);
        $this->assertStringContainsString('Lab 4', $items[3]['title']);
        $this->assertStringContainsString('instructor/courses/' . $this->it312 . '/', $items[2]['url']);
        $this->assertStringNotContainsString('Project', implode(' ', array_column($items, 'title')));

        // Tier 3: the child alert (it has an age) before the at-risk counts, labelled with the child's name.
        $this->assertSame('Parent: Ana', $items[4]['label']);
        $this->assertSame('parent', $items[4]['role']);
        $this->assertEqualsCanonicalizing(['dean', 'instructor'], [$items[5]['role'], $items[6]['role']]);
        $this->assertSame('2 students at risk', $items[5]['title']);

        foreach ($items as $item) {
            $this->assertSame(['tier', 'role', 'label', 'title', 'meta', 'url', 'due', 'since', 'tool', 'count'], array_keys($item));
        }
    }

    public function testSortsByTierThenDeadlineNullsLastThenOldestFirst(): void
    {
        $item = static fn (string $id, int $tier, ?string $due, string $since): array => ['title' => $id, 'tier' => $tier, 'due' => $due, 'since' => $since];

        $sorted = NeedsYou::sort([
            $item('t3', 3, '2026-01-01 00:00:00', '2026-01-01 00:00:00'),
            $item('t1-undated-new', 1, null, '2026-11-20 00:00:00'),
            $item('t1-undated-old', 1, null, '2026-11-01 00:00:00'),
            $item('t1-undated-unknown-age', 1, null, ''),
            $item('t1-late', 1, '2026-12-05 00:00:00', '2026-11-01 00:00:00'),
            $item('t1-soon-new', 1, '2026-12-01 00:00:00', '2026-11-25 00:00:00'),
            $item('t1-soon-old', 1, '2026-12-01 00:00:00', '2026-11-02 00:00:00'),
            $item('t2', 2, null, '2026-01-01 00:00:00'),
        ]);

        $this->assertSame(
            ['t1-soon-old', 't1-soon-new', 't1-late', 't1-undated-old', 't1-undated-new', 't1-undated-unknown-age', 't2', 't3'],
            array_column($sorted, 'title')
        );
    }

    public function testCapSevenWithTotal(): void
    {
        foreach (range(1, 6) as $n) {
            $this->assessmentDue("+{$n} hours", 'Quiz ' . $n);
        }

        $list = NeedsYou::for($this->mara);

        $this->assertCount(7, $list['items']);
        $this->assertSame(13, $list['total']);
        $this->assertSame([1, 1, 2, 2, 2, 2, 2], array_column($list['items'], 'tier'));
        $this->assertCount(3, NeedsYou::for($this->mara, 3)['items']);
    }

    public function testBlockedDeanShowsOneNotice(): void
    {
        $alone = PeopleFactory::person('dean', 'Una', 'Assigned', null, $this->institution);

        $list = NeedsYou::for($alone);
        $this->assertSame(1, $list['total']);
        $this->assertSame(3, $list['items'][0]['tier']);
        $this->assertSame('dean', $list['items'][0]['role']);
        $this->assertSame('Dean', $list['items'][0]['label']);
        $this->assertSame('You are not assigned to a college yet', $list['items'][0]['title']);

        // A dean without a college who also teaches does not hold dean (RolesHeld): no dean notice (its home
        // section does not render), and a follow-up once sent to them as dean is not addressed to them as dean.
        $alone->addGroup('instructor');
        $alone = model(UserModel::class)->findById($alone->id);
        CourseFactory::assignInstructor($this->it312, $alone);
        db_connect()->table('follow_ups')->insert([
            'institution_id' => $this->institution, 'sender_id' => $this->chair->id, 'sender_role' => 'chairperson',
            'recipient_id' => $alone->id, 'recipient_role' => 'dean', 'offering_id' => $this->it312,
            'subject_type' => 'course', 'reason' => 'other', 'title' => 'As dean', 'message' => 'Please look.',
            'due_date' => date('Y-m-d', strtotime('+2 days')), 'status' => 'open', 'open_marker' => 1,
            'created_at' => date('Y-m-d H:i:s'), 'updated_at' => date('Y-m-d H:i:s'),
        ]);

        $items = NeedsYou::for($alone, 50)['items'];
        $this->assertNotSame([], $items);
        $this->assertSame([], array_values(array_filter($items, static fn (array $i): bool => $i['role'] === 'dean')));
        $this->assertStringNotContainsString('home-section-dean', implode(' ', array_column($items, 'url')));
    }

    public function testBlockedParentShowsOneNotice(): void
    {
        $parent = PeopleFactory::person('parent', 'Pat', 'Parent', null, $this->institution);

        $list = NeedsYou::for($parent);
        $this->assertSame(1, $list['total']);
        $this->assertSame('You are not linked to a student yet', $list['items'][0]['title']);

        // With the portal off, Mara's child alert gives way to one notice.
        (new FeatureFlagOverrideModel())->where('flag_key', 'parent.portal')->delete();
        (new FeatureFlagOverrideModel())->insert(['flag_key' => 'parent.portal', 'institution_id' => null, 'enabled' => 0]);

        $parentItems = array_values(array_filter(NeedsYou::for($this->mara, 50)['items'], static fn (array $i): bool => $i['role'] === 'parent'));
        $this->assertCount(1, $parentItems);
        $this->assertSame('The parent portal is switched off', $parentItems[0]['title']);
    }

    public function testEmptyAllCaughtUp(): void
    {
        $student = PeopleFactory::person('student', 'Free', 'Time', null, $this->institution);

        $this->assertSame(['items' => [], 'total' => 0], NeedsYou::for($student));
        $this->assertSame([], NeedsYou::counts($student));
        $this->assertSame("You're all caught up", NeedsYou::EMPTY);
    }

    public function testCountsMatchLauncher(): void
    {
        $list   = NeedsYou::for($this->mara, PHP_INT_MAX);
        $counts = NeedsYou::counts($this->mara);

        $fromList = [];

        foreach ($list['items'] as $item) {
            $fromList[$item['tool']] = ($fromList[$item['tool']] ?? 0) + $item['count'];
        }

        $this->assertSame($fromList, $counts);
        $this->assertSame(['follow-ups' => 1, 'approvals' => 1, 'calendar' => 2, 'child-' . $this->ana->id => 1, 'monitor' => 2, 'grades' => 2], $counts);
        $this->assertSame($list['total'], count($list['items']));
    }

    public function testOwnRequestWaitsOnTheRequesterWhoHoldsTheStep(): void
    {
        // Mara raised a change on her own section as instructor; it now waits on her as dean (D32), flagged.
        $this->override($this->mara, '-1 hour');

        $approvals = current(array_filter(NeedsYou::for($this->mara, 50)['items'], static fn (array $i): bool => $i['tool'] === 'approvals'));

        $this->assertSame('2 grade overrides to decide', $approvals['title']);
        $this->assertSame(2, $approvals['count']);
        $this->assertStringContainsString('1 you raised', $approvals['meta']);
    }

    public function testSignoffAgeSkipsAMissingFinalizedAt(): void
    {
        $signoff = static fn (User $u): ?array => current(array_filter(NeedsYou::for($u, 50)['items'], static fn (array $i): bool => $i['tool'] === 'signoff')) ?: null;
        // finalized_at is NOT NULL, so a missing value lands as the zero date (non-strict MySQL); treat both alike.
        $finalize = function (string $code, ?string $at): void {
            $offering = DeanFactory::offering($this->program, $this->term, $code);
            db_connect()->table('grade_finalizations')->insert(['course_offering_id' => $offering, 'finalized_by' => 1, 'finalized_at' => $at ?? '0000-00-00 00:00:00', 'open_marker' => 1]);
        };

        $finalize('IT400', null);
        $item = $signoff($this->mara);
        $this->assertSame(1, $item['count']);
        $this->assertSame('', $item['since']);

        $finalize('IT401', '2026-11-02 08:00:00');
        $this->assertSame('2026-11-02 08:00:00', $signoff($this->mara)['since']);
    }

    public function testStudentDeadlinesLeaveOnceHandedIn(): void
    {
        $student = PeopleFactory::person('student', 'Sam', 'Student', null, $this->institution);
        CourseFactory::enroll($this->it312, $student);

        $done = $this->assessmentDue('+2 days', 'Essay', 'Published');
        $this->assessmentDue('+4 days', 'Reading', 'Published');
        AssessmentFactory::attempt($done, $student, 'Submitted', 0.0, ['submitted_at' => date('Y-m-d H:i:s')]);

        $deadlines = array_values(array_filter(NeedsYou::for($student, 50)['items'], static fn (array $i): bool => $i['tier'] === 2));

        $this->assertSame(['student'], array_unique(array_column($deadlines, 'role')));
        $this->assertCount(1, $deadlines);
        $this->assertStringContainsString('Reading', $deadlines[0]['title']);
        $this->assertStringContainsString('student/courses/' . $this->it312 . '/', $deadlines[0]['url']);
    }

    public function testQueriesStayFixedForFourRoles(): void
    {
        // A fourth role: Mara chairs the department too.
        db_connect()->table('chairperson_assignments')->insert(['department_id' => $this->department, 'chairperson_user_id' => $this->mara->id, 'status' => 'inactive', 'assigned_at' => date('Y-m-d H:i:s')]);
        $this->mara->addGroup('chairperson');
        $this->mara = model(UserModel::class)->findById($this->mara->id);

        // A second running section Mara teaches (the calendar asks per course: measured before, not as growth).
        $second = DeanFactory::offering($this->program, $this->term, 'IT313');
        CourseFactory::assignInstructor($second, $this->mara);

        $cold   = $this->queriesOf(fn () => NeedsYou::for($this->mara)); // also warms the per-request caches (groups, permission matrix, settings)
        $before = $this->queriesOf(fn () => NeedsYou::for($this->mara));

        // More rows of every kind cost no more queries.
        $this->override(PeopleFactory::person('instructor', 'Ivo', 'Two', null, $this->institution), '-2 days');
        $this->followUp($this->teacher, 'Another question', '+5 days', '-2 hours');
        $this->assessmentDue('+2 days', 'Lab 5');
        CourseFactory::enroll($this->it312, PeopleFactory::person('student', 'Stu', 'Dent3', null, $this->institution));
        $this->alert($this->mara, $this->ana, 'Low grade heads-up', 'parent.at_risk');
        // Phase 9: more to grade and more drafts, in both sections.
        $this->handIn($this->assessmentDue('+20 days', 'Essay', 'Published'), '-30 days');
        CourseFactory::module($this->it312, 'draft', 3);
        $this->handIn(CourseFactory::assessment($second, $this->mara, CourseFactory::module($second, 'draft')), '-3 days');

        $after = $this->queriesOf(fn () => NeedsYou::for($this->mara));

        $this->assertSame($before, $after, 'no query per row');
        // shortcut: one course only; growth with the number of courses (CalendarEventService asks per course) is not measured, add a multi-course fixture if deadlines get slow.
        // Phase 9 added a fixed handful per role (grading, drafts, chair and dean oversight): 60 -> 75. Phase 10: the
        // term Monitor opens on, for the chair and the dean (terms + filter): 75 -> 78.
        $this->assertLessThanOrEqual(78, $cold, "four roles stay within a fixed budget (was {$cold})");
    }

    public function testDeanReadsStayBoundedByWhatRunsNow(): void
    {
        NeedsYou::for($this->mara, 50); // warms the per-request caches (groups, permission matrix, settings)
        $before = $this->sqlOf(fn () => NeedsYou::for($this->mara, 50));

        // A college's history: closed terms' sections ('completed') and archived ones, each with a student.
        $past = DeanFactory::term($this->institution, 'Past', date('Y-m-d', strtotime('-2 years')));

        foreach (range(1, 8) as $n) {
            $old = DeanFactory::offering($this->program, $past, 'OLD' . $n, 'A', 'completed');
            CourseFactory::enroll($old, PeopleFactory::person('student', 'Old', 'Timer' . $n, null, $this->institution));
        }

        foreach (range(1, 4) as $n) {
            DeanFactory::offering($this->program, $this->term, 'ARC' . $n, 'A', 'archived');
        }

        $after = $this->sqlOf(fn () => NeedsYou::for($this->mara, 50));

        $this->assertCount(count($before), $after, 'no more queries for a longer history');
        // Ids only: none of the shared offering shape's per-row subqueries (OfferingDetail::inPrograms).
        $this->assertSame([], array_values(array_filter($after, static fn (string $q): bool => str_contains($q, 'first_assignment'))));
        // The past sections' students are not at risk now.
        $this->assertSame('2 students at risk', current($this->riskItems($this->mara, 'dean'))['title']);
    }

    public function testTheLauncherCountsAreCachedForAMinuteButTheHomeListIsNot(): void
    {
        $this->assertSame(1, NeedsYou::cachedCounts($this->mara)['approvals']);

        $this->override($this->teacher, '-1 day');

        // The header's badge may lag (TTL), the list never does.
        $this->assertSame(1, NeedsYou::cachedCounts($this->mara)['approvals']);
        $this->assertSame('2 grade overrides to decide', current(array_filter(NeedsYou::for($this->mara, 50)['items'], static fn (array $i): bool => $i['tool'] === 'approvals'))['title']);
        $this->assertSame(60, NeedsYou::CACHE_TTL);

        // Once the cache is gone (the minute is up) the badge catches up.
        cache()->delete('needs_you_counts_' . $this->mara->id);
        $this->assertSame(2, NeedsYou::cachedCounts($this->mara)['approvals']);
    }

    public function testTheLauncherCountsCacheIsPerPersonAndViewAsBypassesIt(): void
    {
        // Each person has their own entry: Mara's 1 approval is not the teacher's.
        $this->assertSame(1, NeedsYou::cachedCounts($this->mara)['approvals']);
        $this->assertArrayNotHasKey('approvals', NeedsYou::cachedCounts($this->teacher));
        $this->assertNotSame(cache()->get('needs_you_counts_' . $this->mara->id), cache()->get('needs_you_counts_' . $this->teacher->id));

        // Viewing as Mara: always fresh, and Mara's own entry is neither read nor written.
        cache()->save('needs_you_counts_' . $this->mara->id, ['approvals' => 99], NeedsYou::CACHE_TTL);
        session()->set(['impersonator_id' => 1, 'impersonation' => ['target_id' => $this->mara->id, 'expires_at' => time() + 600]]);

        try {
            $this->override($this->teacher, '-1 day');
            $this->assertSame(2, NeedsYou::cachedCounts($this->mara)['approvals'], 'not the cached 99');
            $this->assertSame(['approvals' => 99], cache()->get('needs_you_counts_' . $this->mara->id), 'left as it was');
        } finally {
            session()->remove(['impersonator_id', 'impersonation']);
        }
    }

    public function testDeanAtRiskNeedsCollegeMonitor(): void
    {
        $this->assertNotEmpty($this->riskItems($this->mara, 'dean'));

        $this->revoke('dean', 'college.monitor');

        $this->assertSame([], $this->riskItems($this->mara, 'dean'), 'the Monitor College tab is gone, so is its item');
        $this->assertNotEmpty($this->riskItems($this->mara, 'instructor'), 'the instructor at-risk item stays');
    }

    public function testChairpersonAtRiskNeedsProgramMonitor(): void
    {
        $this->assertNotEmpty($this->riskItems($this->chair, 'chairperson'));

        $this->revoke('chairperson', 'program.monitor');

        $this->assertSame([], $this->riskItems($this->chair, 'chairperson'));
    }

    public function testInstructorAtRiskNeedsCoursesView(): void
    {
        $this->assertNotEmpty($this->riskItems($this->mara, 'instructor'));

        $this->revoke('instructor', 'courses.view');

        $this->assertSame([], $this->riskItems($this->mara, 'instructor'));
    }

    public function testChildAlertsNeedChildrenView(): void
    {
        $this->assertArrayHasKey('child-' . $this->ana->id, NeedsYou::counts($this->mara));

        $this->revoke('parent', 'children.view');

        $this->assertSame([], array_values(array_filter(NeedsYou::for($this->mara, 50)['items'], static fn (array $i): bool => $i['role'] === 'parent')));
    }

    public function testAStudentsOverdueWorkStaysForTwoWeeks(): void
    {
        $student = PeopleFactory::person('student', 'Sam', 'Student', null, $this->institution);
        CourseFactory::enroll($this->it312, $student);

        $this->assessmentDue('-3 days', 'Late lab', 'Published');
        $this->assessmentDue('-20 days', 'Ancient quiz', 'Published');
        $this->assessmentDue('+2 days', 'Reading', 'Published');

        $titles = array_column(array_filter(NeedsYou::for($student, 50)['items'], static fn (array $i): bool => $i['tier'] === 2), 'title');

        // Overdue first (soonest deadline first), then this week; past two weeks it leaves.
        $this->assertSame(['Late lab', 'Reading'], array_values(array_map(static fn (string $t): string => trim(explode('·', $t)[0]), $titles)));
        // An instructor's own deadlines stay forward-looking.
        $this->assertSame([], $this->itemsOf($this->mara, 'instructor', 'Late lab'));
    }

    public function testInstructorGradingIsOneItemPerAssessment(): void
    {
        $essay = $this->assessmentDue('+20 days', 'Essay', 'Published');
        $this->handIn($essay, '-2 days');
        $this->handIn($essay, '-9 days');

        $items = $this->itemsOf($this->mara, 'instructor', 'Essay: ');

        $this->assertCount(1, $items);
        $this->assertSame('Essay: 2 to grade', $items[0]['title']);
        $this->assertSame(1, $items[0]['tier']);
        $this->assertSame('grades', $items[0]['tool']);
        $this->assertSame(2, $items[0]['count']);
        $this->assertStringContainsString('IT312', $items[0]['meta']);
        // The age shows once, as the card's "Waiting 9 days" pill (from since), not again in the meta.
        $this->assertStringNotContainsString('waiting', $items[0]['meta']);
        $this->assertSame(9, (int) floor((time() - strtotime($items[0]['since'])) / 86400));
    }

    public function testGradingCountsWhatTheGradesPageCounts(): void
    {
        // Review I-1: only the latest finished attempt of a student still on the roster waits to be graded.
        $essay   = $this->assessmentDue('+20 days', 'Essay', 'Published');
        $redone  = $this->handIn($essay, '-5 days');
        $this->handIn($essay, '-1 day', $redone, 2, 1);
        $this->handIn($essay, '-3 days', null, 1, 0, 'dropped');

        $this->assertSame([], $this->itemsOf($this->mara, 'instructor', 'Essay: '), 'a graded resubmission and a dropped student leave nothing to grade');

        $this->handIn($essay, '-2 days');
        $this->assertSame('Essay: 1 to grade', $this->itemsOf($this->mara, 'instructor', 'Essay: ')[0]['title']);
    }

    public function testATermNotStartedYetIsNotQuietOrUnpublished(): void
    {
        // Review I-2: next term's sections, built ahead in draft, are neither a drafts heads-up nor quiet courses.
        $next    = DeanFactory::term($this->institution, 'Next', date('Y-m-d', strtotime('+1 month')));
        $ahead   = DeanFactory::offering($this->program, $next, 'IT500');
        CourseFactory::assignInstructor($ahead, $this->mara);
        CourseFactory::module($ahead, 'draft');

        $this->assertSame([], $this->itemsOf($this->mara, 'instructor', 'unpublished'));
        $this->assertSame([], $this->itemsOf($this->chair, 'chairperson', 'quiet course'));
        $this->assertSame([], $this->itemsOf($this->mara, 'dean', 'quiet course'));
    }

    public function testDraftsInARunningCourseAreOneHeadsUp(): void
    {
        $this->assertSame([], $this->itemsOf($this->mara, 'instructor', 'unpublished'));

        $draft = CourseFactory::module($this->it312, 'draft', 2);
        CourseFactory::unit($draft, 'draft');

        $items = $this->itemsOf($this->mara, 'instructor', 'unpublished');

        $this->assertCount(1, $items);
        $this->assertSame('1 item still unpublished', $items[0]['title'], 'a draft module with a draft unit inside is one thing to publish');

        CourseFactory::unit($this->module, 'draft', 2);
        $this->assertSame('2 items still unpublished', $this->itemsOf($this->mara, 'instructor', 'unpublished')[0]['title'], 'a draft unit in a published module counts');
        $this->assertSame(3, $items[0]['tier']);
        $this->assertSame('courses', $items[0]['tool']);
        $this->assertStringContainsString('IT312', $items[0]['meta']);
        $this->assertStringContainsString('instructor/courses/' . $this->it312 . '/', $items[0]['url']);
    }

    public function testChairSeesOverdueGradingAndQuietCourses(): void
    {
        $this->assertSame([], $this->itemsOf($this->chair, 'chairperson', 'overdue for grading'));
        $this->assertSame([], $this->itemsOf($this->chair, 'chairperson', 'quiet course'));

        $this->overdueAndQuiet();

        $overdue = $this->itemsOf($this->chair, 'chairperson', 'overdue for grading');
        $quiet   = $this->itemsOf($this->chair, 'chairperson', 'quiet course');

        $this->assertSame('1 piece of work overdue for grading', $overdue[0]['title']);
        $this->assertSame('1 quiet course', $quiet[0]['title']);
        $this->assertSame([3, 3], [$overdue[0]['tier'], $quiet[0]['tier']]);
        $this->assertSame(['monitor', 'monitor'], [$overdue[0]['tool'], $quiet[0]['tool']]);

        // Each opens Monitor's sections sorted by the figure it counts, most first.
        $monitor = static fn (string $sort): string => site_url('monitor') . '?' . http_build_query(['tab' => 'program', 'compare' => 'course', 'sort' => $sort, 'dir' => 'desc']);
        $this->assertSame($monitor('overdue_grading'), $overdue[0]['url']);
        $this->assertSame($monitor('inactive'), $quiet[0]['url']);
    }

    public function testOversightCountsTheTermMonitorOpensOn(): void
    {
        // Review I-1: last term's section is still 'active' until the term is closed. Monitor opens on the current
        // term, so Needs you counts that term too, or its link lands on a list without the number it promised.
        $this->overdueAndQuiet();
        $old    = DeanFactory::offering($this->program, DeanFactory::term($this->institution, 'Old', date('Y-m-d', strtotime('-8 months'))), 'IT050');
        CourseFactory::assignInstructor($old, $this->mara);
        $quiz   = CourseFactory::assessment($old, $this->mara, CourseFactory::module($old));
        db_connect()->table('assessments')->where('id', $quiz)->update(['status' => 'Published']);
        $this->handIn($quiz, '-30 days');

        $this->assertSame('1 piece of work overdue for grading', $this->itemsOf($this->chair, 'chairperson', 'overdue for grading')[0]['title']);
        $this->assertSame('1 quiet course', $this->itemsOf($this->chair, 'chairperson', 'quiet course')[0]['title']);
        $this->assertContains('1 piece of work overdue for grading', array_column($this->itemsOf($this->mara, 'dean', 'overdue for grading'), 'title'));
        $this->assertContains('1 quiet course', array_column($this->itemsOf($this->mara, 'dean', 'quiet course'), 'title'));

        // And it is the number Monitor shows on the term it opens on.
        $programs = (new \App\Services\Courses\MonitorProgramService())->chairedProgramIds($this->chair);
        $service  = new \App\Services\Courses\MonitorCollegeService(programs: $programs);
        $term     = \App\Services\Courses\MonitorTrends::currentTermId($service->terms($this->chair));
        $totals   = $service->overview($this->chair, \App\Services\Courses\MonitorCollegeFilters::fromInput(['term' => (string) $term]))['totals'];
        $this->assertSame(1, $totals['overdue_grading']);
    }

    public function testOverdueGradingItemMatchesTheMonitorColumn(): void
    {
        $this->overdueAndQuiet();

        $programs = (new \App\Services\Courses\MonitorProgramService())->chairedProgramIds($this->chair);
        $groups   = (new \App\Services\Courses\MonitorCollegeService(programs: $programs))
            ->overview($this->chair, \App\Services\Courses\MonitorCollegeFilters::fromInput(['compare' => 'course', 'sort' => 'overdue_grading', 'dir' => 'desc']))['groups'];

        $this->assertSame($this->itemsOf($this->chair, 'chairperson', 'overdue for grading')[0]['count'], array_sum(array_column($groups, 'overdue_grading')));
        $this->assertGreaterThan(0, $groups[0]['overdue_grading'], 'the sections with overdue work come first');
    }

    public function testDeanSeesOversightByDepartment(): void
    {
        $this->assertSame([], $this->itemsOf($this->mara, 'dean', 'overdue'));
        $this->assertSame([], $this->itemsOf($this->mara, 'dean', 'quiet course'));
        $this->assertSame([], $this->itemsOf($this->mara, 'dean', 'holding up sign-off'), 'mid-term, nothing finalized yet: no sign-off item');

        $this->overdueAndQuiet();
        // A follow-up Mara sent as dean, past its day.
        db_connect()->table('follow_ups')->insert([
            'institution_id' => $this->institution, 'sender_id' => $this->mara->id, 'sender_role' => 'dean',
            'recipient_id' => $this->chair->id, 'recipient_role' => 'chairperson', 'offering_id' => $this->it312,
            'subject_type' => 'course', 'reason' => 'other', 'title' => 'Late', 'message' => 'Please look.',
            'due_date' => date('Y-m-d', strtotime('-2 days')), 'status' => 'open', 'open_marker' => 1,
            'created_at' => date('Y-m-d H:i:s', strtotime('-5 days')), 'updated_at' => date('Y-m-d H:i:s'),
        ]);
        // Sign-off has begun: another section's grades are final.
        $done = DeanFactory::offering($this->program, $this->term, 'IT400');
        db_connect()->table('grade_finalizations')->insert(['course_offering_id' => $done, 'finalized_by' => $this->mara->id, 'finalized_at' => date('Y-m-d H:i:s', strtotime('-1 day')), 'open_marker' => 1]);

        $titles = array_column(array_filter(NeedsYou::for($this->mara, 50)['items'], static fn (array $i): bool => $i['role'] === 'dean' && $i['tier'] === 3), 'title');

        $this->assertContains('1 piece of work overdue for grading', $titles);
        $this->assertContains('1 follow-up is overdue', $titles);
        $this->assertContains('2 sections holding up sign-off', $titles);
        $this->assertContains('2 quiet courses', $titles);

        $quiet = $this->itemsOf($this->mara, 'dean', 'quiet course')[0];
        $monitor = fn (string $sort): string => site_url('monitor') . '?' . http_build_query(['tab' => 'college', 'department' => $this->department, 'compare' => 'course', 'sort' => $sort, 'dir' => 'desc']);
        $this->assertSame($monitor('inactive'), $quiet['url']);
        $this->assertSame($monitor('overdue_grading'), $this->itemsOf($this->mara, 'dean', 'overdue for grading')[0]['url']);
        $this->assertSame('monitor', $quiet['tool']);
    }

    public function testQuietMeansWhatMonitorMeans(): void
    {
        // A section whose instructor posts announcements is not quiet, though no module was edited: the same
        // definition as Monitor's "Inactive" figure, which sits beside Needs you on the home.
        $posted = DeanFactory::offering($this->program, $this->term, 'IT998');
        db_connect()->table('announcements')->insert([
            'offering_id' => $posted, 'author_id' => $this->teacher->id, 'subject' => 'Welcome',
            'message' => json_encode(['version' => 1, 'blocks' => []]), 'is_pinned' => 0, 'created_at' => date('Y-m-d H:i:s'), 'updated_at' => date('Y-m-d H:i:s'),
        ]);

        $this->assertSame([], $this->itemsOf($this->chair, 'chairperson', 'quiet course'));
        $this->assertSame([], $this->itemsOf($this->mara, 'dean', 'quiet course'));
    }

    /** One piece of IT312 work handed in 30 days ago and still ungraded; one running section with no content. */
    private function overdueAndQuiet(): void
    {
        $this->handIn($this->assessmentDue('-40 days', 'Old quiz', 'Published'), '-30 days');
        DeanFactory::offering($this->program, $this->term, 'IT999');
    }

    private function handIn(int $assessment, string $when, ?User $student = null, int $attempt = 1, int $graded = 0, string $roster = 'enrolled'): User
    {
        $offering = (int) db_connect()->table('assessments a')->select('cm.offering_id')->join('course_modules cm', 'cm.id = a.module_id')->where('a.id', $assessment)->get()->getRow('offering_id');

        if ($student === null) {
            $student = PeopleFactory::person('student', 'Han', 'Din' . uniqid(), null, $this->institution);
            CourseFactory::enroll($offering, $student, $roster);
        }

        db_connect()->table('assessment_submissions')->insert([
            'assessment_id' => $assessment, 'student_id' => $student->id, 'attempt_number' => $attempt, 'started_at' => date('Y-m-d H:i:s', strtotime($when)),
            'submitted_at' => date('Y-m-d H:i:s', strtotime($when)), 'score' => 0, 'is_graded' => $graded, 'status' => 'Submitted',
        ]);

        return $student;
    }

    /** @return list<array<string, mixed>> the person's items as this role whose title contains $text */
    private function itemsOf(User $user, string $role, string $text): array
    {
        return array_values(array_filter(NeedsYou::for($user, 50)['items'], static fn (array $i): bool => $i['role'] === $role && str_contains($i['title'], $text)));
    }

    /** @return list<array<string, mixed>> */
    private function riskItems(User $user, string $role): array
    {
        return array_values(array_filter(NeedsYou::for($user, 50)['items'], static fn (array $i): bool => $i['role'] === $role && str_ends_with($i['title'], 'at risk')));
    }

    private function revoke(string $role, string $permission): void
    {
        db_connect()->table('role_permissions')->insert(['institution_id' => $this->institution, 'role' => $role, 'permission' => $permission, 'granted' => 0]);
        PermissionMatrix::flush();
    }

    private function override(User $requester, string $when): void
    {
        // Not enrolled, so the at-risk counts stay as they are.
        $student = PeopleFactory::person('student', 'Ove', 'Ride', null, $this->institution);

        db_connect()->table('grade_override_requests')->insert([
            'offering_id' => $this->it312, 'student_id' => $student->id, 'requested_percentage' => 90, 'calculated_percentage' => 80, 'reason' => 'Excused',
            'requested_by' => $requester->id, 'requester_role' => 'instructor', 'status' => 'awaiting_dean', 'open_marker' => 1,
            'created_at' => date('Y-m-d H:i:s', strtotime($when)), 'updated_at' => date('Y-m-d H:i:s'),
        ]);
    }

    private function followUp(User $sender, string $title, string $due, string $created): void
    {
        db_connect()->table('follow_ups')->insert([
            'institution_id' => $this->institution, 'sender_id' => $sender->id, 'sender_role' => 'chairperson',
            'recipient_id' => $this->mara->id, 'recipient_role' => 'instructor', 'offering_id' => $this->it312,
            'subject_type' => 'course', 'reason' => 'other', 'title' => $title, 'message' => 'Please look.',
            'due_date' => date('Y-m-d', strtotime($due)), 'status' => 'open', 'open_marker' => 1,
            'created_at' => date('Y-m-d H:i:s', strtotime($created)), 'updated_at' => date('Y-m-d H:i:s'),
        ]);
    }

    private function assessmentDue(string $when, string $title, string $status = 'Draft'): int
    {
        $id = CourseFactory::assessment($this->it312, $this->mara, $this->module);
        db_connect()->table('assessments')->where('id', $id)->update(['title' => $title, 'status' => $status, 'due_date' => date('Y-m-d H:i:s', strtotime($when))]);

        return $id;
    }

    private function alert(User $parent, User $child, string $title, string $type = 'parent.missing'): void
    {
        db_connect()->table('notifications')->insert([
            'user_id' => $parent->id, 'institution_id' => $this->institution, 'type' => $type, 'title' => $title, 'body' => 'Not handed in: Quiz 1.',
            'link' => 'parent/children/' . $child->id, 'urgent' => 0, 'dedupe_key' => uniqid('alert', true), 'created_at' => date('Y-m-d H:i:s', strtotime('-5 hours')),
        ]);
    }

    /** @return list<string> the SQL $work ran */
    private function sqlOf(callable $work): array
    {
        $sql      = [];
        $listener = static function ($query) use (&$sql): void {
            $sql[] = (string) $query->getQuery();
        };

        Events::on('DBQuery', $listener);
        $work();
        Events::removeListener('DBQuery', $listener);

        return $sql;
    }

    private function queriesOf(callable $work): int
    {
        $queries  = 0;
        $listener = static function () use (&$queries): void {
            $queries++;
        };

        Events::on('DBQuery', $listener);
        $work();
        Events::removeListener('DBQuery', $listener);

        return $queries;
    }
}
