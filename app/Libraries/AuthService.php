<?php

namespace App\Libraries;

use App\Enums\TenantStatus;
use App\Models\UserModel;
use Config\Database;
use Config\Services;

class AuthService
{
    public const MAX_LOGIN_ATTEMPTS    = 5;
    public const MAX_IP_LOGIN_ATTEMPTS = 20;
    /** Batas se-akun dari semua IP; longgar agar satu orang tidak bisa mengunci akun orang lain. */
    public const MAX_ACCOUNT_LOGIN_ATTEMPTS = 50;
    public const THROTTLE_SECONDS      = 60;

    private UserModel $users;
    private ActivityLogger $logger;

    public function __construct(?UserModel $users = null, ?ActivityLogger $logger = null)
    {
        $this->users  = $users ?? new UserModel();
        $this->logger = $logger ?? new ActivityLogger();
    }

    /**
     * @return array{ok: bool, error?: string, user?: array<string, mixed>, must_change_password?: bool}
     */
    public function attemptLogin(string $email, string $password, string $ipAddress): array
    {
        $normalizedEmail = strtolower(trim($email));
        $throttler       = Services::throttler();
        $ipThrottleKey   = 'login_ip_' . md5($ipAddress);
        $acctThrottleKey = 'login_acct_' . md5($normalizedEmail . '|' . (string) (TenantContext::id() ?? 'platform'));

        if (
            ! $throttler->check($ipThrottleKey, self::MAX_IP_LOGIN_ATTEMPTS, self::THROTTLE_SECONDS)
            || ! $throttler->check($acctThrottleKey . '_' . md5($ipAddress), self::MAX_LOGIN_ATTEMPTS, self::THROTTLE_SECONDS)
            || ! $throttler->check($acctThrottleKey, self::MAX_ACCOUNT_LOGIN_ATTEMPTS, self::THROTTLE_SECONDS)
        ) {
            $this->logger->log('auth.login_throttled', 'user', null, [
                'email' => $normalizedEmail,
            ]);

            return [
                'ok'    => false,
                'error' => lang('Auth.tooManyAttempts'),
            ];
        }

        $user = $this->findUserForCurrentContext($normalizedEmail);

        if ($user !== null && (int) $user['is_active'] === 1 && password_verify($password, (string) $user['password_hash'])) {
            $mustChange = (int) $user['must_change_password'] === 1;
            $this->establishSession($user, $mustChange, 'auth.login_success');

            return [
                'ok'                   => true,
                'user'                 => $user,
                'must_change_password' => $mustChange,
            ];
        }

        if (TenantContext::isPlatform()) {
            $tenantUser = $this->findTenantUserForCentralLogin($normalizedEmail, $password);
            if ($tenantUser !== null) {
                if (! empty($tenantUser['__ambiguous'])) {
                    return [
                        'ok'    => false,
                        'error' => 'Email terdaftar di lebih dari satu bisnis. Silakan login melalui subdomain bisnis Anda.',
                    ];
                }

                return [
                    'ok'                   => true,
                    'user'                 => $tenantUser,
                    'must_change_password' => (int) $tenantUser['must_change_password'] === 1,
                    'redirect_subdomain'   => (string) $tenantUser['tenant_subdomain'],
                ];
            }
        }

        $this->logger->log('auth.login_failed', 'user', $user['id'] ?? null, [
            'email' => $normalizedEmail,
        ]);

        return [
            'ok'    => false,
            'error' => lang('Auth.invalidCredentials'),
        ];
    }

    /**
     * @return array{ok: bool, error?: string, user?: array<string, mixed>}
     */
    public function attemptGoogleLogin(string $email, string $ipAddress): array
    {
        $normalizedEmail = strtolower(trim($email));
        $throttler       = Services::throttler();
        $ipThrottleKey   = 'login_google_ip_' . md5($ipAddress);
        $acctThrottleKey = 'login_google_acct_' . md5($normalizedEmail . '|' . (string) (TenantContext::id() ?? 'platform'));

        if (
            ! $throttler->check($ipThrottleKey, self::MAX_IP_LOGIN_ATTEMPTS, self::THROTTLE_SECONDS)
            || ! $throttler->check($acctThrottleKey, self::MAX_LOGIN_ATTEMPTS, self::THROTTLE_SECONDS)
        ) {
            $this->logger->log('auth.login_throttled', 'user', null, [
                'email'    => $normalizedEmail,
                'provider' => 'google',
            ]);

            return [
                'ok'    => false,
                'error' => lang('Auth.tooManyAttempts'),
            ];
        }

        $user = $this->findUserForCurrentContext($normalizedEmail);

        if ($user !== null && (int) $user['is_active'] === 1) {
            $this->establishSession($user, false, 'auth.login_google_success');

            return [
                'ok'   => true,
                'user' => $user,
            ];
        }

        if (TenantContext::isPlatform()) {
            $tenantUser = $this->findTenantUserForCentralLogin($normalizedEmail, null);
            if ($tenantUser !== null) {
                if (! empty($tenantUser['__ambiguous'])) {
                    return [
                        'ok'    => false,
                        'error' => 'Email terdaftar di lebih dari satu bisnis. Silakan login melalui subdomain bisnis Anda.',
                    ];
                }

                return [
                    'ok'                 => true,
                    'user'               => $tenantUser,
                    'redirect_subdomain' => (string) $tenantUser['tenant_subdomain'],
                ];
            }
        }

        $this->logger->log('auth.login_failed', 'user', $user['id'] ?? null, [
            'email'    => $normalizedEmail,
            'provider' => 'google',
        ]);

        return [
            'ok'    => false,
            'error' => lang('Auth.googleUserNotFound'),
        ];
    }

