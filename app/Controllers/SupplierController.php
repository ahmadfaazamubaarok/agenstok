<?php

namespace App\Controllers;

use App\Libraries\SupplierMessageService;
use App\Libraries\SupplierService;
use App\Libraries\TenantContext;
use App\Libraries\WhatsAppGateway;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\RedirectResponse;
use Config\Database;

/**
 * Kelola supplier (owner): data kontak, nomor WhatsApp, lead time, produk yang dipasok,
 * dan percakapan WhatsApp dengan agen.
 */
class SupplierController extends BaseController
{
    public function index(): string
    {
        helper('format');
        $tenantId = (int) TenantContext::id();
        $archive  = (string) ($this->request->getGet('archive') ?? 'active');
        $search   = (string) ($this->request->getGet('q') ?? '');

        return view('suppliers/index', [
            'title'     => 'Supplier',
            'suppliers' => (new SupplierService())->list($tenantId, $archive, $search),
            'archive'   => $archive,
            'search'    => $search,
            'products'  => $this->productOptions($tenantId),
            'errors'    => session()->getFlashdata('errors') ?? [],
        ]);
    }

    public function create(): RedirectResponse
    {
        $tenantId = (int) TenantContext::id();
        $res      = (new SupplierService())->create($tenantId, $this->request->getPost(), (int) session()->get('auth_user_id'));
        if (! $res['ok']) {
            return redirect()->back()->withInput()->with('errors', $res['errors'])->with('error', reset($res['errors']) ?: 'Gagal menambah supplier.');
        }

        return redirect()->to('/suppliers/' . $res['uuid'])->with('success', 'Supplier ditambahkan.');
    }

    public function show(string $uuid): string
    {
        helper('format');
        $tenantId = (int) TenantContext::id();
        $svc      = new SupplierService();
        $supplier = $this->findOr404($svc, $tenantId, $uuid);
        $msgs     = new SupplierMessageService();
        $msgs->markRead($tenantId, (int) $supplier['id']);

        $orders = Database::connect()->table('purchase_orders po')
            ->select('po.uuid, po.po_no, po.status, po.total_estimate, po.created_at, w.name AS warehouse_name')
            ->join('warehouses w', 'w.tenant_id = po.tenant_id AND w.id = po.warehouse_id')
            ->where('po.tenant_id', $tenantId)
            ->where('po.supplier_id', (int) $supplier['id'])
            ->orderBy('po.created_at', 'DESC')
            ->get(10)
            ->getResultArray();

        return view('suppliers/show', [
            'title'    => $supplier['name'],
            'supplier' => $supplier,
            'products' => $svc->products($tenantId, (int) $supplier['id']),
            'orders'   => $orders,
            'thread'   => $msgs->thread($tenantId, (int) $supplier['id']),
            'waStatus' => (new WhatsAppGateway())->status($tenantId),
        ]);
    }

    public function edit(string $uuid): string
    {
        $tenantId = (int) TenantContext::id();
        $supplier = $this->findOr404(new SupplierService(), $tenantId, $uuid);

        return view('suppliers/edit', [
            'title'    => 'Ubah Supplier',
            'supplier' => $supplier,
            'products' => $this->productOptions($tenantId),
            'errors'   => session()->getFlashdata('errors') ?? [],
        ]);
    }

    public function update(string $uuid): RedirectResponse
    {
        $tenantId = (int) TenantContext::id();
        $svc      = new SupplierService();
        $supplier = $this->findOr404($svc, $tenantId, $uuid);
        $input    = $this->request->getPost();
        // Kotak centang produk selalu dikirim (input tersembunyi) agar centang yang dilepas ikut tersimpan.
        if (isset($input['product_ids_present']) && ! isset($input['product_ids'])) {
            $input['product_ids'] = [];
        }
        $res = $svc->update($tenantId, (int) $supplier['id'], $input, (int) session()->get('auth_user_id'));
        if (! $res['ok']) {
            return redirect()->back()->withInput()->with('errors', $res['errors'])->with('error', reset($res['errors']) ?: 'Gagal menyimpan supplier.');
        }

        return redirect()->to('/suppliers/' . $uuid)->with('success', 'Supplier diperbarui.');
    }

    public function archive(string $uuid): RedirectResponse
    {
        return $this->toggleArchive($uuid, true);
    }

    public function restore(string $uuid): RedirectResponse
    {
        return $this->toggleArchive($uuid, false);
    }

    /** Kirim pesan bebas ke supplier (disetujui pengguna dengan menekan tombol kirim). */
    public function sendWhatsApp(string $uuid): RedirectResponse
    {
        $tenantId = (int) TenantContext::id();
        $supplier = $this->findOr404(new SupplierService(), $tenantId, $uuid);
        $res      = (new SupplierMessageService())->send(
            (int) session()->get('auth_user_id'),
            $tenantId,
            (int) $supplier['id'],
            (string) ($this->request->getPost('message') ?? '')
        );

        return $this->afterSend($res, '/suppliers/' . $uuid);
    }

    /**
     * @param array<string, mixed> $res
     */
    private function afterSend(array $res, string $back): RedirectResponse
    {
        if (! $res['ok']) {
            return redirect()->to($back)->withInput()->with('error', $res['error']);
        }
        $redirect = redirect()->to($back)->with('success', $res['message']);
        if (($res['mode'] ?? '') === 'link') {
            $redirect->with('wa_link', $res['link']);
        }

        return $redirect;
    }

    private function toggleArchive(string $uuid, bool $archived): RedirectResponse
    {
        $tenantId = (int) TenantContext::id();
        $svc      = new SupplierService();
        $supplier = $this->findOr404($svc, $tenantId, $uuid);
        $svc->setArchived($tenantId, (int) $supplier['id'], $archived, (int) session()->get('auth_user_id'));

        return redirect()->to('/suppliers')->with('success', $archived ? 'Supplier diarsipkan.' : 'Supplier diaktifkan kembali.');
    }

    /**
     * @return array<string, mixed>
     */
    private function findOr404(SupplierService $svc, int $tenantId, string $uuid): array
    {
        $supplier = $svc->findByUuid($tenantId, $uuid);
        if ($supplier === null) {
            throw PageNotFoundException::forPageNotFound('Supplier tidak ditemukan.');
        }

        return $supplier;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function productOptions(int $tenantId): array
    {
        return Database::connect()->table('products p')
            ->select('p.id, p.sku, p.name, p.default_supplier_id, s.name AS supplier_name')
            ->join('suppliers s', 's.id = p.default_supplier_id', 'left')
            ->where('p.tenant_id', $tenantId)
            ->where('p.archived_at IS NULL', null, false)
            ->orderBy('p.name', 'ASC')
            ->get()
            ->getResultArray();
    }
}
