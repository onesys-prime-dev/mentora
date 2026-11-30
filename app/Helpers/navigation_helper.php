<?php

use App\Models\Users\UserProfileModel;
use CodeIgniter\Shield\Entities\User;

/*
|--------------------------------------------------------------------------
| Global navigation
|--------------------------------------------------------------------------
|
| The header's Apps launcher (launcher_groups(), every role held) and each
| role's tile list (global_apps(): the institution side menu, the system
| administrator). Only pages outside a single course belong here — course
| pages (modules, assessments, ...) live in the course sidebar instead.
|
*/

if (! function_exists('messages_unread_count')) {

    /**
     * Messages waiting for the signed-in person: the badge on the Messages tile.
     * Zero when nobody is signed in, and never an error: a page must still draw if Messages cannot count.
     */
    function messages_unread_count(): int
    {
        $user = auth()->user();

        if ($user === null) {
            return 0;
        }

        try {
            return (new \App\Services\Messaging\ConversationService())->unreadCount($user);
        } catch (\Throwable) {
            return 0;
        }
    }
}

if (! function_exists('messages_tile')) {

    /**
     * The Messages tile for a role, or null while the `messages` flag is off, for the system
     * administrator, and when the signed-in person's role lacks `messages.use`.
     *
     * @return array{key: string, label: string, icon: string, url: string, badge: int}|null
     */
    function messages_tile(string $role): ?array
    {
        helper('feature');

        $user = auth()->user();

        // An unknown flag throws in feature_enabled(); a menu must not take the page down, so it counts as off.
        try {
            $on = feature_enabled('messages');
        } catch (\InvalidArgumentException) {
            $on = false;
        }

        if ($role === 'admin' || $user === null || ! $on
            || ! (new \App\Services\Auth\RolePermissions())->allows($user, 'messages.use', $role)) {
            return null;
        }

        return ['key' => 'messages', 'label' => 'Messages', 'icon' => 'inbox', 'url' => site_url('messages'), 'badge' => messages_unread_count()];
    }
}

