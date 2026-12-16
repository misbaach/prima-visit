<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Impor laporan PDF LineVu → tinjau → simpan ke customer. Angka & foto diisi assets/js/analisis-kulit.js.
 * Variabel: $vendor (URL assets/vendor/), $stores, $store (Visit_model::store_choice; NULL selain BA), $tipe_kulit, $gender,
 *           $produk (produk Jual aktif: id, kode, nama — pilihan "produk yang dipakai", diisi assets/js/analisis-produk.js;
 *           NULL = langkah produk tidak ditampilkan), $skin_base (awal URL), $hp (nomor HP bawaan dari ?hp=),
 *           $keep_identity (TRUE = identitas customer lama tidak ditimpa), $pdc_store (FALSE = bukan Primaderma Center;
 *           array id, nama_toko = toko PDC tempat hasil dicatat; NULL = toko PDC belum dibuat) — migrasi 082
 */
$no   = 0;   // nomor langkah berurutan (langkah produk bisa tidak ada)
$step = function ($title) use (&$no) { return '<h2 class="flex items-center gap-2 text-base font-semibold text-ink-900"><span class="grid h-6 w-6 place-items-center rounded-full bg-accent text-xs text-white">'.(++$no).'</span> '.$title.'</h2>'; };
$num  = function ($name, $label, $min, $max, $extra = '') {
	return '<div data-field><label for="'.$name.'" class="'.UI_LABEL.'">'.$label.'</label>'
		.'<input id="'.$name.'" name="'.$name.'" type="number" inputmode="numeric" min="'.$min.'" max="'.$max.'" class="'.UI_INPUT.' tabular" data-value="'.$name.'" '.$extra.'></div>';
};
$choice = function ($name, $label, array $options) {
	$html = '<div data-field><label for="'.$name.'" class="'.UI_LABEL.'">'.$label.'</label><select id="'.$name.'" name="'.$name.'" class="'.UI_INPUT.'" data-value="'.$name.'">'
		.'<option value="">Tidak terbaca</option>';
	foreach ($options as $v => $text) $html .= '<option value="'.$v.'">'.html_escape($text).'</option>';
	return $html.'</select></div>';
};
?>

<?= page_header('Impor Analisis Kulit', 'Baca laporan PDF mesin LineVu, periksa angkanya, lalu simpan ke data customer.') ?>

<?php if ($pdc_store): ?>
	<div class="mb-6 flex flex-wrap items-center gap-3 rounded-lg border border-line-200 bg-white p-4" data-pdc-store>
		<span class="shrink-0 text-accent" aria-hidden="true"><?= icon('store', 'h-6 w-6') ?></span>
		<p class="min-w-0 flex-1 text-sm text-ink-700">Hasil analisis dicatat untuk <b class="font-semibold text-ink-900"><?= html_escape($pdc_store['nama_toko']) ?></b>.</p>
	</div>
<?php elseif ($pdc_store === NULL): ?>
	<div class="mb-6 flex items-start gap-2 rounded-lg border border-brand-peach-300 bg-brand-peach-50 p-4 text-sm text-brand-peach-900" role="alert" data-pdc-store-missing>
		<?= icon('warning', 'mt-0.5 h-4 w-4 shrink-0') ?><span>Toko Primaderma Center belum dibuat, jadi hasil belum bisa disimpan. Minta Admin menambahkannya di Data Master Toko.</span>
	</div>
<?php elseif ($store): ?>
	<?php $this->load->view('partials/store_picker', array('url' => $skin_base.'/tambah', 'note' => 'Hasil analisis dicatat untuk toko ini')); ?>
<?php else: ?>
	<div class="mb-6 flex flex-wrap items-center gap-3 rounded-lg border border-line-200 bg-white p-4">
		<span class="shrink-0 text-accent" aria-hidden="true"><?= icon('store', 'h-6 w-6') ?></span>
		<p class="min-w-0 flex-1 text-sm text-ink-700">Hasil disimpan tanpa toko<?= $user['role'] === Role::BA ? ' — kotamu belum punya toko aktif.' : ' (toko hanya dipilih oleh BA).' ?></p>
	</div>
<?php endif; ?>

