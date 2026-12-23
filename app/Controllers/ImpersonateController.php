<?php

namespace App\Controllers;

use App\Libraries\ActivityLogger;
use App\Libraries\AuthService;
use App\Libraries\TenantContext;
use App\Models\UserModel;
use CodeIgniter\HTTP\RedirectResponse;
use Config\Services;
use Config\Tenant as TenantConfig;

class ImpersonateController extends BaseController
{
    public function enter(): RedirectResponse
    {
        if (! TenantContext::isTenant()) {
            return redirect()->to('/login')->with('error', 'Konteks tenant tidak valid.');
        }

        $token    = trim((string) $this->request->getGet('token'));
        $cache    = Services::cache();
        $cacheKey = 'impersonate_handoff_' . $token;
        $handoff  = ($token !== '' && preg_match('/^[a-f0-9]{48}$/', $token)) ? $cache->get($cacheKey) : null;

        if ($token !== '') {
            $cache->delete($cacheKey);
        }

        if (
            ! is_array($handoff)
            || (int) ($handoff['tenant_id'] ?? 0) !== TenantContext::id()
        ) {
            return redirect()->to('/login')->with('error', 'Token impersonate tidak valid atau sudah kedaluwarsa.');
        }

        $owner = (new UserModel())->findActiveForContext((int) ($handoff['owner_id'] ?? 0));
        if ($owner === null) {
            return redirect()->to('/login')->with('error', 'Akun Owner tenant tidak ditemukan atau nonaktif.');
        }

        $session = session();
        if (ENVIRONMENT !== 'testing') {
            $session->regenerate(true);
        }

        $session->set([
            'auth_user_id'              => (int) $owner['id'],
            'auth_tenant_id'            => (int) $owner['tenant_id'],
            'auth_role'                 => (string) $owner['role'],
            'auth_user_name'            => (string) $owner['name'],
            'auth_must_change_password' => false,
            'impersonator_id'           => (int) $handoff['super_admin_id'],
            'impersonator_name'         => (string) $handoff['super_admin_name'],
            'impersonator_session_version' => $handoff['super_admin_session_version'] ?? null,
        ]);

        return redirect()->to('/dashboard');
    }

    public function exit(): RedirectResponse
    {
        $session          = session();
        $tenantId         = $session->get('auth_tenant_id');
        $ownerId          = $session->get('auth_user_id');
        $impersonatorId   = $session->get('impersonator_id');
        $impersonatorName = $session->get('impersonator_name');

        if ($impersonatorId !== null) {
            (new ActivityLogger())->log(
                'auth.impersonate_exit',
                'tenant',
                $tenantId !== null ? (int) $tenantId : null,
                [
                    'owner_id'         => $ownerId,
                    'super_admin_id'   => $impersonatorId,
                    'super_admin_name' => $impersonatorName,
                ],
                $tenantId !== null ? (int) $tenantId : null,
                (int) $impersonatorId
            );
        }

        (new AuthService())->logout();

        $tenantCfg  = config(TenantConfig::class);
        $uri        = $this->request->getUri();
        $scheme     = $uri->getScheme() === 'https' ? 'https' : 'http';
        $port       = $uri->getPort();
        $portPart   = ($port !== null && $port !== 80 && $port !== 443) ? ':' . $port : '';
        $target     = '/admin/tenants';
        if ($tenantId !== null) {
            $tenantRow = (new \App\Models\TenantEntityModel())->find((int) $tenantId);
            if (is_array($tenantRow) && ! empty($tenantRow['uuid'])) {
                $target = '/admin/tenants/' . $tenantRow['uuid'];
            }
        }

        return redirect()->to($scheme . '://' . $tenantCfg->appHost . $portPart . $target);
    }
}
