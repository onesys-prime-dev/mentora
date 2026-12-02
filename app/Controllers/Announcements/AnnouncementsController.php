<?php

declare(strict_types=1);

namespace App\Controllers\Announcements;

use App\Controllers\BaseController;
use App\Models\Assignments\InstructorAssignmentModel;
use App\Models\Courses\AnnouncementModel;
use App\Models\Courses\EnrollmentModel;
use App\Services\Admin\PlatformSettings;
use App\Services\Auth\RolePermissions;
use App\Services\Auth\RolesHeld;
use App\Services\Courses\ChairpersonAccessService;
use App\Services\Courses\CollegeAnnouncementService;
use App\Services\Courses\DeanAccessService;
use App\Services\Institutions\InstitutionAnnouncement;
use App\Services\Profiles\AvatarData;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\Shield\Entities\User;

/**
 * The one Announcements page (D31): every announcement that reaches this person, at four levels and in this
 * order: the platform's, the institution's, their college's and their courses' (the courses of every role they
 * hold, each opening in that role's area). A dean who may announce (college.announce) also has "Posted": the
 * college's announcements, to edit or end. "New announcement" offers each level the person may post at today:
 * a course they manage (announcements.manage as its role) and their college. Posting stays on each level's own
 * route (R26). A level with nothing to say is shown as such rather than left out, so the order is always the same.
 */
class AnnouncementsController extends BaseController
{
    private const COURSE_LIMIT = 30;

    /** The roles whose courses reach this page, own work first (D25), then oversight. */
    private const COURSE_ROLES = ['instructor', 'student', 'chairperson'];

    public function index(): string
    {
        $user        = auth()->user();
        $held        = RolesHeld::for($user);
        $permissions = new RolePermissions();
        // Asked of the dean role only: another role of theirs does not open the dean's posting.
        $mayAnnounce = in_array('dean', $held, true) && $permissions->allows($user, 'college.announce', 'dean');

        $loadError   = false;
        $platform    = '';
        $institution = null;
        $college     = [];
        $courses     = [];
        $posting     = ['course' => [], 'college' => false];
        $posted      = null;
        $status      = $this->request->getGet('status') === 'ended' ? 'ended' : 'active';

        try {
            $platform    = trim((string) (new PlatformSettings())->get('announcement'));
            $institution = (new InstitutionAnnouncement())->forUser($user);
            $college     = (new CollegeAnnouncementService())->forUser($user);
            [$courses, $posting['course']] = $this->courses($user, $held, $permissions);

            if ($mayAnnounce) {
                $service = new CollegeAnnouncementService();
                $posted  = (new DeanAccessService())->collegeFor($user) === null
                    ? ['blocked' => true]
                    : ['status' => $status, 'list' => $service->listForDean($user, $status), 'scopes' => $service->scopeOptions($user)];
                $posting['college'] = ! isset($posted['blocked']);
            }

            // One lookup for the page: each author's name and avatar as this person may see them (a byline is
            // social), before the search, so typing the name shown finds the post.
            $avatars = (new AvatarData())->forViewer($user, array_values(array_unique(array_map('intval', [...array_column($college, 'created_by'), ...array_column($courses, 'author_id')]))));
            $college = array_map(static fn (array $a): array => ['author' => ($avatars[(int) $a['created_by']]['person']['name'] ?? '') ?: $a['author'], 'avatar' => $avatars[(int) $a['created_by']] ?? null] + $a, $college);
            $courses = array_map(static fn (array $c): array => ['author' => ($avatars[$c['author_id']]['person']['name'] ?? '') ?: $c['author'], 'avatar' => $avatars[$c['author_id']] ?? null] + $c, $courses);
        } catch (\Throwable $e) {
            log_message('error', 'Announcements failed to load: ' . $e->getMessage());
            $loadError = true;
        }

        // How many each level has (before any search, so typing never changes them), shown on its filter.
        $counts = [
            'platform'    => $platform !== '' ? 1 : 0,
            'institution' => $institution !== null ? 1 : 0,
            'college'     => count($college),
            'course'      => count($courses),
        ];

        if ($posted !== null) {
            $counts['posted'] = (int) ($posted['list']['counts']['active'] ?? 0);
        }

        // ?q= keeps only what mentions every word typed, in any of the levels.
        $query = mb_substr(trim(query_str('q')), 0, 100);

        if ($query !== '' && ! $loadError) {
            $has         = static function (array $parts) use ($query): bool {
                $text = mb_strtolower(implode(' ', array_map('strval', $parts)));

                foreach (preg_split('/\s+/', mb_strtolower($query)) as $word) {
                    if (! str_contains($text, $word)) {
                        return false;
                    }
                }

                return true;
            };
            $platform    = $has([$platform]) ? $platform : '';
            $institution = $institution !== null && $has([$institution]) ? $institution : null;
            $college     = array_values(array_filter($college, static fn (array $a): bool => $has([$a['title'], $a['message'], $a['author'], $a['scope_label']])));
            $courses     = array_values(array_filter($courses, static fn (array $c): bool => $has([$c['subject'], $c['code'], $c['author']])));

            if (isset($posted['list'])) {
                $posted['list']['rows'] = array_values(array_filter($posted['list']['rows'], static fn (array $a): bool => $has([$a['title'], $a['message'], $a['scope_label']])));
            }
        }

        // One level at a time, chosen by ?level=; without a valid one, a dean's own posts, else the first level that has something.
        $level = query_str('level');

        if (! isset($counts[$level])) {
            $level = $posted !== null ? 'posted' : (array_key_first(array_filter($counts)) ?? 'platform');
        }

        // The college choice of "New announcement" opens the college form at once.
        if (isset($posted['scopes']) && $level === 'posted') {
            $posted['autoOpen'] = $this->request->getGet('new') === 'college';
        }

        return view('pages/announcements/index', [
            'level'        => $level,
            'query'        => $query,
            'counts'       => $counts,
            'title'        => 'Announcements',
            'page'         => 'announcements',
            'user'         => $user,
            'platform'     => $platform,
            'institution'  => $institution,
            'college'      => $college,
            'courses'      => $courses,
            'posting'      => $posting,
            'posted'       => $posted,
            'loadError'    => $loadError,
            'flashToasts'  => true,
            'previousPage' => 'dashboard',
        ]);
    }

