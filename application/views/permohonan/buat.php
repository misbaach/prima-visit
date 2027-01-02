<?php defined('BASEPATH') OR exit('No direct script access allowed');
/** Variabel: $stores, $store_id, $prefill (isi otomatis dari stok menipis: produk_id, jumlah, stok, min), $tersedia (store_id => produk_id => On Available stok TL kota toko), $isi (Jual|Sample|NULL), $keperluan, $products (Tester|Sample|Jual => [id, kode, nama, satuan] — kode hanya untuk Jual), $stok (store_id => produk_id => stok produk jual & sample), $my_ttd (data URI tanda tangan BA | NULL), $tanpa_tl (kota BA belum punya Team Leader → langsung Manager Retail) */
$groups = array(
	'Tester' => array('label' => 'Tester', 'hint' => 'Produk tester untuk dicobakan ke customer di toko. Tiap tester: pilih alasannya dan foto wadah tester lamanya.'),
	'Sample' => array('label' => 'Sample', 'hint' => 'Sachet sample untuk dibagikan ke customer — stok saat ini ikut ditampilkan.'),
	'Jual'   => array('label' => 'Produk Jual', 'hint' => 'Stok produk jual untuk toko — stok saat ini ikut ditampilkan.'),
);
?>

<?= page_header('Buat Surat Permohonan', ($tanpa_tl ? 'Kota toko ini belum punya Team Leader: surat langsung ke Manager Retail.' : 'Divalidasi Team Leader lalu Manager Retail.')
	.' Produk Jual yang disetujui langsung dikirim ke email distributor.'.($tersedia ? ' Sample & Tester diambil dari stok Team Leader: paling banyak sejumlah yang tersedia, dan Produk Jual diajukan di surat tersendiri.' : '')) ?>

<?php if ( ! $stores): ?>
	<section class="<?= UI_CARD ?>"><?= empty_state('Belum ada toko di kota tugas Anda', 'Hubungi Admin untuk mengatur kota tugas dan toko.', 'store') ?></section>
