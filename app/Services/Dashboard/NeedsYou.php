<?php

declare(strict_types=1);

namespace App\Services\Dashboard;

use App\Models\Assignments\ChairpersonAssignmentModel;
use App\Models\Assignments\InstructorAssignmentModel;
use App\Models\Courses\OfferingDetail;
use App\Models\Learning\CourseModuleModel;
use App\Models\Learning\LearningItemModel;
use App\Models\Learning\LearningUnitModel;
use App\Services\Auth\RolesHeld;
use App\Services\Calendar\CalendarEventService;
use App\Services\Courses\ChairpersonReviewService;
use App\Services\Courses\DeanAccessService;
use App\Services\Courses\DeanAttentionRules;
use App\Services\Courses\DeanDashboardService;
use App\Services\Courses\FollowUpService;
use App\Services\Courses\Grades\GradeOverrideRequestService;
use App\Services\Courses\Grades\GradeSignoffService;
use App\Services\Courses\Grades\OverrideApprovalFilters;
use App\Services\Courses\RosterRiskService;
use App\Services\Courses\UngradedWork;
use App\Services\Institutions\AcademicDefaults;
use App\Services\Navigation\PageBlocks;
use App\Services\Notifications\NotificationRoles;
use App\Services\Parents\ParentAccessService;
use App\Services\Parents\ParentPortal;
use App\Services\Subscriptions\PlanLimits;
use App\Services\Users\UserFilters;
use CodeIgniter\Shield\Entities\User;

/**
 * "Needs you" on the one home (D13, D22): what waits on this person across every role they hold, ranked.
 * Tier 1 someone waits on you (approvals, endorsements, sign-offs, chairperson changes to review, follow-ups
 * sent to you; your own requests at your own step too, D32); tier 2 your own deadlines within the week (and a student's overdue work, OVERDUE_DAYS);
 * tier 3 heads-up (students at risk, child alerts, one notice per role you hold but cannot use).
 * Within a tier: deadline (none last), then age (oldest first). Each source is read once per role through
 * the service its own page uses, with the role passed in, never per row.
 *
 * Bulk work is one item with a count ("6 sections ready to sign off", as the mockup); a follow-up, a deadline
 * and a child alert are one item each. `tool` is the launcher tile the item belongs to (D23) and `count` how
 * many records it stands for; counts() adds them up per tool for the launcher's badges.
 */
final class NeedsYou
{
    /** What the home shows when nothing waits (exact copy). */
    public const EMPTY = "You're all caught up";

    public const DEADLINE_DAYS = 7;

    /** How long a student's overdue work, not handed in, stays in the list. */
    public const OVERDUE_DAYS = 14;

    /** How long the launcher's badge counts are kept (cachedCounts). */
    public const CACHE_TTL = 60;

    /** The parent notifications that are a heads-up about a child (not good news such as a final grade). */
    private const CHILD_ALERTS = ['parent.at_risk', 'parent.missing', 'parent.inc', 'parent.withdrawn'];

    /** @var \WeakMap<object, array<int, array{items: list<array<string, mixed>>, total: int, counts: array<string, int>}>>|null */
    private static ?\WeakMap $shared = null;

    /**
     * @return array{items: list<array{tier: int, role: string, label: string, title: string, meta: string, url: string, due: ?string, since: string, tool: string, count: int}>, total: int}
     */
    public static function for(User $user, int $limit = 7): array
    {
        $items = self::all($user);

        return ['items' => array_slice($items, 0, $limit), 'total' => count($items)];
    }

    /**
     * The launcher's badges: tool => how many records wait, from the same items as the list.
     *
     * @return array<string, int>
     */
    public static function counts(User $user): array
    {
        return self::countsOf(self::all($user));
    }

