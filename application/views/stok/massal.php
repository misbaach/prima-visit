<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Barang masuk / stok opname banyak Produk Jual sekaligus (Stok::masuk, Stok::opname → Stok::simpan_massal). Skrip: assets/js/stok-massal.js.
 * Variabel: $jenis (Stock_model::INBOUND | STOCK_TAKE), $judul, $stores, $store, $items (Produk Jual toko + stok sekarang),
 *           $surat (Stock_request_model::receivable — hanya Barang masuk), $pilih_surat (id surat dari ?surat=, 0 = tanpa)
 */
$masuk = $jenis === Stock_model::INBOUND;
$back  = site_url('stok').'?toko='.$store['id'].'&jenis=Jual';
$other = $masuk ? array('stok/opname', 'Stok opname') : array('stok/masuk', 'Barang masuk');
?>

<?= page_header($judul, $masuk
	? 'Isi jumlah yang diterima untuk produk yang datang saja, lalu simpan sekali. Stok toko langsung bertambah.'
	: 'Hitung fisik barang di toko, lalu isi jumlahnya. Produk yang dikosongkan tidak diubah; selisih terlihat sebelum disimpan.',
	'<a href="'.$back.'" class="'.UI_BTN.'">'.icon('arrow-left', 'h-4 w-4').' Stok Toko</a>'
	.'<a href="'.site_url($other[0]).'?toko='.$store['id'].'" class="'.UI_BTN.'">'.$other[1].'</a>') ?>

<form method="get" action="<?= site_url($masuk ? 'stok/masuk' : 'stok/opname') ?>" class="mb-4 flex flex-col gap-2 sm:flex-row sm:items-center">
	<label for="massal-toko" class="text-sm font-medium text-ink-700">Toko</label>
	<select id="massal-toko" name="toko" class="<?= UI_FILTER ?> sm:!w-80" data-autosubmit>
		<?php $kota = NULL; foreach ($stores as $s): ?>
			<?php if ($kota !== $s['nama_kota']): ?><?= $kota !== NULL ? '</optgroup>' : '' ?><optgroup label="<?= html_escape($s['nama_kota']) ?>"><?php $kota = $s['nama_kota']; endif; ?>
			<option value="<?= $s['id'] ?>" <?= $s['id'] === $store['id'] ? 'selected' : '' ?>><?= html_escape($s['nama_toko'].' — '.$s['nama_retailer']) ?></option>
		<?php endforeach; ?></optgroup>
	</select>
</form>

