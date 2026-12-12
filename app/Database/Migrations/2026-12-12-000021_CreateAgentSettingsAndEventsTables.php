<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Tahap 2: pengaturan tingkat otonomi agen per tenant dan catatan aktivitas agen.
 */
class CreateAgentSettingsAndEventsTables extends Migration
{
    private const TABLE_ATTRS = [
        'ENGINE'  => 'InnoDB',
        'CHARSET' => 'utf8mb4',
        'COLLATE' => 'utf8mb4_unicode_ci',
    ];

    public function up()
    {
        if (! $this->db->tableExists('agent_settings')) {
            $this->forge->addField([
                'tenant_id'     => ['type' => 'BIGINT', 'unsigned' => true],
                'settings_json' => ['type' => 'TEXT'],
                'updated_by'    => ['type' => 'BIGINT', 'unsigned' => true, 'null' => true],
                'updated_at'    => ['type' => 'DATETIME'],
            ]);
            $this->forge->addPrimaryKey('tenant_id');
            $this->forge->addForeignKey('tenant_id', 'tenants', 'id', 'CASCADE', 'CASCADE', 'fk_agent_settings_tenant');
            $this->forge->createTable('agent_settings', true, self::TABLE_ATTRS);
        }

        if (! $this->db->tableExists('agent_events')) {
            $this->forge->addField([
                'id'         => ['type' => 'BIGINT', 'unsigned' => true, 'auto_increment' => true],
                'tenant_id'  => ['type' => 'BIGINT', 'unsigned' => true],
                'actor'      => ['type' => 'VARCHAR', 'constraint' => 10, 'default' => 'agent'],
                'user_id'    => ['type' => 'BIGINT', 'unsigned' => true, 'null' => true],
                'event_type' => ['type' => 'VARCHAR', 'constraint' => 40],
                'title'      => ['type' => 'VARCHAR', 'constraint' => 255],
                'detail'     => ['type' => 'VARCHAR', 'constraint' => 600, 'null' => true],
                'link'       => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
                'meta_json'  => ['type' => 'TEXT', 'null' => true],
                'created_at' => ['type' => 'DATETIME'],
            ]);
            $this->forge->addPrimaryKey('id');
            $this->forge->addKey(['tenant_id', 'created_at'], false, false, 'idx_agent_events_tenant_created');
            $this->forge->addKey(['tenant_id', 'event_type'], false, false, 'idx_agent_events_tenant_type');
            $this->forge->addForeignKey('tenant_id', 'tenants', 'id', 'CASCADE', 'CASCADE', 'fk_agent_events_tenant');
            $this->forge->createTable('agent_events', true, self::TABLE_ATTRS);
        }
    }

    public function down()
    {
        $this->forge->dropTable('agent_events', true);
        $this->forge->dropTable('agent_settings', true);
    }
}
