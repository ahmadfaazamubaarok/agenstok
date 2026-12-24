<?php

namespace App\Libraries;

use Config\Database;

/**
 * Tingkat otonomi agen per tenant: kapan agen boleh bertindak sendiri,
 * kapan wajib minta persetujuan, dan aksi apa yang tidak boleh sama sekali.
 */
class AgentSettingsService
{
    public const RESTOCK_ASK  = 'ask';
    public const RESTOCK_AUTO = 'auto';
    public const RESTOCK_OFF  = 'off';

    public const RESTOCK_MODES = [
        self::RESTOCK_ASK  => 'Selalu minta persetujuan',
        self::RESTOCK_AUTO => 'Buat pesanan otomatis di bawah batas biaya',
        self::RESTOCK_OFF  => 'Jangan usulkan restock',
    ];

    /** Batas atas yang masuk akal untuk pesanan otomatis (Rp 100 juta). */
    public const AUTO_LIMIT_MAX = 100000000;

    /**
     * Izin aksi lewat Asisten AI. false = agen tidak boleh menyiapkan aksi ini sama sekali.
     */
    public const CHAT_PERMISSIONS = [
        'chat_allow_adjustment'  => 'Stok opname (penyesuaian stok)',
        'chat_allow_master_data' => 'Tambah atau ubah produk, gudang, kategori, dan satuan',
        'chat_allow_archive'     => 'Arsipkan atau pulihkan data',
        'chat_allow_reversal'    => 'Membatalkan (reversal) transaksi',
    ];

    public const GEMINI_MODE_PLATFORM = 'platform';
    public const GEMINI_MODE_OWN      = 'own';

    public const GEMINI_MODES = [
        self::GEMINI_MODE_PLATFORM => 'Gunakan API key platform',
        self::GEMINI_MODE_OWN      => 'Gunakan API key sendiri',
    ];

    public const DEFAULTS = [
        'restock_mode'           => self::RESTOCK_ASK,
        'auto_restock_limit'     => 300000,
        'detect_anomaly'         => true,
        'detect_dead_stock'      => true,
        'chat_allow_adjustment'  => true,
        'chat_allow_master_data' => true,
        'chat_allow_archive'     => true,
        'chat_allow_reversal'    => true,
        'gemini_key_mode'        => self::GEMINI_MODE_PLATFORM,
        'wa_agent_enabled'       => true,
    ];

    /** @var array<int, array<string, mixed>> */
    private static array $cache = [];

    /**
     * @return array<string, mixed>
     */
    public function get(int $tenantId): array
    {
        if (isset(self::$cache[$tenantId])) {
            return self::$cache[$tenantId];
        }

        $row      = Database::connect()->table('agent_settings')->where('tenant_id', $tenantId)->get()->getRowArray();
        $stored   = is_array($row) ? json_decode((string) $row['settings_json'], true) : [];
        $settings = self::DEFAULTS;
        foreach (is_array($stored) ? $stored : [] as $key => $value) {
            if (array_key_exists($key, self::DEFAULTS)) {
                $settings[$key] = $value;
            }
        }
        $settings['configured'] = is_array($row);
        $settings['updated_at'] = is_array($row) ? $row['updated_at'] : null;

        return self::$cache[$tenantId] = $settings;
    }

    /**
     * @param array<string, mixed> $input
     * @return array{ok: bool, error?: string, settings?: array<string, mixed>, changes?: list<string>}
     */
    public function save(int $tenantId, int $userId, array $input): array
    {
        $mode = (string) ($input['restock_mode'] ?? self::RESTOCK_ASK);
        if (! isset(self::RESTOCK_MODES[$mode])) {
            return ['ok' => false, 'error' => 'Pilihan mode restock tidak valid.'];
        }

        $rawLimit = preg_replace('/[^0-9]/', '', (string) ($input['auto_restock_limit'] ?? ''));
        $limit    = $rawLimit === '' ? 0 : (int) $rawLimit;
        if ($mode === self::RESTOCK_AUTO && ($limit < 1000 || $limit > self::AUTO_LIMIT_MAX)) {
            return ['ok' => false, 'error' => 'Batas biaya pesanan otomatis harus antara Rp 1.000 dan Rp 100.000.000.'];
        }

        $new = [
            'restock_mode'       => $mode,
            'auto_restock_limit' => $limit > 0 ? min($limit, self::AUTO_LIMIT_MAX) : self::DEFAULTS['auto_restock_limit'],
            'detect_anomaly'     => ! empty($input['detect_anomaly']),
            'detect_dead_stock'  => ! empty($input['detect_dead_stock']),
            'wa_agent_enabled'   => ! empty($input['wa_agent_enabled']),
        ];
        foreach (array_keys(self::CHAT_PERMISSIONS) as $key) {
            $new[$key] = ! empty($input[$key]);
        }

        $old     = $this->get($tenantId);
        $new['gemini_key_mode'] = isset($input['gemini_key_mode']) && isset(self::GEMINI_MODES[$input['gemini_key_mode']])
            ? (string) $input['gemini_key_mode']
            : (string) ($old['gemini_key_mode'] ?? self::GEMINI_MODE_PLATFORM);

        $changes = $this->describeChanges($old, $new);

        $db  = Database::connect();
        $now = gmdate('Y-m-d H:i:s');
        $db->query(
            'INSERT INTO agent_settings (tenant_id, settings_json, updated_by, updated_at) VALUES (?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE settings_json = VALUES(settings_json), updated_by = VALUES(updated_by), updated_at = VALUES(updated_at)',
            [$tenantId, json_encode($new), $userId, $now]
        );
        unset(self::$cache[$tenantId]);

        if ($changes !== [] || ! $old['configured']) {
            (new AgentActivityService())->log(
                $tenantId,
                'user',
                $userId,
                'settings.updated',
                'Pengaturan otonomi agen diperbarui',
                $changes !== [] ? implode('; ', $changes) : 'Pengaturan awal disimpan.',
                '/agent/settings'
            );
        }

        return ['ok' => true, 'settings' => $this->get($tenantId), 'changes' => $changes];
    }