    /**
     * The whole list and its counts, built once per request: the home and the launcher (Task 4.4) both read this,
     * so the sources are read once. for() and counts() stay uncached (a test changes data between calls).
     *
     * @return array{items: list<array<string, mixed>>, total: int, counts: array<string, int>}
     */
    public static function shared(User $user, ?array $deanFacts = null): array
    {
        // Keyed by the request object, so the entry dies with the request (no id reuse across requests).
        self::$shared ??= new \WeakMap();
        $request = service('request');
        $byUser  = self::$shared[$request] ?? [];

        if (! isset($byUser[(int) $user->id])) {
            $items                   = self::all($user, $deanFacts);
            $byUser[(int) $user->id] = ['items' => $items, 'total' => count($items), 'counts' => self::countsOf($items)];
            self::$shared[$request]  = $byUser;
        }

        return $byUser[(int) $user->id];
    }

    /**
     * The launcher's badges on every page (D23), cached CACHE_TTL seconds per person as GradesBadge's count is: a
     * badge may lag by up to a minute after the person acts. A page that built the list this request (the home)
     * uses it and refreshes the cache; the home's list itself is never cached. View-as never touches the cache.
     *
     * @return array<string, int>
     */
    public static function cachedCounts(User $user): array
    {
        $key    = 'needs_you_counts_' . (int) $user->id;
        $counts = self::$shared[service('request')][(int) $user->id]['counts'] ?? null;

        // Viewing as someone: always fresh, and the person's own cached entry is neither read nor written.
        if (\App\Services\Admin\Impersonation::active()) {
            return $counts ?? self::countsOf(self::all($user));
        }

        if ($counts === null) {
            try {
                $cached = cache()->get($key);
            } catch (\Throwable) {
                $cached = null;
            }

            if (is_array($cached)) {
                return $cached;
            }

            $counts = self::countsOf(self::all($user));
        }

        try {
            cache()->save($key, $counts, self::CACHE_TTL);
        } catch (\Throwable) {
            // Without a cache the counts are still right; the next page works them out again.
        }

        return $counts;
    }

    /**
     * @param list<array<string, mixed>> $items
     *
     * @return array<string, int>
     */
    private static function countsOf(array $items): array
    {
        $counts = [];

        // A blocked-role notice counts 0: nothing waits behind it.
        foreach ($items as $item) {
            if ($item['count'] > 0) {
                $counts[$item['tool']] = ($counts[$item['tool']] ?? 0) + $item['count'];
            }
        }

        return $counts;
    }

    /**
     * Tier, then deadline (none last), then age (oldest first; unknown age last). Stable for ties.
     *
     * @param list<array<string, mixed>> $items
     *
     * @return list<array<string, mixed>>
     */
    public static function sort(array $items): array
    {
        usort($items, static fn (array $a, array $b): int => self::rank($a) <=> self::rank($b));

        return $items;
    }

    /**
     * @param array<string, mixed>|null $deanFacts DeanDashboardService::facts() when the caller already has them (the home's dean card)
     *
     * @return list<array<string, mixed>>
     */
    private static function all(User $user, ?array $deanFacts = null): array
    {
        $held  = RolesHeld::for($user);
        $items = [];

        // Dean: the college's decisions, or one notice when there is no college to be dean of. Held, not the group:
        // a dean with no college who holds another role is not a dean here (the home has no dean section for them).
        if (in_array('dean', $held, true)) {
            $items = array_merge($items, (new DeanAccessService())->collegeFor($user) === null
                ? [self::item(3, 'dean', 'You are not assigned to a college yet', "Your institution's administrator assigns a dean to a college.", site_url('/') . '#home-section-dean', null, '', 'home', 0)]
                : self::dean($user, $deanFacts));
        }

        if (in_array('chairperson', $held, true)) {
            $items = array_merge($items, self::chairperson($user));
        }

        if (in_array('institutional_admin', $held, true)) {
            $items = array_merge($items, self::administrator($user));
        }

        $items = array_merge($items, self::followUps($user, $held));

        foreach (['instructor', 'student'] as $role) {
            if (in_array($role, $held, true)) {
                $items = array_merge($items, self::deadlines($user, $role));
            }
        }

        if (in_array('instructor', $held, true) && PageBlocks::allows($user, 'grades', 'my-sections', 'instructor')) {
            $sections = (new InstructorAssignmentModel())->retrieveInstructorSections((int) $user->id);
            $items    = array_merge(
                $items,
                self::atRisk('instructor', array_column($sections, 'offering_id'), 'Behind or silent in your sections.', PageBlocks::urlFor('grades', 'instructor'), 'grades'),
                self::grading($sections),
                self::drafts($sections),
            );
        }

        // The parent area asks children.view (its route group, and the Grades child tabs).
        if (in_array('parent', $held, true) && PageBlocks::allows($user, 'grades', 'children', 'parent')) {
            $items = array_merge($items, self::parent($user));
        }

        return self::sort($items);
    }

