<?php

namespace App\Filters;

use App\Enums\TenantStatus;
use App\Libraries\TenantContext;
use App\Models\TenantEntityModel;
use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Config\App as AppConfig;
use Config\Services;
use Config\Tenant as TenantConfig;

class TenantFilter implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        if (! $request instanceof IncomingRequest) {
            return null;
        }

        $config  = config(TenantConfig::class);
        $rawHost = strtolower(trim((string) ($request->getServer('HTTP_HOST') ?: $request->getHeaderLine('Host'))));
        $host    = preg_replace('/:\d+$/', '', $rawHost) ?? '';

        if ($host === '' || ! preg_match('/^[a-z0-9.-]+$/', $host)) {
            return $this->renderNotFound();
        }

        $appHost    = strtolower($config->appHost);
        $baseDomain = strtolower($config->baseDomain);

        if ($host === $baseDomain || $host === 'www.' . $baseDomain) {
            $this->syncBaseUrl($request, $rawHost);
            TenantContext::setLanding($host);

            return null;
        }

        if ($host === $appHost) {
            $this->syncBaseUrl($request, $rawHost);
            TenantContext::setPlatform($host);

            return null;
        }

        $suffix = '.' . $baseDomain;
        if (! str_ends_with($host, $suffix)) {
            return $this->renderNotFound();
        }

        $subdomain = substr($host, 0, -strlen($suffix));
        if (
            $subdomain === ''
            || ! preg_match($config->subdomainPattern, $subdomain)
            || in_array($subdomain, $config->reservedSubdomains, true)
        ) {
            return $this->renderNotFound();
        }

        $tenant = (new TenantEntityModel())->findBySubdomain($subdomain);
        if ($tenant === null) {
            return $this->renderNotFound();
        }

        if ($tenant['status'] !== TenantStatus::ACTIVE) {
            return $this->renderSuspended();
        }

        $this->syncBaseUrl($request, $rawHost);
        TenantContext::setTenant($tenant, $host);

        return null;
    }

    private function syncBaseUrl(IncomingRequest $request, string $rawHost): void
    {
        if (! preg_match('/^[a-z0-9.-]+(?::\d{1,5})?$/', $rawHost)) {
            return;
        }

        $scheme = $request->getUri()->getScheme();
        if ($scheme !== 'http' && $scheme !== 'https') {
            $scheme = 'http';
        }

        config(AppConfig::class)->baseURL = $scheme . '://' . $rawHost . '/';
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
    }

    private function renderNotFound(): ResponseInterface
    {
        TenantContext::reset();

        return Services::response()
            ->setStatusCode(404)
            ->setBody(view('errors/stoq/tenant_not_found'));
    }

    private function renderSuspended(): ResponseInterface
    {
        TenantContext::reset();

        return Services::response()
            ->setStatusCode(403)
            ->setBody(view('errors/stoq/tenant_suspended'));
    }
}
