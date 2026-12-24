<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Edit LogBook oleh Admin (izin logbook.edit, migrasi 105; Logbook::ubah → Logbook_edit_model).
 * Variabel: $lb (Logbook_edit_model::find), $history, $products (semua, id => produk), $bas, $stores, $provinsi, $kabupaten,
 *           $kecamatan, $opsi (kebutuhan), $topics
 */
$groups = array(
	'Tester'   => array('label' => 'Produk Tester', 'src' => 'Tester', 'hint' => 'Tanpa jumlah; tidak mengubah stok.'),
	'Sample'   => array('label' => 'Produk Sample', 'src' => 'Sample', 'hint' => 'Selisih jumlah dikoreksi di stok toko.'),
	'Purchase' => array('label' => 'Produk Dibeli', 'src' => 'Jual', 'hint' => 'Selisih jumlah dikoreksi di stok toko. Harga produk lama tetap harga saat dicatat.'),
);
$on_lb = array();
foreach ($lb['items'] as $it) $on_lb[$it['jenis_item'].':'.$it['produk_id']] = TRUE;
$options = array();   // pilihan per jenis: produk aktif + produk yang sudah tercatat di LogBook ini (walau kini nonaktif)
foreach ($groups as $key => $g){
	$options[$key] = array_filter($products, function ($p) use ($g, $key, $on_lb) {
		return $p['jenis'] === $g['src'] && ($p['status_aktif'] || isset($on_lb[$key.':'.$p['id']]));
	});
}
$area  = $lb['area'];
$needs = $lb['kebutuhan_kulit'] ? explode(',', $lb['kebutuhan_kulit']) : array();
$fu_locked = $lb['status_follow_up'] && $lb['status_follow_up'] !== 'direncanakan';
$row_i = 0;
$waktu = function ($dt) { return tanggal_indo($dt, 'short').' '.substr($dt, 0, 4).' · '.date('H.i', strtotime($dt)); };
$item_row = function ($key, $item) use (&$row_i, $options) {
	$i = $row_i++;
	ob_start(); ?>
	<div class="flex flex-wrap items-center gap-2 rounded-lg border border-line-200 p-2.5 sm:flex-nowrap" data-item-row>
		<input type="hidden" name="items[<?= $i ?>][jenis_item]" value="<?= $key ?>">
		<select name="items[<?= $i ?>][produk_id]" class="<?= UI_CONTROL ?> w-full min-w-0 px-2.5 py-2 sm:flex-1" aria-label="Produk">
			<option value="">Pilih produk</option>
			<?php foreach ($options[$key] as $p): ?>
				<option value="<?= $p['id'] ?>" <?= $item && (int) $item['produk_id'] === (int) $p['id'] ? 'selected' : '' ?>><?= html_escape($p['kode_barang'].' · '.$p['nama_produk']) ?><?= $p['status_aktif'] ? '' : ' (nonaktif)' ?></option>
			<?php endforeach; ?>
		</select>
		<?php if ($key !== 'Tester'): ?>
			<label class="sr-only" for="qty-<?= $i ?>">Jumlah</label>
			<input id="qty-<?= $i ?>" type="number" name="items[<?= $i ?>][jumlah]" min="1" max="<?= Logbook_model::MAX_ITEM_QTY ?>" required value="<?= $item ? (int) $item['jumlah'] : 1 ?>" class="<?= UI_CONTROL ?> w-24 px-2.5 py-2 text-center tabular">
		<?php endif; ?>
		<button type="button" class="<?= UI_ICON_BTN ?> ml-auto hover:text-red-600 sm:ml-0" data-remove-item aria-label="Hapus baris"><?= icon('trash', 'h-4 w-4') ?></button>
	</div>
	<?php return ob_get_clean();
};
?>

<?= page_header('Edit LogBook #'.$lb['id'], 'Perbaiki isian LogBook. Stok toko, data kunjungan customer & follow up ikut dikoreksi otomatis.') ?>

