<?php
/**
 * Field form supplier (tambah & ubah).
 *
 * @var array<string, mixed>|null      $supplier
 * @var list<array<string, mixed>>     $products
 * @var array<string, string>          $errors
 * @var string                         $prefix
 */
$s       = $supplier ?? [];
$val     = static fn (string $k, $default = '') => old($k, $s[$k] ?? $default);
$prefix  = $prefix ?? 'sup';
$current = isset($s['id']) ? (int) $s['id'] : 0;
?>
<div class="form-group">
    <label class="form-label" for="<?= $prefix ?>_name">Nama supplier</label>
    <input class="form-input" type="text" id="<?= $prefix ?>_name" name="name" maxlength="120" required value="<?= esc((string) $val('name')) ?>" placeholder="Contoh: CV Kopi Nusantara">
    <?php if (! empty($errors['name'])): ?><div class="field-error"><?= esc($errors['name']) ?></div><?php endif; ?>
</div>
<div class="form-grid-2">
    <div class="form-group">
        <label class="form-label" for="<?= $prefix ?>_contact">Nama kontak</label>
        <input class="form-input" type="text" id="<?= $prefix ?>_contact" name="contact_name" maxlength="120" value="<?= esc((string) $val('contact_name')) ?>" placeholder="Contoh: Pak Hendra">
    </div>
    <div class="form-group">
        <label class="form-label" for="<?= $prefix ?>_phone">Nomor WhatsApp</label>
        <input class="form-input" type="tel" inputmode="tel" id="<?= $prefix ?>_phone" name="phone" maxlength="20" value="<?= esc((string) $val('phone')) ?>" placeholder="0812-3456-7890">
        <?php if (! empty($errors['phone'])): ?><div class="field-error"><?= esc($errors['phone']) ?></div><?php endif; ?>
    </div>
</div>
<div class="form-grid-2">
    <div class="form-group">
        <label class="form-label" for="<?= $prefix ?>_email">Email (opsional)</label>
        <input class="form-input" type="email" id="<?= $prefix ?>_email" name="email" maxlength="160" value="<?= esc((string) $val('email')) ?>">
        <?php if (! empty($errors['email'])): ?><div class="field-error"><?= esc($errors['email']) ?></div><?php endif; ?>
    </div>
    <div class="form-group">
        <label class="form-label" for="<?= $prefix ?>_lead">Lama pengiriman (hari)</label>
        <input class="form-input" type="number" id="<?= $prefix ?>_lead" name="lead_time_days" min="0" max="120" value="<?= esc((string) $val('lead_time_days', 3)) ?>">
        <div class="form-hint">Dipakai agen saat menghitung kapan harus memesan ulang.</div>
        <?php if (! empty($errors['lead_time_days'])): ?><div class="field-error"><?= esc($errors['lead_time_days']) ?></div><?php endif; ?>
    </div>
</div>
<div class="form-group">
    <label class="form-label" for="<?= $prefix ?>_address">Alamat (opsional)</label>
    <input class="form-input" type="text" id="<?= $prefix ?>_address" name="address" maxlength="500" value="<?= esc((string) $val('address')) ?>">
</div>
<div class="form-group">
    <label class="form-label" for="<?= $prefix ?>_notes">Catatan (opsional)</label>
    <textarea class="form-input" id="<?= $prefix ?>_notes" name="notes" rows="2" maxlength="1000" placeholder="Contoh: minimal order 10 kg, kirim Senin & Kamis"><?= esc((string) $val('notes')) ?></textarea>
</div>
<?php if (($products ?? []) !== []): ?>
    <fieldset class="form-group stoq-sup-products">
        <legend class="form-label">Produk yang dipasok (supplier utama)</legend>
        <input type="hidden" name="product_ids_present" value="1">
        <div class="stoq-sup-product-list">
            <?php foreach ($products as $p): ?>
                <?php
                $checked = $current > 0 && (int) ($p['default_supplier_id'] ?? 0) === $current;
                $other   = ! $checked && ! empty($p['supplier_name']);
                ?>
                <label class="stoq-sup-product">
                    <input type="checkbox" name="product_ids[]" value="<?= (int) $p['id'] ?>" <?= $checked ? 'checked' : '' ?>>
                    <span><?= esc($p['name']) ?> <span class="mono">(<?= esc($p['sku']) ?>)</span></span>
                    <?php if ($other): ?><span class="stoq-sup-product-other">kini: <?= esc($p['supplier_name']) ?></span><?php endif; ?>
                </label>
            <?php endforeach; ?>
        </div>
        <div class="form-hint">Restock produk ini akan otomatis dipesan ke supplier ini.</div>
    </fieldset>
<?php endif; ?>
