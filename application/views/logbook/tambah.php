<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Form input LogBook (BA, mobile-first).
 * Variabel: $stores, $store (Visit_model::store_choice), $products (Tester/Sample/Jual), $topics, $provinsi (kode => nama), $opsi (gender, tipe_kulit, kebutuhan)
 */
$groups = array(
	'Tester'   => array('label' => 'Produk Tester',  'hint' => 'Tester yang dicobakan ke customer — tanpa jumlah. Tester yang tercatat habis tidak ditampilkan.', 'src' => 'Tester', 'icon' => 'beaker'),
	'Sample'   => array('label' => 'Produk Sample',  'hint' => 'Sachet yang dibawa pulang — hanya sample yang ada stoknya di toko ini; stok dikurangi otomatis.', 'src' => 'Sample', 'icon' => 'cube'),
	'Purchase' => array('label' => 'Produk Dibeli',  'hint' => 'Produk yang dibeli customer — hanya produk yang ada stoknya di toko ini; stok dikurangi otomatis.', 'src' => 'Jual', 'icon' => 'bag'),
);
?>

<?= page_header('Input LogBook', 'Catat interaksi dengan satu customer. Ulangi untuk customer berikutnya.') ?>

<?php if ( ! $store): ?>
	<div class="<?= UI_CARD ?>"><?= empty_state('Belum ada toko di kotamu', 'LogBook dicatat per toko. Minta Admin menambahkan toko aktif di kota kamu.', 'store') ?></div>
<?php else: ?>

