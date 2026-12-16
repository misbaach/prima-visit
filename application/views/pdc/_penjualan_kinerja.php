<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Kinerja per penjual di halaman Penjualan PDC (migrasi 078). Variabel: $kinerja (Pdc_salesman_model::performance: rows,
 * tanpa_penjual, belum_dibaca), $now (totals periode), $can_link (pdc.settings → tautan penjual)
 */
$rows = $kinerja['rows'];
$none = $kinerja['tanpa_penjual'];
$avg  = function (array $r) { return $r['transaksi'] ? $r['omzet'] / $r['transaksi'] : 0; };
$share = function (array $r) use ($now) { return $now['omzet'] > 0 ? (int) round($r['omzet'] / $now['omzet'] * 100) : 0; };
$link = $can_link ? '<a href="'.site_url('pdc/penjual').'" class="'.UI_BTN.'" data-pdc-perf-link>'.icon('users', 'h-4 w-4').' Atur penjual</a>' : '';
?>
<section id="kinerja" class="<?= UI_CARD ?> lg:col-span-3" aria-labelledby="pdc-perf-title" data-pdc-perf>
	<div class="flex flex-wrap items-start justify-between gap-3 border-b border-line-200 px-5 py-4">
		<div class="min-w-0 flex-1 basis-64">
			<h2 id="pdc-perf-title" class="text-base font-semibold text-ink-900">Kinerja per penjual</h2>
			<p class="text-sm text-ink-600">Penjual dipilih kasir di Jubelio. Follow up dihitung untuk penjual yang ditautkan ke akun.</p>
		</div>
		<?= $link ?>
	</div>
	<?php if ( ! $rows && ! $none): ?>
		<?= empty_state('Belum ada data', 'Tidak ada transaksi atau follow up di periode ini.', 'users') ?>
	<?php else: ?>
	<div class="<?= UI_TABLE_WRAP ?>">
		<table data-cards class="min-w-full divide-y divide-line-100 text-sm">
			<thead class="bg-paper">
				<tr>
					<th scope="col" data-card="title" class="<?= UI_TH ?>">Penjual</th>
					<th scope="col" class="<?= UI_TH ?> text-right">Omzet</th>
					<th scope="col" class="<?= UI_TH ?> text-right">Transaksi</th>
					<th scope="col" class="<?= UI_TH ?> text-right">Rata-rata</th>
					<th scope="col" class="<?= UI_TH ?> text-right">Pelanggan</th>
					<th scope="col" class="<?= UI_TH ?> text-right">Follow up</th>
				</tr>
			</thead>
			<tbody class="divide-y divide-line-100">
				<?php foreach (array_merge($rows, $none ? array($none) : array()) as $r): $blank = $r['pk'] === '-'; ?>
					<tr class="align-top <?= $blank ? 'bg-paper' : '' ?>" data-pdc-perf-row="<?= html_escape($r['pk']) ?>">
						<td class="<?= UI_TD ?>">
							<span class="font-medium <?= $blank ? 'text-ink-700' : 'text-ink-900' ?>"><?= html_escape($r['nama']) ?></span>
							<p class="text-xs text-ink-600">
								<?php if ($blank): ?>Kasir tidak memilih penjual
								<?php elseif ($r['tertaut']): ?><?= $r['jubelio'] ? 'Jubelio: '.html_escape(implode(', ', $r['jubelio'])) : 'Belum ada penjual Jubelio' ?>
								<?php else: ?>Belum ditautkan ke akun<?php endif; ?>
							</p>
						</td>
						<td class="<?= UI_TD ?> whitespace-nowrap text-right tabular" title="<?= rupiah($r['omzet']) ?>" data-pdc-perf-omzet>
							<?php if ($r['omzet'] || $r['prev']): ?>
								<p class="font-semibold text-ink-900"><?= rupiah_singkat($r['omzet']) ?></p>
								<p class="text-xs text-ink-600"><?= $share($r) ?>% · <?= trend_persen($r['omzet'], $r['prev']) ?></p>
							<?php else: ?><span class="text-ink-500">—</span><?php endif; ?>
						</td>
						<td class="<?= UI_TD ?> text-right tabular text-ink-900" data-pdc-perf-trx><?= angka($r['transaksi']) ?></td>
						<td class="<?= UI_TD ?> whitespace-nowrap text-right tabular text-ink-900" title="<?= rupiah($avg($r)) ?>"><?= $r['transaksi'] ? rupiah_singkat($avg($r)) : '—' ?></td>
						<td class="<?= UI_TD ?> whitespace-nowrap text-right tabular" data-pdc-perf-customer>
							<p class="text-ink-900"><?= angka($r['customer']) ?></p>
							<p class="text-xs text-ink-600"><?= angka($r['baru']) ?> baru</p>
						</td>
						<td class="<?= UI_TD ?> whitespace-nowrap text-right tabular" data-pdc-perf-fu>
							<?php if ($r['tertaut']): ?>
								<p class="text-ink-900"><?= angka($r['terkirim']) ?> terkirim</p>
								<p class="text-xs text-ink-600"><?= angka($r['membeli']) ?> membeli</p>
							<?php else: ?><span class="text-ink-500">—</span><?php endif; ?>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	</div>
	<?php endif; ?>
	<p class="border-t border-line-200 px-5 py-3 text-xs text-ink-600">
		Persen = bagian dari omzet periode, lalu perubahan dibanding periode sebelumnya. Pelanggan baru = belanja pertamanya di
		Primaderma Center dilayani penjual itu. Follow up = ditandai terkirim oleh akunnya di periode ini.
		<?php if ($kinerja['belum_dibaca']): ?>
			<span class="font-medium text-ink-900" data-pdc-perf-unread><?= angka($kinerja['belum_dibaca']) ?> transaksi periode ini belum dibaca penjualnya</span>
			— disusul bertahap tiap sinkron Jubelio, sementara masuk <em>Tanpa penjual</em>.
		<?php endif; ?>
	</p>
</section>
