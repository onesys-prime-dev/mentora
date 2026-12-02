<?php

declare(strict_types=1);

namespace App\Services\Courses;

use App\Services\Auth\RolePermissions;
use CodeIgniter\Shield\Entities\User;

/**
 * Which parts of a course this person may change (audit decisions 7.4, D6):
 * its content (courses.manage), the gradebook and grading (grading.manage),
 * announcements (announcements.manage) and moderating discussions
 * (discussions.manage). Someone with a read-only view (the dean, the
 * institution's administrator) changes none. A course tab the person may not
 * change shows what is there in its read-only form, as the dean sees it; the
 * server refuses the change as well (CoursePermissionFilter).
 */
final class CourseAbilities
{
    public const PERMISSIONS = [
        'content'       => 'courses.manage',
        'grading'       => 'grading.manage',
        'announcements' => 'announcements.manage',
        'discussions'   => 'discussions.manage',
    ];

    /** True when this part of the course is to be shown without its controls. */
    public static function viewOnly(?User $user, string $area, ?string $asRole = null): bool
    {
        if ($user === null || CourseViewer::isReadOnlyViewer($user, $asRole)) {
            return true;
        }

        // Judged by the role the course (or URL area) gives them, so an institution's change to one of two roles holds.
        // Without $asRole this is presentational (which controls a course page draws; CoursePermissionFilter refuses the
        // change itself): a check that allows or refuses an action passes ActingRole::forCourse() as $asRole.
        return ! (new RolePermissions())->allows($user, self::PERMISSIONS[$area], $asRole ?? \App\Services\Auth\ActingRole::current($user));
    }

    /**
     * @param string|null $asRole the role to judge by (the course's role on the one Calendar, D1); null = the place's
     *
     * @return array{content: bool, grading: bool, announcements: bool, discussions: bool} what may be changed, for the course page's scripts
     */
    public static function for(?User $user, ?string $asRole = null): array
    {
        $can = [];

        foreach (array_keys(self::PERMISSIONS) as $area) {
            $can[$area] = ! self::viewOnly($user, $area, $asRole);
        }

        return $can;
    }
}
