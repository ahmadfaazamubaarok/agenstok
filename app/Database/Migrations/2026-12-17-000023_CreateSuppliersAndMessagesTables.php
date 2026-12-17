<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Kelola supplier + percakapan WhatsApp agen dengan supplier.
 * - suppliers: data supplier per tenant (nomor WA, lead time).
 * - products.default_supplier_id: supplier utama produk (dipakai saat restock dipecah per supplier).
 * - purchase_orders.supplier_id: supplier tujuan pesanan.
 * - supplier_messages: pesan keluar (dari agen, disetujui manusia) dan balasan masuk dari supplier.
 */
class CreateSuppliersAndMessagesTables extends Migration
{
    private const TABLE_ATTRS = [
        'ENGINE'  => 'InnoDB',
        'CHARSET' => 'utf8mb4',
        'COLLATE' => 'utf8mb4_unicode_ci',
    ];

    public function up()
    {
        if (! $this->db->tableExists('suppliers')) {
            $this->forge->addField([
                'id'             => ['type' => 'BIGINT', 'unsigned' => true, 'auto_increment' => true],
                'uuid'           => ['type' => 'CHAR', 'constraint' => 36],
                'tenant_id'      => ['type' => 'BIGINT', 'unsigned' => true],
                'name'           => ['type' => 'VARCHAR', 'constraint' => 120],
                'contact_name'   => ['type' => 'VARCHAR', 'constraint' => 120, 'null' => true],
                'phone'          => ['type' => 'VARCHAR', 'constraint' => 20, 'null' => true],
                'email'          => ['type' => 'VARCHAR', 'constraint' => 160, 'null' => true],
                'address'        => ['type' => 'VARCHAR', 'constraint' => 500, 'null' => true],
                'lead_time_days' => ['type' => 'SMALLINT', 'unsigned' => true, 'default' => 3],
                'notes'          => ['type' => 'VARCHAR', 'constraint' => 1000, 'null' => true],
                'archived_at'    => ['type' => 'DATETIME', 'null' => true],
                'created_at'     => ['type' => 'DATETIME'],
                'updated_at'     => ['type' => 'DATETIME'],
            ]);
            $this->forge->addPrimaryKey('id');
            $this->forge->addUniqueKey('uuid', 'uq_suppliers_uuid');
            $this->forge->addKey(['tenant_id', 'name'], false, false, 'idx_suppliers_tenant_name');
            $this->forge->addKey(['tenant_id', 'phone'], false, false, 'idx_suppliers_tenant_phone');
            $this->forge->addForeignKey('tenant_id', 'tenants', 'id', 'CASCADE', 'CASCADE', 'fk_suppliers_tenant');
            $this->forge->createTable('suppliers', true, self::TABLE_ATTRS);
        }

        if (! $this->db->fieldExists('default_supplier_id', 'products')) {
            $this->forge->addColumn('products', [
                'default_supplier_id' => ['type' => 'BIGINT', 'unsigned' => true, 'null' => true, 'after' => 'unit_id'],
            ]);
            $this->db->query('ALTER TABLE products ADD KEY idx_products_supplier (tenant_id, default_supplier_id)');
        }

        if (! $this->db->fieldExists('supplier_id', 'purchase_orders')) {
            $this->forge->addColumn('purchase_orders', [
                'supplier_id' => ['type' => 'BIGINT', 'unsigned' => true, 'null' => true, 'after' => 'warehouse_id'],
            ]);
            $this->db->query('ALTER TABLE purchase_orders ADD KEY idx_po_supplier (tenant_id, supplier_id)');
        }

        if (! $this->db->tableExists('supplier_messages')) {
            $this->forge->addField([
                'id'                => ['type' => 'BIGINT', 'unsigned' => true, 'auto_increment' => true],
                'tenant_id'         => ['type' => 'BIGINT', 'unsigned' => true],
                'supplier_id'       => ['type' => 'BIGINT', 'unsigned' => true, 'null' => true],
                'purchase_order_id' => ['type' => 'BIGINT', 'unsigned' => true, 'null' => true],
                'direction'         => ['type' => 'VARCHAR', 'constraint' => 3],
                'channel'           => ['type' => 'VARCHAR', 'constraint' => 12, 'default' => 'wa_gateway'],
                'status'            => ['type' => 'VARCHAR', 'constraint' => 12],
                'phone'             => ['type' => 'VARCHAR', 'constraint' => 20, 'null' => true],
                'body'              => ['type' => 'TEXT'],
                'wa_message_id'     => ['type' => 'VARCHAR', 'constraint' => 120, 'null' => true],
                'agent_summary'     => ['type' => 'VARCHAR', 'constraint' => 600, 'null' => true],
                'error'             => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
                'sent_by'           => ['type' => 'BIGINT', 'unsigned' => true, 'null' => true],
                'read_at'           => ['type' => 'DATETIME', 'null' => true],
                'created_at'        => ['type' => 'DATETIME'],
            ]);
            $this->forge->addPrimaryKey('id');
            $this->forge->addKey(['tenant_id', 'supplier_id', 'created_at'], false, false, 'idx_supmsg_supplier');
            $this->forge->addKey(['tenant_id', 'purchase_order_id'], false, false, 'idx_supmsg_po');
            $this->forge->addKey(['tenant_id', 'direction', 'read_at'], false, false, 'idx_supmsg_unread');
            $this->forge->addKey('wa_message_id', false, false, 'idx_supmsg_waid');
            $this->forge->addForeignKey('tenant_id', 'tenants', 'id', 'CASCADE', 'CASCADE', 'fk_supmsg_tenant');
            $this->forge->createTable('supplier_messages', true, self::TABLE_ATTRS);
        }
    }

    public function down()
    {
        $this->forge->dropTable('supplier_messages', true);
        if ($this->db->fieldExists('supplier_id', 'purchase_orders')) {
            $this->db->query('ALTER TABLE purchase_orders DROP KEY idx_po_supplier');
            $this->forge->dropColumn('purchase_orders', 'supplier_id');
        }
        if ($this->db->fieldExists('default_supplier_id', 'products')) {
            $this->db->query('ALTER TABLE products DROP KEY idx_products_supplier');
            $this->forge->dropColumn('products', 'default_supplier_id');
        }
        $this->forge->dropTable('suppliers', true);
    }
}
