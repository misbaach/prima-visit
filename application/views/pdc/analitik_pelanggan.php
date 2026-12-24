<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Tab Analitik › Pelanggan — retensi (Pdc_analitik::pelanggan, tanpa migrasi). Variabel: $period, $query, $buyers & $prev
 * (Pdc_retention_model::buyers periode ini & lalu), $cohorts (terbaru dulu) & $cohort_total, $frequency, $matrix ([awal][akhir]
 * => pelanggan), $moves (movement_summary), $data_start (tanggal order Jubelio paling awal).
 */
$M      = 'Pdc_retention_model';
$people = array_sum(array_column($frequency, 'pelanggan'));
$ltv    = $people ? (int) round(array_sum(array_map(function ($f) { return $f['pelanggan'] * $f['belanja']; }, $frequency)) / $people) : 0;
$repeat = $people ? (int) round(($people - $frequency[0]['pelanggan']) / $people * 100) : 0;
$share  = $buyers['pembeli'] ? (int) round($buyers['kembali'] / $buyers['pembeli'] * 100) : 0;
$start  = $data_start ? substr($data_start, 0, 7) : '';
$month  = function ($ym) { return tanggal_indo($ym.'-01', 'bulan'); };
$heat   = function ($rate) {
	if ($rate === NULL) return 'text-ink-500';
	if ($rate >= 60) return 'bg-brand-mint-400 font-semibold text-ink-900';
	if ($rate >= 40) return 'bg-brand-mint-300 font-semibold text-ink-900';
	if ($rate >= 20) return 'bg-brand-mint-200 text-ink-900';
	return ($rate > 0 ? 'bg-brand-mint-100' : 'bg-line-100').' text-ink-900';
};
$rate_cell = function (array $c, $n) use ($heat) {
	$r = $c['rate_'.$n];
	$t = $r === NULL ? 'belum waktunya' : angka($c['kembali_'.$n]).' dari '.angka($c['layak_'.$n]).' pelanggan';
	return '<td class="px-2 py-1.5 text-center"><span class="block rounded-md px-2 py-2 tabular '.$heat($r).'" title="'.$t.'" data-pdc-rt-rate="'.$n.'">'
		.($r === NULL ? '—' : $r.'%').'</span></td>';
};
$move_tone = array('baru' => 'bg-brand-cream-100', 'naik' => 'bg-brand-mint-200', 'kembali' => 'bg-brand-mint-300',
	'turun' => 'bg-brand-pink-100', 'tetap' => 'bg-line-100');
$rows_from = array_merge(array($M::NEW_KEY => 'Belum pernah belanja'), array_map(function ($s) { return $s[0]; }, Rfm_segment::SEGMENTS));
$moved = array_sum($moves) - $moves['tetap'];
?>

<?= page_header('Analitik', 'Pelanggan yang kembali belanja, nilai belanja seumur hidup, dan perpindahan segmen pelanggan.') ?>

<?php $this->load->view('pdc/_analitik_tabs', array('tab' => 'pelanggan', 'query' => $query)); ?>

<?php $this->load->view('partials/period', array('period' => $period, 'base' => 'pdc/analitik/pelanggan')); ?>

<section class="mb-6 grid grid-cols-2 gap-4 xl:grid-cols-4" aria-label="Ringkasan pelanggan">
	<?= stat_tile('Pelanggan baru', angka($buyers['baru']), array('attr' => 'data-pdc-rt-kpi="baru"',
		'sub' => array(trend_persen($buyers['baru'], $prev['baru'], 'kata'), 'belanja pertama di periode ini'))) ?>
	<?= stat_tile('Pelanggan kembali', angka($buyers['kembali']), array('attr' => 'data-pdc-rt-kpi="kembali"',
		'sub' => array(trend_persen($buyers['kembali'], $prev['kembali'], 'kata'), $share.'% dari '.angka($buyers['pembeli']).' pelanggan yang belanja'))) ?>
	<?= stat_tile('Kembali ≤ 60 hari', $cohort_total['rate_60'] === NULL ? '—' : $cohort_total['rate_60'].'%', array('attr' => 'data-pdc-rt-kpi="rate"',
		'sub' => array('dari '.angka($cohort_total['layak_60']).' pelanggan baru dalam '.$M::MONTHS.' bulan', 'yang sudah lewat 60 hari'))) ?>
	<?= stat_tile('Belanja seumur hidup', rupiah_singkat($ltv), array('attr' => 'data-pdc-rt-kpi="ltv"', 'size' => 'whitespace-nowrap text-2xl',
		'value_attr' => 'title="'.rupiah($ltv).'"', 'sub' => array('rata-rata per pelanggan', $repeat.'% belanja lebih dari sekali'))) ?>
</section>

