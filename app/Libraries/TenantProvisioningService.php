<?php

namespace App\Libraries;

use App\Enums\TenantStatus;
use App\Enums\UserRole;
use App\Models\TenantEntityModel;
use Config\Database;
use Config\Tenant as TenantConfig;
use Throwable;

class TenantProvisioningService
{
    /** @var list<array{name: string, allow_decimal: int}> */
    private const DEFAULT_UNITS = [
        ['name' => 'pcs', 'allow_decimal' => 0],
        ['name' => 'box', 'allow_decimal' => 0],
        ['name' => 'pack', 'allow_decimal' => 0],
        ['name' => 'kg', 'allow_decimal' => 1],
        ['name' => 'liter', 'allow_decimal' => 1],
    ];

    private TenantEntityModel $tenants;
    private ActivityLogger $logger;

    public function __construct(?TenantEntityModel $tenants = null, ?ActivityLogger $logger = null)
    {
        $this->tenants = $tenants ?? new TenantEntityModel();
        $this->logger  = $logger ?? new ActivityLogger();
    }

    /**
     * @param array<string, mixed> $input
     * @return array{ok: bool, errors?: array<string, string>, tenant_id?: int, owner_id?: int}
     */
    public function createTenant(array $input, int $actorUserId): array
    {
        $errors = $this->validateInput($input);
        if ($errors !== []) {
            return ['ok' => false, 'errors' => $errors];
        }

        $subdomain    = strtolower(trim((string) $input['subdomain']));
        $name         = trim((string) $input['name']);
        $plan         = (string) ($input['plan'] ?? 'trial');
        $trialEndsAt  = $this->normalizeDateEnd($input['trial_ends_at'] ?? null);
        $maxWarehouse = $this->normalizeNullableInt($input['max_warehouses'] ?? null);
        $maxUsers     = $this->normalizeNullableInt($input['max_users'] ?? null);
        $maxProducts  = $this->normalizeNullableInt($input['max_products'] ?? null);
        $ownerName    = trim((string) $input['owner_name']);
        $ownerEmail   = strtolower(trim((string) $input['owner_email']));
        $ownerPass    = (string) $input['owner_password'];

        $db  = Database::connect();
        $now = gmdate('Y-m-d H:i:s');

        $db->transBegin();
        try {
            $db->table('tenants')->insert([
                'uuid'           => Uuid::v4(),
                'name'           => $name,
                'subdomain'      => $subdomain,
                'status'         => TenantStatus::ACTIVE,
                'plan'           => $plan,
                'trial_ends_at'  => $trialEndsAt,
                'max_warehouses' => $maxWarehouse,
                'max_users'      => $maxUsers,
                'max_products'   => $maxProducts,
                'created_at'     => $now,
                'updated_at'     => $now,
            ]);
            $tenantId = (int) $db->insertID();

            $db->table('users')->insert([
                'uuid'                 => Uuid::v4(),
                'tenant_id'            => $tenantId,
                'role'                 => UserRole::OWNER,
                'name'                 => $ownerName,
                'email'                => $ownerEmail,
                'password_hash'        => password_hash($ownerPass, PASSWORD_DEFAULT),
                'must_change_password' => 1,
                'is_active'            => 1,
                'created_by'           => $actorUserId,
                'created_at'           => $now,
                'updated_at'           => $now,
            ]);
            $ownerId = (int) $db->insertID();

            $unitRows = [];
            foreach (self::DEFAULT_UNITS as $unit) {
                $unitRows[] = [
                    'uuid'          => Uuid::v4(),
                    'tenant_id'     => $tenantId,
                    'name'          => $unit['name'],
                    'allow_decimal' => $unit['allow_decimal'],
                    'created_at'    => $now,
                    'updated_at'    => $now,
                ];
            }
            $db->table('units')->insertBatch($unitRows);

            if ($db->transStatus() === false) {
                $db->transRollback();
                return ['ok' => false, 'errors' => ['general' => 'Gagal menyimpan data tenant.']];
            }

            $db->transCommit();
        } catch (Throwable $e) {
            $db->transRollback();
            return ['ok' => false, 'errors' => ['general' => 'Gagal membuat tenant: ' . $e->getMessage()]];
        }

        $this->logger->log(
            'tenant.created',
            'tenant',
            $tenantId,
            [
                'subdomain'   => $subdomain,
                'plan'        => $plan,
                'owner_email' => $ownerEmail,
            ],
            $tenantId,
            $actorUserId
        );

        return [
            'ok'        => true,
            'tenant_id' => $tenantId,
            'owner_id'  => $ownerId,
        ];
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, string>
     */
    private function validateInput(array $input): array
    {
        $errors    = [];
        $config    = config(TenantConfig::class);
        $name      = trim((string) ($input['name'] ?? ''));
        $subdomain = strtolower(trim((string) ($input['subdomain'] ?? '')));
        $plan      = (string) ($input['plan'] ?? 'trial');
        $ownerName = trim((string) ($input['owner_name'] ?? ''));
        $ownerMail = strtolower(trim((string) ($input['owner_email'] ?? '')));
        $ownerPass = (string) ($input['owner_password'] ?? '');

        if ($name === '' || mb_strlen($name) > 150) {
            $errors['name'] = 'Nama bisnis wajib diisi (maks. 150 karakter).';
        }

        if (! preg_match($config->subdomainPattern, $subdomain)) {
            $errors['subdomain'] = lang('Tenant.subdomainInvalid');
        } elseif (in_array($subdomain, $config->reservedSubdomains, true)) {
            $errors['subdomain'] = lang('Tenant.subdomainReserved');
        } elseif ($this->tenants->findBySubdomain($subdomain) !== null) {
            $errors['subdomain'] = lang('Tenant.subdomainTaken');
        }

        if (! in_array($plan, ['trial', 'standard'], true)) {
            $errors['plan'] = 'Paket tidak valid.';
        }

        foreach (['max_warehouses', 'max_users', 'max_products'] as $limitField) {
            $raw = trim((string) ($input[$limitField] ?? ''));
            if ($raw !== '' && (! ctype_digit($raw) || (int) $raw < 1)) {
                $errors[$limitField] = 'Batas harus berupa angka bulat positif atau dikosongkan.';
            }
        }

        if ($ownerName === '' || mb_strlen($ownerName) > 150) {
            $errors['owner_name'] = 'Nama Owner wajib diisi (maks. 150 karakter).';
        }

        if ($ownerMail === '' || ! filter_var($ownerMail, FILTER_VALIDATE_EMAIL)) {
            $errors['owner_email'] = 'Email Owner tidak valid.';
        }

        if (mb_strlen($ownerPass) < 8) {
            $errors['owner_password'] = lang('Auth.passwordTooShort');
        }

        return $errors;
    }

    private function normalizeNullableInt(mixed $value): ?int
    {
        $raw = trim((string) ($value ?? ''));
        if ($raw === '') {
            return null;
        }

        return (int) $raw;
    }

    private function normalizeDateEnd(mixed $value): ?string
    {
        $raw = trim((string) ($value ?? ''));
        if ($raw === '') {
            return null;
        }

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw)) {
            return $raw . ' 16:59:59'; // 23:59:59 WIB in UTC
        }

        return $raw;
    }
}
