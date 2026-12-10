<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddUuidToEntities extends Migration
{
    /** @var list<string> */
    private array $tables = [
        'tenants',
        'users',
        'units',
        'warehouses',
        'categories',
        'products',
        'stock_transactions',
    ];

    public function up()
    {
        $this->db->resetDataCache();

        foreach ($this->tables as $table) {
            $colExists = $this->db->query("SHOW COLUMNS FROM `{$table}` LIKE 'uuid'")->getRowArray() !== null;
            if (! $colExists) {
                $this->forge->addColumn($table, [
                    'uuid' => [
                        'type'       => 'CHAR',
                        'constraint' => 36,
                        'null'       => true,
                        'after'      => 'id',
                    ],
                ]);
            }

            $this->db->query("UPDATE `{$table}` SET `uuid` = UUID() WHERE `uuid` IS NULL OR `uuid` = ''");

            $this->db->query("ALTER TABLE `{$table}` MODIFY COLUMN `uuid` CHAR(36) NOT NULL DEFAULT (UUID())");

            $indexName = "uq_{$table}_uuid";
            $idxExists = $this->db->query("SHOW INDEX FROM `{$table}` WHERE Key_name = ?", [$indexName])->getRowArray() !== null;
            if (! $idxExists) {
                $this->db->query("ALTER TABLE `{$table}` ADD UNIQUE KEY `{$indexName}` (`uuid`)");
            }
        }
    }

    public function down()
    {
        $this->db->resetDataCache();

        foreach ($this->tables as $table) {
            $indexName = "uq_{$table}_uuid";
            $idxExists = $this->db->query("SHOW INDEX FROM `{$table}` WHERE Key_name = ?", [$indexName])->getRowArray() !== null;
            if ($idxExists) {
                $this->db->query("ALTER TABLE `{$table}` DROP INDEX `{$indexName}`");
            }

            $colExists = $this->db->query("SHOW COLUMNS FROM `{$table}` LIKE 'uuid'")->getRowArray() !== null;
            if ($colExists) {
                $this->forge->dropColumn($table, 'uuid');
            }
        }
    }
}
