<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Services\Courses\CourseMembership;
use App\Services\Parents\ParentAccessService;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\Shield\Entities\User;

/**
 * The one role a request acts as, picked by the place (URL area, course, child), never by a
 * saved choice. Pure read; static, like RolesHeld.
 */
final class ActingRole
{
    private const AREAS = [
        'student'     => 'student',
        'instructor'  => 'instructor',
        'chairperson' => 'chairperson',
        'dean'        => 'dean',
        'parent'      => 'parent',
        'institution' => 'institutional_admin',
    ];

    /** The role a home section is drawn as (within()), or null outside one. */
    private static ?string $section = null;

    /** Whether each user holds the section's role, asked once per section (RolesHeld::holds may read the dean's college). */
    private static array $sectionHeld = [];

    /**
     * Runs $draw as one home section's role (D22): the home is one page holding a place per role, so each
     * section's widgets and their data read the role here instead of the URL's. Only a held role.
     *
     * @template T
     *
     * @param callable(): T $draw
     *
     * @return T
     */
    public static function within(string $role, callable $draw): mixed
    {
        [$before, $beforeHeld] = [self::$section, self::$sectionHeld];
        [self::$section, self::$sectionHeld] = [$role, []];

        try {
            return $draw();
        } finally {
            [self::$section, self::$sectionHeld] = [$before, $beforeHeld];
        }
    }

    /** The role an area belongs to, whether or not anyone holds it (for reading a stored link). */
    public static function roleOfArea(string $segment): ?string
    {
        return self::AREAS[$segment] ?? null;
    }

    public static function forArea(User $user, string $segment): ?string
    {
        $role = self::roleOfArea($segment);

        return $role !== null && RolesHeld::holds($user, $role) ? $role : null;
    }

    /** The home section's role while one is drawn; else the URL area's role; outside an area (or one not held) the highest held role. */
    public static function forRequest(User $user, IncomingRequest $request): ?string
    {
        if (self::$section !== null && (self::$sectionHeld[(int) $user->id] ??= RolesHeld::holds($user, self::$section))) {
            return self::$section;
        }

        return self::forArea($user, $request->getUri()->getSegment(1)) ?? RolesHeld::highest($user);
    }

    /** For views: a user or request that is not a signed-in web one (CLI render, test stand-in) has no page role. */
    public static function forPage(mixed $user, mixed $request): ?string
    {
        return $user instanceof User && $request instanceof IncomingRequest ? self::forRequest($user, $request) : null;
    }

    /**
     * The role this call acts as: the course's role inside a course, else the URL area's
     * (single-identity D1); outside a web request, the highest role held. A caller that acts
     * on a section other than the page's course (a dean signing off) passes $courseFirst = false.
     */
    public static function current(User $user, bool $courseFirst = true): ?string
    {
        $context = service('courseContext');

        return $courseFirst && $context->offeringId() !== null ? $context->role() : self::forPage($user, service('request')) ?? RolesHeld::highest($user);
    }

    public static function forCourse(User $user, int $offeringId): ?string
    {
        return (new CourseMembership())->roleIn($user, $offeringId);
    }

    /** 'parent' when the person holds it and has a live link to this student. */
    public static function forChild(User $user, int $studentId): ?string
    {
        return (new ParentAccessService())->liveLinks([(int) $user->id], [$studentId]) !== [] ? 'parent' : null;
    }
}
