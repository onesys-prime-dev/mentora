<?php

namespace App\Controllers\Dashboard;

use App\Controllers\BaseController;
use App\Models\Users\UserProfileModel;
use App\Services\Admin\Impersonation;
use App\Services\Auth\ActingRole;
use App\Services\Auth\RolePermissions;
use App\Services\Auth\RolesHeld;
use App\Services\Courses\DeanDashboardService;
use App\Services\Dashboard\DashboardLayout;
use App\Services\Dashboard\DashboardService;
use App\Services\Dashboard\MonitorSummary;
use App\Services\Dashboard\NeedsYou;
use App\Services\Institutions\InstitutionHome;
use App\Services\Parents\ParentAccessService;
use App\Services\Parents\ParentDashboardService;
use App\Services\Parents\ParentPortal;
use App\Services\Subscriptions\PlanLimits;
use App\Services\Users\UserFilters;
use CodeIgniter\Shield\Entities\User;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\HTTP\ResponseInterface;
use InvalidArgumentException;

/**
 * The one home at `/` for every mix of roles (D22): a profile card listing every role held, the top role's section
 * in the rail, "Needs you" in the middle and the other roles' sections highest first. Each section reuses that
 * role's old dashboard widgets, its data and markup worked out as that role (ActingRole::within). The system
 * administrator with no institution role keeps the Administration home.
 */
class DashboardController extends BaseController
{
    /** How many "Needs you" items the home shows; the rest are on /needs-you. */
    public const NEEDS_LIMIT = 7;

    /** The dean card's facts (DeanDashboardService::facts), handed to "Needs you" so the college is read once on the home. */
    private ?array $deanFacts = null;

    /**
     * Each role's widgets on the home: partial => DashboardService slug, the first one its lead (the rail for the
     * top role). No quick access: the header's launcher carries every tool (D23).
     */
    public const WIDGETS = [
        'student'     => ['key-metrics' => 'key-metrics', 'my-courses' => 'my-courses', 'announcements' => 'announcements', 'reminders' => 'reminders'],
        // Announcements first: on a one-role home the first card goes to the narrow rail, My sections needs the wide column.
        'instructor'  => ['announcements' => 'announcements', 'my-sections' => 'my-sections'],
        'chairperson' => ['monitor-summary' => 'monitor-summary', 'chairperson/instructor-workload' => 'instructor-workload', 'chairperson/announcements' => 'announcements', 'chairperson/audit-highlights' => 'audit-highlights'],
    ];

    /** The section names (and phone tabs): the role's label, the administrator's section is "Institution" (D8). */
    public static function label(string $role): string
    {
        return $role === 'institutional_admin' ? 'Institution' : UserFilters::ROLE_LABELS[$role];
    }

    public function index(): string|RedirectResponse|ResponseInterface
    {
        if (! auth()->loggedIn()) {
            return redirect()->to('/login');
        }

        $user  = auth()->user();
        $roles = RolesHeld::for($user);

        if ($roles === []) {
            // The system administrator's own home; anyone else is in no usable group.
            return $user->inGroup('admin')
                ? redirect()->to('/admin/dashboard')
                : $this->response->setStatusCode(403)->setBody('Your account does not have a role that can use this site yet.');
        }

        $service  = new DashboardService();
        $sections = [];
        $readOnly = Impersonation::active();
        // Edit mode (D3) is the person's own; never while viewing as them.
        $editing = ! $readOnly && $this->request->getGet('edit') === '1';
        // shortcut: hidden cards still load their data (dropped in arrange()); skip their attempt() if the home gets slow.
        [$order, $hidden] = DashboardLayout::state($user);

        foreach ($roles as $role) {
            $widgets         = ActingRole::within($role, fn (): array => $this->widgets($role, $user, $service));
            $sections[$role] = $this->arrange($role, $widgets, $order, $hidden, $editing);
        }

        $needs = NeedsYou::shared($user, $this->deanFacts);

        return view('pages/home/index', [
            'title'         => 'Home',
            'page'          => 'dashboard',
            'user'          => $user,
            'roles'         => $roles,
            'sections'      => $sections,
            'needs'         => ['items' => array_slice($needs['items'], 0, self::NEEDS_LIMIT), 'total' => $needs['total']],
            'profile'       => (new UserProfileModel())->retrieveUserProfile($user) ?? [],
            'academic_term' => $service->getAcademicTerm($user),
            // View as (D9): the home shows what the person sees, with nothing to change.
            'readOnly'      => $readOnly,
            'editing'       => $editing,
            // The phone tab to open on (edit mode comes back on the tab of the card just changed).
            'tab'           => in_array($this->request->getGet('tab'), $roles, true) ? $this->request->getGet('tab') : 'needs',
            // Pinned to the viewport from lock: up; the columns scroll inside.
            'fullHeight'    => true,
        ]);
    }

