<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Rekap selisih stok per bulan (Rekap_selisih::index). Variabel: $rows, $total (Stock_discrepancy_model::recap),
 * $f (bulan, per, kota), $months_opt (pilihan bulan), $cities (id => nama kota di wilayah pemakai)
 */
$q      = array_filter(array('per' => $f['per'], 'bulan' => $f['bulan'], 'kota' => $f['kota'] ?: ''), 'strlen');
$num    = function ($v) { return number_format((int) $v, 0, ',', '.'); };
$ba     = $f['per'] === 'ba';
$reason = array('hilang' => 'Hilang', 'rusak' => 'Rusak', 'kedaluwarsa' => 'Kedaluwarsa', 'salah_catat' => 'Salah catat');
$why    = function ($r) use ($reason, $num) {   // rincian alasan yang terisi saja, mis. "Rusak 3 · Hilang 1"
	$parts = array();
	foreach ($reason as $k => $label) if ((int) $r[$k]) $parts[] = $label.' '.$num($r[$k]);
	return implode(' · ', $parts);
};
$actions = '<a href="'.site_url('stok/rekap-selisih/ekspor').'?'.http_build_query($q).'" class="'.UI_BTN.'" data-recap-export>'.icon('download', 'h-4 w-4').' Ekspor Excel</a>';   // Kembali: dari breadcrumb
?>

<?= page_header('Rekap Selisih Stok', 'Barang kurang dari stok opname BA · '.tanggal_indo($f['bulan'].'-01', 'bulan').' — berapa kali, berapa banyak, berapa nilainya, dan hasil cek TL.', $actions) ?>

<nav class="<?= UI_TABS ?> mb-4 w-full sm:w-fit" aria-label="Kelompokkan rekap">
	<?php foreach (Stock_discrepancy_model::RECAP_GROUPS as $key => $label): $on = $f['per'] === $key; ?>
		<a href="<?= site_url('stok/rekap-selisih').'?'.http_build_query(array('per' => $key) + $q) ?>" class="<?= $on ? UI_TAB_ACTIVE : UI_TAB ?> flex-1 justify-center sm:flex-none"
			<?= $on ? 'aria-current="page"' : '' ?> data-recap-group="<?= $key ?>"><?= $label ?></a>
	<?php endforeach; ?>
</nav>

<div class="mb-4 grid grid-cols-2 gap-3 lg:grid-cols-4" data-recap-stats>
	<div class="<?= UI_CARD ?> p-4"><p class="text-sm text-ink-600">Kejadian</p><p class="mt-1 text-2xl font-semibold tabular text-ink-900" data-stat="kejadian"><?= $num($total['kejadian']) ?></p></div>
	<div class="<?= UI_CARD ?> p-4"><p class="text-sm text-ink-600">Barang kurang</p><p class="mt-1 text-2xl font-semibold tabular text-ink-900" data-stat="pcs"><?= $num($total['pcs']) ?> <span class="text-sm font-normal text-ink-600">pcs</span></p></div>
	<div class="<?= UI_CARD ?> p-4"><p class="text-sm text-ink-600">Nilai</p><p class="mt-1 text-2xl font-semibold tabular text-ink-900" data-stat="nilai"><?= rupiah($total['nilai']) ?></p></div>
	<div class="<?= UI_CARD ?> p-4 <?= $total['tidak_sesuai'] ? 'border-brand-pink-700/40 bg-brand-pink-50' : '' ?>">
		<p class="text-sm text-ink-600">Tidak sesuai saat dicek TL</p>
		<p class="mt-1 text-2xl font-semibold tabular <?= $total['tidak_sesuai'] ? 'text-brand-pink-800' : 'text-ink-900' ?>" data-stat="tidak_sesuai"><?= $num($total['tidak_sesuai']) ?></p>
		<?php if ($total['menunggu']): ?><p class="mt-0.5 text-xs text-ink-600"><?= $num($total['menunggu']) ?> masih menunggu dicek</p><?php endif; ?>
	</div>
</div>

