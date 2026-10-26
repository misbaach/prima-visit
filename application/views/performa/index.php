<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Ringkasan performa semua BA dalam satu bulan.
 * Variabel: $periode, $kota, $rows (ba_id => metrik), $team, $time, $cities, $can_export
 */
$ym   = substr($periode, 0, 7);
$link = function ($params) use ($ym, $kota) {
	return site_url('performa').'?'.http_build_query(array_merge(array('periode' => $ym, 'kota' => $kota ?: NULL), $params));
};
$num  = function ($v, $dec = 0) { return number_format((float) $v, $dec, ',', '.'); };
$pct_badge = function ($p) {
	if ($p === NULL) return '<span class="text-xs text-ink-500">—</span>';
	$cls = $p >= 100 ? 'text-brand-mint-800 font-semibold' : 'text-ink-600';
	return '<span class="text-xs tabular '.$cls.'">'.$p.'%</span>';
};
$attention = array_filter($rows, function ($r) { return $r['issues']; });

$actions = $can_export
	? '<a href="'.site_url('performa/export').'?'.http_build_query(array('periode' => $ym, 'kota' => $kota ?: NULL)).'" class="'.UI_BTN.'">'.icon('download', 'h-4 w-4').' Ekspor Excel</a>'
	: '';
?>

<?= page_header('Performa BA', 'Pantau kehadiran, produktivitas, kualitas LogBook, dan pencapaian target setiap Beauty Advisor.', $actions) ?>

<!-- Periode & filter -->
<div class="mb-6 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
	<form method="get" action="<?= site_url('performa') ?>" class="flex items-center gap-1">
		<?php if ($kota): ?><input type="hidden" name="kota" value="<?= $kota ?>"><?php endif; ?>
		<a href="<?= $link(array('periode' => date('Y-m', strtotime($periode.' -1 month')))) ?>" class="<?= UI_ICON_BTN ?> border border-line-200 bg-white" aria-label="Bulan sebelumnya"><?= icon('chevron-left', 'h-4 w-4') ?></a>
		<label for="periode" class="sr-only">Periode</label>
		<input id="periode" type="month" name="periode" value="<?= $ym ?>" max="<?= date('Y-m') ?>" class="<?= UI_FILTER ?> !w-44" data-autosubmit>
		<?php if ($ym < date('Y-m')): ?>
			<a href="<?= $link(array('periode' => date('Y-m', strtotime($periode.' +1 month')))) ?>" class="<?= UI_ICON_BTN ?> border border-line-200 bg-white" aria-label="Bulan berikutnya"><?= icon('chevron-right', 'h-4 w-4') ?></a>
		<?php endif; ?>
		<span class="ml-2 text-sm text-ink-600"><?= $time['current'] ? 'Hari ke-'.$time['elapsed'].' dari '.$time['days'].' ('.$time['pct'].'%)' : tanggal_indo($periode, 'bulan') ?></span>
	</form>
	<div class="flex gap-2">
		<form method="get" action="<?= site_url('performa') ?>">
			<input type="hidden" name="periode" value="<?= $ym ?>">
			<?php if ( ! $wilayah): // TL: data sudah dibatasi wilayahnya ?>
			<select name="kota" class="<?= UI_FILTER ?> sm:!w-44" data-autosubmit aria-label="Filter kota">
				<option value="">Semua kota</option>
				<?php foreach ($cities as $c): ?><option value="<?= $c['id'] ?>" <?= $kota === $c['id'] ? 'selected' : '' ?>><?= html_escape($c['nama_kota']) ?></option><?php endforeach; ?>
			</select>
			<?php endif; ?>
		</form>
		<div class="relative">
			<span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-ink-500"><?= icon('search', 'h-4 w-4') ?></span>
			<input type="search" placeholder="Cari BA…" class="<?= UI_FILTER ?> pl-9 sm:!w-48" data-table-search="#perf-table" aria-label="Cari BA">
		</div>
	</div>
</div>

