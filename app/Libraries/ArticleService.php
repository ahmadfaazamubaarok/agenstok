<?php

namespace App\Libraries;

use App\Models\ArticleCategoryModel;
use App\Models\ArticleModel;
use CodeIgniter\Database\BaseConnection;
use Config\Database;

class ArticleService
{
    public const STATUS_DRAFT     = 'draft';
    public const STATUS_PUBLISHED = 'published';
    public const STATUS_ARCHIVED  = 'archived';

    private BaseConnection $db;
    private ArticleModel $articles;
    private ArticleCategoryModel $categories;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db         = $db ?? Database::connect();
        $this->articles   = new ArticleModel($this->db);
        $this->categories = new ArticleCategoryModel($this->db);
    }

    /**
     * Generate slug SEO yang aman & unik.
     */
    public function generateUniqueSlug(string $table, string $source, ?int $ignoreId = null): string
    {
        $base = strtolower(trim($source));
        $base = preg_replace('/[^a-z0-9\s-]/', '', $base) ?? '';
        $base = preg_replace('/[\s-]+/', '-', trim($base)) ?? '';
        $base = trim($base, '-');
        if ($base === '') {
            $base = 'artikel';
        }
        $base = substr($base, 0, 150);

        $slug = $base;
        $seq  = 2;
        while (true) {
            $builder = $this->db->table($table)->select('id')->where('slug', $slug);
            if ($ignoreId !== null) {
                $builder->where('id !=', $ignoreId);
            }
            if ($builder->get()->getRowArray() === null) {
                return $slug;
            }
            $slug = substr($base, 0, 140) . '-' . $seq;
            $seq++;
        }
    }

    // ------------------------------------------------------------------
    // ADMIN: CATEGORIES
    // ------------------------------------------------------------------

    /**
     * @return list<array<string, mixed>>
     */
    public function listAllCategories(): array
    {
        return $this->db->table('article_categories c')
            ->select('c.*, COUNT(a.id) AS article_count')
            ->join('articles a', "a.category_id = c.id AND a.status != 'archived'", 'left')
            ->groupBy('c.id')
            ->orderBy('c.sort_order', 'ASC')
            ->orderBy('c.name', 'ASC')
            ->get()
            ->getResultArray();
    }

    /**
     * @return array{ok: bool, id?: int, errors?: array<string, string>}
     */
    public function saveCategory(array $input, ?int $id = null): array
    {
        $name        = trim((string) ($input['name'] ?? ''));
        $rawSlug     = trim((string) ($input['slug'] ?? ''));
        $description = trim((string) ($input['description'] ?? ''));
        $sortOrder   = (int) ($input['sort_order'] ?? 0);

        $errors = [];
        if ($name === '' || mb_strlen($name) > 100) {
            $errors['name'] = 'Nama kategori wajib diisi (maks. 100 karakter).';
        }
        if (mb_strlen($description) > 255) {
            $errors['description'] = 'Deskripsi maksimal 255 karakter.';
        }

        if ($errors !== []) {
            return ['ok' => false, 'errors' => $errors];
        }

        $slug = $this->generateUniqueSlug('article_categories', $rawSlug !== '' ? $rawSlug : $name, $id);
        $data = [
            'name'        => $name,
            'slug'        => $slug,
            'description' => $description !== '' ? $description : null,
            'sort_order'  => $sortOrder,
        ];

        if ($id === null) {
            $data['is_active'] = 1;
            $this->categories->insert($data);
            $newId = (int) $this->categories->getInsertID();

            return ['ok' => true, 'id' => $newId];
        }

        $this->categories->update($id, $data);

        return ['ok' => true, 'id' => $id];
    }

    public function toggleCategory(string $uuid): ?array
    {
        $cat = $this->categories->findByUuid($uuid);
        if ($cat === null) {
            return null;
        }
        $next = (int) $cat['is_active'] === 1 ? 0 : 1;
        $this->categories->update((int) $cat['id'], ['is_active' => $next]);
        $cat['is_active'] = $next;

        return $cat;
    }

    // ------------------------------------------------------------------
    // ADMIN: ARTICLES
    // ------------------------------------------------------------------

    /**
     * @return array{items: list<array<string, mixed>>, pager: mixed, counts: array<string, int>}
     */
    public function listAdminArticles(string $search, string $status, string $categoryUuid, int $perPage = 25): array
    {
        $builder = $this->articles
            ->select('articles.id, articles.uuid, articles.title, articles.slug, articles.excerpt, articles.cover_image, articles.status, articles.is_featured, articles.sort_order, articles.view_count, articles.published_at, articles.updated_at, c.name AS category_name, c.slug AS category_slug, u.name AS author_name')
            ->join('article_categories c', 'c.id = articles.category_id', 'left')
            ->join('users u', 'u.id = articles.author_id', 'left');

        if ($status !== '' && in_array($status, [self::STATUS_DRAFT, self::STATUS_PUBLISHED, self::STATUS_ARCHIVED], true)) {
            $builder->where('articles.status', $status);
        } else {
            // Default: tampilkan non-arsip agar daftar tetap rapi
            $builder->where('articles.status !=', self::STATUS_ARCHIVED);
        }

        if ($categoryUuid !== '') {
            $cat = $this->categories->findByUuid($categoryUuid);
            if ($cat !== null) {
                $builder->where('articles.category_id', (int) $cat['id']);
            }
        }

        $q = trim($search);
        if ($q !== '') {
            $builder->groupStart()
                ->like('articles.title', $q)
                ->orLike('articles.excerpt', $q)
                ->orLike('articles.slug', $q)
                ->groupEnd();
        }

        $items = $builder
            ->orderBy('articles.updated_at', 'DESC')
            ->paginate($perPage);

        return [
            'items'  => $items,
            'pager'  => $this->articles->pager,
            'counts' => $this->getAdminCounts(),
        ];
    }

    /**
     * @return array{total: int, published: int, draft: int, archived: int}
     */
    public function getAdminCounts(): array
    {
        $rows = $this->db->table('articles')
            ->select('status, COUNT(*) AS cnt')
            ->groupBy('status')
            ->get()
            ->getResultArray();

        $counts = ['total' => 0, 'published' => 0, 'draft' => 0, 'archived' => 0];
        foreach ($rows as $row) {
            $st = (string) $row['status'];
            $c  = (int) $row['cnt'];
            if (isset($counts[$st])) {
                $counts[$st] = $c;
            }
            if ($st !== self::STATUS_ARCHIVED) {
                $counts['total'] += $c;
            }
        }

        return $counts;
    }

    public function findByUuid(string $uuid): ?array
    {
        return $this->articles->findByUuid($uuid);
    }

    /**
     * @return array{ok: bool, id?: int, uuid?: string, errors?: array<string, string>}
     */
    public function saveArticle(array $input, int $actorId, ?int $id = null): array
    {
        $title      = trim((string) ($input['title'] ?? ''));
        $rawSlug    = trim((string) ($input['slug'] ?? ''));
        $excerpt    = trim((string) ($input['excerpt'] ?? ''));
        $content    = (string) ($input['content'] ?? '');
        $coverImage = trim((string) ($input['cover_image'] ?? ''));
        $status     = trim((string) ($input['status'] ?? self::STATUS_DRAFT));
        $isFeatured = ! empty($input['is_featured']) ? 1 : 0;
        $sortOrder  = (int) ($input['sort_order'] ?? 0);
        $catUuid    = trim((string) ($input['category_uuid'] ?? ''));

        $errors = [];
        if ($title === '' || mb_strlen($title) > 180) {
            $errors['title'] = 'Judul artikel wajib diisi (maks. 180 karakter).';
        }
        if (mb_strlen($excerpt) > 320) {
            $errors['excerpt'] = 'Ringkasan maksimal 320 karakter.';
        }
        if (trim($content) === '') {
            $errors['content'] = 'Isi artikel tidak boleh kosong.';
        }
        if (ArticleImageService::hasInlineBase64($content) || ArticleImageService::hasInlineBase64($coverImage)) {
            $errors['content'] = 'Gambar base64 tidak diizinkan agar database tetap ringan. Gunakan tombol Sisipkan Gambar untuk mengunggah file ke server.';
        }
        if ($coverImage !== '' && ! ArticleImageService::isSafeImageUrl($coverImage)) {
            $errors['cover_image'] = 'URL gambar sampul tidak valid.';
        }
        if (! in_array($status, [self::STATUS_DRAFT, self::STATUS_PUBLISHED, self::STATUS_ARCHIVED], true)) {
            $status = self::STATUS_DRAFT;
        }

        $categoryId = null;
        if ($catUuid !== '') {
            $cat = $this->categories->findByUuid($catUuid);
            if ($cat === null) {
                $errors['category_uuid'] = 'Kategori tidak ditemukan.';
            } else {
                $categoryId = (int) $cat['id'];
            }
        }

        if ($errors !== []) {
            return ['ok' => false, 'errors' => $errors];
        }

        $slug = $this->generateUniqueSlug('articles', $rawSlug !== '' ? $rawSlug : $title, $id);

        if ($excerpt === '') {
            $plain   = preg_replace('/!\[[^\]]*\]\([^)]*\)/', '', $content) ?? $content;
            $plain   = preg_replace('/[#*_`>\[\]\(\)|-]+/', ' ', $plain) ?? $plain;
            $plain   = trim(preg_replace('/\s+/', ' ', $plain) ?? '');
            $excerpt = mb_substr($plain, 0, 200);
        }

        $existing = $id !== null ? $this->articles->find($id) : null;
        $publishedAt = $existing['published_at'] ?? null;
        if ($status === self::STATUS_PUBLISHED && empty($publishedAt)) {
            $publishedAt = date('Y-m-d H:i:s');
        }

        $data = [
            'category_id'  => $categoryId,
            'title'        => $title,
            'slug'         => $slug,
            'excerpt'      => $excerpt !== '' ? $excerpt : null,
            'content'      => $content,
            'cover_image'  => $coverImage !== '' ? $coverImage : null,
            'status'       => $status,
            'is_featured'  => $isFeatured,
            'sort_order'   => $sortOrder,
            'published_at' => $publishedAt,
        ];

        if ($id === null) {
            $data['author_id'] = $actorId;
            $this->articles->insert($data);
            $newId   = (int) $this->articles->getInsertID();
            $created = $this->articles->find($newId);
            (new ActivityLogger())->log('article.create', 'article', $newId, ['title' => $title, 'status' => $status], null, $actorId);

            return ['ok' => true, 'id' => $newId, 'uuid' => (string) ($created['uuid'] ?? '')];
        }

        $this->articles->update($id, $data);
        (new ActivityLogger())->log('article.update', 'article', $id, ['title' => $title, 'status' => $status], null, $actorId);

        return ['ok' => true, 'id' => $id, 'uuid' => (string) ($existing['uuid'] ?? '')];
    }

    public function updateStatus(string $uuid, string $newStatus, int $actorId): ?array
    {
        if (! in_array($newStatus, [self::STATUS_DRAFT, self::STATUS_PUBLISHED, self::STATUS_ARCHIVED], true)) {
            return null;
        }

        $article = $this->articles->findByUuid($uuid);
        if ($article === null) {
            return null;
        }

        $payload = ['status' => $newStatus];
        if ($newStatus === self::STATUS_PUBLISHED && empty($article['published_at'])) {
            $payload['published_at'] = date('Y-m-d H:i:s');
        }

        $this->articles->update((int) $article['id'], $payload);
        (new ActivityLogger())->log('article.status', 'article', (int) $article['id'], [
            'title' => $article['title'],
            'from'  => $article['status'],
            'to'    => $newStatus,
        ], null, $actorId);

        $article['status'] = $newStatus;

        return $article;
    }

    // ------------------------------------------------------------------
    // PUBLIC: LANDING & DOCS
    // ------------------------------------------------------------------

    /**
     * Ambil artikel terbit untuk ditampilkan di landing page utama.
     *
     * @return list<array<string, mixed>>
     */
    public function getLandingArticles(int $limit = 3): array
    {
        $renderer = new ArticleRenderer();
        $rows     = $this->db->table('articles a')
            ->select('a.title, a.slug, a.excerpt, a.cover_image, a.published_at, a.content, c.name AS category_name, c.slug AS category_slug')
            ->join('article_categories c', 'c.id = a.category_id', 'left')
            ->where('a.status', self::STATUS_PUBLISHED)
            ->orderBy('a.is_featured', 'DESC')
            ->orderBy('a.published_at', 'DESC')
            ->limit($limit)
            ->get()
            ->getResultArray();

        foreach ($rows as &$row) {
            $row['reading_minutes'] = $renderer->estimateReadingMinutes((string) ($row['content'] ?? ''));
            unset($row['content']);
        }
        unset($row);

        return $rows;
    }

    /**
     * Kategori aktif beserta jumlah artikel yang sudah terbit.
     *
     * @return list<array<string, mixed>>
     */
    public function getPublicCategories(): array
    {
        return $this->db->table('article_categories c')
            ->select('c.id, c.name, c.slug, c.description, c.sort_order, COUNT(a.id) AS article_count')
            ->join('articles a', "a.category_id = c.id AND a.status = 'published'", 'left')
            ->where('c.is_active', 1)
            ->groupBy('c.id')
            ->orderBy('c.sort_order', 'ASC')
            ->orderBy('c.name', 'ASC')
            ->get()
            ->getResultArray();
    }

    /**
     * Pohon navigasi sidebar dokumentasi (kategori → daftar artikel terbit).
     *
     * @return list<array<string, mixed>>
     */
    public function getDocsNavigation(): array
    {
        $cats = $this->getPublicCategories();
        $rows = $this->db->table('articles')
            ->select('id, category_id, title, slug, sort_order, published_at')
            ->where('status', self::STATUS_PUBLISHED)
            ->orderBy('sort_order', 'ASC')
            ->orderBy('published_at', 'DESC')
            ->get()
            ->getResultArray();

        $byCat = [];
        foreach ($rows as $row) {
            $cid = (int) ($row['category_id'] ?? 0);
            $byCat[$cid][] = $row;
        }

        $tree = [];
        foreach ($cats as $cat) {
            $items = $byCat[(int) $cat['id']] ?? [];
            if ($items !== []) {
                $cat['articles'] = $items;
                $tree[] = $cat;
            }
        }

        if (! empty($byCat[0])) {
            $tree[] = [
                'id'          => 0,
                'name'        => 'Lainnya',
                'slug'        => 'lainnya',
                'description' => 'Panduan umum lainnya',
                'articles'    => $byCat[0],
            ];
        }

        return $tree;
    }

    /**
     * Daftar artikel terbit untuk beranda dokumentasi, pencarian, atau filter kategori.
     *
     * @return list<array<string, mixed>>
     */
    public function listPublicArticles(string $search = '', ?int $categoryId = null, int $limit = 30): array
    {
        $renderer = new ArticleRenderer();
        $builder  = $this->db->table('articles a')
            ->select('a.id, a.title, a.slug, a.excerpt, a.cover_image, a.is_featured, a.view_count, a.published_at, a.content, c.name AS category_name, c.slug AS category_slug')
            ->join('article_categories c', 'c.id = a.category_id', 'left')
            ->where('a.status', self::STATUS_PUBLISHED);

        if ($categoryId !== null) {
            $builder->where('a.category_id', $categoryId);
        }

        $q = trim($search);
        if ($q !== '') {
            $builder->groupStart()
                ->like('a.title', $q)
                ->orLike('a.excerpt', $q)
                ->orLike('a.content', $q)
                ->groupEnd();
        }

        $rows = $builder
            ->orderBy('a.is_featured', 'DESC')
            ->orderBy('a.sort_order', 'ASC')
            ->orderBy('a.published_at', 'DESC')
            ->limit($limit)
            ->get()
            ->getResultArray();

        foreach ($rows as &$row) {
            $row['reading_minutes'] = $renderer->estimateReadingMinutes((string) ($row['content'] ?? ''));
            unset($row['content']);
        }
        unset($row);

        return $rows;
    }

    public function findPublishedCategoryBySlug(string $slug): ?array
    {
        $row = $this->categories
            ->where('slug', $slug)
            ->where('is_active', 1)
            ->first();

        return is_array($row) ? $row : null;
    }

    public function findPublishedArticleBySlug(string $slug): ?array
    {
        $row = $this->db->table('articles a')
            ->select('a.*, c.name AS category_name, c.slug AS category_slug, u.name AS author_name')
            ->join('article_categories c', 'c.id = a.category_id', 'left')
            ->join('users u', 'u.id = a.author_id', 'left')
            ->where('a.slug', $slug)
            ->where('a.status', self::STATUS_PUBLISHED)
            ->get()
            ->getRowArray();

        return $row ?: null;
    }

    public function incrementViewCount(int $articleId): void
    {
        $this->db->table('articles')
            ->where('id', $articleId)
            ->set('view_count', 'view_count + 1', false)
            ->update();
    }

    /**
     * @return array{prev: ?array, next: ?array, related: list<array>}
     */
    public function getAdjacentAndRelated(array $article): array
    {
        $catId = $article['category_id'] !== null ? (int) $article['category_id'] : null;
        $id    = (int) $article['id'];

        $siblings = $this->db->table('articles')
            ->select('id, title, slug')
            ->where('status', self::STATUS_PUBLISHED);
        if ($catId !== null) {
            $siblings->where('category_id', $catId);
        }
        $list = $siblings
            ->orderBy('sort_order', 'ASC')
            ->orderBy('published_at', 'DESC')
            ->get()
            ->getResultArray();

        $prev = null;
        $next = null;
        foreach ($list as $idx => $item) {
            if ((int) $item['id'] === $id) {
                $prev = $list[$idx - 1] ?? null;
                $next = $list[$idx + 1] ?? null;
                break;
            }
        }

        $related = $this->db->table('articles a')
            ->select('a.title, a.slug, a.excerpt, a.cover_image, c.name AS category_name')
            ->join('article_categories c', 'c.id = a.category_id', 'left')
            ->where('a.status', self::STATUS_PUBLISHED)
            ->where('a.id !=', $id)
            ->orderBy($catId !== null ? "(a.category_id = {$catId})" : 'a.is_featured', 'DESC', false)
            ->orderBy('a.published_at', 'DESC')
            ->limit(3)
            ->get()
            ->getResultArray();

        return ['prev' => $prev, 'next' => $next, 'related' => $related];
    }
}
