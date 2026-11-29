<?php

namespace App\Controllers\Calendar;

use App\Controllers\BaseController;
use App\Services\Auth\ActingRole;
use App\Services\Auth\RolePermissions;
use App\Services\Auth\RolesHeld;
use App\Services\Calendar\CalendarEventService;
use App\Services\Courses\CourseAbilities;
use App\Services\Navigation\PageBlocks;
use App\Services\Parents\ParentAccessService;
use App\Services\Parents\ParentCalendarEvents;
use App\Services\Parents\ParentPortal;
use App\Services\Subscriptions\PlanLimits;
use App\Models\Assessments\AssessmentTypeModel;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\Shield\Entities\User;

class CalendarController extends BaseController
{
    protected CalendarEventService $calendarEventService;

    protected AssessmentTypeModel $assessmentTypeModel;

    public function __construct()
    {
        $this->calendarEventService = new CalendarEventService();
        $this->assessmentTypeModel = new AssessmentTypeModel();
    }

    /**
     * The one Calendar page (D28): the events of every role the person holds, for the current month; switching
     * view or navigating months is client-side, backed by all() below. A chip per source hides or shows its
     * events. Adding and editing stay those of one role (the highest of chairperson, instructor, student, as
     * their old page was), through that role's own API; a parent with no other role only looks.
     */
    public function index(): string
    {
        $user    = auth()->user();
        $sources = $this->sources($user);

        if ($sources === [] && RolesHeld::for($user) === ['parent']) {
            $shell = ['title' => 'Calendar', 'page' => 'calendar', 'user' => $user];

            return view($this->portalOn($user) ? 'pages/parent/not-linked' : 'pages/parent/portal-off', $shell);
        }

        $today = date('Y-m-d');
        $write = $this->writeRole($sources);

        // ?child= (a child's old calendar page) presses only that child's chip, when the child is one of theirs.
        $child = query_str('child');
        $only  = ctype_digit($child) && in_array('child-' . $child, array_column($sources, 'key'), true) ? 'child-' . $child : null;

        try {
            $data      = $this->eventsFor($user, $sources, date('Y-m-01', strtotime($today)) . ' 00:00:00', date('Y-m-t', strtotime($today)) . ' 23:59:59');
            $loadError = false;
        } catch (\Throwable $e) {
            log_message('error', 'Calendar failed to load: ' . $e->getMessage());
            $data      = ['events' => [], 'courses' => []];
            $loadError = true;
        }

        return view('pages/calendar/index', [
            'title'                  => 'Calendar',
            'page'                   => 'calendar',
            'user'                   => $user,
            'today'                  => $today,
            'events'                 => $data['events'],
            'courses'                => $data['courses'],
            'sources'                => $sources,
            'onlySource'             => $only,
            'loadError'              => $loadError,
            'assessmentTypes'        => $write === 'parent' ? [] : $this->assessmentTypeModel->where('status', 'Active')->orderBy('name')->findAll(),
            'calendarRole'           => $write,
            'calendarApiBase'        => site_url($write . '/api/calendar'),
            'calendarCoursesApiBase' => $write === 'parent' ? '' : site_url($write . '/api/courses'),
            'calendarEventsUrl'      => site_url('calendar/events'),
            // The abilities are each course's own (eventsFor), never the highest role's.
            'calendarAbilities'      => [],
            // A parent's one child names the page (no chips then to say whose it is).
            'calendarFor'            => count($sources) === 1 && $sources[0]['role'] === 'parent' ? substr($sources[0]['label'], strlen('Parent: ')) : null,
            'previousPage'           => 'dashboard',

            // The card keeps its size and the grid scrolls inside it.
            'fullHeight'             => true,
        ]);
    }

    /** JSON events of every source for a date range: what navigation on the one Calendar re-fetches. */
    public function all()
    {
        $user = auth()->user();
        $from = query_str('from');
        $to   = query_str('to');

        if (! strtotime($from) || ! strtotime($to)) {
            return $this->response->setJSON(['success' => false, 'message' => 'Invalid date range.'])->setStatusCode(400);
        }

        $sources = $this->sources($user);

        return $this->response->setJSON(['success' => true] + $this->eventsFor($user, $sources, $from, $to));
    }

    /**
     * JSON events for a date range, as the role of the area (`student/api/calendar/events`): the role API that
     * stays for scripts and old pages still open.
     */
    public function events()
    {
        $user = auth()->user();

        $from = query_str('from');

        $to = query_str('to');

        if (! strtotime($from) || ! strtotime($to)) {
            return $this->response->setJSON(['success' => false, 'message' => 'Invalid date range.'])->setStatusCode(400);
        }

        $data = $this->calendarEventService->forRange($user, $from, $to, ActingRole::forRequest($user, $this->request));

        return $this->response->setJSON(['success' => true] + $data);
    }

