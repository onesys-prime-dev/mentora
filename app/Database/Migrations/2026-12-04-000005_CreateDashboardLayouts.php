<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Single identity D3: each person's own home layout, one JSON ({"order": [...], "hidden": [...]}) over every
 * widget of every role they hold. No row = the default layout. New table only; nothing else changes.
 */
class CreateDashboardLayouts extends Migration
{
    public function up()
    {
        $this->forge->addField([
            'user_id'    => ['type' => 'INT', 'unsigned' => true],
            'layout'     => ['type' => 'TEXT'],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('user_id', true);
        $this->forge->createTable('dashboard_layouts');
    }

    public function down()
    {
        $this->forge->dropTable('dashboard_layouts', true);
    }
}