<!-- Ringkasan tim -->
<section class="mb-6 grid grid-cols-2 gap-4 lg:grid-cols-5">
	<div class="<?= UI_CARD ?> p-4">
		<p class="text-sm text-ink-600">Kehadiran tim</p>
		<p class="mt-1 text-2xl font-semibold text-ink-900"><?= $team['kehadiran'] === NULL ? '—' : $team['kehadiran'].'%' ?></p>
		<p class="mt-1 text-xs text-ink-600"><?= $num($team['hadir']) ?> hadir dari <?= $num($team['jadwal']) ?> jadwal</p>
	</div>
	<div class="<?= UI_CARD ?> p-4">
		<p class="text-sm text-ink-600">Customer dilayani</p>
		<p class="mt-1 text-2xl font-semibold text-ink-900"><?= $num($team['logbook']) ?></p>
		<p class="mt-1 text-xs text-ink-600"><?= $team['ba'] ?> BA aktif</p>
	</div>
	<div class="<?= UI_CARD ?> p-4">
		<p class="text-sm text-ink-600">Nilai penjualan</p>
		<p class="mt-1 text-2xl font-semibold text-ink-900"><?= rupiah_singkat($team['penjualan']) ?></p>
		<p class="mt-1 text-xs text-ink-600"><?= $num($team['terjual']) ?> unit · konversi <?= $num($team['konversi'], 1) ?>%</p>
	</div>
	<div class="<?= UI_CARD ?> p-4">
		<p class="text-sm text-ink-600">Data konsumen</p>
		<p class="mt-1 text-2xl font-semibold text-ink-900"><?= $num($team['konsumen']) ?></p>
		<p class="mt-1 text-xs text-ink-600"><?= $num($team['konsumen_baru']) ?> baru · <?= $num($team['konsumen_loyal']) ?> loyal (beli lagi)</p>
	</div>
	<div class="<?= UI_CARD ?> col-span-2 p-4 lg:col-span-1">
		<p class="text-sm text-ink-600">Target tercapai</p>
		<p class="mt-1 text-2xl font-semibold text-ink-900"><?= $team['tercapai'] ?> <span class="text-sm font-normal text-ink-500">/ <?= $team['bertarget'] ?> BA</span></p>
		<p class="mt-1 text-xs text-ink-600"><?= $team['ba'] - $team['bertarget'] ?> BA belum punya target</p>
	</div>
</section>

<?php if ($attention): ?>
<!-- Perlu perhatian -->
<section class="mb-6 rounded-lg border border-brand-peach-200 bg-brand-peach-50/60 p-5">
	<h2 class="flex items-center gap-2 text-base font-semibold text-brand-peach-900"><?= icon('warning', 'h-5 w-5 text-brand-peach-700') ?> Perlu perhatian (<?= count($attention) ?> BA)</h2>
	<ul class="mt-3 grid grid-cols-1 gap-2 md:grid-cols-2">
		<?php foreach ($attention as $id => $r): ?>
			<li>
				<a href="<?= site_url('performa/ba/'.$id).'?periode='.$ym ?>" class="flex gap-3 rounded-lg bg-white/80 p-3 text-sm ring-1 ring-brand-peach-200 hover:bg-white">
					<?= avatar($r['ba']['nama_lengkap']) ?>
					<span class="min-w-0">
						<span class="block font-medium text-ink-900"><?= html_escape($r['ba']['nama_lengkap']) ?> <span class="font-normal text-ink-500">· <?= html_escape($r['ba']['kota']) ?></span></span>
						<?php foreach ($r['issues'] as $is): ?><span class="block text-xs text-brand-peach-800">• <?= html_escape($is) ?></span><?php endforeach; ?>
					</span>
				</a>
			</li>
		<?php endforeach; ?>
	</ul>
</section>
<?php endif; ?>

