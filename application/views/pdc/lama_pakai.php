<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Pengaturan → Produk (Pdc_template::lama_pakai — izin pdc.settings; di dalam views/pdc/pengaturan.php): barang Jubelio —
 * lama pakai (migrasi 080), tautan ke Master Produk (083) & cara pakai (090). Variabel: $f (q, status), $rows
 * (Pdc_item_model::search: + saran [hari, data] | NULL, saran_produk), $products (id => nama produk jual), $items (summary),
 * $page_no, $pages, $total, $per_page.
 */
$link = function (array $over) use ($f) { return site_url('pdc/pengaturan/produk').'?'.http_build_query(array_filter($over + $f, 'strlen')); };
$day  = function ($date) { return $date ? tanggal_indo($date, 'short').' '.date('Y', strtotime($date)) : '—'; };
?>

<div class="mb-4 min-w-0">
	<h2 class="text-lg font-semibold text-ink-900">Produk & cara pakai</h2>
	<p class="max-w-3xl text-sm text-ink-600">Barang kasir Jubelio. <b class="font-medium text-ink-800">Cara pakai</b> singkat masuk ke pesan
		follow up lewat <code class="font-mono text-ink-800">{cara_pakai}</code>. <b class="font-medium text-ink-800">Lama pakai</b>: follow up
		restock direncanakan <?= Pdc_followup_auto_model::DUE_DAYS ?> hari sebelum perkiraan habis. <b class="font-medium text-ink-800">Produk
		Master</b>: pembelian di kasir PDC & toko retail digabung di Data Customer.
		<span class="font-medium tabular text-ink-800" data-usage-count><?= angka($items['cara']) ?> dari <?= angka($items['barang']) ?> barang</span>
		sudah diisi cara pakainya.</p>
</div>

<nav class="<?= UI_TABS ?> mb-4 max-w-full overflow-x-auto" aria-label="Saring barang" data-item-filters>
	<?php foreach (Pdc_item_model::FILTERS as $kode => $label): $on = $f['status'] === $kode; ?>
		<a href="<?= $link(array('status' => $kode)) ?>" class="<?= $on ? UI_TAB_ACTIVE : UI_TAB ?>" <?= $on ? 'aria-current="true"' : '' ?>
			data-item-filter="<?= $kode ?: 'semua' ?>"><?= $label ?></a>
	<?php endforeach; ?>
</nav>

