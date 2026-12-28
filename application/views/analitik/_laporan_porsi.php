<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Kartu "Dari mana penjualan datang" (Laporan Analitik, ≥ 2 kanal): porsi barang terjual per kanal + perubahan dibanding periode lalu;
 * nama kanal membuka Laporan berfilter kanal itu. Variabel: $chs, $now, $prev, $dot, $color, $url
 */
$total  = max(1, $now['barang']);
$source = array('retail' => 'LogBook BA', 'pdc' => 'kasir Jubelio', 'shopee' => 'pesanan online', 'tokopedia' => 'pesanan online');
$pct    = function ($n) use ($total) { return round($n * 100 / $total); };
$groups = Sales_channel::groups($chs);
$qty    = function (array $only) use ($now) { return array_sum(array_map(function ($c) use ($now) { return $now['per'][$c]['barang']; }, $only)); };
$row    = 'grid grid-cols-[minmax(0,1fr)_auto_2.75rem_4.75rem] items-center gap-x-3';
$fresh  = FALSE;
?>
<section class="<?= UI_CARD ?> p-5" aria-labelledby="al-share-title" data-al-share>
	<h2 id="al-share-title" class="text-base font-semibold text-ink-900">Dari mana penjualan datang</h2>
	<p class="mt-0.5 text-sm text-ink-600">Barang terjual per kanal · dibanding periode lalu</p>
	<div class="mt-4 flex h-4 gap-0.5 overflow-hidden rounded bg-line-100" aria-hidden="true">
		<?php foreach ($chs as $c): if ($now['per'][$c]['barang'] <= 0) continue; ?>
			<span class="<?= $color[$c] ?>" style="width:<?= round($now['per'][$c]['barang'] * 100 / $total, 1) ?>%"></span>
		<?php endforeach; ?>
	</div>
	<?php if (count($groups) > 1): ?>
		<div class="mt-1.5 flex justify-between text-xs text-ink-600" data-al-share-groups>
			<?php foreach ($groups as $g): ?>
				<span><?= $g === 'online' ? 'Online' : 'Offline' ?> <b class="font-semibold tabular text-ink-900"
					data-al-share-group="<?= $g ?>"><?= $pct($qty(array_intersect($chs, Sales_channel::of_group($g)))) ?>%</b></span>
			<?php endforeach; ?>
		</div>
	<?php endif; ?>
	<div class="<?= $row ?> mt-4 border-b border-line-200 pb-2 text-[11px] font-semibold uppercase tracking-wide text-ink-500"
		aria-hidden="true">
		<span>Kanal</span><span class="text-right">Barang</span><span class="text-right">Porsi</span><span class="text-right">vs lalu</span>
	</div>
	<ul class="divide-y divide-line-100">
		<?php foreach ($chs as $c): $n = $now['per'][$c]['barang']; $p = $prev['per'][$c]['barang']; $fresh = $fresh || $p <= 0; ?>
			<li class="<?= $row ?> relative min-h-11 py-2 text-sm hover:bg-paper" data-al-share-row="<?= $c ?>">
				<span class="flex min-w-0 items-center gap-2.5"><?= $dot($c) ?><span class="min-w-0">
					<a href="<?= html_escape($url($c)) ?>" class="block truncate font-medium text-ink-900 after:absolute after:inset-0 hover:underline"
						data-al-share-link><?= html_escape(Sales_channel::label($c)) ?></a>
					<span class="block truncate text-xs text-ink-500"><?= $source[$c] ?></span></span></span>
				<span class="text-right font-semibold tabular text-ink-900" data-al-share-qty><?= angka($n) ?></span>
				<span class="text-right tabular text-ink-600" data-al-share-pct><?= $now['barang'] > 0 ? $pct($n) : 0 ?>%</span>
				<span class="whitespace-nowrap text-right"><?= $p > 0 ? trend_persen($n, $p, 'chip')
					: '<span class="text-ink-500" data-trend="baru" title="Belum ada penjualan di periode lalu">—</span>' ?></span>
			</li>
		<?php endforeach; ?>
	</ul>
	<p class="mt-3 text-xs text-ink-500"><span class="print:hidden">Klik kanal untuk melihat rinciannya.</span><?= $fresh ? ' — = belum ada penjualan di periode lalu.' : '' ?>
	</p>
</section>
