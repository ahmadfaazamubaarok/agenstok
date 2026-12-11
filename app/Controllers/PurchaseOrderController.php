<?php

namespace App\Controllers;

use App\Enums\PermissionKey;
use App\Enums\UserRole;
use App\Libraries\PermissionService;
use App\Libraries\PurchaseOrderService;
use App\Libraries\TenantContext;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\RedirectResponse;

class PurchaseOrderController extends BaseController
{
    public function index(): string
    {
        helper('format');

        $userId = (int) session()->get('auth_user_id');
        $status = (string) ($this->request->getGet('status') ?? 'open');
        $orders = (new PurchaseOrderService())->list($userId, (int) TenantContext::id(), $status);

        return view('purchase_orders/index', [
            'title'  => 'Pesanan Pembelian',
            'orders' => $orders,
            'status' => $status,
        ]);
    }

    public function show(string $uuid): string
    {
        helper('format');

        $userId = (int) session()->get('auth_user_id');
        $po     = (new PurchaseOrderService())->findByUuid($userId, (int) TenantContext::id(), $uuid);
        if ($po === null) {
            throw PageNotFoundException::forPageNotFound('Pesanan tidak ditemukan.');
        }

        $isOpen = in_array($po['status'], PurchaseOrderService::OPEN_STATUSES, true);

        return view('purchase_orders/show', [
            'title'      => $po['po_no'],
            'po'         => $po,
            'canReceive' => $isOpen && (new PermissionService())->hasPermission($userId, PermissionKey::STOCK_IN),
            'canCancel'  => $isOpen && session()->get('auth_role') === UserRole::OWNER,
        ]);
    }

    public function receive(string $uuid): RedirectResponse
    {
        $received = $this->request->getPost('received');
        $res      = (new PurchaseOrderService())->receive(
            (int) session()->get('auth_user_id'),
            (int) TenantContext::id(),
            $uuid,
            is_array($received) ? $received : [],
            (string) ($this->request->getPost('notes') ?? '')
        );

        if (! $res['ok']) {
            return redirect()->back()->withInput()->with('error', $res['error']);
        }

        $label = $res['status'] === PurchaseOrderService::STATUS_RECEIVED ? 'Semua barang diterima' : 'Barang diterima sebagian';

        return redirect()->to('/purchase-orders/' . $uuid)
            ->with('success', $label . '. Stok masuk tercatat (' . $res['transaction_no'] . ').');
    }

    public function cancel(string $uuid): RedirectResponse
    {
        $res = (new PurchaseOrderService())->cancel(
            (int) session()->get('auth_user_id'),
            (int) TenantContext::id(),
            $uuid,
            (string) ($this->request->getPost('reason') ?? '')
        );

        if (! $res['ok']) {
            return redirect()->back()->with('error', $res['error']);
        }

        return redirect()->to('/purchase-orders/' . $uuid)->with('success', 'Pesanan dibatalkan.');
    }
}