<section class="<?= UI_CARD ?> mb-6" aria-labelledby="pdc-rt-cohort-title" data-pdc-rt-cohorts>
	<div class="border-b border-line-200 px-5 py-4">
		<h2 id="pdc-rt-cohort-title" class="text-base font-semibold text-ink-900">Kembali belanja per bulan pertama</h2>
		<p class="text-sm text-ink-600">Pelanggan dikelompokkan menurut bulan belanja pertamanya; kolom ≤ 30/60/90 hari = persentase yang belanja lagi dalam sekian hari.</p>
	</div>
	<?php if ( ! $cohorts): ?>
		<?= empty_state('Belum ada pelanggan baru', 'Tidak ada pelanggan dengan belanja pertama dalam '.$M::MONTHS.' bulan sampai akhir periode ini.', 'users') ?>
	<?php else: ?>
		<div class="<?= UI_TABLE_WRAP ?>" tabindex="0" role="region" aria-label="Tabel kembali belanja per bulan pertama">
			<table class="min-w-[40rem] w-full text-sm">
				<thead class="bg-paper">
					<tr>
						<th scope="col" class="<?= UI_TH ?>">Bulan pertama</th>
						<th scope="col" class="<?= UI_TH ?> text-right">Pelanggan baru</th>
						<?php foreach ($M::WINDOWS as $n): ?><th scope="col" class="<?= UI_TH ?> text-center">≤ <?= $n ?> hari</th><?php endforeach; ?>
						<th scope="col" class="<?= UI_TH ?> text-right">Pernah kembali</th>
						<th scope="col" class="<?= UI_TH ?> text-right">Belanja rata-rata</th>
					</tr>
				</thead>
				<tbody class="divide-y divide-line-100">
					<?php foreach ($cohorts as $c): ?>
						<tr data-pdc-rt-cohort="<?= $c['bulan'] ?>">
							<th scope="row" class="<?= UI_TD ?> min-w-[9rem] text-left font-medium text-ink-900"><?= $month($c['bulan']) ?>
								<?php if ($c['bulan'] === $start): ?><span class="block text-xs font-normal text-ink-600" data-pdc-rt-start>awal data — ada pelanggan lama</span><?php endif; ?></th>
							<td class="<?= UI_TD ?> text-right tabular text-ink-700"><?= angka($c['baru']) ?></td>
							<?php foreach ($M::WINDOWS as $n) echo $rate_cell($c, $n); ?>
							<td class="<?= UI_TD ?> whitespace-nowrap text-right tabular text-ink-700"><?= angka($c['pernah']) ?></td>
							<td class="<?= UI_TD ?> whitespace-nowrap text-right tabular text-ink-900" title="<?= rupiah((int) round($c['belanja'])) ?>"><?= rupiah_singkat((int) round($c['belanja'])) ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
				<tfoot class="border-t-2 border-line-200 bg-paper">
					<tr data-pdc-rt-cohort-total>
						<th scope="row" class="<?= UI_TD ?> text-left font-semibold text-ink-900"><?= $M::MONTHS ?> bulan</th>
						<td class="<?= UI_TD ?> text-right font-semibold tabular text-ink-900"><?= angka($cohort_total['baru']) ?></td>
						<?php foreach ($M::WINDOWS as $n) echo $rate_cell($cohort_total, $n); ?>
						<td class="<?= UI_TD ?> text-right font-semibold tabular text-ink-900"><?= angka($cohort_total['pernah']) ?></td>
						<td class="<?= UI_TD ?>"></td>
					</tr>
				</tfoot>
			</table>
		</div>
	<?php endif; ?>
</section>

