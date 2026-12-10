<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateProductsTable extends Migration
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
            'sku' => [
                'type'       => 'VARCHAR',
                'constraint' => 64,
            ],
            'barcode' => [
                'type'       => 'VARCHAR',
                'constraint' => 64,
                'null'       => true,
            ],
            'name' => [
                'type'       => 'VARCHAR',
                'constraint' => 200,
            ],
            'description' => [
                'type' => 'TEXT',
                'null' => true,
            ],
            'category_id' => [
                'type'     => 'BIGINT',
                'unsigned' => true,
                'null'     => true,
            ],
            'unit_id' => [
                'type'     => 'BIGINT',
                'unsigned' => true,
            ],
            'default_min_stock' => [
                'type'       => 'DECIMAL',
                'constraint' => '18,3',
                'default'    => '0.000',
            ],
            'archived_at' => [
                'type' => 'DATETIME',
                'null' => true,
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
        $this->forge->addKey(['tenant_id', 'name'], false, false, 'idx_products_tenant_name');
        $this->forge->addUniqueKey(['tenant_id', 'sku'], 'uq_products_tenant_sku');
        $this->forge->addUniqueKey(['tenant_id', 'barcode'], 'uq_products_tenant_barcode');
        $this->forge->addUniqueKey(['tenant_id', 'id'], 'uq_products_tenant_id');
        $this->forge->addForeignKey('tenant_id', 'tenants', 'id', 'CASCADE', 'RESTRICT', 'fk_products_tenant');
        $this->forge->addForeignKey(['tenant_id', 'category_id'], 'categories', ['tenant_id', 'id'], 'CASCADE', 'RESTRICT', 'fk_products_category');
        $this->forge->addForeignKey(['tenant_id', 'unit_id'], 'units', ['tenant_id', 'id'], 'CASCADE', 'RESTRICT', 'fk_products_unit');
        $this->forge->createTable('products', true, [
            'ENGINE'  => 'InnoDB',
            'CHARSET' => 'utf8mb4',
            'COLLATE' => 'utf8mb4_unicode_ci',
        ]);
    }

    public function down()
    {
        $this->forge->dropTable('products', true);
    }
}
