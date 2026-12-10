<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateWarehouseStocksTable extends Migration
{
    public function up()
    {
        $this->forge->addField([
            'id' => [
                'type'           => 'BIGINT',
                'unsigned'       => true,
                'auto_increment' => true,
            ],
            'tenant_id' => [
                'type'     => 'BIGINT',
                'unsigned' => true,
            ],
            'warehouse_id' => [
                'type'     => 'BIGINT',
                'unsigned' => true,
            ],
            'product_id' => [
                'type'     => 'BIGINT',
                'unsigned' => true,
            ],
            'quantity' => [
                'type'       => 'DECIMAL',
                'constraint' => '18,3',
                'default'    => '0.000',
            ],
            'min_stock' => [
                'type'       => 'DECIMAL',
                'constraint' => '18,3',
                'default'    => '0.000',
            ],
            'updated_at' => [
                'type' => 'DATETIME',
                'null' => true,
            ],
        ]);

        $this->forge->addPrimaryKey('id');
        $this->forge->addKey('tenant_id', false, false, 'idx_warehouse_stocks_tenant');
        $this->forge->addUniqueKey(['tenant_id', 'warehouse_id', 'product_id'], 'uq_warehouse_stocks_key');
        $this->forge->addForeignKey('tenant_id', 'tenants', 'id', 'CASCADE', 'RESTRICT', 'fk_ws_tenant');
        $this->forge->addForeignKey(['tenant_id', 'warehouse_id'], 'warehouses', ['tenant_id', 'id'], 'CASCADE', 'RESTRICT', 'fk_ws_warehouse');
        $this->forge->addForeignKey(['tenant_id', 'product_id'], 'products', ['tenant_id', 'id'], 'CASCADE', 'RESTRICT', 'fk_ws_product');
        $this->forge->createTable('warehouse_stocks', true, [
            'ENGINE'  => 'InnoDB',
            'CHARSET' => 'utf8mb4',
            'COLLATE' => 'utf8mb4_unicode_ci',
        ]);

        $this->db->query('ALTER TABLE warehouse_stocks ADD CONSTRAINT chk_warehouse_stocks_non_negative CHECK (quantity >= 0)');
    }

    public function down()
    {
        $this->forge->dropTable('warehouse_stocks', true);
    }
}
