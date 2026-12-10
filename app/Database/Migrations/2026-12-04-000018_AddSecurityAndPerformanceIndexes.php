<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddSecurityAndPerformanceIndexes extends Migration
{
    public function up()
    {
        $this->db->resetDataCache();

        if (! $this->db->fieldExists('session_version', 'users')) {
            $this->forge->addColumn('users', [
                'session_version' => [
                    'type'       => 'INT',
                    'constraint' => 11,
                    'unsigned'   => true,
                    'default'    => 1,
                    'after'      => 'must_change_password',
                ],
            ]);
        }

        $this->ensureIndex('users', 'idx_users_email_active', '(`email`, `is_active`)');
        $this->ensureIndex('users', 'idx_users_tenant_role_active_name', '(`tenant_id`, `role`, `is_active`, `name`)');
        $this->ensureIndex('products', 'idx_products_tenant_archived_name', '(`tenant_id`, `archived_at`, `name`)');
        $this->ensureIndex('stock_transactions', 'idx_tx_tenant_wh_id', '(`tenant_id`, `warehouse_id`, `id`)');
        $this->ensureIndex('warehouse_stocks', 'idx_ws_tenant_wh_qty', '(`tenant_id`, `warehouse_id`, `quantity`)');
    }

    public function down()
    {
        $this->db->resetDataCache();

        $this->dropIndexIfExists('users', 'idx_users_email_active');
        $this->dropIndexIfExists('users', 'idx_users_tenant_role_active_name');
        $this->dropIndexIfExists('products', 'idx_products_tenant_archived_name');
        $this->dropIndexIfExists('stock_transactions', 'idx_tx_tenant_wh_id');
        $this->dropIndexIfExists('warehouse_stocks', 'idx_ws_tenant_wh_qty');

        if ($this->db->fieldExists('session_version', 'users')) {
            $this->forge->dropColumn('users', 'session_version');
        }
    }

    private function ensureIndex(string $table, string $indexName, string $columnsSql): void
    {
        $exists = $this->db->query("SHOW INDEX FROM `{$table}` WHERE Key_name = ?", [$indexName])->getRowArray() !== null;
        if (! $exists) {
            $this->db->query("ALTER TABLE `{$table}` ADD INDEX `{$indexName}` {$columnsSql}");
        }
    }

    private function dropIndexIfExists(string $table, string $indexName): void
    {
        $exists = $this->db->query("SHOW INDEX FROM `{$table}` WHERE Key_name = ?", [$indexName])->getRowArray() !== null;
        if ($exists) {
            $this->db->query("ALTER TABLE `{$table}` DROP INDEX `{$indexName}`");
        }
    }
}
