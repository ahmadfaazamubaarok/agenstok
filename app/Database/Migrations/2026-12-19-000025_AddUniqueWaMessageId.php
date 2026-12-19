<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Dedupe pesan WhatsApp: satu wa_message_id hanya boleh tersimpan sekali per tenant.
 * Webhook gateway yang terkirim ulang bersamaan sebelumnya bisa lolos cek
 * "sudah ada?" lalu tersimpan dua kali. NULL tetap boleh berulang di MySQL,
 * jadi pesan tanpa id gateway tidak terpengaruh.
 */
class AddUniqueWaMessageId extends Migration
{
    public function up()
    {
        if (! $this->db->tableExists('supplier_messages')) {
            return;
        }

        // String kosong dianggap tidak punya id, samakan dengan NULL.
        $this->db->query("UPDATE supplier_messages SET wa_message_id = NULL WHERE wa_message_id = ''");

        // Bersihkan duplikat lama agar penambahan unique key tidak gagal di server
        // yang sudah punya data: baris dipertahankan, id duplikat selain yang
        // paling awal di-null-kan.
        $this->db->query(
            'UPDATE supplier_messages m
             JOIN supplier_messages keep
               ON keep.tenant_id = m.tenant_id
              AND keep.wa_message_id = m.wa_message_id
              AND keep.id < m.id
             SET m.wa_message_id = NULL
             WHERE m.wa_message_id IS NOT NULL'
        );

        if ($this->indexExists('idx_supmsg_waid')) {
            $this->db->query('ALTER TABLE supplier_messages DROP KEY idx_supmsg_waid');
        }
        if (! $this->indexExists('uq_supmsg_tenant_waid')) {
            $this->db->query('ALTER TABLE supplier_messages ADD UNIQUE KEY uq_supmsg_tenant_waid (tenant_id, wa_message_id)');
        }
    }

    public function down()
    {
        if (! $this->db->tableExists('supplier_messages')) {
            return;
        }
        if ($this->indexExists('uq_supmsg_tenant_waid')) {
            $this->db->query('ALTER TABLE supplier_messages DROP KEY uq_supmsg_tenant_waid');
        }
        if (! $this->indexExists('idx_supmsg_waid')) {
            $this->db->query('ALTER TABLE supplier_messages ADD KEY idx_supmsg_waid (wa_message_id)');
        }
    }

    private function indexExists(string $name): bool
    {
        $row = $this->db->query(
            'SELECT COUNT(*) AS c FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ?',
            ['supplier_messages', $name]
        )->getRowArray();

        return (int) ($row['c'] ?? 0) > 0;
    }
}
