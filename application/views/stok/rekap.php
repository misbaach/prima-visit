<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Rekap stok Produk Jual (Rekap_stok::index; revisi UI 25 Des 2026): tab garis bawah Per toko · Per produk · Per kota · Per bulan,
 * filter bulan/kota/toko/produk, tabel Stok awal + Masuk − Terjual ± Penyesuaian = Stok akhir. Per toko: toko yang stok awalnya
 * belum diisi tampil abu-abu & tidak ikut total. Ekspor Excel = menu (rekap ini · stok saat ini · riwayat pergerakan).
 * Variabel: $rows, $total, $months (bulan yang dihitung) — Stock_recap_model::recap; $f (bulan, group, kota, toko, produk),
 * $months_opt, $cities (kota_id => nama), $stores, $products, $unfilled (toko belum diisi), $can_adjust
 */
$q      = array_filter(array('per' => $f['group'], 'bulan' => $f['bulan'], 'kota' => $f['kota'] ?: '', 'toko' => $f['toko'] ?: '', 'produk' => $f['produk'] ?: ''), 'strlen');
$scope  = array_filter(array('kota' => $f['kota'] ?: '', 'toko' => $f['toko'] ?: '', 'produk' => $f['produk'] ?: ''), 'strlen');
$signed = function ($v) { return (int) $v > 0 ? '+'.angka($v) : ((int) $v < 0 ? '−'.angka(-$v) : '0'); };
$head   = array('toko' => 'Toko', 'produk' => 'Produk', 'kota' => 'Kota', 'bulan' => 'Bulan')[$f['group']];
$period = $f['group'] === 'bulan' ? tanggal_indo($months[0].'-01', 'bulan').' – '.tanggal_indo($f['bulan'].'-01', 'bulan') : tanggal_indo($f['bulan'].'-01', 'bulan');
$drill  = function ($r) use ($f) {   // nama toko → rincian per produk; kota → per toko
	if ($f['group'] === 'toko') return site_url('stok/rekap').'?'.http_build_query(array('per' => 'produk', 'bulan' => $f['bulan'], 'toko' => substr($r['key'], 1)));
	return $f['group'] === 'kota' ? site_url('stok/rekap').'?'.http_build_query(array('per' => 'toko', 'bulan' => $f['bulan'], 'kota' => substr($r['key'], 1))) : '';
};
$menu   = 'flex min-h-11 items-start gap-3 px-4 py-2.5 text-sm hover:bg-paper';
ob_start(); ?>
<div class="relative">
	<button type="button" class="<?= UI_BTN ?>" data-dropdown-toggle="#rekap-ekspor" aria-controls="rekap-ekspor"><?= icon('download', 'h-4 w-4') ?> Ekspor Excel <?= icon('chevron-down', 'h-4 w-4') ?></button>
	<div id="rekap-ekspor" class="absolute right-0 z-30 mt-2 hidden w-72 overflow-hidden rounded-lg border border-line-200 bg-white py-1 shadow-lg" data-dropdown>
		<a href="<?= site_url('stok/rekap_export').'?'.http_build_query($q) ?>" class="<?= $menu ?>" data-recap-export><span><b class="block font-medium text-ink-900">Rekap ini</b><span class="text-xs text-ink-600"><?= html_escape(Stock_recap_model::GROUPS[$f['group']]) ?> · <?= $period ?></span></span></a>
		<a href="<?= site_url('stok/stok_export').'?'.http_build_query($scope) ?>" class="<?= $menu ?>" data-export-stok><span><b class="block font-medium text-ink-900">Stok saat ini</b><span class="text-xs text-ink-600">Per toko &amp; produk: stok, batas minimum, status</span></span></a>
		<a href="<?= site_url('stok/riwayat_export').'?'.http_build_query(array('bulan' => $f['bulan']) + $scope) ?>" class="<?= $menu ?>" data-export-riwayat><span><b class="block font-medium text-ink-900">Riwayat pergerakan · <?= tanggal_indo($f['bulan'].'-01', 'bulan') ?></b><span class="text-xs text-ink-600">Barang masuk, terjual &amp; penyesuaian</span></span></a>
	</div>
</div>
<?php $actions = ob_get_clean(); ?>

<?= page_header('Rekap stok', 'Produk jual · '.$period, $actions) ?>

<nav class="scrollbar-thin mb-6 flex gap-6 overflow-x-auto border-b border-line-200 px-1 text-sm font-medium sm:gap-8" aria-label="Kelompokkan rekap">
	<?php foreach (Stock_recap_model::GROUPS as $key => $label): $on = $f['group'] === $key; ?>
		<a href="<?= site_url('stok/rekap').'?'.http_build_query(array('per' => $key) + $q) ?>" <?= $on ? 'aria-current="page"' : '' ?> data-recap-group="<?= $key ?>"
			class="-mb-px flex min-h-12 shrink-0 items-center whitespace-nowrap border-b-2 px-1 transition-colors <?= $on ? 'border-accent font-semibold text-accent-strong' : 'border-transparent text-ink-600 hover:border-line-300 hover:text-ink-900' ?>"><?= $label ?></a>
	<?php endforeach; ?>