<section class="<?= UI_CARD ?> mb-6 min-w-0" aria-labelledby="pdc-rt-move-title" data-pdc-rt-moves>
		<div class="border-b border-line-200 px-5 py-4">
			<h2 id="pdc-rt-move-title" class="text-base font-semibold text-ink-900">Perpindahan segmen</h2>
			<p class="text-sm text-ink-600">Segmen <?= tanggal_indo(date('Y-m-d', strtotime($period['dari'].' -1 day')), 'short') ?> dibanding <?= tanggal_indo($period['sampai'], 'short') ?> <?= substr($period['sampai'], 0, 4) ?> —
				<?= angka($moved) ?> pelanggan berpindah.</p>
		</div>
		<ul class="grid grid-cols-2 gap-3 px-5 py-4 sm:grid-cols-4">
			<?php foreach (array('baru', 'naik', 'kembali', 'turun') as $k): ?>
				<li class="rounded-md px-3 py-2 <?= $move_tone[$k] ?>" data-pdc-rt-move="<?= $k ?>">
					<span class="block text-xs text-ink-700"><?= $M::MOVES[$k][0] ?></span>
					<span class="block text-xl font-semibold tabular text-ink-900" data-pdc-rt-move-n><?= angka($moves[$k]) ?></span>
					<span class="block text-xs text-ink-600"><?= $M::MOVES[$k][1] ?></span>
				</li>
			<?php endforeach; ?>
		</ul>
		<?php if ($matrix): ?>
			<div class="<?= UI_TABLE_WRAP ?> border-t border-line-200" tabindex="0" role="region" aria-label="Matriks perpindahan segmen">
				<table class="w-full min-w-[40rem] text-xs" data-pdc-rt-matrix>
					<caption class="sr-only">Jumlah pelanggan menurut segmen awal (baris) dan segmen akhir (kolom)</caption>
					<thead class="bg-paper">
						<tr>
							<th scope="col" class="<?= UI_TH ?>">Awal ↓ · Akhir →</th>
							<?php foreach (Rfm_segment::SEGMENTS as $s): ?><th scope="col" class="<?= UI_TH ?> text-center"><?= $s[0] ?></th><?php endforeach; ?>
						</tr>
					</thead>
					<tbody class="divide-y divide-line-100">
						<?php foreach ($rows_from as $from => $label): if (empty($matrix[$from])) continue; ?>
							<tr data-pdc-rt-from="<?= $from ?>">
								<th scope="row" class="<?= UI_TD ?> whitespace-nowrap text-left text-sm font-medium text-ink-900"><?= $label ?></th>
								<?php foreach (Rfm_segment::SEGMENTS as $to => $s): $n = isset($matrix[$from][$to]) ? $matrix[$from][$to] : 0; ?>
									<td class="px-1.5 py-1.5 text-center">
										<?php if ($n): ?><span class="block rounded px-1 py-1.5 text-sm tabular text-ink-900 <?= $move_tone[$M::move_kind($from, $to)] ?>" data-pdc-rt-cell="<?= $from.'-'.$to ?>"><?= angka($n) ?></span>
										<?php else: ?><span class="text-ink-400" aria-label="0">·</span><?php endif; ?>
									</td>
								<?php endforeach; ?>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
		<?php else: ?>
			<?= empty_state('Belum ada pelanggan', 'Belum ada pembeli bernomor sampai akhir periode ini.', 'users') ?>
		<?php endif; ?>
</section>

<section class="<?= UI_CARD ?> mb-6 p-5" aria-labelledby="pdc-rt-freq-title" data-pdc-rt-frequency>
		<h2 id="pdc-rt-freq-title" class="text-base font-semibold text-ink-900">Nilai pelanggan menurut frekuensi</h2>
		<p class="text-sm text-ink-600">Semua pelanggan sejak awal data, menurut berapa hari mereka belanja.</p>
		<ul class="mt-4 grid gap-x-10 gap-y-4 sm:grid-cols-2">
			<?php foreach ($frequency as $i => $f): ?>
				<li data-pdc-rt-freq="<?= $i ?>">
					<div class="flex items-baseline justify-between gap-3 text-sm">
						<span><span class="font-medium text-ink-900"><?= $f['label'] ?></span>
							<span class="text-xs text-ink-600">· <?= angka($f['pelanggan']) ?> pelanggan</span></span>
						<span class="whitespace-nowrap text-right"><span class="font-semibold tabular text-ink-900" data-pdc-rt-freq-avg><?= rupiah_singkat($f['belanja']) ?></span>
							<span class="text-xs text-ink-600">/ pelanggan</span></span>
					</div>
					<div class="mt-1.5 flex items-center gap-2">
						<div class="h-2 flex-1 rounded-full bg-line-100" aria-hidden="true"><div class="h-2 rounded-full bg-accent" style="width: <?= $f['porsi'] ?>%"></div></div>
						<span class="w-24 text-right text-xs tabular text-ink-600" data-pdc-rt-freq-share><?= $f['porsi'] ?>% omzet</span>
					</div>
				</li>
			<?php endforeach; ?>
		</ul>
</section>

<p class="text-xs text-ink-600">
	<em>Pelanggan</em> = pembeli POS Primaderma Center yang tercatat sebagai customer (pembeli umum tidak). Belanja di hari yang sama dihitung satu kali.
	<em>Kembali ≤ N hari</em> hanya dihitung dari pelanggan yang belanja pertamanya sudah lebih dari N hari lalu ("—" = belum waktunya).
	Segmen memakai aturan yang sama dengan daftar Pembeli PDC (Setia, Potensial, Baru ≤ 60 hari; Perlu perhatian 61–120; Hampir hilang 121–240; Tidak aktif &gt; 240 hari).
	<?php if ($data_start): ?>Data penjualan mulai <?= tanggal_indo($data_start, 'short') ?> <?= substr($data_start, 0, 4) ?>, jadi pelanggan di bulan itu belum tentu benar-benar baru.<?php endif; ?>
</p>
