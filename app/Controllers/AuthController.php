<?php

namespace App\Controllers;

use App\Enums\UserRole;
use App\Libraries\AuthService;
use App\Libraries\GoogleOAuthService;
use App\Libraries\TenantContext;
use CodeIgniter\HTTP\RedirectResponse;
use Config\GoogleAuth;
use Config\Services;
use Config\Tenant as TenantConfig;

class AuthController extends BaseController
{
    public function loginForm(): string|RedirectResponse
    {
        if (TenantContext::isLanding()) {
            $tenantCfg = config(\Config\Tenant::class);
            $uri       = $this->request->getUri();
            $port      = $uri->getPort();
            $scheme    = $uri->getScheme() ?: 'http';
            $portPart  = ($port !== null && $port !== 80 && $port !== 443) ? ':' . $port : '';

            return redirect()->to($scheme . '://' . $tenantCfg->appHost . $portPart . '/login');
        }

        if (session()->get('auth_user_id') !== null) {
            return $this->redirectAfterLogin();
        }

        return view('auth/login', [
            'title'            => lang('Auth.loginPageTitle'),
            'isPlatform'       => TenantContext::isPlatform(),
            'contextName'      => TenantContext::name(),
            'googleConfigured' => config(GoogleAuth::class)->isConfigured(),
        ]);
    }

    public function login(): RedirectResponse
    {
        $rules = [
            'email'    => 'required|valid_email',
            'password' => 'required',
        ];

        if (! $this->validate($rules)) {
            return redirect()->back()->withInput(['email' => $this->request->getPost('email')])
                ->with('error', lang('Auth.invalidCredentials'));
        }

        $email    = (string) $this->request->getPost('email');
        $password = (string) $this->request->getPost('password');

        $result = (new AuthService())->attemptLogin(
            $email,
            $password,
            (string) $this->request->getIPAddress()
        );

        if (! $result['ok']) {
            return redirect()->back()
                ->withInput(['email' => $email])
                ->with('error', $result['error'] ?? lang('Auth.invalidCredentials'));
        }

        if (! empty($result['redirect_subdomain'])) {
            return $this->redirectToTenantHandoff(
                (string) $result['redirect_subdomain'],
                $result['user'],
                ! empty($result['must_change_password']),
                'auth.login_success'
            );
        }

        if (! empty($result['must_change_password'])) {
            return redirect()->to('/account/password')->with('warning', lang('Auth.mustChangePassword'));
        }

        return $this->redirectAfterLogin();
    }

    public function logout(): RedirectResponse
    {
        (new AuthService())->logout();

        return redirect()->to('/login')->with('success', lang('Auth.loggedOut'));
    }

    public function googleRedirect(): RedirectResponse
    {
        if (TenantContext::isLanding()) {
            return redirect()->to($this->platformUrl('/login'));
        }

        if (session()->get('auth_user_id') !== null) {
            return $this->redirectAfterLogin();
        }

        $google = $this->googleOAuthService();
        if (! $google->isConfigured()) {
            return redirect()->to('/login')->with('warning', lang('Auth.googleNotConfigured'));
        }

        $state = bin2hex(random_bytes(24));
        $nonce = bin2hex(random_bytes(24));

        session()->set('google_oauth_nonce', $nonce);

        Services::cache()->save('google_oauth_state_' . $state, [
            'nonce'       => $nonce,
            'target_host' => $this->currentRawHost(),
            'tenant_id'   => TenantContext::id(),
            'is_platform' => TenantContext::isPlatform(),
        ], 300);

        return redirect()->to($google->buildAuthorizationUrl($state, $this->googleRedirectUri()));
    }

