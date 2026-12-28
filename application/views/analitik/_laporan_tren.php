<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Kartu "Tren 6 bulan" (Laporan Analitik): batang barang terjual per bulan, bertumpuk per kanal. Bawaan rata-rata per hari — bulan
 * berjalan dibagi hari yang sudah lewat, jadi adil dibanding bulan penuh; pilihan Total (bulan berjalan dipudarkan) tanpa JavaScript:
 * tombol radio + group-has-[…:checked], tinggi batang lewat variabel CSS. Variabel: $chs, $monthly (Y-m => kanal => barang), $dot, $color
 */
$now_m = date('Y-m');
$rows  = array();
foreach ($monthly as $m => $parts) {
	$d = $m === $now_m ? (int) date('j') : (int) date('t', strtotime($m.'-01'));
	$rows[$m] = array('sum' => array_sum($parts), 'days' => $d, 'avg' => array_sum($parts) / $d);
}
$top   = array('avg' => max(1e-9, max(array_column($rows, 'avg'))), 'sum' => max(1, max(array_column($rows, 'sum'))));
$per_day = function ($v) {
	if ($v > 0 && $v < 0.05) return '< 0,1';   // batangnya terlihat, jangan ditulis 0
	return $v < 10 ? str_replace(',0', '', number_format($v, 1, ',', '.')) : angka(round($v));
};
$month = function ($m) { return substr(tanggal_indo($m.'-01', 'short'), 2); };
/* Kelas ditulis utuh (bukan dirangkai) supaya terbaca Tailwind */
$avg_only = 'group-has-[#al-trend-sum:checked]/trend:hidden';
$sum_only = 'hidden group-has-[#al-trend-sum:checked]/trend:block';
$seg   = 'flex min-h-11 cursor-pointer items-center rounded-md px-2.5 text-sm font-medium text-ink-600 transition-colors hover:text-ink-900 '
	.'mouse:lg:min-h-9 peer-checked:bg-line-100 peer-checked:text-ink-900 peer-focus-visible:ring-2 peer-focus-visible:ring-accent';
$running = isset($monthly[$now_m]);
?>
<section class="<?= UI_CARD ?> group/trend p-5" aria-labelledby="al-trend-title" data-al-trend>
	<div class="flex flex-wrap items-start justify-between gap-x-4 gap-y-2">
		<div class="min-w-0">
			<h2 id="al-trend-title" class="text-base font-semibold text-ink-900">Tren 6 bulan</h2>
			<p class="mt-0.5 text-sm text-ink-600 <?= $avg_only ?>">Barang terjual per hari<?= $running
				? ', supaya '.strtok(tanggal_indo($now_m.'-01', 'bulan'), ' ').' yang belum selesai adil dibandingkan' : ', rata-rata tiap bulan' ?></p>
			<p class="mt-0.5 text-sm text-ink-600 <?= $sum_only ?>">Barang terjual per bulan</p>
		</div>
		<fieldset class="flex gap-1 rounded-lg border border-line-200 p-0.5 print:hidden" data-al-trend-switch>
			<legend class="sr-only">Tampilkan tren</legend>
			<?php foreach (array('avg' => 'Rata-rata per hari', 'sum' => 'Total') as $k => $label): ?>
				<span><input type="radio" name="al-trend" id="al-trend-<?= $k ?>" value="<?= $k ?>" class="peer sr-only"
					<?= $k === 'avg' ? 'checked' : '' ?>><label for="al-trend-<?= $k ?>" class="<?= $seg ?>"><?= $label ?></label></span>
			<?php endforeach; ?>
		</fieldset>
	</div>
	<div class="mt-8 flex h-44 items-end gap-2 border-b border-line-300 sm:gap-3" role="img"
		aria-label="Barang terjual per bulan: <?= html_escape(implode(', ', array_map(function ($m, $r) use ($per_day) {
			return tanggal_indo($m.'-01', 'bulan').' '.angka($r['sum']).' ('.$per_day($r['avg']).' per hari)'; }, array_keys($rows), $rows))) ?>">
		<?php foreach ($monthly as $m => $parts): $r = $rows[$m]; ?>
			<div class="flex h-full min-w-0 flex-1 flex-col justify-end" data-al-trend-month="<?= $m ?>"
				data-al-trend-qty="<?= (int) round($r['sum']) ?>" data-al-trend-avg="<?= round($r['avg'], 1) ?>">
				<span class="mb-1 text-center text-xs font-medium tabular text-ink-700 <?= $avg_only ?>"><?= $per_day($r['avg']) ?></span>
				<span class="mb-1 text-center text-xs font-medium tabular text-ink-700 <?= $sum_only ?>"><?= angka($r['sum']) ?></span>
				<div class="flex h-[--h-avg] flex-col-reverse gap-px overflow-hidden rounded-t group-has-[#al-trend-sum:checked]/trend:h-[--h-sum]
					<?= $m === $now_m ? 'group-has-[#al-trend-sum:checked]/trend:opacity-60' : '' ?>"
					style="--h-avg:<?= round($r['avg'] * 100 / ($top['avg'] * 1.12)) ?>%;--h-sum:<?= round($r['sum'] * 100 / ($top['sum'] * 1.12)) ?>%">
					<?php foreach ($chs as $c): if ($parts[$c] > 0): ?><span class="<?= $color[$c] ?>" style="flex:<?= $parts[$c] ?> 1 0"></span><?php endif;
					endforeach; ?>
				</div>
			</div>
		<?php endforeach; ?>
	</div>
	<div class="mt-2 flex gap-2 sm:gap-3" aria-hidden="true">
		<?php foreach ($rows as $m => $r): $cur = $m === $now_m; ?>
			<span class="min-w-0 flex-1 text-center text-xs leading-tight <?= $cur ? 'font-semibold text-accent' : 'text-ink-600' ?>"><?= $month($m) ?>
				<span class="block truncate text-[11px] <?= $cur ? '' : 'text-ink-500' ?>" data-al-trend-days><?= $cur
					? '1–'.$r['days'].' '.$month($m) : $r['days'].' hari' ?></span></span>
		<?php endforeach; ?>
	</div>
	<div class="mt-4 flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-ink-700">
		<?php foreach ($chs as $c): ?><span class="inline-flex items-center gap-1.5"><?= $dot($c) ?><?= html_escape(Sales_channel::label($c)) ?></span>
		<?php endforeach; ?>
		<?php if ($running): ?><span class="ml-auto hidden text-ink-600 group-has-[#al-trend-sum:checked]/trend:inline">Batang pudar = bulan berjalan</span>
		<?php endif; ?>
	</div>
</section>