<!-- Tabel performa -->
<section class="<?= UI_CARD ?>">
	<div class="flex flex-wrap items-center justify-between gap-2 border-b border-line-200 px-5 py-4">
		<div>
			<h2 class="text-base font-semibold text-ink-900">Peringkat BA — <?= tanggal_indo($periode, 'bulan') ?></h2>
			<p class="text-sm text-ink-600"><span class="hidden xl:inline">Klik judul kolom untuk mengurutkan. </span>Persentase kecil = pencapaian target.</p>
		</div>
		<!-- HP & tablet: tabel tampil sebagai kartu (tanpa judul kolom), urutan dipilih di sini -->
		<?php if ($rows): ?>
		<label class="flex w-full items-center gap-2 text-sm text-ink-700 sm:w-auto xl:hidden">
			<span class="shrink-0">Urutkan</span>
			<select class="<?= UI_FILTER ?> sm:w-56" data-perf-sort aria-label="Urutkan peringkat BA">
				<option value="konsumen">Data konsumen terbanyak</option>
				<option value="logbook">Customer terbanyak</option>
				<option value="penjualan">Nilai penjualan tertinggi</option>
				<option value="terjual">Unit terjual terbanyak</option>
				<option value="konversi">Konversi tertinggi</option>
				<option value="target">Pencapaian target tertinggi</option>
				<option value="kehadiran">Kehadiran tertinggi</option>
				<option value="perkunj">Customer per kunjungan</option>
				<option value="checkin">Check-in paling awal</option>
				<option value="lupa">Lupa check-out paling sedikit</option>
				<option value="nama">Nama (A–Z)</option>
			</select>
		</label>
		<?php endif; ?>
	</div>
	<?php if ( ! $rows): ?>
		<?= empty_state('Tidak ada BA', 'Tidak ada Beauty Advisor aktif pada filter ini.', 'users') ?>
	<?php else: ?>
	<div class="<?= UI_TABLE_WRAP ?>">
		<table data-cards class="min-w-full text-sm" id="perf-table" data-sortable>
			<thead class="bg-paper">
				<tr class="border-b border-line-200">
					<th scope="col" class="<?= UI_TH ?>" data-card-label="Peringkat">#</th>
					<th scope="col" data-card="title" class="<?= UI_TH ?> cursor-pointer select-none hover:text-ink-700" data-sort="nama" data-sort-type="text">Beauty Advisor</th>
					<th scope="col" class="<?= UI_TH ?> cursor-pointer select-none hover:text-ink-700" data-sort="kehadiran">Kehadiran</th>
					<th scope="col" class="<?= UI_TH ?> cursor-pointer select-none text-right hover:text-ink-700" data-sort="lupa">Lupa<br>check-out</th>
					<th scope="col" class="<?= UI_TH ?> cursor-pointer select-none hover:text-ink-700" data-sort="checkin">Rata2<br>check-in</th>
					<th scope="col" class="<?= UI_TH ?> cursor-pointer select-none text-right hover:text-ink-700" data-sort="konsumen">Data<br>konsumen</th>
					<th scope="col" class="<?= UI_TH ?> cursor-pointer select-none text-right hover:text-ink-700" data-sort="logbook">Customer</th>
					<th scope="col" class="<?= UI_TH ?> cursor-pointer select-none text-right hover:text-ink-700" data-sort="perkunj">Per<br>kunjungan</th>
					<th scope="col" class="<?= UI_TH ?> cursor-pointer select-none text-right hover:text-ink-700" data-sort="terjual">Unit<br>terjual</th>
					<th scope="col" class="<?= UI_TH ?> cursor-pointer select-none text-right hover:text-ink-700" data-sort="penjualan">Nilai<br>penjualan</th>
					<th scope="col" class="<?= UI_TH ?> cursor-pointer select-none text-right hover:text-ink-700" data-sort="konversi">Konversi</th>
					<th scope="col" class="<?= UI_TH ?> cursor-pointer select-none hover:text-ink-700" data-sort="target">Target</th>
					<th scope="col" data-card="actions" class="<?= UI_TH ?>"><span class="sr-only">Detail</span></th>
				</tr>
			</thead>
			<tbody class="divide-y divide-line-100">
				<?php $rank = 0; foreach ($rows as $id => $r): $rank++; ?>
					<tr class="hover:bg-paper" data-row data-v-nama="<?= html_escape($r['ba']['nama_lengkap']) ?>" data-v-kehadiran="<?= $r['kehadiran'] === NULL ? -1 : $r['kehadiran'] ?>"
						data-v-lupa="<?= $r['lupa_out'] ?>" data-v-checkin="<?= $r['avg_in'] === NULL ? 99999 : $r['avg_in'] ?>" data-v-konsumen="<?= $r['konsumen'] ?>" data-v-logbook="<?= $r['logbook'] ?>" data-v-perkunj="<?= $r['per_kunjungan'] ?>"
						data-v-terjual="<?= $r['terjual'] ?>" data-v-penjualan="<?= round($r['penjualan']) ?>" data-v-konversi="<?= $r['konversi'] ?>"
						data-v-target="<?= $r['target_score'] === NULL ? -1 : $r['target_score'] ?>">
						<td class="<?= UI_TD ?> text-xs text-ink-500 tabular" data-rank><?= $rank ?></td>
						<td class="<?= UI_TD ?> whitespace-nowrap">
							<a href="<?= site_url('performa/ba/'.$id).'?periode='.$ym ?>" class="flex items-center gap-3">
								<?= avatar($r['ba']['nama_lengkap']) ?>
								<span>
									<span class="block font-medium text-ink-900 hover:text-accent-strong"><?= html_escape($r['ba']['nama_lengkap']) ?><?= $r['issues'] ? ' '.icon('warning', 'inline h-4 w-4 text-brand-peach-600') : '' ?></span>
									<span class="block text-xs text-ink-600"><?= html_escape($r['ba']['kota'] ?: '-') ?></span>
								</span>
							</a>
						</td>
						<td class="<?= UI_TD ?> whitespace-nowrap">
							<?php if ($r['kehadiran'] === NULL): ?><span class="text-xs text-ink-500">Belum ada jadwal</span>
							<?php else: ?>
								<span class="tabular font-medium <?= $r['kehadiran'] < 90 ? 'text-brand-peach-800' : 'text-ink-900' ?>"><?= $r['kehadiran'] ?>%</span>
								<span class="text-xs text-ink-500 tabular"><?= $r['hadir'] ?>/<?= $r['jadwal'] ?></span>
								<div class="mt-1 h-1.5 w-20 rounded-full bg-line-100"><div class="h-1.5 rounded-full <?= $r['kehadiran'] < 90 ? 'bg-brand-peach-600' : 'bg-viz-series' ?>" style="width: <?= min(100, $r['kehadiran']) ?>%"></div></div>
							<?php endif; ?>
						</td>
						<td class="<?= UI_TD ?> text-right tabular <?= $r['lupa_out'] >= 2 ? 'font-medium text-brand-peach-800' : 'text-ink-600' ?>"><?= $r['lupa_out'] ?></td>
						<td class="<?= UI_TD ?> tabular text-ink-600"><?= $r['avg_in_label'] ?></td>
						<td class="<?= UI_TD ?> whitespace-nowrap text-right"><span class="font-medium tabular text-ink-900"><?= $num($r['konsumen']) ?></span><br><?= $pct_badge($r['pct']['konsumen']) ?>
							<span class="block text-xs text-ink-500 tabular"><?= $r['konsumen_baru'] ?> baru · <?= $r['konsumen_loyal'] ?> loyal</span></td>
						<td class="<?= UI_TD ?> whitespace-nowrap text-right"><span class="font-medium tabular text-ink-900"><?= $num($r['logbook']) ?></span><br><?= $pct_badge($r['pct']['logbook']) ?></td>
						<td class="<?= UI_TD ?> text-right tabular text-ink-600"><?= $num($r['per_kunjungan'], 1) ?></td>
						<td class="<?= UI_TD ?> whitespace-nowrap text-right"><span class="font-medium tabular text-ink-900"><?= $num($r['terjual']) ?></span><br><?= $pct_badge($r['pct']['terjual']) ?></td>
						<td class="<?= UI_TD ?> whitespace-nowrap text-right" title="<?= rupiah($r['penjualan']) ?>"><span class="font-medium tabular text-ink-900"><?= rupiah_singkat($r['penjualan']) ?></span><br><?= $pct_badge($r['pct']['penjualan']) ?></td>
						<td class="<?= UI_TD ?> whitespace-nowrap text-right"><span class="tabular text-ink-700"><?= $num($r['konversi'], 1) ?>%</span><br><?= $pct_badge($r['pct']['konversi']) ?></td>
						<td class="<?= UI_TD ?> whitespace-nowrap">
							<?php if ($r['target_score'] === NULL): ?>
								<span class="text-xs text-ink-500">Tanpa target</span>
							<?php else: $sc = $r['target_score']; ?>
								<span class="tabular font-medium <?= $sc >= 100 ? 'text-brand-mint-800' : 'text-ink-900' ?>"><?= $sc ?>%</span>
								<div class="relative mt-1 h-1.5 w-20 rounded-full bg-line-100">
									<div class="h-1.5 rounded-full <?= $sc >= 100 ? 'bg-brand-mint-600' : 'bg-viz-series' ?>" style="width: <?= min(100, $sc) ?>%"></div>
									<?php if ($time['current']): ?><span class="absolute -top-0.5 h-2.5 w-px bg-ink-600" style="left: <?= $time['pct'] ?>%" title="Posisi waktu berjalan <?= $time['pct'] ?>%"></span><?php endif; ?>
								</div>
							<?php endif; ?>
						</td>
						<td class="<?= UI_TD ?> text-right">
							<a href="<?= site_url('performa/ba/'.$id).'?periode='.$ym ?>" class="<?= UI_BTN ?> py-1.5">Detail</a>
						</td>
					</tr>
				<?php endforeach; ?>
				<tr class="hidden" data-empty-row><td colspan="13"><?= empty_state('Tidak ada BA', 'Tidak ada BA yang cocok dengan pencarian.', 'users') ?></td></tr>
			</tbody>
		</table>
	</div>
	<p class="border-t border-line-200 px-5 py-3 text-xs text-ink-600">
		Kehadiran = hari check-in ÷ hari terjadwal (s/d hari ini). Data konsumen = customer baru (pertama kali tercatat) + customer lama yang membeli ≥ 1 produk, masing-masing dihitung 1× per bulan.
		Target = rata-rata pencapaian KPI yang punya target<?= $time['current'] ? '; garis tipis = posisi waktu berjalan ('.$time['pct'].'%)' : '' ?>.
		Ditandai <?= icon('warning', 'inline h-3.5 w-3.5 text-brand-peach-600') ?> bila kehadiran &lt; 90%, lupa check-out ≥ 2×, &lt; 3 customer/kunjungan, atau target tertinggal &gt; 20 poin dari waktu berjalan.
	</p>
	<?php endif; ?>
</section>

<?= page_script('performa') ?>
