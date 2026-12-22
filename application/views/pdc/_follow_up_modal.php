<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Modal "Buat follow up" (migrasi 075), dibuka tombol followup_button() (helpers/pdc_helper.php). Skrip: assets/js/pdc-follow-up.js
 * memilih template sesuai jenis tugas dan mengisi variabel pesan. Variabel: $fu_templates (template aktif). {nama_ba} tidak diisi di
 * sini — diisi nama BA yang login saat WhatsApp dibuka (migrasi 093).
 * Saran produk dari hasil cek kulit (migrasi 092) tampil sebagai tombol di bawah Produk bila tombol pembukanya membawa saran.
 */
?>
<div id="followup-modal" class="fixed inset-0 z-50 hidden items-end justify-center bg-ink-900/40 p-0 sm:items-center sm:p-4" data-modal role="dialog" aria-modal="true" aria-labelledby="followup-title">
	<form class="flex max-h-full w-full max-w-xl flex-col rounded-t-lg bg-white shadow-xl sm:rounded-lg" action="<?= site_url('pdc/follow-up/simpan') ?>" data-ajax-form novalidate
		data-fu-form>
		<div class="flex items-center justify-between border-b border-line-200 px-5 py-4">
			<div class="min-w-0">
				<h3 id="followup-title" class="text-base font-semibold text-ink-900">Buat follow up</h3>
				<p class="truncate text-sm text-ink-600" data-fu-customer-label></p>
			</div>
			<button type="button" class="<?= UI_ICON_BTN ?>" data-modal-close aria-label="Tutup"><?= icon('x', 'h-5 w-5') ?></button>
		</div>
		<div class="scrollbar-thin grid grid-cols-1 gap-4 overflow-y-auto px-5 py-4 sm:grid-cols-2">
			<input type="hidden" name="customer_id"><input type="hidden" name="sumber"><input type="hidden" name="aturan_id"><input type="hidden" name="kunci">
			<p class="hidden rounded-md border border-brand-peach-300 bg-brand-peach-50 px-3 py-2 text-sm text-brand-peach-800 sm:col-span-2" data-fu-consent-warning>
				Pelanggan belum tercatat setuju menerima WhatsApp. Tanyakan dulu, lalu catat di profilnya.</p>
			<div data-field>
				<label for="fu-template" class="<?= UI_LABEL ?>">Template</label>
				<select id="fu-template" name="template_id" class="<?= UI_INPUT ?>" data-fu-template>
					<option value="" data-isi="" data-jenis="">Tanpa template</option>
					<?php foreach ($fu_templates as $t): ?>
						<option value="<?= $t['id'] ?>" data-isi="<?= html_escape($t['isi']) ?>" data-jenis="<?= $t['jenis'] ?>"><?= html_escape($t['nama']) ?></option>
					<?php endforeach; ?>
				</select>
			</div>
			<div data-field>
				<label for="fu-tanggal" class="<?= UI_LABEL ?>">Tanggal follow up <span class="text-red-600">*</span></label>
				<input id="fu-tanggal" name="tanggal_rencana" type="date" min="<?= date('Y-m-d') ?>" max="<?= date('Y-m-d', strtotime('+1 year')) ?>" required class="<?= UI_INPUT ?>">
			</div>
			<div class="sm:col-span-2" data-field>
				<label for="fu-produk" class="<?= UI_LABEL ?>">Produk</label>
				<input id="fu-produk" name="produk" type="text" maxlength="150" autocomplete="off" class="<?= UI_INPUT ?>" placeholder="Mis. Acne Serum 20 ml" data-fu-produk>
				<p class="<?= UI_HELP ?>">Mengisi {produk} di pesan. Bawaan: barang yang terakhir dibeli.</p>
				<div class="mt-2 hidden" data-fu-saran>
					<p class="text-xs font-medium text-ink-600">Saran dari hasil cek kulit — ketuk untuk mengisi {produk}:</p>
					<div class="mt-1 flex flex-wrap gap-2" data-fu-saran-list></div>
				</div>
			</div>
			<div class="sm:col-span-2" data-field>
				<label for="fu-pesan" class="<?= UI_LABEL ?>">Pesan WhatsApp <span class="text-red-600">*</span></label>
				<textarea id="fu-pesan" name="pesan" rows="5" maxlength="<?= Wa_message::MAX_LENGTH ?>" required class="<?= UI_INPUT ?>" data-fu-pesan></textarea>
				<p class="<?= UI_HELP ?>">Boleh diubah. Variabel: <?= implode(', ', array_map(function ($v) { return '{'.$v.'}'; }, array_keys(Wa_message::VARIABLES))) ?>
					— yang masih tersisa harus diisi atau dihapus, kecuali {nama_ba} yang otomatis menjadi nama BA yang mengirim.</p>
			</div>
		</div>
		<div class="flex justify-end gap-2 border-t border-line-200 px-5 py-4">
			<button type="button" class="<?= UI_BTN ?>" data-modal-close>Batal</button>
			<button type="submit" class="<?= UI_BTN_PRIMARY ?>"><?= icon('check', 'h-4 w-4') ?> Simpan follow up</button>
		</div>
	</form>
</div>
