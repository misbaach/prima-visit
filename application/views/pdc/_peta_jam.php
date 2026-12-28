<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Peta panas hari × jam (tab Transaksi & tab Online Analitik PDC). Warna menurut jumlah dibanding sel teramai di peta yang sama.
 * Variabel: $heat (cells [hari 1–7][jam] => n, hours, max), $unit ('transaksi' | 'pesanan'), $name (awalan atribut data:
 * data-<name>-heatmap di tabel, data-<name>-heat="<hari>-<jam>" di sel berisi), $label (nama wilayah untuk pembaca layar),
 * $href (callable(hari, jam) → URL saringan, atau NULL bila sel bukan tautan). $heat['luar'] (hari => n, Sales_channel_model::open_grid)
 * menambah kolom Luar = di luar jam buka, bergaris putus & di luar skala warna.
 */
$link  = ! empty($href);
$luar  = isset($heat['luar']) ? $heat['luar'] : NULL;
$total = array_sum(array_map('array_sum', $heat['cells'])) + ($luar ? array_sum($luar) : 0);
$level = function ($n) use ($heat, $link) {
	if ( ! $n) return 'bg-line-100 text-ink-500';
	$r = $n / max(1, $heat['max']);
	if ($r > 0.75) return 'bg-accent font-semibold text-white'.($link ? ' hover:bg-accent-strong' : '');
	if ($r > 0.5) return 'bg-brand-pink-400 font-semibold text-ink-900'.($link ? ' hover:bg-brand-pink-500' : '');
	return ($r > 0.25 ? 'bg-brand-pink-200' : 'bg-brand-pink-100').' text-ink-900'.($link ? ' hover:bg-brand-pink-300' : '');
};
$box = 'grid h-11 w-full place-items-center rounded tabular transition-colors mouse:lg:h-9';
?>
<div class="scrollbar-thin overflow-x-auto px-4 pb-4 pt-3" tabindex="0" role="region" aria-label="<?= html_escape($label) ?>">
	<table class="w-full min-w-[30rem] table-fixed border-separate border-spacing-1 text-xs mouse:lg:min-w-0" data-<?= $name ?>-heatmap="<?= $heat['max'] ?>">
		<caption class="sr-only">Jumlah <?= $unit ?> per hari (baris) dan jam (kolom)</caption>
		<thead>
			<tr>
				<th scope="col" class="w-10"><span class="sr-only">Hari</span></th>
				<?php foreach ($heat['hours'] as $h): ?><th scope="col" class="px-0.5 pb-1 text-center font-medium tabular text-ink-600"><?= sprintf('%02d', $h) ?></th><?php endforeach; ?>
				<?php if ($luar): ?><th scope="col" class="w-10 px-0.5 pb-1 text-center font-medium text-amber-800" title="Di luar jam buka toko">Luar</th><?php endif; ?>
			</tr>
		</thead>
		<tbody>
			<?php foreach (Pdc_order_filter::DAYS as $d => $day): ?>
				<tr>
					<th scope="row" class="pr-2 text-left font-medium text-ink-700"><abbr title="<?= $day ?>" class="no-underline"><?= mb_substr($day, 0, 3) ?></abbr></th>
					<?php foreach ($heat['hours'] as $h): $n = isset($heat['cells'][$d][$h]) ? $heat['cells'][$d][$h] : 0;
						$aria = $day.' '.Pdc_order_filter::hours_label((string) $h, (string) $h).': '.$n.' '.$unit; ?>
						<td class="p-0">
							<?php if ($n && $link): ?>
								<a href="<?= $href($d, $h) ?>" class="<?= $box ?> <?= $level($n) ?>" aria-label="<?= $aria ?>" title="<?= $aria ?>"
									data-<?= $name ?>-heat="<?= $d.'-'.$h ?>"><?= $n ?></a>
							<?php elseif ($n): ?>
								<span class="<?= $box ?> <?= $level($n) ?>" title="<?= $aria ?>" data-<?= $name ?>-heat="<?= $d.'-'.$h ?>"><span aria-hidden="true"><?= $n ?></span><span class="sr-only"><?= $aria ?></span></span>
							<?php else: ?>
								<span class="block h-11 w-full rounded mouse:lg:h-9 <?= $level(0) ?>" title="<?= $aria ?>"><span class="sr-only"><?= $aria ?></span></span>
							<?php endif; ?>
						</td>
					<?php endforeach; ?>
					<?php if ($luar): $aria = $day.' di luar jam buka: '.$luar[$d].' '.$unit; ?>
						<td class="p-0"><span class="<?= $box ?> border border-dashed <?= $luar[$d] ? 'border-amber-400 bg-amber-50 font-semibold text-amber-800' : 'border-line-300 text-ink-500' ?>"
							title="<?= $aria ?>" data-<?= $name ?>-luar="<?= $d ?>"><span aria-hidden="true"><?= $luar[$d] ?: '' ?></span><span class="sr-only"><?= $aria ?></span></span></td>
					<?php endif; ?>
				</tr>
			<?php endforeach; ?>
		</tbody>
	</table>
	<p class="mt-3 flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-ink-600" aria-hidden="true">Sepi
		<span class="h-3 w-5 rounded-sm bg-brand-pink-100"></span><span class="h-3 w-5 rounded-sm bg-brand-pink-200"></span>
		<span class="h-3 w-5 rounded-sm bg-brand-pink-400"></span><span class="h-3 w-5 rounded-sm bg-accent"></span> Ramai
		<span class="ml-2 whitespace-nowrap">· tertinggi <?= angka($heat['max']) ?> <?= $unit ?> per jam</span>
		<span class="ml-auto whitespace-nowrap font-medium tabular text-ink-900" data-<?= $name ?>-total><?= angka($total) ?> <?= $unit ?></span></p>
</div>
