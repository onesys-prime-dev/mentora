<?php

declare(strict_types=1);

namespace App\Services\Navigation;

use App\Services\Auth\RolesHeld;
use App\Services\Parents\ParentAccessService;
use App\Services\Users\UserFilters;
use CodeIgniter\Shield\Entities\User;

/**
 * The blocks a combined page shows: one per role the person holds for that page. Own work first,
 * then oversight in RoleRank order. The page shows tabs only when there are two or more.
 */
final class PageBlocks
{
    /**
     * Per page: key => [role, label], in display order. A page lists only what exists today
     * (no institution grades page).
     */
    private const PAGES = [
        'courses' => [
            'teaching'   => ['instructor', 'Teaching'],
            'enrolled'   => ['student', 'Enrolled'],
            'college'    => ['dean', 'My college'],
            'department' => ['chairperson', 'My department'],
            // No institution block: the institution's Courses page is the catalog, not a list of offerings.
        ],
        'grades' => [
            'my-grades'   => ['student', 'My grades'],
            'my-sections' => ['instructor', 'My sections'],
            'children'    => ['parent', ''],
            'college'     => ['dean', 'College'],
            'program'     => ['chairperson', 'Program'],
        ],
        'approvals' => [
            'college'     => ['dean', 'College'],
            'department'  => ['chairperson', 'Department'],
            'institution' => ['institutional_admin', 'Institution'],
        ],
        'signoff' => [
            'college'     => ['dean', 'College'],
            'institution' => ['institutional_admin', 'Institution'],
        ],
        'followups' => [
            'instructor'  => ['instructor', 'As instructor'],
            'dean'        => ['dean', 'As dean'],
            'chairperson' => ['chairperson', 'As chairperson'],
        ],
        // One Teaching load page (D31): the dean's college, the departments a chairperson chairs.
        'teachingload' => [
            'college'    => ['dean', 'College'],
            'department' => ['chairperson', 'Department'],
        ],
        // One Monitor page (D29): the dean's college, the chairperson's program.
        'monitor' => [
            'college' => ['dean', 'College'],
            'program' => ['chairperson', 'Program'],
        ],
        // The role chips of the Calendar and the Schedule (D28), labelled as the notification chips are (D11).
        'calendar' => [
            'instructor'  => ['instructor', UserFilters::ROLE_LABELS['instructor']],
            'student'     => ['student', UserFilters::ROLE_LABELS['student']],
            'chairperson' => ['chairperson', UserFilters::ROLE_LABELS['chairperson']],
            'children'    => ['parent', ''],
        ],
        'schedule' => [
            'instructor'  => ['instructor', UserFilters::ROLE_LABELS['instructor']],
            'student'     => ['student', UserFilters::ROLE_LABELS['student']],
            'chairperson' => ['chairperson', UserFilters::ROLE_LABELS['chairperson']],
        ],
    ];

    private const SLUGS = [
        'courses' => 'courses', 'grades' => 'grades', 'approvals' => 'approvals',
        'signoff' => 'signoff', 'followups' => 'follow-ups', 'teachingload' => 'teaching-load',
        'calendar' => 'calendar', 'schedule' => 'schedule', 'monitor' => 'monitor',
    ];

    /** @return list<array{key:string,label:string,role:string,url:string}> */
    public static function for(User $user, string $page): array
    {
        $blocks = [];
        $held   = RolesHeld::for($user);

        foreach (self::PAGES[$page] ?? [] as $key => [$role, $label]) {
            if (! in_array($role, $held, true)) {
                continue;
            }

            if ($key === 'children') {
                foreach ((new ParentAccessService())->children($user) as $child) {
                    $blocks[] = self::block($page, 'child-' . $child['student_id'], strtok($child['name'], ' ') ?: 'Child', $role);
                }

                continue;
            }

            $blocks[] = self::block($page, $key, $label, $role);
        }

        return $blocks;
    }

    /** The address of a role's block on a page (`/courses?tab=teaching` for an instructor), or null when the page has none. */
    public static function urlFor(string $page, string $role): ?string
    {
        foreach (self::PAGES[$page] ?? [] as $key => [$blockRole]) {
            if ($blockRole === $role) {
                return site_url(self::SLUGS[$page] . '?tab=' . $key);
            }
        }

        return null;
    }

    /** @return array{key:string,label:string,role:string,url:string} */
    private static function block(string $page, string $key, string $label, string $role): array
    {
        return ['key' => $key, 'label' => $label, 'role' => $role, 'url' => site_url(self::SLUGS[$page] . '?tab=' . $key)];
    }
}
