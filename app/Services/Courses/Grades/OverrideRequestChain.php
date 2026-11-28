<?php

declare(strict_types=1);

namespace App\Services\Courses\Grades;

/**
 * Who a grade-override request waits for next. A pure rule, no database:
 *
 *   instructor's request  -> the department's chairperson (if there is one),
 *                            then the dean
 *   chairperson's request -> the dean
 *   the dean              -> the institution's administrator when the college
 *                            has no dean
 *
 * The requester is never skipped: a request that reaches a step they hold waits
 * for them, and they act on it as self-reviewed (single identity D6/D32). A
 * missing level is skipped upward, so a request always has a next step and never
 * loops back.
 */
final class OverrideRequestChain
{
    public const AWAITING_CHAIR = 'awaiting_chair';
    public const AWAITING_DEAN = 'awaiting_dean';
    public const AWAITING_INSTITUTION = 'awaiting_institution';
    public const RETURNED = 'returned';
    public const APPROVED = 'approved';
    public const REJECTED = 'rejected';
    public const WITHDRAWN = 'withdrawn';

    /** A request in one of these is still open: waiting for someone, or sent back to its requester. */
    public const OPEN = [self::AWAITING_CHAIR, self::AWAITING_DEAN, self::AWAITING_INSTITUTION, self::RETURNED];

    /**
     * Where a new (or resubmitted) request starts.
     *
     * @param list<int> $chairIds active chairpersons of the offering's department
     */
    public static function first(string $requesterRole, array $chairIds, ?int $deanId): string
    {
        if ($requesterRole === 'instructor' && $chairIds !== []) {
            return self::AWAITING_CHAIR;
        }

        return self::afterChair($deanId);
    }

    /** Where a request goes once the chairperson endorsed it (or the chairperson step was skipped). */
    public static function afterChair(?int $deanId): string
    {
        return $deanId !== null ? self::AWAITING_DEAN : self::AWAITING_INSTITUTION;
    }

    public static function isOpen(string $status): bool
    {
        return in_array($status, self::OPEN, true);
    }

    /** The words for a status, for the person who asked. */
    public static function waitingFor(string $status): string
    {
        return match ($status) {
            self::AWAITING_CHAIR       => 'the chairperson',
            self::AWAITING_DEAN        => 'the dean',
            self::AWAITING_INSTITUTION => "the institution's administrator",
            self::RETURNED             => 'you: it was sent back',
            default                    => '',
        };
    }
}
