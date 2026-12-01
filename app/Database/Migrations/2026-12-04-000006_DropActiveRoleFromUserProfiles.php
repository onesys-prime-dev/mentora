<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Single identity, Phase 7: the role switcher is gone, so nothing reads the saved "active role" any more.
 * Run `php spark profiles:export-active-role` first (see docs/feature-development/single-identity/
 * runbook-drop-active-role.md); down() brings the column back empty and the CSV restores the values.
 */
class DropActiveRoleFromUserProfiles extends Migration
{
    public function up()
    {
        $this->forge->dropColumn('user_profiles', 'active_role');
    }

    public function down()
    {
        // As 2026-10-09-000002_AddActiveRoleToUserProfiles created it.
        $this->forge->addColumn('user_profiles', [
            'active_role' => [
                'type'       => 'VARCHAR',
                'constraint' => 50,
                'null'       => true,
                'after'      => 'program_id',
            ],
        ]);
    }
}
