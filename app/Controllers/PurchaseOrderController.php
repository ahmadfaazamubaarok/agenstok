<?php

namespace App\Controllers;

use App\Enums\PermissionKey;
use App\Enums\UserRole;
use App\Libraries\PermissionService;
use App\Libraries\PurchaseOrderService;
use App\Libraries\SupplierMessageService;
use App\Libraries\SupplierService;
use App\Libraries\TenantContext;
use App\Libraries\WhatsAppGateway;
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

        $isOpen   = in_array($po['status'], PurchaseOrderService::OPEN_STATUSES, true);
        $tenantId = (int) TenantContext::id();
        $isOwner  = session()->get('auth_role') === UserRole::OWNER;

        // Supplier & WhatsApp hanya untuk owner (yang berwenang memesan ke supplier).
        $supplierData = [];
        if ($isOwner) {
            $supplierSvc = new SupplierService();
            $supplier    = $po['supplier_id'] !== null ? $supplierSvc->find($tenantId, (int) $po['supplier_id']) : $this->guessSupplier($tenantId, $po);
            $msgSvc      = new SupplierMessageService();
            $msgSvc->markRead($tenantId, null, (int) $po['id']);
            $supplierData = [
                'supplier'        => $supplier,
                'supplierOptions' => $supplierSvc->options($tenantId),
                'thread'          => $msgSvc->thread($tenantId, null, (int) $po['id']),
                'draft'           => $supplier !== null ? SupplierMessageService::draftForPo($po, $supplier, TenantContext::name()) : '',
                'waStatus'        => (new WhatsAppGateway())->status($tenantId),
            ];
        }

        return view('purchase_orders/show', [
            'title'      => $po['po_no'],
            'po'         => $po,
            'canReceive' => $isOpen && (new PermissionService())->hasPermission($userId, PermissionKey::STOCK_IN),
            'canCancel'  => $isOpen && $isOwner,
            'isOwner'    => $isOwner,
        ] + $supplierData);
    }

    /** Pilih/ganti supplier tujuan pesanan (owner). */
    public function setSupplier(string $uuid): RedirectResponse
    {
        $tenantId = (int) TenantContext::id();
        $po       = (new PurchaseOrderService())->findByUuid((int) session()->get('auth_user_id'), $tenantId, $uuid);
        if ($po === null) {
            throw PageNotFoundException::forPageNotFound('Pesanan tidak ditemukan.');
        }
        $supplier = (new SupplierService())->find($tenantId, (int) $this->request->getPost('supplier_id'));
        if ($supplier === null || $supplier['archived_at'] !== null) {
            return redirect()->back()->with('error', 'Pilih supplier yang aktif.');
        }
        \Config\Database::connect()->table('purchase_orders')->where('tenant_id', $tenantId)->where('id', (int) $po['id'])
            ->update(['supplier_id' => (int) $supplier['id'], 'supplier_name' => $supplier['name'], 'updated_at' => gmdate('Y-m-d H:i:s')]);

        return redirect()->to('/purchase-orders/' . $uuid)->with('success', 'Supplier pesanan diatur ke ' . $supplier['name'] . '.');
    }

    /** Kirim pesan PO ke supplier lewat WhatsApp agen (pengguna menyetujui dengan menekan kirim). */
    public function sendWhatsApp(string $uuid): RedirectResponse
    {
        $tenantId = (int) TenantContext::id();
        $po       = (new PurchaseOrderService())->findByUuid((int) session()->get('auth_user_id'), $tenantId, $uuid);
        if ($po === null) {
            throw PageNotFoundException::forPageNotFound('Pesanan tidak ditemukan.');
        }
        $supplierId = (int) ($this->request->getPost('supplier_id') ?: $po['supplier_id']);
        $res        = (new SupplierMessageService())->send(
            (int) session()->get('auth_user_id'),
            $tenantId,
            $supplierId,
            (string) ($this->request->getPost('message') ?? ''),
            (int) $po['id']
        );
        if (! $res['ok']) {
            return redirect()->to('/purchase-orders/' . $uuid)->withInput()->with('error', $res['error']);
        }
        $redirect = redirect()->to('/purchase-orders/' . $uuid)->with('success', $res['message']);
        if (($res['mode'] ?? '') === 'link') {
            $redirect->with('wa_link', $res['link']);
        }

        return $redirect;
    }

    /**
     * Tebak supplier dari supplier utama produk-produk di PO (bila semuanya sama).
     *
     * @param array<string, mixed> $po
     * @return array<string, mixed>|null
     */
    private function guessSupplier(int $tenantId, array $po): ?array
    {
        $ids = array_map(static fn (array $i): int => (int) $i['product_id'], $po['items'] ?? []);
        if ($ids === []) {
            return null;
        }
        $rows = \Config\Database::connect()->table('products')->select('default_supplier_id')->where('tenant_id', $tenantId)->whereIn('id', $ids)->get()->getResultArray();
        $sids = array_values(array_unique(array_map(static fn (array $r) => $r['default_supplier_id'], $rows)));
        if (count($sids) !== 1 || $sids[0] === null) {
            return null;
        }

        return (new SupplierService())->find($tenantId, (int) $sids[0]);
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
