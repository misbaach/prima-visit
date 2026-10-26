<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Detail performa satu BA dalam satu bulan.
 * Variabel: $ba, $periode, $from, $to, $m (metrik + target + issues), $time, $daily, $stores, $top_sold, $top_sample, $visits
 */
$ym  = substr($periode, 0, 7);
$num = function ($v, $dec = 0) { return number_format((float) $v, $dec, ',', '.'); };
$nav = function ($offset) use ($periode, $ba) {
	return site_url('performa/ba/'.$ba['id']).'?periode='.date('Y-m', strtotime($periode.' '.$offset.' month'));
};
$tgt = $m['target'];

/** Kartu KPI dengan target (bila ada) */
$kpi = function ($label, $value, $sub, $metric = NULL, $warn = FALSE) use ($m, $tgt, $time, $num) {
	$p  = $metric ? $m['pct'][$metric] : NULL;
	$tv = ($metric && $tgt) ? $tgt[$metric] : NULL;
	$html = '<div class="'.UI_CARD.' p-4">'
		.'<p class="text-sm text-ink-600">'.$label.'</p>'
		.'<p class="mt-1 text-2xl font-semibold '.($warn ? 'text-brand-peach-800' : 'text-ink-900').'">'.$value.'</p>'
		.'<p class="mt-0.5 text-xs text-ink-600">'.$sub.'</p>';
	if ($p !== NULL)
	{
		$html .= '<div class="mt-2 flex items-center justify-between text-xs"><span class="text-ink-600">Target '.format_kpi($metric, $tv).'</span>'
			.'<span class="tabular '.($p >= 100 ? 'font-semibold text-brand-mint-800' : 'text-ink-700').'">'.$p.'%</span></div>'
			.'<div class="relative mt-1 h-1.5 rounded-full bg-line-100"><div class="h-1.5 rounded-full '.($p >= 100 ? 'bg-brand-mint-600' : 'bg-viz-series').'" style="width: '.min(100, $p).'%"></div>'
			.($time['current'] && $metric !== 'konversi' ? '<span class="absolute -top-0.5 h-2.5 w-px bg-ink-600" style="left: '.$time['pct'].'%"></span>' : '').'</div>';
	}
	return $html.'</div>';
};

// Grafik harian
$max_day  = max(1, max(array_column($daily, 'logbook')));
$axis_max = (int) max(5, ceil($max_day / 5) * 5);
$ticks    = array(0, $axis_max / 2, $axis_max);

$actions = '<a href="'.site_url('logbook').'?'.http_build_query(array('ba' => $ba['id'], 'dari' => $from, 'sampai' => min($to, date('Y-m-d')))).'" class="'.UI_BTN.'">'.icon('book', 'h-4 w-4').' LogBook</a>'
	.'<a href="'.site_url('riwayat/kunjungan').'?'.http_build_query(array('ba' => $ba['id'], 'dari' => $from, 'sampai' => min($to, date('Y-m-d')))).'" class="'.UI_BTN.'">'.icon('clock', 'h-4 w-4').' Kunjungan</a>';
?>

<!-- Profil & periode -->
<div class="mb-6 flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
	<div class="flex items-center gap-4">
		<?= avatar($ba['nama_lengkap'], 'h-14 w-14 text-lg bg-brand-pink-100 text-accent-strong') ?>
		<div class="min-w-0">
			<h1 class="text-2xl font-semibold tracking-tight text-ink-900"><?= html_escape($ba['nama_lengkap']) ?></h1>
			<p class="text-sm text-ink-600"><?= html_escape($ba['kota'] ?: '-') ?> · <?= html_escape($ba['email']) ?><?= $ba['no_hp'] ? ' · '.$ba['no_hp'] : '' ?><?= $ba['status_aktif'] ? '' : ' · <span class="text-red-600">Nonaktif</span>' ?></p>
		</div>
	</div>
	<div class="flex flex-wrap gap-2"><?= $actions ?></div>
</div>

<div class="mb-6 flex flex-wrap items-center gap-2">
	<a href="<?= $nav('-1') ?>" class="<?= UI_ICON_BTN ?> border border-line-200 bg-white" aria-label="Bulan sebelumnya"><?= icon('chevron-left', 'h-4 w-4') ?></a>
	<span class="min-w-[9rem] text-center text-base font-semibold text-ink-900"><?= tanggal_indo($periode, 'bulan') ?></span>
	<?php if ($ym < date('Y-m')): ?><a href="<?= $nav('+1') ?>" class="<?= UI_ICON_BTN ?> border border-line-200 bg-white" aria-label="Bulan berikutnya"><?= icon('chevron-right', 'h-4 w-4') ?></a><?php endif; ?>
	<?php if ($time['current']): ?><span class="text-sm text-ink-600">· hari ke-<?= $time['elapsed'] ?> dari <?= $time['days'] ?> (<?= $time['pct'] ?>%)</span><?php endif; ?>
	<?php if ( ! $tgt): ?><span class="rounded-full bg-line-100 px-2 py-0.5 text-xs text-ink-600">Belum ada target bulan ini</span><?php endif; ?>
