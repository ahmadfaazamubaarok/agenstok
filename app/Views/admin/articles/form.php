<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>
<?php
$isEdit      = $mode === 'edit' && is_array($article);
$action      = $isEdit ? '/admin/articles/' . $article['uuid'] : '/admin/articles';
$valTitle    = old('title', $article['title'] ?? '');
$valSlug     = old('slug', $article['slug'] ?? '');
$valExcerpt  = old('excerpt', $article['excerpt'] ?? '');
$rawOld      = old('content');
$valContent  = $rawOld !== null ? (string) $rawOld : (string) ($article['editor_html'] ?? ($article['content'] ?? ''));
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
.art-editor-wrap {
    border: 1px solid var(--color-hairline-cloud);
    border-radius: 14px;
    background: var(--color-surface-light);
    overflow: hidden;
    position: relative;
}
.art-toolbar {
    display: flex;
    flex-wrap: wrap;
    gap: 5px;
    padding: 10px 12px;
    border-bottom: 1px solid var(--color-hairline-cloud);
    background: var(--color-surface-subtle);
    align-items: center;
    position: sticky;
    top: 0;
    z-index: 5;
}
.art-tool-sep {
    width: 1px;
    height: 20px;
    background: var(--color-hairline-cool);
    margin: 0 3px;
}
.art-tool-select {
    padding: 5px 8px;
    border-radius: 8px;
    border: 1px solid var(--color-hairline-cool);
    background: var(--color-surface-light);
    color: var(--color-ink);
    font-size: 13px;
    font-weight: 500;
    cursor: pointer;
}
.art-tool-btn {
    min-width: 30px;
    height: 30px;
    padding: 0 9px;
    border-radius: 8px;
    border: 1px solid var(--color-hairline-cool);
    background: var(--color-surface-light);
    color: var(--color-ink);
    font-size: 13px;
    font-weight: 600;
    cursor: pointer;
    line-height: 1;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 4px;
}
.art-tool-btn:hover { background: var(--color-surface-press); }
.art-tool-btn--img {
    background: #150f23;
    color: #c2ef4e;
    border-color: #150f23;
    margin-left: auto;
}
.art-tool-btn--img:hover { opacity: 0.92; background: #150f23; }

.art-wysiwyg {
    min-height: 460px;
    max-height: 75vh;
    overflow-y: auto;
    padding: 24px 28px;
    outline: none;
    font-size: 15.5px;
    line-height: 1.75;
    color: var(--color-ink);
    background: var(--color-surface-light);
}
.art-wysiwyg:empty::before {
    content: attr(data-placeholder);
    color: var(--color-ink-muted);
    pointer-events: none;
}
.art-wysiwyg p { margin: 0 0 0.95em; }
.art-wysiwyg h2 {
    font-family: var(--font-display);
    font-size: 1.45em;
    line-height: 1.3;
    margin: 1.3em 0 0.45em;
    font-weight: 700;
}
.art-wysiwyg h3 {
    font-family: var(--font-display);
    font-size: 1.18em;
    line-height: 1.35;
    margin: 1.15em 0 0.4em;
    font-weight: 700;
}
.art-wysiwyg ul, .art-wysiwyg ol { margin: 0 0 1em; padding-left: 24px; }
.art-wysiwyg li { margin-bottom: 0.3em; }
.art-wysiwyg blockquote {
    margin: 14px 0;
    padding: 12px 16px;
    border-left: 4px solid var(--color-accent-violet);
    background: var(--color-surface-subtle);
    border-radius: 0 10px 10px 0;
}
.art-wysiwyg blockquote.docs-callout--tip {
    border-left-color: #65a30d;
    background: rgba(194, 239, 78, 0.18);
}
.art-wysiwyg pre {
    background: #150f23;
    color: #f4f4f6;
    padding: 14px 16px;
    border-radius: 10px;
    overflow-x: auto;
    font-family: var(--font-code);
    font-size: 13.5px;
    margin: 14px 0;
}
.art-wysiwyg code {
    font-family: var(--font-code);
    background: var(--color-surface-subtle);
    padding: 2px 6px;
    border-radius: 5px;
    font-size: 0.9em;
}
.art-wysiwyg pre code { background: transparent; padding: 0; color: inherit; }
.art-wysiwyg a { color: var(--color-accent-violet); text-decoration: underline; }
.art-wysiwyg hr { border: 0; border-top: 1px solid var(--color-hairline-cloud); margin: 22px 0; }
.art-wysiwyg img {
    max-width: 100%;
    height: auto;
    border-radius: 12px;
    border: 1px solid var(--color-hairline-cloud);
    display: block;
    margin: 10px auto;
    cursor: pointer;
}
.art-wysiwyg img.is-selected {
    outline: 3px solid var(--color-accent-violet);
    outline-offset: 2px;
}
.art-wysiwyg figure {
    margin: 18px 0;
}
.art-wysiwyg figcaption {
    font-size: 13px;
    color: var(--color-ink-muted);
    text-align: center;
    margin-top: 6px;
}
.art-wysiwyg table {
    width: 100%;
    border-collapse: collapse;
    margin: 14px 0;
    font-size: 14px;
}
.art-wysiwyg th, .art-wysiwyg td {
    border: 1px solid var(--color-hairline-cloud);
    padding: 8px 10px;
    text-align: left;
}
.art-wysiwyg th { background: var(--color-surface-subtle); }

.art-wysiwyg.is-dragover {
    background: rgba(194, 239, 78, 0.12);
    outline: 2px dashed #65a30d;
    outline-offset: -8px;
}

.art-img-bar {
    display: none;
    align-items: center;
    gap: 8px;
    padding: 8px 12px;
    background: #150f23;
    color: #ffffff;
    font-size: 12px;
    border-top: 1px solid rgba(255, 255, 255, 0.12);
}
.art-img-bar.is-visible { display: flex; }
.art-img-bar button {
    padding: 4px 10px;
    border-radius: 6px;
    border: 1px solid rgba(255, 255, 255, 0.25);
    background: transparent;
    color: #fff;
    font-size: 12px;
    cursor: pointer;
}
.art-img-bar button.is-danger {
    background: #991b1b;
    border-color: #991b1b;
}

.art-cover-preview {
    width: 100%;
    aspect-ratio: 16 / 9;
    object-fit: cover;
    border-radius: 10px;
    border: 1px solid var(--color-hairline-cloud);
    margin-bottom: 10px;
    display: block;
}
.art-field-error {
    color: var(--color-danger-text);
    font-size: 12px;
    margin-top: 4px;
}
@media (max-width: 960px) {
    .art-editor-grid { grid-template-columns: 1fr; }
    .art-wysiwyg { padding: 18px 16px; min-height: 360px; }
    .art-tool-btn--img { margin-left: 0; }
}
</style>

<div class="page-header" style="align-items:flex-start;flex-wrap:wrap;gap:12px;">
    <div>
        <a href="/admin/articles" style="font-size:13px;color:var(--color-ink-muted);text-decoration:none;">← Kembali ke Daftar Artikel</a>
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
        <div class="card">
            <div class="form-group">
                <label class="form-label" for="artTitle">Judul Artikel</label>
                <input id="artTitle" type="text" name="title" value="<?= esc($valTitle) ?>" class="form-input" placeholder="Contoh: Cara Melakukan Stok Opname Multi-Gudang" required maxlength="180" style="font-size:16px;font-weight:600;">
                <?php if (! empty($errors['title'])): ?><div class="art-field-error"><?= esc($errors['title']) ?></div><?php endif; ?>
            </div>

            <div class="form-group">
                <label class="form-label" for="artSlug">Alamat URL <span style="font-weight:400;color:var(--color-ink-muted);">(otomatis dibuat dari judul jika dikosongkan)</span></label>
                <div style="display:flex;align-items:center;gap:6px;">
                    <span style="font-size:13px;color:var(--color-ink-muted);font-family:var(--font-code);">/docs/</span>
                    <input id="artSlug" type="text" name="slug" value="<?= esc($valSlug) ?>" class="form-input" placeholder="cara-melakukan-stok-opname" maxlength="200" style="font-family:var(--font-code);flex:1;">
                </div>
            </div>

            <div class="form-group" style="margin-bottom:0;">
                <label class="form-label" for="artExcerpt">Ringkasan Singkat <span style="font-weight:400;color:var(--color-ink-muted);">(tampil di kartu landing page &amp; hasil pencarian)</span></label>
                <textarea id="artExcerpt" name="excerpt" rows="2" class="form-input" maxlength="320" placeholder="Ringkasan 1-2 kalimat mengenai isi tutorial ini..."><?= esc($valExcerpt) ?></textarea>
                <?php if (! empty($errors['excerpt'])): ?><div class="art-field-error"><?= esc($errors['excerpt']) ?></div><?php endif; ?>
            </div>
        </div>

        <div class="art-editor-wrap">
            <div class="art-toolbar" role="toolbar" aria-label="Alat format tulisan">
                <select id="blockFormatSelect" class="art-tool-select" title="Gaya teks">
                    <option value="P">Paragraf</option>
                    <option value="H2">Subjudul (H2)</option>
                    <option value="H3">Sub Bagian (H3)</option>
                </select>

                <span class="art-tool-sep" aria-hidden="true"></span>

                <button type="button" class="art-tool-btn" data-cmd="bold" title="Tebal (Ctrl+B)"><strong>B</strong></button>
                <button type="button" class="art-tool-btn" data-cmd="italic" title="Miring (Ctrl+I)"><em>I</em></button>
                <button type="button" class="art-tool-btn" data-cmd="underline" title="Garis bawah (Ctrl+U)"><u>U</u></button>
                <button type="button" class="art-tool-btn" data-cmd="strikeThrough" title="Coret"><s>S</s></button>

                <span class="art-tool-sep" aria-hidden="true"></span>

                <button type="button" class="art-tool-btn" data-cmd="insertUnorderedList" title="Daftar poin">• Poin</button>
                <button type="button" class="art-tool-btn" data-cmd="insertOrderedList" title="Daftar angka">1. Angka</button>

                <span class="art-tool-sep" aria-hidden="true"></span>

                <button type="button" class="art-tool-btn" id="btnInsertCallout" title="Kotak catatan / tips">Catatan</button>
                <button type="button" class="art-tool-btn" id="btnInsertCode" title="Blok kode">&lt;/&gt; Kode</button>
                <button type="button" class="art-tool-btn" id="btnInsertLink" title="Tambah tautan">Tautan</button>
                <button type="button" class="art-tool-btn" data-cmd="insertHorizontalRule" title="Garis pemisah">―</button>
                <button type="button" class="art-tool-btn" data-cmd="removeFormat" title="Bersihkan format">Tx</button>
                <button type="button" class="art-tool-btn" data-cmd="undo" title="Urungkan (Ctrl+Z)">↶</button>
                <button type="button" class="art-tool-btn" data-cmd="redo" title="Ulangi (Ctrl+Y)">↷</button>

                <button type="button" class="art-tool-btn art-tool-btn--img" id="btnInsertInlineImage">+ Sisipkan Gambar</button>
                <input type="file" id="inlineImageInput" accept="image/jpeg,image/png,image/webp,image/gif" hidden>
            </div>

            <div id="artEditor"
                 class="art-wysiwyg"
                 contenteditable="true"
                 data-placeholder="Mulai menulis tutorial di sini... Anda bisa memakai tombol di atas untuk membuat subjudul, daftar poin, kotak catatan, atau langsung menyisipkan gambar & screenshot (Ctrl+V)."><?= $valContent ?></div>

            <div class="art-img-bar" id="artImgBar">
                <span>Gambar dipilih</span>
                <button type="button" id="btnEditImgCaption">Ubah Caption</button>
                <button type="button" class="is-danger" id="btnDeleteImg">Hapus Gambar</button>
            </div>

            <textarea id="artContentHidden" name="content" hidden><?= esc($valContent) ?></textarea>
        </div>

        <?php if (! empty($errors['content'])): ?><div class="art-field-error"><?= esc($errors['content']) ?></div><?php endif; ?>
        <p class="form-hint" id="artUploadStatus" style="margin:0;">
            Tip: Anda dapat <strong>seret &amp; lepas (drag &amp; drop)</strong> atau <strong>tempel screenshot (Ctrl+V)</strong> langsung ke dalam teks. Semua gambar otomatis diunggah sebagai file ke server (ringan untuk database).
        </p>
    </div>

    <aside style="display:flex;flex-direction:column;gap:16px;">
        <div class="card">
            <h3 style="font-size:15px;font-weight:700;margin:0 0 12px;">Publikasi</h3>

            <div class="form-group">
                <label class="form-label" for="artStatus">Status</label>
                <select id="artStatus" name="status" class="form-input">
                    <option value="draft" <?= $valStatus === 'draft' ? 'selected' : '' ?>>Draf (Privat)</option>
                    <option value="published" <?= $valStatus === 'published' ? 'selected' : '' ?>>Terbit (Publik di /docs)</option>
                    <option value="archived" <?= $valStatus === 'archived' ? 'selected' : '' ?>>Diarsipkan</option>
                </select>
            </div>

            <div class="form-group">
                <label class="form-label" for="artCategory">Kategori</label>
                <select id="artCategory" name="category_uuid" class="form-input">
                    <option value="">— Tanpa Kategori —</option>
                    <?php foreach ($categories as $cat): ?>
                        <option value="<?= esc($cat['uuid']) ?>" <?= $valCatUuid === $cat['uuid'] ? 'selected' : '' ?>>
                            <?= esc($cat['name']) ?><?= (int) $cat['is_active'] === 0 ? ' (Nonaktif)' : '' ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <a href="/admin/article-categories" style="font-size:12px;display:inline-block;margin-top:4px;">+ Kelola kategori</a>
            </div>

            <div class="form-group">
                <label class="form-label" for="artSort">Urutan Tampil</label>
                <input id="artSort" type="number" name="sort_order" value="<?= esc($valSort) ?>" class="form-input" min="0">
            </div>

            <label style="display:flex;gap:8px;align-items:center;cursor:pointer;font-size:14px;margin-bottom:14px;">
                <input type="checkbox" name="is_featured" value="1" <?= $valFeatured === '1' ? 'checked' : '' ?>>
                <span>Tampilkan sebagai artikel unggulan</span>
            </label>

            <button type="submit" class="btn stoq-btn-lime btn-block">Simpan Artikel</button>
        </div>

        <div class="card">
            <h3 style="font-size:15px;font-weight:700;margin:0 0 10px;">Gambar Sampul (Opsional)</h3>
            <img id="coverPreviewImg" class="art-cover-preview" src="<?= esc($valCover) ?>" alt="Pratinjau sampul" style="<?= $valCover === '' ? 'display:none;' : '' ?>">
            <input type="hidden" id="coverImageInput" name="cover_image" value="<?= esc($valCover) ?>">
            <input type="file" id="coverFileInput" accept="image/jpeg,image/png,image/webp,image/gif" hidden>
            <div style="display:flex;gap:8px;flex-wrap:wrap;">
                <button type="button" class="btn btn-outline" id="btnUploadCover" style="flex:1;padding:8px 12px;font-size:13px;">Unggah Sampul</button>
                <button type="button" class="btn btn-outline" id="btnRemoveCover" style="padding:8px 12px;font-size:13px;<?= $valCover === '' ? 'display:none;' : '' ?>">Hapus</button>
            </div>
            <?php if (! empty($errors['cover_image'])): ?><div class="art-field-error"><?= esc($errors['cover_image']) ?></div><?php endif; ?>
            <p class="form-hint" style="margin:8px 0 0;">Rekomendasi rasio 16:9, maks. 5 MB (JPG, PNG, WebP, GIF).</p>
        </div>

        <div class="card">
            <h3 style="font-size:15px;font-weight:700;margin:0 0 8px;">Tips Menulis</h3>
            <ul style="margin:0;padding-left:18px;font-size:13px;color:var(--color-ink-muted);line-height:1.7;">
                <li>Gunakan <strong>Subjudul (H2)</strong> agar otomatis masuk ke Daftar Isi halaman docs.</li>
                <li>Klik gambar di dalam editor untuk menambah caption atau menghapusnya.</li>
                <li>Tempel screenshot langsung dengan <code>Ctrl+V</code> untuk upload otomatis.</li>
            </ul>
        </div>
    </aside>
</form>

<script>
(function () {
    var editorEl   = document.getElementById('artEditor');
    var hiddenEl   = document.getElementById('artContentHidden');
    var formEl     = document.getElementById('articleForm');
    var statusEl   = document.getElementById('artUploadStatus');
    var imgBar     = document.getElementById('artImgBar');
    var selectedImg = null;

    var csrfName = '<?= esc(csrf_token()) ?>';
    var csrfHash = '<?= esc(csrf_hash()) ?>';

    function syncCsrf(csrf) {
        if (!csrf || !csrf.name || !csrf.hash) return;
        csrfName = csrf.name;
        csrfHash = csrf.hash;
        var input = formEl.querySelector('input[name="' + csrfName + '"]');
        if (input) input.value = csrfHash;
    }

    function syncHidden() {
        hiddenEl.value = editorEl.innerHTML.trim();
    }

    function clearImgSelection() {
        if (selectedImg) selectedImg.classList.remove('is-selected');
        selectedImg = null;
        imgBar.classList.remove('is-visible');
    }

    // Pastikan Enter membuat paragraf <p>
    try { document.execCommand('defaultParagraphSeparator', false, 'p'); } catch (e) {}

    // Toolbar buttons
    document.querySelectorAll('[data-cmd]').forEach(function (btn) {
        btn.addEventListener('mousedown', function (e) { e.preventDefault(); });
        btn.addEventListener('click', function () {
            editorEl.focus();
            document.execCommand(btn.getAttribute('data-cmd'), false, null);
            syncHidden();
        });
    });

    // Heading / Paragraph selector
    var fmtSelect = document.getElementById('blockFormatSelect');
    fmtSelect.addEventListener('change', function () {
        editorEl.focus();
        document.execCommand('formatBlock', false, '<' + fmtSelect.value + '>');
        syncHidden();
    });

    // Insert Callout / Note
    document.getElementById('btnInsertCallout').addEventListener('click', function () {
        editorEl.focus();
        document.execCommand('insertHTML', false, '<blockquote class="docs-callout docs-callout--tip"><strong>Tips:</strong> Tulis catatan penting di sini.</blockquote><p><br></p>');
        syncHidden();
    });

    // Insert Code block
    document.getElementById('btnInsertCode').addEventListener('click', function () {
        editorEl.focus();
        document.execCommand('insertHTML', false, '<pre class="docs-code-block"><code>Tulis kode atau perintah di sini</code></pre><p><br></p>');
        syncHidden();
    });

    // Insert Link
    document.getElementById('btnInsertLink').addEventListener('click', function () {
        var url = window.prompt('Masukkan alamat tautan (contoh: https://agenstok.my.id):', 'https://');
        if (!url || url === 'https://') return;
        if (!/^(https?:\/\/|\/|#)/i.test(url.trim())) {
            window.alert('Alamat tautan harus diawali https://, http://, atau /');
            return;
        }
        editorEl.focus();
        document.execCommand('createLink', false, url.trim());
        syncHidden();
    });

    function notify(msg, type) {
        if (window.stoqToast && typeof window.stoqToast.show === 'function') {
            window.stoqToast.show(msg, type || 'info', 5000);
        }
    }

    function setStatus(msg, isError) {
        statusEl.textContent = msg;
        statusEl.style.color = isError ? 'var(--color-danger-text)' : '';
        statusEl.style.fontWeight = isError ? '600' : '';
    }

    // Upload image helper (always stored on disk, never base64 in DB)
    function uploadFile(file, onSuccess) {
        if (!file) return;
        var fd = new FormData();
        fd.append('image', file);
        fd.append(csrfName, csrfHash);

        setStatus('Mengunggah gambar "' + (file.name || 'gambar') + '" ke server...', false);
        notify('Mengunggah gambar...', 'info');

        fetch('/admin/articles/upload-image', {
            method: 'POST',
            body: fd,
            credentials: 'same-origin',
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': csrfHash
            }
        })
        .then(function (r) {
            return r.text().then(function (raw) {
                var data = null;
                try { data = JSON.parse(raw); } catch (e) {}
                return { ok: r.ok, status: r.status, data: data, raw: raw };
            });
        })
        .then(function (res) {
            var data = res.data;
            if (data && data.csrf) syncCsrf(data.csrf);
            if (!data) {
                var msg = 'Upload gagal (HTTP ' + res.status + '). Muat ulang halaman lalu coba lagi.';
                setStatus(msg, true);
                notify(msg, 'error');
                return;
            }
            if (!data.ok) {
                var errMsg = data.error || ('Terjadi kesalahan saat mengunggah (HTTP ' + res.status + ').');
                setStatus('Gagal: ' + errMsg, true);
                notify(errMsg, 'error');
                return;
            }
            var kb = data.size ? Math.round(data.size / 1024) + ' KB' : '';
            var note = data.compressed ? ' (WebP ' + kb + ')' : (kb ? ' (' + kb + ')' : '');
            setStatus('Gambar berhasil disimpan di server: ' + data.url + note, false);
            notify('Gambar berhasil diunggah' + note, 'success');
            onSuccess(data);
        })
        .catch(function (err) {
            var msg = 'Gagal mengunggah gambar: ' + (err && err.message ? err.message : 'Periksa koneksi Anda.');
            setStatus(msg, true);
            notify(msg, 'error');
        });
    }

    var savedRange = null;
    function saveSelection() {
        var sel = window.getSelection();
        if (sel && sel.rangeCount > 0 && editorEl.contains(sel.anchorNode)) {
            savedRange = sel.getRangeAt(0).cloneRange();
        }
    }
    function restoreSelection() {
        editorEl.focus();
        if (savedRange) {
            var sel = window.getSelection();
            if (sel) {
                sel.removeAllRanges();
                sel.addRange(savedRange);
            }
        }
    }

    function insertImageFigure(url, alt) {
        var escAlt = String(alt || '').replace(/[<>"&]/g, '');
        var fig = '<figure class="docs-figure"><img src="' + url + '" alt="' + escAlt + '" loading="lazy">'
                + (escAlt ? '<figcaption>' + escAlt + '</figcaption>' : '')
                + '</figure><p><br></p>';
        restoreSelection();
        if (!document.execCommand('insertHTML', false, fig)) {
            editorEl.insertAdjacentHTML('beforeend', fig);
        }
        syncHidden();
    }

    // Inline image button
    var inlineBtn   = document.getElementById('btnInsertInlineImage');
    var inlineInput = document.getElementById('inlineImageInput');
    inlineBtn.addEventListener('mousedown', function (e) {
        saveSelection();
        e.preventDefault();
    });
    inlineBtn.addEventListener('click', function () {
        saveSelection();
        inlineInput.click();
    });
    inlineInput.addEventListener('change', function () {
        var f = inlineInput.files && inlineInput.files[0];
        if (!f) return;
        uploadFile(f, function (data) {
            var alt = (f.name || '').replace(/\.[^.]+$/, '').replace(/[_-]+/g, ' ').trim();
            insertImageFigure(data.url, alt);
        });
        inlineInput.value = '';
    });

    // Paste: intercept images (upload instead of base64), sanitize plain/html paste
    editorEl.addEventListener('paste', function (e) {
        var cd = e.clipboardData;
        if (!cd) return;

        var items = cd.items || [];
        for (var i = 0; i < items.length; i++) {
            if (items[i].type && items[i].type.indexOf('image/') === 0) {
                e.preventDefault();
                var file = items[i].getAsFile();
                uploadFile(file, function (data) {
                    insertImageFigure(data.url, '');
                });
                return;
            }
        }

        // Bersihkan format aneh dari Word/Google Docs saat paste teks
        e.preventDefault();
        var plain = cd.getData('text/plain');
        if (plain) {
            document.execCommand('insertText', false, plain);
            syncHidden();
        }
    });

    // Drag & drop gambar
    editorEl.addEventListener('dragover', function (e) {
        e.preventDefault();
        editorEl.classList.add('is-dragover');
    });
    editorEl.addEventListener('dragleave', function () {
        editorEl.classList.remove('is-dragover');
    });
    editorEl.addEventListener('drop', function (e) {
        editorEl.classList.remove('is-dragover');
        var files = e.dataTransfer && e.dataTransfer.files;
        if (!files || !files.length) return;
        var f = files[0];
        if (f.type && f.type.indexOf('image/') === 0) {
            e.preventDefault();
            uploadFile(f, function (data) {
                var alt = (f.name || '').replace(/\.[^.]+$/, '').replace(/[_-]+/g, ' ').trim();
                insertImageFigure(data.url, alt);
            });
        }
    });

    // Click image inside editor to edit caption / delete
    editorEl.addEventListener('click', function (e) {
        if (e.target && e.target.tagName === 'IMG') {
            clearImgSelection();
            selectedImg = e.target;
            selectedImg.classList.add('is-selected');
            imgBar.classList.add('is-visible');
        } else {
            clearImgSelection();
        }
    });

    document.getElementById('btnEditImgCaption').addEventListener('click', function () {
        if (!selectedImg) return;
        var current = selectedImg.getAttribute('alt') || '';
        var next = window.prompt('Teks keterangan (caption) gambar:', current);
        if (next === null) return;
        selectedImg.setAttribute('alt', next.trim());
        var parent = selectedImg.parentElement;
        if (parent && parent.tagName === 'FIGURE') {
            var cap = parent.querySelector('figcaption');
            if (next.trim() === '') {
                if (cap) cap.remove();
            } else {
                if (!cap) {
                    cap = document.createElement('figcaption');
                    parent.appendChild(cap);
                }
                cap.textContent = next.trim();
            }
        }
        syncHidden();
    });

    document.getElementById('btnDeleteImg').addEventListener('click', function () {
        if (!selectedImg) return;
        var parent = selectedImg.parentElement;
        if (parent && parent.tagName === 'FIGURE') {
            parent.remove();
        } else {
            selectedImg.remove();
        }
        clearImgSelection();
        syncHidden();
    });

    editorEl.addEventListener('input', syncHidden);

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

    // Submit guard: bersihkan class seleksi & sinkronkan ke hidden textarea
    formEl.addEventListener('submit', function (e) {
        clearImgSelection();
        syncHidden();
        var hasText = editorEl.textContent.trim().length > 0;
        var hasImg  = editorEl.querySelector('img') !== null;
        if (!hasText && !hasImg) {
            e.preventDefault();
            editorEl.focus();
            if (window.stoqToast && typeof window.stoqToast.show === 'function') {
                window.stoqToast.show('Isi artikel tidak boleh kosong.', 'error', 5000);
            } else {
                window.alert('Isi artikel tidak boleh kosong.');
            }
        }
    });
})();
</script>
<?= $this->endSection() ?>
