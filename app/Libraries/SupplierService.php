<?php

namespace App\Libraries;

use Config\Database;

/**
 * Kelola supplier per tenant: data kontak, nomor WhatsApp, dan lead time pengiriman.
 */
class SupplierService
{
    private ActivityLogger $logger;

    public function __construct(?ActivityLogger $logger = null)
    {
        $this->logger = $logger ?? new ActivityLogger();
    }

    /**
     * Normalisasi nomor ke format internasional Indonesia tanpa tanda plus (mis. 6281234567890).
     * Mengembalikan null bila nomor tidak masuk akal.
     */
    public static function normalizePhone(?string $raw): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $raw) ?? '';
        if ($digits === '') {
            return null;
        }
        if (str_starts_with($digits, '0')) {
            $digits = '62' . substr($digits, 1);
        } elseif (str_starts_with($digits, '8')) {
            $digits = '62' . $digits;
        }

        return strlen($digits) >= 9 && strlen($digits) <= 15 ? $digits : null;
    }

    /** Tampilan nomor yang mudah dibaca: +62 812-3456-7890. */
    public static function formatPhone(?string $phone): string
    {
        $p = (string) $phone;
        if ($p === '') {
            return '—';
        }
        if (str_starts_with($p, '62')) {
            $rest = substr($p, 2);

            return '+62 ' . trim(chunk_split($rest, 4, '-'), '-');
        }

        return '+' . $p;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function list(int $tenantId, string $archive = 'active', string $search = ''): array
    {
        $db      = Database::connect();
        $builder = $db->table('suppliers s')
            ->select('s.*')
            ->select('(SELECT COUNT(*) FROM products p WHERE p.tenant_id = s.tenant_id AND p.default_supplier_id = s.id AND p.archived_at IS NULL) AS product_count', false)
            ->select("(SELECT COUNT(*) FROM purchase_orders po WHERE po.tenant_id = s.tenant_id AND po.supplier_id = s.id AND po.status IN ('ordered','partial')) AS open_po_count", false)
            ->select("(SELECT COUNT(*) FROM supplier_messages m WHERE m.tenant_id = s.tenant_id AND m.supplier_id = s.id AND m.direction = 'in' AND m.read_at IS NULL) AS unread_count", false)
            ->where('s.tenant_id', $tenantId);

        if ($archive === 'archived') {
            $builder->where('s.archived_at IS NOT NULL', null, false);
        } elseif ($archive !== 'all') {
            $builder->where('s.archived_at IS NULL', null, false);
        }

        $search = trim($search);
        if ($search !== '') {
            $builder->groupStart()->like('s.name', $search)->orLike('s.contact_name', $search)->orLike('s.phone', preg_replace('/\D+/', '', $search) ?: $search)->groupEnd();
        }

        return $builder->orderBy('s.name', 'ASC')->get()->getResultArray();
    }

    /**
     * Daftar ringkas untuk pilihan (select) di form.
     *
     * @return list<array{id: int, name: string, phone: string|null}>
     */
    public function options(int $tenantId): array
    {
        return array_map(static fn (array $r): array => [
            'id'    => (int) $r['id'],
            'name'  => (string) $r['name'],
            'phone' => $r['phone'],
        ], Database::connect()->table('suppliers')
            ->select('id, name, phone')
            ->where('tenant_id', $tenantId)
            ->where('archived_at IS NULL', null, false)
            ->orderBy('name', 'ASC')
            ->get()
            ->getResultArray());
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findByUuid(int $tenantId, string $uuid): ?array
    {
        $row = Database::connect()->table('suppliers')->where('tenant_id', $tenantId)->where('uuid', $uuid)->get()->getRowArray();

        return is_array($row) ? $row : null;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function find(int $tenantId, int $id): ?array
    {
        $row = Database::connect()->table('suppliers')->where('tenant_id', $tenantId)->where('id', $id)->get()->getRowArray();

        return is_array($row) ? $row : null;
    }

    /**
     * Cari supplier aktif berdasarkan nomor WhatsApp (untuk mencocokkan balasan yang masuk).
     *
     * @return array<string, mixed>|null
     */
    public function findByPhone(int $tenantId, string $phone): ?array
    {
        $norm = self::normalizePhone($phone);
        if ($norm === null) {
            return null;
        }
        $row = Database::connect()->table('suppliers')
            ->where('tenant_id', $tenantId)
            ->where('phone', $norm)
            ->orderBy('archived_at IS NULL', 'DESC', false)
            ->get(1)
            ->getRowArray();

        return is_array($row) ? $row : null;
    }

    /**
     * Produk yang supplier utamanya adalah supplier ini.
     *
     * @return list<array<string, mixed>>
     */
    public function products(int $tenantId, int $supplierId): array
    {
        return Database::connect()->table('products p')
            ->select('p.uuid, p.sku, p.name, p.purchase_price, u.name AS unit_name')
            ->join('units u', 'u.tenant_id = p.tenant_id AND u.id = p.unit_id')
            ->where('p.tenant_id', $tenantId)
            ->where('p.default_supplier_id', $supplierId)
            ->where('p.archived_at IS NULL', null, false)
            ->orderBy('p.name', 'ASC')
            ->get()
            ->getResultArray();
    }

    /**
     * @param array<string, mixed> $input
     * @return array{ok: bool, errors?: array<string, string>, id?: int, uuid?: string}
     */
    public function create(int $tenantId, array $input, int $actorUserId): array
    {
        [$data, $errors] = $this->validate($tenantId, $input);
        if ($errors !== []) {
            return ['ok' => false, 'errors' => $errors];
        }

        $now  = gmdate('Y-m-d H:i:s');
        $uuid = Uuid::v4();
        Database::connect()->table('suppliers')->insert($data + [
            'uuid'       => $uuid,
            'tenant_id'  => $tenantId,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $id = (int) Database::connect()->insertID();

        $this->assignProducts($tenantId, $id, $input['product_ids'] ?? null);
        $this->logger->log('supplier.created', 'supplier', $id, ['name' => $data['name']], $tenantId, $actorUserId);

        return ['ok' => true, 'id' => $id, 'uuid' => $uuid];
    }

    /**
     * @param array<string, mixed> $input
     * @return array{ok: bool, errors?: array<string, string>}
     */
    public function update(int $tenantId, int $id, array $input, int $actorUserId): array
    {
        if ($this->find($tenantId, $id) === null) {
            return ['ok' => false, 'errors' => ['general' => 'Supplier tidak ditemukan.']];
        }
        [$data, $errors] = $this->validate($tenantId, $input, $id);
        if ($errors !== []) {
            return ['ok' => false, 'errors' => $errors];
        }

        Database::connect()->table('suppliers')
            ->where('tenant_id', $tenantId)
            ->where('id', $id)
            ->update($data + ['updated_at' => gmdate('Y-m-d H:i:s')]);

        $this->assignProducts($tenantId, $id, $input['product_ids'] ?? null);
        $this->logger->log('supplier.updated', 'supplier', $id, ['name' => $data['name']], $tenantId, $actorUserId);

        return ['ok' => true];
    }

    /**
     * @return array{ok: bool, error?: string}
     */
    public function setArchived(int $tenantId, int $id, bool $archived, int $actorUserId): array
    {
        if ($this->find($tenantId, $id) === null) {
            return ['ok' => false, 'error' => 'Supplier tidak ditemukan.'];
        }
        Database::connect()->table('suppliers')
            ->where('tenant_id', $tenantId)
            ->where('id', $id)
            ->update(['archived_at' => $archived ? gmdate('Y-m-d H:i:s') : null, 'updated_at' => gmdate('Y-m-d H:i:s')]);
        $this->logger->log($archived ? 'supplier.archived' : 'supplier.restored', 'supplier', $id, [], $tenantId, $actorUserId);

        return ['ok' => true];
    }

    /**
     * Jadikan supplier ini supplier utama untuk produk yang dipilih (null = tidak diubah).
     *
     * @param mixed $productIds
     */
    private function assignProducts(int $tenantId, int $supplierId, $productIds): void
    {
        if (! is_array($productIds)) {
            return;
        }
        $ids = array_values(array_unique(array_filter(array_map('intval', $productIds))));
        $db  = Database::connect();

        // Lepas produk yang tidak lagi dicentang, lalu pasang yang dicentang.
        $release = $db->table('products')->where('tenant_id', $tenantId)->where('default_supplier_id', $supplierId);
        if ($ids !== []) {
            $release->whereNotIn('id', $ids);
        }
        $release->update(['default_supplier_id' => null]);

        if ($ids !== []) {
            $db->table('products')->where('tenant_id', $tenantId)->whereIn('id', $ids)->update(['default_supplier_id' => $supplierId]);
        }
    }

    /**
     * @param array<string, mixed> $input
     * @return array{0: array<string, mixed>, 1: array<string, string>}
     */
    private function validate(int $tenantId, array $input, ?int $ignoreId = null): array
    {
        $errors = [];
        $name   = trim((string) ($input['name'] ?? ''));
        if ($name === '' || mb_strlen($name) > 120) {
            $errors['name'] = 'Nama supplier wajib diisi (maksimal 120 karakter).';
        }

        $rawPhone = trim((string) ($input['phone'] ?? ''));
        $phone    = $rawPhone === '' ? null : self::normalizePhone($rawPhone);
        if ($rawPhone !== '' && $phone === null) {
            $errors['phone'] = 'Nomor WhatsApp tidak valid. Contoh: 0812-3456-7890.';
        }
        if ($phone !== null) {
            $dup = Database::connect()->table('suppliers')->where('tenant_id', $tenantId)->where('phone', $phone)->where('archived_at IS NULL', null, false);
            if ($ignoreId !== null) {
                $dup->where('id !=', $ignoreId);
            }
            if ($dup->countAllResults() > 0) {
                $errors['phone'] = 'Nomor ini sudah dipakai supplier lain.';
            }
        }

        $email = trim((string) ($input['email'] ?? ''));
        if ($email !== '' && ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'Format email tidak valid.';
        }

        $lead = $input['lead_time_days'] ?? 3;
        if (! is_numeric($lead) || (int) $lead < 0 || (int) $lead > 120) {
            $errors['lead_time_days'] = 'Lead time harus 0–120 hari.';
        }

        $clip = static fn ($v, int $max): ?string => ($t = trim((string) $v)) === '' ? null : mb_substr($t, 0, $max);

        return [[
            'name'           => mb_substr($name, 0, 120),
            'contact_name'   => $clip($input['contact_name'] ?? '', 120),
            'phone'          => $phone,
            'email'          => $email !== '' ? mb_substr($email, 0, 160) : null,
            'address'        => $clip($input['address'] ?? '', 500),
            'lead_time_days' => is_numeric($lead) ? max(0, min(120, (int) $lead)) : 3,
            'notes'          => $clip($input['notes'] ?? '', 1000),
        ], $errors];
    }
}
