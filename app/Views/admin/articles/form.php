<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>
<?php
$isEdit  = $mode === 'edit' && is_array($article);
$action  = $isEdit ? '/admin/articles/' . $article['uuid'] : '/admin/articles';
$valTitle    = old('title', $article['title'] ?? '');
$valSlug     = old('slug', $article['slug'] ?? '');
$valExcerpt  = old('excerpt', $article['excerpt'] ?? '');
$valContent  = old('content', $article['content'] ?? '');
$valCover    = old('cover_image', $article['cover_image'] ?? '');
$valStatus   = old('status', $article['status'] ?? 'draft');
$valCatUuid  = old('category_uuid', $article['category_uuid'] ?? '');
$valFeatured = old('is_featured', isset($article['is_featured']) ? (string) $article['is_featured'] : '0');
$valSort     = old('sort_order', (string) ($article['sort_order'] ?? 0));
?>

<style>
.art-editor-grid {
    display: grid;
    grid-template-columns: minmax(0, 1fr) 320px;
    gap: 18px;
    align-items: start;
}
.art-toolbar {
    display: flex;
    flex-wrap: wrap;
    gap: 6px;
    padding: 10px 12px;
    border-bottom: 1px solid var(--border-subtle);
    background: var(--surface-2);
    border-radius: 14px 14px 0 0;
    align-items: center;
}
.art-tool-btn {
    padding: 6px 10px;
    border-radius: 8px;
    border: 1px solid var(--border-subtle);
    background: var(--surface-1);
    color: var(--text-primary);
    font-size: 0.82rem;
    font-weight: 600;
    cursor: pointer;
    line-height: 1.2;
}
.art-tool-btn:hover { background: var(--accent-soft, rgba(194,239,78,0.22)); }
.art-tool-btn--img {
    background: #150f23;
    color: #c2ef4e;
    border-color: #150f23;
}
.art-tool-btn--img:hover { opacity: 0.9; background: #150f23; }
.art-editor-wrap {
    border: 1px solid var(--border-subtle);
    border-radius: 14px;
    background: var(--surface-1);
    overflow: hidden;
}
.art-textarea {
    width: 100%;
    min-height: 460px;
    padding: 16px;
    border: 0;
    outline: none;
    resize: vertical;
    font-family: var(--font-code, monospace);
    font-size: 0.9rem;
    line-height: 1.65;
    background: var(--surface-1);
    color: var(--text-primary);
}
.art-preview {
    min-height: 460px;
    padding: 20px 24px;
    line-height: 1.75;
    font-size: 0.96rem;
    display: none;
}
.art-preview.is-visible { display: block; }
.art-preview h2, .art-preview h3, .art-preview h4 { margin: 1.2em 0 0.45em; line-height: 1.3; }
.art-preview p { margin: 0 0 0.9em; }
.art-preview img { max-width: 100%; height: auto; border-radius: 12px; border: 1px solid var(--border-subtle); margin: 8px 0; }
.art-preview figure { margin: 16px 0; }
.art-preview figcaption { font-size: 0.82rem; color: var(--text-muted); text-align: center; margin-top: 6px; }
.art-preview pre { background: #150f23; color: #f4f4f6; padding: 14px; border-radius: 10px; overflow-x: auto; font-size: 0.85rem; }
.art-preview blockquote { margin: 14px 0; padding: 12px 16px; border-left: 4px solid #6a5fc1; background: var(--surface-2); border-radius: 0 10px 10px 0; }
.art-preview table { width: 100%; border-collapse: collapse; margin: 14px 0; font-size: 0.9rem; }
.art-preview th, .art-preview td { border: 1px solid var(--border-subtle); padding: 8px 10px; text-align: left; }
.art-preview th { background: var(--surface-2); }
.art-cover-preview {
    width: 100%;
    aspect-ratio: 16 / 9;
    object-fit: cover;
    border-radius: 10px;
    border: 1px solid var(--border-subtle);
    margin-bottom: 10px;
    display: block;
}
.art-tab-row {
    display: inline-flex;
    border: 1px solid var(--border-subtle);
    border-radius: 8px;
    overflow: hidden;
    margin-left: auto;
}
.art-tab-btn {
    padding: 5px 12px;
    font-size: 0.8rem;
    font-weight: 600;
    border: 0;
    background: transparent;
    color: var(--text-muted);
    cursor: pointer;
}
.art-tab-btn.is-active {
    background: #150f23;
    color: #fff;
}
.art-upload-note {
    font-size: 0.78rem;
    color: var(--text-muted);
    margin-top: 6px;
}
.art-field-error {
    color: var(--danger, #dc2626);
    font-size: 0.82rem;
    margin-top: 4px;
}
@media (max-width: 960px) {
    .art-editor-grid { grid-template-columns: 1fr; }
}
</style>

<div class="page-head">
    <div>
        <a href="/admin/articles" style="font-size:0.85rem;color:var(--text-muted);text-decoration:none;">← Kembali ke Daftar Artikel</a>
        <h1 class="page-title" style="margin-top:4px;"><?= $isEdit ? 'Edit Artikel' : 'Tulis Artikel Baru' ?></h1>
    </div>
    <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
        <?php if ($isEdit && ($article['status'] ?? '') === 'published'): ?>
            <a href="<?= esc($publicDocsUrl . '/' . $article['slug']) ?>" target="_blank" rel="noopener" class="btn btn-outline">Buka di /docs ↗</a>
        <?php endif; ?>
        <button type="submit" form="articleForm" class="btn stoq-btn-lime">Simpan Artikel</button>
    </div>
</div>

<form id="articleForm" method="post" action="<?= esc($action) ?>" class="art-editor-grid">
    <?= csrf_field() ?>

    <div style="display:flex;flex-direction:column;gap:16px;min-width:0;">
        <div class="card" style="padding:18px;">
            <div class="form-group" style="margin-bottom:14px;">
                <label class="label" for="artTitle">Judul Artikel</label>
                <input id="artTitle" type="text" name="title" value="<?= esc($valTitle) ?>" class="input" placeholder="Contoh: Cara Melakukan Stok Opname Multi-Gudang" required maxlength="180" style="font-size:1.05rem;font-weight:600;">
                <?php if (! empty($errors['title'])): ?><div class="art-field-error"><?= esc($errors['title']) ?></div><?php endif; ?>
            </div>

            <div class="form-group" style="margin-bottom:14px;">
                <label class="label" for="artSlug">Slug URL <span style="font-weight:400;color:var(--text-muted);">(otomatis jika dikosongkan)</span></label>
                <div style="display:flex;align-items:center;gap:6px;">
                    <span style="font-size:0.85rem;color:var(--text-muted);font-family:var(--font-code);">/docs/</span>
                    <input id="artSlug" type="text" name="slug" value="<?= esc($valSlug) ?>" class="input" placeholder="cara-melakukan-stok-opname" maxlength="200" style="font-family:var(--font-code);">
                </div>
            </div>

            <div class="form-group" style="margin-bottom:0;">
                <label class="label" for="artExcerpt">Ringkasan Singkat <span style="font-weight:400;color:var(--text-muted);">(tampil di kartu landing page &amp; hasil pencarian)</span></label>
                <textarea id="artExcerpt" name="excerpt" rows="2" class="input" maxlength="320" placeholder="Ringkasan 1-2 kalimat mengenai isi tutorial ini..."><?= esc($valExcerpt) ?></textarea>
                <?php if (! empty($errors['excerpt'])): ?><div class="art-field-error"><?= esc($errors['excerpt']) ?></div><?php endif; ?>
            </div>
        </div>

        <div class="art-editor-wrap">
            <div class="art-toolbar">
                <button type="button" class="art-tool-btn" data-md="h2" title="Subjudul H2">H2</button>
                <button type="button" class="art-tool-btn" data-md="h3" title="Subjudul H3">H3</button>
                <button type="button" class="art-tool-btn" data-md="bold" title="Tebal"><strong>B</strong></button>
                <button type="button" class="art-tool-btn" data-md="italic" title="Miring"><em>I</em></button>
                <button type="button" class="art-tool-btn" data-md="list" title="Daftar bullet">• List</button>
                <button type="button" class="art-tool-btn" data-md="olist" title="Daftar angka">1. List</button>
                <button type="button" class="art-tool-btn" data-md="quote" title="Callout / Catatan">Catatan</button>
                <button type="button" class="art-tool-btn" data-md="code" title="Blok kode">&lt;/&gt;</button>
                <button type="button" class="art-tool-btn" data-md="link" title="Tautan">Link</button>
                <button type="button" class="art-tool-btn art-tool-btn--img" id="btnInsertInlineImage">+ Sisipkan Gambar</button>
                <input type="file" id="inlineImageInput" accept="image/jpeg,image/png,image/webp,image/gif" hidden>

                <div class="art-tab-row">
                    <button type="button" class="art-tab-btn is-active" id="tabWrite">Tulis</button>
                    <button type="button" class="art-tab-btn" id="tabPreview">Pratinjau</button>
                </div>
            </div>

            <textarea id="artContent" name="content" class="art-textarea" placeholder="Tulis tutorial dalam format Markdown...&#10;&#10;## Langkah 1: Persiapan&#10;Anda bisa klik tombol '+ Sisipkan Gambar' atau tempel (Ctrl+V) screenshot langsung di sini — gambar otomatis diunggah ke file server, bukan database." required><?= esc($valContent) ?></textarea>
            <div id="artPreview" class="art-preview"></div>
        </div>
        <?php if (! empty($errors['content'])): ?><div class="art-field-error"><?= esc($errors['content']) ?></div><?php endif; ?>
        <p class="art-upload-note" id="artUploadStatus">
            Tip: Anda dapat <strong>drag &amp; drop</strong> atau <strong>paste (Ctrl+V)</strong> gambar langsung ke editor. Gambar disimpan sebagai file di server (bukan base64 di database) dan otomatis dikompresi ke WebP jika GD tersedia.
        </p>
    </div>

    <aside style="display:flex;flex-direction:column;gap:16px;">
        <div class="card" style="padding:18px;">
            <h3 style="font-size:0.95rem;font-weight:700;margin:0 0 12px;">Publikasi</h3>

            <div class="form-group" style="margin-bottom:12px;">
                <label class="label" for="artStatus">Status</label>
                <select id="artStatus" name="status" class="input">
                    <option value="draft" <?= $valStatus === 'draft' ? 'selected' : '' ?>>Draf (Privat)</option>
                    <option value="published" <?= $valStatus === 'published' ? 'selected' : '' ?>>Terbit (Publik di /docs)</option>
                    <option value="archived" <?= $valStatus === 'archived' ? 'selected' : '' ?>>Diarsipkan</option>
                </select>
            </div>

            <div class="form-group" style="margin-bottom:12px;">
                <label class="label" for="artCategory">Kategori</label>
                <select id="artCategory" name="category_uuid" class="input">
                    <option value="">— Tanpa Kategori —</option>
                    <?php foreach ($categories as $cat): ?>
                        <option value="<?= esc($cat['uuid']) ?>" <?= $valCatUuid === $cat['uuid'] ? 'selected' : '' ?>>
                            <?= esc($cat['name']) ?><?= (int) $cat['is_active'] === 0 ? ' (Nonaktif)' : '' ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <a href="/admin/article-categories" style="font-size:0.78rem;display:inline-block;margin-top:4px;">+ Kelola kategori</a>
            </div>

            <div class="form-group" style="margin-bottom:12px;">
                <label class="label" for="artSort">Urutan Tampil</label>
                <input id="artSort" type="number" name="sort_order" value="<?= esc($valSort) ?>" class="input" min="0">
            </div>

            <label style="display:flex;gap:8px;align-items:center;cursor:pointer;font-size:0.88rem;margin-bottom:14px;">
                <input type="checkbox" name="is_featured" value="1" <?= $valFeatured === '1' ? 'checked' : '' ?>>
                <span>Tampilkan sebagai artikel unggulan</span>
            </label>

            <button type="submit" class="btn stoq-btn-lime" style="width:100%;">Simpan Artikel</button>
        </div>

        <div class="card" style="padding:18px;">
            <h3 style="font-size:0.95rem;font-weight:700;margin:0 0 10px;">Gambar Sampul (Opsional)</h3>
            <img id="coverPreviewImg" class="art-cover-preview" src="<?= esc($valCover) ?>" alt="Pratinjau sampul" style="<?= $valCover === '' ? 'display:none;' : '' ?>">
            <input type="hidden" id="coverImageInput" name="cover_image" value="<?= esc($valCover) ?>">
            <input type="file" id="coverFileInput" accept="image/jpeg,image/png,image/webp,image/gif" hidden>
            <div style="display:flex;gap:8px;flex-wrap:wrap;">
                <button type="button" class="btn btn-outline btn-sm" id="btnUploadCover" style="flex:1;">Unggah Sampul</button>
                <button type="button" class="btn btn-outline btn-sm" id="btnRemoveCover" style="<?= $valCover === '' ? 'display:none;' : '' ?>">Hapus</button>
            </div>
            <?php if (! empty($errors['cover_image'])): ?><div class="art-field-error"><?= esc($errors['cover_image']) ?></div><?php endif; ?>
            <p class="art-upload-note">Rekomendasi rasio 16:9, maks. 5 MB (JPG, PNG, WebP, GIF).</p>
        </div>

        <div class="card" style="padding:18px;">
            <h3 style="font-size:0.95rem;font-weight:700;margin:0 0 8px;">Pintasan Markdown</h3>
            <ul style="margin:0;padding-left:18px;font-size:0.82rem;color:var(--text-muted);line-height:1.7;">
                <li><code>## Subjudul</code> → otomatis masuk Daftar Isi</li>
                <li><code>**tebal**</code> &amp; <code>*miring*</code></li>
                <li><code>&gt; **Tips:** teks</code> → kotak catatan</li>
                <li><code>![Caption](/uploads/...)</code> → gambar</li>
                <li><code>```bash ... ```</code> → blok kode</li>
            </ul>
        </div>
    </aside>
</form>

<script>
(function () {
    var contentEl  = document.getElementById('artContent');
    var previewEl  = document.getElementById('artPreview');
    var tabWrite   = document.getElementById('tabWrite');
    var tabPreview = document.getElementById('tabPreview');
    var statusEl   = document.getElementById('artUploadStatus');
    var formEl     = document.getElementById('articleForm');

    var csrfName = '<?= esc(csrf_token()) ?>';
    var csrfHash = '<?= esc(csrf_hash()) ?>';

    function syncCsrf(csrf) {
        if (!csrf || !csrf.name || !csrf.hash) return;
        csrfName = csrf.name;
        csrfHash = csrf.hash;
        var input = formEl.querySelector('input[name="' + csrfName + '"]');
        if (input) input.value = csrfHash;
    }

    function insertAtCursor(text) {
        var start = contentEl.selectionStart || 0;
        var end   = contentEl.selectionEnd || 0;
        var val   = contentEl.value;
        contentEl.value = val.slice(0, start) + text + val.slice(end);
        contentEl.focus();
        contentEl.selectionStart = contentEl.selectionEnd = start + text.length;
    }

    function wrapSelection(before, after, placeholder) {
        var start = contentEl.selectionStart || 0;
        var end   = contentEl.selectionEnd || 0;
        var sel   = contentEl.value.slice(start, end) || placeholder;
        var out   = before + sel + after;
        contentEl.value = contentEl.value.slice(0, start) + out + contentEl.value.slice(end);
        contentEl.focus();
        contentEl.selectionStart = start + before.length;
        contentEl.selectionEnd   = start + before.length + sel.length;
    }

    document.querySelectorAll('[data-md]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var kind = btn.getAttribute('data-md');
            if (kind === 'h2') wrapSelection('\n## ', '\n', 'Judul Bagian');
            if (kind === 'h3') wrapSelection('\n### ', '\n', 'Sub Bagian');
            if (kind === 'bold') wrapSelection('**', '**', 'teks tebal');
            if (kind === 'italic') wrapSelection('*', '*', 'teks miring');
            if (kind === 'list') insertAtCursor('\n- Poin pertama\n- Poin kedua\n');
            if (kind === 'olist') insertAtCursor('\n1. Langkah pertama\n2. Langkah kedua\n');
            if (kind === 'quote') insertAtCursor('\n> **Tips:** Tulis catatan penting di sini.\n');
            if (kind === 'code') wrapSelection('\n```\n', '\n```\n', 'kode atau perintah');
            if (kind === 'link') wrapSelection('[', '](https://)', 'teks tautan');
        });
    });

    function uploadFile(file, onSuccess) {
        if (!file) return;
        var fd = new FormData();
        fd.append('image', file);
        fd.append(csrfName, csrfHash);

        statusEl.textContent = 'Mengunggah gambar ke server...';
        fetch('/admin/articles/upload-image', {
            method: 'POST',
            body: fd,
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        })
        .then(function (r) { return r.json(); })
        .then(function (data) {
            if (data.csrf) syncCsrf(data.csrf);
            if (!data.ok) {
                statusEl.textContent = 'Gagal: ' + (data.error || 'Terjadi kesalahan saat mengunggah.');
                if (window.stoqToast) window.stoqToast(data.error || 'Gagal mengunggah gambar', 'error');
                return;
            }
            var kb = data.size ? Math.round(data.size / 1024) + ' KB' : '';
            var note = data.compressed ? ' (otomatis dioptimasi WebP ' + kb + ')' : (kb ? ' (' + kb + ')' : '');
            statusEl.textContent = 'Gambar berhasil disimpan di disk: ' + data.url + note;
            if (window.stoqToast) window.stoqToast('Gambar berhasil diunggah' + note, 'success');
            onSuccess(data);
        })
        .catch(function () {
            statusEl.textContent = 'Gagal mengunggah gambar. Periksa koneksi Anda.';
        });
    }

    // Inline image button
    var inlineBtn   = document.getElementById('btnInsertInlineImage');
    var inlineInput = document.getElementById('inlineImageInput');
    inlineBtn.addEventListener('click', function () { inlineInput.click(); });
    inlineInput.addEventListener('change', function () {
        var f = inlineInput.files && inlineInput.files[0];
        if (!f) return;
        uploadFile(f, function (data) {
            var alt = (f.name || 'gambar').replace(/\.[^.]+$/, '').replace(/[_-]+/g, ' ');
            insertAtCursor('\n![' + alt + '](' + data.url + ')\n');
        });
        inlineInput.value = '';
    });

    // Drag & drop + Paste image directly into textarea
    contentEl.addEventListener('paste', function (e) {
        var items = e.clipboardData && e.clipboardData.items;
        if (!items) return;
        for (var i = 0; i < items.length; i++) {
            if (items[i].type && items[i].type.indexOf('image/') === 0) {
                e.preventDefault();
                var file = items[i].getAsFile();
                uploadFile(file, function (data) {
                    insertAtCursor('\n![Tangkapan layar](' + data.url + ')\n');
                });
                return;
            }
        }
    });

    contentEl.addEventListener('dragover', function (e) { e.preventDefault(); });
    contentEl.addEventListener('drop', function (e) {
        var files = e.dataTransfer && e.dataTransfer.files;
        if (!files || !files.length) return;
        var f = files[0];
        if (f.type && f.type.indexOf('image/') === 0) {
            e.preventDefault();
            uploadFile(f, function (data) {
                var alt = (f.name || 'gambar').replace(/\.[^.]+$/, '').replace(/[_-]+/g, ' ');
                insertAtCursor('\n![' + alt + '](' + data.url + ')\n');
            });
        }
    });

    // Cover image upload
    var coverBtn     = document.getElementById('btnUploadCover');
    var coverRmBtn   = document.getElementById('btnRemoveCover');
    var coverFile    = document.getElementById('coverFileInput');
    var coverHidden  = document.getElementById('coverImageInput');
    var coverPreview = document.getElementById('coverPreviewImg');

    coverBtn.addEventListener('click', function () { coverFile.click(); });
    coverFile.addEventListener('change', function () {
        var f = coverFile.files && coverFile.files[0];
        if (!f) return;
        uploadFile(f, function (data) {
            coverHidden.value = data.url;
            coverPreview.src = data.url;
            coverPreview.style.display = 'block';
            coverRmBtn.style.display = '';
        });
        coverFile.value = '';
    });
    coverRmBtn.addEventListener('click', function () {
        coverHidden.value = '';
        coverPreview.src = '';
        coverPreview.style.display = 'none';
        coverRmBtn.style.display = 'none';
    });

    // Tabs Write / Preview
    tabWrite.addEventListener('click', function () {
        tabWrite.classList.add('is-active');
        tabPreview.classList.remove('is-active');
        contentEl.style.display = 'block';
        previewEl.classList.remove('is-visible');
    });

    tabPreview.addEventListener('click', function () {
        tabPreview.classList.add('is-active');
        tabWrite.classList.remove('is-active');
        contentEl.style.display = 'none';
        previewEl.classList.add('is-visible');
        previewEl.innerHTML = '<p style="color:var(--text-muted);">Memuat pratinjau...</p>';

        var fd = new FormData();
        fd.append('content', contentEl.value);
        fd.append(csrfName, csrfHash);

        fetch('/admin/articles/preview', {
            method: 'POST',
            body: fd,
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        })
        .then(function (r) { return r.json(); })
        .then(function (data) {
            if (data.csrf) syncCsrf(data.csrf);
            previewEl.innerHTML = data.html || '<p style="color:var(--text-muted);">Belum ada konten untuk dipratinjau.</p>';
        })
        .catch(function () {
            previewEl.innerHTML = '<p style="color:var(--danger);">Gagal memuat pratinjau.</p>';
        });
    });
})();
</script>
<?= $this->endSection() ?>
