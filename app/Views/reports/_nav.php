<?php $path = trim(service('uri')->getPath(), '/'); ?>
<nav class="stoq-tab-nav" aria-label="Navigasi laporan">
    <a href="/reports/stock" class="btn <?= $path === 'reports/stock' ? 'btn-primary' : 'btn-outline' ?>">Stok Saat Ini</a>
    <a href="/reports/stock-card" class="btn <?= $path === 'reports/stock-card' ? 'btn-primary' : 'btn-outline' ?>">Kartu Stok</a>
    <a href="/reports/movements" class="btn <?= $path === 'reports/movements' ? 'btn-primary' : 'btn-outline' ?>">Rekap Pergerakan</a>
    <a href="/reports/low-stock" class="btn <?= $path === 'reports/low-stock' ? 'btn-primary' : 'btn-outline' ?>">Menipis / Habis</a>
</nav>
<script>
(function () {
    var nav = document.querySelector('.stoq-tab-nav');
    if (!nav) return;
    var active = nav.querySelector('.btn-primary');
    if (active && nav.scrollWidth > nav.clientWidth) {
        active.scrollIntoView({ inline: 'center', block: 'nearest' });
    }
})();
</script>
