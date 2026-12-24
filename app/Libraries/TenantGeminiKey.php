<?php

namespace App\Libraries;

use Config\Services;
use Throwable;

final class TenantGeminiKey
{
    public static function exists(int $tenantId): bool
    {
        return db_connect()->table('tenant_gemini_keys')->where('tenant_id', $tenantId)->countAllResults() > 0;
    }

    public static function read(int $tenantId): string
    {
        $row = db_connect()->table('tenant_gemini_keys')->where('tenant_id', $tenantId)->get()->getRowArray();
        if ($row === null) {
            return '';
        }

        try {
            $data = Services::encrypter()->decrypt(base64_decode($row['ciphertext'], true));
            $prefix = $tenantId . ':';

            return str_starts_with($data, $prefix) ? substr($data, strlen($prefix)) : '';
        } catch (Throwable) {
            log_message('error', 'Gagal membuka kunci Gemini tenant ' . $tenantId);

            return '';
        }
    }

    public static function save(int $tenantId, #[\SensitiveParameter] string $key): bool
    {
        $encrypted = Services::encrypter()->encrypt($tenantId . ':' . $key);

        return db_connect()->table('tenant_gemini_keys')->upsert([
            'tenant_id' => $tenantId,
            'ciphertext' => base64_encode($encrypted),
        ]);
    }

    public static function remove(int $tenantId): bool
    {
        return db_connect()->table('tenant_gemini_keys')->where('tenant_id', $tenantId)->delete();
    }
}