    public function googleCallback(): RedirectResponse
    {
        if (! TenantContext::isPlatform() && ! TenantContext::isLanding()) {
            return redirect()->to($this->platformUrl('/login'))
                ->with('error', lang('Auth.googleStateInvalid'));
        }

        $errorParam = trim((string) $this->request->getGet('error'));
        $state      = trim((string) $this->request->getGet('state'));
        $code       = trim((string) $this->request->getGet('code'));

        $cache    = Services::cache();
        $stateKey = 'google_oauth_state_' . $state;
        $payload  = ($state !== '' && preg_match('/^[a-f0-9]{48}$/', $state)) ? $cache->get($stateKey) : null;
        if ($state !== '') {
            $cache->delete($stateKey);
        }

        $targetHost = is_array($payload) && ! empty($payload['target_host'])
            ? (string) $payload['target_host']
            : $this->currentRawHost();

        $scheme = $this->currentScheme();

        if ($errorParam !== '') {
            return redirect()->to($scheme . '://' . $targetHost . '/login')
                ->with('warning', lang('Auth.googleCancelled'));
        }

        if (! is_array($payload) || $code === '') {
            return redirect()->to($scheme . '://' . $targetHost . '/login')
                ->with('error', lang('Auth.googleStateInvalid'));
        }

        $googleResult = $this->googleOAuthService()->exchangeCodeForUser($code, $this->googleRedirectUri());
        if (! $googleResult['ok']) {
            return redirect()->to($scheme . '://' . $targetHost . '/login')
                ->with('error', $googleResult['error'] ?? lang('Auth.googleTokenFailed'));
        }

        $handoffToken = bin2hex(random_bytes(24));
        $cache->save('google_oauth_handoff_' . $handoffToken, [
            'email'       => $googleResult['email'],
            'nonce'       => $payload['nonce'] ?? '',
            'target_host' => $targetHost,
            'tenant_id'   => $payload['tenant_id'] ?? null,
            'is_platform' => (bool) ($payload['is_platform'] ?? false),
        ], 60);

        return redirect()->to($scheme . '://' . $targetHost . '/auth/google/complete?token=' . $handoffToken);
    }

    public function googleComplete(): RedirectResponse
    {
        if (TenantContext::isLanding()) {
            return redirect()->to($this->platformUrl('/login'));
        }

        $token = trim((string) $this->request->getGet('token'));
        $cache = Services::cache();

        $handoffKey = 'google_oauth_handoff_' . $token;
        $handoff    = ($token !== '' && preg_match('/^[a-f0-9]{48}$/', $token)) ? $cache->get($handoffKey) : null;
        if ($token !== '') {
            $cache->delete($handoffKey);
        }

        $sessionNonce = (string) session()->get('google_oauth_nonce');
        session()->remove('google_oauth_nonce');

        if (
            ! is_array($handoff)
            || $sessionNonce === ''
            || ! hash_equals($sessionNonce, (string) ($handoff['nonce'] ?? ''))
            || ($handoff['target_host'] ?? '') !== $this->currentRawHost()
            || ($handoff['tenant_id'] ?? null) !== TenantContext::id()
            || (bool) ($handoff['is_platform'] ?? false) !== TenantContext::isPlatform()
        ) {
            return redirect()->to('/login')->with('error', lang('Auth.googleStateInvalid'));
        }

        $result = (new AuthService())->attemptGoogleLogin(
            (string) $handoff['email'],
            (string) $this->request->getIPAddress()
        );

        if (! $result['ok']) {
            return redirect()->to('/login')->with('error', $result['error'] ?? lang('Auth.googleUserNotFound'));
        }

        if (! empty($result['redirect_subdomain'])) {
            return $this->redirectToTenantHandoff(
                (string) $result['redirect_subdomain'],
                $result['user'],
                false,
                'auth.login_google_success'
            );
        }

        return $this->redirectAfterLogin();
    }

