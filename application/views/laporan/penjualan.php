<?php defined('BASEPATH') OR exit('No direct script access allowed');
/** Variabel: $periode, $kota, $toko, $daily, $daily_nilai, $kpi, $product_rows, $sample_rows, $per_ba, $cities, $stores, $can_export */
$actions = '';
if ($can_export)
{
	$actions = '<a href="'.site_url('laporan/export').'?'.http_build_query(array('periode' => $periode, 'kota' => $kota ?: NULL, 'toko' => $toko ?: NULL)).'" class="'.UI_BTN.'">'.icon('download', 'h-4 w-4').' Ekspor Excel</a>';
}

$max_day  = max(1, max($daily));
$axis_max = (int) max(10, ceil($max_day / 10) * 10);
$ticks    = range(0, $axis_max, $axis_max / 2);
$top_max  = $product_rows ? $product_rows[0]['qty'] : 1;
$conv     = $kpi['logbook'] ? round($kpi['beli'] / $kpi['logbook'] * 100) : 0;
?>

<?= page_header('Laporan Penjualan', 'Rekap nilai & unit produk yang dibeli customer serta sample yang terpakai, bersumber dari LogBook.', $actions) ?>

<!-- Filter -->
<form method="get" class="mb-6 flex flex-wrap items-center gap-2">
	<!-- Periode: tautan segmen (filter kota/toko ikut terbawa) — form filter tidak punya banyak tombol submit -->
	<input type="hidden" name="periode" value="<?= $periode ?>">
	<nav class="<?= UI_TABS ?>" aria-label="Periode">
		<?php foreach (array(7 => '7 hari', 14 => '14 hari', 30 => '30 hari', 90 => '90 hari') as $p => $label): ?>
			<a href="<?= site_url('laporan/penjualan').'?'.http_build_query(array_filter(array('periode' => $p, 'kota' => $kota ?: NULL, 'toko' => $toko ?: NULL))) ?>"
				class="<?= $periode === $p ? UI_TAB_ACTIVE : UI_TAB ?>" <?= $periode === $p ? 'aria-current="true"' : '' ?>><?= $label ?></a>
		<?php endforeach; ?>
	</nav>
	<?php if ( ! $wilayah || count($wilayah['kota_ids']) > 1): // wilayah satu kota: filter kota tidak perlu ?>
	<select name="kota" class="<?= UI_FILTER ?> !w-auto" data-autosubmit aria-label="Kota">
		<option value="">Semua kota</option>
		<?php foreach ($cities as $c): ?><option value="<?= $c['id'] ?>" <?= $kota === $c['id'] ? 'selected' : '' ?>><?= html_escape($c['nama_kota']) ?></option><?php endforeach; ?>
	</select>
	<?php endif; ?>
	<select name="toko" class="<?= UI_FILTER ?> !w-auto" data-autosubmit aria-label="Toko">
		<option value="">Semua toko</option>
		<?php foreach ($stores as $s): ?><option value="<?= $s['id'] ?>" <?= $toko === $s['id'] ? 'selected' : '' ?>><?= html_escape($s['nama_toko']) ?></option><?php endforeach; ?>
	</select>
	<span class="text-sm text-ink-600"><?= tanggal_indo(array_keys($daily)[0], 'short') ?> – <?= tanggal_indo($today, 'short') ?></span>
</form>

<!-- KPI -->
<section class="mb-6 grid grid-cols-2 gap-4 lg:grid-cols-3 xl:grid-cols-6">
	<div class="<?= UI_CARD ?> col-span-2 p-4 lg:col-span-1"><p class="text-sm text-ink-600">Nilai penjualan</p><p class="mt-1 whitespace-nowrap text-xl font-semibold text-ink-900 tabular sm:text-2xl xl:text-xl" title="<?= rupiah($kpi['penjualan']) ?>"><?= rupiah_singkat($kpi['penjualan']) ?></p><p class="text-xs text-ink-600"><?= $kpi['beli'] ? 'Rata-rata '.rupiah_singkat($kpi['penjualan'] / $kpi['beli']).' per transaksi' : 'Belum ada transaksi' ?></p></div>
	<div class="<?= UI_CARD ?> p-4"><p class="text-sm text-ink-600">Unit terjual</p><p class="mt-1 text-2xl font-semibold text-ink-900"><?= $kpi['terjual'] ?></p></div>
	<div class="<?= UI_CARD ?> p-4"><p class="text-sm text-ink-600">Sample terpakai</p><p class="mt-1 text-2xl font-semibold text-ink-900"><?= $kpi['sample'] ?> <span class="text-sm font-normal text-ink-500">sachet</span></p></div>
	<div class="<?= UI_CARD ?> p-4"><p class="text-sm text-ink-600">Tester dicobakan</p><p class="mt-1 text-2xl font-semibold text-ink-900"><?= $kpi['tester'] ?></p></div>
	<div class="<?= UI_CARD ?> p-4"><p class="text-sm text-ink-600">Customer unik</p><p class="mt-1 text-2xl font-semibold text-ink-900"><?= $kpi['customer'] ?></p></div>
	<div class="<?= UI_CARD ?> p-4"><p class="text-sm text-ink-600">Konversi beli</p><p class="mt-1 text-2xl font-semibold text-ink-900"><?= $conv ?>%</p><p class="text-xs text-ink-600"><?= $kpi['beli'] ?> dari <?= $kpi['logbook'] ?> LogBook</p></div>