    /**
     * @param array<string, mixed>|null $facts DeanDashboardService::facts() when the home already has them
     *
     * @return list<array<string, mixed>>
     */
    private static function dean(User $user, ?array $facts): array
    {
        $items = [];

        if (PageBlocks::allows($user, 'approvals', 'college', 'dean')) {
            $rows  = (new GradeOverrideRequestService())->listForDean($user, new OverrideApprovalFilters());
            $items = array_merge($items, self::requests($user, 'dean', $rows, 'to decide'));
        }

        if (PageBlocks::allows($user, 'signoff', 'college', 'dean')) {
            $programIds = (new DeanAccessService())->programIds($user);
            $counts     = (new GradeSignoffService())->countsFor($programIds);
            $items      = array_merge($items, self::signoff('dean', $counts));

            // Mid-term every running section is "not finalized": only once sign-off has begun is that a heads-up,
            // else it would never leave the list.
            if ($counts['blocked'] > 0 && $counts['ready'] + $counts['signed_off'] > 0) {
                $items[] = self::item(3, 'dean', DeanAttentionRules::count($counts['blocked'], 'section') . ' holding up sign-off', 'Grades not finalized yet, or a request still open.', (string) PageBlocks::urlFor('signoff', 'dean'), null, '', 'signoff', $counts['blocked']);
            }
        }

        // Follow-ups have no permission of their own (PageBlocks): every dean has the page.
        $overdue = (int) ($facts['followups_overdue'] ?? (new FollowUpService())->openCounts($user, date('Y-m-d'))['sent_overdue']);

        if ($overdue > 0) {
            $items[] = self::item(3, 'dean', DeanAttentionRules::count($overdue, 'follow-up') . ($overdue === 1 ? ' is' : ' are') . ' overdue', 'Past the day you asked for an answer.', site_url('follow-ups') . '?tab=dean&status=overdue', null, '', 'follow-ups', $overdue);
        }

        $review = (new ChairpersonReviewService())->pendingCount($user);

        if ($review > 0) {
            $items[] = self::item(1, 'dean', DeanAttentionRules::count($review, 'chairperson change') . ' to review', "Changes chairpersons made in your college's courses.", site_url('dean/chairperson-review'), null, '', 'chairperson-review', $review);
        }

        if (! PageBlocks::allows($user, 'monitor', 'college', 'dean')) {
            return $items;
        }

        // The college's running sections, as the dean's card counts them, narrowed in SQL (ids only): a closed term's
        // sections are 'completed', so this grows with what runs now, not with the college's history.
        $url = site_url('monitor?tab=college') . '#risk-heading';

        if ($facts !== null) {
            $atRisk = (int) $facts['at_risk'];
            $items  = array_merge($items, $atRisk === 0 ? [] : [self::item(3, 'dean', DeanAttentionRules::count($atRisk, 'student') . ' at risk', 'Behind or silent across the college.', $url, null, '', 'monitor', $atRisk)]);
        } else {
            $running = OfferingDetail::runningDepartments((new DeanAccessService())->programIds($user));
            $facts   = (new DeanDashboardService())->oversight($user, $running, new \DateTimeImmutable());
            $items   = array_merge($items, self::atRisk('dean', array_column($running, 'offering_id'), 'Behind or silent across the college.', $url, 'monitor'));
        }

        // Overdue grading and quiet courses, one line per department, worded as the dean's card worded them. Both open
        // Monitor's sections for the department sorted by that figure (DeanAttentionRules), as their tool says.
        foreach (DeanAttentionRules::items(['overdue_grading' => $facts['overdue_grading'], 'inactive_courses' => $facts['inactive_courses']]) as $rule) {
            $items[] = self::item(3, 'dean', $rule['title'], $rule['detail'], (string) $rule['url'], null, '', 'monitor', (int) $rule['count']);
        }

        return $items;
    }

