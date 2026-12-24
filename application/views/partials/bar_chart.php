<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Grafik batang per hari / bulan (Penjualan & Analitik PDC, Analitik Retail; butuh helper chart). Variabel: $series (Y-m-d | Y-m => nilai),
 * $daily (TRUE = per hari), $unit ('rupiah' | satuan hitungan, mis. 'pcs', 'kunjungan'), $label (nama nilai di tooltip), $caption (judul tabel pembaca layar).
 * Label sumbu X: sel min-w-0 + deret overflow-hidden — tanpa itu ≥ 24 label hari melebarkan halaman di HP (24 Des 2026).
 */
$money    = $unit === 'rupiah';
$top      = max($series ?: array(0));
$ticks    = chart_ticks(max($money ? 1000 : 4, $top));
$axis_max = end($ticks);
$peak     = $top > 0 ? array_search($top, $series) : NULL;   // label angka di atas batang tertinggi
$every    = (int) ceil(count($series) / 16);   // label sumbu X di layar sempit: maks. ±16; layar lebar: semua (≤ 31)
$axis_lbl = function ($v) use ($money) { return $v <= 0 ? '0' : ($money ? str_replace('Rp ', '', rupiah_singkat($v)) : angka($v)); };
$full     = function ($v) use ($money, $unit) { return $money ? rupiah($v) : angka((float) $v).' '.$unit; };
?>
		<div class="mt-8 flex gap-2">
			<div class="relative h-52 w-12 shrink-0 text-right text-xs text-viz-muted tabular" aria-hidden="true">
				<?php foreach ($ticks as $t): ?><span class="absolute right-0 translate-y-1/2 whitespace-nowrap" style="bottom: <?= $t / $axis_max * 100 ?>%"><?= $axis_lbl($t) ?></span><?php endforeach; ?>
			</div>
			<div class="min-w-0 flex-1">
				<div class="relative h-52">
					<?php foreach ($ticks as $t): ?><div class="absolute inset-x-0 border-t <?= $t == 0 ? 'border-viz-axis' : 'border-viz-grid' ?>" style="bottom: <?= $t / $axis_max * 100 ?>%"></div><?php endforeach; ?>
					<div class="absolute inset-0 flex items-end gap-px">
						<?php foreach ($series as $k => $v): $when = $daily ? tanggal_indo($k, 'day').', '.tanggal_indo($k, 'short') : tanggal_indo($k.'-01', 'bulan'); ?>
							<div class="group relative flex h-full flex-1 items-end justify-center rounded-md hover:bg-line-100/70 focus:bg-line-100/70 focus:outline-none" tabindex="0">
								<div class="relative w-full max-w-[28px] rounded-t bg-viz-series" style="height: <?= $v / $axis_max * 100 ?>%">
									<?php if ($k === $peak): ?><span class="absolute bottom-full left-1/2 mb-1 -translate-x-1/2 whitespace-nowrap text-xs font-semibold text-ink-900 tabular" aria-hidden="true" data-pdc-sales-peak><?= $axis_lbl($v) ?></span><?php endif; ?>
								</div>
								<div class="pointer-events-none absolute bottom-full left-1/2 z-10 mb-2 hidden w-44 -translate-x-1/2 rounded-lg border border-line-200 bg-white p-2 text-xs shadow-lg group-hover:block group-focus:block">
									<p class="font-medium text-ink-900"><?= $when ?></p>
									<p class="mt-1 flex justify-between text-ink-600"><span><?= html_escape($label) ?></span><span class="font-semibold text-ink-900 tabular"><?= $full($v) ?></span></p>
								</div>
							</div>
						<?php endforeach; ?>
					</div>
				</div>
				<div class="mt-2 flex gap-px overflow-hidden text-xs text-viz-muted tabular" aria-hidden="true">
					<?php $i = 0; foreach ($series as $k => $v): $skip = $i++ % $every; ?>
						<div class="min-w-0 flex-1 text-center <?= $skip ? 'invisible' : '' ?> <?= $skip && count($series) <= 31 ? 'lg:visible' : '' ?>"><?= $daily ? date('j', strtotime($k)) : substr(tanggal_indo($k.'-01', 'short'), -3) ?></div>
					<?php endforeach; ?>
				</div>
			</div>
		</div>
		<table class="sr-only">
			<caption><?= html_escape($caption) ?></caption>
			<tr><th>Periode</th><th><?= html_escape($label) ?></th></tr>
			<?php foreach ($series as $k => $v): ?><tr><td><?= $daily ? tanggal_indo($k) : tanggal_indo($k.'-01', 'bulan') ?></td><td><?= $full($v) ?></td></tr><?php endforeach; ?>
		</table>