if (! function_exists('global_apps')) {

    /**
     * Global apps, same set for every role. `url` is null while a page isn't
     * built yet — those render as inert tiles (see components/app-tile.php).
     *
     * The Grades tile may carry a `badge` count and its `badge_label` (grades_badge_on());
     * the Messages tile carries its unread count as `badge` (messages_tile()).
     *
     * @return list<array{key: string, label: string, icon: string, url: ?string, badge?: int, badge_label?: string}>
     */
    function global_apps(string $role): array
    {
        // The institutional administrator has no courses, calendar or schedule of their own:
        // their tools are the institution's. Tiles without a url are built in later branches.
        if ($role === 'institutional_admin') {
            return [
                ['key' => 'dashboard',   'label' => 'Home',        'icon' => 'apps',     'url' => site_url('/')],
                ['key' => 'academics',   'label' => 'Structure',   'icon' => 'hat',      'url' => site_url('institution/structure')],
                ['key' => 'courses',     'label' => 'Courses',     'icon' => 'resources', 'url' => site_url('institution/courses')],
                ['key' => 'terms',       'label' => 'Terms',       'icon' => 'calendar', 'url' => site_url('institution/terms')],
                ['key' => 'offerings',   'label' => 'Offerings',   'icon' => 'modules',  'url' => site_url('institution/offerings')],
                ['key' => 'sections',    'label' => 'Sections',    'icon' => 'user',     'url' => site_url('institution/sections')],
                ['key' => 'people',      'label' => 'People',      'icon' => 'user',     'url' => site_url('institution/people')],
                ['key' => 'roles',       'label' => 'Roles and permissions', 'icon' => 'lock', 'url' => site_url('institution/roles')],
                ['key' => 'approvals',   'label' => 'Approvals',   'icon' => 'tasks',    'url' => \App\Services\Navigation\PageBlocks::urlFor('approvals', 'institutional_admin')],
                ['key' => 'signoff',     'label' => 'Sign-off',    'icon' => 'check',    'url' => \App\Services\Navigation\PageBlocks::urlFor('signoff', 'institutional_admin')],
                ['key' => 'reports',     'label' => 'Reports',     'icon' => 'score',    'url' => site_url('institution/reports')],
                ['key' => 'settings',    'label' => 'Settings',    'icon' => 'settings', 'url' => site_url('institution/settings')],
                ['key' => 'subscription', 'label' => 'Subscription', 'icon' => 'info',   'url' => site_url('institution/subscription')],
                ['key' => 'integrations', 'label' => 'Integrations', 'icon' => 'link',   'url' => site_url('institution/integrations')],
                ['key' => 'audit',       'label' => 'Audit log',   'icon' => 'lock',     'url' => site_url('institution/audit')],
                ['key' => 'institution', 'label' => 'Data export', 'icon' => 'folder',   'url' => site_url('institution/export')],
                ...array_filter([messages_tile($role)]),
            ];
        }

        // The dean's tools arrive one branch at a time; until then only the landing page exists.
        if ($role === 'dean') {
            $dean = [
                ['key' => 'dashboard', 'label' => 'Home', 'icon' => 'apps', 'url' => site_url('/')],
                ['key' => 'courses', 'label' => 'Courses', 'icon' => 'hat', 'url' => \App\Services\Navigation\PageBlocks::urlFor('courses', 'dean')],
                ['key' => 'grades', 'label' => 'Grades', 'icon' => 'grades', 'url' => \App\Services\Navigation\PageBlocks::urlFor('grades', 'dean')],
                ['key' => 'approvals', 'label' => 'Approvals', 'icon' => 'tasks', 'url' => \App\Services\Navigation\PageBlocks::urlFor('approvals', 'dean')],
                ['key' => 'signoff', 'label' => 'Sign-off', 'icon' => 'check', 'url' => \App\Services\Navigation\PageBlocks::urlFor('signoff', 'dean')],
                ['key' => 'follow-ups', 'label' => 'Follow-ups', 'icon' => 'inbox', 'url' => \App\Services\Navigation\PageBlocks::urlFor('followups', 'dean')],
                ['key' => 'announcements', 'label' => 'Announcements', 'icon' => 'announcement', 'url' => site_url('announcements')],
                ['key' => 'teaching-load', 'label' => 'Teaching load', 'icon' => 'modules', 'url' => \App\Services\Navigation\PageBlocks::urlFor('teachingload', 'dean')],
                ['key' => 'chairperson-review', 'label' => 'Chairperson review', 'icon' => 'tasks', 'url' => site_url('dean/chairperson-review')],
                ['key' => 'monitor-college', 'label' => 'Monitor', 'icon' => 'score', 'url' => \App\Services\Navigation\PageBlocks::urlFor('monitor', 'dean')],
            ];

            // Only what their institution lets them open (QA AMB-AUTH-08): each tile's page refuses without its
            // permission. Follow-ups stays: what was received can be answered without followups.manage.
            if (($user = auth()->user()) !== null) {
                $permissions = new \App\Services\Auth\RolePermissions();
                $gates       = [
                    'courses'            => 'courses.view',
                    'grades'             => 'college.monitor',
                    'approvals'          => 'grades.approve',
                    'signoff'            => 'grades.signoff',
                    'announcements'      => 'college.announce',
                    'monitor-college' => 'college.monitor',
                ];
                // Asked of the dean role only: what another role of theirs has does not open the dean's pages.
                $hidden      = array_keys(array_filter($gates, static fn (string $p): bool => ! $permissions->allows($user, $p, 'dean')));
                $dean        = array_values(array_filter($dean, static fn (array $app): bool => ! in_array($app['key'], $hidden, true)));
            }

            return grades_badge_on([...$dean, ...array_filter([messages_tile($role)])], $role);
        }

        // A parent's tools: their children's dashboard, calendar and grades, the shared notifications
        // list, and their own profile.
        if ($role === 'parent') {
            return grades_badge_on([
                ['key' => 'dashboard', 'label' => 'Home', 'icon' => 'apps', 'url' => site_url('/')],
                ['key' => 'calendar', 'label' => 'Calendar', 'icon' => 'calendar', 'url' => site_url('calendar')],
                ['key' => 'grades', 'label' => 'Grades', 'icon' => 'grades', 'url' => \App\Services\Navigation\PageBlocks::urlFor('grades', 'parent')],
                ['key' => 'notifications', 'label' => 'Notifications', 'icon' => 'bell', 'url' => site_url('notifications')],
                ['key' => 'profile', 'label' => 'Profile', 'icon' => 'user', 'url' => site_url('profile')],
                ...array_filter([messages_tile($role)]),
            ], $role);
        }

        // The system administrator's tools. The page also has its own grouped navigation bar;
        // this is the same set as tiles, so the Apps menu is the same everywhere.
        if ($role === 'admin') {
            return [
                ['key' => 'dashboard',    'label' => 'Home',          'icon' => 'home',      'url' => site_url('admin/dashboard')],
                ['key' => 'institutions', 'label' => 'Institutions',  'icon' => 'hat',       'url' => site_url('admin/institutions')],
                ['key' => 'plans',        'label' => 'Plans',         'icon' => 'points',    'url' => site_url('admin/plans')],
                ['key' => 'users',        'label' => 'Users',         'icon' => 'user',      'url' => site_url('admin/users')],
                ['key' => 'flags',        'label' => 'Feature flags', 'icon' => 'pin',       'url' => site_url('admin/flags')],
                ['key' => 'roles',        'label' => 'Roles',         'icon' => 'lock',      'url' => site_url('admin/roles')],
                ['key' => 'monitoring',   'label' => 'System status', 'icon' => 'score',     'url' => site_url('admin/monitoring')],
                ['key' => 'backups',      'label' => 'Backups',       'icon' => 'folder',    'url' => site_url('admin/backups')],
                ['key' => 'audit',        'label' => 'Audit log',     'icon' => 'tasks',     'url' => site_url('admin/audit-log')],
                ['key' => 'archive',      'label' => 'Archive',       'icon' => 'drafts',    'url' => site_url('admin/archive')],
                ['key' => 'general',      'label' => 'General',       'icon' => 'settings',  'url' => site_url('admin/settings/general')],
                ['key' => 'security',     'label' => 'Security',      'icon' => 'attention', 'url' => site_url('admin/settings/security')],
            ];
        }

        $apps = [
            ['key' => 'courses',       'label' => 'Courses',       'icon' => 'hat',          'url' => \App\Services\Navigation\PageBlocks::urlFor('courses', $role) ?? site_url($role . '/courses')],
            ['key' => 'calendar',      'label' => 'Calendar',      'icon' => 'calendar',     'url' => site_url('calendar')],
            ['key' => 'schedule',      'label' => 'Schedule',      'icon' => 'clock',        'url' => site_url('schedule')],
            // The dean's and the parent's Grades tiles are in their own lists above.
            ['key' => 'grades',        'label' => 'Grades',        'icon' => 'grades',       'url' => $role === 'chairperson' ? site_url('grades') : (in_array($role, ['instructor', 'student'], true) ? \App\Services\Navigation\PageBlocks::urlFor('grades', $role) : null)],
            ['key' => 'announcements', 'label' => 'Announcements', 'icon' => 'announcement', 'url' => in_array($role, ['student', 'instructor', 'chairperson'], true) ? site_url('announcements') : null],
        ];

        // Two of the chairperson's own pages. No other role is shown these tiles.
        if ($role === 'chairperson') {
            // Only when their institution lets them (program.monitor).
            if (($user = auth()->user()) === null || (new \App\Services\Auth\RolePermissions())->allows($user, 'program.monitor')) {
                $apps[] = ['key' => 'monitor-program', 'label' => 'Monitor', 'icon' => 'score', 'url' => \App\Services\Navigation\PageBlocks::urlFor('monitor', 'chairperson')];
                // The department's teaching load (D31) asks the same permission.
                $apps[] = ['key' => 'teaching-load', 'label' => 'Teaching load', 'icon' => 'modules', 'url' => \App\Services\Navigation\PageBlocks::urlFor('teachingload', 'chairperson')];
            }

            // Endorsing asks what the chairperson's grade pages ask (courses.view, as chairperson).
            if (($user = auth()->user()) === null || (new \App\Services\Auth\RolePermissions())->allows($user, 'courses.view', 'chairperson')) {
                $apps[] = ['key' => 'override-requests', 'label' => 'Approvals', 'icon' => 'tasks', 'url' => \App\Services\Navigation\PageBlocks::urlFor('approvals', 'chairperson')];
            }
            $apps[] = ['key' => 'follow-ups', 'label' => 'Follow-ups', 'icon' => 'inbox', 'url' => \App\Services\Navigation\PageBlocks::urlFor('followups', 'chairperson')];
        }

        // The instructor's, the student's and the chairperson's Grades pages need courses.view (in that role):
        // without it there is no page, so no tile.
        if (in_array($role, ['instructor', 'student', 'chairperson'], true) && ($user = auth()->user()) !== null && ! (new \App\Services\Auth\RolePermissions())->allows($user, 'courses.view', $role)) {
            $apps = array_values(array_filter($apps, static fn (array $app): bool => $app['key'] !== 'grades'));
        }

        // What the dean or a chairperson asked of an instructor.
        if ($role === 'instructor') {
            $apps[] = ['key' => 'follow-ups', 'label' => 'Follow-ups', 'icon' => 'inbox', 'url' => \App\Services\Navigation\PageBlocks::urlFor('followups', 'instructor')];
        }

        if (($messages = messages_tile($role)) !== null) {
            $apps[] = $messages;
        }

        return grades_badge_on($apps, $role);
    }
}

