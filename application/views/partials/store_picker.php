<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Toko hari ini BA (Visit_model::store_choice → Daily_store_model): ganti toko = muat ulang halaman dengan ?toko=<id>; pilihan
 * menjadi toko hari ini dan dipakai di LogBook, Stok, Permohonan & Analisis Kulit. Bila ada isian yang belum disimpan, app.js
 * meminta konfirmasi dulu (data-store-picker).
 * Variabel: $stores (id => toko), $store (terpilih), $url (halaman ini), $note (teks kecil), $action (HTML tombol, opsional), $class (jarak luar, bawaan mb-6)
 */
?>
<div class="<?= isset($class) ? $class : 'mb-6' ?> flex flex-col gap-3 rounded-lg border border-line-200 bg-white p-4 sm:flex-row sm:items-center" data-store-box>
	<span class="hidden h-11 w-11 shrink-0 place-items-center rounded-full bg-brand-pink-50 text-accent sm:grid" aria-hidden="true"><?= icon('store', 'h-5 w-5') ?></span>
	<div class="min-w-0 flex-1">
		<label for="pilih-toko" class="<?= UI_LABEL ?>">Toko hari ini</label>
		<select id="pilih-toko" class="<?= UI_INPUT ?> sm:max-w-sm" data-navigate="<?= site_url($url) ?>?toko=" data-store-picker aria-describedby="pilih-toko-help">
			<?php foreach ($stores as $s): ?>
				<option value="<?= $s['id'] ?>"<?= $s['id'] === $store['id'] ? ' selected' : '' ?>><?= html_escape($s['nama_toko'].' — '.$s['nama_retailer']) ?></option>
			<?php endforeach; ?>
		</select>
		<p id="pilih-toko-help" class="<?= UI_HELP ?>"><?= html_escape($store['nama_kota']) ?> · <?= html_escape($note) ?></p>
	</div>
	<?php if ( ! empty($action)): ?><div class="shrink-0"><?= $action ?></div><?php endif; ?>
</div>