    /** An old per-role page (`student/calendar`, `parent/children/7/calendar`, `instructor/schedule`): moved for good, query kept. */
    public function legacy(string $page): RedirectResponse
    {
        $query = http_build_query((array) $this->request->getGet());

        return redirect()->to(site_url($page) . ($query === '' ? '' : '?' . $query))->setStatusCode(301);
    }

    /** A child's old calendar page (`parent/children/7/calendar`): the one Calendar with that child's chip the one pressed. */
    public function legacyChild(int $studentId): RedirectResponse
    {
        $query = http_build_query(['child' => $studentId] + (array) $this->request->getGet());

        return redirect()->to(site_url('calendar') . '?' . $query)->setStatusCode(301);
    }

    /**
     * The sources of events, in chip order (own work first, then oversight, then a chip per child): each asks what
     * its old page asked. The role areas asked only the role; a child asks the parent area's children.view, the
     * portal being on and the link (ParentAccessService::children holds linked children only).
     *
     * @return list<array{key:string,role:string,label:string}>
     */
    private function sources(User $user): array
    {
        $sources = [];
        $parent  = null;

        foreach (PageBlocks::for($user, 'calendar') as $block) {
            if ($block['role'] === 'parent') {
                $parent ??= (new RolePermissions())->allows($user, 'children.view', 'parent') && $this->portalOn($user);

                if (! $parent) {
                    continue;
                }

                $block['label'] = 'Parent: ' . $block['label'];
            }

            $sources[] = ['key' => $block['key'], 'role' => $block['role'], 'label' => $block['label']];
        }

        return $sources;
    }

    /**
     * The page's role: a staff role offers the course forms, a parent's page offers nothing. Which course is added
     * to, or whose deadline moves, goes by that course's own role (eventsFor); reminders post here.
     */
    private function writeRole(array $sources): string
    {
        $held = array_column($sources, 'role');

        foreach (['chairperson', 'instructor', 'student'] as $role) {
            if (in_array($role, $held, true)) {
                return $role;
            }
        }

        return 'parent';
    }

    /**
     * Every source's events, each read as its role and tagged with its key (`source`). An event two roles reach
     * (a chairperson's own section) shows once, as the first source; a reminder is personal, shows once and has
     * no source, so no chip hides it. A child's events never include their reminders and name the child.
     *
     * @param list<array{key:string,role:string,label:string}> $sources
     *
     * @return array{events: list<array>, courses: list<array>} the courses of every own role, for the forms
     */
    private function eventsFor(User $user, array $sources, string $from, string $to): array
    {
        $events  = [];
        $seen    = [];
        $courses = [];
        $access  = new ParentAccessService();

        foreach ($sources as $source) {
            if ($source['role'] === 'parent') {
                $child = $access->childUser($user, (int) substr($source['key'], strlen('child-')));
                $rows  = $child === null ? [] : (new ParentCalendarEvents())->forRange($child, $from, $to)['events'];
                $name  = substr($source['label'], strlen('Parent: '));

                foreach ($rows as $row) {
                    $events[] = ['source' => $source['key'], 'course' => trim($name . ' · ' . $row['course'], ' ·')] + $row;
                }

                continue;
            }

            $data = $this->calendarEventService->forRange($user, $from, $to, $source['role']);
            $role = $source['role'];

            // D1: the course picks the role. Each course carries its role's own API, and what that role may change
            // in it (staff only), so the forms add to it and move its deadlines as that role. A course two roles
            // reach is the first source's, as its events are.
            $abilities = in_array($role, ['instructor', 'chairperson'], true) ? ['abilities' => CourseAbilities::for($user, $role)] : [];

            foreach ($data['courses'] as $course) {
                $courses[(int) $course['offering_id']] ??= $course + [
                    'role'         => $role,
                    'courses_api'  => site_url($role . '/api/courses'),
                    'calendar_api' => site_url($role . '/api/calendar'),
                ] + $abilities;
            }

            foreach ($data['events'] as $row) {
                $id = $row['kind'] . ':' . $row['id'];

                if (! isset($seen[$id])) {
                    $seen[$id] = true;
                    $events[]  = ['source' => $row['kind'] === 'reminder' ? null : $source['key']] + $row;
                }
            }
        }

        usort($events, static fn (array $a, array $b): int => $a['date'] <=> $b['date']);

        return ['events' => $events, 'courses' => array_values($courses)];
    }

    private function portalOn(User $user): bool
    {
        return (new ParentPortal())->enabled((new PlanLimits())->institutionOf((int) $user->id));
    }
}
