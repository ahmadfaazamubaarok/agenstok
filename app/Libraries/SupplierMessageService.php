<?php

namespace App\Libraries;

use Config\Database;
use Throwable;

/**
 * Percakapan WhatsApp antara toko (lewat agen) dan supplier.
 *
 * - Pesan keluar selalu berasal dari draft yang disetujui manusia (tombol kirim / konfirmasi chat).
 * - Balasan masuk hanya disimpan bila nomornya terdaftar sebagai supplier; chat pribadi lain diabaikan.
 * - Agen merangkum balasan supplier dan mencatatnya di aktivitas agen.
 */
class SupplierMessageService
{
    public const MAX_LENGTH = 2000;

    private WhatsAppGateway $gateway;

    public function __construct(?WhatsAppGateway $gateway = null)
    {
        $this->gateway = $gateway ?? new WhatsAppGateway();
    }

    /**
     * Draft pesan pesanan ke supplier berdasarkan isi PO.
     *
     * @param array<string, mixed> $po       hasil PurchaseOrderService::findByUuid
     * @param array<string, mixed> $supplier
     */
    public static function draftForPo(array $po, array $supplier, string $tenantName): string
    {
        $fmt   = static fn (float $n): string => rtrim(rtrim(number_format($n, 3, ',', '.'), '0'), ',');
        $greet = trim((string) ($supplier['contact_name'] ?? '')) !== ''
            ? 'Halo ' . trim((string) $supplier['contact_name'])
            : 'Halo ' . trim((string) $supplier['name']);
        $lines = [
            $greet . ', kami dari ' . $tenantName . '.',
            '',
            'Kami ingin memesan (No. ' . $po['po_no'] . '):',
        ];
        foreach ($po['items'] ?? [] as $i => $item) {
            $qty     = (float) ($item['remaining_qty'] ?? $item['ordered_qty']);
            $lines[] = ($i + 1) . '. ' . $item['product_name'] . ' — ' . $fmt($qty) . ' ' . $item['unit_name'];
        }
        $lines[] = '';
        $lines[] = 'Dikirim ke: ' . $po['warehouse_name'] . '.';
        if (! empty($po['expected_date'])) {
            $lines[] = 'Mohon diterima paling lambat ' . date('d/m/Y', strtotime((string) $po['expected_date'])) . '.';
        }
        $lines[] = 'Mohon konfirmasi ketersediaan barang, harga, dan perkiraan tanggal kirim. Terima kasih.';

        return implode("\n", $lines);
    }

