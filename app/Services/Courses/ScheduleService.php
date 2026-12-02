<?php

namespace App\Services\Courses;

use App\Models\Courses\CourseScheduleModel;

use CodeIgniter\Shield\Entities\User;

/**
 * A person's own weekly timetable — every class they're enrolled in
 * (student) or teach (instructor), across every course. Own page, not a
 * course tab, the same reasoning as the Calendar: a schedule is personal,
 * not scoped to one offering.
 *
 * Rendered as a static weekly grid (day columns x time rows) — nothing on
 * this page fetches or switches views the way the Calendar feature does;
 * it's one fixed picture of a person's week, built once per request.
 *
 * The grid math lives here rather than in the view: each class gets a
 * `row_start`/`row_span` in half-hour units relative to the week's own
 * busiest span (earliest start to latest end, rounded to the hour), so the
 * view only has to place a div at `grid-row: {row_start} / span {row_span}`
 * — no time arithmetic in PHP-in-HTML.
 */
class ScheduleService
{
    protected const DAYS = ['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'];

    protected const DAY_LABELS = [
        'mon' => 'Monday', 'tue' => 'Tuesday', 'wed' => 'Wednesday', 'thu' => 'Thursday',
        'fri' => 'Friday', 'sat' => 'Saturday', 'sun' => 'Sunday',
    ];

    /** Grid row unit, in minutes. Every seeded class lands on the hour or half-hour. */
    protected const ROW_MINUTES = 30;

    /** The default visible day, 7 AM to 7 PM. Classes outside it widen the axis. */
    protected const DEFAULT_START_MINUTES = 7 * 60;

    protected const DEFAULT_END_MINUTES = 19 * 60;

    protected CourseService $courseService;

    protected CourseScheduleModel $courseScheduleModel;

    public function __construct()
    {
        $this->courseService = new CourseService();
        $this->courseScheduleModel = new CourseScheduleModel();
    }

    /** Everything the view needs — the controller renders it, same split as CalendarController. */
    public function forUser(User $user, ?string $asRole = null): array
    {
        $active = $asRole ?? \App\Services\Auth\ActingRole::current($user);

        $role = match (true) {
            in_array($active, ['instructor', 'chairperson'], true) => $active,
            $active === 'student'         => 'student',
            $user->inGroup('instructor')  => 'instructor',
            $user->inGroup('chairperson') => 'chairperson',
            default                       => 'student',
        };

        return $this->forRoles($user, [$role]);
    }

    /**
     * One timetable for several roles (D28): each role's classes read as that role, tagged with it (`source`) for
     * the role chips. A class two roles reach (a chairperson who teaches in their program) shows once, as the
     * first role listed.
     *
     * @param list<string> $roles in display order
     */
    public function forRoles(User $user, array $roles): array
    {
        $classes       = [];
        $seen          = [];
        $hasAnyCourses = false;

        foreach ($roles as $role) {
            $courses       = $this->courseService->getCourseOfferings($user, false, $role);
            $hasAnyCourses = $hasAnyCourses || $courses !== [];

            foreach ($this->collectClasses($role, $courses) as $class) {
                $key = $class['offering_id'] . '|' . $class['day'] . '|' . $class['start_minutes'];

                if (! isset($seen[$key])) {
                    $seen[$key] = true;
                    $classes[]  = $class + ['source' => $role];
                }
            }
        }

        $today = strtolower(date('D')); // 'Mon' -> 'mon', matches day_of_week exactly

        $grid = $this->buildGrid($classes);

        return [
            'user'      => $user,
            'role'      => $roles[0] ?? 'student',
            'roles'     => $roles,
            'today'     => $today,
            'todayLabel' => self::DAY_LABELS[$today] . ', ' . date('F j'),
            'days'      => self::DAYS,
            'dayLabels' => self::DAY_LABELS,
            'grid'      => $grid,
            'weekDates' => $this->weekDates(),
            'weekLabel' => $this->weekLabel(),
            'sessionCount' => count($classes),
            'classHours'   => $this->classHours($classes),
            'hasAnyCourses' => $hasAnyCourses,
            'hasAnyClasses' => $classes !== [],
        ];
    }

    /** The current week's day-of-month per day key, Monday first: ['mon' => 2, 'tue' => 3, ...]. */
    protected function weekDates(): array
    {
        $monday = strtotime('monday this week');
        $dates = [];

        foreach (self::DAYS as $i => $day) {
            $dates[$day] = (int) date('j', strtotime("+{$i} days", $monday));
        }

        return $dates;
    }

    /** "Nov 2 – 8", or "Oct 27 – Nov 2" when the week crosses a month. */
    protected function weekLabel(): string
    {
        $monday = strtotime('monday this week');
        $sunday = strtotime('+6 days', $monday);

        return date('M j', $monday) . ' – ' . (date('n', $monday) === date('n', $sunday) ? date('j', $sunday) : date('M j', $sunday));
    }