</section>

<!-- Dua tumpukan kolom di desktop (kartu tidak diregangkan setinggi daftar produk yang panjang); HP/tablet: urutan lewat order-* -->
<div class="grid grid-cols-1 gap-6 lg:grid-cols-3 lg:items-start">
	<div class="contents lg:col-span-2 lg:flex lg:flex-col lg:gap-6">
		<!-- Grafik unit terjual per hari -->
		<section class="<?= UI_CARD ?> p-5 order-1">
			<h2 class="text-base font-semibold text-ink-900">Unit Terjual per Hari</h2>
			<p class="text-sm text-ink-600">Semua produk jual</p>
			<div class="mt-6 flex gap-2">
				<div class="relative h-52 w-7 shrink-0 text-right text-xs text-viz-muted tabular" aria-hidden="true">
					<?php foreach ($ticks as $t): ?><span class="absolute right-0 translate-y-1/2" style="bottom: <?= $t / $axis_max * 100 ?>%"><?= $t ?></span><?php endforeach; ?>
				</div>
				<div class="min-w-0 flex-1">
					<div class="relative h-52">
						<?php foreach ($ticks as $t): ?><div class="absolute inset-x-0 border-t <?= $t == 0 ? 'border-viz-axis' : 'border-viz-grid' ?>" style="bottom: <?= $t / $axis_max * 100 ?>%"></div><?php endforeach; ?>
						<div class="absolute inset-0 flex items-end">
							<?php $i = 0; foreach ($daily as $d => $v): $last = (++$i === count($daily)); ?>
								<div class="group relative flex h-full flex-1 items-end justify-center rounded-md hover:bg-line-100/70" tabindex="0">
									<div class="relative w-full max-w-[24px] rounded-t bg-viz-series" style="height: <?= $v / $axis_max * 100 ?>%">
										<?php if ($last): ?><span class="absolute -top-5 left-1/2 -translate-x-1/2 text-xs font-semibold text-ink-900 tabular group-hover:invisible"><?= $v ?></span><?php endif; ?>
										<div class="pointer-events-none absolute bottom-full left-1/2 z-10 mb-2 hidden w-40 -translate-x-1/2 rounded-lg border border-line-200 bg-white p-2 text-xs shadow-lg group-hover:block group-focus:block">
											<p class="font-medium text-ink-900"><?= tanggal_indo($d, 'day') ?>, <?= tanggal_indo($d, 'short') ?></p>
											<p class="mt-1 flex justify-between text-ink-600"><span>Terjual</span><span class="font-semibold text-ink-900 tabular"><?= $v ?></span></p>
											<p class="flex justify-between text-ink-600"><span>Nilai</span><span class="font-semibold text-ink-900 tabular"><?= rupiah_singkat($daily_nilai[$d]) ?></span></p>
										</div>
									</div>
								</div>
							<?php endforeach; ?>
						</div>
					</div>
					<div class="mt-2 flex text-xs text-viz-muted" aria-hidden="true">
						<?php $i = 0; foreach ($daily as $d => $v): $i++; ?>
							<div class="flex-1 text-center <?= $periode > 7 && $i % 2 === 0 ? 'invisible sm:visible' : '' ?>"><?= date('j', strtotime($d)) ?></div>
						<?php endforeach; ?>
					</div>
				</div>
			</div>
			<table class="sr-only">
				<caption>Unit terjual per hari</caption>
				<tr><th>Tanggal</th><th>Unit</th><th>Nilai</th></tr>
				<?php foreach ($daily as $d => $v): ?><tr><td><?= tanggal_indo($d) ?></td><td><?= $v ?></td><td><?= rupiah($daily_nilai[$d]) ?></td></tr><?php endforeach; ?>
			</table>
		</section>

		<!-- Per BA -->
		<section class="<?= UI_CARD ?> order-3">
			<div class="border-b border-line-200 px-5 py-4">
				<h2 class="text-base font-semibold text-ink-900">Performa per Beauty Advisor</h2>
			</div>
			<div class="<?= UI_TABLE_WRAP ?>">
				<table data-cards class="min-w-full divide-y divide-line-100 text-sm">
					<thead class="bg-paper">
						<tr>
							<th scope="col" data-card="title" class="<?= UI_TH ?>">Beauty Advisor</th>
							<th scope="col" data-card="more" class="<?= UI_TH ?> text-right">LogBook</th>
							<th scope="col" class="<?= UI_TH ?> text-right">Nilai penjualan</th>
							<th scope="col" class="<?= UI_TH ?> text-right">Unit terjual</th>
							<th scope="col" data-card="more" class="<?= UI_TH ?> text-right">Sample</th>
							<th scope="col" class="<?= UI_TH ?> text-right">Konversi</th>
						</tr>
					</thead>
					<tbody class="divide-y divide-line-100">
						<?php foreach ($per_ba as $b): ?>
							<tr class="hover:bg-paper">
								<td class="<?= UI_TD ?> whitespace-nowrap"><div class="flex items-center gap-2"><?= avatar($b['nama'], 'h-7 w-7 text-xs') ?><div><p class="font-medium text-ink-900"><?= html_escape($b['nama']) ?></p><p class="text-xs text-ink-600"><?= html_escape($b['kota']) ?></p></div></div></td>
								<td class="<?= UI_TD ?> text-right tabular text-ink-700"><?= $b['logbook'] ?></td>
								<td class="<?= UI_TD ?> whitespace-nowrap text-right font-medium tabular text-ink-900" title="<?= rupiah($b['penjualan']) ?>"><?= rupiah_singkat($b['penjualan']) ?></td>
								<td class="<?= UI_TD ?> text-right tabular text-ink-700"><?= $b['terjual'] ?></td>
								<td class="<?= UI_TD ?> text-right tabular text-ink-700"><?= $b['sample'] ?></td>
								<td class="<?= UI_TD ?> text-right tabular text-ink-700"><?= $b['logbook'] ? round($b['beli'] / $b['logbook'] * 100) : 0 ?>%</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
		</section>
	</div>
	<div class="contents lg:flex lg:flex-col lg:gap-6">
		<!-- Produk terlaris -->
		<section class="<?= UI_CARD ?> p-5 order-2">
			<h2 class="text-base font-semibold text-ink-900">Produk Terlaris</h2>
			<p class="text-sm text-ink-600">Unit terjual · nilai penjualan</p>
			<?php if ( ! $product_rows): ?>
				<p class="mt-6 text-sm text-ink-600">Belum ada penjualan.</p>
			<?php endif; ?>
			<ul class="mt-5 space-y-4">
				<?php foreach ($product_rows as $r): ?>
					<li>
						<div class="flex justify-between gap-2 text-sm"><span class="truncate text-ink-700"><span class="font-mono text-xs text-ink-600"><?= html_escape($r['kode']) ?></span> <?= html_escape($r['nama']) ?></span><span class="text-xs text-ink-600 tabular"><?= $kpi['terjual'] ? round($r['qty'] / $kpi['terjual'] * 100) : 0 ?>%</span></div>
						<div class="mt-1.5 flex items-center gap-2">
							<div class="h-2.5 rounded-r bg-viz-series" style="width: <?= $r['qty'] / $top_max * 60 ?>%"></div>
							<span class="text-xs font-semibold text-ink-900 tabular"><?= $r['qty'] ?></span>
							<span class="ml-auto text-xs text-ink-600 tabular"><?= rupiah_singkat($r['nilai']) ?></span>
						</div>
					</li>
				<?php endforeach; ?>
			</ul>
		</section>

		<!-- Sample terpakai -->
		<section class="<?= UI_CARD ?> order-4">
			<div class="border-b border-line-200 px-5 py-4">
				<h2 class="text-base font-semibold text-ink-900">Sample Terpakai</h2>
				<p class="text-sm text-ink-600">Jumlah sample yang dibagikan ke customer</p>
			</div>
			<ul class="divide-y divide-line-100">
				<?php foreach ($sample_rows as $s): ?>
					<li class="flex items-center justify-between gap-3 px-5 py-3 text-sm">
						<div class="min-w-0">
							<p class="truncate text-ink-700"><?= html_escape(str_replace('Sample ', '', $s['nama'])) ?></p>
							<p class="font-mono text-xs text-ink-600"><?= html_escape($s['kode']) ?></p>
						</div>
						<span class="shrink-0 font-semibold tabular text-ink-900"><?= $s['qty'] ?></span>
					</li>
				<?php endforeach; ?>
			</ul>
		</section>
	</div>
</div>

