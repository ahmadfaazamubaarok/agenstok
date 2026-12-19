<?php

namespace App\Controllers;

use App\Enums\UserRole;
use App\Libraries\ArticleService;
use App\Libraries\TenantContext;
use CodeIgniter\HTTP\RedirectResponse;
use Config\Tenant as TenantConfig;
use Throwable;

class Home extends BaseController
{
    public function index(): string|RedirectResponse
    {
        if (TenantContext::isLanding()) {
            $tenantCfg = config(TenantConfig::class);
            $uri       = $this->request->getUri();
            $port      = $uri->getPort();
            $scheme    = $uri->getScheme() ?: 'http';
            $portPart  = ($port !== null && $port !== 80 && $port !== 443) ? ':' . $port : '';

            $landingArticles = [];
            try {
                $landingArticles = (new ArticleService())->getLandingArticles(3);
            } catch (Throwable $e) {
                // Fallback aman bila migrasi artikel belum dijalankan
                $landingArticles = [];
            }

            return view('landing/index', [
                'platformLoginUrl' => $scheme . '://' . $tenantCfg->appHost . $portPart . '/login',
                'baseDomain'       => $tenantCfg->baseDomain,
                'portPart'         => $portPart,
                'landingArticles'  => $landingArticles,
            ]);
        }

        if (session()->get('auth_user_id') === null) {
            return redirect()->to('/login');
        }

        $role = (string) session()->get('auth_role');
        if (TenantContext::isPlatform() && $role === UserRole::SUPER_ADMIN) {
            return redirect()->to('/admin/dashboard');
        }

        return redirect()->to('/dashboard');
    }
}
