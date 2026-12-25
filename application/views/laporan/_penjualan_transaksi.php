<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Tab Transaksi Laporan Penjualan: LogBook yang membeli (terbaru dulu, maks. Laporan::TRX_LIMIT); klik baris → produk yang dibeli
 * (assets/js/laporan-penjualan.js). HP: tanggal, toko, BA & unit digabung ke sel customer/omzet; tautan LogBook pindah ke rincian.
 * Variabel: $trx (id, tanggal, jam, customer, store_id, toko, ba_id, ba, unit, omzet, items), $kpi, $can_logbook
 */
$foot = 'border-t border-line-300 bg-paper px-4 py-3 xl:sticky xl:bottom-0';
$more = $kpi['trx'] - count($trx);
$logbook_url = function ($t) {
	return site_url('logbook').'?'.http_build_query(array('dari' => $t['tanggal'], 'sampai' => $t['tanggal'], 'toko' => $t['store_id'], 'ba' => $t['ba_id']));
};
?>
<div class="<?= UI_TABLE_WRAP ?> print:max-h-none print:overflow-visible" tabindex="0" role="region" aria-label="Transaksi penjualan">
	<table class="min-w-full text-sm" data-sales-trx>
		<thead>
			<tr>
				<th scope="col" class="<?= UI_TH ?> max-md:hidden">Tanggal</th>
				<th scope="col" class="<?= UI_TH ?>">Customer</th>
				<th scope="col" class="<?= UI_TH ?> max-md:hidden">Toko</th>
				<th scope="col" class="<?= UI_TH ?> max-md:hidden">BA</th>
				<th scope="col" class="<?= UI_TH ?> max-md:hidden">LogBook</th>
				<th scope="col" class="<?= UI_TH ?> text-right max-md:hidden">Unit</th>
				<th scope="col" class="<?= UI_TH ?> text-right">Omzet</th>
				<th scope="col" class="<?= UI_TH ?> w-12"><span class="sr-only">Rincian</span></th>
			</tr>
		</thead>
		<tbody>
			<?php foreach ($trx as $t): $when = tanggal_indo($t['tanggal'], 'short'); $clock = Sales_presenter::clock($t['jam']); $n = count($t['items']); ?>
				<tr class="cursor-pointer border-t border-line-100 text-ink-900 first:border-t-0 hover:bg-paper" data-trx="<?= $t['id'] ?>">
					<td class="<?= UI_TD ?> whitespace-nowrap max-md:hidden"><span class="block font-medium"><?= $when ?></span><span class="text-xs tabular text-ink-600"><?= $clock ?></span></td>
					<td class="<?= UI_TD ?>">
						<span class="block font-medium"><?= html_escape($t['customer']) ?></span>
						<span class="text-xs text-ink-600 max-md:hidden"><?= $n ?> produk</span>
						<span class="text-xs text-ink-600 md:hidden"><?= $when.($clock ? ', '.$clock : '') ?> · <?= html_escape($t['toko']) ?> · <?= html_escape($t['ba']) ?></span>
					</td>
					<td class="<?= UI_TD ?> max-md:hidden"><?= html_escape($t['toko']) ?></td>
					<td class="<?= UI_TD ?> max-md:hidden"><?= html_escape($t['ba']) ?></td>
					<td class="<?= UI_TD ?> max-md:hidden">
						<?php if ($can_logbook): ?><a href="<?= $logbook_url($t) ?>" class="font-medium text-accent-strong underline-offset-2 hover:underline" data-trx-logbook>#<?= $t['id'] ?></a>
						<?php else: ?><span class="text-ink-600">#<?= $t['id'] ?></span><?php endif; ?>
					</td>
					<td class="<?= UI_TD ?> text-right tabular max-md:hidden"><?= angka($t['unit']) ?></td>
					<td class="<?= UI_TD ?> whitespace-nowrap text-right">
						<span class="block font-semibold tabular" title="<?= rupiah($t['omzet']) ?>"><?= rupiah_singkat($t['omzet']) ?></span>
						<span class="text-xs tabular text-ink-600 md:hidden"><?= angka($t['unit']) ?> unit</span>
					</td>
					<td class="py-1 pr-2 text-right">
						<button type="button" class="<?= UI_ICON_BTN ?>" aria-expanded="false" aria-controls="trx-<?= $t['id'] ?>-items" data-trx-toggle>
							<?= icon('chevron-down', 'h-4 w-4 transition-transform') ?><span class="sr-only">Produk transaksi #<?= $t['id'] ?></span>
						</button>
					</td>
				</tr>
				<tr id="trx-<?= $t['id'] ?>-items" class="hidden bg-paper" data-trx-items>
					<td colspan="8" class="px-4 pb-4 pt-1">
						<table class="w-full text-sm md:ml-auto md:max-w-2xl">
							<caption class="sr-only">Produk transaksi #<?= $t['id'] ?></caption>
							<thead class="text-xs text-ink-600">
								<tr><th scope="col" class="py-1.5 text-left font-medium">Produk</th><th scope="col" class="py-1.5 text-right font-medium max-md:hidden">Unit</th><th scope="col" class="py-1.5 text-right font-medium">Subtotal</th></tr>
							</thead>
							<tbody class="divide-y divide-line-200">
								<?php foreach ($t['items'] as $it): ?>
									<tr>
										<td class="py-1.5 pr-3 text-ink-900"><span class="tabular text-ink-600 md:hidden"><?= angka($it['unit']) ?>×</span> <?= html_escape($it['nama']) ?></td>
										<td class="py-1.5 text-right tabular max-md:hidden"><?= angka($it['unit']) ?></td>
										<td class="whitespace-nowrap py-1.5 pl-3 text-right tabular"><?= rupiah($it['subtotal']) ?></td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
						<?php if ($can_logbook): ?><a href="<?= $logbook_url($t) ?>" class="mt-2 inline-flex min-h-11 items-center gap-1 text-sm font-medium text-accent-strong md:hidden">Buka LogBook #<?= $t['id'] ?> <?= icon('chevron-right', 'h-4 w-4') ?></a><?php endif; ?>
					</td>
				</tr>
			<?php endforeach; ?>
			<?php if ( ! $trx): ?>
				<tr><td colspan="8" class="px-4 py-8 text-center text-ink-600">Belum ada transaksi pada periode ini.</td></tr>
			<?php endif; ?>
		</tbody>
		<?php if ($trx): ?>
		<tfoot class="font-semibold text-ink-900" data-sales-total>
			<tr>
				<th scope="row" class="<?= $foot ?> text-left max-md:hidden">Total</th>
				<td class="<?= $foot ?>"><span class="md:hidden">Total </span><?= angka($kpi['trx']) ?> transaksi · <?= angka($kpi['customer']) ?> customer</td>
				<td class="<?= $foot ?> max-md:hidden" colspan="3"></td>
				<td class="<?= $foot ?> text-right tabular max-md:hidden"><?= angka($kpi['unit']) ?></td>
				<td class="<?= $foot ?> whitespace-nowrap text-right tabular" title="<?= rupiah($kpi['omzet']) ?>"><?= rupiah_singkat($kpi['omzet']) ?></td>
				<td class="<?= $foot ?>"></td>
			</tr>
		</tfoot>
		<?php endif; ?>
	</table>
</div>
<?php if ($more > 0): ?>
	<p class="border-t border-line-200 px-5 py-3 text-sm text-ink-600" data-trx-more>Menampilkan <?= angka(count($trx)) ?> transaksi terbaru dari <?= angka($kpi['trx']) ?>. Semua transaksi ada di Ekspor Excel.</p>
<?php endif; ?>
