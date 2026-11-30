<?php

declare(strict_types=1);

use App\Services\Institutions\InstitutionHome;
use CodeIgniter\Config\Services;
use Tests\Support\DatabaseTestCase;
use Tests\Support\PeopleFactory;

/**
 * The Institution section of the home (D8): the administrator's own institution in numbers, or nothing when the
 * account is linked to no institution.
 *
 * @internal
 */
final class InstitutionHomeSectionTest extends DatabaseTestCase
{
    protected bool $isolateTests = true;

    protected function setUp(): void
    {
        parent::setUp();

        Services::resetSingle('settings');
    }

    public function testAnAdministratorGetsTheirOwnInstitutionOnly(): void
    {
        $mine  = PeopleFactory::institution('IHS', 'active', 'Home Section University');
        $other = PeopleFactory::institution('IHO');
        PeopleFactory::person('student', 'Stu', 'One', null, $mine);
        PeopleFactory::person('student', 'Not', 'Mine', null, $other);
        $admin = PeopleFactory::person('institutional_admin', 'Ida', 'Admin', null, $mine);
        auth()->login($admin);

        $home = InstitutionHome::for($admin);

        $this->assertNotNull($home);
        $this->assertSame('Home Section University', $home['institution']['name']);
        $this->assertSame(1, $home['snapshot']['people']['student']);
        $this->assertArrayHasKey('seats', $home['usage']);
        $this->assertIsArray($home['attention']);
        $this->assertIsArray($home['shortcuts']);
    }

    public function testNoInstitutionGivesNothing(): void
    {
        $admin = PeopleFactory::person('institutional_admin', 'No', 'Home');
        auth()->login($admin);

        $this->assertNull(InstitutionHome::for($admin));
    }
}
