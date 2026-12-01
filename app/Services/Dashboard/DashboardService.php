<?php

namespace App\Services\Dashboard;

use App\Models\Users\ReminderModel;
use App\Models\Courses\EnrollmentModel;
use App\Models\Courses\AnnouncementModel;
use App\Models\Academic\InstitutionUserModel;
use App\Models\Academic\AcademicTermModel;
use App\Models\Courses\CourseScheduleModel;
use App\Models\Assignments\InstructorAssignmentModel;
use App\Models\Assignments\ChairpersonAssignmentModel;
use App\Models\Learning\CourseModuleModel;
use App\Models\Learning\LearningUnitModel;
use App\Models\Assessments\GradebookRecordModel;
use App\Models\Audit\AuditLogModel;
use App\Services\Courses\RosterRiskService;
use App\Services\Courses\Assessments\AssessmentOverviewService;
use App\Services\Courses\Grades\GradingSchemeService;
use CodeIgniter\Shield\Entities\User;

class DashboardService
{
    protected EnrollmentModel $enrollmentModel;
    protected AnnouncementModel $announcementModel;
    protected CourseScheduleModel $courseScheduleModel;
    protected InstructorAssignmentModel $instructorAssignmentModel;
    protected CourseModuleModel $courseModuleModel;
    protected LearningUnitModel $learningUnitModel;
    protected \App\Models\Learning\LearningItemModel $learningItemModel;
    protected RosterRiskService $rosterRiskService;
    protected GradebookRecordModel $gradebookRecordModel;

    protected InstitutionUserModel $institutionUserModel;
    protected AcademicTermModel $academicTermModel;
    protected ChairpersonAssignmentModel $chairpersonAssignmentModel;
    protected AuditLogModel $auditLogModel;

    /**
     * Four instructor widgets all start from the same "sections I teach"
     * join, so it is resolved once per request and reused.
     */
    protected ?array $instructorSections = null;

    /** Same memoization as $instructorSections, for the chairperson's program-wide offerings. */
    protected ?array $chairpersonSections = null;

    /**
     * Which widget slugs a role is allowed to SEE, and nothing more.
     *
     * getDashboardWidgets() resolves these (DashboardServiceTest pins them). The
     * home does not read this list: it asks widget() for each slug of its own
     * section map (Dashboard\DashboardController::WIDGETS), one role at a time.
     * shortcut: two lists name the same widgets; fold this one into WIDGETS when
     * DashboardServiceTest moves to widget().
     *
     * Note that a user in several groups gets the union of their lists.
     */
    protected array $widgetsByRole = [
        'student' => [
            'key-metrics',
            'upcoming-tasks',
            'my-courses',
            'announcements',
            'reminders',
        ],
        'instructor' => [
            'grading-queue',
            'at-risk-students',
            'teaching-load',
            'class-progress',
            'content-status',
        ],

        /*
         * R3 of the chairperson plan: a program snapshot, "needs attention"
         * (at-risk students and overdue grading reuse the exact same
         * widgets/definitions as the instructor dashboard, scoped to every
         * course in the chair's program instead of one instructor's
         * sections; inactive-courses is new), recent announcements, and
         * audit-log highlights.
         */
        'chairperson' => [
            'program-snapshot',
            'instructor-workload',
            'needs-attention',
            'announcements',
            'audit-highlights',
        ],
    ];

    public function __construct()
    {
        $this->enrollmentModel = new EnrollmentModel();
        $this->announcementModel = new AnnouncementModel();
        $this->institutionUserModel = new InstitutionUserModel();
        $this->academicTermModel = new AcademicTermModel();
        $this->courseScheduleModel = new CourseScheduleModel();
        $this->instructorAssignmentModel = new InstructorAssignmentModel();
        $this->courseModuleModel = new CourseModuleModel();
        $this->learningUnitModel = new LearningUnitModel();
        $this->learningItemModel = new \App\Models\Learning\LearningItemModel();
        $this->rosterRiskService = new RosterRiskService();
        $this->gradebookRecordModel = new GradebookRecordModel();
        $this->chairpersonAssignmentModel = new ChairpersonAssignmentModel();
        $this->auditLogModel = new AuditLogModel();
    }

