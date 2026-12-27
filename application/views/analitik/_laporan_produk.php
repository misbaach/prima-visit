<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Kartu "Produk teratas" (Laporan Analitik, PR 3): 5 barang terbanyak terjual di kanal terpilih, batang bertumpuk per kanal (panjang
 * relatif terhadap barang teratas). Variabel: $items (Sales_channel_model::top_items), $chs, $dot, $color
 */
$top = $items ? max(1, $items[0]['qty']) : 1;
$qty = function ($v) { return angka(round($v, 2)); };
?>
<section class="<?= UI_CARD ?> min-w-0" aria-labelledby="al-items-title" data-al-items>
	<div class="border-b border-line-200 px-5 py-4">
		<h2 id="al-items-title" class="text-base font-semibold text-ink-900">Produk teratas</h2>
		<p class="text-sm text-ink-600">Barang terjual · <?= html_escape(implode(', ', array_map('Sales_channel::label', $chs))) ?></p>
	</div>
	<?php if ( ! $items): ?>
		<?= empty_state('Belum ada barang terjual', 'Tidak ada penjualan di kanal terpilih pada periode ini.', 'cube') ?>
	<?php else: ?>
		<ol class="divide-y divide-line-100">
			<?php foreach ($items as $i => $it): ?>
				<li class="flex gap-3 px-5 py-3" data-al-item="<?= html_escape($it['k']) ?>">
					<span class="w-5 shrink-0 text-sm tabular text-ink-600"><?= $i + 1 ?></span>
					<div class="min-w-0 flex-1">
						<div class="flex items-baseline justify-between gap-3">
							<p class="min-w-0 truncate font-medium text-ink-900" title="<?= html_escape($it['nama']) ?>"><?= html_escape(nama_ringkas($it['nama'])) ?></p>
							<span class="whitespace-nowrap font-semibold tabular text-ink-900" data-al-item-qty><?= $qty($it['qty']) ?></span>
						</div>
						<span class="mt-2 flex h-2 gap-0.5 overflow-hidden rounded-full" style="width: <?= round($it['qty'] * 100 / $top, 1) ?>%"
							aria-hidden="true"><?php foreach ($it['per'] as $c => $n): if ($n <= 0) continue; ?>
							<span class="<?= $color[$c] ?>" style="flex: <?= $n ?> 1 0%" title="<?= Sales_channel::label($c).' '.$qty($n) ?>"></span><?php endforeach; ?></span>
						<?php if (count($chs) > 1): ?>
							<p class="mt-1 text-xs text-ink-600" data-al-item-per><?= implode(' · ', array_map(function ($c, $n) use ($qty) {
								return Sales_channel::label($c).' '.$qty($n); }, array_keys($it['per']), $it['per'])) ?></p>
						<?php endif; ?>
					</div>
				</li>
			<?php endforeach; ?>
		</ol>
		<?php if (count($chs) > 1): ?>
			<p class="flex flex-wrap gap-x-4 gap-y-1 border-t border-line-200 px-5 py-3 text-xs text-ink-600">
				<?php foreach ($chs as $c): ?><span class="inline-flex items-center gap-1.5"><?= $dot($c) ?><?= Sales_channel::label($c) ?></span><?php endforeach; ?>
			</p>
		<?php endif; ?>
	<?php endif; ?>
</section>
