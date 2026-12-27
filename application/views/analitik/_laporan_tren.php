<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Kartu "Tren 6 bulan" (Laporan Analitik): batang barang terjual per bulan, bertumpuk per kanal; bulan berjalan dipudarkan agar tidak
 * dibandingkan apa adanya dengan bulan penuh. Variabel: $chs, $monthly (Y-m => kanal => barang), $dot, $color
 */
$totals = array_map('array_sum', $monthly);
$top    = max(1, max($totals)) * 1.12;
$now_m  = date('Y-m');
?>
<section class="<?= UI_CARD ?> p-5" aria-labelledby="al-trend-title" data-al-trend>
	<h2 id="al-trend-title" class="text-base font-semibold text-ink-900">Tren 6 bulan</h2>
	<p class="mt-0.5 text-sm text-ink-600">Barang terjual per bulan</p>
	<div class="mt-5 flex h-44 items-end gap-2 border-b border-line-300 sm:gap-3" role="img"
		aria-label="Barang terjual per bulan: <?= html_escape(implode(', ', array_map(function ($m, $n) { return tanggal_indo($m.'-01', 'bulan').' '.angka($n); },
			array_keys($totals), $totals))) ?>">
		<?php foreach ($monthly as $m => $parts): $t = $totals[$m]; ?>
			<div class="flex h-full min-w-0 flex-1 flex-col justify-end" data-al-trend-month="<?= $m ?>" data-al-trend-qty="<?= (int) round($t) ?>">
				<span class="mb-1 text-center text-xs tabular text-ink-600"><?= angka($t) ?></span>
				<div class="flex flex-col-reverse gap-px overflow-hidden rounded-t <?= $m === $now_m ? 'opacity-60' : '' ?>" style="height:<?= round($t * 100 / $top) ?>%">
					<?php foreach ($chs as $c): if ($parts[$c] > 0): ?><span class="<?= $color[$c] ?>" style="flex:<?= $parts[$c] ?> 1 0"></span><?php endif; endforeach; ?>
				</div>
			</div>
		<?php endforeach; ?>
	</div>
	<div class="mt-2 flex gap-2 sm:gap-3" aria-hidden="true">
		<?php foreach (array_keys($monthly) as $m): ?><span class="min-w-0 flex-1 text-center text-xs text-ink-600"><?= substr(tanggal_indo($m.'-01', 'short'), 2) ?></span><?php endforeach; ?>
	</div>
	<div class="mt-4 flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-ink-700">
		<?php foreach ($chs as $c): ?><span class="inline-flex items-center gap-1.5"><?= $dot($c) ?><?= html_escape(Sales_channel::label($c)) ?></span><?php endforeach; ?>
		<?php if (isset($monthly[$now_m])): ?><span class="ml-auto text-ink-600">Batang pudar = bulan berjalan</span><?php endif; ?>
	</div>
</section>
