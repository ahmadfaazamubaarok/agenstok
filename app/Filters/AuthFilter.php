<?php

namespace App\Filters;

use App\Enums\UserRole;
use App\Libraries\AuthService;
use App\Libraries\TenantContext;
use App\Models\UserModel;
use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

class AuthFilter implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        if (! $request instanceof IncomingRequest) {
            return null;
        }

        $session = session();
        $userId  = $session->get('auth_user_id');

        if ($userId === null) {
            return redirect()->to('/login');
        }

        $sessionTenantId = $session->get('auth_tenant_id');
        $normalizedSessionTenant = $sessionTenantId !== null ? (int) $sessionTenantId : null;

        if ($normalizedSessionTenant !== TenantContext::id()) {
            (new AuthService())->logout();

            return redirect()->to('/login')->with('error', lang('Auth.sessionTenantMismatch'));
        }

        $user = (new UserModel())->findActiveForContext((int) $userId);
        if ($user === null) {
            (new AuthService())->logout();

            return redirect()->to('/login')->with('error', lang('Auth.accountInactive'));
        }

        $impersonatorId = $session->get('impersonator_id');
        if ($impersonatorId === null) {
            $sessionVersion = $session->get('auth_session_version');
            $userVersion    = (int) ($user['session_version'] ?? 1);
            if ($sessionVersion !== null && (int) $sessionVersion !== $userVersion) {
                (new AuthService())->logout();

                return redirect()->to('/login')->with('error', 'Sesi Anda telah berakhir karena kata sandi diubah. Silakan login kembali.');
            }
        } else {
            $super = (new UserModel())
                ->where('id', (int) $impersonatorId)
                ->where('tenant_id IS NULL', null, false)
                ->where('role', UserRole::SUPER_ADMIN)
                ->where('is_active', 1)
                ->first();
            $superVersion = $session->get('impersonator_session_version');
            if ($super === null || ($superVersion !== null && (int) $superVersion !== (int) $super['session_version'])) {
                (new AuthService())->logout();

                return redirect()->to('/login')->with('error', 'Sesi impersonate telah berakhir. Silakan login kembali.');
            }
        }

        $mustChange = (int) $user['must_change_password'] === 1 && $session->get('impersonator_id') === null;
        $session->set('auth_must_change_password', $mustChange);
        $session->set('auth_role', (string) $user['role']);
        $session->set('auth_user_name', (string) $user['name']);

        if ($mustChange) {
            $path = trim($request->getUri()->getPath(), '/');
            if ($path !== 'account/password' && $path !== 'logout') {
                return redirect()->to('/account/password')->with('warning', lang('Auth.mustChangePassword'));
            }
        }

        return null;
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
    }
}
