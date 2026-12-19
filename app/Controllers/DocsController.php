<?php

namespace App\Controllers;

use App\Libraries\ArticleRenderer;
use App\Libraries\ArticleService;
use CodeIgniter\Exceptions\PageNotFoundException;
use Config\Tenant as TenantConfig;

class DocsController extends BaseController
{
    public function index(): string
    {
        helper('format');

        $search     = trim((string) ($this->request->getGet('q') ?? ''));
        $service    = new ArticleService();
        $categories = $service->getPublicCategories();
        $articles   = $service->listPublicArticles($search, null, 24);
        $navTree    = $service->getDocsNavigation();

        return view('docs/index', [
            'title'            => $search !== '' ? 'Hasil pencarian: ' . $search : 'Dokumentasi & Tutorial',
            'metaDescription'  => 'Pusat dokumentasi, tutorial, dan panduan penggunaan platform manajemen gudang multi-owner Agenstok.',
            'search'           => $search,
            'activeCategory'   => null,
            'categories'       => $categories,
            'articles'         => $articles,
            'navTree'          => $navTree,
            'platformLoginUrl' => $this->platformLoginUrl(),
            'homeUrl'          => $this->landingHomeUrl(),
        ]);
    }

    public function category(string $slug): string
    {
        helper('format');

        $service  = new ArticleService();
        $category = $service->findPublishedCategoryBySlug($slug);
        if ($category === null) {
            throw PageNotFoundException::forPageNotFound('Kategori dokumentasi tidak ditemukan.');
        }

        $articles = $service->listPublicArticles('', (int) $category['id'], 50);
        $navTree  = $service->getDocsNavigation();

        return view('docs/index', [
            'title'            => $category['name'] . ' — Dokumentasi',
            'metaDescription'  => (string) ($category['description'] ?: 'Kumpulan panduan kategori ' . $category['name']),
            'search'           => '',
            'activeCategory'   => $category,
            'categories'       => $service->getPublicCategories(),
            'articles'         => $articles,
            'navTree'          => $navTree,
            'platformLoginUrl' => $this->platformLoginUrl(),
            'homeUrl'          => $this->landingHomeUrl(),
        ]);
    }

    public function show(string $slug): string
    {
        helper('format');

        $service = new ArticleService();
        $article = $service->findPublishedArticleBySlug($slug);
        if ($article === null) {
            throw PageNotFoundException::forPageNotFound('Artikel dokumentasi tidak ditemukan.');
        }

        $service->incrementViewCount((int) $article['id']);
        $article['view_count'] = (int) ($article['view_count'] ?? 0) + 1;

        $rendered = (new ArticleRenderer())->render((string) ($article['content'] ?? ''));
        $extra    = $service->getAdjacentAndRelated($article);

        return view('docs/show', [
            'title'            => $article['title'],
            'metaDescription'  => (string) ($article['excerpt'] ?: mb_substr(strip_tags($rendered['html']), 0, 155)),
            'article'          => $article,
            'renderedHtml'     => $rendered['html'],
            'toc'              => $rendered['toc'],
            'readingMinutes'   => $rendered['reading_minutes'],
            'prevArticle'      => $extra['prev'],
            'nextArticle'      => $extra['next'],
            'relatedArticles'  => $extra['related'],
            'navTree'          => $service->getDocsNavigation(),
            'platformLoginUrl' => $this->platformLoginUrl(),
            'homeUrl'          => $this->landingHomeUrl(),
        ]);
    }

    private function platformLoginUrl(): string
    {
        $tenantCfg = config(TenantConfig::class);
        $uri       = $this->request->getUri();
        $port      = $uri->getPort();
        $scheme    = $uri->getScheme() ?: 'http';
        $portPart  = ($port !== null && $port !== 80 && $port !== 443) ? ':' . $port : '';

        return $scheme . '://' . $tenantCfg->appHost . $portPart . '/login';
    }

    private function landingHomeUrl(): string
    {
        $tenantCfg = config(TenantConfig::class);
        $uri       = $this->request->getUri();
        $port      = $uri->getPort();
        $scheme    = $uri->getScheme() ?: 'http';
        $portPart  = ($port !== null && $port !== 80 && $port !== 443) ? ':' . $port : '';

        return $scheme . '://' . $tenantCfg->baseDomain . $portPart . '/';
    }
}
