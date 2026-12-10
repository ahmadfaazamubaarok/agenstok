<?php

namespace App\Controllers;

use App\Libraries\CategoryService;
use App\Models\CategoryModel;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\RedirectResponse;

class CategoryController extends BaseController
{
    public function index(): string
    {
        helper('format');

        $archive = (string) ($this->request->getGet('archive') ?? 'active');

        return view('categories/index', [
            'title'      => lang('Catalog.categoriesTitle'),
            'categories' => (new CategoryService())->list($archive),
            'archive'    => $archive,
            'errors'     => session()->getFlashdata('errors') ?? [],
        ]);
    }

    public function create(): RedirectResponse
    {
        $actorId = (int) session()->get('auth_user_id');
        $result  = (new CategoryService())->create($this->request->getPost(), $actorId);

        if (! $result['ok']) {
            return redirect()->back()
                ->withInput()
                ->with('errors', $result['errors'] ?? [])
                ->with('error', $result['errors']['name'] ?? 'Gagal menambahkan kategori.');
        }

        return redirect()->to('/categories')->with('success', lang('Catalog.categoryCreated'));
    }

    public function edit(string $uuid): string
    {
        $category = (new CategoryModel())->findByUuid($uuid);
        if (! is_array($category)) {
            throw PageNotFoundException::forPageNotFound(lang('Catalog.categoryNotFound'));
        }

        return view('categories/edit', [
            'title'    => 'Ubah Kategori',
            'category' => $category,
            'errors'   => session()->getFlashdata('errors') ?? [],
        ]);
    }

    public function update(string $uuid): RedirectResponse
    {
        $category = (new CategoryModel())->findByUuid($uuid);
        if (! is_array($category)) {
            throw PageNotFoundException::forPageNotFound(lang('Catalog.categoryNotFound'));
        }

        $actorId = (int) session()->get('auth_user_id');
        $result  = (new CategoryService())->update((int) $category['id'], $this->request->getPost(), $actorId);

        if (! $result['ok']) {
            if (($result['errors']['general'] ?? '') === lang('Catalog.categoryNotFound')) {
                throw PageNotFoundException::forPageNotFound(lang('Catalog.categoryNotFound'));
            }

            return redirect()->back()
                ->withInput()
                ->with('errors', $result['errors'] ?? [])
                ->with('error', $result['errors']['name'] ?? 'Gagal memperbarui kategori.');
        }

        return redirect()->to('/categories')->with('success', lang('Catalog.categoryUpdated'));
    }

    public function archive(string $uuid): RedirectResponse
    {
        $category = (new CategoryModel())->findByUuid($uuid);
        if (! is_array($category)) {
            throw PageNotFoundException::forPageNotFound(lang('Catalog.categoryNotFound'));
        }

        $actorId = (int) session()->get('auth_user_id');
        $result  = (new CategoryService())->archive((int) $category['id'], $actorId);

        if (! $result['ok']) {
            if (($result['error'] ?? '') === lang('Catalog.categoryNotFound')) {
                throw PageNotFoundException::forPageNotFound(lang('Catalog.categoryNotFound'));
            }

            return redirect()->back()->with('error', $result['error'] ?? 'Gagal mengarsipkan kategori.');
        }

        return redirect()->to('/categories')->with('success', lang('Catalog.categoryArchived'));
    }

    public function restore(string $uuid): RedirectResponse
    {
        $category = (new CategoryModel())->findByUuid($uuid);
        if (! is_array($category)) {
            throw PageNotFoundException::forPageNotFound(lang('Catalog.categoryNotFound'));
        }

        $actorId = (int) session()->get('auth_user_id');
        $result  = (new CategoryService())->restore((int) $category['id'], $actorId);

        if (! $result['ok']) {
            throw PageNotFoundException::forPageNotFound(lang('Catalog.categoryNotFound'));
        }

        return redirect()->to('/categories')->with('success', lang('Catalog.categoryRestored'));
    }
}