    /**
     * Returns every widget the user should see, each already
     * carrying its own data: ['key-metrics' => [...], 'upcoming-tasks' => [...]]
     */
    public function getDashboardWidgets(User $user): array
    {
        $slugs = [];

        foreach ($this->widgetsByRole as $role => $roleWidgets) {
            if ($user->inGroup($role)) {
                $slugs = array_merge($slugs, $roleWidgets);
            }
        }

        $slugs = array_unique($slugs);

        $widgets = [];

        foreach ($slugs as $slug) {
            $widgets[$slug] = $this->resolveWidgetData($slug, $user);
        }

        return $widgets;
    }

    /** One widget's data (the home asks per widget, as the section's role, so one failure stays in its card). */
    public function widget(string $slug, User $user): array
    {
        return $this->resolveWidgetData($slug, $user);
    }

    /**
     * Maps a widget slug to its data source.
     * Add a new `case` here whenever a new widget slug is introduced.
     */
    protected function resolveWidgetData(string $slug, User $user): array
    {
        return match ($slug) {
            'key-metrics'      => $this->getKeyMetricsData($user),
            'upcoming-tasks'   => $this->getUpcomingTasksData($user),
            'my-courses'       => $this->getMyCoursesData($user),
            'announcements'    => $this->getAnnouncementsData($user),
            'reminders'        => $this->getRemindersData($user),
            'grading-queue'    => $this->getGradingQueueData($user),
            'at-risk-students' => $this->getAtRiskStudentsData($user),
            'teaching-load'    => $this->getTeachingLoadData($user),
            'class-progress'   => $this->getClassProgressData($user),
            'my-sections'      => $this->getMySectionsData($user),
            // The chairperson's Monitor summary (H9); a chairperson with no program yet gets the card's empty state.
            'monitor-summary'  => \App\Services\Dashboard\MonitorSummary::for($user, 'chairperson') ?? ['none' => true],
            'content-status'   => $this->getContentStatusData($user),
            'program-snapshot' => $this->getProgramSnapshotData($user),
            'instructor-workload' => $this->getInstructorWorkloadData($user),
            'inactive-courses' =>$this->getInactiveCoursesData($user),
            'audit-highlights' => $this->getAuditHighlightsData($user),
            'needs-attention'  => $this->getNeedsAttentionData($user),
            default            => [],
        };
    }

    /** Student-only widget; instructors show Teaching Load in that slot. */
    protected function getKeyMetricsData(User $user): array
    {
        $assessments = $this->studentAssessments($user);

        // "actionable" is AssessmentOverviewService's own definition of work
        // still on the student: in progress, due soon, overdue-with-attempts-
        // left, or not yet started — not merely "not graded yet".
        $pending = count(array_filter(
            $assessments,
            // A locked one due this week counts too: Needs you lists it, and earlier items stand before it.
            static fn (array $row) => !empty($row['student']['actionable'])
                || ($row['student']['key'] === 'locked' && $row['due_ts'] !== null && $row['due_ts'] >= time() && $row['due_ts'] <= time() + NeedsYou::DEADLINE_DAYS * 86400)
        ));

        $percentages = [];

        foreach ($this->enrollmentModel->retrieveStudentCourseOfferings($user->id) as $offering) {

            $scheme = (new GradingSchemeService())->forOffering((int) $offering['offering_id']);

            if ($scheme['status'] !== 'Published') {
                continue;
            }

            $record = $this->gradebookRecordModel->findForStudent((int) $offering['offering_id'], (int) $user->id);

            $effective = $record ? GradebookRecordModel::effectivePercentage($record) : null;

            if ($effective !== null) {
                $percentages[] = $effective;
            }

        }

        return [
            'courses_enrolled' => $this->enrollmentModel->retrieveTotalCoursesEnrolled($user->id),
            'pending_tasks'    => $pending,
            'average_grade'    => $percentages !== [] ? array_sum($percentages) / count($percentages) : null,
        ];
    }

