<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Modal "Ubah data customer" (Admin, izin customer.edit — fitur 6). Nama, gender, tanggal lahir & alamat terkunci di form LogBook,
 * jadi salah ketik diperbaiki di sini. Skrip: assets/js/customer-ubah.js (wilayah berantai).
 * Variabel: $c (Customer_model::find), $edit (provinsi, area tersimpan | NULL)
 */
$area = $edit['area'];
?>
<div id="customer-edit-modal" class="fixed inset-0 z-50 hidden items-end justify-center bg-ink-900/40 p-0 sm:items-center sm:p-4" data-modal role="dialog" aria-modal="true" aria-labelledby="customer-edit-title">
	<form class="flex max-h-full w-full max-w-xl flex-col rounded-t-lg bg-white shadow-xl sm:rounded-lg" action="<?= site_url('customer/ubah/'.$c['id']) ?>" data-ajax-form novalidate data-customer-edit
		data-area="<?= html_escape(json_encode($area ? array('p' => $area['provinsi_kode'], 'k' => $area['kabupaten_kode'], 'c' => $area['kecamatan_kode']) : NULL)) ?>">
		<div class="flex items-center justify-between border-b border-line-200 px-5 py-4">
			<h3 id="customer-edit-title" class="text-base font-semibold text-ink-900">Ubah data customer</h3>
			<button type="button" class="<?= UI_ICON_BTN ?>" data-modal-close aria-label="Tutup"><?= icon('x', 'h-5 w-5') ?></button>
		</div>
		<div class="scrollbar-thin grid grid-cols-1 gap-4 overflow-y-auto px-5 py-4 sm:grid-cols-2">
			<div class="sm:col-span-2" data-field>
				<label for="ce-nama" class="<?= UI_LABEL ?>">Nama customer <span class="text-red-600">*</span></label>
				<input id="ce-nama" name="nama_customer" type="text" maxlength="150" autocomplete="off" class="<?= UI_INPUT ?> uppercase" autocapitalize="characters">
			</div>
			<div data-field>
				<label for="ce-hp" class="<?= UI_LABEL ?>">Nomor HP <span class="text-red-600">*</span></label>
				<input id="ce-hp" name="no_hp" type="tel" inputmode="tel" maxlength="25" autocomplete="off" class="<?= UI_INPUT ?>">
			</div>
			<div data-field>
				<label for="ce-lahir" class="<?= UI_LABEL ?>">Tanggal lahir</label>
				<input id="ce-lahir" name="tanggal_lahir" type="date" max="<?= date('Y-m-d') ?>" class="<?= UI_INPUT ?>">
			</div>
			<fieldset class="sm:col-span-2" data-field>
				<legend class="<?= UI_LABEL ?>">Gender</legend>
				<div class="mt-1 flex flex-wrap gap-4">
					<?php foreach (Customer_model::GENDERS as $g): ?>
						<label class="inline-flex min-h-11 cursor-pointer items-center gap-2 text-sm text-ink-800"><input type="radio" name="gender" value="<?= $g ?>" class="h-4 w-4"> <?= $g ?></label>
					<?php endforeach; ?>
				</div>
			</fieldset>
			<div data-field>
				<label for="ce-prov" class="<?= UI_LABEL ?>">Provinsi</label>
				<select id="ce-prov" class="<?= UI_INPUT ?>" data-ce-prov>
					<option value="">Pilih provinsi</option>
					<?php foreach ($edit['provinsi'] as $kode => $nama): ?><option value="<?= $kode ?>"><?= html_escape($nama) ?></option><?php endforeach; ?>
				</select>
			</div>
			<div data-field>
				<label for="ce-kab" class="<?= UI_LABEL ?>">Kota / kabupaten</label>
				<select id="ce-kab" class="<?= UI_INPUT ?>" data-ce-kab disabled><option value="">Pilih kota/kabupaten</option></select>
			</div>
			<div class="sm:col-span-2" data-field>
				<label for="ce-kec" class="<?= UI_LABEL ?>">Kecamatan</label>
				<select id="ce-kec" name="kecamatan_kode" class="<?= UI_INPUT ?>" data-ce-kec disabled><option value="">Pilih kecamatan</option></select>
			</div>
			<div class="sm:col-span-2" data-field>
				<label for="ce-alamat" class="<?= UI_LABEL ?>">Detail alamat</label>
				<input id="ce-alamat" name="alamat" type="text" maxlength="255" autocomplete="off" class="<?= UI_INPUT ?>" placeholder="Jalan, nomor rumah, RT/RW">
			</div>
			<p class="text-xs text-ink-600 sm:col-span-2">Nama &amp; nomor HP ikut diperbarui di riwayat LogBook customer ini. Data ini terkunci di form LogBook BA.</p>
		</div>
		<div class="flex justify-end gap-2 border-t border-line-200 px-5 py-4 pb-[calc(1rem+env(safe-area-inset-bottom,0px))] sm:pb-4">
			<button type="button" class="<?= UI_BTN ?>" data-modal-close>Batal</button>
			<button type="submit" class="<?= UI_BTN_PRIMARY ?>" data-modal-submit><?= icon('check', 'h-4 w-4') ?> Simpan</button>
		</div>
	</form>
</div>
