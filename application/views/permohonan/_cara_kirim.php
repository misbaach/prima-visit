<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Pilihan cara kirim tester & sample saat Manager Retail menyetujui (migrasi 047, 053) — halaman surat & halaman link TTD.
 * Jasa ekspedisi: nama ekspedisi & no. resi opsional. Diantar sendiri: pengantar wajib.
 * Tanpa JS semua isian tampil; dengan JS (permohonan-lihat.js / ttd-kirim.js) isian yang tidak relevan disembunyikan.
 * Variabel: $input (isian sebelumnya: cara_kirim, pengantar, ekspedisi, no_resi — boleh kosong), $prefix (awalan id unik)
 */
$input = isset($input) && is_array($input) ? $input : array();
$val = function ($k) use ($input) { return isset($input[$k]) ? (string) $input[$k] : ''; };
?>
<fieldset class="mt-4 rounded-lg border border-line-200 p-3" data-ship>
	<legend class="px-1 text-sm font-medium text-ink-900">Cara kirim tester &amp; sample <span class="text-red-600">*</span></legend>
	<div class="grid grid-cols-1 gap-2 sm:grid-cols-2" data-field>
		<?php foreach (array('Ekspedisi' => array('Jasa ekspedisi', 'Dikirim kurir ekspedisi dari gudang ke toko'), 'Antar' => array('Diantar sendiri', 'Diambil di gudang lalu diantar ke toko')) as $value => $c): ?>
			<label class="block cursor-pointer">
				<input type="radio" name="cara_kirim" value="<?= $value ?>" class="peer sr-only" <?= $val('cara_kirim') === $value ? 'checked' : '' ?> data-ship-cara>
				<span class="block min-h-11 rounded-md border border-line-300 px-3 py-2 transition-colors hover:bg-paper peer-checked:border-accent peer-checked:bg-brand-pink-50 peer-focus-visible:ring-2 peer-focus-visible:ring-accent">
					<span class="block text-sm font-medium text-ink-900"><?= $c[0] ?></span>
					<span class="block text-xs text-ink-600"><?= $c[1] ?></span>
				</span>
			</label>
		<?php endforeach; ?>
	</div>
	<div class="mt-3" data-field data-ship-when="Antar">
		<label for="<?= $prefix ?>-pengantar" class="<?= UI_LABEL ?>">Diantar oleh <span class="text-red-600">*</span></label>
		<select id="<?= $prefix ?>-pengantar" name="pengantar" class="<?= UI_INPUT ?>">
			<option value="">Pilih pengantar</option>
			<?php foreach (Request_shipping_model::PENGANTAR as $k => $label): ?><option value="<?= $k ?>" <?= $val('pengantar') === $k ? 'selected' : '' ?>><?= $label ?></option><?php endforeach; ?>
		</select>
	</div>
	<div class="mt-3 grid grid-cols-1 gap-3 sm:grid-cols-2" data-ship-when="Ekspedisi">
		<div data-field>
			<label for="<?= $prefix ?>-ekspedisi" class="<?= UI_LABEL ?>">Nama ekspedisi <span class="text-xs font-normal text-ink-600">(opsional)</span></label>
			<input id="<?= $prefix ?>-ekspedisi" name="ekspedisi" type="text" maxlength="<?= Request_shipping_model::NAME_MAX ?>" autocomplete="off" list="<?= $prefix ?>-ekspedisi-list" value="<?= html_escape($val('ekspedisi')) ?>" class="<?= UI_INPUT ?>" placeholder="Mis. JNE">
			<datalist id="<?= $prefix ?>-ekspedisi-list"><?php foreach (Request_shipping_model::EKSPEDISI as $e): ?><option value="<?= html_escape($e) ?>"><?php endforeach; ?></datalist>
		</div>
		<div data-field>
			<label for="<?= $prefix ?>-resi" class="<?= UI_LABEL ?>">No. resi <span class="text-xs font-normal text-ink-600">(opsional — bisa diisi nanti)</span></label>
			<input id="<?= $prefix ?>-resi" name="no_resi" type="text" maxlength="40" autocomplete="off" value="<?= html_escape($val('no_resi')) ?>" class="<?= UI_INPUT ?> font-mono uppercase" placeholder="Mis. JNE0123456789">
		</div>
	</div>
</fieldset>