    /**
     * Every assessment across every offering the student is enrolled in,
     * each already carrying its own 'student' state/label/score — resolved
     * once and reused by Key Metrics and Pending Tasks so they never
     * disagree on what "pending" means.
     */
    protected function studentAssessments(User $user): array
    {
        $rows = [];

        foreach ($this->enrollmentModel->retrieveStudentCourseOfferings($user->id) as $offering) {

            $overview = (new AssessmentOverviewService())->build(
                $user,
                (int) $offering['offering_id'],
                (int) $offering['course_id']
            );

            foreach ($overview['assessments'] as $assessment) {
                $assessment['course_code'] = $offering['course_code'];
                $assessment['offering_id'] = (int) $offering['offering_id'];
                $assessment['slug'] = url_title($offering['course_title'], '-', true);
                $rows[] = $assessment;
            }

        }

        return $rows;
    }

    protected function getUpcomingTasksData(User $user): array
    {
        $overviewService = new AssessmentOverviewService();

        $now = time();

        $tasks = [];

        foreach ($this->studentAssessments($user) as $row) {

            if ($row['due_ts'] === null) {
                continue;
            }

            $isGraded = ($row['student']['result']['counted'] ?? null) !== null;
            $isSubmitted = $isGraded || !empty($row['student']['submitted']);

            // Pending means not handed in yet: a submitted or graded task leaves the list.
            if ($isSubmitted) {
                continue;
            }

            $urgency = match (true) {
                $row['due_ts'] < $now => 'overdue',
                $row['due_ts'] <= strtotime('today 23:59:59', $now) => 'today',
                $row['due_ts'] <= $now + AssessmentOverviewService::SOON_DAYS * 86400 => 'soon',
                default => 'later',
            };

            $tasks[] = [
                'id' => (int) $row['id'],
                'offering_id' => $row['offering_id'],
                'slug' => $row['slug'],
                'code' => $row['course_code'],
                'title' => $row['title'],
                'due' => $overviewService->dueLabel($row['due_ts'], $now),
                'urgency' => $urgency,
                'due_ts' => $row['due_ts'],
            ];

        }

        usort($tasks, static fn (array $a, array $b) => $a['due_ts'] <=> $b['due_ts']);

        return ['tasks' => array_slice($tasks, 0, 8)];
    }

    protected function getMyCoursesData(User $user): array
    {
        $offerings = $this->enrollmentModel->retrieveStudentCourseOfferings($user->id);

        if ($offerings === []) {
            return ['courses' => []];
        }

        $offeringIds = array_column($offerings, 'offering_id');

        $completed = [];

        foreach ($this->enrollmentModel->retrieveRosterProgress($offeringIds) as $row) {
            if ((int) $row['student_user_id'] === (int) $user->id) {
                $completed[(int) $row['offering_id']] = (int) $row['completed_count'];
            }
        }

        $itemTotals = [];

        foreach ($this->courseModuleModel->retrieveModuleProgress($offeringIds) as $module) {
            $offeringId = (int) $module['offering_id'];
            $itemTotals[$offeringId] = ($itemTotals[$offeringId] ?? 0) + (int) $module['item_count'];
        }

        // When and where each meets: the course card shows it (H3), from the same table Teaching Load reads.
        $blocks = $this->courseScheduleModel->groupByOffering($this->courseScheduleModel->retrieveForOfferings($offeringIds));

        $courses = [];

        foreach ($offerings as $offering) {

            $offeringId = (int) $offering['offering_id'];
            $total = $itemTotals[$offeringId] ?? 0;

            $courses[] = [
                'offering_id' => $offeringId,
                'slug' => url_title($offering['course_title'], '-', true),
                'course_code' => $offering['course_code'],
                'section_code' => $offering['section_code'],
                'course_title' => $offering['course_title'],
                'instructor_name' => trim((string) ($offering['instructor_name'] ?? '')),
                'progress' => $total > 0 ? (int) round(($completed[$offeringId] ?? 0) / $total * 100) : 0,
                'schedule' => $blocks[$offeringId]['schedule'] ?? 'No schedule set',
                'room' => $blocks[$offeringId]['room'] ?? '--',
            ];

        }

        return ['courses' => $courses];
    }

