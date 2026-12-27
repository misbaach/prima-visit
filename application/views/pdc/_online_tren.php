<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Tren per bulan (12 bulan sampai bulan terakhir periode), Laporan Pembeli Online, tampilan revisi UI PR I: batang pesanan bertumpuk per
 * platform + tabel, bulan tanpa pesanan disembunyikan; bulan pertama data & bulan berjalan diberi catatan karena totalnya tidak penuh.
 * Variabel: $trend ('Y-m' => pesanan & omzet per platform, pesanan, omzet, baru, ulang), $f (kanal), $mulai (awal data online).
 */
$platforms = $f['kanal'] === '' ? Online_buyer_filter::PLATFORMS : array($f['kanal'] => Online_buyer_filter::PLATFORMS[$f['kanal']]);
$tones     = array('shopee' => 'bg-brand-pink-700', 'tokopedia' => 'bg-brand-mint-700');
$month     = function ($ym) { return tanggal_indo($ym.'-01', 'bulan'); };
$short     = function ($ym) use ($month) { return substr($month($ym), 0, 3).' '.substr($ym, 0, 4); };
$busy      = array_filter($trend, function ($m) { return $m['pesanan'] > 0; });
$top       = max(1, max(array_column($trend, 'pesanan')));
$start     = $mulai && substr($mulai, 0, 7) >= key($trend);
$split     = function ($m, $k) use ($platforms) {
	return implode(' · ', array_map(function ($p, $label) use ($m, $k) { return $label.' '.($k === 'omzet' ? rupiah($m[$p][$k]) : angka($m[$p][$k])); },
		array_keys($platforms), $platforms));
};
$notes = $warn = array();
foreach ($busy as $ym => $m) {
	$late = date('Y-m-t', strtotime($ym.'-01')) > date('Y-m-d');
	$cut  = $start && $ym === substr($mulai, 0, 7) && substr($mulai, 8) !== '01';
	$notes[$ym] = $late ? 'belum lengkap' : ($cut ? 'mulai '.tanggal_indo($mulai, 'short') : 'bulan penuh');
	if ($late || $cut) $warn[] = $short($ym).($late ? ' belum lengkap' : ' hanya berisi '.(date('t', strtotime($mulai)) - substr($mulai, 8) + 1).' hari');
}
?>
<section class="<?= UI_CARD ?> min-w-0" aria-labelledby="online-an-trend-title" data-online-an-trend>
	<div class="flex flex-wrap items-baseline gap-x-3 border-b border-line-200 px-5 py-4">
		<h2 id="online-an-trend-title" class="text-base font-semibold text-ink-900">Tren per bulan</h2>
		<p class="text-sm text-ink-600"><?php if ($start): ?><span data-online-an-trend-start>data online mulai <?= tanggal_indo($mulai, 'short').' '
			.substr($mulai, 0, 4) ?></span> · <?php endif; ?>bulan kosong disembunyikan</p>
	</div>
	<?php if ( ! $busy): ?>
		<?= empty_state('Belum ada pesanan online', 'Tidak ada pesanan Shopee / Tokopedia dalam 12 bulan ini.', 'chart') ?>
	<?php else: ?>
		<div class="px-5 pt-4">
			<div class="flex h-44 justify-around" role="img" aria-label="Pesanan online per bulan">
				<?php foreach ($busy as $ym => $m): ?>
					<div class="flex max-w-16 flex-1 flex-col text-center" title="<?= $month($ym) ?>: <?= angka($m['pesanan']) ?> pesanan (<?= $split($m, 'pesanan') ?>)"
						data-online-an-trend-bar="<?= $ym ?>">
						<div class="flex flex-1 flex-col justify-end border-b border-line-300 px-0.5">
							<span class="mb-0.5 text-xs font-medium tabular text-ink-700 max-sm:hidden"><?= angka($m['pesanan']) ?></span>
							<span class="flex flex-col-reverse" style="height: <?= round($m['pesanan'] * 85 / $top, 1) ?>%">
								<?php foreach ($platforms as $k => $label): if ($m[$k]['pesanan']): ?>
									<span class="<?= $tones[$k] ?> last:rounded-t-sm" style="height: <?= round($m[$k]['pesanan'] * 100 / $m['pesanan'], 1) ?>%"></span>
								<?php endif; endforeach; ?>
							</span>
						</div>
						<span class="mt-1 text-xs text-ink-600" aria-hidden="true"><?= substr($month($ym), 0, 3) ?></span>
					</div>
				<?php endforeach; ?>
			</div>
			<p class="mt-2 flex flex-wrap gap-x-4 text-xs text-ink-600" aria-hidden="true">
				<?php foreach ($platforms as $k => $label): ?><span><span class="mr-1 inline-block h-2.5 w-2.5 rounded-sm align-middle <?= $tones[$k] ?>"></span><?= $label ?></span><?php endforeach; ?>
			</p>
			<?php if ($warn): ?>
				<p class="mt-3 rounded-md bg-amber-50 px-3 py-2 text-xs text-amber-900" data-online-an-trend-warn><?= implode(', dan ', $warn) ?>. Jangan
					bandingkan total bulanannya apa adanya.</p>
			<?php endif; ?>
		</div>
		<div class="<?= UI_TABLE_WRAP ?> mt-4">
			<table data-cards class="min-w-full divide-y divide-line-100 text-sm" data-online-an-trend-rows>
				<thead class="bg-paper">
					<tr>
						<th scope="col" data-card="title" class="<?= UI_TH ?>">Bulan</th>
						<th scope="col" class="<?= UI_TH ?> text-right">Omzet</th>
						<th scope="col" class="<?= UI_TH ?> text-right">Pesanan</th>
						<th scope="col" class="<?= UI_TH ?> text-right">Baru</th>
						<th scope="col" class="<?= UI_TH ?> text-right">Kembali</th>
					</tr>
				</thead>
				<tbody class="divide-y divide-line-100">
					<?php foreach (array_reverse($busy, TRUE) as $ym => $m): ?>
						<tr class="hover:bg-paper" data-online-an-trend-row="<?= $ym ?>">
							<td class="<?= UI_TD ?> whitespace-nowrap" title="<?= $month($ym) ?>"><span class="font-medium text-ink-900"><?= $short($ym) ?></span>
								<span class="ml-1 text-xs <?= $notes[$ym] === 'bulan penuh' ? 'text-ink-500' : 'text-amber-800' ?>" data-online-an-trend-note><?=
									$notes[$ym] ?></span></td>
							<td class="<?= UI_TD ?> whitespace-nowrap text-right tabular" title="<?= $split($m, 'omzet') ?>"><?= rupiah_singkat($m['omzet']) ?></td>
							<td class="<?= UI_TD ?> text-right tabular" title="<?= $split($m, 'pesanan') ?>"><?= angka($m['pesanan']) ?></td>
							<td class="<?= UI_TD ?> text-right tabular"><?= angka($m['baru']) ?></td>
							<td class="<?= UI_TD ?> text-right tabular"><?= angka($m['ulang']) ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
	<?php endif; ?>
</section>
