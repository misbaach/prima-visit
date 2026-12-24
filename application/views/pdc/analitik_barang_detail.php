<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Detail satu barang PDC (Pdc_analitik::barang). Variabel: $period, $query, $key, $item, $prev (qty_lalu, nilai_lalu), $trend (qty, nilai),
 * $buyers, $sellers, $pairs (ka = barang ini), $repeat (ulang, jeda), $names (Pdc_item_analytics_model::detail).
 */
$daily  = $period['grain'] === 'hari';
$it     = $item;
$detail = function ($k) use ($query) { return site_url('pdc/analitik/barang').'?'.http_build_query(array('b' => $k) + $query); };
$range  = rentang_tanggal($period['dari'], $period['sampai']);
$avg    = $it['qty'] > 0 ? $it['nilai'] / $it['qty'] : 0;
$head   = function ($id, $title, $sub) {
	return '<div class="border-b border-line-200 px-5 py-4"><h2 id="'.$id.'" class="text-base font-semibold text-ink-900">'.$title.'</h2>'
		.'<p class="text-sm text-ink-600">'.$sub.'</p></div>';
};
?>

<?= page_header(nama_ringkas($it['nama']), $it['kode'] !== '' ? 'Kode Jubelio '.$it['kode'] : 'Barang tanpa kode di Jubelio') ?>

<?php $this->load->view('partials/period', array('period' => $period, 'base' => 'pdc/analitik/barang', 'keep' => array('b' => $key))); ?>

<section class="mb-6 grid grid-cols-2 gap-4 xl:grid-cols-5" aria-label="Ringkasan barang">
	<?= stat_tile('Qty keluar', angka($it['qty']), array('unit' => 'pcs', 'attr' => 'data-pdc-an-kpi="qty"',
		'sub' => array(trend_persen($it['qty'], $prev['qty_lalu'], 'kata')))) ?>
	<?= stat_tile('Nominal', rupiah_singkat($it['nilai']), array('attr' => 'data-pdc-an-kpi="nilai"', 'value_attr' => 'title="'.rupiah($it['nilai']).'"',
		'sub' => array(trend_persen($it['nilai'], $prev['nilai_lalu'], 'kata')))) ?>
	<?= stat_tile('Transaksi', angka($it['transaksi']), array('attr' => 'data-pdc-an-kpi="transaksi"', 'sub' => array(angka($it['pembeli']).' pembeli'))) ?>
	<?= stat_tile('Harga rata-rata', $avg ? rupiah($avg) : '—', array('size' => 'whitespace-nowrap text-2xl', 'attr' => 'data-pdc-an-kpi="harga"',
		'sub' => array($it['diskon'] > 0 ? 'diskon '.rupiah($it['diskon']) : 'tanpa diskon'))) ?>
	<?= stat_tile('Beli ulang', $repeat['ulang'] === NULL ? '—' : $repeat['ulang'].'%', array('attr' => 'data-pdc-an-kpi="ulang"',
		'sub' => array($repeat['jeda'] === NULL ? 'belum ada pembelian ulang' : 'jeda rata-rata '.angka($repeat['jeda']).' hari'))) ?>
</section>

<div class="mb-6 grid grid-cols-1 gap-6 lg:grid-cols-2">
	<?php foreach (array('qty' => array('Qty keluar', 'pcs'), 'nilai' => array('Nominal', 'rupiah')) as $k => $c): ?>
		<section class="<?= UI_CARD ?> p-5" data-pdc-an-trend="<?= $k ?>">
			<h2 class="text-base font-semibold text-ink-900"><?= $c[0] ?> per <?= $period['grain'] ?></h2>
			<p class="text-sm text-ink-600"><?= $range ?>. Arahkan kursor atau ketuk batang untuk melihat angkanya.</p>
			<?php $this->load->view('partials/bar_chart', array('series' => $trend[$k], 'daily' => $daily, 'unit' => $c[1], 'label' => $c[0],
				'caption' => $c[0].' per '.$period['grain'])); ?>
		</section>
	<?php endforeach; ?>
</div>