    protected function getAnnouncementsData(User $user): array
    {
        $offerings = \App\Services\Courses\CourseService::listRole($user) === 'student'
            ? $this->enrollmentModel->retrieveStudentCourseOfferings($user->id)
            : $this->scopedSections($user);

        if ($offerings === []) {
            return ['announcements' => []];
        }

        $byOffering = [];

        foreach ($offerings as $offering) {
            $byOffering[(int) $offering['offering_id']] = $offering;
        }

        $rows = $this->announcementModel->retrieveForOfferings(array_keys($byOffering), 8);
        // One lookup for the card: each author's name and avatar as this viewer may see them (a byline is social).
        $avatars = (new \App\Services\Profiles\AvatarData())->forViewer($user, array_map('intval', array_column($rows, 'author_id')));

        $announcements = [];

        foreach ($rows as $row) {

            $offering = $byOffering[(int) $row['offering_id']] ?? null;

            if ($offering === null) {
                continue;
            }

            $announcements[] = [
                'id' => (int) $row['id'],
                'offering_id' => (int) $row['offering_id'],
                'slug' => url_title($offering['course_title'], '-', true),
                'code' => $offering['course_code'] . ' - ' . $offering['section_code'],
                'title' => $row['subject'],
                'author' => ($avatars[(int) $row['author_id']]['person']['name'] ?? '') ?: (trim((string) $row['author_name']) !== '' ? $row['author_name'] : 'Instructor'),
                'avatar' => $avatars[(int) $row['author_id']] ?? null,
                'posted' => $this->describeEditedAt($row['created_at']),
            ];

        }

        return ['announcements' => $announcements];
    }

    protected function getRemindersData(User $user): array
    {
        return [
            'reminders' => array_map(function (array $row): array {

                $at = strtotime($row['remind_at']);

                return [
                    'id' => (int) $row['id'],
                    'title' => $row['title'],
                    'due' => (date('Y-m-d', $at) === date('Y-m-d') ? 'Today' : date('M j', $at)) . ' · ' . date('g:i A', $at),
                ];

            }, (new ReminderModel())->retrieveUpcomingForUser((int) $user->id)),
        ];
    }

    /**
     * The chairperson's program snapshot (R3): how many courses, instructors
     * and students sit under every department they chair right now.
     */
    protected function getProgramSnapshotData(User $user): array
    {
        $sections = $this->chairpersonSections($user);

        if ($sections === []) {
            return ['courses' => 0, 'instructors' => 0, 'students' => 0];
        }

        $offeringIds = array_map(static fn (array $s) => (int) $s['offering_id'], $sections);

        return [
            'courses'     => count($sections),
            'instructors' => count(array_unique(array_filter(array_column($sections, 'instructor_id')))),
            'students'    => $this->enrollmentModel->retrieveEnrolledCountForOfferings($offeringIds),
        ];
    }

    /**
     * How many sections each instructor carries across the chairperson's
     * program, heaviest first, so an uneven spread is visible at a glance.
     * Sections with no instructor assigned yet are counted separately.
     */
    protected function getInstructorWorkloadData(User $user): array
    {
        $counts = [];
        $unassigned = 0;

        foreach ($this->chairpersonSections($user) as $section) {
            if (empty($section['instructor_id'])) {
                $unassigned++;

                continue;
            }

            $id = (int) $section['instructor_id'];
            $counts[$id] ??= ['name' => trim((string) $section['instructor_name']), 'sections' => 0];
            $counts[$id]['sections']++;
        }

        // One lookup for the card; the names stay legal (an official workload view).
        $avatars = (new \App\Services\Profiles\AvatarData())->forViewer($user, array_keys($counts));

        foreach ($counts as $id => &$row) {
            $row['avatar'] = $avatars[$id] ?? null;
        }
        unset($row);

        usort($counts, static fn (array $a, array $b) => $b['sections'] <=> $a['sections']);

        return ['instructors' => $counts, 'unassigned' => $unassigned];
    }

