<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateWarehouseUserAccessTable extends Migration
{
    public function up()
    {
        $this->forge->addField([
            'tenant_id' => [
                'type'     => 'BIGINT',
                'unsigned' => true,
            ],
            'user_id' => [
                'type'     => 'BIGINT',
                'unsigned' => true,
            ],
            'warehouse_id' => [
                'type'     => 'BIGINT',
                'unsigned' => true,
            ],
        ]);

        $this->forge->addPrimaryKey(['user_id', 'warehouse_id']);
        $this->forge->addKey(['tenant_id', 'warehouse_id'], false, false, 'idx_wua_tenant_warehouse');
        $this->forge->addForeignKey(
            ['tenant_id', 'user_id'],
            'users',
            ['tenant_id', 'id'],
            'CASCADE',
            'CASCADE',
            'fk_wua_user'
        );
        $this->forge->addForeignKey(
            ['tenant_id', 'warehouse_id'],
            'warehouses',
            ['tenant_id', 'id'],
            'CASCADE',
            'CASCADE',
            'fk_wua_warehouse'
        );
        $this->forge->createTable('warehouse_user_access', true, [
            'ENGINE'  => 'InnoDB',
            'CHARSET' => 'utf8mb4',
            'COLLATE' => 'utf8mb4_unicode_ci',
        ]);
    }

    public function down()
    {
        $this->forge->dropTable('warehouse_user_access', true);
    }
}
