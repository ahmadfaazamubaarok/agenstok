<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= esc($title ?? 'Dokumentasi') ?> — Agenstok</title>
    <meta name="description" content="<?= esc($metaDescription ?? 'Pusat dokumentasi dan tutorial Agenstok.') ?>">
    <?= $this->include('partials/_pwa_head') ?>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Montserrat:wght@600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/assets/css/docs.css?v=<?= @filemtime(FCPATH . 'assets/css/docs.css') ?: '1' ?>">
</head>
<body class="docs-body">

<header class="docs-header">
    <div class="docs-header-inner">
        <a href="<?= esc($homeUrl ?? '/') ?>" class="docs-brand" aria-label="Agenstok — Beranda">
            <img src="/assets/icons/logo-agenstok.svg" alt="" width="28" height="28" aria-hidden="true">
            <span>Agenstok</span>
            <span class="docs-brand-badge">Docs</span>
        </a>

        <nav class="docs-nav" aria-label="Navigasi dokumentasi">
            <a href="<?= esc($homeUrl ?? '/') ?>">Beranda</a>
            <a href="/docs" class="is-active">Dokumentasi</a>
        </nav>

        <div class="docs-header-actions">
            <?= $this->renderSection('header_actions') ?>
            <a href="<?= esc($platformLoginUrl ?? '/login') ?>" class="docs-cta">Masuk</a>
        </div>
    </div>
</header>

<main>
    <?= $this->renderSection('content') ?>
</main>

<footer class="docs-footer">
    &copy; <?= date('Y') ?> <a href="<?= esc($homeUrl ?? '/') ?>">Agenstok</a> ·
    <a href="/docs">Pusat Dokumentasi</a> ·
    Manajemen Gudang Multi-Owner
</footer>

<?= $this->renderSection('scripts') ?>
</body>
</html>