    /**
     * Kirim pesan ke supplier. Bila WhatsApp agen tersambung, pesan dikirim lewat gateway;
     * bila tidak, dikembalikan tautan wa.me untuk dibuka pengguna (dan dicatat).
     *
     * @return array{ok: bool, error?: string, mode?: string, link?: string, message?: string, id?: int}
     */
    public function send(int $userId, int $tenantId, int $supplierId, string $text, ?int $poId = null, bool $preferLink = false): array
    {
        $supplier = (new SupplierService())->find($tenantId, $supplierId);
        if ($supplier === null || $supplier['archived_at'] !== null) {
            return ['ok' => false, 'error' => 'Supplier tidak ditemukan atau sudah diarsipkan.'];
        }
        $phone = (string) ($supplier['phone'] ?? '');
        if ($phone === '') {
            return ['ok' => false, 'error' => 'Supplier ' . $supplier['name'] . ' belum punya nomor WhatsApp.'];
        }
        $text = trim(str_replace("\r\n", "\n", $text));
        if ($text === '') {
            return ['ok' => false, 'error' => 'Isi pesan tidak boleh kosong.'];
        }
        if (mb_strlen($text) > self::MAX_LENGTH) {
            return ['ok' => false, 'error' => 'Pesan terlalu panjang (maksimal ' . self::MAX_LENGTH . ' karakter).'];
        }
        if ($poId !== null && ! $this->poBelongs($tenantId, $poId)) {
            $poId = null;
        }

        $db  = Database::connect();
        $now = gmdate('Y-m-d H:i:s');
        $row = [
            'tenant_id'         => $tenantId,
            'supplier_id'       => $supplierId,
            'purchase_order_id' => $poId,
            'direction'         => 'out',
            'phone'             => $phone,
            'body'              => $text,
            'sent_by'           => $userId,
            'created_at'        => $now,
        ];

        $useGateway = ! $preferLink && $this->gateway->isConnected($tenantId);
        if ($useGateway) {
            $res   = $this->gateway->send($tenantId, $phone, $text);
            $waId  = isset($res['id']) && $res['id'] !== '' ? mb_substr((string) $res['id'], 0, 120) : null;
            $extra = [
                'channel'       => 'wa_gateway',
                'status'        => $res['ok'] ? 'sent' : 'failed',
                'wa_message_id' => $waId,
                'error'         => $res['ok'] ? null : mb_substr((string) ($res['error'] ?? ''), 0, 255),
            ];
            try {
                $db->table('supplier_messages')->insert($row + $extra);
            } catch (Throwable $e) {
                if (! self::isDuplicateKey($e)) {
                    throw $e;
                }
                // Pesan sudah terkirim; catat tanpa id gateway daripada gagal total.
                $db->table('supplier_messages')->insert($row + array_merge($extra, ['wa_message_id' => null]));
            }
            $id = (int) $db->insertID();
            if (! $res['ok']) {
                return ['ok' => false, 'error' => 'WhatsApp gagal terkirim: ' . ($res['error'] ?? 'kesalahan tidak diketahui')];
            }
            $message = 'Pesan WhatsApp terkirim ke ' . $supplier['name'] . ' (' . SupplierService::formatPhone($phone) . ').';
            $mode    = 'gateway';
            $link    = null;
        } else {
            $db->table('supplier_messages')->insert($row + ['channel' => 'wa_link', 'status' => 'link']);
            $id      = (int) $db->insertID();
            $link    = WhatsAppGateway::waLink($phone, $text);
            $message = 'WhatsApp agen belum tersambung. Buka WhatsApp untuk mengirim pesan ke ' . $supplier['name'] . '.';
            $mode    = 'link';
        }

        if ($poId !== null) {
            $db->table('purchase_orders')->where('tenant_id', $tenantId)->where('id', $poId)->where('supplier_id', null)
                ->update(['supplier_id' => $supplierId, 'supplier_name' => $supplier['name']]);
        }

        (new AgentActivityService())->log(
            $tenantId,
            'user',
            $userId,
            'supplier.message_sent',
            ($mode === 'gateway' ? 'Pesan WA terkirim ke ' : 'Pesan WA disiapkan untuk ') . $supplier['name'],
            mb_substr($text, 0, 300),
            $poId !== null ? '/purchase-orders/' . $this->poUuid($tenantId, $poId) : '/suppliers/' . $supplier['uuid'],
            ['supplier_id' => $supplierId, 'mode' => $mode]
        );

        return ['ok' => true, 'mode' => $mode, 'link' => $link, 'message' => $message, 'id' => $id];
    }

