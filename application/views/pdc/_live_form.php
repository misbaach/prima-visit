<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Modal lapor / ubah sesi live (Pdc_live::simpan). Variabel: $accounts (akun yang dipegang BA hari ini).
 * Diisi lewat data-fill tombol "Lapor sesi live" / "Ubah"; tetap=1 dikirim setelah peringatan "mungkin ganda" (pdc-live.js).
 */
$platform = Pdc_live_setting_model::PLATFORMS;
?>
<div id="live-modal" class="fixed inset-0 z-50 hidden items-end justify-center bg-ink-900/40 p-0 sm:items-center sm:p-4" data-modal role="dialog" aria-modal="true" aria-labelledby="live-modal-title">
	<form class="flex max-h-full w-full max-w-lg flex-col rounded-t-lg bg-white shadow-xl sm:rounded-lg" action="<?= site_url('pdc/live/simpan') ?>" data-ajax-form novalidate data-live-form>
		<div class="flex items-center justify-between gap-3 border-b border-line-200 px-5 py-4">
			<h3 id="live-modal-title" class="min-w-0 text-base font-semibold text-ink-900" data-modal-title>Lapor sesi live</h3>
			<button type="button" class="<?= UI_ICON_BTN ?>" data-modal-close aria-label="Tutup"><?= icon('x', 'h-5 w-5') ?></button>
		</div>
		<div class="scrollbar-thin space-y-5 overflow-y-auto px-5 py-4">
			<input type="hidden" name="id">
			<input type="hidden" name="tetap">
			<div data-field>
				<label for="lv-akun" class="<?= UI_LABEL ?>">Akun live <span class="text-red-600">*</span></label>
				<select id="lv-akun" name="akun_id" required class="<?= UI_INPUT ?>">
					<?php foreach ($accounts as $a): ?><option value="<?= (int) $a['id'] ?>"><?= html_escape($a['nama_toko'].' · '.$platform[$a['platform']]) ?></option><?php endforeach; ?>
				</select>
			</div>
			<div data-field>
				<label for="lv-mulai" class="<?= UI_LABEL ?>">Tanggal & jam mulai <span class="text-red-600">*</span></label>
				<input id="lv-mulai" name="mulai" type="datetime-local" required max="<?= date('Y-m-d\TH:i') ?>" class="<?= UI_INPUT ?>">
			</div>
			<fieldset data-field>
				<legend class="<?= UI_LABEL ?>">Durasi <span class="text-red-600">*</span></legend>
				<p class="<?= UI_HELP ?>" id="lv-durasi-help">Salin dari layar "Live Berakhir". TikTok hanya menampilkan menit — detik boleh kosong.</p>
				<div class="mt-1.5 grid grid-cols-3 gap-2">
					<?php foreach (array('jam' => array('Jam', 24), 'menit' => array('Menit', 59), 'detik' => array('Detik', 59)) as $name => $f): ?>
						<label class="block text-xs text-ink-600"><?= $f[0] ?>
							<input name="<?= $name ?>" type="number" inputmode="numeric" min="0" max="<?= $f[1] ?>" placeholder="0" aria-describedby="lv-durasi-help"
								class="<?= UI_INPUT ?> tabular"></label>
					<?php endforeach; ?>
				</div>
			</fieldset>
			<?php $this->load->view('partials/photo_input', array('name' => 'foto', 'label' => 'Foto layar "Live Berakhir"', 'id' => 'lv-foto',
				'hint' => 'Wajib untuk laporan baru. Saat mengubah laporan, kosongkan bila foto tidak diganti.')); ?>
			<div data-field>
				<label for="lv-omzet" class="<?= UI_LABEL ?>">Omzet sementara (opsional)</label>
				<div class="relative">
					<span class="pointer-events-none absolute left-3 top-1/2 mt-0.5 -translate-y-1/2 text-sm text-ink-600">Rp</span>
					<input id="lv-omzet" name="omzet" type="text" inputmode="numeric" maxlength="15" class="<?= UI_INPUT ?> pl-9 tabular" aria-describedby="lv-omzet-help">
				</div>
				<p class="<?= UI_HELP ?>" id="lv-omzet-help">Angka "Penjualan" (Shopee) atau "GMV Teratribusi" (TikTok) di layar. Hanya untuk pantauan.</p>
			</div>
			<div data-field>
				<label for="lv-catatan" class="<?= UI_LABEL ?>">Catatan (opsional)</label>
				<textarea id="lv-catatan" name="catatan" rows="2" maxlength="255" class="<?= UI_INPUT ?>" placeholder="Mis. live terputus lalu disambung"></textarea>
			</div>
			<p class="hidden items-start gap-2 rounded-lg bg-amber-100/70 px-3 py-2 text-sm text-amber-900" role="alert" data-live-dup></p>
		</div>
		<div class="flex justify-end gap-2 border-t border-line-200 px-5 py-4">
			<button type="button" class="<?= UI_BTN ?>" data-modal-close>Batal</button>
			<button type="submit" class="<?= UI_BTN_PRIMARY ?>"><?= icon('check', 'h-4 w-4') ?> Simpan laporan</button>
		</div>
	</form>
</div>
<?= page_script('photo-input') ?>
<?= page_script('pdc-live') ?>
