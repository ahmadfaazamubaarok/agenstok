<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateTenantCountersTable extends Migration
{
    public function up()
    {
        $this->forge->addField([
            'tenant_id' => [
                'type'     => 'BIGINT',
                'unsigned' => true,
            ],
            'counter_key' => [
                'type'       => 'VARCHAR',
                'constraint' => 32,
            ],
            'last_number' => [
                'type'     => 'BIGINT',
                'unsigned' => true,
                'default'  => 0,
            ],
        ]);

        $this->forge->addPrimaryKey(['tenant_id', 'counter_key']);
        $this->forge->addForeignKey('tenant_id', 'tenants', 'id', 'CASCADE', 'CASCADE', 'fk_tenant_counters_tenant');
        $this->forge->createTable('tenant_counters', true, [
            'ENGINE'  => 'InnoDB',
            'CHARSET' => 'utf8mb4',
            'COLLATE' => 'utf8mb4_unicode_ci',
        ]);
    }

    public function down()
    {
        $this->forge->dropTable('tenant_counters', true);
    }
}
