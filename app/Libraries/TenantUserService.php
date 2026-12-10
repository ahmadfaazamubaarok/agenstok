<?php

namespace App\Libraries;

use App\Enums\PermissionKey;
use App\Enums\UserRole;
use App\Models\UserModel;
use App\Models\WarehouseModel;
use Config\Database;
use Throwable;

class TenantUserService
{
    private ActivityLogger $logger;
    private PlanLimitService $limits;

    public function __construct(?ActivityLogger $logger = null, ?PlanLimitService $limits = null)
    {
        $this->logger = $logger ?? new ActivityLogger();
        $this->limits = $limits ?? new PlanLimitService();
    }

    /**
     * @return array{items: list<array<string, mixed>>, pager: \CodeIgniter\Pager\Pager, warehouses_by_user: array<int, list<string>>, perms_by_user: array<int, list<string>>}
     */
    public function listWarehouseAdmins(string $search = '', string $status = '', int $perPage = 20): array
    {
        $tenantId = (int) TenantContext::id();
        $model    = new UserModel();
        $search   = trim($search);

        $model->where('tenant_id', $tenantId)
            ->where('role', UserRole::WAREHOUSE_ADMIN);

        if ($search !== '') {
            $model->groupStart()
                ->like('name', $search)
                ->orLike('email', $search)
                ->groupEnd();
        }

        if ($status === 'active') {
            $model->where('is_active', 1);
        } elseif ($status === 'inactive') {
            $model->where('is_active', 0);
        }

        $model->orderBy('name', 'ASC');
        $items = $model->paginate($perPage);

        $userIds             = array_map(static fn (array $u): int => (int) $u['id'], $items);
        $warehousesByUser    = [];
        $warehouseIdsByUser  = [];
        $permsByUser         = [];

        if ($userIds !== []) {
            $db = Database::connect();

            $wuaRows = $db->table('warehouse_user_access wua')
                ->select('wua.user_id, wua.warehouse_id, w.name AS warehouse_name')
                ->join('warehouses w', 'w.tenant_id = wua.tenant_id AND w.id = wua.warehouse_id')
                ->where('wua.tenant_id', $tenantId)
                ->whereIn('wua.user_id', $userIds)
                ->orderBy('w.name', 'ASC')
                ->get()
                ->getResultArray();

            foreach ($wuaRows as $row) {
                $warehousesByUser[(int) $row['user_id']][]   = (string) $row['warehouse_name'];
                $warehouseIdsByUser[(int) $row['user_id']][] = (int) $row['warehouse_id'];
            }

            $permRows = $db->table('user_permissions')
                ->select('user_id, permission_key')
                ->where('tenant_id', $tenantId)
                ->whereIn('user_id', $userIds)
                ->get()
                ->getResultArray();

            foreach ($permRows as $row) {
                $permsByUser[(int) $row['user_id']][] = (string) $row['permission_key'];
            }
        }

        return [
            'items'                 => $items,
            'pager'                 => $model->pager,
            'warehouses_by_user'    => $warehousesByUser,
            'warehouse_ids_by_user' => $warehouseIdsByUser,
            'perms_by_user'         => $permsByUser,
        ];
    }

    public function findWarehouseAdminByUuid(string $uuid): ?array
    {
        if (! Uuid::isValid($uuid)) {
            return null;
        }

        $row = Database::connect()->table('users')
            ->select('id')
            ->where('tenant_id', (int) TenantContext::id())
            ->where('uuid', $uuid)
            ->where('role', UserRole::WAREHOUSE_ADMIN)
            ->get()
            ->getRowArray();

        if (! is_array($row)) {
            return null;
        }

        return $this->findWarehouseAdmin((int) $row['id']);
    }

    /**
     * @return array{user: array<string, mixed>, warehouse_ids: list<int>, permissions: list<string>}|null
     */
    public function findWarehouseAdmin(int $userId): ?array
    {
        $tenantId = (int) TenantContext::id();
        $db       = Database::connect();

        $user = $db->table('users')
            ->where('tenant_id', $tenantId)
            ->where('id', $userId)
            ->where('role', UserRole::WAREHOUSE_ADMIN)
            ->get()
            ->getRowArray();

        if (! is_array($user)) {
            return null;
        }

        $wuaRows = $db->table('warehouse_user_access')
            ->select('warehouse_id')
            ->where('tenant_id', $tenantId)
            ->where('user_id', $userId)
            ->get()
            ->getResultArray();

        $permRows = $db->table('user_permissions')
            ->select('permission_key')
            ->where('tenant_id', $tenantId)
            ->where('user_id', $userId)
            ->get()
            ->getResultArray();

        return [
            'user'          => $user,
            'warehouse_ids' => array_map(static fn (array $r): int => (int) $r['warehouse_id'], $wuaRows),
            'permissions'   => array_map(static fn (array $r): string => (string) $r['permission_key'], $permRows),
        ];
    }