    /** Everything that waits on this person, uncapped (the home's "See all"). */
    public function needsYou(): string|RedirectResponse
    {
        $user = auth()->user();

        // Only the home's people have a list (the system administrator's home is the Administration area).
        if (RolesHeld::for($user) === []) {
            return redirect()->to('/');
        }

        return view('pages/home/needs-you', [
            'title'        => 'Needs you',
            'page'         => 'needs-you',
            'user'         => $user,
            'needs'        => NeedsYou::shared($user),
            'previousPage' => 'dashboard',
        ]);
    }

    /** An old role dashboard (`student/dashboard`, `dean`, ...): the one home. Its route filter still refuses first. */
    public function legacy(): RedirectResponse
    {
        return redirect()->to(site_url('/'))->setStatusCode(301);
    }

    /**
     * One role's widgets, each [partial, data]; data null when it could not be worked out (that card alone shows
     * an error). A role that cannot be used yet gets one explanatory card instead.
     *
     * @return list<array{partial: string, data: ?array, optional?: bool, strip?: bool}>
     */
    private function widgets(string $role, User $user, DashboardService $service): array
    {
        $widgets = match ($role) {
            'dean'                => $this->dean($user),
            'institutional_admin' => $this->institution($user),
            'parent'              => $this->parent($user),
            default               => array_map(fn (string $partial, string $slug): array => [
                'partial' => 'pages/dashboard/partials/' . $partial,
                'data'    => $this->attempt(static fn (): array => $service->widget($slug, $user)),
                // The student's My courses is the large card (H3): full width of its column and taller.
                'tall'    => in_array($partial, ['my-courses', 'my-sections'], true),
            ], array_keys(self::WIDGETS[$role]), self::WIDGETS[$role]),
        };

        // The college's posts as a strip at the top of the role's widgets (prints nothing when there are none).
        if (in_array($role, ['student', 'instructor', 'chairperson'], true)) {
            array_splice($widgets, 1, 0, [['partial' => 'pages/dashboard/partials/college-announcements', 'data' => [], 'optional' => true]]);
        }

        return $widgets;
    }

    /**
     * One role's widgets in the person's layout (D3): each card that can be edited gets its key ("role:name") and
     * the edited cards take their saved order; hidden ones drop out (edit mode keeps them, flagged). A card with no
     * key (a blocked role's notice, the college strip) keeps its place.
     *
     * @param list<array<string, mixed>> $widgets
     * @param list<string>               $order   DashboardLayout::order
     * @param list<string>               $hidden  DashboardLayout::hidden
     *
     * @return list<array<string, mixed>>
     */
    private function arrange(string $role, array $widgets, array $order, array $hidden, bool $editing): array
    {
        $keyed = [];

        foreach ($widgets as $slot => $widget) {
            $name = basename($widget['partial']);
            $key  = $role . ':' . ($name === 'institution' ? ($widget['data']['part'] ?? '') : $name);
            $at   = array_search($key, $order, true);

            if ($at !== false) {
                $keyed[$slot] = [$at, $widget + ['key' => $key, 'hidden' => in_array($key, $hidden, true)]];
            }
        }

        // The keyed slots, refilled in the saved order.
        $sorted = array_values($keyed);
        usort($sorted, static fn (array $a, array $b): int => $a[0] <=> $b[0]);

        foreach (array_keys($keyed) as $i => $slot) {
            $widgets[$slot] = $sorted[$i][1] + ['first' => $i === 0, 'last' => $i === count($sorted) - 1];
        }

        return array_values(array_filter($widgets, static fn (array $w): bool => $editing || empty($w['hidden'])));
    }

    /** Edit mode's buttons (D3): one change (`op` = "toggle|up|down" + "|" + key) or `reset`, then back to edit mode. */
    public function saveLayout(): ResponseInterface
    {
        // The impersonation filter refuses this first; the layout is still never written for someone viewed as.
        if (Impersonation::active()) {
            return $this->response->setStatusCode(403)->setBody('Nothing can be changed while you view as someone.');
        }

        $user = auth()->user();
        $op   = $this->request->getPost('op');
        $tab  = '';

        try {
            if ($this->request->getPost('reset') !== null) {
                DashboardLayout::reset($user);
                // Back on the tab it was pressed on, when that is one of the person's roles.
                $back = $this->request->getPost('tab');
                $tab  = is_string($back) && in_array($back, RolesHeld::for($user), true) ? '&tab=' . rawurlencode($back) : '';
            } elseif (is_string($op)) {
                [$op, $key] = explode('|', $op, 2) + ['', ''];
                DashboardLayout::apply($user, $op, $key);
                // Back on the phone tab the card sits in (its role), not on "Needs you".
                $tab = '&tab=' . rawurlencode(strstr($key, ':', true));
            } else {
                throw new InvalidArgumentException('No change given');
            }
        } catch (InvalidArgumentException) {
            return $this->response->setStatusCode(422)->setBody('That card is not on your home.');
        }

        return redirect()->to(site_url('/') . '?edit=1' . $tab, 303);
    }

