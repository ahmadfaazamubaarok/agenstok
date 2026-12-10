<?php

namespace App\Libraries;

use CodeIgniter\HTTP\RequestInterface;
use Config\Database;

class ActivityLogger
{
    /** @var list<string> */
    private const SENSITIVE_KEYS = [
        'password',
        'password_hash',
        'current_password',
        'new_password',
        'token',
        'secret',
        'csrf',
    ];

    /**
     * @param array<string, mixed> $metadata
     */
    public function log(
        string $action,
        string $entityType,
        ?int $entityId = null,
        array $metadata = [],
        ?int $tenantId = null,
        ?int $userId = null,
        ?RequestInterface $request = null
    ): void {
        $resolvedTenantId = $tenantId ?? TenantContext::id();
        $resolvedUserId   = $userId ?? (session()->get('auth_user_id') !== null ? (int) session()->get('auth_user_id') : null);
        $req              = $request ?? service('request');

        $ipAddress = method_exists($req, 'getIPAddress') ? (string) $req->getIPAddress() : null;
        $userAgent = method_exists($req, 'getUserAgent') ? substr((string) $req->getUserAgent(), 0, 255) : null;

        $sanitized = $this->sanitize($metadata);

        Database::connect()->table('activity_logs')->insert([
            'tenant_id'   => $resolvedTenantId,
            'user_id'     => $resolvedUserId,
            'action'      => $action,
            'entity_type' => $entityType,
            'entity_id'   => $entityId,
            'metadata'    => $sanitized !== [] ? json_encode($sanitized, JSON_UNESCAPED_UNICODE) : null,
            'ip_address'  => $ipAddress,
            'user_agent'  => $userAgent,
            'created_at'  => gmdate('Y-m-d H:i:s'),
        ]);
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function sanitize(array $data): array
    {
        $clean = [];
        foreach ($data as $key => $value) {
            $lowerKey = strtolower((string) $key);
            $isSensitive = false;
            foreach (self::SENSITIVE_KEYS as $needle) {
                if (str_contains($lowerKey, $needle)) {
                    $isSensitive = true;
                    break;
                }
            }

            if ($isSensitive) {
                continue;
            }

            $clean[$key] = is_array($value) ? $this->sanitize($value) : $value;
        }

        return $clean;
    }
}