</nav>

<form method="get" action="<?= site_url('stok/rekap') ?>" data-filter-form class="mb-4 grid grid-cols-2 gap-2 md:flex md:flex-wrap md:items-center">
	<input type="hidden" name="per" value="<?= $f['group'] ?>">
	<div class="col-span-2 md:col-span-1" data-filter-main>
		<label for="rk-bulan" class="sr-only"><?= $f['group'] === 'bulan' ? 'Sampai bulan' : 'Bulan' ?></label>
		<select id="rk-bulan" name="bulan" class="<?= UI_FILTER ?> md:!w-48" data-autosubmit>
			<?php foreach ($months_opt as $m): ?><option value="<?= $m ?>" <?= $m === $f['bulan'] ? 'selected' : '' ?>><?= ($f['group'] === 'bulan' ? 's.d. ' : '').tanggal_indo($m.'-01', 'bulan') ?></option><?php endforeach; ?>
		</select>
	</div>
	<?php if (count($cities) > 1): ?>
	<div>
		<label for="rk-kota" class="sr-only">Kota</label>
		<select id="rk-kota" name="kota" class="<?= UI_FILTER ?> md:!w-44" data-autosubmit>
			<option value="">Semua kota</option>
			<?php foreach ($cities as $id => $nama): ?><option value="<?= $id ?>" <?= $f['kota'] === (int) $id ? 'selected' : '' ?>><?= html_escape($nama) ?></option><?php endforeach; ?>
		</select>
	</div>
	<?php endif; ?>
	<div>
		<label for="rk-toko" class="sr-only">Toko</label>
		<select id="rk-toko" name="toko" class="<?= UI_FILTER ?> md:!w-52" data-autosubmit>
			<option value="">Semua toko</option>
			<?php foreach ($stores as $s): ?><option value="<?= $s['id'] ?>" <?= $f['toko'] === (int) $s['id'] ? 'selected' : '' ?>><?= html_escape($s['nama_toko'].($f['kota'] || count($cities) < 2 ? '' : ' — '.$s['nama_kota'])) ?></option><?php endforeach; ?>
		</select>
	</div>
	<div class="col-span-2 md:min-w-[16rem] md:flex-1">
		<label for="rk-produk" class="sr-only">Produk</label>
		<select id="rk-produk" name="produk" class="<?= UI_FILTER ?>" data-autosubmit data-combobox data-placeholder="Semua produk">
			<option value="">Semua produk</option>
			<?php foreach ($products as $p): ?><option value="<?= $p['id'] ?>" <?= $f['produk'] === (int) $p['id'] ? 'selected' : '' ?>><?= html_escape($p['kode_barang'].' · '.nama_ringkas($p['nama_produk'])) ?></option><?php endforeach; ?>
		</select>
	</div>
	<noscript><button type="submit" class="<?= UI_BTN_PRIMARY ?>">Terapkan</button></noscript>
</form>

