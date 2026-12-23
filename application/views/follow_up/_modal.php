<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Modal follow up WhatsApp Retail (migrasi 094), dibuka retail_followup_button() (helpers/follow_up_helper.php) — buat baru dari
 * profil customer, atau ubah / siapkan pesan dari halaman Follow up (id terisi). Skrip: assets/js/pdc-follow-up.js memilih
 * template & mengisi variabel pesan. {nama_ba} tidak diisi di sini — diisi nama BA saat WhatsApp dibuka.
 * Variabel: $fu_templates (Retail_wa_template_model::usable — template pribadi BA dulu, lalu template bersama).
 */
?>
<div id="followup-modal" class="fixed inset-0 z-50 hidden items-end justify-center bg-ink-900/40 p-0 sm:items-center sm:p-4" data-modal role="dialog" aria-modal="true" aria-labelledby="followup-title">
	<form class="flex max-h-full w-full max-w-xl flex-col rounded-t-lg bg-white shadow-xl sm:rounded-lg" action="<?= site_url('follow-up/simpan') ?>" data-ajax-form novalidate
		data-fu-form>
		<div class="flex items-center justify-between border-b border-line-200 px-5 py-4">
			<div class="min-w-0">
				<h3 id="followup-title" class="text-base font-semibold text-ink-900" data-modal-title>Buat follow up</h3>
				<p class="truncate text-sm text-ink-600" data-fu-customer-label></p>
			</div>
			<button type="button" class="<?= UI_ICON_BTN ?>" data-modal-close aria-label="Tutup"><?= icon('x', 'h-5 w-5') ?></button>
		</div>
		<div class="scrollbar-thin grid grid-cols-1 gap-4 overflow-y-auto px-5 py-4 sm:grid-cols-2">
			<input type="hidden" name="id"><input type="hidden" name="customer_id">
			<p class="hidden rounded-md border border-brand-peach-300 bg-brand-peach-50 px-3 py-2 text-sm text-brand-peach-800 sm:col-span-2"
				data-fu-recent-warning></p>
			<div data-field>
				<label for="fu-template" class="<?= UI_LABEL ?>">Template</label>
				<select id="fu-template" name="template_id" class="<?= UI_INPUT ?>" data-fu-template>
					<option value="" data-isi="" data-jenis="">Tanpa template</option>
					<?php foreach ($fu_templates as $t): ?>
						<option value="<?= $t['id'] ?>" data-isi="<?= html_escape($t['isi']) ?>" data-jenis="<?= $t['jenis'] ?>">
							<?= html_escape($t['nama']).($t['pemilik_id'] ? ' (milik saya)' : '') ?></option>
					<?php endforeach; ?>
				</select>
				<p class="<?= UI_HELP ?>"><a href="<?= site_url('follow-up/template') ?>" class="font-medium text-accent-strong hover:underline">Atur template saya</a></p>
			</div>
			<div data-field>
				<label for="fu-tanggal" class="<?= UI_LABEL ?>">Tanggal follow up <span class="text-red-600">*</span></label>
				<input id="fu-tanggal" name="tanggal_rencana" type="date" min="<?= date('Y-m-d') ?>" max="<?= date('Y-m-d', strtotime('+1 year')) ?>" required class="<?= UI_INPUT ?>">
			</div>
			<div class="sm:col-span-2" data-field>
				<label for="fu-produk" class="<?= UI_LABEL ?>">Produk</label>
				<input id="fu-produk" name="produk" type="text" maxlength="150" autocomplete="off" class="<?= UI_INPUT ?>" placeholder="Mis. Acne Serum 20 ml" data-fu-produk>
				<p class="<?= UI_HELP ?>">Mengisi {produk} di pesan.</p>
			</div>
			<div class="sm:col-span-2" data-field>
				<label for="fu-catatan" class="<?= UI_LABEL ?>">Catatan untuk diri sendiri</label>
				<input id="fu-catatan" name="catatan" type="text" maxlength="1000" autocomplete="off" class="<?= UI_INPUT ?>" placeholder="Mis. tanya hasil pemakaian minggu pertama">
				<p class="<?= UI_HELP ?>">Tidak ikut terkirim ke customer.</p>
			</div>
			<div class="sm:col-span-2" data-field>
				<label for="fu-pesan" class="<?= UI_LABEL ?>">Pesan WhatsApp <span class="text-red-600">*</span></label>
				<textarea id="fu-pesan" name="pesan" rows="5" maxlength="<?= Wa_message::MAX_LENGTH ?>" required class="<?= UI_INPUT ?>" data-fu-pesan></textarea>
				<p class="<?= UI_HELP ?>">Boleh diubah. Variabel: <?= implode(', ', array_map(function ($v) { return '{'.$v.'}'; }, array_keys(Wa_message::RETAIL_VARIABLES))) ?>
					— yang masih tersisa harus diisi atau dihapus, kecuali {nama_ba} yang otomatis menjadi nama Anda.</p>
			</div>
		</div>
		<div class="flex justify-end gap-2 border-t border-line-200 px-5 py-4">
			<button type="button" class="<?= UI_BTN ?>" data-modal-close>Batal</button>
			<button type="submit" class="<?= UI_BTN_PRIMARY ?>"><?= icon('check', 'h-4 w-4') ?> Simpan follow up</button>
		</div>
	</form>
</div>
