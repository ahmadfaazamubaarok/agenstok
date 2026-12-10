<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddPricesToProducts extends Migration
{
    public function up()
    {
        $this->db->resetDataCache();

        if ($this->db->query("SHOW COLUMNS FROM `products` LIKE 'purchase_price'")->getRowArray() === null) {
            $this->forge->addColumn('products', [
                'purchase_price' => [
                    'type'       => 'DECIMAL',
                    'constraint' => '15,2',
                    'default'    => '0.00',
                    'null'       => false,
                    'after'      => 'default_min_stock',
                ],
            ]);
        }

        if ($this->db->query("SHOW COLUMNS FROM `products` LIKE 'selling_price'")->getRowArray() === null) {
            $this->forge->addColumn('products', [
                'selling_price' => [
                    'type'       => 'DECIMAL',
                    'constraint' => '15,2',
                    'default'    => '0.00',
                    'null'       => false,
                    'after'      => 'purchase_price',
                ],
            ]);
        }
    }

    public function down()
    {
        $this->db->resetDataCache();

        if ($this->db->query("SHOW COLUMNS FROM `products` LIKE 'selling_price'")->getRowArray() !== null) {
            $this->forge->dropColumn('products', 'selling_price');
        }

        if ($this->db->query("SHOW COLUMNS FROM `products` LIKE 'purchase_price'")->getRowArray() !== null) {
            $this->forge->dropColumn('products', 'purchase_price');
        }
    }
}
