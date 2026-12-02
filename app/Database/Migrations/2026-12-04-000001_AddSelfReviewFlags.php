<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Single identity D6/D32: a person may endorse, decide or sign off their own request or section. Each such step
 * is flagged "self-reviewed" so it is shown wherever the request or sign-off is viewed. Additive: existing rows get 0.
 */
class AddSelfReviewFlags extends Migration
{
    public function up()
    {
        $this->forge->addColumn('grade_override_requests', [
            'endorsed_self' => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0, 'after' => 'endorse_comment'],
            'decided_self'  => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0, 'after' => 'decision_reason'],
        ]);

        $this->forge->addColumn('grade_signoffs', [
            'signed_self' => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0, 'after' => 'signed_at'],
        ]);
    }

    public function down()
    {
        $this->forge->dropColumn('grade_override_requests', ['endorsed_self', 'decided_self']);
        $this->forge->dropColumn('grade_signoffs', ['signed_self']);
    }
}