    /** @return list<array<string, mixed>> */
    private static function chairperson(User $user): array
    {
        $items = [];

        if (PageBlocks::allows($user, 'approvals', 'department', 'chairperson')) {
            $items = self::requests($user, 'chairperson', (new GradeOverrideRequestService())->listForChair($user), 'to endorse');
        }

        if (! PageBlocks::allows($user, 'monitor', 'program', 'chairperson')) {
            return $items;
        }

        $sections = (new ChairpersonAssignmentModel())->retrieveChairedCourseOfferings((int) $user->id);
        $ids      = array_values(array_unique(array_map('intval', array_column($sections, 'offering_id'))));
        $url      = PageBlocks::urlFor('monitor', 'chairperson');
        $items    = array_merge($items, self::atRisk('chairperson', $ids, 'Behind or silent in your program.', $url, 'monitor'));

        if ($ids === [] || $url === null) {
            return $items;
        }

        // The dean's definitions (DeanDashboardService::oversight) over the chaired sections whose term has begun, in
        // the term Monitor opens on (last term's sections stay 'active' until it is closed).
        $monitor = new \App\Services\Courses\MonitorCollegeService(programs: (new \App\Services\Courses\MonitorProgramService())->chairedProgramIds($user));
        $ids     = \App\Services\Courses\MonitorTrends::inCurrentTerm(OfferingDetail::started($ids), $monitor->terms($user));
        $days    = (new AcademicDefaults())->thresholdsForUser($user);
        $overdue = array_sum(UngradedWork::countByOffering($ids, date('Y-m-d H:i:s', strtotime('-' . $days['overdueGradingDays'] . ' days'))));
        $last    = \App\Services\Courses\MonitorCollegeService::lastActivity($ids);
        $silent  = date('Y-m-d H:i:s', strtotime('-' . $days['inactiveDays'] . ' days'));
        $quiet   = count(array_filter($ids, static fn (int $id): bool => ($last[$id] ?? null) === null || $last[$id] < $silent));

        // Each opens Monitor's sections sorted by the figure it counts, most first (its Overdue grading / Inactive column).
        $sorted = static fn (string $sort): string => strtok($url, '?') . '?' . http_build_query(['tab' => 'program', 'compare' => 'course', 'sort' => $sort, 'dir' => 'desc']);

        if ($overdue > 0) {
            $items[] = self::item(3, 'chairperson', DeanAttentionRules::count($overdue, 'piece') . ' of work overdue for grading', 'Handed in over ' . $days['overdueGradingDays'] . ' days ago and not graded yet.', $sorted('overdue_grading'), null, '', 'monitor', $overdue);
        }

        if ($quiet > 0) {
            $items[] = self::item(3, 'chairperson', DeanAttentionRules::count($quiet, 'quiet course'), 'No recent activity in your program.', $sorted('inactive'), null, '', 'monitor', $quiet);
        }

        return $items;
    }

