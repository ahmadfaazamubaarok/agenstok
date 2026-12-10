<?php
$perPageVal = (int) ($perPage ?? 25);
$params     = array_filter($queryParams ?? [], static fn ($v): bool => $v !== '' && $v !== null && $v !== 0);
$hasCiPager = isset($pager) && $pager !== null;
$totalCount = (int) ($total ?? 0);
$showBar    = $hasCiPager ? ($pager->getTotal() > 0) : ($totalCount > 0);
if ($showBar):
    $paramsWithPerPage = array_merge($params, ['per_page' => $perPageVal]);
?>
    <div class="stoq-pagination-bar no-print">
        <form method="get" action="<?= esc($baseUrl) ?>" class="stoq-per-page-form">
            <?php foreach ($params as $k => $v): ?>
                <input type="hidden" name="<?= esc((string) $k) ?>" value="<?= esc((string) $v) ?>">
            <?php endforeach; ?>
            <input type="hidden" name="page" value="1">
            <label class="stoq-per-page-label" for="per_page_<?= esc(md5($baseUrl)) ?>">Tampilkan</label>
            <select id="per_page_<?= esc(md5($baseUrl)) ?>" name="per_page" class="form-input stoq-per-page-select" onchange="this.form.submit()">
                <?php foreach ([25, 50, 100] as $opt): ?>
                    <option value="<?= $opt ?>" <?= $perPageVal === $opt ? 'selected' : '' ?>><?= $opt ?></option>
                <?php endforeach; ?>
            </select>
            <span class="stoq-per-page-label">data</span>
        </form>

        <?php if ($hasCiPager): ?>
            <?= $pager->links() ?>
        <?php else: ?>
            <?php
            $totalPages = (int) ceil($totalCount / max(1, $perPageVal));
            $current    = max(1, (int) ($page ?? 1));
            if ($totalPages > 1):
                $start = max(1, $current - 2);
                $end   = min($totalPages, $current + 2);
            ?>
                <ul class="pagination" style="margin:0;">
                    <?php if ($current > 1): ?>
                        <li><a href="<?= esc($baseUrl) ?>?<?= esc(http_build_query(array_merge($paramsWithPerPage, ['page' => $current - 1]))) ?>">&lsaquo;</a></li>
                    <?php endif; ?>
                    <?php if ($start > 1): ?>
                        <li><a href="<?= esc($baseUrl) ?>?<?= esc(http_build_query(array_merge($paramsWithPerPage, ['page' => 1]))) ?>">1</a></li>
                        <?php if ($start > 2): ?>
                            <li><span style="padding:6px 8px;color:var(--color-ink-muted);">…</span></li>
                        <?php endif; ?>
                    <?php endif; ?>
                    <?php for ($i = $start; $i <= $end; $i++): ?>
                        <li class="<?= $i === $current ? 'active' : '' ?>">
                            <a href="<?= esc($baseUrl) ?>?<?= esc(http_build_query(array_merge($paramsWithPerPage, ['page' => $i]))) ?>"><?= $i ?></a>
                        </li>
                    <?php endfor; ?>
                    <?php if ($end < $totalPages): ?>
                        <?php if ($end < $totalPages - 1): ?>
                            <li><span style="padding:6px 8px;color:var(--color-ink-muted);">…</span></li>
                        <?php endif; ?>
                        <li><a href="<?= esc($baseUrl) ?>?<?= esc(http_build_query(array_merge($paramsWithPerPage, ['page' => $totalPages]))) ?>"><?= $totalPages ?></a></li>
                    <?php endif; ?>
                    <?php if ($current < $totalPages): ?>
                        <li><a href="<?= esc($baseUrl) ?>?<?= esc(http_build_query(array_merge($paramsWithPerPage, ['page' => $current + 1]))) ?>">&rsaquo;</a></li>
                    <?php endif; ?>
                </ul>
            <?php endif; ?>
        <?php endif; ?>
    </div>
<?php endif; ?>
