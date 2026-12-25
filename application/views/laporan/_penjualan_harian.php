<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Tab Harian Laporan Penjualan: satu baris per tanggal (lama → baru), batang omzet & kumulatif; hari tanpa penjualan diredupkan,
 * hari ini ditandai "berjalan". HP: kolom batang & kumulatif disembunyikan, batang pindah ke bawah tanggal.
 * Variabel: $daily (tanggal => trx, unit, omzet, kumulatif)
 */
$max   = max(1, max(array_column($daily, 'omzet')));
$days  = count($daily);
$sold  = count(array_filter($daily, function ($r) { return $r['trx'] > 0 || $r['omzet'] > 0; }));
$today = date('Y-m-d');
$sum   = array('trx' => array_sum(array_column($daily, 'trx')), 'unit' => array_sum(array_column($daily, 'unit')), 'omzet' => array_sum(array_column($daily, 'omzet')));
$foot  = 'border-t border-line-300 bg-paper px-4 py-3 xl:sticky xl:bottom-0';
$note  = $sold.' dari '.$days.' hari ada penjualan';
?>
<div class="<?= UI_TABLE_WRAP ?> print:max-h-none print:overflow-visible" tabindex="0" role="region" aria-label="Penjualan harian">
	<table class="min-w-full text-sm" data-sales-daily>
		<thead>
			<tr>
				<th scope="col" class="<?= UI_TH ?>">Tanggal</th>
				<th scope="col" class="<?= UI_TH ?> text-right max-md:px-2"><span class="md:hidden">Trx</span><span class="max-md:hidden">Transaksi</span></th>
				<th scope="col" class="<?= UI_TH ?> text-right max-md:px-2">Unit</th>
				<th scope="col" class="<?= UI_TH ?> text-right">Omzet</th>
				<th scope="col" class="<?= UI_TH ?> w-[28%] max-md:hidden">Omzet per hari</th>
				<th scope="col" class="<?= UI_TH ?> text-right max-md:hidden">Kumulatif</th>
			</tr>
		</thead>
		<tbody class="divide-y divide-line-100">
			<?php foreach ($daily as $d => $r): $has = $r['trx'] > 0 || $r['omzet'] > 0; $now = $d === $today; $w = round($r['omzet'] / $max * 100, 1); ?>
				<tr class="<?= $now ? 'bg-brand-peach-50' : '' ?> <?= $has ? 'text-ink-900' : 'text-ink-600' ?>" data-sales-day="<?= $d ?>" <?= $now ? 'data-today' : '' ?>>
					<td class="<?= UI_TD ?> md:whitespace-nowrap">
						<span class="whitespace-nowrap <?= $has ? 'font-semibold' : '' ?>"><?= tanggal_indo($d, 'day') ?>, <?= tanggal_indo($d, 'short') ?></span>
						<?php if ($now): ?><span class="text-xs text-ink-600 max-md:block md:ml-1">hari ini, berjalan</span><?php endif; ?>
						<?php if ($w > 0): ?><span class="mt-1.5 block h-1.5 rounded-full bg-line-100 md:hidden" aria-hidden="true"><span class="block h-full rounded-full bg-viz-series" style="width: <?= $w ?>%"></span></span><?php endif; ?>
					</td>
					<td class="<?= UI_TD ?> text-right tabular max-md:px-2"><?= angka($r['trx']) ?></td>
					<td class="<?= UI_TD ?> text-right tabular max-md:px-2"><?= angka($r['unit']) ?></td>
					<td class="<?= UI_TD ?> whitespace-nowrap text-right tabular <?= $has ? 'font-semibold' : '' ?>" title="<?= rupiah($r['omzet']) ?>"><?= rupiah_singkat($r['omzet']) ?></td>
					<td class="<?= UI_TD ?> max-md:hidden">
						<div class="h-2 rounded-full bg-line-100" aria-hidden="true"><?php if ($w > 0): ?><div class="h-full rounded-full bg-viz-series" style="width: <?= $w ?>%"></div><?php endif; ?></div>
					</td>
					<td class="<?= UI_TD ?> whitespace-nowrap text-right tabular max-md:hidden"><?= rupiah_singkat($r['kumulatif']) ?></td>
				</tr>
			<?php endforeach; ?>
		</tbody>
		<tfoot class="font-semibold text-ink-900" data-sales-total>
			<tr>
				<th scope="row" class="<?= $foot ?> text-left md:whitespace-nowrap"><span class="whitespace-nowrap">Total <?= $days ?> hari</span><span class="block text-xs font-normal text-ink-600 md:hidden"><?= $note ?></span></th>
				<td class="<?= $foot ?> text-right tabular max-md:px-2"><?= angka($sum['trx']) ?></td>
				<td class="<?= $foot ?> text-right tabular max-md:px-2"><?= angka($sum['unit']) ?></td>
				<td class="<?= $foot ?> whitespace-nowrap text-right tabular" title="<?= rupiah($sum['omzet']) ?>"><?= rupiah_singkat($sum['omzet']) ?></td>
				<td class="<?= $foot ?> text-xs font-normal text-ink-600 max-md:hidden" data-sales-days-sold><?= $note ?></td>
				<td class="<?= $foot ?> max-md:hidden"></td>
			</tr>
		</tfoot>
	</table>
</div>