    /**
     * @param array<string, mixed> $input
     * @return array{ok: bool, errors?: array<string, string>, id?: int}
     */
    public function createWarehouseAdmin(array $input, int $actorUserId): array
    {
        if (! $this->limits->canCreateUser()) {
            return ['ok' => false, 'errors' => ['general' => lang('Catalog.planLimitReached')]];
        }

        $errors = $this->validate($input, true);
        if ($errors !== []) {
            return ['ok' => false, 'errors' => $errors];
        }

        $tenantId     = (int) TenantContext::id();
        $name         = trim((string) $input['name']);
        $email        = strtolower(trim((string) $input['email']));
        $password     = (string) $input['password'];
        $warehouseIds = $this->normalizeIds($input['warehouses'] ?? []);
        $permissions  = $this->normalizePermissions($input['permissions'] ?? []);
        $now          = gmdate('Y-m-d H:i:s');

        $db = Database::connect();
        $db->transBegin();
        try {
            $db->table('users')->insert([
                'uuid'                 => Uuid::v4(),
                'tenant_id'            => $tenantId,
                'role'                 => UserRole::WAREHOUSE_ADMIN,
                'name'                 => $name,
                'email'                => $email,
                'password_hash'        => password_hash($password, PASSWORD_DEFAULT),
                'must_change_password' => 1,
                'is_active'            => 1,
                'created_by'           => $actorUserId,
                'created_at'           => $now,
                'updated_at'           => $now,
            ]);
            $userId = (int) $db->insertID();

            $this->syncAssignments($db, $tenantId, $userId, $warehouseIds, $permissions);

            if ($db->transStatus() === false) {
                $db->transRollback();
                return ['ok' => false, 'errors' => ['general' => 'Gagal menyimpan data user.']];
            }

            $db->transCommit();
        } catch (Throwable $e) {
            $db->transRollback();
            return ['ok' => false, 'errors' => ['general' => 'Gagal membuat akun: ' . $e->getMessage()]];
        }

        $this->logger->log('user.created', 'user', $userId, [
            'role'          => UserRole::WAREHOUSE_ADMIN,
            'warehouse_ids' => $warehouseIds,
            'permissions'   => $permissions,
        ], $tenantId, $actorUserId);

        PermissionService::forgetUser($tenantId, $userId);

        return ['ok' => true, 'id' => $userId];
    }

    /**
     * @param array<string, mixed> $input
     * @return array{ok: bool, errors?: array<string, string>}
     */
    public function updateWarehouseAdmin(int $userId, array $input, int $actorUserId): array
    {
        $existing = $this->findWarehouseAdmin($userId);
        if ($existing === null) {
            return ['ok' => false, 'errors' => ['general' => lang('Users.notFound')]];
        }

        $errors = $this->validate($input, false, $userId);
        if ($errors !== []) {
            return ['ok' => false, 'errors' => $errors];
        }

        $tenantId     = (int) TenantContext::id();
        $name         = trim((string) $input['name']);
        $email        = strtolower(trim((string) $input['email']));
        $warehouseIds = $this->normalizeIds($input['warehouses'] ?? []);
        $permissions  = $this->normalizePermissions($input['permissions'] ?? []);

        $db = Database::connect();
        $db->transBegin();
        try {
            $db->table('users')
                ->where('tenant_id', $tenantId)
                ->where('id', $userId)
                ->update([
                    'name'       => $name,
                    'email'      => $email,
                    'updated_at' => gmdate('Y-m-d H:i:s'),
                ]);

            $this->syncAssignments($db, $tenantId, $userId, $warehouseIds, $permissions);

            if ($db->transStatus() === false) {
                $db->transRollback();
                return ['ok' => false, 'errors' => ['general' => 'Gagal memperbarui user.']];
            }

            $db->transCommit();
        } catch (Throwable $e) {
            $db->transRollback();
            return ['ok' => false, 'errors' => ['general' => 'Gagal memperbarui user: ' . $e->getMessage()]];
        }

        $this->logger->log('user.permissions_updated', 'user', $userId, [
            'warehouse_ids' => $warehouseIds,
            'permissions'   => $permissions,
        ], $tenantId, $actorUserId);

        PermissionService::forgetUser($tenantId, $userId);

        return ['ok' => true];
    }

    /**
     * @return array{ok: bool, error?: string}
     */
    public function setActive(int $userId, bool $active, int $actorUserId): array
    {
        $existing = $this->findWarehouseAdmin($userId);
        if ($existing === null) {
            return ['ok' => false, 'error' => lang('Users.notFound')];
        }

        $tenantId = (int) TenantContext::id();
        Database::connect()->table('users')
            ->where('tenant_id', $tenantId)
            ->where('id', $userId)
            ->update([
                'is_active'  => $active ? 1 : 0,
                'updated_at' => gmdate('Y-m-d H:i:s'),
            ]);

        $this->logger->log('user.status_changed', 'user', $userId, [
            'is_active' => $active ? 1 : 0,
        ], $tenantId, $actorUserId);

        PermissionService::forgetUser($tenantId, $userId);

        return ['ok' => true];
    }

