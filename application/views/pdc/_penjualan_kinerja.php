<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Kinerja per penjual di halaman Penjualan PDC & tab Toko & tim Analitik (migrasi 078; revisi UI 17 & 28 Des 2026: omzet periode di
 * kepala kartu, batang porsi). Variabel: $kinerja (Pdc_salesman_model::performance: rows, tanpa_penjual, belum_dibaca), $now (totals
 * periode), $period, $can_link (pdc.settings)
 * Kolom Follow up hanya tampil bila ada penjual yang sudah ditautkan ke akun.
 */
$rows  = $kinerja['rows'];
$none  = $kinerja['tanpa_penjual'];
$avg   = function (array $r) { return $r['transaksi'] ? $r['omzet'] / $r['transaksi'] : 0; };
$share = function (array $r) use ($now) { return $now['omzet'] > 0 ? (int) round($r['omzet'] / $now['omzet'] * 100) : 0; };
$unlinked = count(array_filter($rows, function ($r) { return ! $r['tertaut']; }));
$with_fu  = count($rows) > $unlinked;
$dash  = '<span class="text-ink-500">—</span>';
?>
<section id="kinerja" class="<?= UI_CARD ?> lg:col-span-3" aria-labelledby="pdc-perf-title" data-pdc-perf>
	<div class="flex flex-wrap items-start justify-between gap-3 border-b border-line-200 px-5 py-4">
		<div class="min-w-0 flex-1 basis-64">
			<h2 id="pdc-perf-title" class="text-base font-semibold text-ink-900">Kinerja per penjual</h2>
			<p class="text-sm text-ink-600">Penjual dipilih kasir di Jubelio · dibanding <?= rentang_tanggal($period['prev_dari'], $period['prev_sampai']) ?></p>
		</div>
		<div class="flex items-center gap-4">
			<p class="text-right" data-pdc-perf-total><span class="block text-lg font-semibold tabular text-ink-900" title="<?= rupiah($now['omzet']) ?>">
				<?= rupiah_singkat($now['omzet']) ?></span><span class="text-xs text-ink-600">omzet · <?= angka($now['transaksi']) ?> transaksi</span></p>
			<?php if ($can_link && ! $unlinked): ?>
				<a href="<?= site_url('pdc/penjual') ?>" class="<?= UI_BTN ?>" data-pdc-perf-link><?= icon('users', 'h-4 w-4') ?> Atur penjual</a>
			<?php endif; ?>
		</div>
	</div>
	<?php if ($unlinked): ?>
		<div class="mx-5 mt-4 flex flex-wrap items-center justify-between gap-3 rounded-lg border border-amber-200 bg-amber-100/70 px-4 py-3 text-sm text-ink-900" data-pdc-perf-unlinked="<?= $unlinked ?>">
			<p class="flex min-w-0 flex-1 basis-64 items-start gap-2.5"><?= icon('warning', 'mt-0.5 h-4 w-4 shrink-0 text-amber-700') ?>
				<span><?= angka($unlinked) ?> penjual belum ditautkan ke akun, sehingga follow up belum terhitung.</span></p>
			<?php if ($can_link): ?>
				<a href="<?= site_url('pdc/penjual') ?>" class="<?= UI_BTN_ACCENT_OUTLINE ?>" data-pdc-perf-link>Tautkan akun</a>
			<?php endif; ?>
		</div>
	<?php endif; ?>
	<?php if ( ! $rows && ! $none): ?>
		<?= empty_state('Belum ada data', 'Tidak ada transaksi atau follow up di periode ini.', 'users') ?>
	<?php else: ?>
	<div class="<?= UI_TABLE_WRAP ?> <?= $unlinked ? 'mt-2' : '' ?>">
		<table data-cards class="min-w-full divide-y divide-line-100 text-sm">
			<thead class="bg-paper">
				<tr>
					<th scope="col" data-card="title" class="<?= UI_TH ?>">Penjual</th>
					<th scope="col" class="<?= UI_TH ?>">Omzet &amp; porsi</th>
					<th scope="col" class="<?= UI_TH ?> text-right">vs lalu</th>
					<th scope="col" class="<?= UI_TH ?> text-right">Transaksi</th>
					<th scope="col" class="<?= UI_TH ?> text-right">Rata-rata</th>
					<th scope="col" class="<?= UI_TH ?> text-right">Pelanggan</th>
					<?php if ($with_fu): ?><th scope="col" class="<?= UI_TH ?> text-right">Follow up</th><?php endif; ?>
				</tr>
			</thead>
			<tbody class="divide-y divide-line-100">
				<?php foreach (array_merge($rows, $none ? array($none) : array()) as $r): $blank = $r['pk'] === '-'; ?>
					<tr class="<?= $blank ? 'bg-paper' : '' ?>" data-pdc-perf-row="<?= html_escape($r['pk']) ?>">
						<td class="<?= UI_TD ?>">
							<span class="font-medium <?= $blank ? 'text-ink-700' : 'text-ink-900' ?>"><?= html_escape($r['nama']) ?></span>
							<?php if ($blank): ?>
								<p class="text-xs text-ink-600">kasir tidak memilih penjual</p>
							<?php elseif ($r['tertaut']): ?>
								<p class="text-xs text-ink-600"><?= $r['jubelio'] ? 'Jubelio: '.html_escape(implode(', ', $r['jubelio'])) : 'Belum ada penjual Jubelio' ?></p>
							<?php endif; ?>
						</td>
						<td class="<?= UI_TD ?> whitespace-nowrap tabular"><span class="flex items-center justify-end gap-3 xl:justify-start">
							<span class="w-20 text-right font-semibold text-ink-900" title="<?= rupiah($r['omzet']) ?>" data-pdc-perf-omzet><?= $r['omzet'] || $r['prev'] ? rupiah_singkat($r['omzet']) : $dash ?></span>
							<span class="hidden h-2 w-40 overflow-hidden rounded-full bg-line-100 xl:block" aria-hidden="true"><span class="block h-full rounded-full <?= $blank ? 'bg-line-500' : 'bg-brand-mint-400' ?>"
								style="width: <?= $share($r) ?>%"></span></span>
							<span class="w-10 text-right text-ink-700" data-pdc-perf-share><?= $r['omzet'] ? $share($r).'%' : $dash ?></span></span></td>
						<td class="<?= UI_TD ?> whitespace-nowrap text-right tabular" data-pdc-perf-change><?= $r['prev'] > 0 ? trend_persen($r['omzet'], $r['prev'], 'panah') : $dash ?></td>
						<td class="<?= UI_TD ?> text-right tabular text-ink-900" data-pdc-perf-trx><?= angka($r['transaksi']) ?></td>
						<td class="<?= UI_TD ?> whitespace-nowrap text-right tabular text-ink-900" title="<?= rupiah($avg($r)) ?>"><?= $r['transaksi'] ? rupiah_singkat($avg($r)) : $dash ?></td>
						<td class="<?= UI_TD ?> whitespace-nowrap text-right tabular text-ink-900" data-pdc-perf-customer>
							<b class="font-semibold"><?= angka($r['customer']) ?></b> <span class="text-ink-600">· <?= angka($r['baru']) ?> baru</span></td>
						<?php if ($with_fu): ?>
							<td class="<?= UI_TD ?> whitespace-nowrap text-right tabular" data-pdc-perf-fu>
								<?php if ($r['tertaut']): ?>
									<p class="text-ink-900"><?= angka($r['terkirim']) ?> terkirim</p>
									<p class="text-xs text-ink-600"><?= angka($r['membeli']) ?> membeli</p>
								<?php else: ?><?= $dash ?><?php endif; ?>
							</td>
						<?php endif; ?>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	</div>
	<?php endif; ?>
	<p class="border-t border-line-200 px-5 py-3 text-xs text-ink-600">
		Porsi = bagian dari omzet periode · vs lalu = dibanding periode sebelumnya · Pelanggan baru = belanja pertamanya di Primaderma Center
		dilayani penjual itu<?= $with_fu ? ' · Follow up = ditandai terkirim oleh akunnya di periode ini' : '' ?>.
		<?php if ($kinerja['belum_dibaca']): ?>
			<span class="font-medium text-ink-900" data-pdc-perf-unread><?= angka($kinerja['belum_dibaca']) ?> transaksi periode ini belum dibaca penjualnya</span>
			— disusul bertahap tiap sinkron Jubelio, sementara masuk <em>Tanpa penjual</em>.
		<?php endif; ?>
	</p>
</section>
