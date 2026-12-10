<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddPerformanceIndexes extends Migration
{
    public function up()
    {
        $this->db->resetDataCache();

        $this->ensureIndex('stock_transaction_items', 'idx_sti_tenant_product_tx', '(`tenant_id`, `product_id`, `transaction_id`)');
        $this->ensureIndex('stock_transactions', 'idx_st_tenant_date_wh', '(`tenant_id`, `transaction_date`, `warehouse_id`)');
        $this->ensureIndex('activity_logs', 'idx_al_created_at', '(`created_at`)');
    }

    public function down()
    {
        $this->db->resetDataCache();

        $this->dropIndexIfExists('stock_transaction_items', 'idx_sti_tenant_product_tx');
        $this->dropIndexIfExists('stock_transactions', 'idx_st_tenant_date_wh');
        $this->dropIndexIfExists('activity_logs', 'idx_al_created_at');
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