if (! function_exists('launcher_groups')) {

    /**
     * The header's Apps launcher (D23): "Everyday" then "Your tools", over every role the person holds. Each tile
     * opens the first block of its combined page this person may open (PageBlocks::allows, what the page checks),
     * so no tile leads to a refusal. Tools carry the count of what waits there, from "Needs you" (worked out once
     * per request); the Grades tile keeps its own GradesBadge count. The system administrator keeps their
     * Administration tiles (R34).
     *
     * @return array{everyday: list<array<string, mixed>>, tools: list<array<string, mixed>>}
     */
    function launcher_groups(User $user): array
    {
        $held = \App\Services\Auth\RolesHeld::for($user);

        if ($held === []) {
            return ['everyday' => $user->inGroup('admin') ? global_apps('admin') : [], 'tools' => []];
        }

        $blocks = \App\Services\Navigation\PageBlocks::class;
        $holds  = static fn (string ...$roles): bool => array_intersect($roles, $held) !== [];

        // Every block of a page this person may open.
        $open = static fn (string $page): array => array_values(array_filter(
            $blocks::for($user, $page),
            static fn (array $b): bool => $blocks::allows($user, $page, $b['key'], $b['role'])
        ));

        $tile = static function (string $key, string $label, string $icon, string $page) use ($open): ?array {
            $first = $open($page)[0] ?? null;

            return $first === null ? null : ['key' => $key, 'label' => $label, 'icon' => $icon, 'url' => $first['url'], 'role' => $first['role']];
        };

        $grades = $tile('grades', 'Grades', 'grades', 'grades');

        $messages = null;

        foreach ($held as $role) {
            if (($messages = messages_tile($role)) !== null) {
                break;
            }
        }

        $everyday = array_values(array_filter([
            ['key' => 'dashboard', 'label' => 'Home', 'icon' => 'home', 'url' => site_url('/')],
            $tile('courses', 'Courses', 'hat', 'courses'),
            $grades === null ? null : grades_badge_on([$grades], $grades['role'])[0],
            $holds('instructor', 'student', 'chairperson', 'parent') ? ['key' => 'calendar', 'label' => 'Calendar', 'icon' => 'calendar', 'url' => site_url('calendar')] : null,
            $holds('instructor', 'student', 'chairperson') ? ['key' => 'schedule', 'label' => 'Schedule', 'icon' => 'clock', 'url' => site_url('schedule')] : null,
            // The dean's college posting asks college.announce of the dean role (as the old tile did).
            $holds('instructor', 'student', 'chairperson') || ($holds('dean') && (new \App\Services\Auth\RolePermissions())->allows($user, 'college.announce', 'dean'))
                ? ['key' => 'announcements', 'label' => 'Announcements', 'icon' => 'announcement', 'url' => site_url('announcements')] : null,
            $messages,
        ]));

        // Reports (D31): the higher role's reports (dean before institutional_admin), each behind its route's permission.
        // The dean's reports (CSVs, print view) live on Monitor's college tab; without a college there is nothing to report.
        $permissions = new \App\Services\Auth\RolePermissions();
        // One college lookup for both dean tiles (this runs in the header on every page).
        $hasCollege  = $holds('dean') && (new \App\Services\Courses\DeanAccessService())->collegeFor($user) !== null;
        $reports     = match (true) {
            $hasCollege && $permissions->allows($user, 'college.monitor', 'dean')
                => \App\Services\Navigation\PageBlocks::urlFor('monitor', 'dean'),
            $holds('institutional_admin') && $permissions->allows($user, 'reports.view', 'institutional_admin')
                => site_url('institution/reports'),
            default => null,
        };
        $reports = $reports === null ? null : ['key' => 'reports', 'label' => 'Reports', 'icon' => 'score', 'url' => $reports];

        $tools = array_values(array_filter([
            $tile('approvals', 'Approvals', 'tasks', 'approvals'),
            $tile('signoff', 'Sign-off', 'check', 'signoff'),
            $tile('monitor', 'Monitor', 'score', 'monitor'),
            $tile('teaching-load', 'Teaching load', 'modules', 'teachingload'),
            // A received follow-up can be answered without followups.manage, so the page asks nothing more.
            $tile('follow-ups', 'Follow-ups', 'inbox', 'followups'),
            // Only with a college: without one the page says "no college assigned".
            $hasCollege ? ['key' => 'chairperson-review', 'label' => 'Chairperson review', 'icon' => 'tasks', 'url' => site_url('dean/chairperson-review')] : null,
            $reports,
        ]));

        // One tile per linked child (D23), opening that child's dashboard (D30); the grades child tabs ask what the parent area asks.
        foreach ($open('grades') as $block) {
            if (str_starts_with($block['key'], 'child-')) {
                $tools[] = ['key' => $block['key'], 'label' => $block['label'], 'icon' => 'user', 'url' => site_url('parent/children/' . substr($block['key'], 6))];
            }
        }

        // The setup tools sit behind one tile (D8), opening the first setup page the administrator may open.
        if ($holds('institutional_admin')) {
            $setup = ['structure' => 'structure.manage', 'people' => 'people.view', 'terms' => 'terms.manage', 'offerings' => 'offerings.manage', 'reports' => 'reports.view', 'settings' => 'institution.settings', 'export' => null];

            foreach ($setup as $path => $permission) {
                if ($permission === null || $permissions->allows($user, $permission, 'institutional_admin')) {
                    $tools[] = ['key' => 'administration', 'label' => 'Administration', 'icon' => 'settings', 'url' => site_url('institution/' . $path)];

                    break;
                }
            }
        }

        if ($tools !== []) {
            // A menu must not take the page down: no counts when "Needs you" cannot be worked out.
            try {
                $counts = \App\Services\Dashboard\NeedsYou::cachedCounts($user);
            } catch (\Throwable $e) {
                log_message('error', 'Launcher counts failed: ' . $e->getMessage());
                $counts = [];
            }

            foreach ($tools as $i => $app) {
                if (($counts[$app['key']] ?? 0) > 0) {
                    $tools[$i]['badge']       = $counts[$app['key']];
                    $tools[$i]['badge_label'] = $counts[$app['key']] . ' waiting on you';
                }
            }
        }

        return ['everyday' => $everyday, 'tools' => $tools];
    }
}