<section class="<?= UI_CARD ?>">
	<?php if ( ! $rows && ! $unfilled): ?>
		<?= empty_state('Belum ada data stok', 'Tidak ada Produk Jual tercatat di toko yang dipilih.', 'cube') ?>
	<?php else: ?>
	<div class="<?= UI_TABLE_WRAP ?>" tabindex="0" role="region" aria-label="Tabel rekap stok <?= strtolower($head) ?>">
		<table data-cards class="min-w-full divide-y divide-line-100 text-sm" data-recap-table>
			<thead class="bg-paper">
				<tr>
					<th scope="col" data-card="title" class="<?= UI_TH ?>"><?= $head ?></th>
					<th scope="col" class="<?= UI_TH ?> text-right">Stok awal</th>
					<th scope="col" class="<?= UI_TH ?> text-right" data-card-label="Masuk"><span class="text-brand-mint-800" aria-hidden="true">+</span> Masuk</th>
					<th scope="col" class="<?= UI_TH ?> text-right" data-card-label="Terjual"><span class="text-accent" aria-hidden="true">−</span> Terjual</th>
					<th scope="col" class="<?= UI_TH ?> text-right" data-card-label="Penyesuaian"><span aria-hidden="true">±</span> Penyesuaian</th>
					<th scope="col" class="<?= UI_TH ?> text-right" data-card-label="Stok akhir"><span aria-hidden="true">=</span> Stok akhir</th>
				</tr>
			</thead>
			<tbody class="divide-y divide-line-100">
				<?php foreach ($rows as $r): $link = $drill($r); ?>
					<tr class="hover:bg-paper" data-recap-row="<?= html_escape($r['key']) ?>">
						<td class="<?= UI_TD ?> py-4">
							<?php if ($link): ?><a href="<?= $link ?>" class="font-semibold text-ink-900 hover:text-accent-strong hover:underline"><?= html_escape($r['label']) ?></a>
							<?php else: ?><p class="font-semibold text-ink-900"><?= html_escape($r['label']) ?></p><?php endif; ?>
							<?php if ($r['sub'] !== ''): ?><p class="text-ink-600"><?= html_escape($r['sub']) ?></p><?php endif; ?>
						</td>
						<td class="<?= UI_TD ?> text-right text-base tabular text-ink-800"><?= angka($r['awal']) ?></td>
						<td class="<?= UI_TD ?> text-right text-base tabular <?= $r['masuk'] ? 'text-brand-mint-800' : 'text-ink-600' ?>"><?= $r['masuk'] ? '+'.angka($r['masuk']) : '0' ?></td>
						<td class="<?= UI_TD ?> text-right text-base tabular <?= $r['terjual'] ? 'font-medium text-accent' : 'text-ink-600' ?>"><?= angka($r['terjual']) ?></td>
						<td class="<?= UI_TD ?> text-right text-base tabular <?= $r['opname'] ? 'text-brand-peach-800' : 'text-ink-600' ?>"><?= $signed($r['opname']) ?></td>
						<td class="<?= UI_TD ?> text-right text-base font-semibold tabular <?= $r['akhir'] < 0 ? 'text-red-700' : 'text-ink-900' ?>"><?= angka($r['akhir']) ?></td>
					</tr>
				<?php endforeach; ?>
				<?php foreach ($unfilled as $s): ?>
					<tr class="bg-paper" data-recap-unfilled="<?= (int) $s['id'] ?>">
						<td class="<?= UI_TD ?> py-4">
							<p class="font-semibold text-ink-600"><?= html_escape($s['nama_toko']) ?></p>
							<p class="text-ink-600"><?= html_escape($s['nama_kota']) ?></p>
						</td>
						<td colspan="5" class="<?= UI_TD ?> text-right text-ink-600" data-card-label="">
							Stok awal belum diisi, tidak ikut dijumlahkan<?php if ($can_adjust): ?> · <a href="<?= site_url('stok/penyesuaian').'?toko='.(int) $s['id'] ?>" class="<?= UI_LINK ?>">Isi stok awal</a><?php endif; ?>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
			<?php if ($rows): ?>
			<tfoot class="border-t-2 border-line-300 bg-paper font-semibold xl:sticky xl:bottom-0 xl:shadow-[0_-1px_0_theme(colors.line.300)]" data-recap-total>
				<tr>
					<th scope="row" class="<?= UI_TD ?> py-4 text-left text-ink-900">Total<?php if ($f['group'] !== 'bulan'): ?> <span class="font-normal text-ink-600 max-md:hidden">· <?= $unfilled ? count($rows).' dari '.(count($rows) + count($unfilled)) : count($rows) ?> <?= strtolower($head) ?></span><?php endif; ?></th>
					<td class="<?= UI_TD ?> text-right text-base tabular" data-label="Stok awal"><?= angka($total['awal']) ?></td>
					<td class="<?= UI_TD ?> text-right text-base tabular" data-label="Masuk"><?= $total['masuk'] ? '+'.angka($total['masuk']) : '0' ?></td>
					<td class="<?= UI_TD ?> text-right text-base tabular <?= $total['terjual'] ? 'text-accent' : '' ?>" data-label="Terjual"><?= angka($total['terjual']) ?></td>
					<td class="<?= UI_TD ?> text-right text-base tabular" data-label="Penyesuaian"><?= $signed($total['opname']) ?></td>
					<td class="<?= UI_TD ?> text-right text-base tabular" data-label="Stok akhir"><?= angka($total['akhir']) ?></td>
				</tr>
			</tfoot>
			<?php endif; ?>
		</table>
	</div>
	<?php endif; ?>
</section>
<p class="mt-4 text-sm text-ink-600">
	Dihitung dari riwayat pergerakan stok: stok akhir = stok awal + masuk (surat) − terjual ± penyesuaian (stok opname / hitung ulang).<?= in_array($f['group'], array('toko', 'kota'), TRUE) ? ' Klik nama '.strtolower($head).' untuk melihat rinciannya.' : '' ?>
	<?= $f['group'] === 'bulan' ? ' Per bulan: total stok awal = awal bulan pertama, stok akhir = akhir bulan terakhir.' : '' ?>
</p>