<section class="<?= UI_CARD ?>">
	<form method="get" action="<?= site_url('stok/rekap-selisih') ?>" class="grid grid-cols-1 gap-2 border-b border-line-200 p-4 sm:grid-cols-2 lg:max-w-xl">
		<input type="hidden" name="per" value="<?= $f['per'] ?>">
		<div>
			<label for="rs-bulan" class="sr-only">Bulan</label>
			<select id="rs-bulan" name="bulan" class="<?= UI_FILTER ?>" data-autosubmit>
				<?php foreach ($months_opt as $m): ?><option value="<?= $m ?>" <?= $m === $f['bulan'] ? 'selected' : '' ?>><?= tanggal_indo($m.'-01', 'bulan') ?></option><?php endforeach; ?>
			</select>
		</div>
		<?php if (count($cities) > 1): ?>
		<div>
			<label for="rs-kota" class="sr-only">Kota</label>
			<select id="rs-kota" name="kota" class="<?= UI_FILTER ?>" data-autosubmit>
				<option value="">Semua kota</option>
				<?php foreach ($cities as $id => $nama): ?><option value="<?= $id ?>" <?= $f['kota'] === (int) $id ? 'selected' : '' ?>><?= html_escape($nama) ?></option><?php endforeach; ?>
			</select>
		</div>
		<?php endif; ?>
		<noscript><button type="submit" class="<?= UI_BTN_PRIMARY ?>">Terapkan</button></noscript>
	</form>

	<?php if ( ! $rows): ?>
		<?= empty_state('Tidak ada barang kurang', 'Belum ada stok opname yang mencatat barang kurang di bulan ini.', 'check-circle') ?>
	<?php else: ?>
	<div class="<?= UI_TABLE_WRAP ?>" tabindex="0" role="region" aria-label="Tabel rekap selisih stok <?= $ba ? 'per BA' : 'per toko' ?>">
		<table data-cards class="min-w-full text-sm">
			<thead class="bg-paper">
				<tr class="border-b border-line-200">
					<th scope="col" data-card="title" class="<?= UI_TH ?>"><?= $ba ? 'BA' : 'Toko' ?></th>
					<th scope="col" class="<?= UI_TH ?> text-right">Kejadian</th>
					<th scope="col" class="<?= UI_TH ?> text-right">Kurang</th>
					<th scope="col" class="<?= UI_TH ?> text-right">Nilai</th>
					<th scope="col" class="<?= UI_TH ?>">Alasan (pcs)</th>
					<th scope="col" class="<?= UI_TH ?>">Hasil cek TL</th>
				</tr>
			</thead>
			<tbody class="divide-y divide-line-100">
				<?php foreach ($rows as $r): ?>
					<tr data-recap-row="<?= (int) $r['id'] ?>" class="<?= (int) $r['tidak_sesuai'] ? 'bg-brand-pink-50/60' : '' ?>">
						<td class="<?= UI_TD ?> min-w-[12rem]"><p class="font-medium text-ink-900"><?= html_escape($r['label']) ?></p><p class="text-xs text-ink-600"><?= html_escape($r['sub']) ?></p></td>
						<td class="<?= UI_TD ?> text-right tabular"><?= $num($r['kejadian']) ?>×</td>
						<td class="<?= UI_TD ?> whitespace-nowrap text-right font-semibold tabular text-ink-900"><?= $num($r['pcs']) ?> pcs</td>
						<td class="<?= UI_TD ?> whitespace-nowrap text-right tabular"><?= rupiah($r['nilai']) ?><?= (int) $r['tanpa_harga'] ? '<span class="block text-xs text-brand-peach-800">'.$num($r['tanpa_harga']).' tanpa harga</span>' : '' ?></td>
						<td class="<?= UI_TD ?> text-ink-700"><?= $why($r) ?></td>
						<td class="<?= UI_TD ?>">
							<div class="flex flex-wrap gap-1">
								<?php if ((int) $r['tidak_sesuai']): ?><?= status_badge('Tidak sesuai') ?><span class="self-center text-xs font-semibold tabular text-brand-pink-800"><?= $num($r['tidak_sesuai']) ?></span><?php endif; ?>
								<?php if ((int) $r['sesuai']): ?><?= status_badge('Sesuai') ?><span class="self-center text-xs tabular text-ink-700"><?= $num($r['sesuai']) ?></span><?php endif; ?>
								<?php if ((int) $r['menunggu']): ?><?= status_badge('Menunggu') ?><span class="self-center text-xs tabular text-ink-700"><?= $num($r['menunggu']) ?></span><?php endif; ?>
							</div>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
			<tfoot class="hidden border-t-2 border-line-300 bg-paper font-semibold md:table-footer-group">   <!-- HP: total ada di kartu ringkasan -->
				<tr data-recap-total>
					<th scope="row" class="<?= UI_TD ?> text-left">Total</th>
					<td class="<?= UI_TD ?> text-right tabular"><?= $num($total['kejadian']) ?>×</td>
					<td class="<?= UI_TD ?> text-right tabular"><?= $num($total['pcs']) ?> pcs</td>
					<td class="<?= UI_TD ?> text-right tabular"><?= rupiah($total['nilai']) ?></td>
					<td class="<?= UI_TD ?> font-normal text-ink-700"><?= $why($total) ?></td>
					<td class="<?= UI_TD ?> font-normal text-ink-700"><?= $num($total['sesuai']) ?> sesuai · <?= $num($total['tidak_sesuai']) ?> tidak sesuai · <?= $num($total['menunggu']) ?> menunggu</td>
				</tr>
			</tfoot>
		</table>
	</div>
	<?php endif; ?>
</section>
