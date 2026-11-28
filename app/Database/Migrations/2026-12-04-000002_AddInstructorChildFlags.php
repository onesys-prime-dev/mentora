<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Single identity D7/D35: when an instructor grades or asks to change the grade of their own child (a parent-student
 * link exists at that moment), that is stored. Additive: existing rows get 0 and are not rewritten.
 */
class AddInstructorChildFlags extends Migration
{
    public function up()
    {
        $this->forge->addColumn('gradebook_records', [
            'graded_by_parent' => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
        ]);

        $this->forge->addColumn('grade_override_requests', [
            'requester_is_parent' => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0, 'after' => 'requester_role'],
        ]);
    }

    public function down()
    {
        $this->forge->dropColumn('gradebook_records', ['graded_by_parent']);
        $this->forge->dropColumn('grade_override_requests', ['requester_is_parent']);
    }
}