    /**
     * Courses in the chairperson's program with no module activity for a
     * while — the plan's third "needs attention" signal. 14 days, same
     * staleness window RosterRiskService uses for an inactive student, so
     * the dashboard's definition of "stale" doesn't disagree with itself
     * depending on which widget you're looking at.
     */
    protected function getInactiveCoursesData(User $user): array
    {
        $sections = $this->chairpersonSections($user);

        if ($sections === []) {
            return ['courses' => []];
        }

        $offeringIds = array_column($sections, 'offering_id');
        $lastActivity = $this->courseModuleModel->retrieveLastActivityByOffering($offeringIds);
        // The same silence the institution counts for a student (its academic defaults).
        $cutoff = time() - ((new \App\Services\Institutions\AcademicDefaults())->thresholdsForUser($user)['inactiveDays'] * 86400);

        $courses = [];

        foreach ($sections as $section) {
            $offeringId = (int) $section['offering_id'];
            $last = $lastActivity[$offeringId] ?? null;

            if ($last !== null && strtotime($last) >= $cutoff) {
                continue;
            }

            $courses[] = [
                'offering_id'  => $offeringId,
                'slug'         => url_title($section['course_title'], '-', true),
                'course_code'  => $section['course_code'],
                'section_code' => $section['section_code'],
                'last_activity' => $last !== null ? $this->describeEditedAt($last) : 'No activity yet',
            ];
        }

        usort($courses, static fn (array $a, array $b) => $a['last_activity'] <=> $b['last_activity']);

        return ['courses' => $courses];
    }

    /**
     * The chairperson dashboard's "Needs Attention": overdue grading,
     * at-risk students and quiet courses in one prioritized list instead
     * of three separate cards of mismatched length. Reuses
     * getGradingQueueData()/getAtRiskStudentsData()/getInactiveCoursesData()
     * rather than re-deriving any of it, so this can never disagree with
     * what those same definitions say elsewhere on the dashboard.
     *
     * Grading leads (it's the one with a clear next action), then at-risk
     * students, then quiet courses — each group keeps its own method's
     * ordering (oldest-waiting first, longest-silent first). Not capped —
     * the widget itself scrolls internally (same as every other dashboard
     * card with a longer list), so nothing is silently hidden.
     */
    protected function getNeedsAttentionData(User $user): array
    {
        $items = [];

        foreach ($this->getGradingQueueData($user)['queue'] as $item) {
            $items[] = [
                'kind' => 'grading',
                'offering_id' => $item['offering_id'],
                'slug' => $item['slug'],
                'assessment_id' => $item['assessment_id'],
                'title' => $item['course_code'] . ' ' . $item['section_code'] . ' — ' . $item['title'],
                'subtitle' => $item['waiting_days'] <= 1 ? 'Since yesterday' : $item['waiting_days'] . ' days waiting',
                'badge' => $item['ungraded'] . ' to grade',
            ];
        }

        foreach ($this->getAtRiskStudentsData($user)['students'] as $student) {
            $items[] = [
                'kind' => 'at_risk',
                'offering_id' => $student['offering_id'],
                'slug' => $student['slug'],
                'student_id' => $student['student_id'],
                'title' => $student['name'],
                'subtitle' => $student['section'] . ' · Last seen ' . $student['last_active'],
                'badge' => $student['reason'] === 'inactive' ? 'Inactive' : 'Behind',
            ];
        }

        foreach ($this->getInactiveCoursesData($user)['courses'] as $course) {
            $items[] = [
                'kind' => 'inactive',
                'offering_id' => $course['offering_id'],
                'slug' => $course['slug'],
                'title' => $course['course_code'] . ' ' . $course['section_code'],
                'subtitle' => 'Last activity: ' . $course['last_activity'],
                'badge' => 'Needs a look',
            ];
        }

        return ['items' => $items];
    }

