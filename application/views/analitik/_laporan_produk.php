<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Kartu "Produk teratas" (Laporan Analitik, PR 3; revisi UI R4: nomor peringkat, angka di kanan, tautan ke tab Produk): 5 barang
 * terbanyak terjual di kanal terpilih, batang bertumpuk per kanal (panjang relatif terhadap barang teratas). Variabel: $items
 * (Sales_channel_model::top_items), $chs, $dot, $color, $all (semua kanal terpilih), $more (alamat tab Produk | '' tanpa tab)
 */
$top = $items ? max(1, $items[0]['qty']) : 1;
$qty = function ($v) { return angka(round($v, 2)); };
?>
<section class="<?= UI_CARD ?> min-w-0" aria-labelledby="al-items-title" data-al-items>
	<div class="flex items-start justify-between gap-3 border-b border-line-200 px-5 py-4">
		<div class="min-w-0">
			<h2 id="al-items-title" class="text-base font-semibold text-ink-900">Produk teratas</h2>
			<p class="text-sm text-ink-600">Barang terjual · <?= $all ? 'semua kanal' : html_escape(implode(', ', array_map('Sales_channel::label', $chs))) ?></p>
		</div>
		<?php if ($more): ?><a href="<?= html_escape($more) ?>" class="flex min-h-11 shrink-0 items-center gap-0.5 text-sm font-semibold text-accent-strong
			hover:underline mouse:lg:min-h-0 print:hidden" data-al-items-more>Lihat tab Produk<?= icon('chevron-right', 'h-4 w-4') ?></a><?php endif; ?>
	</div>
	<?php if ( ! $items): ?>
		<?= empty_state('Belum ada barang terjual', 'Tidak ada penjualan di kanal terpilih pada periode ini.', 'cube') ?>
	<?php else: ?>
		<ol class="divide-y divide-line-100">
			<?php foreach ($items as $i => $it): ?>
				<li class="flex items-center gap-3 px-5 py-3" data-al-item="<?= html_escape($it['k']) ?>">
					<span class="grid h-7 w-7 shrink-0 place-items-center rounded-md text-sm font-semibold tabular <?= $i ? 'bg-line-100 text-ink-700'
						: 'bg-accent text-white' ?>"><?= $i + 1 ?></span>
					<div class="min-w-0 flex-1">
						<p class="truncate font-medium text-ink-900" title="<?= html_escape($it['nama']) ?>"><?= html_escape(nama_ringkas($it['nama'])) ?></p>
						<span class="mt-1.5 flex h-2 gap-0.5 overflow-hidden rounded-full" style="width: <?= round($it['qty'] * 100 / $top, 1) ?>%"
							aria-hidden="true"><?php foreach ($it['per'] as $c => $n): if ($n <= 0) continue; ?>
							<span class="<?= $color[$c] ?>" style="flex: <?= $n ?> 1 0%" title="<?= Sales_channel::label($c).' '.$qty($n) ?>"></span><?php endforeach; ?></span>
						<?php if (count($chs) > 1): ?>
							<p class="mt-1 text-xs text-ink-600" data-al-item-per><?= implode(' · ', array_map(function ($c, $n) use ($qty) {
								return Sales_channel::label($c).' '.$qty($n); }, array_keys($it['per']), $it['per'])) ?></p>
						<?php endif; ?>
					</div>
					<span class="w-14 shrink-0 text-right text-lg font-semibold tabular text-ink-900" data-al-item-qty><?= $qty($it['qty']) ?></span>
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
