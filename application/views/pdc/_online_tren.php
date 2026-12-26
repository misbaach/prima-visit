<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Tren 12 bulan & 5 produk terlaris, Laporan Pembeli Online. Variabel: $trend ('Y-m' => pesanan & omzet per platform, pesanan, omzet,
 * baru, ulang), $items (Online_analytics_model::top_items), $f (kanal).
 */
$platforms = $f['kanal'] === '' ? Online_buyer_filter::PLATFORMS : array($f['kanal'] => Online_buyer_filter::PLATFORMS[$f['kanal']]);
$tones     = array('shopee' => 'pink', 'tokopedia' => 'mint');
$month     = function ($ym) { return tanggal_indo($ym.'-01', 'bulan'); };
$short     = function ($ym) { return substr(tanggal_indo($ym.'-01', 'bulan'), 0, 3).' '.substr($ym, 2, 2); };
$series    = array();
foreach ($platforms as $k => $label) {
	$series[] = array('label' => 'Pesanan '.$label, 'values' => array_values(array_map(function ($m) use ($k) { return $m[$k]['pesanan']; }, $trend)),
		'tone' => $tones[$k]);
}
$qty = function ($v) { return angka(round($v, 2)); };
$busy = array_filter($trend, function ($m) { return $m['pesanan'] > 0; });   // tabel: hanya bulan berpesanan, grafik tetap 12 bulan
$has  = (bool) $busy;
?>
<div class="grid gap-6">
	<section class="<?= UI_CARD ?> min-w-0" aria-labelledby="online-an-trend-title" data-online-an-trend>
		<div class="border-b border-line-200 px-5 py-4">
			<h2 id="online-an-trend-title" class="text-base font-semibold text-ink-900">Tren 12 bulan</h2>
			<p class="text-sm text-ink-600">Sampai bulan terakhir periode. Pembeli baru = pesanan pertamanya jatuh di bulan itu, kembali = pernah belanja sebelumnya; tabel hanya
				memuat bulan yang ada pesanannya.</p>
		</div>
		<?php if ( ! $has): ?>
			<?= empty_state('Belum ada pesanan online', 'Tidak ada pesanan Shopee / Tokopedia dalam 12 bulan ini.', 'chart') ?>
		<?php else: ?>
			<div class="px-4 pt-4"><?= line_chart(array_map($short, array_keys($trend)), $series, 'Grafik pesanan online per bulan', 960) ?></div>
			<div class="<?= UI_TABLE_WRAP ?> mt-4">
				<table data-cards class="min-w-full divide-y divide-line-100 text-sm" data-online-an-trend-rows>
					<thead class="bg-paper">
						<tr>
							<th scope="col" data-card="title" class="<?= UI_TH ?>">Bulan</th>
							<?php foreach ($platforms as $label): ?><th scope="col" class="<?= UI_TH ?> text-right">Omzet <?= $label ?></th><?php endforeach; ?>
							<th scope="col" class="<?= UI_TH ?> text-right">Pesanan</th>
							<th scope="col" class="<?= UI_TH ?> text-right">Pembeli baru</th>
							<th scope="col" class="<?= UI_TH ?> text-right">Pembeli kembali</th>
						</tr>
					</thead>
					<tbody class="divide-y divide-line-100">
						<?php foreach (array_reverse($busy, TRUE) as $ym => $m): ?>
							<tr class="hover:bg-paper" data-online-an-trend-row="<?= $ym ?>">
								<td class="<?= UI_TD ?> font-medium text-ink-900"><?= $month($ym) ?></td>
								<?php foreach ($platforms as $k => $label): ?>
									<td class="<?= UI_TD ?> text-right tabular" title="<?= rupiah($m[$k]['omzet']) ?>"><?= rupiah_singkat($m[$k]['omzet']) ?></td>
								<?php endforeach; ?>
								<td class="<?= UI_TD ?> text-right tabular"><?= angka($m['pesanan']) ?></td>
								<td class="<?= UI_TD ?> text-right tabular"><?= angka($m['baru']) ?></td>
								<td class="<?= UI_TD ?> text-right tabular"><?= angka($m['ulang']) ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
		<?php endif; ?>
	</section>

	<section class="<?= UI_CARD ?> min-w-0" aria-labelledby="online-an-items-title" data-online-an-items>
		<div class="border-b border-line-200 px-5 py-4">
			<h2 id="online-an-items-title" class="text-base font-semibold text-ink-900">5 produk terlaris online</h2>
			<p class="text-sm text-ink-600">Urut nilai penjualan di periode ini, dibanding qty di kasir toko fisik (kode barang sama).</p>
		</div>
		<?php if ( ! $items): ?>
			<?= empty_state('Belum ada produk terjual', 'Tidak ada pesanan online di periode ini.', 'cube') ?>
		<?php else: ?>
			<ol class="divide-y divide-line-100">
				<?php foreach ($items as $i => $it): $all = $it['toko'] === NULL ? NULL : $it['qty'] + $it['toko']; ?>
					<li class="flex items-start gap-3 px-5 py-3" data-online-an-item="<?= html_escape($it['k']) ?>">
						<span class="mt-0.5 w-5 shrink-0 text-right text-sm font-semibold tabular text-ink-500"><?= $i + 1 ?></span>
						<div class="min-w-0 flex-1">
							<p class="font-medium text-ink-900"><?= html_escape(nama_ringkas($it['nama'])) ?></p>
							<p class="mt-0.5 text-xs text-ink-600"><?= $qty($it['qty']) ?> pcs online
								<?php if ($f['kanal'] === ''): ?>(Shopee <?= $qty($it['shopee']) ?> · Tokopedia <?= $qty($it['tokopedia']) ?>)<?php endif; ?>
								· <span data-online-an-item-pos><?= $it['toko'] === NULL ? 'tanpa kode barang' : 'toko fisik '.$qty($it['toko']).' pcs' ?></span>
								<?php if ($all): ?>· online <?= str_replace('.', ',', (string) round($it['qty'] * 100 / $all)) ?>%<?php endif; ?></p>
						</div>
						<span class="shrink-0 text-sm font-semibold tabular text-ink-900" title="<?= rupiah($it['nilai']) ?>"><?= rupiah_singkat($it['nilai']) ?></span>
					</li>
				<?php endforeach; ?>
			</ol>
		<?php endif; ?>
	</section>
</div>