if (! function_exists('grades_badge_on')) {

    /**
     * The Grades tile with what needs the signed-in person there (GradesBadge: cached a minute, worked out once
     * per request), as `badge` and its spoken `badge_label`; nothing when the count is 0, when no one is signed
     * in, or when the list has no Grades page to open.
     *
     * @param list<array<string, mixed>> $apps
     *
     * @return list<array<string, mixed>>
     */
    function grades_badge_on(array $apps, string $role): array
    {
        if (($user = auth()->user()) === null) {
            return $apps;
        }

        foreach ($apps as $i => $app) {
            if ($app['key'] !== 'grades' || $app['url'] === null) {
                continue;
            }

            $count = \App\Services\Grades\GradesBadge::for($user, $role);

            if ($count > 0) {
                $apps[$i]['badge']       = $count;
                $apps[$i]['badge_label'] = \App\Services\Grades\GradesBadge::label($role, $count);
            }
        }

        return $apps;
    }
}

if (! function_exists('current_user_profile')) {

    /**
     * Name, student number, program and email for the header's account
     * menu. Cached per request — the header renders on every page.
     * Pass $flush = true to empty the cache (tests reuse user ids between classes).
     */
    function current_user_profile(?User $user, bool $flush = false): array
    {
        static $profiles = [];

        if ($flush) {
            $profiles = [];

            return [];
        }

        return $profiles[$user->id] ??= (new UserProfileModel())->retrieveUserProfile($user) ?? [];
    }
}

if (! function_exists('person_display_name')) {

    /**
     * The social name (FR5): preferred first name + legal last name, or the legal name when no
     * preferred name is set. Only for a row that is the viewer themself or that ProfilePolicy has
     * already cleared; another person's name comes from AvatarData::forViewer(). Official places
     * (grade sheets, exports, gradebook) print the legal name instead.
     *
     * @param array<string, mixed> $profileRow user_profiles columns (first_name, last_name, preferred_first_name)
     */
    function person_display_name(array $profileRow): string
    {
        $first = trim((string) ($profileRow['preferred_first_name'] ?? '')) ?: trim((string) ($profileRow['first_name'] ?? ''));

        return trim($first . ' ' . trim((string) ($profileRow['last_name'] ?? '')));
    }
}