<?php else: ?>
<form action="<?= site_url('permohonan/simpan') ?>" data-ajax-form data-reset="false" data-request-form data-guard-unsaved novalidate class="space-y-6">
	<?php if ($prefill): $what = $isi === 'Sample' ? 'sample' : 'produk jual'; ?>
		<div class="flex gap-3 rounded-lg border border-brand-peach-200 bg-brand-peach-50 p-4 text-sm text-brand-peach-900" role="status" data-prefill-info>
			<?= icon('info', 'h-5 w-5 shrink-0') ?>
			<p class="max-w-2xl"><b class="font-semibold"><?= count($prefill) ?> <?= $what ?> yang menipis / habis sudah diisikan.</b> Jumlah usulan mengisi kembali sampai <?= Stock_model::RESTOCK_FACTOR ?>× batas minimum — periksa, ubah, atau hapus bila perlu, lalu lengkapi lampirannya.</p>
		</div>
	<?php endif; ?>
	<section class="<?= UI_CARD ?> p-5">
		<div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
			<div data-field>
				<label for="rq-store" class="<?= UI_LABEL ?>">Untuk toko <span class="text-red-600">*</span></label>
				<select id="rq-store" name="store_id" required class="<?= UI_INPUT ?>">
					<option value="">Pilih toko</option>
					<?php foreach ($stores as $s): ?><option value="<?= $s['id'] ?>" <?= $store_id === $s['id'] ? 'selected' : '' ?>><?= html_escape($s['nama_toko'].' — '.$s['nama_retailer']) ?></option><?php endforeach; ?>
				</select>
				<?php if ($store_id): ?><p class="mt-1 text-xs text-ink-600"><?= $prefill ? 'Toko yang stoknya menipis / habis.' : 'Otomatis terisi toko aktif Anda.' ?></p><?php endif; ?>
			</div>
			<div data-field class="sm:col-span-2">
				<label for="rq-need" class="<?= UI_LABEL ?>">Keperluan <span class="text-red-600">*</span></label>
				<textarea id="rq-need" name="keperluan" rows="3" required minlength="10" maxlength="1000" class="<?= UI_INPUT ?>" placeholder="Mis. Stok sample sunscreen habis, banyak customer meminta untuk dicoba sebelum membeli."><?= html_escape($keperluan) ?></textarea>
			</div>
		</div>
	</section>

	<?php foreach ($groups as $key => $g): ?>
		<section class="<?= UI_CARD ?>" data-group="<?= $key ?>">
			<div class="border-b border-line-200 px-5 py-4">
				<div class="flex items-center justify-between gap-3">
					<h2 class="flex items-center gap-2 text-base font-semibold text-ink-900"><span class="h-2.5 w-2.5 shrink-0 rounded-sm <?= array('Tester' => 'bg-brand-peach-400', 'Sample' => 'bg-brand-mint-500', 'Jual' => 'bg-brand-pink-400')[$key] ?>" aria-hidden="true"></span><?= $g['label'] ?></h2>
					<button type="button" class="<?= UI_BTN ?> shrink-0" data-add="<?= $key ?>" <?= $products[$key] ? '' : 'disabled' ?>><?= icon('plus', 'h-4 w-4') ?> Tambah</button>
				</div>
				<p class="mt-1 text-sm text-ink-600"><?= $g['hint'] ?></p>
			</div>
			<div class="divide-y divide-line-100" data-rows></div>
			<p class="px-5 py-4 text-sm text-ink-500" data-empty><?= $products[$key] ? 'Belum ada '.strtolower($g['label']).' yang diminta.' : 'Tidak ada produk '.strtolower($g['label']).' aktif.' ?></p>
		</section>
	<?php endforeach; ?>

	<!-- Lampiran wajib sesuai jenis produk yang diminta; diperiksa tahap pertama, tidak dicetak di surat -->
	<section class="<?= UI_CARD ?> p-5" aria-labelledby="lampiran-title" data-attachments>
		<div class="flex items-start gap-2">
			<span class="mt-0.5 text-ink-500"><?= icon('paperclip', 'h-5 w-5') ?></span>
			<div>
				<h2 id="lampiran-title" class="text-base font-semibold text-ink-900">Lampiran</h2>
				<p class="text-sm text-ink-600">Diperiksa <?= $tanpa_tl ? 'Manager Retail' : 'Team Leader' ?> sebelum surat disetujui. Lampiran tidak dicetak di surat.</p>
			</div>
		</div>
		<p class="mt-3 text-sm text-ink-500" data-attach-empty>Pilih produk terlebih dahulu — lampiran yang wajib menyesuaikan jenis produk yang diminta.</p>
		<div class="mt-4 grid grid-cols-1 gap-5 md:grid-cols-2">
			<?php
			$this->load->view('partials/photo_input', array('name' => 'lampiran_surat', 'label' => 'Foto surat permohonan manual', 'class' => 'hidden',
				'hint' => 'Wajib untuk Produk Jual: surat permohonan barang yang sudah diisi tangan dan ditandatangani. Pastikan seluruh halaman masuk dan tulisannya terbaca.',
				'attrs' => 'data-attach="lampiran_surat" data-missing="Foto surat permohonan manual wajib dilampirkan."'));
			$this->load->view('partials/photo_input', array('name' => 'lampiran_kondisi', 'label' => 'Foto kondisi sample', 'class' => 'hidden',
				'hint' => 'Wajib untuk Sample: satu foto yang memperlihatkan sisa sample saat ini di toko. (Tester difoto per produk di bagian Tester.)',
				'attrs' => 'data-attach="lampiran_kondisi" data-missing="Foto kondisi sample wajib dilampirkan."'));
			?>
		</div>
	</section>

	<!-- Tanda tangan pemohon: wajib, dibubuhkan otomatis di surat -->
	<section class="<?= UI_CARD ?> p-5" aria-labelledby="ttd-pemohon" data-my-sign>
		<div class="flex flex-wrap items-center justify-between gap-3">
			<div class="min-w-0">
				<h2 id="ttd-pemohon" class="text-base font-semibold text-ink-900">Tanda tangan pemohon <span class="text-red-600" aria-hidden="true">*</span></h2>
				<p class="text-sm text-ink-600" data-my-sign-text><?= $my_ttd ? 'Dibubuhkan otomatis di surat, di bagian Pemohon.' : 'Belum ada — buat sekali, lalu dipakai untuk surat-surat berikutnya.' ?></p>
			</div>
			<button type="button" class="<?= $my_ttd ? UI_BTN : UI_BTN_PRIMARY ?> shrink-0" data-modal-open="#my-sign-modal" data-my-sign-btn><?= icon('pencil', 'h-4 w-4') ?> <span data-my-sign-label><?= $my_ttd ? 'Ganti' : 'Buat tanda tangan' ?></span></button>
		</div>
		<div class="mt-3 grid h-24 place-items-center rounded-md border border-line-200 bg-white p-2 <?= $my_ttd ? '' : 'hidden' ?>" data-my-sign-preview>
			<?php if ($my_ttd): ?><img src="<?= $my_ttd ?>" alt="Tanda tangan Anda" class="max-h-20 max-w-full object-contain"><?php endif; ?>
		</div>
		<p class="mt-2 hidden text-sm font-medium text-red-700" data-my-sign-error role="alert">Buat tanda tangan Anda terlebih dahulu.</p>
	</section>

	<div class="flex flex-col-reverse gap-2 sm:flex-row sm:items-center sm:justify-between">
		<p class="text-sm text-ink-600" data-summary>Belum ada produk dipilih.</p>
		<div class="flex gap-2">
			<a href="<?= site_url('permohonan') ?>" class="<?= UI_BTN ?>">Batal</a>
			<button type="submit" class="<?= UI_BTN_PRIMARY ?>"><?= icon('document', 'h-4 w-4') ?> Kirim Surat Permohonan</button>
		</div>
	</div>
