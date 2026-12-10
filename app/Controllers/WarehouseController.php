<?php

namespace App\Controllers;

use App\Libraries\WarehouseService;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\RedirectResponse;

class WarehouseController extends BaseController
{
    public function index(): string
    {
        helper('format');

        $search  = (string) ($this->request->getGet('q') ?? '');
        $archive = (string) ($this->request->getGet('archive') ?? 'active');
        $perPage = $this->resolvePerPage();
        $service = new WarehouseService();
        $result  = $service->list($search, $archive, $perPage);

        return view('warehouses/index', [
            'title'       => lang('Catalog.warehousesTitle'),
            'warehouses'  => $result['items'],
            'pager'       => $result['pager'],
            'perPage'     => $perPage,
            'search'      => $search,
            'archive'     => $archive,
            'defaultCode' => $service->suggestCode(),
            'errors'      => session()->getFlashdata('errors') ?? [],
        ]);
    }

    public function new(): string
    {
        return view('warehouses/new', [
            'title'       => lang('Catalog.warehouseCreateTitle'),
            'defaultCode' => (new WarehouseService())->suggestCode(),
            'errors'      => session()->getFlashdata('errors') ?? [],
        ]);
    }

    public function create(): RedirectResponse
    {
        $actorId = (int) session()->get('auth_user_id');
        $result  = (new WarehouseService())->create($this->request->getPost(), $actorId);

        if (! $result['ok']) {
            return redirect()->back()
                ->withInput()
                ->with('errors', $result['errors'] ?? [])
                ->with('error', $result['errors']['general'] ?? 'Periksa kembali data gudang.');
        }

        $wh = (new \App\Models\WarehouseModel())->find((int) $result['id']);

        return redirect()->to('/warehouses/' . ($wh['uuid'] ?? ''))
            ->with('success', lang('Catalog.warehouseCreated'));
    }

    public function show(string $uuid): string
    {
        helper('format');

        $wh     = (new \App\Models\WarehouseModel())->findByUuid($uuid);
        $detail = $wh !== null ? (new WarehouseService())->detail((int) $wh['id']) : null;
        if ($detail === null) {
            throw PageNotFoundException::forPageNotFound(lang('Catalog.warehouseNotFound'));
        }

        return view('warehouses/show', [
            'title'               => $detail['warehouse']['name'],
            'warehouse'           => $detail['warehouse'],
            'stocks'              => $detail['stocks'],
            'recentTransactions'  => $detail['recent_transactions'],
            'assignedAdmins'      => $detail['assigned_admins'],
        ]);
    }

    public function edit(string $uuid): string
    {
        $wh     = (new \App\Models\WarehouseModel())->findByUuid($uuid);
        $detail = $wh !== null ? (new WarehouseService())->detail((int) $wh['id']) : null;
        if ($detail === null) {
            throw PageNotFoundException::forPageNotFound(lang('Catalog.warehouseNotFound'));
        }

        return view('warehouses/edit', [
            'title'     => lang('Catalog.warehouseEditTitle'),
            'warehouse' => $detail['warehouse'],
            'errors'    => session()->getFlashdata('errors') ?? [],
        ]);
    }

    public function update(string $uuid): RedirectResponse
    {
        $wh = (new \App\Models\WarehouseModel())->findByUuid($uuid);
        if ($wh === null) {
            throw PageNotFoundException::forPageNotFound(lang('Catalog.warehouseNotFound'));
        }

        $actorId = (int) session()->get('auth_user_id');
        $result  = (new WarehouseService())->update((int) $wh['id'], $this->request->getPost(), $actorId);

        if (! $result['ok']) {
            if (($result['errors']['general'] ?? '') === lang('Catalog.warehouseNotFound')) {
                throw PageNotFoundException::forPageNotFound(lang('Catalog.warehouseNotFound'));
            }

            return redirect()->back()
                ->withInput()
                ->with('errors', $result['errors'] ?? [])
                ->with('error', $result['errors']['general'] ?? 'Periksa kembali data gudang.');
        }

        return redirect()->to('/warehouses/' . $uuid)
            ->with('success', lang('Catalog.warehouseUpdated'));
    }

    public function archive(string $uuid): RedirectResponse
    {
        $wh = (new \App\Models\WarehouseModel())->findByUuid($uuid);
        if ($wh === null) {
            throw PageNotFoundException::forPageNotFound(lang('Catalog.warehouseNotFound'));
        }

        $actorId = (int) session()->get('auth_user_id');
        $result  = (new WarehouseService())->archive((int) $wh['id'], $actorId);

        if (! $result['ok']) {
            if (($result['error'] ?? '') === lang('Catalog.warehouseNotFound')) {
                throw PageNotFoundException::forPageNotFound(lang('Catalog.warehouseNotFound'));
            }

            return redirect()->back()->with('error', $result['error'] ?? 'Gagal mengarsipkan gudang.');
        }

        return redirect()->to('/warehouses/' . $uuid)->with('success', lang('Catalog.warehouseArchived'));
    }

    public function restore(string $uuid): RedirectResponse
    {
        $wh = (new \App\Models\WarehouseModel())->findByUuid($uuid);
        if ($wh === null) {
            throw PageNotFoundException::forPageNotFound(lang('Catalog.warehouseNotFound'));
        }

        $actorId = (int) session()->get('auth_user_id');
        $result  = (new WarehouseService())->restore((int) $wh['id'], $actorId);

        if (! $result['ok']) {
            if (($result['error'] ?? '') === lang('Catalog.warehouseNotFound')) {
                throw PageNotFoundException::forPageNotFound(lang('Catalog.warehouseNotFound'));
            }

            return redirect()->back()->with('error', $result['error'] ?? 'Gagal mengaktifkan gudang.');
        }

        return redirect()->to('/warehouses/' . $uuid)->with('success', lang('Catalog.warehouseRestored'));
    }
}
