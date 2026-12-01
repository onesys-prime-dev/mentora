<?php

declare(strict_types=1);

use CodeIgniter\Test\Filters\CITestStreamFilter;
use Tests\Support\DatabaseTestCase;
use Tests\Support\TestEnv;

/**
 * Phase 7: `user_profiles.active_role` (the old role switcher's saved choice) is dropped. `down()` brings back an
 * empty column; `profiles:export-active-role` keeps the values in a CSV first so they can be restored.
 *
 * @internal
 */
final class DropActiveRoleTest extends DatabaseTestCase
{
    /** @var list<int> */
    private array $userIds = [];

    /** A folder of this test's own, so a real export in writable/backups is never touched. */
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'active-role-export-' . uniqid();
        mkdir($this->dir);
        TestEnv::set('backup.path', $this->dir);
    }

    protected function tearDown(): void
    {
        $db = db_connect();
        $db->resetDataCache();

        // A test that failed between down() and up() must not leave the shared schema with the column.
        if ($db->fieldExists('active_role', 'user_profiles')) {
            $this->migration()->up();
            $db->resetDataCache();
        }

        if ($this->userIds !== []) {
            $db->table('user_profiles')->whereIn('user_id', $this->userIds)->delete();
            $db->table('users')->whereIn('id', $this->userIds)->delete();
        }

        TestEnv::restore();
        array_map('unlink', glob($this->dir . '/*') ?: []);
        rmdir($this->dir);

        parent::tearDown();
    }

    private function migration(): object
    {
        require_once APPPATH . 'Database/Migrations/2026-12-04-000006_DropActiveRoleFromUserProfiles.php';

        return new App\Database\Migrations\DropActiveRoleFromUserProfiles();
    }

    private function readdColumn(): void
    {
        $this->migration()->down();
        db_connect()->resetDataCache();
    }

    private function plant(?string $role): int
    {
        $db = db_connect();
        $db->table('users')->insert(['username' => 'ar' . uniqid(), 'active' => 1]);
        $id              = (int) $db->insertID();
        $this->userIds[] = $id;
        $db->table('user_profiles')->insert(['user_id' => $id, 'first_name' => 'Ada', 'last_name' => 'Lovelace', 'active_role' => $role]);

        return $id;
    }

    private function export(): string
    {
        CITestStreamFilter::registration();
        CITestStreamFilter::addOutputFilter();
        CITestStreamFilter::addErrorFilter();
        CITestStreamFilter::$buffer = '';
        command('profiles:export-active-role');
        $out = CITestStreamFilter::$buffer;
        CITestStreamFilter::removeOutputFilter();
        CITestStreamFilter::removeErrorFilter();

        return $out;
    }

    private function todayFile(string $suffix = ''): string
    {
        return $this->dir . '/active_role-' . date('Ymd') . $suffix . '.csv';
    }

    public function testColumnGone(): void
    {
        $this->assertFalse(db_connect()->fieldExists('active_role', 'user_profiles'));
    }

    public function testDownReaddsColumn(): void
    {
        $this->readdColumn();

        $column = db_connect()->query(
            "SELECT DATA_TYPE, CHARACTER_MAXIMUM_LENGTH, IS_NULLABLE, COLUMN_DEFAULT,
                (SELECT c2.COLUMN_NAME FROM information_schema.COLUMNS c2
                  WHERE c2.TABLE_SCHEMA = c.TABLE_SCHEMA AND c2.TABLE_NAME = c.TABLE_NAME AND c2.ORDINAL_POSITION = c.ORDINAL_POSITION - 1) AS previous
               FROM information_schema.COLUMNS c
              WHERE c.TABLE_SCHEMA = DATABASE() AND c.TABLE_NAME = ? AND c.COLUMN_NAME = 'active_role'",
            [db_connect()->prefixTable('user_profiles')]
        )->getRowArray();

        $this->assertNotNull($column);
        $this->assertSame('varchar', strtolower($column['DATA_TYPE']));
        $this->assertSame(50, (int) $column['CHARACTER_MAXIMUM_LENGTH'], 'same size as 2026-10-09-000002 created');
        $this->assertSame('YES', $column['IS_NULLABLE']);
        $this->assertContains($column['COLUMN_DEFAULT'], [null, 'NULL'], 'no default (MariaDB reports it as the string NULL)');
        $this->assertSame('program_id', $column['previous'], 'back in its original position');

        $id = $this->plant(null);
        $this->assertNull(db_connect()->table('user_profiles')->where('user_id', $id)->get()->getRow()->active_role);

        $this->migration()->up();
        db_connect()->resetDataCache();
        $this->assertFalse(db_connect()->fieldExists('active_role', 'user_profiles'));
    }

    public function testExportWritesEveryRowWithAValue(): void
    {
        $this->readdColumn();
        $instructor = $this->plant('instructor');
        $parent     = $this->plant('parent');
        $this->plant(null);
        $expected = db_connect()->table('user_profiles')->select('user_id, active_role')->where('active_role IS NOT NULL', null, false)->orderBy('user_id')->get()->getResultArray();

        $out = $this->export();

        $this->assertFileExists($this->todayFile());
        $rows = array_map(static fn (string $l): array => str_getcsv($l, ',', '"', ''), file($this->todayFile(), FILE_IGNORE_NEW_LINES));
        $this->assertSame(['user_id', 'active_role'], array_shift($rows));
        $this->assertSame(array_map(static fn (array $r): array => array_map('strval', array_values($r)), $expected), $rows);
        $this->assertContains([(string) $instructor, 'instructor'], $rows);
        $this->assertContains([(string) $parent, 'parent'], $rows);
        $this->assertStringContainsString('Exported ' . count($expected) . ' row(s)', $out);
    }

    public function testExportNeverOverwritesAnEarlierFile(): void
    {
        $this->readdColumn();
        $this->plant('student');

        $this->export();
        $first = file_get_contents($this->todayFile());

        $this->export();
        $this->assertFileExists($this->todayFile('-2'));
        $this->export();
        $this->assertFileExists($this->todayFile('-3'));

        $this->assertSame($first, file_get_contents($this->todayFile()), 'the earlier export is untouched');
    }

    public function testExportRefusesWhenTheColumnIsGone(): void
    {
        $out = $this->export();

        $this->assertStringContainsString('active_role column is already gone', $out);
        $this->assertSame([], glob($this->dir . '/*'));
    }

    public function testExportChangesNoData(): void
    {
        $this->readdColumn();
        $this->plant('dean');
        $this->plant(null);
        $before = db_connect()->table('user_profiles')->orderBy('user_id')->get()->getResultArray();

        $this->export();

        db_connect()->resetDataCache();
        $this->assertTrue(db_connect()->fieldExists('active_role', 'user_profiles'));
        $this->assertSame($before, db_connect()->table('user_profiles')->orderBy('user_id')->get()->getResultArray());
    }
}
