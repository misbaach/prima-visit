<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Hari & jam ramai kunjungan BA Retail di tab Toko & tim (dulu bagian Produktivitas BA; revisi UI 28 Des 2026: hari & jam teramai di
 * kepala kartu, kolom Jml per hari). Variabel: $peta (Retail_ba_analytics_model::heat_grid, jam 07–22).
 */
$M     = 'Retail_ba_analytics_model';
$level = function ($n) use ($peta) {
	if ( ! $n) return 'bg-line-100 text-ink-500';
	$r = $n / max(1, $peta['max']);
	if ($r > 0.75) return 'bg-accent font-semibold text-white';
	if ($r > 0.5) return 'bg-brand-pink-400 font-semibold text-ink-900';
	return ($r > 0.25 ? 'bg-brand-pink-200' : 'bg-brand-pink-100').' text-ink-900';
};
$peak  = function (array $cells) { return $cells ? array_search(max(array_column($cells, 'n')), array_map(function ($c) { return $c['n']; }, $cells), TRUE) : NULL; };
$day   = $peak($peta['hari']);
$hour  = $peak($peta['per_jam']);
$fact  = function ($attr, $label, $value, $n) {
	return '<p class="text-xs text-ink-600" data-an-kpi="'.$attr.'"><span class="block">'.$label.'</span><span class="text-base font-semibold text-ink-900">'
		.$value.'</span> '.($n === NULL ? '' : angka($n).' kunjungan').'</p>';
};
list($from, $to) = $M::HOURS;
?>
<section class="<?= UI_CARD ?> min-w-0" aria-labelledby="an-heat-title" data-an-heatmap="<?= $peta['max'] ?>">
	<div class="flex flex-wrap items-start justify-between gap-x-6 gap-y-2 border-b border-line-200 px-5 py-4">
		<div>
			<h2 id="an-heat-title" class="text-base font-semibold text-ink-900">Hari &amp; jam ramai</h2>
			<p class="text-sm text-ink-600">kunjungan BA per jam · arahkan ke kotak untuk melihat konversinya</p>
		</div>
		<?php if ($peta['max']): ?>
			<div class="flex gap-6">
				<?= $fact('hari', 'Hari paling ramai', $M::DAYS[$day], $peta['hari'][$day]['n']) ?>
				<?= $fact('jam', 'Jam paling ramai', sprintf('%02d.00', $hour), $peta['per_jam'][$hour]['n']) ?>
			</div>
		<?php endif; ?>
	</div>
	<?php if ( ! $peta['max']): ?>
		<?= empty_state('Belum ada kunjungan', 'Tidak ada LogBook di periode & saringan ini.', 'clock') ?>
	<?php else: ?>
	<div class="scrollbar-thin overflow-x-auto px-4 pb-4 pt-3" tabindex="0" role="region" aria-label="Peta kunjungan per hari dan jam">
		<table class="w-full min-w-[44rem] table-fixed border-separate border-spacing-1 text-xs mouse:lg:min-w-0">
			<caption class="sr-only">Jumlah kunjungan per hari (baris) dan jam (kolom)</caption>
			<thead>
				<tr>
					<th scope="col" class="w-10"><span class="sr-only">Hari</span></th>
					<?php foreach ($peta['jam'] as $h): ?><th scope="col" class="px-0.5 pb-1 text-center font-medium tabular text-ink-600"><?= sprintf('%02d', $h) ?></th><?php endforeach; ?>
					<th scope="col" class="w-9 pb-1 text-right font-medium text-ink-600" title="Jumlah kunjungan hari itu">Jml</th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ($M::DAYS as $d => $name): ?>
					<tr data-an-heat-day="<?= $d ?>">
						<th scope="row" class="pr-2 text-left font-medium text-ink-700"><abbr title="<?= $name ?>" class="no-underline"><?= mb_substr($name, 0, 3) ?></abbr></th>
						<?php foreach ($peta['jam'] as $h): $cell = $peta['sel'][$d][$h] ?? array('n' => 0, 'beli' => 0);
							$conv = $M::pct_of($cell['beli'], $cell['n']);
							$tip  = $name.' '.sprintf('%02d.00', $h).': '.$cell['n'].' kunjungan'.($cell['n'] ? ', '.$conv.'% membeli' : ''); ?>
							<td class="p-0"><span class="grid h-11 w-full place-items-center rounded tabular mouse:lg:h-9 <?= $level($cell['n']) ?>" title="<?= $tip ?>"
								data-an-heat="<?= $d.'-'.$h ?>"><span aria-hidden="true"><?= $cell['n'] ?: '' ?></span><span class="sr-only"><?= $tip ?></span></span></td>
						<?php endforeach; ?>
						<td class="text-right font-semibold tabular text-ink-900" data-an-heat-total="<?= $d ?>"><?= angka(isset($peta['hari'][$d]) ? $peta['hari'][$d]['n'] : 0) ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<p class="mt-3 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-ink-600"><span aria-hidden="true" class="flex items-center gap-2">Sepi
			<span class="h-3 w-5 rounded-sm bg-brand-pink-100"></span><span class="h-3 w-5 rounded-sm bg-brand-pink-200"></span>
			<span class="h-3 w-5 rounded-sm bg-brand-pink-400"></span><span class="h-3 w-5 rounded-sm bg-accent"></span> Ramai</span>
			<span class="whitespace-nowrap">· tertinggi <?= angka($peta['max']) ?> kunjungan per jam</span>
			<?php if ($peta['luar']): ?><span class="ml-auto" data-an-heat-out="<?= $peta['luar'] ?>"><?= angka($peta['luar']) ?> kunjungan tercatat di luar
				<?= sprintf('%02d.00–%02d.59', $from, $to) ?> tidak ditampilkan</span><?php endif; ?></p>
	</div>
	<?php endif; ?>
</section>
