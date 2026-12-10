<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateStockTransactionsTable extends Migration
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
            'transaction_no' => [
                'type'       => 'VARCHAR',
                'constraint' => 32,
            ],
            'type' => [
                'type'       => 'ENUM',
                'constraint' => ['in', 'out', 'adjustment', 'reversal'],
            ],
            'warehouse_id' => [
                'type'     => 'BIGINT',
                'unsigned' => true,
            ],
            'status' => [
                'type'       => 'ENUM',
                'constraint' => ['posted', 'reversed'],
                'default'    => 'posted',
            ],
            'reason' => [
                'type'       => 'VARCHAR',
                'constraint' => 32,
                'null'       => true,
            ],
            'reference_no' => [
                'type'       => 'VARCHAR',
                'constraint' => 64,
                'null'       => true,
            ],
            'notes' => [
                'type' => 'TEXT',
                'null' => true,
            ],
            'transaction_date' => [
                'type' => 'DATE',
            ],
            'reverses_transaction_id' => [
                'type'     => 'BIGINT',
                'unsigned' => true,
                'null'     => true,
            ],
            'created_by' => [
                'type'     => 'BIGINT',
                'unsigned' => true,
            ],
            'created_at' => [
                'type' => 'DATETIME',
            ],
        ]);

        $this->forge->addPrimaryKey('id');
        $this->forge->addKey(['tenant_id', 'warehouse_id', 'transaction_date'], false, false, 'idx_st_tenant_wh_date');
        $this->forge->addKey(['tenant_id', 'type', 'status'], false, false, 'idx_st_tenant_type_status');
        $this->forge->addUniqueKey(['tenant_id', 'transaction_no'], 'uq_st_tenant_no');
        $this->forge->addUniqueKey(['tenant_id', 'id'], 'uq_st_tenant_id');
        $this->forge->addForeignKey('tenant_id', 'tenants', 'id', 'CASCADE', 'RESTRICT', 'fk_st_tenant');
        $this->forge->addForeignKey(['tenant_id', 'warehouse_id'], 'warehouses', ['tenant_id', 'id'], 'CASCADE', 'RESTRICT', 'fk_st_warehouse');
        $this->forge->addForeignKey(['tenant_id', 'created_by'], 'users', ['tenant_id', 'id'], 'CASCADE', 'RESTRICT', 'fk_st_user');
        $this->forge->addForeignKey(['tenant_id', 'reverses_transaction_id'], 'stock_transactions', ['tenant_id', 'id'], 'CASCADE', 'RESTRICT', 'fk_st_reverses');
        $this->forge->createTable('stock_transactions', true, [
            'ENGINE'  => 'InnoDB',
            'CHARSET' => 'utf8mb4',
            'COLLATE' => 'utf8mb4_unicode_ci',
        ]);
    }

    public function down()
    {
        $this->forge->dropTable('stock_transactions', true);
    }
}