    /** @return list<array<string, mixed>> */
    private static function administrator(User $user): array
    {
        $items = [];

        if (PageBlocks::allows($user, 'approvals', 'institution', 'institutional_admin')) {
            $rows  = (new GradeOverrideRequestService())->listForInstitution($user, new OverrideApprovalFilters());
            $items = self::requests($user, 'institutional_admin', $rows, 'to decide');
        }

        if (PageBlocks::allows($user, 'signoff', 'institution', 'institutional_admin')) {
            $service    = new GradeSignoffService();
            $programIds = $service->adminProgramIds($user);
            $items      = array_merge($items, $programIds === [] ? [] : self::signoff('institutional_admin', $service->countsFor($programIds)));
        }

        return $items;
    }

    /**
     * Work handed in and waiting on the instructor, one item per assessment (H4): "Quiz 2: 24 to grade".
     *
     * @param list<array<string, mixed>> $sections InstructorAssignmentModel::retrieveInstructorSections
     *
     * @return list<array<string, mixed>>
     */
    private static function grading(array $sections): array
    {
        $byId  = array_column($sections, null, 'offering_id');
        $items = [];

        foreach (UngradedWork::byAssessment(array_map('intval', array_keys($byId))) as $row) {
            $section = $byId[$row['offering_id']];
            $url     = site_url('instructor/courses/' . $row['offering_id'] . '/' . url_title((string) $section['course_title'], '-', true) . '/grades?assessment=' . $row['assessment_id'] . '&grade=1');
            $items[] = self::item(1, 'instructor', $row['title'] . ': ' . $row['waiting'] . ' to grade', $section['course_code'] . ' ' . $section['section_code'], $url, null, $row['oldest'], 'grades', $row['waiting']);
        }

        return $items;
    }

    /**
     * Draft modules, units and items in the instructor's running sections, one heads-up per section (H5): a draft
     * written ahead is not urgent, but a running course still holding drafts is worth a look.
     *
     * @param list<array<string, mixed>> $sections InstructorAssignmentModel::retrieveInstructorSections
     *
     * @return list<array<string, mixed>>
     */
    private static function drafts(array $sections): array
    {
        // Only sections whose term has begun: drafts written ahead for next term are not late (anti-goal).
        $ids      = OfferingDetail::started(array_column($sections, 'offering_id'));
        $sections = array_values(array_filter($sections, static fn (array $s): bool => in_array((int) $s['offering_id'], $ids, true)));

        if ($ids === []) {
            return [];
        }

        // What there is to publish: a draft module counts once with whatever is inside it, a draft unit in a published
        // module once with its items, a draft item in a published unit once.
        $counts  = [];
        $modules = [];
        $units   = [];
        $add     = static function (array $row) use (&$counts): void {
            $counts[(int) $row['offering_id']] = ($counts[(int) $row['offering_id']] ?? 0) + 1;
        };

        foreach ((new CourseModuleModel())->retrieveDrafts($ids) as $row) {
            $modules[(int) $row['content_id']] = true;
            $add($row);
        }

        foreach ((new LearningUnitModel())->retrieveDrafts($ids) as $row) {
            $units[(int) $row['content_id']] = true;

            if (! isset($modules[(int) $row['module_id']])) {
                $add($row);
            }
        }

        foreach ((new LearningItemModel())->retrieveDrafts($ids) as $row) {
            if (! isset($modules[(int) $row['module_id']]) && ! isset($units[(int) $row['unit_id']])) {
                $add($row);
            }
        }

        $items = [];

        foreach ($sections as $section) {
            $n = $counts[(int) $section['offering_id']] ?? 0;

            if ($n > 0) {
                $url     = site_url('instructor/courses/' . $section['offering_id'] . '/' . url_title((string) $section['course_title'], '-', true) . '/modules');
                $items[] = self::item(3, 'instructor', DeanAttentionRules::count($n, 'item') . ' still unpublished', $section['course_code'] . ' ' . $section['section_code'] . ' · ' . $section['course_title'], $url, null, '', 'courses', $n);
            }
        }

        return $items;
    }

