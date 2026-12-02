<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Single identity D29: Monitor's week-over-week trends. One row per scope (a program or a college), term and week
 * (week_start = that week's Monday), written by `spark monitor:snapshot`. New table only; nothing else changes.
 */
class CreateMonitorSnapshots extends Migration
{
    public function up()
    {
        $this->forge->addField([
            'id'           => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
            'scope_type'   => ['type' => 'VARCHAR', 'constraint' => 10],
            'scope_id'     => ['type' => 'INT', 'unsigned' => true],
            'term_id'      => ['type' => 'INT', 'unsigned' => true],
            'week_start'   => ['type' => 'DATE'],
            'sections'     => ['type' => 'INT', 'unsigned' => true, 'default' => 0],
            'avg_progress' => ['type' => 'DECIMAL', 'constraint' => '5,1', 'null' => true],
            'at_risk'      => ['type' => 'INT', 'unsigned' => true, 'default' => 0],
            'inactive'     => ['type' => 'INT', 'unsigned' => true, 'default' => 0],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['scope_type', 'scope_id', 'term_id', 'week_start'], 'monitor_snapshots_scope_week');
        $this->forge->createTable('monitor_snapshots');
    }

    public function down()
    {
        $this->forge->dropTable('monitor_snapshots', true);
    }
}
