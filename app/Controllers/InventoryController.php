<?php

namespace App\Controllers;

use App\Enums\UserRole;
use App\Libraries\InventoryService;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\RedirectResponse;

class InventoryController extends BaseController
{
    public function index(): string
    {
        helper('format');

        $userId  = (int) session()->get('auth_user_id');
        $search  = (string) ($this->request->getGet('q') ?? '');
        $page    = max(1, (int) ($this->request->getGet('page') ?? 1));
        $perPage = $this->resolvePerPage();
        $data    = (new InventoryService())->getMatrix($userId, $search, null, $page, $perPage);

        return view('inventory/index', [
            'title'      => 'Inventori Stok',
            'warehouses' => $data['warehouses'],
            'products'   => $data['products'],
            'matrix'     => $data['matrix'],
            'totals'     => $data['totals'],
            'total'      => $data['total'],
            'page'       => $data['page'],
            'perPage'    => $data['per_page'],
            'search'     => $search,
        ]);
    }

    public function warehouse(string $uuid): string
    {
        helper('format');

        $wh = (new \App\Models\WarehouseModel())->findByUuid($uuid);
        if ($wh === null) {
            throw PageNotFoundException::forPageNotFound('Gudang tidak ditemukan.');
        }

        $userId  = (int) session()->get('auth_user_id');
        $search  = (string) ($this->request->getGet('q') ?? '');
        $status  = (string) ($this->request->getGet('status') ?? '');
        $page    = max(1, (int) ($this->request->getGet('page') ?? 1));
        $perPage = $this->resolvePerPage();

        $data = (new InventoryService())->getWarehouseStock($userId, (int) $wh['id'], $search, $status, null, $page, $perPage);
        if ($data === null) {
            throw PageNotFoundException::forPageNotFound('Gudang tidak ditemukan.');
        }

        return view('inventory/warehouse', [
            'title'     => 'Stok Gudang — ' . $data['warehouse']['name'],
            'warehouse' => $data['warehouse'],
            'items'     => $data['items'],
            'total'     => $data['total'],
            'page'      => $data['page'],
            'perPage'   => $data['per_page'],
            'search'    => $search,
            'status'    => $status,
            'isOwner'   => session()->get('auth_role') === UserRole::OWNER,
        ]);
    }

    public function updateMinStock(): RedirectResponse
    {
        $userId      = (int) session()->get('auth_user_id');
        $warehouseId = (int) $this->request->getPost('warehouse_id');
        $productId   = (int) $this->request->getPost('product_id');
        $minStock    = (string) $this->request->getPost('min_stock');

        $result = (new InventoryService())->updateMinStock($userId, $warehouseId, $productId, $minStock);
        if (! $result['ok']) {
            return redirect()->back()->with('error', $result['error'] ?? 'Gagal memperbarui minimum stok.');
        }

        $wh = (new \App\Models\WarehouseModel())->find($warehouseId);

        return redirect()->to('/inventory/warehouse/' . ($wh['uuid'] ?? ''))
            ->with('success', 'Minimum stok berhasil diperbarui.');
    }
}
