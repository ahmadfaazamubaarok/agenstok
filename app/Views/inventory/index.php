<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>
<div class="stoq-inv-shell">
    <div class="stoq-inv-hero">
        <div class="stoq-inv-head">
            <div class="stoq-inv-title-wrap">
                <h1 class="stoq-inv-title">Inventori Stok</h1>
            </div>
            <div style="display:flex;gap:var(--space-sm);align-items:center;flex-wrap:wrap;">
            <?= ask_agent_button('Bandingkan stok antar gudang yang bisa saya akses: produk mana yang menumpuk di satu gudang tapi menipis atau habis di gudang lain, dan apa saran tindakannya?', 'Bandingkan gudang', 'sm') ?>
            <div data-live-results="inventory-reset">
                <?php if ($search !== ''): ?>
                    <a href="/inventory" class="btn btn-outline" style="min-height:32px;padding:4px 12px;font-size:12px;">Reset</a>
                <?php endif; ?>
            </div>
            </div>
        </div>

        <?php if ($warehouses !== []): ?>
            <div class="stoq-inv-folders" aria-label="Pintasan folder gudang">
                <?php foreach ($warehouses as $w): ?>
                    <a href="/inventory/warehouse/<?= esc($w['uuid']) ?>" class="stoq-inv-folder stoq-inv-folder--slate">
                        <div class="stoq-inv-folder-code"><?= esc($w['code']) ?></div>
                        <div class="stoq-inv-folder-name"><?= esc($w['name']) ?></div>
                    </a>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

    <div class="stoq-inv-sheet">
        <div data-live-results="inventory">
        <?php if ($warehouses === []): ?>
            <?= view('partials/_empty_state', [
                'variant'     => 'warehouse',
                'title'       => 'Belum ada gudang aktif',
                'description' => 'Tidak ada gudang aktif yang dapat Anda akses saat ini.',
            ]) ?>
        <?php elseif ($products === []): ?>
            <?= view('partials/_empty_state', [
                'variant'     => 'product',
                'title'       => 'Belum ada produk aktif pada filter ini',
                'description' => 'Tambahkan produk terlebih dahulu atau ubah kata kunci pencarian.',
            ]) ?>
        <?php else: ?>
            <div class="table-wrap">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Produk</th>
                            <th class="num">Total</th>
                            <th>Satuan</th>
                            <?php foreach ($warehouses as $w): ?>
                                <th class="num"><?= esc($w['name']) ?></th>
                            <?php endforeach; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($products as $p): ?>
                            <?php
                            $pid = (int) $p['id'];
                            $dec = (int) $p['allow_decimal'] === 1 ? 3 : 0;
                            ?>
                            <tr>
                                <td>
                                    <a href="/products/<?= esc($p['uuid']) ?>" data-detail-drawer data-drawer-title="Detail Produk" style="color:inherit;text-decoration:none;display:block;">
                                        <strong><?= esc($p['name']) ?></strong>
                                        <div class="mono" style="font-size:12px;color:var(--color-ink-muted);margin-top:2px;"><?= esc($p['sku']) ?></div>
                                    </a>
                                </td>
                                <td class="num"><strong><?= esc(format_id_number($totals[$pid] ?? '0', $dec)) ?></strong></td>
                                <td><?= esc($p['unit_name']) ?></td>
                                <?php foreach ($warehouses as $w): ?>
                                    <?php
                                    $wid     = (int) $w['id'];
                                    $cell    = $matrix[$pid][$wid] ?? ['quantity' => '0.000', 'status' => 'out'];
                                    $stClass = $cell['status'] === 'out' ? 'is-out' : ($cell['status'] === 'low' ? 'is-low' : '');
                                    ?>
                                    <td class="num stoq-inv-wh-qty <?= $stClass ?>"><?= esc(format_id_number($cell['quantity'], $dec)) ?></td>
                                <?php endforeach; ?>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <?= view('partials/_pagination', [
                'baseUrl'     => '/inventory',
                'queryParams' => ['q' => $search],
                'total'       => $total ?? 0,
                'page'        => $page ?? 1,
                'perPage'     => $perPage ?? 25,
            ]) ?>
        <?php endif; ?>
        </div>

        <div class="stoq-inv-search-wrap">
            <form method="get" action="/inventory" class="stoq-inv-search" data-live-filter>
                <input type="search" name="q" value="<?= esc($search) ?>" placeholder="Cari produk..." aria-label="Cari produk">
                <button type="submit" class="stoq-inv-search-btn" aria-label="Cari">
                    <svg width="22" height="22" fill="none" viewBox="0 0 24 24" stroke-width="2.4" stroke="currentColor" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-5.197-5.197m0 0A7.5 7.5 0 105.196 5.196a7.5 7.5 0 0010.607 10.607z" />
                    </svg>
                </button>
            </form>
        </div>
    </div>
</div>
<?= $this->endSection() ?>