<div data-logbook-page>

	<?php $this->load->view('partials/store_picker', array('url' => 'logbook/tambah', 'note' => 'Produk dibeli memakai & mengurangi stok toko ini')); ?>

	<!-- Sukses -->
	<div class="hidden <?= UI_CARD ?> p-6" data-success>
		<div class="flex items-start gap-3">
			<span class="grid h-10 w-10 shrink-0 place-items-center rounded-full bg-brand-mint-50 text-brand-mint-700"><?= icon('check-circle', 'h-6 w-6') ?></span>
			<div class="min-w-0 flex-1">
				<p class="font-semibold text-ink-900">LogBook tersimpan</p>
				<p class="mt-0.5 text-sm text-ink-600" data-success-text></p>
				<ul class="mt-3 space-y-1 text-sm" data-success-stock></ul>

			</div>
		</div>
		<div class="mt-5 flex flex-col gap-2 sm:flex-row">
			<button type="button" class="<?= UI_BTN_PRIMARY ?>" data-next><?= icon('plus', 'h-4 w-4') ?> Customer berikutnya</button>
			<a href="<?= site_url('dashboard') ?>" class="<?= UI_BTN ?>">Kembali ke dashboard</a>
		</div>
	</div>

	<form class="grid grid-cols-1 gap-6 pb-24 lg:grid-cols-3 lg:pb-0" data-logbook-form data-guard-unsaved novalidate>
		<input type="hidden" name="store_id" value="<?= $store['id'] ?>">
		<div class="space-y-6 lg:col-span-2">

			<!-- 1. Data customer -->
			<section class="<?= UI_CARD ?> p-5" data-customer-section>
				<h2 class="flex items-center gap-2 text-base font-semibold text-ink-900"><span class="grid h-6 w-6 place-items-center rounded-full bg-accent text-xs text-white">1</span> Data Customer</h2>
				<div class="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-2">
					<div class="sm:col-span-2">
						<label for="no_hp" class="<?= UI_LABEL ?>">Nomor HP <span class="text-red-600">*</span></label>
						<div class="relative">
							<span class="pointer-events-none absolute inset-y-0 left-3 top-1.5 flex items-center text-ink-500"><?= icon('phone', 'h-4 w-4') ?></span>
							<input id="no_hp" name="no_hp" type="tel" inputmode="numeric" required autocomplete="off" placeholder="08xx-xxxx-xxxx" class="<?= UI_INPUT ?> pl-9" data-phone>
						</div>
						<p class="mt-1 text-xs text-ink-600">Ketik nomor HP — data customer lama akan muncul otomatis.</p>
						<p class="mt-1 hidden text-xs text-red-600" data-error="no_hp">Nomor HP minimal 10 digit.</p>

						<!-- Customer lama ditemukan: data terisi otomatis, riwayat lengkap di panel "Riwayat customer" -->
						<div class="mt-3 hidden rounded-lg border border-brand-mint-200 bg-brand-mint-50 p-3" data-found>
							<div class="flex items-start gap-2">
								<?= icon('check-circle', 'mt-0.5 h-5 w-5 shrink-0 text-brand-mint-700') ?>
								<div class="min-w-0 flex-1 text-sm">
									<p class="font-medium text-brand-mint-900">Customer lama: <span data-found-name></span></p>
									<p class="text-xs text-brand-mint-900" data-found-identity><a href="#" class="font-mono font-semibold underline decoration-brand-mint-700/40 underline-offset-2" data-found-code target="_blank" rel="noopener"></a> <span data-found-join></span></p>
									<p class="text-brand-mint-800" data-profile-locked><?= icon('lock', 'mr-0.5 inline h-3.5 w-3.5 align-[-2px]') ?><b class="font-medium">Nama, gender, tanggal lahir &amp; alamat terkunci</b> — ada yang salah? Minta Admin memperbaikinya di Data Customer.</p>
									<p class="text-brand-mint-800">Tipe kulit &amp; skincare sebelumnya terisi otomatis (boleh diperbarui). <b class="font-medium">Kebutuhan kulit ditanyakan lagi</b> — bisa berubah tiap kunjungan. <b class="font-medium">Masuk target Data konsumen bila membeli lagi (sudah pernah membeli sebelumnya).</b></p>
									<button type="button" class="mt-1.5 inline-flex min-h-11 mouse:lg:min-h-9 items-center gap-1 rounded-md px-1.5 font-medium text-brand-mint-900 underline decoration-brand-mint-700/40 underline-offset-2 hover:bg-white/60" data-show-history><?= icon('clock', 'h-4 w-4') ?> Lihat riwayat <span data-found-count></span></button>
								</div>
							</div>
						</div>
						<div class="mt-3 hidden items-center gap-2 rounded-lg bg-paper p-3 text-sm text-ink-600" data-new>
							<?= icon('plus', 'h-4 w-4 text-ink-500') ?> Customer baru — lengkapi data di bawah. Otomatis masuk target Data konsumen.
						</div>
					</div>
					<div class="sm:col-span-2">
						<label for="nama_customer" class="<?= UI_LABEL ?>">Nama customer <span class="text-red-600">*</span></label>
						<input id="nama_customer" name="nama_customer" type="text" required maxlength="150" class="<?= UI_INPUT ?> uppercase" autocapitalize="characters" placeholder="Nama lengkap">
						<p class="mt-1 hidden text-xs text-red-600" data-error="nama_customer">Nama customer wajib diisi.</p>
					</div>
					<!-- Tanggal kunjungan: bawaan hari ini; LogBook susulan boleh mundur maks. BACKDATE_DAYS hari (waktu input tetap tercatat) -->
					<div>
						<label for="tanggal" class="<?= UI_LABEL ?>">Tanggal kunjungan <span class="text-red-600">*</span></label>
						<input id="tanggal" name="tanggal" type="date" required value="<?= date('Y-m-d') ?>" max="<?= date('Y-m-d') ?>"
							min="<?= date('Y-m-d', strtotime('-'.Logbook_model::BACKDATE_DAYS.' days')) ?>" class="<?= UI_INPUT ?>" aria-describedby="tanggal-help" data-visit-date>
						<p id="tanggal-help" class="mt-1 text-xs text-ink-600" data-visit-date-help>Hari ini. Boleh diganti untuk LogBook susulan, paling jauh <?= Logbook_model::BACKDATE_DAYS ?> hari lalu.</p>
						<p class="mt-1 hidden rounded-md bg-brand-peach-50 px-2 py-1 text-xs text-brand-peach-800" data-backdate role="status">LogBook tanggal mundur — tercatat dibuat hari ini.</p>
						<p class="mt-1 hidden text-xs text-red-600" data-error="tanggal">Tanggal kunjungan paling jauh <?= Logbook_model::BACKDATE_DAYS ?> hari lalu dan tidak boleh setelah hari ini.</p>
					</div>
					<div>
						<label for="jam_kunjungan" class="<?= UI_LABEL ?>">Jam kunjungan <span class="text-red-600">*</span></label>
						<input id="jam_kunjungan" name="jam_kunjungan" type="time" required class="<?= UI_INPUT ?>" data-now>
					</div>
					<fieldset>
						<legend class="<?= UI_LABEL ?>">Gender <span class="text-red-600">*</span></legend>
						<div class="grid grid-cols-2 gap-2">
							<?php foreach ($opsi['gender'] as $g): ?>
								<label class="flex min-h-11 mouse:lg:min-h-10 cursor-pointer items-center gap-2 rounded-md border border-line-300 px-3 text-sm text-ink-900 hover:border-line-500 has-[:checked]:border-accent has-[:checked]:bg-brand-pink-50 has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-accent">
									<input type="radio" name="gender" value="<?= $g ?>" class="h-4 w-4 shrink-0"> <?= $g ?>
								</label>
							<?php endforeach; ?>
						</div>
						<p class="mt-1 hidden text-xs text-red-600" data-error="gender">Pilih gender customer.</p>
					</fieldset>
					<div>
						<label for="tanggal_lahir" class="<?= UI_LABEL ?>">Tanggal lahir <span class="text-xs font-normal text-ink-600">(opsional)</span></label>
						<input id="tanggal_lahir" name="tanggal_lahir" type="date" min="1900-01-01" max="<?= date('Y-m-d') ?>" class="<?= UI_INPUT ?>">
						<p class="mt-1 hidden text-xs text-red-600" data-error="tanggal_lahir">Tanggal lahir tidak boleh setelah hari ini.</p>
					</div>

					<!-- Alamat: provinsi → kabupaten/kota → kecamatan (bisa dicari dengan mengetik) -->
					<div class="sm:col-span-2" data-wilayah>
						<p class="text-sm font-semibold text-ink-900">Alamat</p>
						<!-- Tablet: provinsi selebar baris, kota & kecamatan berdampingan (3 kolom baru di layar lebar — teks pilihan tidak terpotong) -->
						<div class="mt-2 grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-3">
							<div class="sm:col-span-2 xl:col-span-1">
								<label for="provinsi_kode" class="<?= UI_LABEL ?>">Provinsi <span class="text-red-600">*</span></label>
								<select id="provinsi_kode" name="provinsi_kode" class="<?= UI_INPUT ?>" data-combobox data-placeholder="Cari provinsi…">
									<option value="">Pilih provinsi</option>
									<?php foreach ($provinsi as $kode => $nama): ?><option value="<?= $kode ?>"><?= html_escape($nama) ?></option><?php endforeach; ?>
								</select>
							</div>
							<div>
								<label for="kabupaten_kode" class="<?= UI_LABEL ?>">Kota / Kabupaten <span class="text-red-600">*</span></label>
								<select id="kabupaten_kode" name="kabupaten_kode" class="<?= UI_INPUT ?>" data-combobox data-placeholder="Cari kota/kabupaten…" data-empty="Pilih provinsi dulu" disabled>
									<option value="">Pilih kota/kabupaten</option>
								</select>
							</div>
							<div>
								<label for="kecamatan_kode" class="<?= UI_LABEL ?>">Kecamatan <span class="text-red-600">*</span></label>
								<select id="kecamatan_kode" name="kecamatan_kode" class="<?= UI_INPUT ?>" data-combobox data-placeholder="Cari kecamatan…" data-empty="Pilih kota/kabupaten dulu" disabled>
									<option value="">Pilih kecamatan</option>
								</select>
							</div>
						</div>
						<p class="mt-1 hidden text-xs text-red-600" data-error="wilayah">Pilih provinsi, kota/kabupaten, dan kecamatan customer.</p>
						<label for="alamat" class="<?= UI_LABEL ?> mt-3">Detail alamat <span class="text-xs font-normal text-ink-600">(opsional)</span></label>
						<textarea id="alamat" name="alamat" rows="2" maxlength="255" autocomplete="street-address" class="<?= UI_INPUT ?>" placeholder="Jalan, perumahan, RT/RW — mis. Jl. Dhoho No. 45"></textarea>
					</div>

					<!-- Profil kulit (opsional) -->
					<div class="space-y-4 border-t border-line-200 pt-4 sm:col-span-2">
						<p class="text-sm font-semibold text-ink-900">Profil kulit <span class="text-xs font-normal text-ink-600">(opsional)</span></p>
						<fieldset>
							<legend class="<?= UI_LABEL ?>">Tipe kulit</legend>
							<div class="flex flex-wrap gap-2">
								<?php foreach (array_merge(array('' => 'Belum diketahui'), array_combine($opsi['tipe_kulit'], $opsi['tipe_kulit'])) as $v => $l): ?>
									<label class="inline-flex min-h-11 mouse:lg:min-h-9 cursor-pointer items-center gap-2 rounded-md border border-line-300 px-3 text-sm text-ink-900 hover:border-line-500 has-[:checked]:border-accent has-[:checked]:bg-brand-pink-50 has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-accent">
										<input type="radio" name="tipe_kulit" value="<?= html_escape($v) ?>" class="h-4 w-4 shrink-0" <?= $v === '' ? 'checked' : '' ?>> <?= html_escape($l) ?>
									</label>
								<?php endforeach; ?>
							</div>
						</fieldset>
						<fieldset>
							<legend class="<?= UI_LABEL ?>">Kebutuhan kulit <span class="text-xs font-normal text-ink-600">(boleh lebih dari satu)</span></legend>
							<p class="-mt-0.5 mb-2 hidden text-xs text-ink-600" data-need-last></p>
							<div class="flex flex-wrap gap-2">
								<?php foreach ($opsi['kebutuhan'] as $k): ?>
									<label class="inline-flex min-h-11 mouse:lg:min-h-9 cursor-pointer items-center gap-2 rounded-md border border-line-300 px-3 text-sm text-ink-900 hover:border-line-500 has-[:checked]:border-accent has-[:checked]:bg-brand-pink-50 has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-accent">
										<input type="checkbox" name="kebutuhan[]" value="<?= html_escape($k) ?>" class="h-4 w-4 shrink-0"> <?= html_escape($k) ?>
									</label>
								<?php endforeach; ?>
							</div>
							<!-- Kebutuhan di luar pilihan: diketik bebas oleh BA (tidak diisi otomatis) -->
							<label for="kebutuhan_lain" class="<?= UI_LABEL ?> mt-3">Kebutuhan lain <span class="text-xs font-normal text-ink-600">(opsional)</span></label>
							<textarea id="kebutuhan_lain" name="kebutuhan_lain" rows="2" maxlength="255" class="<?= UI_INPUT ?>" aria-describedby="kebutuhan-lain-help" placeholder="Kebutuhan yang tidak ada di pilihan, mis. kulit gatal setelah pakai sabun mandi, ingin produk tanpa pewangi"></textarea>
							<p id="kebutuhan-lain-help" class="mt-1 flex justify-between gap-2 text-xs text-ink-600"><span>Tulis dengan kata-kata customer bila perlu.</span><span class="tabular" data-need-count>0/255</span></p>
						</fieldset>
						<div>
							<label for="skincare_sebelumnya" class="<?= UI_LABEL ?>">Skincare sebelumnya</label>
							<input id="skincare_sebelumnya" name="skincare_sebelumnya" type="text" maxlength="255" class="<?= UI_INPUT ?>" placeholder="Merek / produk yang dipakai sebelumnya, mis. sabun muka biasa">
						</div>
					</div>
				</div>
			</section>

			<!-- 2. Topik edukasi -->
			<section class="<?= UI_CARD ?> p-5">
				<h2 class="flex items-center gap-2 text-base font-semibold text-ink-900"><span class="grid h-6 w-6 place-items-center rounded-full bg-accent text-xs text-white">2</span> Topik Edukasi</h2>
				<div class="mt-3 flex flex-wrap gap-2">
					<?php foreach ($topics as $t): ?>
						<button type="button" class="min-h-11 rounded-full border border-line-200 px-3.5 py-1 text-sm text-ink-600 mouse:lg:min-h-8 lg:text-xs hover:border-brand-pink-300 hover:bg-brand-pink-50 hover:text-accent-strong" data-topic="<?= html_escape($t) ?>"><?= html_escape($t) ?></button>
					<?php endforeach; ?>
				</div>
				<label for="topik_edukasi" class="sr-only">Topik edukasi</label>
				<textarea id="topik_edukasi" name="topik_edukasi" rows="3" required class="<?= UI_INPUT ?> mt-3" placeholder="Materi yang disampaikan, mis. cara pakai sunscreen 2 jari, reapply tiap 3 jam…"></textarea>
				<p class="mt-1 hidden text-xs text-red-600" data-error="topik_edukasi">Topik edukasi wajib diisi.</p>
			</section>

			<!-- 3. Produk -->
			<section class="<?= UI_CARD ?> p-5">
				<h2 class="flex items-center gap-2 text-base font-semibold text-ink-900"><span class="grid h-6 w-6 place-items-center rounded-full bg-accent text-xs text-white">3</span> Produk Demo &amp; Pembelian</h2>
				<p class="mt-1 text-sm text-ink-600">Isi minimal satu: tester, sample, atau produk yang dibeli.</p>
				<p class="mt-2 hidden rounded-lg bg-red-50 px-3 py-2 text-sm text-red-700" data-error="items">Tambahkan minimal satu produk.</p>

				<div class="mt-4 space-y-5">
					<?php foreach ($groups as $key => $g): ?>
						<div data-group="<?= $key ?>" data-source="<?= $g['src'] ?>">
							<div class="flex items-center justify-between gap-3">
								<div class="flex items-center gap-2">
									<?= type_badge($key) ?>
									<span class="text-sm font-medium text-ink-900"><?= $g['label'] ?></span>
								</div>
								<button type="button" class="<?= UI_BTN_TEXT ?> -my-2" data-add-item="<?= $key ?>"><?= icon('plus', 'h-4 w-4') ?> Tambah</button>
							</div>
							<p class="mt-0.5 text-xs text-ink-600"><?= $g['hint'] ?></p>
							<?php if ($key === 'Purchase'): ?>
								<p class="mt-2 hidden rounded-md bg-brand-peach-50 px-3 py-2 text-xs text-brand-peach-800" data-purchase-empty data-stock-empty>Semua produk jual di toko ini stoknya habis, jadi belum bisa dicatat penjualannya. Minta Admin menambah stok.</p>
							<?php elseif ($key === 'Sample'): ?>
								<p class="mt-2 hidden rounded-md bg-brand-peach-50 px-3 py-2 text-xs text-brand-peach-800" data-sample-empty data-stock-empty>Stok semua sample di toko ini habis, jadi belum bisa dibagikan. Ajukan surat permohonan sample.</p>
							<?php endif; ?>
							<div class="mt-2 space-y-2" data-rows></div>
						</div>
					<?php endforeach; ?>
				</div>

				<template data-row-template>
					<div class="rounded-lg border border-line-200 p-2.5" data-item-row>
						<!-- HP: produk selebar baris, jumlah & hapus di bawahnya; layar lebar: satu baris -->
						<div class="flex flex-wrap items-center gap-2 sm:flex-nowrap">
							<div class="flex w-full min-w-0 items-center gap-2 sm:w-auto sm:flex-1">
								<span class="contents" data-item-thumb><?= product_thumb(NULL, 'h-11 w-11') ?></span>   <!-- foto produk terpilih (migrasi 056) -->
								<select class="<?= UI_CONTROL ?> w-full min-w-0 flex-1 px-2.5 py-2" data-item-product aria-label="Produk"></select>
							</div>
							<div class="flex items-center rounded-lg border border-line-300" data-qty-box>
								<button type="button" class="min-h-11 min-w-11 px-2.5 text-lg text-ink-600 hover:text-ink-900 active:bg-line-100 mouse:lg:min-h-0 mouse:lg:min-w-0 mouse:lg:py-2 lg:text-base" data-qty="-1" aria-label="Kurangi">−</button>
								<input type="number" min="1" value="1" class="w-10 border-0 p-0 text-center text-sm tabular focus:ring-0" data-item-qty aria-label="Jumlah">
								<button type="button" class="min-h-11 min-w-11 px-2.5 text-lg text-ink-600 hover:text-ink-900 active:bg-line-100 mouse:lg:min-h-0 mouse:lg:min-w-0 mouse:lg:py-2 lg:text-base" data-qty="1" aria-label="Tambah">+</button>
							</div>
							<button type="button" class="<?= UI_ICON_BTN ?> ml-auto hover:text-red-600 sm:ml-0" data-remove-item aria-label="Hapus baris"><?= icon('trash', 'h-4 w-4') ?></button>
						</div>
						<p class="mt-1.5 hidden text-xs" data-item-note></p>
					</div>
				</template>
			</section>

			<!-- 4. Follow-up -->
			<section class="<?= UI_CARD ?> p-5">
				<div class="flex items-center justify-between gap-3">
					<h2 class="flex items-center gap-2 text-base font-semibold text-ink-900"><span class="grid h-6 w-6 place-items-center rounded-full bg-line-200 text-xs text-ink-600">4</span> Rencana Follow-up <span class="text-sm font-normal text-ink-500">(opsional)</span></h2>
					<label class="inline-flex min-h-11 cursor-pointer items-center">
						<input type="checkbox" class="peer sr-only" data-followup-toggle>
						<span class="relative h-6 w-11 rounded-full bg-line-500 transition peer-checked:bg-accent peer-focus-visible:ring-2 peer-focus-visible:ring-accent peer-focus-visible:ring-offset-2 peer-checked:[&>span]:translate-x-5"><span class="absolute left-0.5 top-0.5 h-5 w-5 rounded-full bg-white shadow transition"></span></span>
						<span class="sr-only">Aktifkan follow-up</span>
					</label>
				</div>
				<div class="mt-4 hidden grid-cols-1 gap-4 sm:grid-cols-3" data-followup>
					<div>
						<label for="tanggal_follow_up" class="<?= UI_LABEL ?>">Tanggal</label>
						<input id="tanggal_follow_up" name="tanggal_follow_up" type="date" min="<?= date('Y-m-d', strtotime('+1 day')) ?>" class="<?= UI_INPUT ?>">
					</div>
					<div class="sm:col-span-2">
						<label for="catatan_follow_up" class="<?= UI_LABEL ?>">Catatan</label>
						<input id="catatan_follow_up" name="catatan_follow_up" type="text" class="<?= UI_INPUT ?>" placeholder="Mis. tanyakan hasil pemakaian serum">
					</div>
				</div>
			</section>

			<!-- 5. Foto bersama customer (opsional, data internal) -->
			<section class="<?= UI_CARD ?> p-5" data-logbook-photo>
				<h2 class="mb-3 flex items-center gap-2 text-base font-semibold text-ink-900"><span class="grid h-6 w-6 place-items-center rounded-full bg-line-200 text-xs text-ink-600">5</span> Foto Bersama Customer <span class="text-sm font-normal text-ink-500">(opsional)</span></h2>
				<?php $this->load->view('partials/photo_input', array('name' => 'foto', 'label' => 'Foto BA bersama customer', 'optional' => TRUE,
					'hint' => 'Untuk dokumentasi internal; tidak dipublikasikan. Pastikan wajah customer & suasana toko terlihat jelas.', 'attrs' => 'data-max-side="1600"')); ?>
				<p class="mt-1 hidden text-xs text-red-600" data-error="foto" role="alert"></p>
			</section>
		</div>

		<!-- Ringkasan & simpan -->
		<aside class="lg:sticky lg:top-24 lg:self-start">
			<section class="<?= UI_CARD ?> p-5">
				<h2 class="text-base font-semibold text-ink-900">Ringkasan</h2>
				<dl class="mt-3 space-y-2 text-sm">
					<div class="flex justify-between"><dt class="text-ink-600">Tester <span class="text-xs">(produk)</span></dt><dd class="font-medium text-ink-900 tabular" data-sum="Tester">0</dd></div>
					<div class="flex justify-between"><dt class="text-ink-600">Sample</dt><dd class="font-medium text-ink-900 tabular" data-sum="Sample">0</dd></div>
					<div class="flex justify-between"><dt class="text-ink-600">Dibeli</dt><dd class="font-medium text-ink-900 tabular" data-sum="Purchase">0</dd></div>
					<div class="flex justify-between border-t border-line-100 pt-2"><dt class="text-ink-600">Nilai belanja</dt><dd class="font-semibold text-ink-900 tabular" data-sum-nilai>Rp 0</dd></div>
				</dl>
				<!-- Satu-satunya tombol submit: menempel di bawah layar pada HP, statis di panel ringkasan pada desktop -->
				<div class="fixed inset-x-0 bottom-0 z-20 border-t border-line-300 bg-white p-3 pb-[calc(0.75rem+env(safe-area-inset-bottom,0px))] md:left-24 lg:static lg:mt-5 lg:border-0 lg:p-0">
					<button type="submit" class="<?= UI_BTN_PRIMARY ?> min-h-11 w-full text-base lg:text-sm"><?= icon('check', 'h-5 w-5') ?> Simpan LogBook</button>
				</div>
				<p class="mt-3 hidden text-center text-xs text-ink-600 lg:block">Stok produk jual toko ini dikurangi otomatis saat disimpan.</p>
			</section>

			<!-- Riwayat customer lama (repeat). Desktop: di bawah Ringkasan; HP: dipindah ke bawah Data Customer oleh skrip. -->
			<section class="<?= UI_CARD ?> mt-6 hidden" aria-labelledby="cust-history-title" tabindex="-1" data-cust-history>
				<div class="border-b border-line-200 px-4 py-3">
					<h2 id="cust-history-title" class="flex items-center gap-2 text-base font-semibold text-ink-900"><?= icon('clock', 'h-5 w-5 text-ink-500') ?> Riwayat customer</h2>
					<p class="mt-0.5 text-sm text-ink-600" data-h-sub></p>
				</div>
				<div class="scrollbar-thin space-y-4 px-4 py-3 lg:max-h-[calc(100vh-27rem)] lg:overflow-y-auto">
					<!-- Angka utama: satu baris, nilai di atas label -->
					<dl class="grid grid-cols-3 divide-x divide-line-200 rounded-md border border-line-200 text-center">
						<div class="flex flex-col-reverse px-1 py-2"><dt class="text-xs text-ink-600">kunjungan</dt><dd class="font-semibold tabular text-ink-900" data-h-kunjungan></dd></div>
						<div class="flex flex-col-reverse px-1 py-2"><dt class="text-xs text-ink-600">total belanja</dt><dd class="font-semibold tabular text-ink-900" data-h-belanja></dd></div>
						<div class="flex flex-col-reverse px-1 py-2"><dt class="text-xs text-ink-600">terakhir datang</dt><dd class="font-semibold tabular text-ink-900" data-h-terakhir></dd></div>
					</dl>
					<!-- Profil kulit terakhir: referensi untuk bertanya (kebutuhan tidak diisi otomatis) -->
					<div class="rounded-md bg-paper px-3 py-2 text-xs text-ink-700" data-h-profil></div>
					<div data-h-fav-wrap>
						<h3 class="text-sm font-semibold text-ink-900">Sering dibeli</h3>
						<ul class="mt-1.5 space-y-1.5" data-h-fav></ul>
					</div>
					<div>
						<h3 class="text-sm font-semibold text-ink-900">Kunjungan terakhir</h3>
						<ol class="mt-1 divide-y divide-line-100" data-h-list></ol>
						<button type="button" class="mt-1 hidden min-h-11 mouse:lg:min-h-9 items-center gap-1 rounded-md px-1.5 text-sm font-medium text-accent-strong hover:bg-brand-pink-50" data-h-toggle aria-expanded="false"></button>
						<p class="mt-1 text-xs text-ink-600" data-h-more></p>
					</div>
				</div>
			</section>
		</aside>
	</form>
</div>

<?= page_data('logbook-products', $products) ?>
<?= page_script('photo-input') ?>
<?= page_script('logbook-tambah') ?>
<?php endif; ?>
