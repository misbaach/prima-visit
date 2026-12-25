<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Tab Per produk Laporan Penjualan: produk terjual urut omzet, porsi omzet (batang + %), produk jual aktif yang tidak terjual
 * (dibuka lewat "Lihat daftar"). Nama produk menautkan ke Analitik produk (rentang & saringan sama) bila ada izin performa.view.
 * HP: kolom No., Transaksi & Porsi disembunyikan — nomor, batang & porsi pindah ke sel produk.
 * Variabel: $products, $unsold (total, rows), $kpi, $analytics
 */
$total = array_sum(array_column($products, 'omzet'));
$top   = $products ? max(1, $products[0]['omzet']) : 1;
$foot  = 'border-t border-line-300 bg-paper px-4 py-3 xl:sticky xl:bottom-0';
$none  = count($unsold['rows']);
?>
<div class="<?= UI_TABLE_WRAP ?> print:max-h-none print:overflow-visible" tabindex="0" role="region" aria-label="Penjualan per produk">
	<table class="min-w-full text-sm" data-sales-products>
		<thead>
			<tr>
				<th scope="col" class="<?= UI_TH ?> w-12 text-right max-md:hidden">No.</th>
				<th scope="col" class="<?= UI_TH ?>">Produk</th>
				<th scope="col" class="<?= UI_TH ?> text-right">Unit</th>
				<th scope="col" class="<?= UI_TH ?> text-right max-md:hidden">Transaksi</th>
				<th scope="col" class="<?= UI_TH ?> text-right" aria-sort="descending">Omzet <span aria-hidden="true">↓</span></th>
				<th scope="col" class="<?= UI_TH ?> w-[26%] max-md:hidden">Porsi omzet</th>
			</tr>
		</thead>
		<tbody class="divide-y divide-line-100">
			<?php foreach ($products as $i => $p): $share = Sales_presenter::share($p['omzet'], $total); $w = round($p['omzet'] / $top * 100, 1); ?>
				<tr class="text-ink-900" data-sales-product="<?= $p['id'] ?>">
					<td class="<?= UI_TD ?> text-right tabular text-ink-600 max-md:hidden"><?= $i + 1 ?></td>
					<td class="<?= UI_TD ?> min-w-0">
						<span class="tabular text-ink-600 md:hidden"><?= $i + 1 ?>.</span>
						<?php if ($analytics): ?>
							<a href="<?= site_url('analitik/produk/'.$p['id']).'?'.http_build_query($analytics) ?>" class="font-medium underline-offset-2 hover:text-accent-strong hover:underline" data-sales-analytics><?= html_escape($p['nama']) ?></a>
						<?php else: ?><span class="font-medium"><?= html_escape($p['nama']) ?></span><?php endif; ?>
						<span class="block font-mono text-xs text-ink-600 max-md:hidden"><?= html_escape($p['kode']) ?></span>
						<span class="mt-1.5 flex items-center gap-2 md:hidden">
							<span class="h-1.5 flex-1 rounded-full bg-line-100" aria-hidden="true"><span class="block h-full rounded-full bg-viz-series" style="width: <?= $w ?>%"></span></span>
							<span class="shrink-0 text-xs tabular text-ink-600"><?= angka($share) ?>% omzet</span>
						</span>
					</td>
					<td class="<?= UI_TD ?> text-right tabular"><?= angka($p['unit']) ?></td>
					<td class="<?= UI_TD ?> text-right tabular max-md:hidden"><?= angka($p['trx']) ?></td>
					<td class="<?= UI_TD ?> whitespace-nowrap text-right font-semibold tabular" title="<?= rupiah($p['omzet']) ?>"><?= rupiah_singkat($p['omzet']) ?></td>
					<td class="<?= UI_TD ?> max-md:hidden">
						<div class="flex items-center gap-3">
							<div class="h-2 flex-1 rounded-full bg-line-100" aria-hidden="true"><div class="h-full rounded-full bg-viz-series" style="width: <?= $w ?>%"></div></div>
							<span class="w-10 shrink-0 text-right tabular text-ink-700" data-share><?= angka($share) ?>%</span>
						</div>
					</td>
				</tr>
			<?php endforeach; ?>
			<?php if ( ! $products): ?>
				<tr><td colspan="6" class="px-4 py-8 text-center text-ink-600">Belum ada produk terjual pada periode ini.</td></tr>
			<?php endif; ?>
			<?php if ($none): ?>
				<tr class="bg-brand-peach-50" data-sales-unsold>
					<td colspan="6" class="px-4">
						<details class="group">
							<summary class="flex min-h-11 cursor-pointer list-none items-center gap-2 py-2 text-ink-700 [&::-webkit-details-marker]:hidden">
								<?= icon('chevron-right', 'h-4 w-4 shrink-0 transition-transform group-open:rotate-90') ?>
								<span><span class="font-semibold tabular text-ink-900"><?= angka($none) ?></span> dari <?= angka($unsold['total']) ?> produk jual tidak terjual pada periode ini
									· <span class="font-medium text-accent-strong underline underline-offset-2"><span class="group-open:hidden">Lihat daftar</span><span class="hidden group-open:inline">Tutup daftar</span></span></span>
							</summary>
							<ul class="flex flex-wrap gap-1.5 pb-3 pl-6" data-sales-unsold-list>
								<?php foreach ($unsold['rows'] as $u): ?><li class="rounded-full border border-line-300 bg-white px-2.5 py-1 text-xs text-ink-700"><?= html_escape($u['nama']) ?></li><?php endforeach; ?>
							</ul>
						</details>
					</td>
				</tr>
			<?php endif; ?>
		</tbody>
		<?php if ($products): ?>
		<tfoot class="font-semibold text-ink-900" data-sales-total>
			<tr>
				<td class="<?= $foot ?> max-md:hidden"></td>
				<th scope="row" class="<?= $foot ?> text-left">Total <?= angka(count($products)) ?> produk terjual</th>
				<td class="<?= $foot ?> text-right tabular"><?= angka(array_sum(array_column($products, 'unit'))) ?></td>
				<td class="<?= $foot ?> text-right tabular max-md:hidden"><?= angka($kpi['trx']) ?></td>
				<td class="<?= $foot ?> whitespace-nowrap text-right tabular" title="<?= rupiah($total) ?>"><?= rupiah_singkat($total) ?></td>
				<td class="<?= $foot ?> text-right tabular max-md:hidden">100%</td>
			</tr>
		</tfoot>
		<?php endif; ?>
	</table>
</div>