    /**
     * The chairperson's own recent actions in the program — same
     * `course.chairperson_action` entries ChairpersonCourseAudit writes,
     * read back through AuditLogger's own redaction-at-write-time
     * guarantee (nothing to re-redact here).
     */
    protected function getAuditHighlightsData(User $user): array
    {
        $rows = $this->auditLogModel
            ->where('actor_user_id', $user->id)
            ->where('action', 'course.chairperson_action')
            ->orderBy('created_at', 'DESC')
            ->limit(8)
            ->find();

        $offerings = [];

        foreach ($this->chairpersonSections($user) as $section) {
            $offerings[(int) $section['offering_id']] = $section;
        }

        $entries = [];

        foreach ($rows as $row) {
            $offeringId = $row['target_id'] !== null ? (int) $row['target_id'] : null;
            $offering = $offeringId !== null ? ($offerings[$offeringId] ?? null) : null;

            $new = json_decode((string) ($row['new_values'] ?? ''), true);
            $method = is_array($new) ? ($new['method'] ?? null) : null;

            $entries[] = [
                'id'          => (int) $row['id'],
                'offering_id' => $offeringId,
                'slug'        => $offering !== null ? url_title($offering['course_title'], '-', true) : null,
                'course_code' => $offering['course_code'] ?? null,
                'section_code' => $offering['section_code'] ?? null,
                'action'      => self::describeAuditMethod($method),
                'when'        => $this->describeEditedAt($row['created_at']),
            ];
        }

        return ['entries' => $entries];
    }

    /** The HTTP verb ChairpersonCourseAudit recorded, as a plain-language verb for the widget. */
    private static function describeAuditMethod(?string $method): string
    {
        return match ($method) {
            'POST'  => 'Created something',
            'PATCH', 'PUT' => 'Updated something',
            'DELETE' => 'Deleted something',
            default => 'Made a change',
        };
    }

    /**
     * Every assessment across the instructor's own sections with ungraded
     * work waiting on it — reuses AssessmentOverviewService's per-attempt
     * "toGrade"/"waitingSince" computation (same one behind the Assessments
     * tab's "To Grade" metric) so this never disagrees with that tab, and
     * stays offering-scoped rather than aggregating a whole course.
     */
    protected function getGradingQueueData(User $user): array
    {
        $sections = $this->scopedSections($user);

        $overdueAfter = (new \App\Services\Institutions\AcademicDefaults())->thresholdsForUser($user)['overdueGradingDays'];

        if ($sections === []) {
            return ['queue' => [], 'overdue_after' => $overdueAfter];
        }

        $overviewService = new AssessmentOverviewService();

        $queue = [];

        foreach ($sections as $section) {

            $offeringId = (int) $section['offering_id'];

            $overview = $overviewService->build($user, $offeringId, (int) $section['course_id']);

            foreach ($overview['assessments'] as $assessment) {

                $toGrade = (int) ($assessment['section']['toGrade'] ?? 0);

                if ($toGrade <= 0 || ($assessment['status'] ?? null) === 'Archived') {
                    continue;
                }

                $waitingSince = $assessment['section']['waitingSince'] ?? null;

                $queue[] = [
                    'assessment_id' => (int) $assessment['id'],
                    'offering_id' => $offeringId,
                    'slug' => url_title($section['course_title'], '-', true),
                    'course_code' => $section['course_code'],
                    'section_code' => $section['section_code'],
                    'title' => $assessment['title'],
                    'type' => strtolower((string) ($assessment['assessment_type'] ?? '')),
                    'ungraded' => $toGrade,
                    'submitted' => (int) ($assessment['section']['submitted'] ?? 0),
                    'waiting_days' => $waitingSince !== null ? max(0, (int) floor((time() - $waitingSince) / 86400)) : 0,
                ];

            }

        }

        usort($queue, static fn (array $a, array $b) => $b['waiting_days'] <=> $a['waiting_days']);

        return ['queue' => $queue, 'overdue_after' => $overdueAfter];
    }

    public function getAcademicTerm(User $user): array
    {
        $institutionId = $this->institutionUserModel
            ->retrieveInstitutionId($user->id);

        if ($institutionId === null) {
            return [];
        }

        return $this->academicTermModel->retrieveActiveAcademicTerm($institutionId);
    }

    /** The instructor's active sections, resolved once and reused. */
    protected function instructorSections(User $user): array
    {
        return $this->instructorSections ??= $this->instructorAssignmentModel
            ->retrieveInstructorSections($user->id);
    }