    /**
     * @return array{ok: bool, temporary_password?: string, error?: string}
     */
    public function resetPassword(int $userId, int $actorUserId): array
    {
        $existing = $this->findWarehouseAdmin($userId);
        if ($existing === null) {
            return ['ok' => false, 'error' => lang('Users.notFound')];
        }

        $chars        = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghjkmnpqrstuvwxyz23456789';
        $tempPassword = '';
        $max          = strlen($chars) - 1;
        for ($i = 0; $i < 12; $i++) {
            $tempPassword .= $chars[random_int(0, $max)];
        }

        $tenantId = (int) TenantContext::id();
        Database::connect()->table('users')
            ->where('tenant_id', $tenantId)
            ->where('id', $userId)
            ->update([
                'password_hash'        => password_hash($tempPassword, PASSWORD_DEFAULT),
                'must_change_password' => 1,
                'session_version'      => (int) ($existing['session_version'] ?? 1) + 1,
                'updated_at'           => gmdate('Y-m-d H:i:s'),
            ]);

        $this->logger->log('user.password_reset', 'user', $userId, [], $tenantId, $actorUserId);

        PermissionService::forgetUser($tenantId, $userId);

        return ['ok' => true, 'temporary_password' => $tempPassword];
    }

    /**
     * @param \CodeIgniter\Database\BaseConnection $db
     * @param list<int>                            $warehouseIds
     * @param list<string>                         $permissions
     */
    private function syncAssignments($db, int $tenantId, int $userId, array $warehouseIds, array $permissions): void
    {
        $db->table('warehouse_user_access')
            ->where('tenant_id', $tenantId)
            ->where('user_id', $userId)
            ->delete();

        if ($warehouseIds !== []) {
            $wuaRows = array_map(static fn (int $wid): array => [
                'tenant_id'    => $tenantId,
                'user_id'      => $userId,
                'warehouse_id' => $wid,
            ], $warehouseIds);
            $db->table('warehouse_user_access')->insertBatch($wuaRows);
        }

        $db->table('user_permissions')
            ->where('tenant_id', $tenantId)
            ->where('user_id', $userId)
            ->delete();

        if ($permissions !== []) {
            $permRows = array_map(static fn (string $perm): array => [
                'tenant_id'      => $tenantId,
                'user_id'        => $userId,
                'permission_key' => $perm,
            ], $permissions);
            $db->table('user_permissions')->insertBatch($permRows);
        }
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, string>
     */
    private function validate(array $input, bool $requirePassword, ?int $excludeUserId = null): array
    {
        $errors   = [];
        $tenantId = (int) TenantContext::id();
        $name     = trim((string) ($input['name'] ?? ''));
        $email    = strtolower(trim((string) ($input['email'] ?? '')));

        if ($name === '' || mb_strlen($name) > 150) {
            $errors['name'] = 'Nama wajib diisi (maks. 150 karakter).';
        }

        if ($email === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'Email tidak valid.';
        } else {
            $q = Database::connect()->table('users')
                ->where('tenant_id', $tenantId)
                ->where('email', $email);
            if ($excludeUserId !== null) {
                $q->where('id !=', $excludeUserId);
            }
            if ($q->countAllResults() > 0) {
                $errors['email'] = 'Email sudah digunakan oleh akun lain di tenant ini.';
            }
        }

        if ($requirePassword) {
            $password = (string) ($input['password'] ?? '');
            if (mb_strlen($password) < 8) {
                $errors['password'] = lang('Auth.passwordTooShort');
            }
        }

        $warehouseIds = $this->normalizeIds($input['warehouses'] ?? []);
        if ($warehouseIds !== []) {
            $validCount = (new WarehouseModel())
                ->whereIn('id', $warehouseIds)
                ->where('archived_at IS NULL', null, false)
                ->countAllResults();

            if ($validCount !== count($warehouseIds)) {
                $errors['warehouses'] = 'Terdapat gudang yang tidak valid atau sudah diarsipkan.';
            }
        }

        $rawPerms = is_array($input['permissions'] ?? null) ? $input['permissions'] : [];
        foreach ($rawPerms as $perm) {
            if (! in_array((string) $perm, PermissionKey::ALL, true)) {
                $errors['permissions'] = 'Terdapat permission yang tidak valid.';
                break;
            }
        }

        return $errors;
    }

    /**
     * @return list<int>
     */
    private function normalizeIds(mixed $raw): array
    {
        if (! is_array($raw)) {
            return [];
        }

        $ids = array_values(array_unique(array_filter(array_map('intval', $raw), static fn (int $v): bool => $v > 0)));
        sort($ids);

        return $ids;
    }

    /**
     * @return list<string>
     */
    private function normalizePermissions(mixed $raw): array
    {
        if (! is_array($raw)) {
            return [];
        }

        $valid = [];
        foreach ($raw as $item) {
            $key = (string) $item;
            if (in_array($key, PermissionKey::ALL, true)) {
                $valid[] = $key;
            }
        }

        return array_values(array_unique($valid));
    }
}