    /**
     * Terima pesan masuk dari gateway. Mengembalikan null bila pengirim bukan supplier terdaftar.
     *
     * @return array<string, mixed>|null
     */
    public function receive(int $tenantId, string $fromPhone, string $text, ?string $waMessageId = null, ?GeminiAgentService $agent = null): ?array
    {
        $supplier = (new SupplierService())->findByPhone($tenantId, $fromPhone);
        $text     = trim($text);
        if ($supplier === null || $text === '') {
            return null;
        }

        $db = Database::connect();
        if ($waMessageId !== null && $waMessageId !== '') {
            $dup = $db->table('supplier_messages')->where('tenant_id', $tenantId)->where('wa_message_id', $waMessageId)->countAllResults();
            if ($dup > 0) {
                return null;
            }
        }

        // Kaitkan dengan PO dari pesan keluar terakhir ke supplier ini (14 hari terakhir).
        $lastOut = $db->table('supplier_messages')
            ->select('purchase_order_id')
            ->where('tenant_id', $tenantId)
            ->where('supplier_id', (int) $supplier['id'])
            ->where('direction', 'out')
            ->where('purchase_order_id IS NOT NULL', null, false)
            ->where('created_at >=', gmdate('Y-m-d H:i:s', time() - 14 * 86400))
            ->orderBy('id', 'DESC')
            ->get(1)
            ->getRowArray();
        $poId = is_array($lastOut) ? (int) $lastOut['purchase_order_id'] : null;

        // Simpan dulu sebelum merangkum: unique key (tenant_id, wa_message_id)
        // menolak webhook duplikat yang datang bersamaan, jadi ringkasan Gemini
        // tidak dipanggil dua kali untuk pesan yang sama.
        try {
            $db->table('supplier_messages')->insert([
                'tenant_id'         => $tenantId,
                'supplier_id'       => (int) $supplier['id'],
                'purchase_order_id' => $poId,
                'direction'         => 'in',
                'channel'           => 'wa_gateway',
                'status'            => 'received',
                'phone'             => (string) $supplier['phone'],
                'body'              => mb_substr($text, 0, 4000),
                'wa_message_id'     => $waMessageId !== null && $waMessageId !== '' ? mb_substr($waMessageId, 0, 120) : null,
                'agent_summary'     => null,
                'created_at'        => gmdate('Y-m-d H:i:s'),
            ]);
        } catch (Throwable $e) {
            if (self::isDuplicateKey($e)) {
                return null;
            }
            throw $e;
        }
        $id = (int) $db->insertID();

        $summary = $this->summarize($tenantId, $supplier, $text, $poId, $agent);
        if ($summary !== null) {
            $db->table('supplier_messages')->where('tenant_id', $tenantId)->where('id', $id)
                ->update(['agent_summary' => $summary]);
        }

        (new AgentActivityService())->log(
            $tenantId,
            'agent',
            null,
            'supplier.replied',
            'Balasan WhatsApp dari ' . $supplier['name'],
            $summary ?? mb_substr($text, 0, 300),
            $poId !== null ? '/purchase-orders/' . $this->poUuid($tenantId, $poId) : '/suppliers/' . $supplier['uuid'],
            ['supplier_id' => (int) $supplier['id'], 'message_id' => $id]
        );

        return ['id' => $id, 'supplier_id' => (int) $supplier['id'], 'purchase_order_id' => $poId, 'summary' => $summary];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function thread(int $tenantId, ?int $supplierId = null, ?int $poId = null, int $limit = 50): array
    {
        $b = Database::connect()->table('supplier_messages m')
            ->select('m.*, s.name AS supplier_name, s.uuid AS supplier_uuid, u.name AS sender_name, po.po_no, po.uuid AS po_uuid')
            ->join('suppliers s', 's.id = m.supplier_id', 'left')
            ->join('users u', 'u.id = m.sent_by', 'left')
            ->join('purchase_orders po', 'po.id = m.purchase_order_id', 'left')
            ->where('m.tenant_id', $tenantId);
        if ($supplierId !== null) {
            $b->where('m.supplier_id', $supplierId);
        }
        if ($poId !== null) {
            $b->groupStart()->where('m.purchase_order_id', $poId);
            $sup = Database::connect()->table('purchase_orders')->select('supplier_id')->where('tenant_id', $tenantId)->where('id', $poId)->get()->getRowArray();
            // Balasan supplier yang belum terkait PO tetap ditampilkan di PO terbaru supplier itu.
            if (is_array($sup) && $sup['supplier_id'] !== null) {
                $b->orGroupStart()->where('m.supplier_id', (int) $sup['supplier_id'])->where('m.purchase_order_id', null)->where('m.direction', 'in')->groupEnd();
            }
            $b->groupEnd();
        }
        $rows = $b->orderBy('m.id', 'DESC')->limit(max(1, min(200, $limit)))->get()->getResultArray();

        return array_reverse($rows);
    }

    public function markRead(int $tenantId, ?int $supplierId = null, ?int $poId = null): void
    {
        $b = Database::connect()->table('supplier_messages')
            ->where('tenant_id', $tenantId)
            ->where('direction', 'in')
            ->where('read_at', null);
        if ($supplierId !== null) {
            $b->where('supplier_id', $supplierId);
        }
        if ($poId !== null) {
            $b->where('purchase_order_id', $poId);
        }
        $b->update(['read_at' => gmdate('Y-m-d H:i:s')]);
    }

    public function unreadCount(int $tenantId): int
    {
        return Database::connect()->table('supplier_messages')
            ->where('tenant_id', $tenantId)
            ->where('direction', 'in')
            ->where('read_at', null)
            ->countAllResults();
    }

    /**
     * Ringkasan singkat balasan supplier oleh agen (null bila Gemini tidak tersedia).
     *
     * @param array<string, mixed> $supplier
     */
    private static function isDuplicateKey(Throwable $e): bool
    {
        return (int) $e->getCode() === 1062 || str_contains($e->getMessage(), 'Duplicate entry');
    }

    private function summarize(int $tenantId, array $supplier, string $text, ?int $poId, ?GeminiAgentService $agent): ?string
    {
        try {
            $agent = $agent ?? GeminiAgentService::forTenant($tenantId);
            if (! $agent->isConfigured()) {
                return null;
            }
            $context = '';
            if ($poId !== null) {
                $items = Database::connect()->table('purchase_order_items i')
                    ->select('p.name, i.ordered_qty, i.received_qty, u.name AS unit_name')
                    ->join('products p', 'p.id = i.product_id')
                    ->join('units u', 'u.id = p.unit_id')
                    ->where('i.purchase_order_id', $poId)
                    ->get()
                    ->getResultArray();
                $po = Database::connect()->table('purchase_orders')->select('po_no')->where('id', $poId)->get()->getRowArray();
                $context = 'Pesanan ' . ($po['po_no'] ?? '') . ': ' . implode('; ', array_map(static fn (array $i): string => $i['name'] . ' ' . (float) $i['ordered_qty'] . ' ' . $i['unit_name'], $items)) . ".\n";
            }
            $prompt = "Kamu agen gudang. Ringkas balasan WhatsApp supplier berikut dalam 1–2 kalimat Bahasa Indonesia: "
                . "apa yang dikonfirmasi (ketersediaan, harga, tanggal kirim) dan tindak lanjut yang disarankan untuk pemilik toko. "
                . "Jangan mengarang informasi yang tidak ada di pesan.\n"
                . 'Supplier: ' . $supplier['name'] . "\n" . $context
                . "Balasan supplier:\n\"\"\"\n" . mb_substr($text, 0, 1500) . "\n\"\"\"";
            $out = $agent->narrate($prompt);

            return $out !== null ? mb_substr(trim($out), 0, 600) : null;
        } catch (Throwable $e) {
            log_message('error', 'Ringkasan balasan supplier gagal: ' . $e->getMessage());

            return null;
        }
    }

    private function poBelongs(int $tenantId, int $poId): bool
    {
        return Database::connect()->table('purchase_orders')->where('tenant_id', $tenantId)->where('id', $poId)->countAllResults() > 0;
    }

    private function poUuid(int $tenantId, int $poId): string
    {
        $row = Database::connect()->table('purchase_orders')->select('uuid')->where('tenant_id', $tenantId)->where('id', $poId)->get()->getRowArray();

        return (string) ($row['uuid'] ?? '');
    }
}
