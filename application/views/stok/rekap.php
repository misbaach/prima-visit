<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Rekap stok Produk Jual (Stok::rekap). Variabel: $rows, $total, $months (bulan yang dihitung) — Stock_recap_model::recap;
 * $f (bulan, group, kota, toko, produk), $months_opt (pilihan bulan), $cities (kota_id => nama), $stores, $products
 */
$q     = array_filter(array('per' => $f['group'], 'bulan' => $f['bulan'], 'kota' => $f['kota'] ?: '', 'toko' => $f['toko'] ?: '', 'produk' => $f['produk'] ?: ''), 'strlen');
$num   = function ($v) { return number_format((int) $v, 0, ',', '.'); };
$signed = function ($v) use ($num) { return (int) $v > 0 ? '+'.$num($v) : ((int) $v < 0 ? '−'.$num(-$v) : '0'); };
$head  = array('toko' => 'Toko', 'produk' => 'Produk', 'kota' => 'Kota', 'bulan' => 'Bulan')[$f['group']];
$period = $f['group'] === 'bulan' ? tanggal_indo($months[0].'-01', 'bulan').' – '.tanggal_indo($f['bulan'].'-01', 'bulan') : tanggal_indo($f['bulan'].'-01', 'bulan');
$actions = '<a href="'.site_url('stok/rekap_export').'?'.http_build_query($q).'" class="'.UI_BTN.'" data-recap-export>'.icon('download', 'h-4 w-4').' Ekspor Excel</a>';
?>

<?= page_header('Rekap Stok', 'Produk Jual · '.$period.' — awal, masuk, terjual, opname, akhir.', $actions) ?>

<nav class="<?= UI_TABS ?> mb-4 w-full sm:w-fit" aria-label="Kelompokkan rekap">
	<?php foreach (Stock_recap_model::GROUPS as $key => $label): $on = $f['group'] === $key; ?>
		<a href="<?= site_url('stok/rekap').'?'.http_build_query(array('per' => $key) + $q) ?>" class="<?= $on ? UI_TAB_ACTIVE : UI_TAB ?> flex-1 justify-center sm:flex-none" <?= $on ? 'aria-current="page"' : '' ?> data-recap-group="<?= $key ?>"><?= $label ?></a>
	<?php endforeach; ?>
</nav>

<section class="<?= UI_CARD ?>">
	<form method="get" action="<?= site_url('stok/rekap') ?>" data-filter-form class="grid grid-cols-2 gap-2 border-b border-line-200 p-4 md:grid-cols-4">
		<input type="hidden" name="per" value="<?= $f['group'] ?>">
		<div class="col-span-2 md:col-span-1" data-filter-main>
			<label for="rk-bulan" class="sr-only"><?= $f['group'] === 'bulan' ? 'Sampai bulan' : 'Bulan' ?></label>
			<select id="rk-bulan" name="bulan" class="<?= UI_FILTER ?>" data-autosubmit>
				<?php foreach ($months_opt as $m): ?><option value="<?= $m ?>" <?= $m === $f['bulan'] ? 'selected' : '' ?>><?= ($f['group'] === 'bulan' ? 's.d. ' : '').tanggal_indo($m.'-01', 'bulan') ?></option><?php endforeach; ?>
			</select>
		</div>
		<?php if (count($cities) > 1): ?>
		<div>
			<label for="rk-kota" class="sr-only">Kota</label>
			<select id="rk-kota" name="kota" class="<?= UI_FILTER ?>" data-autosubmit>
				<option value="">Semua kota</option>
				<?php foreach ($cities as $id => $nama): ?><option value="<?= $id ?>" <?= $f['kota'] === (int) $id ? 'selected' : '' ?>><?= html_escape($nama) ?></option><?php endforeach; ?>
			</select>
		</div>
		<?php endif; ?>
		<div>
			<label for="rk-toko" class="sr-only">Toko</label>
			<select id="rk-toko" name="toko" class="<?= UI_FILTER ?>" data-autosubmit>
				<option value="">Semua toko</option>
				<?php foreach ($stores as $s): ?><option value="<?= $s['id'] ?>" <?= $f['toko'] === (int) $s['id'] ? 'selected' : '' ?>><?= html_escape($s['nama_toko'].($f['kota'] || count($cities) < 2 ? '' : ' — '.$s['nama_kota'])) ?></option><?php endforeach; ?>
			</select>
		</div>
		<div>
			<label for="rk-produk" class="sr-only">Produk</label>
			<select id="rk-produk" name="produk" class="<?= UI_FILTER ?>" data-autosubmit data-combobox data-placeholder="Cari produk…">
				<option value="">Semua produk</option>
				<?php foreach ($products as $p): ?><option value="<?= $p['id'] ?>" <?= $f['produk'] === (int) $p['id'] ? 'selected' : '' ?>><?= html_escape($p['kode_barang'].' · '.nama_ringkas($p['nama_produk'])) ?></option><?php endforeach; ?>
			</select>
		</div>
		<noscript><button type="submit" class="<?= UI_BTN_PRIMARY ?>">Terapkan</button></noscript>
	</form>

	<?php if ( ! $rows): ?>
		<?= empty_state('Belum ada data stok', 'Tidak ada Produk Jual tercatat di toko yang dipilih.', 'cube') ?>
	<?php else: ?>
	<div class="<?= UI_TABLE_WRAP ?>" tabindex="0" role="region" aria-label="Tabel rekap stok <?= strtolower($head) ?>">
		<table data-cards class="min-w-full divide-y divide-line-100 text-sm" data-recap-table>
			<thead class="bg-paper">
				<tr>
					<th scope="col" data-card="title" class="<?= UI_TH ?>"><?= $head ?></th>
					<th scope="col" class="<?= UI_TH ?> text-right">Stok awal</th>
					<th scope="col" class="<?= UI_TH ?> text-right">Masuk</th>
					<th scope="col" class="<?= UI_TH ?> text-right">Terjual</th>
					<th scope="col" class="<?= UI_TH ?> text-right">Opname</th>
					<th scope="col" class="<?= UI_TH ?> text-right">Stok akhir</th>
				</tr>
			</thead>
			<tbody class="divide-y divide-line-100">
				<?php foreach ($rows as $r): ?>
					<tr class="hover:bg-paper" data-recap-row="<?= html_escape($r['key']) ?>">
						<td class="<?= UI_TD ?>">
							<p class="font-medium text-ink-900"><?= html_escape($r['label']) ?></p>
							<?php if ($r['sub'] !== ''): ?><p class="text-xs text-ink-600"><?= html_escape($r['sub']) ?></p><?php endif; ?>
						</td>
						<td class="<?= UI_TD ?> text-right tabular text-ink-700"><?= $num($r['awal']) ?></td>
						<td class="<?= UI_TD ?> text-right tabular text-brand-mint-800"><?= $r['masuk'] ? '+'.$num($r['masuk']) : '0' ?></td>
						<td class="<?= UI_TD ?> text-right tabular text-ink-900"><?= $r['terjual'] ? '−'.$num($r['terjual']) : '0' ?></td>
						<td class="<?= UI_TD ?> text-right tabular <?= $r['opname'] ? 'text-brand-peach-800' : 'text-ink-600' ?>"><?= $signed($r['opname']) ?></td>
						<td class="<?= UI_TD ?> text-right font-semibold tabular <?= $r['akhir'] < 0 ? 'text-red-700' : 'text-ink-900' ?>"><?= $num($r['akhir']) ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
			<tfoot class="border-t-2 border-line-300 bg-paper font-semibold" data-recap-total>
				<tr>
					<th scope="row" class="<?= UI_TD ?> text-left text-ink-900">Total<?= $f['group'] === 'bulan' ? '' : ' ('.count($rows).' '.strtolower($head).')' ?></th>
					<td class="<?= UI_TD ?> text-right tabular" data-label="Stok awal"><?= $num($total['awal']) ?></td>
					<td class="<?= UI_TD ?> text-right tabular text-brand-mint-800" data-label="Masuk"><?= $total['masuk'] ? '+'.$num($total['masuk']) : '0' ?></td>
					<td class="<?= UI_TD ?> text-right tabular" data-label="Terjual"><?= $total['terjual'] ? '−'.$num($total['terjual']) : '0' ?></td>
					<td class="<?= UI_TD ?> text-right tabular" data-label="Opname"><?= $signed($total['opname']) ?></td>
					<td class="<?= UI_TD ?> text-right tabular" data-label="Stok akhir"><?= $num($total['akhir']) ?></td>
				</tr>
			</tfoot>
		</table>
	</div>
	<?php endif; ?>
	<p class="border-t border-line-200 px-5 py-3 text-xs text-ink-600">
		Stok akhir = stok awal + masuk (dari surat) − terjual ± penyesuaian (stok opname / Penyesuaian Admin). Dihitung dari riwayat pergerakan stok; rekap ini khusus Produk Jual.
		<?= $f['group'] === 'bulan' ? 'Per bulan: total stok awal = awal bulan pertama, stok akhir = akhir bulan terakhir.' : '' ?>
	</p>