<form action="<?= site_url('stok/simpan_massal') ?>" data-ajax-form data-reset="false" data-batch-form data-jenis="<?= $masuk ? 'masuk' : 'opname' ?>" data-guard-unsaved novalidate class="space-y-4 pb-28">
	<input type="hidden" name="store_id" value="<?= $store['id'] ?>">
	<input type="hidden" name="jenis" value="<?= html_escape($jenis) ?>">
	<input type="hidden" name="request_id" value="" data-keep data-request-id>

	<?php if ($masuk): ?>
		<!-- Isi otomatis dari surat permohonan Produk Jual yang sudah disetujui -->
		<section class="<?= UI_CARD ?> p-4 sm:p-5" data-from-letter>
			<label for="massal-surat" class="<?= UI_LABEL ?>">Terima dari surat permohonan</label>
			<?php if ($surat): ?>
				<select id="massal-surat" class="<?= UI_INPUT ?> sm:max-w-xl" data-letter-select>
					<option value="">— Tanpa surat (kiriman lain) —</option>
					<?php foreach ($surat as $l): ?>
						<option value="<?= $l['id'] ?>" <?= $l['id'] === $pilih_surat ? 'selected' : '' ?>><?= html_escape($l['nomor']) ?> · disetujui <?= tanggal_indo($l['tanggal'], 'short') ?> · <?= count($l['items']) ?> produk</option>
					<?php endforeach; ?>
				</select>
				<p class="<?= UI_HELP ?>">Jumlah terisi sesuai surat — ubah bila kiriman tidak lengkap. Surat ditandai "barang diterima" setelah disimpan.</p>
			<?php else: ?>
				<p class="mt-1 text-sm text-ink-600">Tidak ada surat Produk Jual yang sudah disetujui dan menunggu barang di toko ini. Isi jumlah langsung di daftar di bawah.</p>
			<?php endif; ?>
		</section>
	<?php endif; ?>

	<section class="<?= UI_CARD ?>">
		<div class="sticky top-16 z-10 space-y-2 rounded-t-lg border-b border-line-200 bg-white px-4 py-3 sm:px-5">
			<h2 class="text-base font-semibold text-ink-900"><?= count($items) ?> Produk Jual di <?= html_escape($store['nama_toko']) ?></h2>
			<div class="relative">
				<label for="massal-cari" class="sr-only">Cari produk</label>
				<span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-ink-500" aria-hidden="true"><?= icon('search', 'h-4 w-4') ?></span>
				<input id="massal-cari" type="search" autocomplete="off" placeholder="Cari kode atau nama produk…" class="<?= UI_INPUT ?> !mt-0 pl-9" data-batch-search>
			</div>
		</div>
		<?php if ( ! $items): ?>
			<?= empty_state('Belum ada Produk Jual aktif', 'Tambahkan produk di Data Master → Produk.', 'cube') ?>
		<?php else: ?>
		<ul class="divide-y divide-line-100" data-batch-rows>
			<?php foreach ($items as $p): ?>
				<li class="grid grid-cols-[1fr_auto] items-center gap-x-3 px-4 py-3 transition-colors sm:px-5" data-batch-row data-stok="<?= $p['stok'] ?>" data-q="<?= html_escape(mb_strtolower($p['kode_barang'].' '.$p['nama_produk'])) ?>" data-field>
					<label for="jml-<?= $p['id'] ?>" class="min-w-0 cursor-pointer">
						<span class="block text-sm font-medium text-ink-900"><span class="mr-1 font-mono text-xs font-normal text-ink-600"><?= html_escape($p['kode_barang']) ?></span><?= html_escape(nama_ringkas($p['nama_produk'])) ?></span>
						<span class="block text-xs text-ink-600">Stok sekarang <b class="font-semibold tabular text-ink-900"><?= $p['stok'] ?></b> <?= html_escape($p['satuan']) ?><?= $p['status'] === 'Aman' ? '' : ' · '.html_escape($p['status']) ?></span>
						<?php if ( ! $masuk): ?><span class="block text-xs font-medium" data-diff aria-live="polite"></span><?php endif; ?>
					</label>
					<input id="jml-<?= $p['id'] ?>" name="jumlah[<?= $p['id'] ?>]" type="number" inputmode="numeric" min="<?= $masuk ? 1 : 0 ?>" max="<?= Stock_model::MAX_QTY ?>" step="1"
						class="<?= UI_INPUT ?> !mt-0 w-24 shrink-0 text-right tabular" placeholder="—" aria-label="<?= $masuk ? 'Jumlah masuk' : 'Jumlah fisik' ?> <?= html_escape(nama_ringkas($p['nama_produk'])) ?>" data-batch-qty>
				</li>
			<?php endforeach; ?>
			<li class="hidden px-5 py-10 text-center text-sm text-ink-600" data-batch-empty>Tidak ada produk yang cocok dengan pencarian.</li>
		</ul>
		<?php endif; ?>
	</section>

	<section class="<?= UI_CARD ?> p-4 sm:p-5" data-field>
		<label for="massal-catatan" class="<?= UI_LABEL ?>">Catatan <span class="text-xs font-normal text-ink-600">(opsional)</span></label>
		<textarea id="massal-catatan" name="catatan" rows="2" maxlength="200" class="<?= UI_INPUT ?>" placeholder="<?= $masuk ? 'Mis. surat jalan distributor no. 123, 2 rusak dikembalikan' : 'Mis. stok opname akhir bulan' ?>"></textarea>
	</section>

	<!-- Ringkasan & simpan: menempel di bawah layar -->
	<div class="fixed inset-x-0 bottom-0 z-20 border-t border-line-300 bg-white px-4 py-3 pb-[calc(0.75rem+env(safe-area-inset-bottom,0px))] md:left-24 xl:left-64">
		<div class="mx-auto flex max-w-6xl items-center justify-between gap-3">
			<p class="min-w-0 text-sm text-ink-700" data-batch-summary role="status" aria-live="polite">Belum ada jumlah yang diisi.</p>
			<button type="submit" class="<?= UI_BTN_PRIMARY ?> shrink-0"><?= icon('check', 'h-4 w-4') ?> Simpan <?= $masuk ? 'barang masuk' : 'stok opname' ?></button>
		</div>
	</div>
</form>

<?= page_data('stok-massal-data', array('surat' => array_column($surat, 'items', 'id'))) ?>
<?= page_script('stok-massal') ?>
