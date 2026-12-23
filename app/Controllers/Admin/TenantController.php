<?php

namespace App\Controllers\Admin;

use App\Controllers\BaseController;
use App\Enums\TenantStatus;
use App\Libraries\ActivityLogger;
use App\Libraries\TenantProvisioningService;
use App\Libraries\TenantService;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\RedirectResponse;
use Config\Services;
use Config\Tenant as TenantConfig;

class TenantController extends BaseController
{
    public function index(): string
    {
        helper('format');

        $search = (string) ($this->request->getGet('q') ?? '');
        $status = (string) ($this->request->getGet('status') ?? '');

        $perPage = $this->resolvePerPage();
        $result  = (new TenantService())->listTenants($search, $status, $perPage);

        return view('admin/tenants/index', [
            'title'      => lang('Tenant.title'),
            'tenants'    => $result['items'],
            'pager'      => $result['pager'],
            'perPage'    => $perPage,
            'search'     => $search,
            'status'     => $status,
            'baseDomain' => config(TenantConfig::class)->baseDomain,
            'errors'     => session()->getFlashdata('errors') ?? [],
        ]);
    }

    public function new(): string
    {
        return view('admin/tenants/new', [
            'title'      => lang('Tenant.createTitle'),
            'baseDomain' => config(TenantConfig::class)->baseDomain,
            'errors'     => session()->getFlashdata('errors') ?? [],
        ]);
    }

    public function create(): RedirectResponse
    {
        $actorId = (int) session()->get('auth_user_id');
        $input   = $this->request->getPost();

        $result = (new TenantProvisioningService())->createTenant($input, $actorId);
        if (! $result['ok']) {
            $safeOld = $input;
            unset($safeOld['owner_password']);

            return redirect()->back()
                ->withInput($safeOld)
                ->with('errors', $result['errors'] ?? [])
                ->with('error', $result['errors']['general'] ?? 'Periksa kembali data yang dimasukkan.');
        }

        $created = (new \App\Models\TenantModel())->select('uuid')->find((int) $result['tenant_id']);

        return redirect()->to('/admin/tenants/' . ($created['uuid'] ?? ''))
            ->with('success', lang('Tenant.createdSuccess'));
    }

    public function show(string $uuid): string
    {
        helper('format');

        $data = (new TenantService())->findWithStatsByUuid($uuid);
        if ($data === null) {
            throw PageNotFoundException::forPageNotFound(lang('Tenant.notFound'));
        }

        return view('admin/tenants/show', [
            'title'      => lang('Tenant.detailTitle') . ' — ' . $data['tenant']['name'],
            'tenant'     => $data['tenant'],
            'owner'      => $data['owner'],
            'stats'      => $data['stats'],
            'baseDomain' => config(TenantConfig::class)->baseDomain,
        ]);
    }

    public function edit(string $uuid): string
    {
        $data = (new TenantService())->findWithStatsByUuid($uuid);
        if ($data === null) {
            throw PageNotFoundException::forPageNotFound(lang('Tenant.notFound'));
        }

        return view('admin/tenants/edit', [
            'title'      => lang('Tenant.editTitle') . ' — ' . $data['tenant']['name'],
            'tenant'     => $data['tenant'],
            'owner'      => $data['owner'],
            'baseDomain' => config(TenantConfig::class)->baseDomain,
            'errors'     => session()->getFlashdata('errors') ?? [],
        ]);
    }

    public function update(string $uuid): RedirectResponse
    {
        $data = (new TenantService())->findWithStatsByUuid($uuid);
        if ($data === null) {
            throw PageNotFoundException::forPageNotFound(lang('Tenant.notFound'));
        }

        $actorId = (int) session()->get('auth_user_id');
        $result  = (new TenantService())->updateTenant((int) $data['tenant']['id'], $this->request->getPost(), $actorId);

        if (! $result['ok']) {
            return redirect()->back()
                ->withInput()
                ->with('errors', $result['errors'] ?? [])
                ->with('error', $result['errors']['general'] ?? 'Periksa kembali data yang dimasukkan.');
        }

        return redirect()->to('/admin/tenants/' . $uuid)
            ->with('success', lang('Tenant.updatedSuccess'));
    }