    /**
     * @param array<string, mixed> $user
     */
    public function completeHandoffLogin(array $user, bool $mustChange, string $logAction): void
    {
        $this->establishSession($user, $mustChange, $logAction);
    }

    /**
     * @param array<string, mixed> $user
     */
    private function establishSession(array $user, bool $mustChange, string $logAction): void
    {
        $session = session();
        if (ENVIRONMENT !== 'testing') {
            $session->regenerate(true);
        }

        $session->set([
            'auth_user_id'              => (int) $user['id'],
            'auth_tenant_id'            => $user['tenant_id'] !== null ? (int) $user['tenant_id'] : null,
            'auth_role'                 => (string) $user['role'],
            'auth_user_name'            => (string) $user['name'],
            'auth_must_change_password' => $mustChange,
            'auth_session_version'      => (int) ($user['session_version'] ?? 1),
        ]);

        $this->users->update((int) $user['id'], [
            'last_login_at' => gmdate('Y-m-d H:i:s'),
        ]);

        $this->logger->log(
            $logAction,
            'user',
            (int) $user['id'],
            ['role' => $user['role']],
            $user['tenant_id'] !== null ? (int) $user['tenant_id'] : null,
            (int) $user['id']
        );
    }

    /**
     * @return array{ok: bool, error?: string}
     */
    public function changePassword(int $userId, string $currentPassword, string $newPassword): array
    {
        $user = $this->users->findActiveForContext($userId);
        if ($user === null) {
            return [
                'ok'    => false,
                'error' => lang('Auth.unauthorized'),
            ];
        }

        if (! password_verify($currentPassword, (string) $user['password_hash'])) {
            return [
                'ok'    => false,
                'error' => lang('Auth.currentPasswordInvalid'),
            ];
        }

        if (mb_strlen($newPassword) < 8) {
            return [
                'ok'    => false,
                'error' => lang('Auth.passwordTooShort'),
            ];
        }

        $newVersion = (int) ($user['session_version'] ?? 1) + 1;
        $this->users->update($userId, [
            'password_hash'        => password_hash($newPassword, PASSWORD_DEFAULT),
            'must_change_password' => 0,
            'session_version'      => $newVersion,
        ]);

        if (ENVIRONMENT !== 'testing') {
            session()->regenerate(true);
        }
        session()->set('auth_must_change_password', false);
        session()->set('auth_session_version', $newVersion);

        $this->logger->log(
            'auth.password_changed',
            'user',
            $userId,
            [],
            $user['tenant_id'] !== null ? (int) $user['tenant_id'] : null,
            $userId
        );

        return ['ok' => true];
    }

    public function logout(): void
    {
        $session = session();
        $userId  = $session->get('auth_user_id');

        if ($userId !== null) {
            $tenantId = $session->get('auth_tenant_id');
            $this->logger->log(
                'auth.logout',
                'user',
                (int) $userId,
                [],
                $tenantId !== null ? (int) $tenantId : null,
                (int) $userId
            );
        }

        $session->remove([
            'auth_user_id',
            'auth_tenant_id',
            'auth_role',
            'auth_user_name',
            'auth_must_change_password',
            'auth_session_version',
            'impersonator_id',
            'impersonator_name',
            'impersonator_session_version',
        ]);

        if (ENVIRONMENT !== 'testing') {
            $session->destroy();
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    private function findUserForCurrentContext(string $email): ?array
    {
        if (TenantContext::isPlatform()) {
            return $this->users->findSuperAdminByEmail($email);
        }

        if (TenantContext::isTenant()) {
            $tenantId = TenantContext::id();
            return $tenantId !== null ? $this->users->findTenantUserByEmail($tenantId, $email) : null;
        }

        return null;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function findTenantUserForCentralLogin(string $email, ?string $password): ?array
    {
        $rows = Database::connect()->table('users u')
            ->select('u.*, t.subdomain AS tenant_subdomain')
            ->join('tenants t', 't.id = u.tenant_id')
            ->where('u.email', $email)
            ->where('u.is_active', 1)
            ->where('t.status', TenantStatus::ACTIVE)
            ->orderBy('u.id', 'ASC')
            ->get()
            ->getResultArray();

        if ($password === null) {
            if (count($rows) > 1) {
                return ['__ambiguous' => true];
            }

            return $rows[0] ?? null;
        }

        $matched = [];
        foreach ($rows as $row) {
            if (password_verify($password, (string) $row['password_hash'])) {
                $matched[] = $row;
            }
        }

        if (count($matched) > 1) {
            return ['__ambiguous' => true];
        }

        return $matched[0] ?? null;
    }
}