</div>

<?php if ($m['issues']): ?>
	<div class="mb-6 rounded-lg border border-brand-peach-200 bg-brand-peach-50/60 p-4">
		<p class="flex items-center gap-2 text-sm font-semibold text-brand-peach-900"><?= icon('warning', 'h-4 w-4 text-brand-peach-700') ?> Perlu perhatian</p>
		<ul class="mt-1.5 space-y-0.5 text-sm text-brand-peach-800">
			<?php foreach ($m['issues'] as $is): ?><li>• <?= html_escape($is) ?></li><?php endforeach; ?>
		</ul>
	</div>
<?php endif; ?>

<!-- KPI -->
<section class="mb-6 grid grid-cols-2 gap-4 lg:grid-cols-4">
	<?= $kpi('Kehadiran', $m['kehadiran'] === NULL ? '—' : $m['kehadiran'].'%', $m['hadir'].' hadir dari '.$m['jadwal'].' jadwal', 'kunjungan', $m['kehadiran'] !== NULL && $m['kehadiran'] < 90) ?>
	<?= $kpi('Data konsumen', $num($m['konsumen']), $num($m['konsumen_baru']).' baru · '.$num($m['konsumen_loyal']).' loyal (beli lagi)', 'konsumen') ?>
	<?= $kpi('Customer dilayani', $num($m['logbook']), $num($m['per_kunjungan'], 1).' per kunjungan', 'logbook') ?>
	<?= $kpi('Nilai penjualan', rupiah_singkat($m['penjualan']), rupiah($m['penjualan']), 'penjualan') ?>
	<?= $kpi('Unit terjual', $num($m['terjual']), $num($m['beli']).' customer membeli', 'terjual') ?>
	<?= $kpi('Konversi beli', $num($m['konversi'], 1).'%', $num($m['beli']).' dari '.$num($m['logbook']).' customer membeli', 'konversi') ?>
	<?= $kpi('Sample dibagikan', $num($m['sample']), $num($m['tester']).' tester dicobakan') ?>
	<?= $kpi('Kedisiplinan', 'Check-in '.$m['avg_in_label'], 'Lupa check-out '.$m['lupa_out'].'× · durasi rata-rata '.($m['avg_durasi'] ? floor($m['avg_durasi'] / 60).'j '.($m['avg_durasi'] % 60).'m' : '—'), NULL, $m['lupa_out'] >= 2) ?>
	<?= $kpi('Pencapaian target', $m['target_score'] === NULL ? '—' : $m['target_score'].'%', $m['target_score'] === NULL ? 'Belum ada target' : 'Rata-rata KPI yang punya target') ?>
</section>

