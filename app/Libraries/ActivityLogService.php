<?php

namespace App\Libraries;

use Config\Database;

class ActivityLogService
{
    /**
     * @param array<string, mixed> $filters
     * @return array{items: list<array<string, mixed>>, total: int, page: int, per_page: int}
     */
    public function list(array $filters = [], int $page = 1, int $perPage = 20, ?int $tenantId = null): array
    {
        $tid     = $tenantId ?? (int) TenantContext::id();
        $db      = Database::connect();
        $builder = $db->table('activity_logs al')
            ->select('al.*, u.name AS user_name, u.email AS user_email')
            ->join('users u', 'u.tenant_id = al.tenant_id AND u.id = al.user_id', 'left')
            ->where('al.tenant_id', $tid);

        if (! empty($filters['date_from'])) {
            $builder->where('al.created_at >=', (string) $filters['date_from'] . ' 00:00:00');
        }
        if (! empty($filters['date_to'])) {
            $builder->where('al.created_at <=', (string) $filters['date_to'] . ' 23:59:59');
        }
        if (! empty($filters['user_id'])) {
            $builder->where('al.user_id', (int) $filters['user_id']);
        }
        if (! empty($filters['action'])) {
            $builder->like('al.action', trim((string) $filters['action']));
        }

        $total  = (int) $builder->countAllResults(false);
        $offset = max(0, ($page - 1) * $perPage);
        $items  = $builder->orderBy('al.id', 'DESC')->limit($perPage, $offset)->get()->getResultArray();

        return [
            'items'    => $items,
            'total'    => $total,
            'page'     => $page,
            'per_page' => $perPage,
        ];
    }

    /**
     * Daftar seluruh activity log lintas tenant & platform untuk Super Admin.
     *
     * @param array<string, mixed> $filters
     * @return array{items: list<array<string, mixed>>, total: int, page: int, per_page: int}
     */
    public function listAll(array $filters = [], int $page = 1, int $perPage = 20): array
    {
        $db      = Database::connect();
        $builder = $db->table('activity_logs al')
            ->select('al.*, u.name AS user_name, u.email AS user_email, t.name AS tenant_name, t.subdomain AS tenant_subdomain')
            ->join('users u', 'u.id = al.user_id', 'left')
            ->join('tenants t', 't.id = al.tenant_id', 'left');

        if (! empty($filters['date_from'])) {
            $builder->where('al.created_at >=', (string) $filters['date_from'] . ' 00:00:00');
        }
        if (! empty($filters['date_to'])) {
            $builder->where('al.created_at <=', (string) $filters['date_to'] . ' 23:59:59');
        }
        if (isset($filters['tenant_id']) && $filters['tenant_id'] !== '') {
            if ($filters['tenant_id'] === 'platform') {
                $builder->where('al.tenant_id IS NULL', null, false);
            } else {
                $builder->where('al.tenant_id', (int) $filters['tenant_id']);
            }
        }
        if (! empty($filters['user_id'])) {
            $builder->where('al.user_id', (int) $filters['user_id']);
        }
        if (! empty($filters['action'])) {
            $builder->like('al.action', trim((string) $filters['action']));
        }

        $total  = (int) $builder->countAllResults(false);
        $offset = max(0, ($page - 1) * $perPage);
        $items  = $builder->orderBy('al.id', 'DESC')->limit($perPage, $offset)->get()->getResultArray();

        return [
            'items'    => $items,
            'total'    => $total,
            'page'     => $page,
            'per_page' => $perPage,
        ];
    }
}