    /**
     * Override requests waiting at this role's step, as one item; the person's own are counted out (D32).
     * shortcut: the lists stop at 100 (dean, administrator) and 200 (chairperson) rows, as their pages do; past that the count is a floor.
     *
     * @param list<array<string, mixed>> $rows
     *
     * @return list<array<string, mixed>>
     */
    private static function requests(User $user, string $role, array $rows, string $action): array
    {
        if ($rows === []) {
            return [];
        }

        $n     = count($rows);
        // A row with no created_at has no age: counted, not dated.
        $since = (string) min(array_filter(array_column($rows, 'created_at')) ?: ['']);
        $own   = count(array_filter($rows, static fn (array $r): bool => (int) $r['requested_by'] === (int) $user->id));
        // How long it has waited is the card's "Waiting N days" (from since), not repeated here.
        $meta  = $own > 0 ? $own . ' you raised (self-reviewed)' : '';

        return [self::item(1, $role, DeanAttentionRules::count($n, 'grade override') . ' ' . $action, $meta, (string) PageBlocks::urlFor('approvals', $role), null, $since, 'approvals', $n)];
    }

    /**
     * @param array{ready: int, ready_since: ?string} $counts
     *
     * @return list<array<string, mixed>>
     */
    private static function signoff(string $role, array $counts): array
    {
        if ($counts['ready'] === 0) {
            return [];
        }

        return [self::item(1, $role, DeanAttentionRules::count($counts['ready'], 'section') . ' ready to sign off', 'Their grades are final and nothing is open.', (string) PageBlocks::urlFor('signoff', $role), null, (string) $counts['ready_since'], 'signoff', $counts['ready'])];
    }

    /**
     * Follow-ups sent to this person and still open, one per request, under the role they were sent to.
     * One read for every role (the service's own list), split by role here.
     *
     * @param list<string> $held
     *
     * @return list<array<string, mixed>>
     */
    private static function followUps(User $user, array $held): array
    {
        if (array_intersect(['dean', 'chairperson', 'instructor'], $held) === []) {
            return [];
        }

        $items = [];

        foreach ((new FollowUpService())->listFor($user, 'received', 'open')['rows'] as $row) {
            $role = (string) $row['recipient_role'];

            if (! in_array($role, $held, true) || ($url = PageBlocks::urlFor('followups', $role)) === null) {
                continue;
            }

            $from    = $row['sender_name'] !== '' ? ' · from ' . $row['sender_name'] : '';
            $items[] = self::item(1, $role, 'Follow-up: ' . $row['title'], $row['label'] . $from, $url . '&box=received', $row['due_on'] . ' 23:59:59', (string) $row['created_at'], 'follow-ups');
        }

        return $items;
    }

    /**
     * The person's own deadlines in the coming week as this role: what their Calendar shows (assessment due
     * dates), less what a student has already handed in.
     *
     * @return list<array<string, mixed>>
     */
    private static function deadlines(User $user, string $role): array
    {
        // A student's work stays while overdue and not handed in, for OVERDUE_DAYS (the Pending tasks card listed it, H2).
        $from     = $role === 'student' ? date('Y-m-d 00:00:00', strtotime('-' . self::OVERDUE_DAYS . ' days')) : date('Y-m-d H:i:s');
        $calendar = (new CalendarEventService())->forRange($user, $from, date('Y-m-d 23:59:59', strtotime('+' . self::DEADLINE_DAYS . ' days')), $role);
        $events   = array_values(array_filter($calendar['events'], static fn (array $e): bool => $e['kind'] === 'assessment'));

        if ($events === []) {
            return [];
        }

        $handedIn = [];

        if ($role === 'student') {
            $handedIn = array_flip(array_map('intval', array_column(db_connect()->table('assessment_submissions')->select('assessment_id')
                ->where('student_id', (int) $user->id)->where('submitted_at IS NOT NULL', null, false)
                ->whereIn('assessment_id', array_column($events, 'id'))->get()->getResultArray(), 'assessment_id')));
        }

        $titles = array_column($calendar['courses'], 'course_title', 'offering_id');
        $items  = [];

        foreach ($events as $event) {
            if (isset($handedIn[$event['id']])) {
                continue;
            }

            $slug    = url_title((string) ($titles[$event['offering_id']] ?? 'course'), '-', true);
            $url     = site_url($role . '/courses/' . $event['offering_id'] . '/' . $slug . '/assessments?assessment=' . $event['id'] . '&view=1');
            $items[] = self::item(2, $role, $event['title'], trim($event['course'] . ' · ' . $event['detail'], ' ·'), $url, date('Y-m-d H:i:s', strtotime($event['date'] . ' ' . $event['time'])), '', 'calendar');
        }

        return $items;
    }

