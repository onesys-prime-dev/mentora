<?php

declare(strict_types=1);

use App\Services\Notifications\NotificationRoles;
use App\Services\Profiles\RoleRank;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * Which of a person's roles a notification is for (single identity, D11): a map from type to role,
 * the link's area for the types several roles receive, and a scan that fails on any type sent
 * in code but missing from the map.
 *
 * @internal
 */
final class NotificationRolesTest extends CIUnitTestCase
{
    /** Types built from a prefix and a value in code; the scan cannot read them, so they are listed here. */
    private const DYNAMIC = [
        'backup.failed', 'backup.none', 'backup.stale', 'backup.offsite_failed',
        'subscription.expiring', 'subscription.grace', 'subscription.read_only', 'subscription.expired',
        'limit.reached', 'limit.near',
        'parent.final', 'parent.inc', 'parent.withdrawn', 'parent.at_risk', 'parent.missing', 'parent.announcement',
        'profile.correction_requested', 'profile.correction_approved', 'profile.correction_rejected',
    ];

    public function testEveryTypeSentInCodeIsMapped(): void
    {
        $root  = realpath(__DIR__ . '/../../../app');
        $found = self::DYNAMIC;
        $tell  = '/\b(?:send|sendToMany|tell|tellStaff)\(((?:\s*(?:\([^()]*\)|\[[^\]]*\]|[^,()\'"\[\]])+,){0,3})\s*\'([a-z_.]+)\'\s*,/';
        $send  = str_replace('send|sendToMany|tell|tellStaff', 'send|sendToMany', $tell);

        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)) as $file) {
            // The profile services have a private tell() of their own that is not a notification.
            $own = str_contains(str_replace('\\', '/', $file->getPathname()), 'Services/Profiles/') ? $send : $tell;

            if ($file->getExtension() === 'php' && preg_match_all($own, (string) file_get_contents($file->getPathname()), $m)) {
                array_push($found, ...$m[2]);
            }
        }

        $found = array_unique($found);

        $this->assertGreaterThan(25, count($found), 'the scan finds the types sent in code');
        $this->assertSame([], array_values(array_diff($found, array_keys(NotificationRoles::MAP))), 'every type sent in code has an entry in NotificationRoles::MAP');
    }

    public function testEveryMapValueIsARoleTheLinkOrNull(): void
    {
        foreach (NotificationRoles::MAP as $type => $role) {
            $this->assertTrue($role === null || $role === NotificationRoles::LINK || in_array($role, RoleRank::ORDER, true), $type);
        }
    }

    public function testAFixedTypeNamesItsRole(): void
    {
        $this->assertSame('Dean', NotificationRoles::labelFor(['type' => 'dean', 'link' => null]));
        $this->assertSame('Chairperson', NotificationRoles::labelFor(['type' => 'chairperson', 'link' => null]));
        $this->assertSame('Instructor', NotificationRoles::labelFor(['type' => 'ai.questions_ready', 'link' => 'instructor/x']));
        $this->assertSame('Student', NotificationRoles::labelFor(['type' => 'groups.graded', 'link' => 'student/x']));
        $this->assertSame('Institutional administrator', NotificationRoles::labelFor(['type' => 'term.ending', 'link' => 'institution/terms']));
    }

    public function testASharedTypeTakesItsRoleFromTheLinksArea(): void
    {
        foreach (['grade_override', 'grade_signoff', 'follow_up'] as $type) {
            $this->assertSame('Dean', NotificationRoles::labelFor(['type' => $type, 'link' => 'dean/approvals']), $type);
            $this->assertSame('Chairperson', NotificationRoles::labelFor(['type' => $type, 'link' => site_url('chairperson/override-requests')]), $type);
            $this->assertSame('Institutional administrator', NotificationRoles::labelFor(['type' => $type, 'link' => 'institution/approvals']), $type);
            $this->assertNull(NotificationRoles::labelFor(['type' => $type, 'link' => null]), $type);
            $this->assertNull(NotificationRoles::labelFor(['type' => $type, 'link' => 'admin/monitoring']), $type);
        }
    }

    public function testAnUnmappedOrAmbiguousTypeHasNoLabel(): void
    {
        $this->assertNull(NotificationRoles::labelFor(['type' => 'message', 'link' => 'messages/3']));
        $this->assertNull(NotificationRoles::labelFor(['type' => 'something.new', 'link' => 'dean/x']));
        $this->assertNull(NotificationRoles::labelFor(['type' => 'account_update', 'link' => null]));
    }
}
