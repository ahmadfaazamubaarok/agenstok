<?php

namespace App\Controllers;

use App\Libraries\CategoryService;
use App\Libraries\ProductService;
use App\Libraries\UnitService;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\RedirectResponse;

class ProductController extends BaseController
{
    public function index(): string
    {
        helper('format');

        $search     = (string) ($this->request->getGet('q') ?? '');
        $categoryId = (int) ($this->request->getGet('category_id') ?? 0);
        $archive    = (string) ($this->request->getGet('archive') ?? 'active');
        $sort       = (string) ($this->request->getGet('sort') ?? 'name_asc');

        $perPage    = $this->resolvePerPage();

        $service = new ProductService();
        $result  = $service->list($search, $categoryId > 0 ? $categoryId : null, $archive, $sort, $perPage);

        return view('products/index', [
            'title'      => lang('Catalog.productsTitle'),
            'products'   => $result['items'],
            'pager'      => $result['pager'],
            'perPage'    => $perPage,
            'categories' => (new CategoryService())->list('active'),
            'units'      => (new UnitService())->list('active'),
            'search'     => $search,
            'categoryId' => $categoryId,
            'archive'    => $archive,
            'sort'       => $sort,
            'defaultSku' => $service->suggestSku(),
            'errors'     => session()->getFlashdata('errors') ?? [],
        ]);
    }

    public function new(): string
    {
        return view('products/new', [
            'title'      => lang('Catalog.productCreateTitle'),
            'categories' => (new CategoryService())->list('active'),
            'units'      => (new UnitService())->list('active'),
            'defaultSku' => (new ProductService())->suggestSku(),
            'errors'     => session()->getFlashdata('errors') ?? [],
        ]);
    }

    public function create(): RedirectResponse
    {
        $actorId = (int) session()->get('auth_user_id');
        $result  = (new ProductService())->create($this->request->getPost(), $actorId);

        if (! $result['ok']) {
            return redirect()->back()
                ->withInput()
                ->with('errors', $result['errors'] ?? [])
                ->with('error', $result['errors']['general'] ?? 'Periksa kembali data produk.');
        }

        $product = (new \App\Models\ProductModel())->find((int) $result['id']);

        return redirect()->to('/products/' . ($product['uuid'] ?? ''))
            ->with('success', lang('Catalog.productCreated'));
    }

    public function show(string $uuid): string
    {
        helper('format');

        $product = (new \App\Models\ProductModel())->findByUuid($uuid);
        $detail  = $product !== null ? (new ProductService())->detail((int) $product['id']) : null;
        if ($detail === null) {
            throw PageNotFoundException::forPageNotFound(lang('Catalog.productNotFound'));
        }

        return view('products/show', [
            'title'      => $detail['product']['name'],
            'product'    => $detail['product'],
            'stocks'     => $detail['stocks'],
            'totalStock' => $detail['total_stock'],
            'movements'  => $detail['movements'],
            'unitLocked' => $detail['unit_locked'],
            'categories' => (new CategoryService())->list('active'),
            'units'      => (new UnitService())->list('active'),
        ]);
    }

    public function edit(string $uuid): string
    {
        $product = (new \App\Models\ProductModel())->findByUuid($uuid);
        $detail  = $product !== null ? (new ProductService())->detail((int) $product['id']) : null;
        if ($detail === null) {
            throw PageNotFoundException::forPageNotFound(lang('Catalog.productNotFound'));
        }

        return view('products/edit', [
            'title'      => lang('Catalog.productEditTitle'),
            'product'    => $detail['product'],
            'unitLocked' => $detail['unit_locked'],
            'categories' => (new CategoryService())->list('active'),
            'units'      => (new UnitService())->list('active'),
            'errors'     => session()->getFlashdata('errors') ?? [],
        ]);
    }

    public function update(string $uuid): RedirectResponse
    {
        $product = (new \App\Models\ProductModel())->findByUuid($uuid);
        if ($product === null) {
            throw PageNotFoundException::forPageNotFound(lang('Catalog.productNotFound'));
        }

        $actorId = (int) session()->get('auth_user_id');
        $result  = (new ProductService())->update((int) $product['id'], $this->request->getPost(), $actorId);

        if (! $result['ok']) {
            if (($result['errors']['general'] ?? '') === lang('Catalog.productNotFound')) {
                throw PageNotFoundException::forPageNotFound(lang('Catalog.productNotFound'));
            }

            return redirect()->back()
                ->withInput()
                ->with('errors', $result['errors'] ?? [])
                ->with('error', $result['errors']['general'] ?? 'Periksa kembali data produk.');
        }

        return redirect()->to('/products/' . $uuid)
            ->with('success', lang('Catalog.productUpdated'));
    }

    public function archive(string $uuid): RedirectResponse
    {
        $product = (new \App\Models\ProductModel())->findByUuid($uuid);
        if ($product === null) {
            throw PageNotFoundException::forPageNotFound(lang('Catalog.productNotFound'));
        }

        $actorId = (int) session()->get('auth_user_id');
        $result  = (new ProductService())->archive((int) $product['id'], $actorId);

        if (! $result['ok']) {
            if (($result['error'] ?? '') === lang('Catalog.productNotFound')) {
                throw PageNotFoundException::forPageNotFound(lang('Catalog.productNotFound'));
            }

            return redirect()->back()->with('error', $result['error'] ?? 'Gagal mengarsipkan produk.');
        }

        return redirect()->to('/products/' . $uuid)->with('success', lang('Catalog.productArchived'));
    }

    public function restore(string $uuid): RedirectResponse
    {
        $product = (new \App\Models\ProductModel())->findByUuid($uuid);
        if ($product === null) {
            throw PageNotFoundException::forPageNotFound(lang('Catalog.productNotFound'));
        }

        $actorId = (int) session()->get('auth_user_id');
        $result  = (new ProductService())->restore((int) $product['id'], $actorId);

        if (! $result['ok']) {
            if (($result['error'] ?? '') === lang('Catalog.productNotFound')) {
                throw PageNotFoundException::forPageNotFound(lang('Catalog.productNotFound'));
            }

            return redirect()->back()->with('error', $result['error'] ?? 'Gagal mengaktifkan produk.');
        }

        return redirect()->to('/products/' . $uuid)->with('success', lang('Catalog.productRestored'));
    }
}
