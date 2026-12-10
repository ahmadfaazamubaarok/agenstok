<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddUnitPriceToStockTransactionItems extends Migration
{
    public function up()
    {
        $this->db->resetDataCache();

        if ($this->db->query("SHOW COLUMNS FROM `stock_transaction_items` LIKE 'unit_price'")->getRowArray() === null) {
            $this->forge->addColumn('stock_transaction_items', [
                'unit_price' => [
                    'type'       => 'DECIMAL',
                    'constraint' => '15,2',
                    'null'       => true,
                    'default'    => null,
                    'after'      => 'qty_after',
                ],
            ]);
        }
    }

    public function down()
    {
        $this->db->resetDataCache();

        if ($this->db->query("SHOW COLUMNS FROM `stock_transaction_items` LIKE 'unit_price'")->getRowArray() !== null) {
            $this->forge->dropColumn('stock_transaction_items', 'unit_price');
        }
    }
}
