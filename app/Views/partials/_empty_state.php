<?php
$variant     = $variant ?? 'default';
$title       = $title ?? 'Belum ada data';
$description = $description ?? '';
$ctaLabel    = $ctaLabel ?? '';
$ctaModal    = $ctaModal ?? '';
$ctaHref     = $ctaHref ?? '';
?>
<div class="stoq-empty-illustration">
    <svg width="112" height="90" viewBox="0 0 112 90" fill="none" aria-hidden="true">
        <circle cx="56" cy="45" r="38" fill="#6A5FC1" fill-opacity="0.14"/>
        <circle cx="86" cy="22" r="7" fill="#FA7FAA"/>
        <circle cx="23" cy="67" r="5" fill="#C2EF4E"/>
        <?php if ($variant === 'warehouse'): ?>
            <path d="M22 32C22 27.5817 25.5817 24 30 24H47L53 30H82C86.4183 30 90 33.5817 90 38V64C90 68.4183 86.4183 72 82 72H30C25.5817 72 22 68.4183 22 64V32Z" fill="#6A5FC1" stroke="#150F23" stroke-width="2"/>
            <rect x="22" y="36" width="68" height="36" rx="10" fill="#C2EF4E" stroke="#150F23" stroke-width="2"/>
            <rect x="34" y="48" width="28" height="6" rx="3" fill="#150F23"/>
            <rect x="34" y="58" width="18" height="5" rx="2.5" fill="#422082"/>
        <?php elseif ($variant === 'product'): ?>
            <rect x="30" y="22" width="52" height="50" rx="12" fill="#FA7FAA" stroke="#150F23" stroke-width="2"/>
            <path d="M30 37H82" stroke="#150F23" stroke-width="2"/>
            <rect x="46" y="22" width="20" height="15" fill="#C2EF4E" stroke="#150F23" stroke-width="2"/>
            <rect x="40" y="47" width="32" height="7" rx="3.5" fill="#FFFFFF" stroke="#150F23" stroke-width="1.5"/>
            <rect x="40" y="58" width="20" height="5" rx="2.5" fill="#150F23"/>
        <?php elseif ($variant === 'transaction'): ?>
            <rect x="28" y="16" width="56" height="58" rx="12" fill="#FFFFFF" stroke="#150F23" stroke-width="2"/>
            <rect x="28" y="16" width="56" height="14" rx="10" fill="#6A5FC1" stroke="#150F23" stroke-width="2"/>
            <circle cx="42" cy="42" r="5.5" fill="#C2EF4E" stroke="#150F23" stroke-width="1.6"/>
            <rect x="53" y="39.5" width="21" height="5" rx="2.5" fill="#150F23"/>
            <circle cx="42" cy="57" r="5.5" fill="#FA7FAA" stroke="#150F23" stroke-width="1.6"/>
            <rect x="53" y="54.5" width="16" height="5" rx="2.5" fill="#6A5FC1"/>
        <?php elseif ($variant === 'user'): ?>
            <circle cx="56" cy="34" r="13" fill="#C2EF4E" stroke="#150F23" stroke-width="2"/>
            <path d="M32 70C32 58.9543 42.7452 50 56 50C69.2548 50 80 58.9543 80 70" fill="#6A5FC1" stroke="#150F23" stroke-width="2" stroke-linecap="round"/>
            <circle cx="77" cy="28" r="6" fill="#FA7FAA" stroke="#150F23" stroke-width="1.6"/>
        <?php else: ?>
            <rect x="28" y="22" width="56" height="46" rx="13" fill="#6A5FC1" stroke="#150F23" stroke-width="2"/>
            <circle cx="56" cy="45" r="11" fill="#C2EF4E" stroke="#150F23" stroke-width="2"/>
            <circle cx="76" cy="30" r="4" fill="#FA7FAA"/>
        <?php endif; ?>
    </svg>
    <h3><?= esc($title) ?></h3>
    <?php if ($description !== ''): ?>
        <p><?= esc($description) ?></p>
    <?php endif; ?>
    <?php if ($ctaLabel !== '' && $ctaModal !== ''): ?>
        <button type="button" class="btn btn-primary" data-modal-open="<?= esc($ctaModal) ?>" style="margin-top:4px;"><?= esc($ctaLabel) ?></button>
    <?php elseif ($ctaLabel !== '' && $ctaHref !== ''): ?>
        <a href="<?= esc($ctaHref) ?>" class="btn btn-primary" style="margin-top:4px;"><?= esc($ctaLabel) ?></a>
    <?php endif; ?>
</div>
