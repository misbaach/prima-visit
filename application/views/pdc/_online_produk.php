<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * 5 produk terlaris online, Laporan Pembeli Online: nilai, pcs per platform, pcs kasir toko fisik (kode barang sama) & porsi online.
 * Variabel: $items (Online_analytics_model::top_items), $f (kanal).
 */
$qty = function ($v) { return angka(round($v, 2)); };
?>
<section class="<?= UI_CARD ?> min-w-0 min-[1400px]:col-span-3" aria-labelledby="online-an-items-title" data-online-an-items>
	<div class="border-b border-line-200 px-5 py-4">
		<h2 id="online-an-items-title" class="text-base font-semibold text-ink-900">5 produk terlaris online</h2>
		<p class="text-sm text-ink-600">Urut nilai penjualan di periode ini, dibanding pcs di kasir toko fisik (kode barang sama).</p>
	</div>
	<?php if ( ! $items): ?>
		<?= empty_state('Belum ada produk terjual', 'Tidak ada pesanan online di periode ini.', 'cube') ?>
	<?php else: ?>
		<div class="<?= UI_TABLE_WRAP ?>">
			<table data-cards class="min-w-full divide-y divide-line-100 text-sm">
				<thead class="bg-paper">
					<tr>
						<th scope="col" data-card="title" class="<?= UI_TH ?>">Produk</th>
						<th scope="col" class="<?= UI_TH ?> text-right">Omzet</th>
						<th scope="col" class="<?= UI_TH ?> text-right">Pcs online</th>
						<th scope="col" class="<?= UI_TH ?> text-right">Toko fisik</th>
						<th scope="col" class="<?= UI_TH ?>">Porsi online</th>
					</tr>
				</thead>
				<tbody class="divide-y divide-line-100">
					<?php foreach ($items as $i => $it): $all = $it['toko'] === NULL ? 0 : $it['qty'] + $it['toko'];
						$share = $all ? round($it['qty'] * 100 / $all) : NULL; ?>
						<tr class="hover:bg-paper" data-online-an-item="<?= html_escape($it['k']) ?>">
							<td class="<?= UI_TD ?> min-w-[12rem]">
								<span class="mr-2 inline-block w-4 text-right font-semibold tabular text-ink-500"><?= $i + 1 ?></span><span
									class="font-medium text-ink-900"><?= html_escape(nama_ringkas($it['nama'])) ?></span></td>
							<td class="<?= UI_TD ?> whitespace-nowrap text-right font-semibold tabular text-ink-900" title="<?= rupiah($it['nilai']) ?>"><?= rupiah_singkat($it['nilai']) ?></td>
							<td class="<?= UI_TD ?> text-right tabular" data-online-an-item-qty><?= $qty($it['qty']) ?> pcs
								<?php if ($f['kanal'] === ''): ?><span class="block whitespace-nowrap text-xs text-ink-600">Shopee <?= $qty($it['shopee']) ?> · Tokopedia <?= $qty($it['tokopedia']) ?></span><?php endif; ?></td>
							<td class="<?= UI_TD ?> whitespace-nowrap text-right tabular" data-online-an-item-pos><?= $it['toko'] === NULL
								? '<span class="text-xs text-ink-600">tanpa kode barang</span>' : $qty($it['toko']).' pcs' ?></td>
							<td class="<?= UI_TD ?> min-w-[8rem]" data-online-an-item-share>
								<?php if ($share === NULL): ?><span class="text-ink-500">—</span>
								<?php else: ?><span class="flex items-center gap-2"><span class="h-1.5 flex-1 overflow-hidden rounded-full bg-line-100" aria-hidden="true">
									<span class="block h-full rounded-full bg-viz-series" style="width: <?= max(2, $share) ?>%"></span></span>
									<span class="w-10 shrink-0 whitespace-nowrap text-right tabular text-ink-900"><?= $share ?>%</span></span><?php endif; ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
	<?php endif; ?>
</section>
