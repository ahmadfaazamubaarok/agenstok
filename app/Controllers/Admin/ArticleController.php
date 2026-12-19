<?php

namespace App\Controllers\Admin;

use App\Controllers\BaseController;
use App\Libraries\ArticleImageService;
use App\Libraries\ArticleRenderer;
use App\Libraries\ArticleService;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\HTTP\ResponseInterface;

class ArticleController extends BaseController
{
    public function index(): string
    {
        helper('format');

        $search       = (string) ($this->request->getGet('q') ?? '');
        $status       = (string) ($this->request->getGet('status') ?? '');
        $categoryUuid = (string) ($this->request->getGet('category') ?? '');
        $perPage      = $this->resolvePerPage();

        $service    = new ArticleService();
        $result     = $service->listAdminArticles($search, $status, $categoryUuid, $perPage);
        $categories = $service->listAllCategories();

        return view('admin/articles/index', [
            'title'        => 'Manajemen Artikel & Dokumentasi',
            'articles'     => $result['items'],
            'pager'        => $result['pager'],
            'counts'       => $result['counts'],
            'categories'   => $categories,
            'perPage'      => $perPage,
            'search'       => $search,
            'status'       => $status,
            'categoryUuid' => $categoryUuid,
            'publicDocsUrl'=> $this->buildPublicDocsUrl(),
        ]);
    }

    public function new(): string
    {
        $categories = (new ArticleService())->listAllCategories();

        return view('admin/articles/form', [
            'title'         => 'Tulis Artikel Baru',
            'mode'          => 'create',
            'article'       => null,
            'categories'    => $categories,
            'errors'        => session()->getFlashdata('errors') ?? [],
            'publicDocsUrl' => $this->buildPublicDocsUrl(),
        ]);
    }

    public function create(): RedirectResponse
    {
        $actorId = (int) session()->get('auth_user_id');
        $input   = $this->request->getPost();

        $result = (new ArticleService())->saveArticle($input, $actorId);
        if (! $result['ok']) {
            return redirect()->back()
                ->withInput()
                ->with('errors', $result['errors'] ?? [])
                ->with('error', 'Periksa kembali isi artikel.');
        }

        return redirect()->to('/admin/articles/' . $result['uuid'] . '/edit')
            ->with('success', 'Artikel berhasil disimpan.');
    }

    public function edit(string $uuid): string
    {
        $service = new ArticleService();
        $article = $service->findByUuid($uuid);
        if ($article === null) {
            throw PageNotFoundException::forPageNotFound('Artikel tidak ditemukan.');
        }

        $catUuid = '';
        $categories = $service->listAllCategories();
        foreach ($categories as $cat) {
            if ((int) $cat['id'] === (int) ($article['category_id'] ?? 0)) {
                $catUuid = (string) $cat['uuid'];
                break;
            }
        }
        $article['category_uuid'] = $catUuid;
        $article['editor_html']   = (new ArticleRenderer())->toEditorHtml((string) ($article['content'] ?? ''));

        return view('admin/articles/form', [
            'title'         => 'Edit Artikel — ' . $article['title'],
            'mode'          => 'edit',
            'article'       => $article,
            'categories'    => $categories,
            'errors'        => session()->getFlashdata('errors') ?? [],
            'publicDocsUrl' => $this->buildPublicDocsUrl(),
        ]);
    }

    public function update(string $uuid): RedirectResponse
    {
        $service = new ArticleService();
        $article = $service->findByUuid($uuid);
        if ($article === null) {
            throw PageNotFoundException::forPageNotFound('Artikel tidak ditemukan.');
        }

        $actorId = (int) session()->get('auth_user_id');
        $input   = $this->request->getPost();

        $result = $service->saveArticle($input, $actorId, (int) $article['id']);
        if (! $result['ok']) {
            return redirect()->back()
                ->withInput()
                ->with('errors', $result['errors'] ?? [])
                ->with('error', 'Periksa kembali isi artikel.');
        }

        return redirect()->to('/admin/articles/' . $uuid . '/edit')
            ->with('success', 'Perubahan artikel berhasil disimpan.');
    }