    /** @return list<array{partial: string, data: ?array}> */
    private function dean(User $user): array
    {
        $overview = $this->attempt(static fn (): array => (new DeanDashboardService())->overview($user) ?? ['none' => true]);

        if ($overview === null) {
            return [['partial' => 'pages/dashboard/partials/monitor-summary', 'data' => null]];
        }

        if (isset($overview['none'])) {
            return [$this->blocked('You are not assigned to a college yet', "Your institution's administrator assigns a dean to a college. Once that is done, your college's courses and tools appear here.")];
        }

        $this->deanFacts = $overview['facts'];

        return [
            // The Monitor summary in place of the college snapshot (H9); its counts are the summary's footer.
            ['partial' => 'pages/dashboard/partials/monitor-summary', 'data' => $this->attempt(static fn (): ?array => MonitorSummary::for($user, 'dean'))],
            ['partial' => 'pages/dashboard/partials/dean/chairperson-activity', 'data' => $overview['chairperson_activity']],
            ['partial' => 'pages/dashboard/partials/dean/announcements', 'data' => ['posts' => $overview['announcements']]],
        ];
    }

    /** @return list<array{partial: string, data: ?array}> */
    private function institution(User $user): array
    {
        $home = $this->attempt(static fn (): array => InstitutionHome::for($user) ?? ['none' => true]);

        if ($home === null) {
            return [['partial' => 'pages/home/partials/institution', 'data' => null]];
        }

        if (isset($home['none'])) {
            return [['partial' => 'pages/home/partials/blocked', 'data' => ['title' => 'Your account is not linked to an institution', 'text' => 'Ask the Mentora team to link your account, then sign in again.', 'icon' => 'lock', 'attr' => 'data-no-institution']]];
        }

        return [
            ['partial' => 'pages/home/partials/institution', 'data' => ['part' => 'overview'] + $home],
            ['partial' => 'pages/home/partials/institution', 'data' => ['part' => 'plan'] + $home],
            ['partial' => 'pages/home/partials/institution', 'data' => ['part' => 'activity'] + $home],
        ];
    }

    /** @return list<array{partial: string, data: ?array}> */
    private function parent(User $user): array
    {
        if (! (new ParentPortal())->enabled((new PlanLimits())->institutionOf((int) $user->id))) {
            return [$this->blocked('The parent portal is switched off', 'Your institution is not using the parent portal right now. Ask your institution\'s administrator if this is a mistake.')];
        }

        // The parent area asks children.view (its route group; an institution can switch it off for parents).
        if (! (new RolePermissions())->allows($user, 'children.view', 'parent')) {
            return [$this->blocked('Following your children is switched off', 'Your institution has turned off following your children in Mentora. Ask your institution\'s administrator if this is a mistake.')];
        }

        $children = (new ParentAccessService())->children($user);

        if ($children === []) {
            return [$this->blocked('You are not linked to a student yet', 'Your school links a parent to their child. Once that is done, your child\'s courses and grades appear here. Ask your institution\'s administrator if this is a mistake.')];
        }

        $data = $this->attempt(static function () use ($user, $children): array {
            $service = new ParentDashboardService();

            return ['children' => array_values(array_filter(array_map(static fn (array $c): ?array => $service->forChild($user, (int) $c['student_id']), $children)))];
        });

        return [['partial' => 'pages/home/partials/children', 'data' => $data]];
    }

    /** @return array{partial: string, data: array{title: string, text: string}} */
    private function blocked(string $title, string $text): array
    {
        return ['partial' => 'pages/home/partials/blocked', 'data' => ['title' => $title, 'text' => $text]];
    }

    /** The widget's data, or null (logged) when working it out failed. */
    private function attempt(callable $read): ?array
    {
        try {
            return $read();
        } catch (\Throwable $e) {
            log_message('error', 'Home widget failed to load: ' . $e->getMessage());

            return null;
        }
    }
}