</form>

<!-- Modal: gambar tanda tangan tanpa meninggalkan form (isi form tetap) -->
<div id="my-sign-modal" class="fixed inset-0 z-50 hidden items-end justify-center bg-ink-900/40 p-4 sm:items-center" data-modal role="dialog" aria-modal="true" aria-labelledby="my-sign-title">
	<form class="flex max-h-full w-full max-w-lg flex-col rounded-lg bg-white shadow-xl" action="<?= site_url('akun/simpan_ttd') ?>" data-ajax-form data-reload="false" data-my-sign-form>
		<input type="hidden" name="inline" value="1" data-keep>
		<div class="flex items-center justify-between border-b border-line-200 px-5 py-4">
			<h3 id="my-sign-title" class="text-base font-semibold text-ink-900">Tanda tangan Anda</h3>
			<button type="button" class="<?= UI_ICON_BTN ?>" data-modal-close aria-label="Tutup"><?= icon('x', 'h-5 w-5') ?></button>
		</div>
		<div class="scrollbar-thin overflow-y-auto px-5 py-4" data-field>
			<div class="flex items-center justify-between">
				<span class="<?= UI_LABEL ?> mb-0" id="ms-canvas-label">Gambar tanda tangan <span class="text-red-600">*</span></span>
				<button type="button" class="<?= UI_BTN_TEXT ?>" data-sign-clear><?= icon('refresh', 'h-4 w-4') ?> Ulangi</button>
			</div>
			<div class="relative mt-1 rounded-lg border-2 border-dashed border-line-500 bg-white">
				<canvas class="block h-52 w-full touch-none rounded-lg" role="img" aria-labelledby="ms-canvas-label" aria-describedby="ms-canvas-help" data-sign-canvas></canvas>
				<span class="pointer-events-none absolute inset-x-6 bottom-10 border-b border-line-300" aria-hidden="true"></span>
				<span class="pointer-events-none absolute inset-0 grid place-items-center text-sm text-ink-500" data-sign-hint>Tanda tangan di sini</span>
			</div>
			<p class="mt-1 text-xs text-ink-600" id="ms-canvas-help">Gunakan jari atau stylus. Tersimpan di akun Anda dan dipakai untuk surat berikutnya — bisa juga diunggah dari foto di menu Tanda Tangan.</p>
			<input type="hidden" name="ttd_kanvas" data-sign-value>
		</div>
		<div class="flex justify-end gap-2 border-t border-line-200 px-5 py-4">
			<button type="button" class="<?= UI_BTN ?>" data-modal-close>Batal</button>
			<button type="submit" class="<?= UI_BTN_PRIMARY ?>"><?= icon('check', 'h-4 w-4') ?> Simpan tanda tangan</button>
		</div>
	</form>
