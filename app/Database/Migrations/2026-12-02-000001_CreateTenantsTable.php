<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateTenantsTable extends Migration
{
    public function up()
    {
        $this->forge->addField([
            'id' => [
                'type'           => 'BIGINT',
                'unsigned'       => true,
                'auto_increment' => true,
            ],
            'name' => [
                'type'       => 'VARCHAR',
                'constraint' => 150,
            ],
            'subdomain' => [
                'type'       => 'VARCHAR',
                'constraint' => 63,
            ],
            'status' => [
                'type'       => 'ENUM',
                'constraint' => ['active', 'suspended', 'inactive'],
                'default'    => 'active',
            ],
            'plan' => [
                'type'       => 'ENUM',
                'constraint' => ['trial', 'standard'],
                'default'    => 'trial',
            ],
            'trial_ends_at' => [
                'type' => 'DATETIME',
                'null' => true,
            ],
            'max_warehouses' => [
                'type'     => 'INT',
                'unsigned' => true,
                'null'     => true,
            ],
            'max_users' => [
                'type'     => 'INT',
                'unsigned' => true,
                'null'     => true,
            ],
            'max_products' => [
                'type'     => 'INT',
                'unsigned' => true,
                'null'     => true,
            ],
            'created_at' => [
                'type' => 'DATETIME',
                'null' => true,
            ],
            'updated_at' => [
                'type' => 'DATETIME',
                'null' => true,
            ],
        ]);

        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey('subdomain', 'uq_tenants_subdomain');
        $this->forge->addKey('status', false, false, 'idx_tenants_status');
        $this->forge->createTable('tenants', true, [
            'ENGINE'  => 'InnoDB',
            'CHARSET' => 'utf8mb4',
            'COLLATE' => 'utf8mb4_unicode_ci',
        ]);
    }

    public function down()
    {
        $this->forge->dropTable('tenants', true);
    }
}