    public function handoff(): RedirectResponse
    {
        if (! TenantContext::isTenant()) {
            return redirect()->to('/login')->with('error', lang('Auth.unauthorized'));
        }

        $token    = trim((string) $this->request->getGet('token'));
        $cache    = Services::cache();
        $cacheKey = 'auth_handoff_' . $token;
        $handoff  = ($token !== '' && preg_match('/^[a-f0-9]{48}$/', $token)) ? $cache->get($cacheKey) : null;

        if ($token !== '') {
            $cache->delete($cacheKey);
        }

        if (! is_array($handoff) || (int) ($handoff['tenant_id'] ?? 0) !== TenantContext::id()) {
            return redirect()->to('/login')->with('error', lang('Auth.unauthorized'));
        }

        $user = (new \App\Models\UserModel())->findActiveForContext((int) ($handoff['user_id'] ?? 0));
        if ($user === null) {
            return redirect()->to('/login')->with('error', lang('Auth.accountInactive'));
        }

        $mustChange = ! empty($handoff['must_change_password']);
        (new AuthService())->completeHandoffLogin(
            $user,
            $mustChange,
            (string) ($handoff['log_action'] ?? 'auth.login_success')
        );

        if ($mustChange) {
            return redirect()->to('/account/password')->with('warning', lang('Auth.mustChangePassword'));
        }

        return $this->redirectAfterLogin();
    }

    /**
     * @param array<string, mixed> $user
     */
    private function redirectToTenantHandoff(string $subdomain, array $user, bool $mustChange, string $logAction): RedirectResponse
    {
        $token = bin2hex(random_bytes(24));
        Services::cache()->save('auth_handoff_' . $token, [
            'user_id'              => (int) $user['id'],
            'tenant_id'            => (int) $user['tenant_id'],
            'must_change_password' => $mustChange,
            'log_action'           => $logAction,
        ], 60);

        $tenantCfg = config(TenantConfig::class);
        $url       = $this->currentScheme() . '://' . $subdomain . '.' . $tenantCfg->baseDomain . $this->currentPortPart() . '/auth/handoff?token=' . $token;

        return redirect()->to($url);
    }

    private function googleOAuthService(): GoogleOAuthService
    {
        return new GoogleOAuthService();
    }

    private function googleRedirectUri(): string
    {
        $tenantCfg = config(TenantConfig::class);

        return config(GoogleAuth::class)->resolveRedirectUri(
            $this->currentScheme(),
            $this->currentPortPart(),
            $tenantCfg->appHost,
            $tenantCfg->baseDomain
        );
    }

    private function platformUrl(string $path): string
    {
        $tenantCfg = config(TenantConfig::class);

        return $this->currentScheme() . '://' . $tenantCfg->appHost . $this->currentPortPart() . $path;
    }

    private function currentScheme(): string
    {
        $scheme = $this->request->getUri()->getScheme();

        return ($scheme === 'https' || $scheme === 'http') ? $scheme : 'http';
    }

    private function currentPortPart(): string
    {
        $port = $this->request->getUri()->getPort();

        return ($port !== null && $port !== 80 && $port !== 443) ? ':' . $port : '';
    }

    private function currentRawHost(): string
    {
        $rawHost = strtolower(trim((string) ($this->request->getServer('HTTP_HOST') ?: $this->request->getHeaderLine('Host'))));
        if ($rawHost !== '') {
            // Port di header Host diisi pengirim; di production hanya port dari app.baseURL yang dipercaya.
            $port = parse_url('http://' . $rawHost, PHP_URL_PORT);
            if (ENVIRONMENT === 'production' && $port !== parse_url((string) env('app.baseURL'), PHP_URL_PORT)) {
                return preg_replace('/:\d+$/', '', $rawHost);
            }

            return $rawHost;
        }

        return (TenantContext::host() ?? '') . $this->currentPortPart();
    }

    private function redirectAfterLogin(): RedirectResponse
    {
        $role = (string) session()->get('auth_role');
        if (TenantContext::isPlatform() && $role === UserRole::SUPER_ADMIN) {
            return redirect()->to('/admin/dashboard');
        }

        return redirect()->to('/dashboard');
    }
}