</section>

<!-- Unduhan data stok lain — mengikuti filter kota, toko & produk di atas -->
<?php $scope = array_filter(array('kota' => $f['kota'] ?: '', 'toko' => $f['toko'] ?: '', 'produk' => $f['produk'] ?: ''), 'strlen'); ?>
<section class="<?= UI_CARD ?> mt-6 p-5" aria-labelledby="unduh-stok-title" data-stock-downloads>
	<h2 id="unduh-stok-title" class="text-base font-semibold text-ink-900">Unduh data stok lainnya</h2>
	<p class="mt-1 text-sm text-ink-600">Mengikuti filter kota, toko &amp; produk di atas. File Excel.</p>
	<div class="mt-4 grid grid-cols-1 gap-3 sm:grid-cols-2">
		<a href="<?= site_url('stok/stok_export').'?'.http_build_query($scope) ?>" class="flex items-start gap-3 rounded-lg border border-line-200 p-3 transition-colors hover:border-line-500 hover:bg-paper" data-export-stok>
			<span class="grid h-9 w-9 shrink-0 place-items-center rounded-lg bg-line-100 text-ink-600"><?= icon('download', 'h-4 w-4') ?></span>
			<span class="min-w-0"><span class="block text-sm font-medium text-ink-900">Stok saat ini</span><span class="block text-xs text-ink-600">Per toko &amp; produk: stok, batas minimum, status aman / menipis / habis</span></span>
		</a>
		<a href="<?= site_url('stok/riwayat_export').'?'.http_build_query(array('bulan' => $f['bulan']) + $scope) ?>" class="flex items-start gap-3 rounded-lg border border-line-200 p-3 transition-colors hover:border-line-500 hover:bg-paper" data-export-riwayat>
			<span class="grid h-9 w-9 shrink-0 place-items-center rounded-lg bg-line-100 text-ink-600"><?= icon('download', 'h-4 w-4') ?></span>
			<span class="min-w-0"><span class="block text-sm font-medium text-ink-900">Riwayat pergerakan · <?= tanggal_indo($f['bulan'].'-01', 'bulan') ?></span><span class="block text-xs text-ink-600">Setiap barang masuk, terjual &amp; stok opname: waktu, jumlah, rujukan, pencatat</span></span>
		</a>
	</div>
</section>
