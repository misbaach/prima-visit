<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Kartu "Dari mana penjualan datang" (Laporan Analitik, ≥ 2 kanal): porsi barang terjual per kanal + perubahan dibanding periode lalu.
 * Variabel: $chs, $now, $prev, $dot, $color
 */
$total = max(1, $now['barang']);
?>
<section class="<?= UI_CARD ?> p-5" aria-labelledby="al-share-title" data-al-share>
	<h2 id="al-share-title" class="text-base font-semibold text-ink-900">Dari mana penjualan datang</h2>
	<p class="mt-0.5 text-sm text-ink-600">Barang terjual per kanal · dibanding periode sebelumnya</p>
	<div class="mt-4 flex h-3 gap-0.5 overflow-hidden rounded-full bg-line-100" aria-hidden="true">
		<?php foreach ($chs as $c): if ($now['per'][$c]['barang'] <= 0) continue; ?>
			<span class="<?= $color[$c] ?>" style="width:<?= round($now['per'][$c]['barang'] * 100 / $total, 1) ?>%"></span>
		<?php endforeach; ?>
	</div>
	<ul class="mt-3 divide-y divide-line-100">
		<?php foreach ($chs as $c): $n = $now['per'][$c]['barang']; ?>
			<li class="flex items-center gap-3 py-2.5 text-sm" data-al-share-row="<?= $c ?>">
				<?= $dot($c) ?><span class="min-w-0 truncate text-ink-900"><?= html_escape(Sales_channel::label($c)) ?></span>
				<span class="ml-auto font-semibold tabular text-ink-900" data-al-share-qty><?= angka($n) ?></span>
				<span class="w-12 text-right tabular text-ink-600" data-al-share-pct><?= $now['barang'] > 0 ? round($n * 100 / $total) : 0 ?>%</span>
				<span class="w-24 text-right"><?= trend_persen($n, $prev['per'][$c]['barang'], 'chip') ?></span>
			</li>
		<?php endforeach; ?>
	</ul>
</section>