    public function updateStatus(string $uuid): RedirectResponse
    {
        $data = (new TenantService())->findWithStatsByUuid($uuid);
        if ($data === null) {
            throw PageNotFoundException::forPageNotFound(lang('Tenant.notFound'));
        }

        $actorId = (int) session()->get('auth_user_id');
        $status  = (string) $this->request->getPost('status');

        $result = (new TenantService())->updateStatus((int) $data['tenant']['id'], $status, $actorId);
        if (! $result['ok']) {
            return redirect()->back()->with('error', $result['error'] ?? 'Gagal mengubah status.');
        }

        return redirect()->to('/admin/tenants/' . $uuid)
            ->with('success', lang('Tenant.statusUpdated'));
    }

    public function resetOwnerPassword(string $uuid): RedirectResponse
    {
        $data = (new TenantService())->findWithStatsByUuid($uuid);
        if ($data === null) {
            throw PageNotFoundException::forPageNotFound(lang('Tenant.notFound'));
        }

        $actorId = (int) session()->get('auth_user_id');
        $result  = (new TenantService())->resetOwnerPassword((int) $data['tenant']['id'], $actorId);

        if (! $result['ok']) {
            return redirect()->back()->with('error', $result['error'] ?? 'Gagal mereset password Owner.');
        }

        return redirect()->to('/admin/tenants/' . $uuid)
            ->with('temp_password', $result['temporary_password'])
            ->with('success', lang('Tenant.ownerPasswordReset'));
    }

    public function impersonate(string $uuid): RedirectResponse
    {
        $data = (new TenantService())->findWithStatsByUuid($uuid);
        if ($data === null) {
            throw PageNotFoundException::forPageNotFound(lang('Tenant.notFound'));
        }

        $tenant = $data['tenant'];
        $owner  = $data['owner'];

        if (($tenant['status'] ?? '') !== TenantStatus::ACTIVE) {
            return redirect()->back()->with('error', 'Hanya tenant berstatus Aktif yang dapat di-impersonate.');
        }

        if ($owner === null || (int) ($owner['is_active'] ?? 0) !== 1) {
            return redirect()->back()->with('error', 'Akun Owner tenant tidak ditemukan atau tidak aktif.');
        }

        $superId   = (int) session()->get('auth_user_id');
        $superName = (string) session()->get('auth_user_name');

        (new ActivityLogger())->log(
            'auth.impersonate_start',
            'tenant',
            (int) $tenant['id'],
            [
                'owner_id'         => (int) $owner['id'],
                'owner_email'      => (string) $owner['email'],
                'super_admin_id'   => $superId,
                'super_admin_name' => $superName,
            ],
            (int) $tenant['id'],
            $superId
        );

        $token = bin2hex(random_bytes(24));
        Services::cache()->save('impersonate_handoff_' . $token, [
            'tenant_id'        => (int) $tenant['id'],
            'subdomain'        => (string) $tenant['subdomain'],
            'owner_id'         => (int) $owner['id'],
            'super_admin_id'   => $superId,
            'super_admin_name' => $superName,
            'super_admin_session_version' => session()->get('auth_session_version'),
        ], 60);

        $tenantCfg = config(TenantConfig::class);
        $uri       = $this->request->getUri();
        $scheme    = $uri->getScheme() === 'https' ? 'https' : 'http';
        $port      = $uri->getPort();
        $portPart  = ($port !== null && $port !== 80 && $port !== 443) ? ':' . $port : '';

        $targetUrl = $scheme . '://' . $tenant['subdomain'] . '.' . $tenantCfg->baseDomain . $portPart . '/impersonate/enter?token=' . $token;

        return redirect()->to($targetUrl);
    }
}
