<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Pesanan pembelian (PO) dan inbox usulan agen.
 *
 * Alur restock: usulan agen → disetujui owner → PO berstatus "ordered" →
 * barang diterima gudang → stok masuk tercatat (reference_no = nomor PO).
 */
class CreatePurchaseOrderAndAgentTables extends Migration
{
    private const TABLE_ATTRS = [
        'ENGINE'  => 'InnoDB',
        'CHARSET' => 'utf8mb4',
        'COLLATE' => 'utf8mb4_unicode_ci',
    ];

    public function up()
    {
        if (! $this->db->tableExists('agent_runs')) {
            $this->forge->addField([
                'id'           => ['type' => 'BIGINT', 'unsigned' => true, 'auto_increment' => true],
                'tenant_id'    => ['type' => 'BIGINT', 'unsigned' => true],
                'kind'         => ['type' => 'VARCHAR', 'constraint' => 40],
                'triggered_by' => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'cron'],
                'status'       => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'running'],
                'summary'      => ['type' => 'TEXT', 'null' => true],
                'stats_json'   => ['type' => 'TEXT', 'null' => true],
                'started_at'   => ['type' => 'DATETIME'],
                'finished_at'  => ['type' => 'DATETIME', 'null' => true],
            ]);
            $this->forge->addPrimaryKey('id');
            $this->forge->addKey(['tenant_id', 'kind', 'started_at'], false, false, 'idx_agent_runs_tenant_kind');
            $this->forge->addForeignKey('tenant_id', 'tenants', 'id', 'CASCADE', 'CASCADE', 'fk_agent_runs_tenant');
            $this->forge->createTable('agent_runs', true, self::TABLE_ATTRS);
        }

        if (! $this->db->tableExists('agent_proposals')) {
            $this->forge->addField([
                'id'            => ['type' => 'BIGINT', 'unsigned' => true, 'auto_increment' => true],
                'uuid'          => ['type' => 'CHAR', 'constraint' => 36],
                'tenant_id'     => ['type' => 'BIGINT', 'unsigned' => true],
                'run_id'        => ['type' => 'BIGINT', 'unsigned' => true, 'null' => true],
                'kind'          => ['type' => 'VARCHAR', 'constraint' => 30],
                'severity'      => ['type' => 'VARCHAR', 'constraint' => 10, 'default' => 'medium'],
                'status'        => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'pending'],
                'warehouse_id'  => ['type' => 'BIGINT', 'unsigned' => true, 'null' => true],
                'title'         => ['type' => 'VARCHAR', 'constraint' => 200],
                'summary'       => ['type' => 'VARCHAR', 'constraint' => 500, 'null' => true],
                'payload_json'  => ['type' => 'MEDIUMTEXT', 'null' => true],
                'dedupe_key'    => ['type' => 'VARCHAR', 'constraint' => 120],
                'decided_by'    => ['type' => 'BIGINT', 'unsigned' => true, 'null' => true],
                'decided_at'    => ['type' => 'DATETIME', 'null' => true],
                'decision_note' => ['type' => 'VARCHAR', 'constraint' => 500, 'null' => true],
                'result_ref'    => ['type' => 'VARCHAR', 'constraint' => 60, 'null' => true],
                'created_at'    => ['type' => 'DATETIME'],
                'updated_at'    => ['type' => 'DATETIME'],
            ]);
            $this->forge->addPrimaryKey('id');
            $this->forge->addUniqueKey('uuid', 'uq_agent_proposals_uuid');
            $this->forge->addKey(['tenant_id', 'status', 'created_at'], false, false, 'idx_agent_proposals_tenant_status');
            $this->forge->addKey(['tenant_id', 'dedupe_key'], false, false, 'idx_agent_proposals_dedupe');
            $this->forge->addForeignKey('tenant_id', 'tenants', 'id', 'CASCADE', 'CASCADE', 'fk_agent_proposals_tenant');
            $this->forge->createTable('agent_proposals', true, self::TABLE_ATTRS);
        }

        if (! $this->db->tableExists('purchase_orders')) {
            $this->forge->addField([
                'id'             => ['type' => 'BIGINT', 'unsigned' => true, 'auto_increment' => true],
                'uuid'           => ['type' => 'CHAR', 'constraint' => 36],
                'tenant_id'      => ['type' => 'BIGINT', 'unsigned' => true],
                'po_no'          => ['type' => 'VARCHAR', 'constraint' => 40],
                'warehouse_id'   => ['type' => 'BIGINT', 'unsigned' => true],
                'status'         => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'ordered'],
                'source'         => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'manual'],
                'proposal_id'    => ['type' => 'BIGINT', 'unsigned' => true, 'null' => true],
                'supplier_name'  => ['type' => 'VARCHAR', 'constraint' => 120, 'null' => true],
                'notes'          => ['type' => 'TEXT', 'null' => true],
                'expected_date'  => ['type' => 'DATE', 'null' => true],
                'total_estimate' => ['type' => 'DECIMAL', 'constraint' => '18,2', 'default' => '0.00'],
                'created_by'     => ['type' => 'BIGINT', 'unsigned' => true],
                'created_at'     => ['type' => 'DATETIME'],
                'updated_at'     => ['type' => 'DATETIME'],
                'received_at'    => ['type' => 'DATETIME', 'null' => true],
                'cancelled_at'   => ['type' => 'DATETIME', 'null' => true],
            ]);
            $this->forge->addPrimaryKey('id');
            $this->forge->addUniqueKey('uuid', 'uq_purchase_orders_uuid');
            $this->forge->addUniqueKey(['tenant_id', 'po_no'], 'uq_purchase_orders_tenant_no');
            $this->forge->addKey(['tenant_id', 'status', 'created_at'], false, false, 'idx_purchase_orders_tenant_status');
            $this->forge->addForeignKey('tenant_id', 'tenants', 'id', 'CASCADE', 'CASCADE', 'fk_purchase_orders_tenant');
            $this->forge->addForeignKey('warehouse_id', 'warehouses', 'id', 'RESTRICT', 'CASCADE', 'fk_purchase_orders_warehouse');
            $this->forge->createTable('purchase_orders', true, self::TABLE_ATTRS);
        }

        if (! $this->db->tableExists('purchase_order_items')) {
            $this->forge->addField([
                'id'                => ['type' => 'BIGINT', 'unsigned' => true, 'auto_increment' => true],
                'tenant_id'         => ['type' => 'BIGINT', 'unsigned' => true],
                'purchase_order_id' => ['type' => 'BIGINT', 'unsigned' => true],
                'product_id'        => ['type' => 'BIGINT', 'unsigned' => true],
                'ordered_qty'       => ['type' => 'DECIMAL', 'constraint' => '18,3'],
                'received_qty'      => ['type' => 'DECIMAL', 'constraint' => '18,3', 'default' => '0.000'],
                'unit_price'        => ['type' => 'DECIMAL', 'constraint' => '18,2', 'default' => '0.00'],
                'reason'            => ['type' => 'VARCHAR', 'constraint' => 160, 'null' => true],
            ]);
            $this->forge->addPrimaryKey('id');
            $this->forge->addUniqueKey(['purchase_order_id', 'product_id'], 'uq_po_items_po_product');
            $this->forge->addKey(['tenant_id', 'product_id'], false, false, 'idx_po_items_tenant_product');
            $this->forge->addForeignKey('purchase_order_id', 'purchase_orders', 'id', 'CASCADE', 'CASCADE', 'fk_po_items_po');
            $this->forge->addForeignKey('product_id', 'products', 'id', 'RESTRICT', 'CASCADE', 'fk_po_items_product');
            $this->forge->createTable('purchase_order_items', true, self::TABLE_ATTRS);
        }
    }

    public function down()
    {
        $this->forge->dropTable('purchase_order_items', true);
        $this->forge->dropTable('purchase_orders', true);
        $this->forge->dropTable('agent_proposals', true);
        $this->forge->dropTable('agent_runs', true);
    }
}