<section class="<?= UI_CARD ?> p-5" data-linevu data-guard-unsaved>
	<?= $step('Laporan PDF LineVu') ?>
	<label for="linevu-file" class="<?= UI_LABEL ?> mt-4">File PDF hasil pemeriksaan</label>
	<input id="linevu-file" type="file" accept="application/pdf,.pdf" class="<?= UI_INPUT ?>" data-linevu-file>
	<p class="<?= UI_HELP ?>">PDF hanya dibaca di perangkat ini dan tidak diunggah. Yang disimpan: angka hasil &amp; 11 foto wajah (WebP ±20 KB per foto).</p>
	<p class="mt-4 text-sm font-medium text-ink-700" data-linevu-status role="status" aria-live="polite">Pilih file PDF untuk memulai.</p>
	<div class="mt-2 h-2 overflow-hidden rounded-full bg-line-100" aria-hidden="true"><div class="h-full w-0 bg-accent transition-all" data-linevu-bar></div></div>
</section>

<form action="<?= site_url($skin_base.'/simpan') ?>" class="mt-6 space-y-6 pb-24 lg:pb-0" data-ajax-form data-reset="false" data-analysis-form data-guard-unsaved hidden>
	<input type="hidden" name="pdf_sha256" data-value="pdf_sha256">
	<?php if ($store): ?><input type="hidden" name="store_id" value="<?= $store['id'] ?>"><?php endif; ?>

	<section class="<?= UI_CARD ?> p-5">
		<?= $step('Data Customer') ?>
		<div class="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-2">
			<div class="sm:col-span-2" data-field>
				<label for="no_hp" class="<?= UI_LABEL ?>">Nomor HP <span class="text-red-600">*</span></label>
				<input id="no_hp" name="no_hp" type="tel" inputmode="numeric" required maxlength="25" autocomplete="off" placeholder="08xx-xxxx-xxxx" class="<?= UI_INPUT ?>" data-phone>
				<p class="<?= UI_HELP ?>"><?= $keep_identity ? 'Customer lama dikenali dari nomor HP. Nama, gender &amp; tanggal lahirnya tidak diubah (perbaikan lewat Admin); hanya kolom yang masih kosong diisi.'
					: 'Customer lama dikenali dari nomor HP; datanya terisi otomatis.' ?></p>
				<p class="mt-2 hidden rounded-lg border border-brand-mint-200 bg-brand-mint-50 p-3 text-sm text-brand-mint-900" data-found role="status"></p>
				<p class="mt-2 hidden items-start gap-2 rounded-lg border border-brand-peach-300 bg-brand-peach-50 p-3 text-sm text-brand-peach-900 [&:not(.hidden)]:flex" data-same-day role="alert"><?= icon('warning', 'mt-0.5 h-4 w-4 shrink-0') ?><span>Customer ini <b class="font-semibold">sudah punya pemeriksaan pada tanggal yang sama</b>. Pastikan ini bukan laporan yang sama sebelum menyimpan.</span></p>
				<p class="mt-2 hidden rounded-lg bg-paper p-3 text-sm text-ink-600" data-new role="status">Customer baru — nama, gender &amp; tanggal lahir diambil dari laporan, periksa kembali.</p>
			</div>
			<div data-field>
				<label for="nama_customer" class="<?= UI_LABEL ?>">Nama customer <span class="text-red-600">*</span></label>
				<input id="nama_customer" name="nama_customer" type="text" required maxlength="150" class="<?= UI_INPUT ?> uppercase" autocapitalize="characters" data-value="nama_customer">
			</div>
			<div data-field>
				<label for="tanggal_lahir" class="<?= UI_LABEL ?>">Tanggal lahir <span class="text-xs font-normal text-ink-600">(opsional)</span></label>
				<input id="tanggal_lahir" name="tanggal_lahir" type="date" min="1900-01-01" max="<?= date('Y-m-d') ?>" class="<?= UI_INPUT ?>" data-value="tanggal_lahir">
			</div>
			<fieldset data-field>
				<legend class="<?= UI_LABEL ?>">Gender <span class="text-red-600">*</span></legend>
				<div class="mt-1.5 grid grid-cols-2 gap-2">
					<?php foreach ($gender as $g): ?>
						<label class="flex min-h-11 cursor-pointer items-center gap-2 rounded-md border border-line-300 px-3 text-sm text-ink-900 hover:border-line-500 has-[:checked]:border-accent has-[:checked]:bg-brand-pink-50 has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-accent">
							<input type="radio" name="gender" value="<?= $g ?>" required class="h-4 w-4 shrink-0"> <?= $g ?>
						</label>
					<?php endforeach; ?>
				</div>
			</fieldset>
			<div data-field>
				<label for="tipe_kulit" class="<?= UI_LABEL ?>">Tipe kulit di profil customer</label>
				<select id="tipe_kulit" name="tipe_kulit" class="<?= UI_INPUT ?>" data-value="tipe_kulit">
					<option value="">Belum diketahui</option>
					<?php foreach ($tipe_kulit as $t): ?><option><?= $t ?></option><?php endforeach; ?>
				</select>
				<p class="<?= UI_HELP ?>">Terisi dari hasil mesin; boleh diubah.</p>
			</div>
		</div>
	</section>

	<?php if ($produk !== NULL): ?>
	<!-- Produk Primaderma yang dipakai customer (opsional) -->
	<section class="<?= UI_CARD ?> p-5" aria-describedby="produk-help" data-products>
		<?= $step('Produk yang Dipakai <span class="text-sm font-normal text-ink-600">(opsional)</span>') ?>
		<p id="produk-help" class="mt-2 text-sm text-ink-600">Produk Primaderma yang sedang dipakai customer dan kapan dibeli — membantu melihat perkembangan kulit di pemeriksaan berikutnya.</p>
		<div class="mt-3 hidden rounded-lg border border-brand-mint-200 bg-brand-mint-50 p-3" data-product-suggest>
			<p class="text-sm font-medium text-brand-mint-900">Pernah dibeli customer ini — ketuk untuk menambahkan:</p>
			<div class="mt-2 grid grid-cols-1 gap-2 sm:grid-cols-2" data-product-chips></div>
		</div>
		<div class="mt-3 divide-y divide-line-100" data-product-rows></div>
		<p class="mt-3 text-sm text-ink-500" data-product-empty>Belum ada produk. Lewati bila customer belum memakai produk Primaderma.</p>
		<button type="button" class="<?= UI_BTN ?> mt-3" data-product-add <?= $produk ? '' : 'disabled' ?>><?= icon('plus', 'h-4 w-4') ?> Tambah produk</button>
	</section>
	<?php endif; ?>

	<section class="<?= UI_CARD ?> p-5">
		<?= $step('Periksa Hasil Analisis') ?>
		<p class="mt-2 text-sm text-ink-600" data-review-note>Angka dibaca otomatis dari laporan. Kolom bertanda <span class="rounded bg-brand-peach-100 px-1 font-medium text-brand-peach-900">oranye</span> perlu dicocokkan dengan PDF.</p>
		<div class="mt-4 grid grid-cols-2 gap-4 sm:grid-cols-3 lg:grid-cols-5">
			<div class="col-span-2 sm:col-span-1" data-field>
				<label for="tanggal_pemeriksaan" class="<?= UI_LABEL ?>">Tanggal periksa <span class="text-red-600">*</span></label>
				<input id="tanggal_pemeriksaan" name="tanggal_pemeriksaan" type="date" required min="2015-01-01" max="<?= date('Y-m-d') ?>" class="<?= UI_INPUT ?>" data-value="tanggal_pemeriksaan">
			</div>
			<?= $num('usia_kulit', 'Usia kulit', 1, 120) ?>
			<div data-field>
				<label for="tipe_kulit_mesin" class="<?= UI_LABEL ?>">Tipe kulit (mesin)</label>
				<select id="tipe_kulit_mesin" name="tipe_kulit_mesin" class="<?= UI_INPUT ?>" data-value="tipe_kulit_mesin">
					<option value="">Tidak terbaca</option>
					<?php foreach (Skin_analysis_model::SKIN_TYPES as $t): ?><option><?= $t ?></option><?php endforeach; ?>
				</select>
			</div>
			<?php foreach (Skin_analysis_model::SUMMARY as $col => $s): if ($col === 'usia_kulit' || in_array($col, Skin_analysis_model::TONE, TRUE)) continue; ?>
				<?= $num($col, $s[0], $s[1], $s[2]) ?>
			<?php endforeach; ?>
		</div>

		<div class="mt-6 grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3">
			<?php foreach (Skin_analysis_model::METRICS as $key => $m): $base = 'metrik['.$key.']'; ?>
				<article class="overflow-hidden rounded-lg border border-line-200" data-metric="<?= $key ?>">
					<div class="aspect-[3/4] bg-ink-900"><img alt="Foto <?= html_escape($m['label']) ?>" class="h-full w-full object-contain" data-photo hidden></div>
					<input type="file" name="foto[<?= $key ?>]" accept="image/webp" class="hidden" tabindex="-1" aria-hidden="true" data-photo-input>
					<div class="space-y-3 p-4">
						<h3 class="font-semibold text-ink-900"><?= html_escape($m['label']) ?> <span class="text-xs font-normal text-ink-500" data-photo-size></span></h3>
						<div class="grid grid-cols-2 gap-3">
							<div data-field>
								<label for="<?= $key ?>-avg" class="<?= UI_LABEL ?>">Rata-rata</label>
								<input id="<?= $key ?>-avg" name="<?= $base ?>[rata_rata]" type="number" inputmode="numeric" min="0" max="999" required class="<?= UI_INPUT ?> tabular" data-value="<?= $key ?>.avg">
							</div>
							<div data-field>
								<label for="<?= $key ?>-status" class="<?= UI_LABEL ?>">Status</label>
								<select id="<?= $key ?>-status" name="<?= $base ?>[status]" required class="<?= UI_INPUT ?>" data-value="<?= $key ?>.status">
									<option value="">Pilih</option>
									<?php foreach (Skin_analysis_model::SCALES[$m['skala']] as $s): ?><option><?= $s ?></option><?php endforeach; ?>
								</select>
							</div>
						</div>
						<?php if ($key === 'skin_tone'): ?>
							<div class="grid grid-cols-2 gap-3">
								<?= $choice('fitzpatrick', 'Skin tone', Skin_analysis_model::FITZPATRICK) ?>
								<?= $choice('lingkar_hitam', 'Dark circle', Skin_analysis_model::DARK_CIRCLE) ?>
							</div>
							<p class="text-xs text-ink-600">Skin tone memakai skala Fitzpatrick: Tipe I paling terang (mudah terbakar) … Tipe VI paling gelap.</p>
						<?php endif; ?>
					</div>
				</article>
			<?php endforeach; ?>
		</div>
	</section>

	<section class="<?= UI_CARD ?> p-5">
		<?= $step('Persetujuan &amp; Simpan') ?>
		<div class="mt-4" data-field>
			<label class="flex cursor-pointer items-start gap-3 rounded-lg border border-line-300 p-3 text-sm text-ink-800 has-[:checked]:border-accent has-[:checked]:bg-brand-pink-50">
				<input type="checkbox" name="persetujuan" value="1" required class="mt-0.5 h-5 w-5 shrink-0">
				<span>Customer sudah diberi tahu dan <b class="font-semibold">setuju</b> foto wajah serta hasil analisis kulitnya disimpan oleh Primaderma untuk keperluan konsultasi &amp; rekomendasi produk.</span>
			</label>
		</div>
		<div class="mt-5 flex flex-col gap-2 sm:flex-row sm:justify-end">
			<a href="<?= site_url($skin_base) ?>" class="<?= UI_BTN ?>">Batal</a>
			<button type="submit" class="<?= UI_BTN_PRIMARY ?>"><?= icon('check', 'h-4 w-4') ?> Simpan hasil analisis</button>
		</div>
	</section>