<section class="<?= UI_CARD ?>">
	<form method="get" action="<?= site_url('pdc/pengaturan/produk') ?>" class="flex flex-wrap gap-2 border-b border-line-200 p-4" data-item-search>
		<?php if ($f['status']): ?><input type="hidden" name="status" value="<?= html_escape($f['status']) ?>"><?php endif; ?>
		<div class="relative min-w-0 flex-1 basis-64">
			<span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-ink-500"><?= icon('search', 'h-4 w-4') ?></span>
			<input type="search" name="q" value="<?= html_escape($f['q']) ?>" placeholder="Cari nama atau kode barang…" class="<?= UI_FILTER ?> pl-9" aria-label="Cari barang">
		</div>
		<button type="submit" class="<?= UI_BTN_PRIMARY ?>"><?= icon('search', 'h-4 w-4') ?> Cari</button>
		<?php if ($f['q']): ?><a href="<?= $link(array('q' => '')) ?>" class="<?= UI_BTN ?>">Hapus pencarian</a><?php endif; ?>
	</form>

	<?php if ( ! $rows): ?>
		<?= empty_state('Tidak ada barang', $f['q'] || $f['status'] ? 'Coba ubah pencarian atau pilih filter lain.' : 'Barang muncul setelah sinkron Jubelio menarik transaksi pelanggan.', 'search') ?>
	<?php else: ?>
	<div class="<?= UI_TABLE_WRAP ?>">
		<table data-cards class="min-w-full divide-y divide-line-100 text-sm" data-item-table>
			<thead class="bg-paper">
				<tr>
					<th scope="col" data-card="title" class="<?= UI_TH ?>">Barang</th>
					<th scope="col" class="<?= UI_TH ?> text-right">Pembeli</th>
					<th scope="col" class="<?= UI_TH ?>">Terakhir terjual</th>
					<th scope="col" class="<?= UI_TH ?>">Saran dari data</th>
					<th scope="col" class="<?= UI_TH ?>">Lama pakai</th>
					<th scope="col" class="<?= UI_TH ?>">Cara pakai</th>
					<th scope="col" class="<?= UI_TH ?>">Produk Master</th>
					<th scope="col" data-card="actions" class="<?= UI_TH ?>"><span class="sr-only">Aksi</span></th>
				</tr>
			</thead>
			<tbody class="divide-y divide-line-100">
				<?php foreach ($rows as $r): $tip = $r['saran']; $set = $r['hari'] !== NULL; $pick = $r['produk_id'] ?: $r['saran_produk']; ?>
					<tr class="align-top" data-item-row="<?= html_escape($r['kode_barang']) ?>">
						<td class="<?= UI_TD ?>">
							<span class="font-medium text-ink-900"><?= html_escape($r['nama_barang']) ?></span>
							<p class="font-mono text-xs text-ink-600"><?= html_escape($r['kode_barang']) ?></p>
						</td>
						<td class="<?= UI_TD ?> text-right tabular"><?= angka($r['pembeli']) ?></td>
						<td class="<?= UI_TD ?> text-ink-700"><?= $day($r['terakhir']) ?></td>
						<td class="<?= UI_TD ?>" data-item-tip>
							<?php if ($tip): ?><span class="tabular text-ink-900"><?= angka($tip['hari']) ?> hari</span>
								<p class="text-xs text-ink-600">dari <?= angka($tip['data']) ?> kali beli ulang</p>
							<?php else: ?><span class="text-ink-600">Data belum cukup</span><?php endif; ?>
						</td>
						<td class="<?= UI_TD ?>" data-item-days>
							<?php if ($set): ?><span class="font-medium tabular text-ink-900"><?= angka($r['hari']) ?> hari</span>
							<?php else: ?><span class="text-ink-600">Tanpa pengingat</span><?php endif; ?>
							<?php if ($r['diubah_pada']): ?><p class="text-xs text-ink-600"><?= html_escape($r['diubah_oleh'] ?: 'Pengguna terhapus') ?> · <?= waktu_lalu($r['diubah_pada']) ?></p><?php endif; ?>
						</td>
						<td class="<?= UI_TD ?> max-w-xs" data-item-usage>
							<?php if ($r['cara_pakai']): ?><span class="line-clamp-2 text-ink-900"><?= html_escape($r['cara_pakai']) ?></span>
							<?php else: ?><span class="text-ink-600">Belum diisi</span><?php endif; ?>
						</td>
						<td class="<?= UI_TD ?>" data-item-product="<?= (int) $r['produk_id'] ?>">
							<?php if ($r['produk_id']): ?><span class="font-medium text-ink-900"><?= html_escape(nama_ringkas($r['produk'])) ?></span>
							<?php elseif ($r['saran_produk']): ?><span class="text-ink-600">Saran: <?= html_escape(nama_ringkas($products[$r['saran_produk']])) ?></span>
							<?php else: ?><span class="text-ink-600">Belum ditautkan</span><?php endif; ?>
						</td>
						<td class="<?= UI_TD ?> text-right">
							<button type="button" class="<?= UI_BTN ?>" data-modal-open="#item-modal" data-title="<?= html_escape($r['nama_barang']) ?>"
								data-fill="<?= json_attr(array('kode_barang' => $r['kode_barang'], 'hari' => $set ? (int) $r['hari'] : ($tip ? $tip['hari'] : ($r['id'] ? '' : Pdc_item_model::DEFAULT_DAYS)),
									'produk_id' => $pick ? (string) $pick : '', 'cara_pakai' => (string) $r['cara_pakai'])) ?>"
								data-item-edit><?= icon('pencil', 'h-4 w-4') ?> Atur</button>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	</div>
	<?php $this->load->view('partials/pagination', array('page_no' => $page_no, 'pages' => $pages, 'total' => $total, 'per_page' => $per_page, 'base' => 'pdc/pengaturan/produk')); ?>
	<?php endif; ?>
