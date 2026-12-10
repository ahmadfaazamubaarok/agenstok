<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateStockTransactionItemsTable extends Migration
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
            'transaction_id' => [
                'type'     => 'BIGINT',
                'unsigned' => true,
            ],
            'product_id' => [
                'type'     => 'BIGINT',
                'unsigned' => true,
            ],
            'qty_change' => [
                'type'       => 'DECIMAL',
                'constraint' => '18,3',
            ],
            'qty_before' => [
                'type'       => 'DECIMAL',
                'constraint' => '18,3',
            ],
            'qty_after' => [
                'type'       => 'DECIMAL',
                'constraint' => '18,3',
            ],
            'line_notes' => [
                'type'       => 'VARCHAR',
                'constraint' => 255,
                'null'       => true,
            ],
        ]);

        $this->forge->addPrimaryKey('id');
        $this->forge->addKey(['tenant_id', 'transaction_id'], false, false, 'idx_sti_tenant_tx');
        $this->forge->addKey(['tenant_id', 'product_id'], false, false, 'idx_sti_tenant_product');
        $this->forge->addForeignKey('tenant_id', 'tenants', 'id', 'CASCADE', 'RESTRICT', 'fk_sti_tenant');
        $this->forge->addForeignKey(['tenant_id', 'transaction_id'], 'stock_transactions', ['tenant_id', 'id'], 'CASCADE', 'RESTRICT', 'fk_sti_tx');
        $this->forge->addForeignKey(['tenant_id', 'product_id'], 'products', ['tenant_id', 'id'], 'CASCADE', 'RESTRICT', 'fk_sti_product');
        $this->forge->createTable('stock_transaction_items', true, [
            'ENGINE'  => 'InnoDB',
            'CHARSET' => 'utf8mb4',
            'COLLATE' => 'utf8mb4_unicode_ci',
        ]);
    }

    public function down()
    {
        $this->forge->dropTable('stock_transaction_items', true);
    }
}
