<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Isian stok banyak produk sekaligus (skrip: assets/js/stok-massal.js). Kiriman dari surat dicatat lewat penerimaan di halaman surat.
 * - $mode 'penyesuaian': Admin, Produk Jual & Sample, isi stok sebenarnya + alasan wajib (Stok::penyesuaian → simpan_massal, migrasi 048)
 * - $mode 'opname'     : BA, Produk Jual saja, isi hasil hitung fisik, catatan opsional (Stok::opname → simpan_opname, migrasi 049);
 *                        fisik < sistem → alasan wajib, Rusak / Kedaluwarsa wajib foto, lalu diverifikasi TL (migrasi 067)
 * Variabel: $mode, $stores, $store, $items (produk toko + stok sekarang)
 */
$adjust = $mode === 'penyesuaian';
$m = $adjust
	? array('title' => 'Penyesuaian Stok', 'url' => 'stok/penyesuaian', 'save' => 'stok/simpan_massal', 'what' => 'Produk Jual &amp; Sample', 'input' => 'Stok sebenarnya', 'button' => 'Simpan penyesuaian',
		'sub' => 'Isi stok sebenarnya untuk produk yang perlu disesuaikan — mis. stok awal, selisih hitung, barang rusak / hilang. Produk yang dikosongkan tidak diubah.')
	: array('title' => 'Stok Opname', 'url' => 'stok/opname', 'save' => 'stok/simpan_opname', 'what' => 'Produk Jual', 'input' => 'Jumlah fisik', 'button' => 'Simpan stok opname',
		'sub' => 'Hitung fisik Produk Jual di rak & gudang toko, lalu isi jumlahnya. Bila fisik kurang dari sistem, pilih alasannya (rusak / kedaluwarsa: sertakan foto) — Team Leader akan mengecek. Produk yang dikosongkan tidak diubah.');
?>

<?= page_header($m['title'], $m['sub']) ?>

<form method="get" action="<?= site_url($m['url']) ?>" class="mb-4 flex flex-col gap-2 sm:flex-row sm:items-center">
	<label for="massal-toko" class="text-sm font-medium text-ink-700">Toko</label>
	<select id="massal-toko" name="toko" class="<?= UI_FILTER ?> sm:!w-80" data-autosubmit>
		<?php $kota = NULL; foreach ($stores as $s): ?>
			<?php if ($kota !== $s['nama_kota']): ?><?= $kota !== NULL ? '</optgroup>' : '' ?><optgroup label="<?= html_escape($s['nama_kota']) ?>"><?php $kota = $s['nama_kota']; endif; ?>
			<option value="<?= $s['id'] ?>" <?= $s['id'] === $store['id'] ? 'selected' : '' ?>><?= html_escape($s['nama_toko'].' — '.$s['nama_retailer']) ?></option>
		<?php endforeach; ?></optgroup>
	</select>
</form>

