<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Toko hari ini BA (Visit_model::store_choice → Daily_store_model) dalam satu baris + "Ganti". Toko sudah dipilih saat pertama
 * membuka aplikasi tiap hari; "Ganti" membuka halaman toko-hari-ini lalu kembali ke halaman ini (?kembali=). Bila ada isian yang
 * belum disimpan, app.js meminta konfirmasi dulu (data-store-change). [data-store-picker] = id toko (input tersembunyi, dibaca JS & tes).
 * Variabel: $store (terpilih), $url (halaman ini), $note (teks kecil), $action (HTML tombol, opsional), $class (jarak luar, bawaan mb-6)
 */
$change = site_url('toko-hari-ini').'?'.http_build_query(array('kembali' => $url));
?>
<div class="<?= isset($class) ? $class : 'mb-6' ?> flex flex-wrap items-center gap-x-3 gap-y-3 rounded-lg border border-line-200 bg-white px-4 py-3" data-store-box data-store-id="<?= (int) $store['id'] ?>">
	<?= icon('map-pin', 'h-5 w-5 shrink-0 text-accent') ?>
	<p class="min-w-0 flex-1 text-sm">
		<span class="block truncate"><b class="font-semibold text-ink-900" data-store-name><?= html_escape($store['nama_toko']) ?></b> <span class="text-ink-600">· <?= html_escape($store['nama_kota']) ?></span></span>
		<span class="block text-xs text-ink-600">Toko hari ini · <?= html_escape($note) ?></span>
	</p>
	<a href="<?= $change ?>" class="<?= UI_LINK ?> shrink-0" data-store-change>Ganti<span class="sr-only"> toko hari ini</span></a>
	<input type="hidden" value="<?= (int) $store['id'] ?>" data-store-picker>
	<?php if ( ! empty($action)): ?><div class="w-full sm:w-auto"><?= $action ?></div><?php endif; ?>
</div>
