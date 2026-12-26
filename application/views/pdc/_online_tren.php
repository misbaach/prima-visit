<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Tren 12 bulan, Laporan Pembeli Online: batang pesanan per bulan (bertumpuk per platform) + tabel bulan berpesanan. Variabel: $trend
 * ('Y-m' => pesanan & omzet per platform, pesanan, omzet, baru, ulang), $f (kanal), $mulai (awal data online).
 */
$platforms = $f['kanal'] === '' ? Online_buyer_filter::PLATFORMS : array($f['kanal'] => Online_buyer_filter::PLATFORMS[$f['kanal']]);
$tones     = array('shopee' => 'bg-brand-pink-700', 'tokopedia' => 'bg-brand-mint-700');
$month     = function ($ym) { return tanggal_indo($ym.'-01', 'bulan'); };
$busy      = array_filter($trend, function ($m) { return $m['pesanan'] > 0; });   // tabel: hanya bulan berpesanan, batang tetap 12 bulan
$top       = max(1, max(array_column($trend, 'pesanan')));
$split     = function ($m, $k) use ($platforms) {
	return implode(' · ', array_map(function ($p, $label) use ($m, $k) { return $label.' '.($k === 'omzet' ? rupiah($m[$p][$k]) : angka($m[$p][$k])); },
		array_keys($platforms), $platforms));
};
?>
<section class="<?= UI_CARD ?> min-w-0 min-[1400px]:col-span-2" aria-labelledby="online-an-trend-title" data-online-an-trend>
	<div class="border-b border-line-200 px-5 py-4">
		<h2 id="online-an-trend-title" class="text-base font-semibold text-ink-900">Tren 12 bulan</h2>
		<p class="text-sm text-ink-600">Pesanan per bulan sampai bulan terakhir periode; tabel hanya memuat bulan yang ada pesanannya.</p>
	</div>
	<?php if ( ! $busy): ?>
		<?= empty_state('Belum ada pesanan online', 'Tidak ada pesanan Shopee / Tokopedia dalam 12 bulan ini.', 'chart') ?>
	<?php else: ?>
		<div class="px-5 pt-4">
			<div class="flex h-32 items-end gap-1 border-b border-line-300" role="img" aria-label="Pesanan online per bulan, 12 bulan terakhir">
				<?php foreach ($trend as $ym => $m): ?>
					<div class="flex h-full flex-1 flex-col-reverse" title="<?= $month($ym) ?>: <?= angka($m['pesanan']) ?> pesanan (<?= $split($m, 'pesanan') ?>)"
						data-online-an-trend-bar="<?= $ym ?>">
						<?php foreach ($platforms as $k => $label): if ($m[$k]['pesanan']): ?>
							<span class="<?= $tones[$k] ?> last:rounded-t-sm" style="height: <?= round($m[$k]['pesanan'] * 100 / $top, 1) ?>%"></span>
						<?php endif; endforeach; ?>
					</div>
				<?php endforeach; ?>
			</div>
			<div class="mt-1 flex gap-1 text-xs text-ink-600" aria-hidden="true">
				<?php foreach (array_keys($trend) as $ym): ?><span class="flex-1 text-center"><?= substr($month($ym), 0, 3) ?></span><?php endforeach; ?>
			</div>
			<p class="mt-2 flex flex-wrap gap-x-4 text-xs text-ink-600" aria-hidden="true">
				<?php foreach ($platforms as $k => $label): ?><span><span class="mr-1 inline-block h-2.5 w-2.5 rounded-sm align-middle <?= $tones[$k] ?>"></span><?= $label ?></span><?php endforeach; ?>
			</p>
			<?php if ($mulai && substr($mulai, 0, 7) >= key($trend)): ?>
				<p class="mt-3 rounded-md bg-amber-50 px-3 py-2 text-xs text-amber-900" data-online-an-trend-start>Data online baru mulai <?=
					tanggal_indo($mulai, 'short').' '.substr($mulai, 0, 4) ?>: bulan sebelumnya kosong, dan pembeli lama di bulan-bulan awal terhitung baru.</p>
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
							<td class="<?= UI_TD ?> whitespace-nowrap font-medium text-ink-900" title="<?= $month($ym) ?>"><?= substr($month($ym), 0, 3).' '.substr($ym, 0, 4) ?></td>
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