<div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
	<!-- Grafik harian -->
	<section class="<?= UI_CARD ?> p-5 lg:col-span-2">
		<h2 class="text-base font-semibold text-ink-900">Customer Dilayani per Hari</h2>
		<p class="text-sm text-ink-600">Entri LogBook harian · <?= tanggal_indo($periode, 'bulan') ?></p>
		<div class="mt-6 flex gap-2">
			<div class="relative h-44 w-6 shrink-0 text-right text-xs text-viz-muted tabular" aria-hidden="true">
				<?php foreach ($ticks as $t): ?><span class="absolute right-0 translate-y-1/2" style="bottom: <?= $t / $axis_max * 100 ?>%"><?= $t ?></span><?php endforeach; ?>
			</div>
			<div class="min-w-0 flex-1">
				<div class="relative h-44">
					<?php foreach ($ticks as $t): ?><div class="absolute inset-x-0 border-t <?= $t == 0 ? 'border-viz-axis' : 'border-viz-grid' ?>" style="bottom: <?= $t / $axis_max * 100 ?>%"></div><?php endforeach; ?>
					<div class="absolute inset-0 flex items-end">
						<?php foreach ($daily as $d): ?>
							<div class="group relative flex h-full flex-1 items-end justify-center rounded px-px hover:bg-line-100/70" tabindex="0">
								<div class="relative w-full max-w-[14px] rounded-t bg-viz-series" style="height: <?= $d['logbook'] / $axis_max * 100 ?>%">
									<div class="pointer-events-none absolute bottom-full left-1/2 z-10 mb-2 hidden w-36 -translate-x-1/2 rounded-lg border border-line-200 bg-white p-2 text-xs shadow-lg group-hover:block group-focus:block">
										<p class="font-medium text-ink-900"><?= tanggal_indo($d['date'], 'day') ?>, <?= tanggal_indo($d['date'], 'short') ?></p>
										<?php if ($d['hadir']): ?>
											<p class="mt-1 flex justify-between text-ink-600"><span>Customer</span><span class="font-semibold text-ink-900 tabular"><?= $d['logbook'] ?></span></p>
											<p class="flex justify-between text-ink-600"><span>Terjual</span><span class="tabular"><?= $d['terjual'] ?> unit</span></p>
											<p class="flex justify-between text-ink-600"><span>Nilai</span><span class="tabular"><?= rupiah_singkat($d['penjualan']) ?></span></p>
										<?php else: ?>
											<p class="mt-1 text-ink-600">Tidak ada kunjungan</p>
										<?php endif; ?>
									</div>
								</div>
							</div>
						<?php endforeach; ?>
					</div>
				</div>
				<div class="mt-2 flex text-xs text-viz-muted" aria-hidden="true">
					<?php foreach ($daily as $i => $d): ?>
						<div class="relative flex-1 text-center"><?php if ($i % 7 === 0): ?><span class="absolute left-0 whitespace-nowrap"><?= tanggal_indo($d['date'], 'short') ?></span>&nbsp;<?php endif; ?></div>
					<?php endforeach; ?>
				</div>
			</div>
		</div>
		<table class="sr-only">
			<caption>Customer dilayani per hari</caption>
			<tr><th>Tanggal</th><th>Customer</th><th>Terjual</th></tr>
			<?php foreach ($daily as $d): ?><tr><td><?= $d['date'] ?></td><td><?= $d['logbook'] ?></td><td><?= $d['terjual'] ?></td></tr><?php endforeach; ?>
		</table>
	</section>

	<!-- Produk -->
	<section class="<?= UI_CARD ?> p-5">
		<h2 class="text-base font-semibold text-ink-900">Produk Terlaris</h2>
		<?php if ( ! $top_sold): ?><p class="mt-3 text-sm text-ink-600">Belum ada penjualan.</p><?php endif; ?>
		<ul class="mt-4 space-y-3">
			<?php $mx = $top_sold ? max(1, (int) $top_sold[0]['qty']) : 1; foreach ($top_sold as $p): ?>
				<li>
					<p class="truncate text-sm text-ink-700"><?= html_escape($p['nama_produk']) ?></p>
					<div class="mt-1 flex items-center gap-2"><div class="h-2 rounded-r bg-viz-series" style="width: <?= $p['qty'] / $mx * 80 ?>%"></div><span class="text-xs font-semibold tabular text-ink-900"><?= $p['qty'] ?></span></div>
				</li>
			<?php endforeach; ?>
		</ul>
		<h3 class="mt-6 text-sm font-semibold text-ink-900">Sample terpakai</h3>
		<ul class="mt-2 divide-y divide-line-100 text-sm">
			<?php foreach ($top_sample as $p): ?>
				<li class="flex justify-between gap-2 py-1.5"><span class="truncate text-ink-600"><?= html_escape(str_replace('Sample ', '', $p['nama_produk'])) ?></span><span class="tabular text-ink-900"><?= $p['qty'] ?></span></li>
			<?php endforeach; ?>
			<?php if ( ! $top_sample): ?><li class="py-1.5 text-ink-600">Belum ada.</li><?php endif; ?>
		</ul>
	</section>

	<!-- Per toko -->
	<section class="<?= UI_CARD ?> lg:col-span-2">
		<div class="border-b border-line-200 px-5 py-4">
			<h2 class="text-base font-semibold text-ink-900">Performa per Toko</h2>
		</div>
		<?php if ( ! $stores): ?>
			<p class="px-5 py-6 text-sm text-ink-600">Belum ada kunjungan di periode ini.</p>
		<?php else: ?>
		<div class="<?= UI_TABLE_WRAP ?>">
			<table data-cards class="min-w-full divide-y divide-line-100 text-sm">
				<thead class="bg-paper"><tr>
					<th scope="col" data-card="title" class="<?= UI_TH ?>">Toko</th>
					<th scope="col" class="<?= UI_TH ?> text-right">Kunjungan</th>
					<th scope="col" class="<?= UI_TH ?> text-right">Customer</th>
					<th scope="col" class="<?= UI_TH ?> text-right">Per kunjungan</th>
					<th scope="col" class="<?= UI_TH ?> text-right">Unit terjual</th>
					<th scope="col" class="<?= UI_TH ?> text-right">Nilai penjualan</th>
					<th scope="col" class="<?= UI_TH ?> text-right">Konversi</th>
				</tr></thead>
				<tbody class="divide-y divide-line-100">
					<?php foreach ($stores as $s): ?>
						<tr>
							<td class="<?= UI_TD ?> font-medium text-ink-900"><?= html_escape($s['nama_toko']) ?></td>
							<td class="<?= UI_TD ?> text-right tabular text-ink-700"><?= $s['kunjungan'] ?></td>
							<td class="<?= UI_TD ?> text-right tabular text-ink-900"><?= $s['logbook'] ?></td>
							<td class="<?= UI_TD ?> text-right tabular text-ink-700"><?= $s['kunjungan'] ? $num($s['logbook'] / $s['kunjungan'], 1) : '—' ?></td>
							<td class="<?= UI_TD ?> text-right tabular text-ink-900"><?= $s['terjual'] ?></td>
							<td class="<?= UI_TD ?> whitespace-nowrap text-right tabular text-ink-900"><?= rupiah_singkat($s['penjualan']) ?></td>
							<td class="<?= UI_TD ?> text-right tabular text-ink-700"><?= $s['logbook'] ? $num($s['beli'] / $s['logbook'] * 100, 1).'%' : '—' ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<?php endif; ?>
	</section>

	<!-- Riwayat kunjungan -->
	<section class="<?= UI_CARD ?> lg:col-span-3">
		<div class="border-b border-line-200 px-5 py-4">
			<h2 class="text-base font-semibold text-ink-900">Kunjungan <?= tanggal_indo($periode, 'bulan') ?></h2>
		</div>
		<?php if ( ! $visits): ?>
			<p class="px-5 py-6 text-sm text-ink-600">Belum ada kunjungan.</p>
		<?php else: ?>
		<div class="<?= UI_TABLE_WRAP ?>" tabindex="0" role="region" aria-label="Kunjungan bulan ini">
			<table data-cards class="min-w-full divide-y divide-line-100 text-sm">
				<thead class="bg-paper"><tr>
					<th scope="col" data-card="title" class="<?= UI_TH ?>">Tanggal</th>
					<th scope="col" class="<?= UI_TH ?>">Toko</th>
					<th scope="col" class="<?= UI_TH ?>">Check-in</th>
					<th scope="col" class="<?= UI_TH ?>">Check-out</th>
					<th scope="col" class="<?= UI_TH ?>">Absen eksternal</th>
					<th scope="col" class="<?= UI_TH ?>">Durasi</th>
					<th scope="col" class="<?= UI_TH ?> text-right">Customer</th>
					<th scope="col" class="<?= UI_TH ?>">Status</th>
				</tr></thead>
				<tbody class="divide-y divide-line-100">
					<?php foreach ($visits as $v): ?>
						<tr class="hover:bg-paper">
							<td class="<?= UI_TD ?> whitespace-nowrap font-medium text-ink-900"><?= tanggal_indo($v['tanggal'], 'day') ?>, <?= tanggal_indo($v['tanggal'], 'short') ?></td>
							<td class="<?= UI_TD ?> whitespace-nowrap text-ink-700"><?= html_escape($v['toko']) ?></td>
							<td class="<?= UI_TD ?> tabular text-ink-600"><?= $v['waktu_check_in'] ?: '—' ?></td>
							<td class="<?= UI_TD ?> tabular text-ink-600"><?= $v['status'] === 'Ditutup Otomatis' ? '<span class="text-brand-peach-800">auto</span>' : ($v['waktu_check_out'] ?: '—') ?></td>
							<td class="<?= UI_TD ?> tabular text-ink-600"><?= $v['jam_absen_eksternal'] ?: '—' ?></td>
							<td class="<?= UI_TD ?> whitespace-nowrap tabular text-ink-600"><?= $v['durasi'] ?: '—' ?></td>
							<td class="<?= UI_TD ?> text-right tabular font-medium text-ink-900"><?= $v['logbook_count'] ?></td>
							<td class="<?= UI_TD ?> whitespace-nowrap"><?= status_badge($v['status']) ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<?php endif; ?>
	</section>
</div>