</section>
<p class="mt-3 <?= UI_HELP ?>">Saran = jarak tengah (median) antara dua pembelian barang yang sama oleh pelanggan yang sama; pembelian berjarak
	kurang dari <?= Pdc_item_model::MIN_GAP ?> hari diabaikan, dan saran baru muncul setelah ada <?= Pdc_item_model::MIN_SAMPLES ?> kali beli ulang.</p>

<div id="item-modal" class="fixed inset-0 z-50 hidden items-end justify-center bg-ink-900/40 p-0 sm:items-center sm:p-4" data-modal role="dialog" aria-modal="true" aria-labelledby="item-title">
	<form class="flex max-h-full w-full max-w-md flex-col rounded-t-lg bg-white shadow-xl sm:rounded-lg" action="<?= site_url('pdc/template/simpan_lama_pakai') ?>" data-ajax-form novalidate data-item-form>
		<div class="flex items-center justify-between gap-3 border-b border-line-200 px-5 py-4">
			<h3 id="item-title" class="min-w-0 text-base font-semibold text-ink-900" data-modal-title>Barang</h3>
			<button type="button" class="<?= UI_ICON_BTN ?>" data-modal-close aria-label="Tutup"><?= icon('x', 'h-5 w-5') ?></button>
		</div>
		<div class="px-5 py-4">
			<input type="hidden" name="kode_barang">
			<div data-field>
				<label for="it-hari" class="<?= UI_LABEL ?>">Lama pakai (hari)</label>
				<input id="it-hari" name="hari" type="number" min="<?= Pdc_item_model::MIN_DAYS ?>" max="<?= Pdc_item_model::MAX_DAYS ?>" inputmode="numeric" class="<?= UI_INPUT ?>">
				<p class="<?= UI_HELP ?>"><?= Pdc_item_model::MIN_DAYS ?>–<?= Pdc_item_model::MAX_DAYS ?> hari. Bila belum diatur terisi saran dari data,
					atau <?= Pdc_item_model::DEFAULT_DAYS ?> hari. Kosongkan untuk mematikan pengingat restock barang ini.</p>
			</div>
			<div class="mt-4" data-field>
				<label for="it-cara" class="<?= UI_LABEL ?>">Cara pakai</label>
				<textarea id="it-cara" name="cara_pakai" rows="3" maxlength="<?= Pdc_item_model::USAGE_MAX ?>" class="<?= UI_INPUT ?>"
					placeholder="Mis. Oles tipis di malam hari setelah toner, hindari area mata."></textarea>
				<p class="<?= UI_HELP ?>">Masuk ke pesan follow up lewat {cara_pakai}. Paling banyak <?= Pdc_item_model::USAGE_MAX ?> karakter.</p>
			</div>
			<div class="mt-4" data-field>
				<label for="it-produk" class="<?= UI_LABEL ?>">Sama dengan produk (Master Produk)</label>
				<select id="it-produk" name="produk_id" class="<?= UI_INPUT ?>">
					<option value="">— Belum ditautkan —</option>
					<?php foreach ($products as $id => $nama): ?><option value="<?= (int) $id ?>"><?= html_escape(nama_ringkas($nama)) ?></option><?php endforeach; ?>
				</select>
				<p class="<?= UI_HELP ?>">Terisi saran (nama sama) bila belum ditautkan. Pembelian barang ini digabung dengan produk tersebut di Data Customer.</p>
			</div>
		</div>
		<div class="flex justify-end gap-2 border-t border-line-200 px-5 py-4">
			<button type="button" class="<?= UI_BTN ?>" data-modal-close>Batal</button>
			<button type="submit" class="<?= UI_BTN_PRIMARY ?>"><?= icon('check', 'h-4 w-4') ?> Simpan</button>
		</div>
	</form>
</div>
