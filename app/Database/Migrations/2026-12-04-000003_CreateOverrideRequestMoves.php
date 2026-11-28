<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Single identity D33: the record of each open override request moved back to its requester's step, with the
 * status it had, so the move can be undone. New table only; rows are never deleted (a revert sets reverted_at).
 */
class CreateOverrideRequestMoves extends Migration
{
    public function up()
    {
        $this->forge->addField([
            'id'              => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
            'request_id'      => ['type' => 'INT', 'unsigned' => true],
            'previous_status' => ['type' => 'VARCHAR', 'constraint' => 30],
            'new_status'      => ['type' => 'VARCHAR', 'constraint' => 30],
            'moved_at'        => ['type' => 'DATETIME'],
            'reverted_at'     => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey('request_id');
        $this->forge->createTable('override_request_moves');
    }

    public function down()
    {
        $this->forge->dropTable('override_request_moves', true);
    }
}