</form>

<?php if ($produk !== NULL): ?>
<template data-product-template>
	<div class="grid grid-cols-12 items-end gap-2 py-3" data-product-row>
		<div class="col-span-12 sm:col-span-7" data-field>
			<label class="<?= UI_LABEL ?>" data-label-product>Produk</label>
			<select class="<?= UI_INPUT ?>" required data-product data-combobox data-placeholder="Cari nama atau kode produk…"></select>
		</div>
		<div class="col-span-9 sm:col-span-4" data-field>
			<label class="<?= UI_LABEL ?>" data-label-date>Tanggal beli</label>
			<input type="date" required min="2000-01-01" max="<?= date('Y-m-d') ?>" class="<?= UI_INPUT ?>" data-product-date>
		</div>
		<div class="col-span-3 flex justify-end sm:col-span-1">
			<button type="button" class="<?= UI_ICON_BTN ?> hover:text-red-600" aria-label="Hapus produk" data-product-remove><?= icon('trash', 'h-4 w-4') ?></button>
		</div>
	</div>
</template>

<?= page_data('analisis-produk-data', array('produk' => $produk, 'max' => Skin_analysis_model::MAX_PRODUCTS)) ?>
<?php endif; ?>
<?= page_data('linevu-config', array('vendor' => $vendor, 'lookup' => site_url($skin_base.'/cari_customer'), 'hp' => $hp, 'keep' => $keep_identity)) ?>
<script src="<?= $vendor ?>tesseract/tesseract.min.js"></script>
<?= page_script('analisis-kulit') ?>
<?php if ($produk !== NULL) echo page_script('analisis-produk'); ?>