    /** The old pages ({student,instructor,chairperson}/announcements) come here with the same filters. */
    public function legacy(): RedirectResponse
    {
        $query = http_build_query((array) $this->request->getGet());

        return redirect()->to(site_url('announcements') . ($query === '' ? '' : '?' . $query))->setStatusCode(301);
    }

    /** The dean's old page opens "Posted"; its Showing/Ended filter (`tab`) is `status` now. */
    public function legacyDean(): RedirectResponse
    {
        $query = (array) $this->request->getGet();
        $ended = ($query['tab'] ?? null) === 'ended';
        unset($query['tab'], $query['level']);

        return redirect()->to(site_url('announcements') . '?' . http_build_query(['level' => 'posted'] + ($ended ? ['status' => 'ended'] : []) + $query))->setStatusCode(301);
    }

    /**
     * The latest posts in the courses this person is in, through every role they hold, newest first; and the
     * courses they may post in (announcements.manage, asked of the role the course gives them).
     *
     * @param list<string> $held
     *
     * @return array{0: list<array<string, mixed>>, 1: list<array{label: string, url: string}>}
     */
    private function courses(User $user, array $held, RolePermissions $permissions): array
    {
        $by       = [];
        $postable = [];

        foreach (self::COURSE_ROLES as $role) {
            if (! in_array($role, $held, true)) {
                continue;
            }

            $offerings = match ($role) {
                'student'    => (new EnrollmentModel())->retrieveStudentCourseOfferings((int) $user->id),
                'instructor' => (new InstructorAssignmentModel())->retrieveInstructorSections((int) $user->id),
                default      => (new ChairpersonAccessService())->offeringsFor($user),
            };
            $canPost = $role !== 'student' && $permissions->allows($user, 'announcements.manage', $role);

            foreach ($offerings as $offering) {
                $id = (int) $offering['offering_id'];

                // A course reached through two roles is read in the first (own work before oversight).
                $by[$id] ??= $offering + ['area' => $role, 'slug' => url_title((string) $offering['course_title'], '-', true)];

                // It is offered for posting by the first of those roles that may post, in that role's composer.
                if ($canPost && ! isset($postable[$id])) {
                    $postable[$id] = [
                        'label' => trim($offering['course_code'] . ' ' . $offering['section_code']) . ' · ' . $offering['course_title'],
                        'url'   => site_url("{$role}/courses/{$id}/{$by[$id]['slug']}/announcements"),
                    ];
                }
            }
        }

        if ($by === []) {
            return [[], []];
        }

        $out = [];

        foreach ((new AnnouncementModel())->retrieveForOfferings(array_keys($by), self::COURSE_LIMIT) as $row) {
            $offering = $by[(int) $row['offering_id']] ?? null;

            if ($offering === null) {
                continue;
            }

            $out[] = [
                'id'         => (int) $row['id'],
                'author_id'  => (int) $row['author_id'],
                'subject'    => (string) $row['subject'],
                'author'     => trim((string) $row['author_name']) !== '' ? trim((string) $row['author_name']) : 'Instructor',
                'created_at' => (string) $row['created_at'],
                'code'       => trim($offering['course_code'] . ' ' . $offering['section_code']),
                'url'        => site_url("{$offering['area']}/courses/" . (int) $row['offering_id'] . '/' . $offering['slug'] . '/announcements'),
            ];
        }

        return [$out, array_values($postable)];
    }
}
