<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateTenantGeminiKeys extends Migration
{
    public function up()
    {
        $this->forge->addField([
            'tenant_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'ciphertext' => ['type' => 'TEXT'],
        ]);
        $this->forge->addKey('tenant_id', true);
        $this->forge->addForeignKey('tenant_id', 'tenants', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('tenant_gemini_keys', true, ['ENGINE' => 'InnoDB']);
    }

    public function down()
    {
        $this->forge->dropTable('tenant_gemini_keys', true);
    }
}