    /**
     * Every active offering across every department the chairperson
     * chairs, resolved once and reused — the same "sections" shape
     * instructorSections() returns, so widgets built for one role don't
     * need their own copy for the other.
     */
    protected function chairpersonSections(User $user): array
    {
        return $this->chairpersonSections ??= $this->chairpersonAssignmentModel
            ->retrieveChairedCourseOfferings($user->id);
    }

    /** Which "my courses" list a role-agnostic widget should scope itself to. */
    protected function scopedSections(User $user): array
    {
        $as = \App\Services\Courses\CourseService::listRole($user);

        if ($as === 'instructor') {
            return $this->instructorSections($user);
        }

        if ($as === 'chairperson') {
            return $this->chairpersonSections($user);
        }

        return [];
    }

    protected function getAtRiskStudentsData(User $user): array
    {
        $sections = $this->scopedSections($user);

        if ($sections === []) {
            return ['students' => []];
        }

        $labels = [];
        $slugs = [];

        foreach ($sections as $section) {
            $offeringId = (int) $section['offering_id'];
            $labels[$offeringId] = $section['course_code'] . ' - ' . $section['section_code'];
            $slugs[$offeringId] = url_title($section['course_title'], '-', true);
        }

        // Who counts as at risk is decided by RosterRiskService, shared with
        // the course Overview; this only shapes it for the widget.
        $students = $this->rosterRiskService->atRisk(array_keys($labels));
        // One lookup for the whole list; the rows are links, so the avatar is a plain, gated picture.
        $avatars = (new \App\Services\Profiles\AvatarData())->forViewer($user, array_map('intval', array_column($students, 'student_id')));

        return [
            'students' => array_map(fn (array $student) => [
                'avatar'      => $avatars[(int) $student['student_id']] ?? null,
                'name'        => $student['name'],
                'student_id'  => $student['student_id'],
                'offering_id' => $student['offering_id'],
                'slug'        => $slugs[$student['offering_id']] ?? '',
                'section'     => $labels[$student['offering_id']] ?? '',
                'progress'    => $student['progress'],
                'last_active' => $this->describeLastActive($student['days_since']),
                'reason'      => $student['reason'],
            ], $students),
        ];
    }

    protected function getTeachingLoadData(User $user): array
    {
        $sections = $this->instructorSections($user);

        if ($sections === []) {
            return ['sections' => []];
        }

        $blocks = $this->courseScheduleModel->groupByOffering(
            $this->courseScheduleModel->retrieveForOfferings(
                array_column($sections, 'offering_id')
            )
        );

        $shaped = [];

        foreach ($sections as $section) {
            $offeringId = (int) $section['offering_id'];
            $block = $blocks[$offeringId] ?? null;

            $shaped[] = [
                'offering_id' => $offeringId,
                'slug' => url_title($section['course_title'], '-', true),
                'course_code' => $section['course_code'],
                'section_code' => $section['section_code'],
                'course_title' => $section['course_title'],
                'enrolled' => (int) $section['enrolled'],
                'capacity' => (int) $section['capacity'],
                'schedule' => $block['schedule'] ?? 'No schedule set',
                'room' => $block['room'] ?? '--',
            ];
        }

        return ['sections' => $shaped];
    }

    /**
     * My sections (H6): Teaching Load's rows, each with its class progress, the average of that section's module
     * completions as Class Progress works them out (null while it has no students or published items).
     */
    protected function getMySectionsData(User $user): array
    {
        $sections = $this->getTeachingLoadData($user)['sections'];

        if ($sections === []) {
            return ['sections' => []];
        }

        $completion = [];

        foreach ($this->getClassProgressData($user)['progress'] as $row) {
            // A module with nothing published in it yet has nothing to finish: it does not pull the average down.
            $modules = array_column(array_filter($row['modules'], static fn (array $m): bool => $m['items'] > 0), 'completion');

            if ($modules !== []) {
                $completion[$row['offering_id']] = (int) round(array_sum($modules) / count($modules));
            }
        }

        foreach ($sections as &$section) {
            $section['completion'] = $completion[$section['offering_id']] ?? null;
        }
        unset($section);

        return ['sections' => $sections];
    }