<form action="<?= site_url($m['save']) ?>" data-ajax-form data-reset="false" data-batch-form data-mode="<?= $mode ?>" data-guard-unsaved novalidate class="space-y-4 pb-44 md:pb-28">
	<input type="hidden" name="store_id" value="<?= $store['id'] ?>">

	<section class="<?= UI_CARD ?>">
		<div class="sticky top-16 z-10 space-y-2 rounded-t-lg border-b border-line-200 bg-white px-4 py-3 sm:px-5">
			<h2 class="text-base font-semibold text-ink-900"><?= count($items) ?> <?= $m['what'] ?> di <?= html_escape($store['nama_toko']) ?></h2>
			<div class="relative">
				<label for="massal-cari" class="sr-only">Cari produk</label>
				<span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-ink-500" aria-hidden="true"><?= icon('search', 'h-4 w-4') ?></span>
				<input id="massal-cari" type="search" autocomplete="off" placeholder="Cari kode atau nama produk…" class="<?= UI_INPUT ?> !mt-0 pl-9" data-batch-search>
			</div>
		</div>
		<?php if ( ! $items): ?>
			<?= empty_state('Belum ada Produk Jual / Sample aktif', 'Tambahkan produk di Data Master → Produk.', 'cube') ?>
		<?php else: ?>
		<ul class="divide-y divide-line-100" data-batch-rows>
			<?php $head = NULL; foreach ($items as $p): ?>
				<?php if ($p['jenis'] !== $head): $head = $p['jenis']; ?>
					<li class="bg-paper px-4 py-2 text-xs font-semibold uppercase tracking-wide text-ink-600 sm:px-5" data-batch-head><?= $head === 'Jual' ? 'Produk Jual' : 'Sample' ?></li>
				<?php endif; ?>
				<li class="grid grid-cols-[auto_1fr_auto] items-center gap-x-3 px-4 py-3 transition-colors sm:px-5" data-batch-row data-stok="<?= $p['stok'] ?>" data-q="<?= html_escape(mb_strtolower($p['kode_barang'].' '.$p['nama_produk'])) ?>" data-field>
					<?= product_thumb(product_photo_url($p), 'h-10 w-10') ?>
					<label for="jml-<?= $p['id'] ?>" class="min-w-0 cursor-pointer">
						<span class="block text-sm font-medium text-ink-900"><span class="mr-1 font-mono text-xs font-normal text-ink-600"><?= html_escape($p['kode_barang']) ?></span><?= html_escape(nama_ringkas($p['nama_produk'])) ?></span>
						<span class="block text-xs text-ink-600">Stok sekarang <b class="font-semibold tabular text-ink-900"><?= $p['stok'] ?></b> <?= html_escape($p['satuan']) ?><?= $p['status'] === 'Aman' ? '' : ' · '.html_escape($p['status']) ?></span>
						<span class="block text-xs font-medium" data-diff aria-live="polite"></span>
					</label>
					<input id="jml-<?= $p['id'] ?>" name="jumlah[<?= $p['id'] ?>]" type="number" inputmode="numeric" min="0" max="<?= Stock_model::MAX_QTY ?>" step="1"
						class="<?= UI_INPUT ?> !mt-0 w-24 shrink-0 text-right tabular" placeholder="—" aria-label="<?= $m['input'] ?> <?= html_escape(nama_ringkas($p['nama_produk'])) ?>" data-batch-qty>
					<?php if ( ! $adjust): ?>
					<!-- Selisih kurang (fisik < sistem): alasan wajib, foto untuk rusak / kedaluwarsa — ditampilkan stok-massal.js -->
					<div class="col-span-3 mt-3 hidden space-y-3 rounded-lg border border-brand-peach-300 bg-brand-peach-50 p-3" data-shortage>
						<div data-field>
							<label for="alasan-<?= $p['id'] ?>" class="<?= UI_LABEL ?>">Alasan barang kurang <span class="text-red-600">*</span></label>
							<select id="alasan-<?= $p['id'] ?>" name="alasan[<?= $p['id'] ?>]" class="<?= UI_INPUT ?>" data-shortage-reason disabled>
								<option value="">Pilih alasan…</option>
								<?php foreach (Stock_discrepancy_model::ALASAN as $key => $label): ?><option value="<?= $key ?>"><?= $label ?></option><?php endforeach; ?>
							</select>
							<p class="<?= UI_HELP ?>">Team Leader akan mengecek fisik barang ini.</p>
						</div>
						<?php $this->load->view('partials/photo_input', array('name' => 'foto_'.$p['id'], 'id' => 'ph-selisih-'.$p['id'], 'label' => 'Foto barang',
							'hint' => 'Wajib untuk barang rusak / kedaluwarsa — foto barangnya dengan jelas.', 'class' => 'hidden', 'attrs' => 'data-shortage-photo')); ?>
					</div>
					<?php endif; ?>
				</li>
			<?php endforeach; ?>
			<li class="hidden px-5 py-10 text-center text-sm text-ink-600" data-batch-empty>Tidak ada produk yang cocok dengan pencarian.</li>
		</ul>
		<?php endif; ?>
	</section>

	<section class="<?= UI_CARD ?> p-4 sm:p-5" data-field>
		<?php if ($adjust): ?>
		<label for="massal-catatan" class="<?= UI_LABEL ?>">Alasan penyesuaian <span class="text-red-600">*</span></label>
		<textarea id="massal-catatan" name="catatan" rows="2" maxlength="200" aria-required="true" class="<?= UI_INPUT ?>" placeholder="Mis. stok awal sebelum aplikasi dipakai, hasil hitung ulang 18 Nov, 2 botol pecah"></textarea>
		<p class="mt-1 text-xs text-ink-600">Tercatat sebagai <b class="font-medium text-ink-900">Penyesuaian Admin</b> di riwayat stok, lengkap dengan stok sebelum &amp; sesudahnya.</p>
		<?php else: ?>
		<label for="massal-catatan" class="<?= UI_LABEL ?>">Catatan <span class="text-xs font-normal text-ink-600">(opsional)</span></label>
		<textarea id="massal-catatan" name="catatan" rows="2" maxlength="200" class="<?= UI_INPUT ?>" placeholder="Mis. hitung fisik akhir bulan, 1 botol rusak di rak"></textarea>
		<p class="mt-1 text-xs text-ink-600">Tercatat sebagai <b class="font-medium text-ink-900">Stok opname</b> di riwayat stok (fisik &amp; sistem).</p>
		<?php endif; ?>
	</section>

	<!-- Ringkasan & simpan: menempel di bawah layar -->
	<!-- HP: di atas menu bawah (tinggi 4rem); tablet/desktop: menempel di dasar layar -->
	<div class="fixed inset-x-0 bottom-[calc(4rem+env(safe-area-inset-bottom,0px))] z-20 border-t border-line-300 bg-white px-4 py-3 md:bottom-0 md:left-24 md:pb-[calc(0.75rem+env(safe-area-inset-bottom,0px))] xl:left-64">
		<div class="mx-auto flex max-w-6xl items-center justify-between gap-3">
			<p class="min-w-0 text-sm text-ink-700" data-batch-summary role="status" aria-live="polite">Belum ada stok yang diisi.</p>
			<button type="submit" class="<?= UI_BTN_PRIMARY ?> shrink-0"><?= icon('check', 'h-4 w-4') ?> <?= $m['button'] ?></button>
		</div>
	</div>
</form>

<?php if ( ! $adjust): ?><?= page_script('photo-input') ?><?php endif; ?>
<?= page_script('stok-massal') ?>