    /** Total weekly class time in hours, one decimal at most ("6", "4.5"). */
    protected function classHours(array $classes): float
    {
        $minutes = array_sum(array_map(static fn (array $c) => $c['end_minutes'] - $c['start_minutes'], $classes));

        return round($minutes / 60, 1);
    }

    /**
     * Every meeting block this person has, flat — day, time and which
     * course/section it belongs to. Grid placement is computed afterwards,
     * once the full list's time range is known.
     *
     * @return list<array>
     */
    protected function collectClasses(string $role, array $courses): array
    {
        $offeringIds = array_column($courses, 'offering_id');

        if ($offeringIds === []) {
            return [];
        }

        $labels = [];

        foreach ($courses as $course) {

            $labels[(int) $course['offering_id']] = [
                'course_code'  => $course['course_code'],
                'course_title' => $course['course_title'],
                'section_code' => $course['section_code'],
                'slug'         => url_title((string) $course['course_title'], '-', true),
            ];

        }

        $classes = [];

        foreach ($this->courseScheduleModel->retrieveForOfferings($offeringIds) as $row) {

            $day = $row['day_of_week'];

            if (! in_array($day, self::DAYS, true)) {
                continue; // an unknown day_of_week value shouldn't crash the page
            }

            $offeringId = (int) $row['offering_id'];

            $label = $labels[$offeringId] ?? null;

            if ($label === null) {
                continue; // a block for an offering not in $courses isn't this person's to see
            }

            $classes[] = [
                'day'          => $day,
                'offering_id'  => $offeringId,
                'course_code'  => $label['course_code'],
                'course_title' => $label['course_title'],
                'section_code' => $label['section_code'],
                'url'          => site_url($role . '/courses/' . $offeringId . '/' . $label['slug']),
                'start_minutes' => $this->toMinutes($row['start_time']),
                'end_minutes'   => $this->toMinutes($row['end_time']),
                'time'         => date('g:i A', strtotime($row['start_time']))
                    . ' – ' . date('g:i A', strtotime($row['end_time'])),
                'room'         => (string) ($row['room'] ?? ''),
                'mode'         => match ($row['delivery_mode']) {
                    'online' => 'Online',
                    'hybrid' => 'Hybrid',
                    default  => 'On-site',
                },
            ];

        }

        return $classes;
    }

    /**
     * The grid itself: a shared time axis (7 AM to 7 PM, widened to the
     * earliest start / latest end when a class falls outside, rounded out
     * to the hour) in ROW_MINUTES-sized rows, the hour labels
     * to run down the side of it, and every class positioned on it with a
     * day column (1-7, Monday first) and a row_start/row_span pair.
     *
     * @return array{total_rows: int, hour_marks: list<array{row: int, label: string}>, by_day: array<string, list<array>>}
     */
    protected function buildGrid(array $classes): array
    {
        if ($classes === []) {
            return ['total_rows' => 0, 'hour_marks' => [], 'by_day' => array_fill_keys(self::DAYS, []), 'start_minutes' => 0, 'end_minutes' => 0];
        }

        // The axis always covers the default day, and grows past it when a class starts earlier or ends later.
        $startMinutes = (int) floor(min(self::DEFAULT_START_MINUTES, ...array_column($classes, 'start_minutes')) / 60) * 60;

        $endMinutes = (int) ceil(max(self::DEFAULT_END_MINUTES, ...array_column($classes, 'end_minutes')) / 60) * 60;

        $totalRows = (int) (($endMinutes - $startMinutes) / self::ROW_MINUTES);

        $hourMarks = [];

        for ($minute = $startMinutes; $minute < $endMinutes; $minute += 60) {

            $hourMarks[] = [
                'row'   => (int) (($minute - $startMinutes) / self::ROW_MINUTES) + 1,
                'label' => date('g A', strtotime('00:00:00') + $minute * 60),
            ];

        }

        $byDay = array_fill_keys(self::DAYS, []);

        foreach ($classes as $class) {

            $class['column'] = array_search($class['day'], self::DAYS, true) + 1;

            $class['row_start'] = (int) (($class['start_minutes'] - $startMinutes) / self::ROW_MINUTES) + 1;

            $class['row_span'] = max(1, (int) (($class['end_minutes'] - $class['start_minutes']) / self::ROW_MINUTES));

            $byDay[$class['day']][] = $class;

        }

        return [
            'total_rows'    => $totalRows,
            'hour_marks'    => $hourMarks,
            'by_day'        => $byDay,
            'start_minutes' => $startMinutes,
            'end_minutes'   => $endMinutes,
        ];
    }

    /** "09:30:00" -> 570 (minutes since midnight). */
    protected function toMinutes(string $time): int
    {
        [$hours, $minutes] = array_map('intval', explode(':', $time));

        return $hours * 60 + $minutes;
    }
}
