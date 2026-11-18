<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Pilihan cara kirim tester & sample saat Manager Retail menyetujui (migrasi 047) — halaman surat & halaman link TTD.
 * Tanpa JS semua isian tampil; di halaman surat permohonan-lihat.js menyembunyikan isian yang tidak relevan.
 * Variabel: $input (isian sebelumnya: cara_kirim, pengantar, no_resi — boleh kosong), $prefix (awalan id unik)
 */
$input = isset($input) && is_array($input) ? $input : array();
$val = function ($k) use ($input) { return isset($input[$k]) ? (string) $input[$k] : ''; };
?>
<fieldset class="mt-4 rounded-lg border border-line-200 p-3" data-ship>
	<legend class="px-1 text-sm font-medium text-ink-900">Cara kirim tester &amp; sample <span class="text-red-600">*</span></legend>
	<div class="grid grid-cols-1 gap-2 sm:grid-cols-2" data-field>
		<?php foreach (array('Pandu' => array('Pandu', 'Jasa ekspedisi dari gudang ke toko'), 'Antar' => array('Diantar sendiri', 'Diambil di gudang lalu diantar ke toko')) as $value => $c): ?>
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
		<label for="<?= $prefix ?>-pengantar" class="<?= UI_LABEL ?>">Diantar oleh <span class="text-xs font-normal text-ink-600">(bila diantar sendiri)</span></label>
		<select id="<?= $prefix ?>-pengantar" name="pengantar" class="<?= UI_INPUT ?>">
			<option value="">Pilih pengantar</option>
			<?php foreach (Request_shipping_model::PENGANTAR as $k => $label): ?><option value="<?= $k ?>" <?= $val('pengantar') === $k ? 'selected' : '' ?>><?= $label ?></option><?php endforeach; ?>
		</select>
	</div>
	<div class="mt-3" data-field data-ship-when="Pandu">
		<label for="<?= $prefix ?>-resi" class="<?= UI_LABEL ?>">No. resi Pandu <span class="text-xs font-normal text-ink-600">(opsional — bisa diisi nanti)</span></label>
		<input id="<?= $prefix ?>-resi" name="no_resi" type="text" maxlength="40" autocomplete="off" value="<?= html_escape($val('no_resi')) ?>" class="<?= UI_INPUT ?> font-mono uppercase" placeholder="Mis. PND123456789">
	</div>
</fieldset>