    protected function getClassProgressData(User $user): array
    {
        $sections = $this->instructorSections($user);

        if ($sections === []) {
            return ['progress' => []];
        }

        $offeringIds = array_column($sections, 'offering_id');

        $rosters = [];

        foreach ($sections as $section) {
            $rosters[(int) $section['offering_id']] = (int) $section['enrolled'];
        }

        $byOffering = [];

        foreach ($this->courseModuleModel->retrieveModuleProgress($offeringIds) as $module) {
            $offeringId = (int) $module['offering_id'];

            $roster = $rosters[$offeringId] ?? 0;
            $items = (int) $module['item_count'];

            // Every enrolled student must clear every published item for 100%.
            $denominator = $roster * $items;

            $byOffering[$offeringId][] = [
                'title' => $module['title'],
                'items' => $items,
                'completion' => $denominator > 0
                    ? (int) round((int) $module['completed_count'] / $denominator * 100)
                    : 0,
            ];
        }

        $progress = [];

        foreach ($sections as $section) {
            $offeringId = (int) $section['offering_id'];

            // An empty roster would render every module at 0%, which reads as
            // a failing cohort rather than an unenrolled section.
            if (empty($byOffering[$offeringId]) || ($rosters[$offeringId] ?? 0) === 0) {
                continue;
            }

            $progress[] = [
                'offering_id' => $offeringId,
                'course_code' => $section['course_code'],
                'section_code' => $section['section_code'],
                'modules' => $byOffering[$offeringId],
            ];
        }

        return ['progress' => $progress];
    }

    protected function getContentStatusData(User $user): array
    {
        $sections = $this->instructorSections($user);

        if ($sections === []) {
            return ['drafts' => []];
        }

        $offeringIds = array_column($sections, 'offering_id');

        $codes = [];
        $slugs = [];

        foreach ($sections as $section) {
            $offeringId = (int) $section['offering_id'];
            $codes[$offeringId] = $section['course_code'] . (!empty($section['section_code']) ? ' - ' . $section['section_code'] : '');
            $slugs[$offeringId] = url_title($section['course_title'], '-', true);
        }

        $drafts = [];

        $sources = [
            'Module' => $this->courseModuleModel->retrieveDrafts($offeringIds),
            'Unit' => $this->learningUnitModel->retrieveDrafts($offeringIds),
            'Item' => $this->learningItemModel->retrieveDrafts($offeringIds),
        ];

        foreach ($sources as $type => $rows) {
            foreach ($rows as $row) {

                $offeringId = (int) $row['offering_id'];

                $drafts[] = [
                    'id' => (int) $row['content_id'],
                    'module_id' => (int) ($row['module_id'] ?? $row['content_id']),
                    'offering_id' => $offeringId,
                    'slug' => $slugs[$offeringId] ?? '',
                    'course_code' => $codes[$offeringId] ?? '',
                    'title' => $row['title'],
                    'type' => $type,
                    'items' => (int) ($row['child_count'] ?? 0),
                    'detail' => $type === 'Item' ? ucfirst((string) $row['item_type']) : null,
                    'updated' => $row['updated_at'] ? date('M d', strtotime((string) $row['updated_at'])) : '',
                    'sort_key' => strtotime((string) $row['updated_at']),
                ];
            }
        }

        usort($drafts, static fn ($a, $b) => $b['sort_key'] <=> $a['sort_key']);

        return [
            'drafts' => array_map(
                static function (array $draft): array {
                    unset($draft['sort_key']);

                    return $draft;
                },
                $drafts
            ),
        ];
    }

    protected function describeLastActive(?int $days): string
    {
        if ($days === null) {
            return 'never';
        }

        if ($days <= 0) {
            return 'today';
        }

        if ($days === 1) {
            return 'yesterday';
        }

        return $days . ' days ago';
    }

    protected function describeEditedAt(?string $timestamp): string
    {
        if ($timestamp === null) {
            return 'unknown';
        }

        $days = (int) ((time() - strtotime($timestamp)) / 86400);

        if ($days <= 0) {
            return 'today';
        }

        if ($days === 1) {
            return 'Yesterday';
        }

        if ($days < 7) {
            return $days . ' days ago';
        }

        return date('M d', strtotime($timestamp));
    }
}