<div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
	<section class="<?= UI_CARD ?> lg:col-span-2" aria-labelledby="pdc-an-buyers-title" data-pdc-an-buyers>
		<?= $head('pdc-an-buyers-title', 'Pembeli terbanyak', 'Customer yang paling banyak membeli barang ini di periode terpilih') ?>
		<?php if ( ! $buyers): ?><p class="px-5 py-4 text-sm text-ink-600">Belum ada customer tertaut yang membeli barang ini di periode ini.</p><?php else: ?>
			<div class="<?= UI_TABLE_WRAP ?>" tabindex="0" role="region" aria-label="Pembeli terbanyak">
				<table data-cards class="min-w-full divide-y divide-line-100 text-sm">
					<thead class="bg-paper"><tr>
						<th scope="col" data-card="title" class="<?= UI_TH ?>">Customer</th>
						<th scope="col" class="<?= UI_TH ?> text-right">Qty</th>
						<th scope="col" class="<?= UI_TH ?> text-right">Nominal</th>
						<th scope="col" class="<?= UI_TH ?> text-right">Transaksi</th>
					</tr></thead>
					<tbody class="divide-y divide-line-100">
						<?php foreach ($buyers as $b): ?>
							<tr data-pdc-an-buyer="<?= html_escape($b['kode']) ?>">
								<td class="<?= UI_TD ?>"><a href="<?= site_url('customer/lihat/'.$b['id']) ?>" class="font-medium text-accent-strong underline underline-offset-2"><?= html_escape($b['nama']) ?></a></td>
								<td class="<?= UI_TD ?> text-right font-medium tabular text-ink-900"><?= angka((float) $b['qty']) ?></td>
								<td class="<?= UI_TD ?> whitespace-nowrap text-right tabular text-ink-700"><?= rupiah($b['nilai']) ?></td>
								<td class="<?= UI_TD ?> text-right tabular text-ink-700"><?= angka($b['transaksi']) ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
		<?php endif; ?>
	</section>

	<div class="space-y-6">
		<section class="<?= UI_CARD ?>" aria-labelledby="pdc-an-sellers-title" data-pdc-an-sellers>
			<?= $head('pdc-an-sellers-title', 'Penjual', 'Siapa yang paling banyak menjual barang ini') ?>
			<?php if ( ! $sellers): ?><p class="px-5 py-4 text-sm text-ink-600">Belum ada penjualan di periode ini.</p><?php endif; ?>
			<ul class="divide-y divide-line-100">
				<?php foreach ($sellers as $s): ?>
					<li class="flex items-center justify-between gap-3 px-5 py-3 text-sm">
						<span class="min-w-0 truncate font-medium text-ink-900"><?= $s['nama'] !== NULL ? html_escape($s['nama']) : '<span class="text-ink-600">Tanpa penjual</span>' ?></span>
						<span class="shrink-0 text-right tabular"><span class="block font-semibold text-ink-900"><?= angka((float) $s['qty']) ?> pcs</span>
							<span class="block text-xs text-ink-600"><?= rupiah($s['nilai']) ?> · <?= angka($s['transaksi']) ?> transaksi</span></span>
					</li>
				<?php endforeach; ?>
			</ul>
		</section>

		<section class="<?= UI_CARD ?>" aria-labelledby="pdc-an-with-title" data-pdc-an-with>
			<?= $head('pdc-an-with-title', 'Sering dibeli bersama', 'Barang lain di transaksi yang sama (minimal '.Pdc_item_analytics_model::PAIR_MIN.' transaksi)') ?>
			<?php if ( ! $pairs): ?><p class="px-5 py-4 text-sm text-ink-600">Belum ada pasangan yang berulang di periode ini.</p><?php endif; ?>
			<ul class="divide-y divide-line-100">
				<?php foreach ($pairs as $pr): ?>
					<li class="flex items-center justify-between gap-3 px-5 py-3 text-sm" data-pdc-an-with-item="<?= html_escape($pr['kb']) ?>">
						<a href="<?= $detail($pr['kb']) ?>" class="min-w-0 font-medium text-ink-900 underline-offset-2 hover:underline"><?= html_escape(nama_ringkas(isset($names[$pr['kb']]) ? $names[$pr['kb']] : $pr['kb'])) ?></a>
						<span class="shrink-0 text-right tabular"><span class="block font-semibold text-ink-900"><?= angka($pr['n']) ?> transaksi</span>
							<?php if ($it['transaksi'] > 0): ?><span class="block text-xs text-ink-600"><?= round($pr['n'] * 100 / $it['transaksi']) ?>% transaksi barang ini</span><?php endif; ?></span>
					</li>
				<?php endforeach; ?>
			</ul>
		</section>
	</div>
</div>