<form action="<?= site_url('logbook/perbarui/'.$lb['id']) ?>" class="grid grid-cols-1 gap-6 pb-24 lg:grid-cols-3 lg:pb-0" data-ajax-form data-reset="false" data-guard-unsaved data-logbook-edit novalidate>
	<div class="space-y-6 lg:col-span-2">

		<!-- 1. Kunjungan -->
		<section class="<?= UI_CARD ?> p-5">
			<h2 class="text-base font-semibold text-ink-900">Kunjungan</h2>
			<p class="mt-0.5 text-sm text-ink-600">Dicatat <?= html_escape($waktu($lb['dibuat_pada'])) ?> oleh <?= html_escape($lb['ba_nama']) ?>.</p>
			<div class="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-2">
				<div data-field>
					<label for="tanggal" class="<?= UI_LABEL ?>">Tanggal <span class="text-red-600">*</span></label>
					<input id="tanggal" name="tanggal" type="date" required max="<?= date('Y-m-d') ?>" value="<?= html_escape($lb['tanggal']) ?>" class="<?= UI_INPUT ?>">
				</div>
				<div data-field>
					<label for="jam_kunjungan" class="<?= UI_LABEL ?>">Jam kunjungan <span class="text-red-600">*</span></label>
					<input id="jam_kunjungan" name="jam_kunjungan" type="time" required value="<?= html_escape(substr($lb['jam_kunjungan'], 0, 5)) ?>" class="<?= UI_INPUT ?>">
				</div>
				<div data-field>
					<label for="ba_id" class="<?= UI_LABEL ?>">Beauty Advisor <span class="text-red-600">*</span></label>
					<select id="ba_id" name="ba_id" required class="<?= UI_INPUT ?>" data-combobox data-placeholder="Cari BA…">
						<?php if ( ! isset($bas[$lb['ba_id']])): ?><option value="<?= (int) $lb['ba_id'] ?>" selected><?= html_escape($lb['ba_nama']) ?></option><?php endif; ?>
						<?php foreach ($bas as $b): ?>
							<option value="<?= (int) $b['id'] ?>" <?= (int) $b['id'] === (int) $lb['ba_id'] ? 'selected' : '' ?>><?= html_escape($b['nama_lengkap']) ?><?= empty($b['status_aktif']) ? ' (nonaktif)' : '' ?></option>
						<?php endforeach; ?>
					</select>
				</div>
				<div data-field>
					<label for="store_id" class="<?= UI_LABEL ?>">Toko <span class="text-red-600">*</span></label>
					<select id="store_id" name="store_id" required class="<?= UI_INPUT ?>" data-combobox data-placeholder="Cari toko…">
						<?php foreach ($stores as $s): ?>
							<option value="<?= (int) $s['id'] ?>" <?= (int) $s['id'] === (int) $lb['store_id'] ? 'selected' : '' ?>><?= html_escape($s['nama_toko'].($s['nama_kota'] ? ' · '.$s['nama_kota'] : '')) ?></option>
						<?php endforeach; ?>
					</select>
					<p class="<?= UI_HELP ?>">Toko diganti: stok produk dikembalikan ke toko lama &amp; dikurangi di toko baru.</p>
				</div>
			</div>
		</section>

		<!-- 2. Customer -->
		<section class="<?= UI_CARD ?> p-5">
			<h2 class="text-base font-semibold text-ink-900">Customer</h2>
			<div class="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-2">
				<div data-field>
					<label for="no_hp" class="<?= UI_LABEL ?>">Nomor HP <span class="text-red-600">*</span></label>
					<input id="no_hp" name="no_hp" type="tel" inputmode="numeric" required autocomplete="off" value="<?= html_escape(format_hp($lb['no_hp'])) ?>" class="<?= UI_INPUT ?>" data-phone data-original="<?= html_escape($lb['no_hp']) ?>">
					<p class="<?= UI_HELP ?>">Nomor diganti: LogBook pindah ke customer pemilik nomor itu, atau customer baru.</p>
				</div>
				<div data-field>
					<label for="nama_customer" class="<?= UI_LABEL ?>">Nama customer <span class="text-red-600">*</span></label>
					<input id="nama_customer" name="nama_customer" type="text" required maxlength="150" value="<?= html_escape($lb['nama_customer']) ?>" class="<?= UI_INPUT ?> uppercase" autocapitalize="characters">
				</div>
				<p class="rounded-md bg-paper px-3 py-2 text-xs text-ink-600 sm:col-span-2">
					Nama &amp; alamat di sini hanya mengubah catatan LogBook ini. Gender, tanggal lahir, tipe kulit &amp; profil customer diubah di
					<a class="<?= UI_LINK ?>" href="<?= site_url('customer/lihat/'.(int) $lb['customer_id']) ?>">Data Customer<?= $lb['kode_customer'] ? ' '.html_escape($lb['kode_customer']) : '' ?></a>.
				</p>

				<div class="sm:col-span-2" data-wilayah>
					<p class="text-sm font-semibold text-ink-900">Alamat</p>
					<div class="mt-2 grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-3">
						<div class="sm:col-span-2 xl:col-span-1" data-field>
							<label for="provinsi_kode" class="<?= UI_LABEL ?>">Provinsi <span class="text-red-600">*</span></label>
							<select id="provinsi_kode" name="provinsi_kode" class="<?= UI_INPUT ?>" data-combobox data-placeholder="Cari provinsi…">
								<option value="">Pilih provinsi</option>
								<?php foreach ($provinsi as $kode => $nama): ?><option value="<?= $kode ?>" <?= $area && $area['provinsi_kode'] === (string) $kode ? 'selected' : '' ?>><?= html_escape($nama) ?></option><?php endforeach; ?>
							</select>
						</div>
						<div data-field>
							<label for="kabupaten_kode" class="<?= UI_LABEL ?>">Kota / Kabupaten <span class="text-red-600">*</span></label>
							<select id="kabupaten_kode" name="kabupaten_kode" class="<?= UI_INPUT ?>" data-combobox data-placeholder="Cari kota/kabupaten…" data-empty="Pilih provinsi dulu" <?= $kabupaten ? '' : 'disabled' ?>>
								<option value="">Pilih kota/kabupaten</option>
								<?php foreach ($kabupaten as $k): ?><option value="<?= $k['kode'] ?>" <?= $area['kabupaten_kode'] === $k['kode'] ? 'selected' : '' ?>><?= html_escape($k['nama']) ?></option><?php endforeach; ?>
							</select>
						</div>
						<div data-field>
							<label for="kecamatan_kode" class="<?= UI_LABEL ?>">Kecamatan <span class="text-red-600">*</span></label>
							<select id="kecamatan_kode" name="kecamatan_kode" class="<?= UI_INPUT ?>" data-combobox data-placeholder="Cari kecamatan…" data-empty="Pilih kota/kabupaten dulu" <?= $kecamatan ? '' : 'disabled' ?>>
								<option value="">Pilih kecamatan</option>
								<?php foreach ($kecamatan as $k): ?><option value="<?= $k['kode'] ?>" <?= $area['kecamatan_kode'] === $k['kode'] ? 'selected' : '' ?>><?= html_escape($k['nama']) ?></option><?php endforeach; ?>
							</select>
						</div>
					</div>
					<div class="mt-3" data-field>
						<label for="alamat" class="<?= UI_LABEL ?>">Detail alamat <span class="text-xs font-normal text-ink-600">(opsional)</span></label>
						<textarea id="alamat" name="alamat" rows="2" maxlength="255" class="<?= UI_INPUT ?>"><?= html_escape($lb['alamat']) ?></textarea>
					</div>
				</div>

				<fieldset class="sm:col-span-2">
					<legend class="<?= UI_LABEL ?>">Kebutuhan kulit <span class="text-xs font-normal text-ink-600">(boleh lebih dari satu)</span></legend>
					<div class="flex flex-wrap gap-2">
						<?php foreach ($opsi['kebutuhan'] as $k): ?>
							<label class="inline-flex min-h-11 mouse:lg:min-h-9 cursor-pointer items-center gap-2 rounded-md border border-line-300 px-3 text-sm text-ink-900 hover:border-line-500 has-[:checked]:border-accent has-[:checked]:bg-brand-pink-50 has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-accent">
								<input type="checkbox" name="kebutuhan[]" value="<?= html_escape($k) ?>" class="h-4 w-4 shrink-0" <?= in_array($k, $needs, TRUE) ? 'checked' : '' ?>> <?= html_escape($k) ?>
							</label>
						<?php endforeach; ?>
					</div>
				</fieldset>
				<div class="sm:col-span-2" data-field>
					<label for="kebutuhan_lain" class="<?= UI_LABEL ?>">Kebutuhan lain <span class="text-xs font-normal text-ink-600">(opsional)</span></label>
					<textarea id="kebutuhan_lain" name="kebutuhan_lain" rows="2" maxlength="255" class="<?= UI_INPUT ?>"><?= html_escape($lb['kebutuhan_lain']) ?></textarea>
				</div>
			</div>
		</section>

		<!-- 3. Topik edukasi -->
		<section class="<?= UI_CARD ?> p-5" data-field>
			<label for="topik_edukasi" class="text-base font-semibold text-ink-900">Topik edukasi <span class="text-red-600">*</span></label>
			<div class="mt-3 flex flex-wrap gap-2">
				<?php foreach ($topics as $t): ?>
					<button type="button" class="min-h-11 rounded-full border border-line-200 px-3.5 py-1 text-sm text-ink-600 mouse:lg:min-h-8 lg:text-xs hover:border-brand-pink-300 hover:bg-brand-pink-50 hover:text-accent-strong" data-topic="<?= html_escape($t) ?>"><?= html_escape($t) ?></button>
				<?php endforeach; ?>
			</div>
			<textarea id="topik_edukasi" name="topik_edukasi" rows="3" required minlength="3" maxlength="2000" class="<?= UI_INPUT ?> mt-3"><?= html_escape($lb['topik_edukasi']) ?></textarea>
		</section>

		<!-- 4. Produk -->
		<section class="<?= UI_CARD ?> p-5">
			<h2 class="text-base font-semibold text-ink-900">Produk Demo &amp; Pembelian</h2>
			<p class="mt-1 text-sm text-ink-600">Minimal satu produk. Stok kurang ditolak saat disimpan — tambah stok toko dulu bila perlu.</p>
			<div class="mt-4 space-y-5">
				<?php foreach ($groups as $key => $g): ?>
					<div data-group="<?= $key ?>">
						<div class="flex items-center justify-between gap-3">
							<div class="flex items-center gap-2"><?= type_badge($key) ?> <span class="text-sm font-medium text-ink-900"><?= $g['label'] ?></span></div>
							<button type="button" class="<?= UI_BTN_TEXT ?> -my-2" data-add-item="<?= $key ?>"><?= icon('plus', 'h-4 w-4') ?> Tambah</button>
						</div>
						<p class="mt-0.5 text-xs text-ink-600"><?= $g['hint'] ?></p>
						<div class="mt-2 space-y-2" data-rows>
							<?php foreach ($lb['items'] as $it): if ($it['jenis_item'] === $key) echo $item_row($key, $it); endforeach; ?>
						</div>
						<template data-row-template="<?= $key ?>"><?= $item_row($key, NULL) ?></template>
					</div>
				<?php endforeach; ?>
			</div>
		</section>

		<!-- 5. Follow-up -->
		<section class="<?= UI_CARD ?> p-5">
			<h2 class="text-base font-semibold text-ink-900">Rencana Follow-up <span class="text-sm font-normal text-ink-500">(opsional)</span></h2>
			<?php if ($fu_locked): ?>
				<p class="mt-2 rounded-md bg-brand-peach-50 px-3 py-2 text-xs text-brand-peach-800">Follow up WA dari LogBook ini sudah <b class="font-medium"><?= html_escape($lb['status_follow_up']) ?></b> — perubahan di sini hanya mengubah catatan LogBook, follow up-nya tidak diubah.</p>
			<?php else: ?>
				<p class="mt-1 text-sm text-ink-600">Follow up WA yang masih direncanakan ikut diperbarui; tanggal dikosongkan = follow up dibatalkan.</p>
			<?php endif; ?>
			<div class="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-3">
				<div data-field>
					<label for="tanggal_follow_up" class="<?= UI_LABEL ?>">Tanggal</label>
					<input id="tanggal_follow_up" name="tanggal_follow_up" type="date" value="<?= html_escape((string) $lb['tanggal_follow_up']) ?>" class="<?= UI_INPUT ?>">
				</div>
				<div class="sm:col-span-2" data-field>
					<label for="catatan_follow_up" class="<?= UI_LABEL ?>">Catatan</label>
					<input id="catatan_follow_up" name="catatan_follow_up" type="text" maxlength="1000" value="<?= html_escape((string) $lb['catatan_follow_up']) ?>" class="<?= UI_INPUT ?>">
				</div>
			</div>
		</section>

		<!-- 6. Foto -->
		<section class="<?= UI_CARD ?> space-y-3 p-5">
			<h2 class="text-base font-semibold text-ink-900">Foto Bersama Customer <span class="text-sm font-normal text-ink-500">(opsional)</span></h2>
			<?php if ($lb['foto']): ?>
				<div class="flex items-center gap-3 rounded-lg border border-line-200 p-2" data-photo-current>
					<a href="<?= site_url('logbook/foto/'.$lb['id']) ?>" target="_blank" rel="noopener" class="shrink-0">
						<img src="<?= site_url('logbook/foto/'.$lb['id']) ?>" alt="Foto LogBook saat ini" class="h-20 w-20 rounded-md bg-line-100 object-cover" loading="lazy">
					</a>
					<div class="min-w-0 flex-1 text-sm">
						<p class="font-medium text-ink-900">Foto saat ini</p>
						<label class="mt-1 inline-flex min-h-11 mouse:lg:min-h-9 cursor-pointer items-center gap-2 text-ink-700">
							<input type="checkbox" name="hapus_foto" value="1" class="h-4 w-4"> Hapus foto ini
						</label>
					</div>
				</div>
			<?php endif; ?>
			<?php $this->load->view('partials/photo_input', array('name' => 'foto', 'label' => $lb['foto'] ? 'Ganti dengan foto baru' : 'Tambah foto',
				'optional' => TRUE, 'hint' => 'Foto lama dihapus setelah perubahan tersimpan.', 'attrs' => 'data-max-side="1600"')); ?>
		</section>
	</div>

	<aside class="space-y-6 lg:sticky lg:top-24 lg:self-start">
		<section class="<?= UI_CARD ?> p-5">
			<div data-field>
				<label for="alasan" class="text-base font-semibold text-ink-900">Alasan perubahan <span class="text-red-600">*</span></label>
				<p class="<?= UI_HELP ?>">Disimpan di riwayat perubahan, mis. "BA salah pilih tanggal" atau "jumlah serum seharusnya 2".</p>
				<textarea id="alasan" name="alasan" rows="3" required minlength="5" maxlength="<?= Logbook_edit_model::REASON_MAX ?>" class="<?= UI_INPUT ?> mt-2"></textarea>
			</div>
			<div class="fixed inset-x-0 bottom-0 z-20 border-t border-line-300 bg-white p-3 pb-[calc(0.75rem+env(safe-area-inset-bottom,0px))] md:left-24 lg:static lg:mt-5 lg:border-0 lg:p-0">
				<button type="submit" class="<?= UI_BTN_PRIMARY ?> min-h-11 w-full text-base lg:text-sm"><?= icon('check', 'h-5 w-5') ?> Simpan perubahan</button>
			</div>
			<a href="<?= site_url('logbook') ?>" class="<?= UI_BTN ?> mt-2 hidden w-full lg:flex">Kembali</a>
		</section>

		<section class="<?= UI_CARD ?>" aria-labelledby="riwayat-ubah">
			<h2 id="riwayat-ubah" class="border-b border-line-200 px-4 py-3 text-base font-semibold text-ink-900">Riwayat perubahan</h2>
			<?php if ( ! $history): ?>
				<p class="px-4 py-3 text-sm text-ink-600">Belum pernah diubah.</p>
			<?php else: ?>
				<ol class="divide-y divide-line-100" data-history>
					<?php foreach ($history as $h): ?>
						<li class="px-4 py-3 text-sm">
							<p class="font-medium text-ink-900"><?= html_escape($waktu($h['diubah_pada'])) ?> · <?= html_escape($h['pengubah']) ?></p>
							<p class="mt-0.5 text-ink-600">“<?= html_escape($h['alasan']) ?>”</p>
							<ul class="mt-1.5 space-y-1 text-xs text-ink-700">
								<?php foreach ($h['perubahan'] as $c): ?>
									<li><b class="font-medium text-ink-900"><?= html_escape($c[0]) ?>:</b> <span class="text-ink-500 line-through decoration-ink-300"><?= html_escape($c[1]) ?></span> → <?= html_escape($c[2]) ?></li>
								<?php endforeach; ?>
							</ul>
						</li>
					<?php endforeach; ?>
				</ol>
			<?php endif; ?>
		</section>
	</aside>
</form>

<?= page_data('logbook-edit', array('next' => $row_i)) ?>
<?= page_script('photo-input') ?>
<?= page_script('logbook-ubah') ?>