    /**
     * Students at risk in these sections, as one item (RosterRiskService decides who is).
     *
     * @param list<int|string> $offeringIds
     *
     * @return list<array<string, mixed>>
     */
    private static function atRisk(string $role, array $offeringIds, string $meta, ?string $url, string $tool): array
    {
        $n = count((new RosterRiskService())->atRisk(array_values(array_unique(array_map('intval', $offeringIds)))));

        return $n === 0 || $url === null ? [] : [self::item(3, $role, DeanAttentionRules::count($n, 'student') . ' at risk', $meta, $url, null, '', $tool, $n)];
    }

    /**
     * Heads-up about the linked children (the unread parent alerts they were sent), or one notice when the
     * parent role cannot be used: the portal is off, or no child is linked.
     *
     * @return list<array<string, mixed>>
     */
    private static function parent(User $user): array
    {
        if (! (new ParentPortal())->enabled((new PlanLimits())->institutionOf((int) $user->id))) {
            return [self::item(3, 'parent', 'The parent portal is switched off', 'Your institution is not using the parent portal right now.', site_url('/') . '#home-section-parent', null, '', 'home', 0)];
        }

        $children = array_column((new ParentAccessService())->children($user), 'student_id');

        if ($children === []) {
            return [self::item(3, 'parent', 'You are not linked to a student yet', 'Your school links a parent to their child.', site_url('/') . '#home-section-parent', null, '', 'home', 0)];
        }

        // A heads-up leaves Needs you once read, like the bell (R33).
        $rows = db_connect()->table('notifications')->where('user_id', (int) $user->id)->where('read_at IS NULL', null, false)
            ->whereIn('type', self::CHILD_ALERTS)->orderBy('id', 'DESC')->limit(50)->get()->getResultArray();

        $labels = NotificationRoles::labelsFor($rows, $user);
        $items  = [];

        foreach ($rows as $row) {
            $child = NotificationRoles::childOf((string) $row['link']);

            if (! in_array($child, $children, true)) {
                continue;
            }

            $link    = (string) $row['link'];
            $items[] = self::item(3, 'parent', (string) $row['title'], (string) $row['body'], str_contains($link, '://') ? $link : site_url($link), null, (string) $row['created_at'], 'child-' . $child, 1, $labels[(int) $row['id']] ?? null);
        }

        return $items;
    }

    /** @return array{tier: int, role: string, label: string, title: string, meta: string, url: string, due: ?string, since: string, tool: string, count: int} */
    private static function item(int $tier, string $role, string $title, string $meta, string $url, ?string $due, string $since, string $tool, int $count = 1, ?string $label = null): array
    {
        return [
            'tier'  => $tier,
            'role'  => $role,
            'label' => $label ?? UserFilters::ROLE_LABELS[$role],
            'title' => $title,
            'meta'  => $meta,
            'url'   => $url,
            'due'   => $due,
            'since' => $since,
            'tool'  => $tool,
            'count' => $count,
        ];
    }

    /** @return array{int, bool, string, bool, string} */
    private static function rank(array $item): array
    {
        return [(int) $item['tier'], $item['due'] === null, (string) $item['due'], $item['since'] === '', (string) $item['since']];
    }
}
