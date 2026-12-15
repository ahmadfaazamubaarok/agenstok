<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Tahap 3: rencana kerja bertahap agen (task decomposition yang terlihat).
 * Agen memecah permintaan besar menjadi langkah, pengguna menyetujui rencananya,
 * lalu langkah dijalankan satu per satu dan statusnya disimpan di sini.
 */
class CreateAgentPlansTable extends Migration
{
    private const TABLE_ATTRS = [
        'ENGINE'  => 'InnoDB',
        'CHARSET' => 'utf8mb4',
        'COLLATE' => 'utf8mb4_unicode_ci',
    ];

    public function up()
    {
        if ($this->db->tableExists('agent_plans')) {
            return;
        }

        $this->forge->addField([
            'id'              => ['type' => 'BIGINT', 'unsigned' => true, 'auto_increment' => true],
            'uuid'            => ['type' => 'CHAR', 'constraint' => 36],
            'tenant_id'       => ['type' => 'BIGINT', 'unsigned' => true],
            'user_id'         => ['type' => 'BIGINT', 'unsigned' => true],
            'chat_session_id' => ['type' => 'BIGINT', 'unsigned' => true, 'null' => true],
            'goal'            => ['type' => 'VARCHAR', 'constraint' => 255],
            'request_text'    => ['type' => 'VARCHAR', 'constraint' => 1000, 'null' => true],
            'status'          => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'proposed'],
            'steps_json'      => ['type' => 'MEDIUMTEXT'],
            'running_since'   => ['type' => 'DATETIME', 'null' => true],
            'approved_at'     => ['type' => 'DATETIME', 'null' => true],
            'finished_at'     => ['type' => 'DATETIME', 'null' => true],
            'created_at'      => ['type' => 'DATETIME'],
            'updated_at'      => ['type' => 'DATETIME'],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey('uuid', 'uq_agent_plans_uuid');
        $this->forge->addKey(['tenant_id', 'user_id', 'status'], false, false, 'idx_agent_plans_tenant_user_status');
        $this->forge->addForeignKey('tenant_id', 'tenants', 'id', 'CASCADE', 'CASCADE', 'fk_agent_plans_tenant');
        $this->forge->createTable('agent_plans', true, self::TABLE_ATTRS);
    }

    public function down()
    {
        $this->forge->dropTable('agent_plans', true);
    }
}