    /**
     * Apakah sebuah tool chat diizinkan oleh pengaturan otonomi. Null bila diizinkan, atau alasan penolakan.
     *
     * @param array<string, mixed> $args
     */
    public function chatToolDenial(int $tenantId, string $toolName, array $args = []): ?string
    {
        $s   = $this->get($tenantId);
        $map = [
            'prepare_reverse_transaction'    => 'chat_allow_reversal',
            'prepare_archive_restore_entity' => 'chat_allow_archive',
            'prepare_create_product'         => 'chat_allow_master_data',
            'prepare_update_product'         => 'chat_allow_master_data',
            'prepare_create_warehouse'       => 'chat_allow_master_data',
            'prepare_update_warehouse'       => 'chat_allow_master_data',
            'prepare_create_category'        => 'chat_allow_master_data',
            'prepare_update_category'        => 'chat_allow_master_data',
            'prepare_create_unit'            => 'chat_allow_master_data',
            'prepare_update_unit'            => 'chat_allow_master_data',
        ];

        $key = $map[$toolName] ?? null;
        if ($toolName === 'prepare_stock_transaction' && ($args['type'] ?? '') === 'adjustment') {
            $key = 'chat_allow_adjustment';
        }
        if ($key === null || ! empty($s[$key])) {
            return null;
        }

        return 'Owner menonaktifkan aksi "' . self::CHAT_PERMISSIONS[$key] . '" untuk agen di Pengaturan Otonomi. Arahkan pengguna melakukannya lewat menu aplikasi.';
    }

    public function setGeminiMode(int $tenantId, int $userId, string $mode): bool
    {
        if (! isset(self::GEMINI_MODES[$mode])) {
            return false;
        }

        $old = $this->get($tenantId);
        $new = [];
        foreach (array_keys(self::DEFAULTS) as $key) {
            $new[$key] = $old[$key] ?? self::DEFAULTS[$key];
        }
        $new['gemini_key_mode'] = $mode;

        $db  = Database::connect();
        $now = gmdate('Y-m-d H:i:s');
        $ok  = (bool) $db->query(
            'INSERT INTO agent_settings (tenant_id, settings_json, updated_by, updated_at) VALUES (?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE settings_json = VALUES(settings_json), updated_by = VALUES(updated_by), updated_at = VALUES(updated_at)',
            [$tenantId, json_encode($new), $userId, $now]
        );
        unset(self::$cache[$tenantId]);

        if ($ok && ($old['gemini_key_mode'] ?? self::GEMINI_MODE_PLATFORM) !== $mode) {
            (new AgentActivityService())->log(
                $tenantId,
                'user',
                $userId,
                'settings.updated',
                'Sumber API key Gemini diperbarui',
                self::GEMINI_MODES[$mode],
                '/agent/settings#gemini'
            );
        }

        return $ok;
    }

    public static function clearCache(): void
    {
        self::$cache = [];
    }

    /**
     * @param array<string, mixed> $old
     * @param array<string, mixed> $new
     * @return list<string>
     */
    private function describeChanges(array $old, array $new): array
    {
        $changes = [];
        if ($old['restock_mode'] !== $new['restock_mode']) {
            $changes[] = 'Mode restock: ' . self::RESTOCK_MODES[$new['restock_mode']];
        }
        if ($new['restock_mode'] === self::RESTOCK_AUTO && (int) $old['auto_restock_limit'] !== (int) $new['auto_restock_limit']) {
            $changes[] = 'Batas pesanan otomatis: Rp ' . number_format((int) $new['auto_restock_limit'], 0, ',', '.');
        }
        if ((bool) $old['detect_anomaly'] !== $new['detect_anomaly']) {
            $changes[] = 'Deteksi transaksi janggal ' . ($new['detect_anomaly'] ? 'aktif' : 'nonaktif');
        }
        if ((bool) $old['detect_dead_stock'] !== $new['detect_dead_stock']) {
            $changes[] = 'Deteksi stok tidak bergerak ' . ($new['detect_dead_stock'] ? 'aktif' : 'nonaktif');
        }
        if ((bool) ($old['wa_agent_enabled'] ?? true) !== (bool) ($new['wa_agent_enabled'] ?? true)) {
            $changes[] = 'Balas pesan WhatsApp agen ' . ($new['wa_agent_enabled'] ? 'aktif' : 'nonaktif');
        }
        if (($old['gemini_key_mode'] ?? self::GEMINI_MODE_PLATFORM) !== ($new['gemini_key_mode'] ?? self::GEMINI_MODE_PLATFORM)) {
            $changes[] = 'Sumber API key Gemini: ' . self::GEMINI_MODES[$new['gemini_key_mode']];
        }
        foreach (self::CHAT_PERMISSIONS as $key => $label) {
            if ((bool) $old[$key] !== $new[$key]) {
                $changes[] = $label . ': ' . ($new[$key] ? 'boleh lewat agen' : 'tidak boleh lewat agen');
            }
        }

        return $changes;
    }
}
