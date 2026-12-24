<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Mengikat nomor WhatsApp terverifikasi ke user (owner / admin gudang)
 * agar agen AI di WhatsApp bisa melayani sesuai hak akses & gudang user.
 */
class CreateUserWhatsappLinks extends Migration
{
    public function up()
    {
        if ($this->db->tableExists('user_whatsapp_links')) {
            return;
        }

        $this->forge->addField([
            'id' => [
                'type'           => 'INT',
                'constraint'     => 11,
                'unsigned'       => true,
                'auto_increment' => true,
            ],
            'tenant_id' => [
                'type'       => 'INT',
                'constraint' => 11,
                'unsigned'   => true,
            ],
            'user_id' => [
                'type'       => 'INT',
                'constraint' => 11,
                'unsigned'   => true,
            ],
            'phone' => [
                'type'       => 'VARCHAR',
                'constraint' => 24,
            ],
            'verified_at' => [
                'type' => 'DATETIME',
            ],
            'created_at' => [
                'type' => 'DATETIME',
            ],
            'updated_at' => [
                'type' => 'DATETIME',
            ],
        ]);

        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['tenant_id', 'phone'], 'uq_user_wa_tenant_phone');
        $this->forge->addUniqueKey(['tenant_id', 'user_id'], 'uq_user_wa_tenant_user');
        $this->forge->createTable('user_whatsapp_links', true);
    }

    public function down()
    {
        $this->forge->dropTable('user_whatsapp_links', true);
    }
}