    public function updateStatus(string $uuid): RedirectResponse
    {
        $status  = (string) $this->request->getPost('status');
        $actorId = (int) session()->get('auth_user_id');

        $updated = (new ArticleService())->updateStatus($uuid, $status, $actorId);
        if ($updated === null) {
            return redirect()->back()->with('error', 'Artikel atau status tidak valid.');
        }

        $labels = [
            ArticleService::STATUS_PUBLISHED => 'Artikel berhasil diterbitkan.',
            ArticleService::STATUS_DRAFT     => 'Artikel dikembalikan ke draf.',
            ArticleService::STATUS_ARCHIVED  => 'Artikel berhasil diarsipkan.',
        ];

        return redirect()->back()->with('success', $labels[$status] ?? 'Status artikel diperbarui.');
    }

    /**
     * Endpoint upload gambar artikel ke disk (bukan database).
     */
    public function uploadImage(): ResponseInterface
    {
        $file = $this->request->getFile('image');
        if ($file === null) {
            return $this->response->setStatusCode(400)->setJSON([
                'ok'    => false,
                'error' => 'Tidak ada file gambar yang dikirim.',
                'csrf'  => ['name' => csrf_token(), 'hash' => csrf_hash()],
            ]);
        }

        $res         = (new ArticleImageService())->store($file);
        $res['csrf'] = ['name' => csrf_token(), 'hash' => csrf_hash()];

        return $this->response
            ->setStatusCode($res['ok'] ? 200 : 422)
            ->setJSON($res);
    }

    /**
     * Preview Markdown server-side agar pratinjau di editor 100% identik dengan halaman /docs.
     */
    public function preview(): ResponseInterface
    {
        $markdown = (string) ($this->request->getPost('content') ?? '');
        $rendered = (new ArticleRenderer())->render($markdown);

        return $this->response->setJSON([
            'ok'              => true,
            'html'            => $rendered['html'],
            'toc'             => $rendered['toc'],
            'reading_minutes' => $rendered['reading_minutes'],
            'csrf'            => ['name' => csrf_token(), 'hash' => csrf_hash()],
        ]);
    }

    // ------------------------------------------------------------------
    // CATEGORIES
    // ------------------------------------------------------------------

    public function categories(): string
    {
        $categories = (new ArticleService())->listAllCategories();

        return view('admin/articles/categories', [
            'title'      => 'Kategori Dokumentasi',
            'categories' => $categories,
            'errors'     => session()->getFlashdata('errors') ?? [],
        ]);
    }

    public function createCategory(): RedirectResponse
    {
        $res = (new ArticleService())->saveCategory($this->request->getPost());
        if (! $res['ok']) {
            return redirect()->back()
                ->withInput()
                ->with('errors', $res['errors'] ?? [])
                ->with('error', 'Periksa kembali data kategori.');
        }

        return redirect()->to('/admin/article-categories')
            ->with('success', 'Kategori dokumentasi berhasil ditambahkan.');
    }

    public function updateCategory(string $uuid): RedirectResponse
    {
        $model = new \App\Models\ArticleCategoryModel();
        $cat   = $model->findByUuid($uuid);
        if ($cat === null) {
            throw PageNotFoundException::forPageNotFound('Kategori tidak ditemukan.');
        }

        $res = (new ArticleService())->saveCategory($this->request->getPost(), (int) $cat['id']);
        if (! $res['ok']) {
            return redirect()->back()
                ->withInput()
                ->with('errors', $res['errors'] ?? [])
                ->with('error', 'Periksa kembali data kategori.');
        }

        return redirect()->to('/admin/article-categories')
            ->with('success', 'Kategori berhasil diperbarui.');
    }

    public function toggleCategory(string $uuid): RedirectResponse
    {
        $cat = (new ArticleService())->toggleCategory($uuid);
        if ($cat === null) {
            return redirect()->back()->with('error', 'Kategori tidak ditemukan.');
        }

        $msg = (int) $cat['is_active'] === 1 ? 'Kategori diaktifkan kembali.' : 'Kategori dinonaktifkan.';

        return redirect()->to('/admin/article-categories')->with('success', $msg);
    }

    private function buildPublicDocsUrl(): string
    {
        $tenantCfg = config(\Config\Tenant::class);
        $uri       = $this->request->getUri();
        $port      = $uri->getPort();
        $scheme    = $uri->getScheme() ?: 'http';
        $portPart  = ($port !== null && $port !== 80 && $port !== 443) ? ':' . $port : '';

        return $scheme . '://' . $tenantCfg->baseDomain . $portPart . '/docs';
    }
}
