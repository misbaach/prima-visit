<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Tambah customer (Customer::tambah, izin customer.create, keputusan 20 Des 2026) — mis. orang yang cek kulit di Primaderma Center
 * tanpa belanja. Wilayah berantai memakai assets/js/customer-ubah.js (data-customer-edit). Variabel: $provinsi (kode => nama)
 */
?>

<?= page_header('Tambah customer', 'Untuk orang yang datang ke Primaderma Center tanpa belanja (mis. cek kulit). Pembeli kasir tercatat otomatis dari Jubelio.') ?>

<form class="<?= UI_CARD ?> max-w-3xl" action="<?= site_url('customer/simpan') ?>" data-ajax-form data-reset="false" novalidate data-customer-edit data-customer-create data-area="null">
	<div class="grid grid-cols-1 gap-4 p-5 sm:grid-cols-2">
		<div class="sm:col-span-2" data-field>
			<label for="ct-nama" class="<?= UI_LABEL ?>">Nama customer <span class="text-red-600">*</span></label>
			<input id="ct-nama" name="nama_customer" type="text" maxlength="150" autocomplete="off" class="<?= UI_INPUT ?> uppercase" autocapitalize="characters">
		</div>
		<div data-field>
			<label for="ct-hp" class="<?= UI_LABEL ?>">Nomor HP <span class="text-red-600">*</span></label>
			<input id="ct-hp" name="no_hp" type="tel" inputmode="tel" maxlength="25" autocomplete="off" placeholder="08…" class="<?= UI_INPUT ?>">
		</div>
		<div data-field>
			<label for="ct-lahir" class="<?= UI_LABEL ?>">Tanggal lahir</label>
			<input id="ct-lahir" name="tanggal_lahir" type="date" max="<?= date('Y-m-d') ?>" class="<?= UI_INPUT ?>">
		</div>
		<fieldset data-field>
			<legend class="<?= UI_LABEL ?>">Gender <span class="text-red-600">*</span></legend>
			<div class="mt-1 flex flex-wrap gap-4">
				<?php foreach (Customer_model::GENDERS as $g): ?>
					<label class="inline-flex min-h-11 cursor-pointer items-center gap-2 text-sm text-ink-800"><input type="radio" name="gender" value="<?= $g ?>" class="h-4 w-4"> <?= $g ?></label>
				<?php endforeach; ?>
			</div>
		</fieldset>
		<div data-field>
			<label for="ct-kulit" class="<?= UI_LABEL ?>">Tipe kulit</label>
			<select id="ct-kulit" name="tipe_kulit" class="<?= UI_INPUT ?>">
				<option value="">Belum diketahui</option>
				<?php foreach (Customer_model::SKIN_TYPES as $t): ?><option value="<?= $t ?>"><?= $t ?></option><?php endforeach; ?>
			</select>
		</div>
		<div data-field>
			<label for="ct-prov" class="<?= UI_LABEL ?>">Provinsi</label>
			<select id="ct-prov" class="<?= UI_INPUT ?>" data-ce-prov>
				<option value="">Pilih provinsi</option>
				<?php foreach ($provinsi as $kode => $nama): ?><option value="<?= $kode ?>"><?= html_escape($nama) ?></option><?php endforeach; ?>
			</select>
		</div>
		<div data-field>
			<label for="ct-kab" class="<?= UI_LABEL ?>">Kota / kabupaten</label>
			<select id="ct-kab" class="<?= UI_INPUT ?>" data-ce-kab disabled><option value="">Pilih kota/kabupaten</option></select>
		</div>
		<div data-field>
			<label for="ct-kec" class="<?= UI_LABEL ?>">Kecamatan</label>
			<select id="ct-kec" name="kecamatan_kode" class="<?= UI_INPUT ?>" data-ce-kec disabled><option value="">Pilih kecamatan</option></select>
		</div>
		<div data-field>
			<label for="ct-alamat" class="<?= UI_LABEL ?>">Detail alamat</label>
			<input id="ct-alamat" name="alamat" type="text" maxlength="255" autocomplete="off" class="<?= UI_INPUT ?>" placeholder="Jalan, nomor rumah, RT/RW">
		</div>
		<p class="text-xs text-ink-600 sm:col-span-2">Customer baru tercatat bergabung di Primaderma Center hari ini (kode SDA-PDC-…) dan tampil di daftar <span class="font-medium text-ink-800">Semua customer</span> — masuk daftar Pembeli Primaderma Center setelah belanja di kasir. Satu nomor HP = satu customer: nomor yang sudah terdaftar akan ditolak.</p>
	</div>
	<div class="flex justify-end gap-2 border-t border-line-200 px-5 py-4">
		<a href="<?= site_url('customer') ?>" class="<?= UI_BTN ?>">Batal</a>
		<button type="submit" class="<?= UI_BTN_PRIMARY ?>"><?= icon('check', 'h-4 w-4') ?> Simpan customer</button>
	</div>
</form>

<?= page_script('customer-ubah') ?>