</div>

<template data-row-template>
	<div class="grid grid-cols-12 items-start gap-2 px-5 py-3" data-item>
		<div class="col-span-12 sm:col-span-6">
			<select class="<?= UI_INPUT ?> !mt-0" required data-product aria-label="Produk"></select>
		</div>
		<div class="col-span-4 sm:col-span-2">
			<label class="sr-only">Jumlah</label>
			<input type="number" min="1" max="9999" value="1" required class="<?= UI_INPUT ?> !mt-0 tabular" data-qty aria-label="Jumlah">
		</div>
		<div class="col-span-6 sm:col-span-3">
			<input type="text" maxlength="255" placeholder="Catatan (opsional)" class="<?= UI_INPUT ?> !mt-0" data-note aria-label="Catatan">
		</div>
		<div class="col-span-2 sm:col-span-1 flex justify-end">
			<button type="button" class="<?= UI_ICON_BTN ?> mt-1 hover:text-red-600" aria-label="Hapus baris" data-remove><?= icon('trash', 'h-4 w-4') ?></button>
		</div>
	</div>
</template>

<!-- Tambahan baris Tester: alasan + foto wadah tester lama (wajib kecuali "Belum pernah ada di toko"); __i__ = nomor baris -->
<template data-tester-template>
	<div class="col-span-12 grid grid-cols-1 gap-3 rounded-md bg-paper p-3 sm:grid-cols-2" data-tester-extra>
		<div data-field>
			<label for="rq-alasan-__i__" class="<?= UI_LABEL ?>">Alasan meminta tester <span class="text-red-600">*</span></label>
			<select id="rq-alasan-__i__" name="items[__i__][alasan]" required class="<?= UI_INPUT ?>" data-tester-reason>
				<option value="">Pilih alasan…</option>
				<?php foreach (Stock_request_model::TESTER_REASONS as $k => $v): ?><option value="<?= $k ?>"><?= $v ?></option><?php endforeach; ?>
			</select>
			<p class="<?= UI_HELP ?>">"Belum pernah ada" hanya untuk tester yang belum pernah dimiliki toko ini.</p>
		</div>
		<?php $this->load->view('partials/photo_input', array('name' => 'foto_item___i__', 'id' => 'ph-tester-__i__', 'label' => 'Foto wadah tester lama',
			'hint' => 'Foto tester lama yang habis/rusak. Wadahnya diserahkan ke Team Leader saat tester baru datang.',
			'attrs' => 'data-attach="foto_item___i__" data-tester-photo data-missing="Foto wadah tester lama wajib dilampirkan."')); ?>
	</div>
</template>

<?= page_data('permohonan-buat-data', array('products' => $products, 'stok' => $stok, 'tersedia' => (object) $tersedia, 'hasSign' => (bool) $my_ttd, 'signedButtonClass' => UI_BTN.' shrink-0',
	'prefill' => array('jenis' => $isi, 'items' => array_map(function ($l) { return array('id' => (int) $l['produk_id'], 'qty' => (int) $l['jumlah']); }, $prefill)))) ?>
<?= page_script('photo-input') ?>
<?= page_script('permohonan-buat') ?>
<?php endif; ?>
