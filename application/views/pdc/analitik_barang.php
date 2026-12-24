<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Analitik barang PDC (Pdc_analitik::index). Variabel: $period, $query, $sort (nilai | qty), $rows, $slow, $totals, $names, $pairs
 * (Pdc_item_analytics_model::board & pairs). Baris barang membuka detail /pdc/analitik/barang?b=<kunci>.
 */
$detail = function ($k) use ($query) { return site_url('pdc/analitik/barang').'?'.http_build_query(array('b' => $k) + $query); };
$tx     = array_column($rows, 'transaksi', 'k');
$t      = $totals;
$money  = function ($v) { return '<span title="'.rupiah($v).'">'.rupiah_singkat($v).'</span>'; };
$item   = function ($nama, $kode) {
	return '<span class="block font-medium text-ink-900">'.html_escape(nama_ringkas($nama)).'</span>'
		.($kode !== '' ? '<span class="block text-xs text-ink-600">'.html_escape($kode).'</span>' : '');
};
?>

<?= page_header('Analitik', 'Barang yang keluar di kasir Primaderma Center: qty, nominal, pembeli ulang, barang yang melambat, dan barang yang sering dibeli bersama.') ?>

<?php $this->load->view('pdc/_analitik_tabs', array('tab' => 'barang', 'query' => $query)); ?>

<?php $this->load->view('partials/period', array('period' => $period, 'base' => 'pdc/analitik', 'keep' => array('urut' => $sort === 'nilai' ? '' : $sort))); ?>

<section class="mb-6 grid grid-cols-2 gap-4 xl:grid-cols-4" aria-label="Ringkasan barang">
	<?= stat_tile('Qty keluar', angka($t['qty']), array('unit' => 'pcs', 'attr' => 'data-pdc-an-kpi="qty"',
		'sub' => array('rata-rata '.str_replace('.', ',', (string) round($t['per_transaksi'], 1)).' pcs per transaksi'))) ?>
	<?= stat_tile('Nominal barang', rupiah_singkat($t['nilai']), array('attr' => 'data-pdc-an-kpi="nilai"', 'value_attr' => 'title="'.rupiah($t['nilai']).'"',
		'sub' => array('setelah diskon per barang'))) ?>
	<?= stat_tile('Jenis barang terjual', angka($t['jenis']), array('attr' => 'data-pdc-an-kpi="jenis"')) ?>
	<?= stat_tile('Transaksi', angka($t['transaksi']), array('attr' => 'data-pdc-an-kpi="transaksi"', 'sub' => array('yang berisi barang'))) ?>
</section>

<section class="<?= UI_CARD ?> mb-6" aria-labelledby="pdc-an-items-title">
	<div class="flex flex-wrap items-center justify-between gap-3 border-b border-line-200 px-5 py-4">
		<div>
			<h2 id="pdc-an-items-title" class="text-base font-semibold text-ink-900">Semua barang</h2>
			<p class="text-sm text-ink-600">Pilih barang untuk melihat grafik, pembeli, penjual, dan pasangan belanjanya.</p>
		</div>
		<nav class="<?= UI_TABS ?>" aria-label="Urutkan barang" data-pdc-an-sort="<?= $sort ?>">
			<?php foreach (Pdc_item_analytics_model::SORTS as $k => $label): $on = $sort === $k; ?>
				<a href="<?= site_url('pdc/analitik').'?'.http_build_query($query + ($k === 'nilai' ? array() : array('urut' => $k))) ?>"
					class="<?= $on ? UI_TAB_ACTIVE : UI_TAB ?>" <?= $on ? 'aria-current="true"' : '' ?>><?= $label ?></a>
			<?php endforeach; ?>
		</nav>
	</div>
	<?php if ( ! $rows): ?>
		<?= empty_state('Belum ada barang terjual', 'Tidak ada transaksi kasir Primaderma Center di periode ini.', 'chart') ?>
	<?php else: ?>
		<div class="<?= UI_TABLE_WRAP ?>" tabindex="0" role="region" aria-label="Semua barang terjual">
			<table data-cards class="min-w-full divide-y divide-line-100 text-sm" data-pdc-an-items>
				<thead class="bg-paper">
					<tr>
						<th scope="col" data-card="title" class="<?= UI_TH ?>">Barang</th>
						<th scope="col" class="<?= UI_TH ?> text-right">Qty</th>
						<th scope="col" class="<?= UI_TH ?> text-right">Nominal</th>
						<th scope="col" class="<?= UI_TH ?> text-right">Kontribusi</th>
						<th scope="col" class="<?= UI_TH ?> text-right">Transaksi</th>
						<th scope="col" class="<?= UI_TH ?> text-right">Harga rata-rata</th>
						<th scope="col" class="<?= UI_TH ?> text-right">vs periode lalu</th>
						<th scope="col" class="<?= UI_TH ?> text-right">Beli ulang</th>
					</tr>
				</thead>
				<tbody class="divide-y divide-line-100">
					<?php foreach ($rows as $r): $share = $t['nilai'] > 0 ? $r['nilai'] / $t['nilai'] * 100 : 0; ?>
						<tr class="hover:bg-paper" data-pdc-an-item="<?= html_escape($r['k']) ?>">
							<td class="<?= UI_TD ?> min-w-44"><a href="<?= $detail($r['k']) ?>" class="underline-offset-2 hover:underline"><?= $item($r['nama'], $r['kode']) ?></a></td>
							<td class="<?= UI_TD ?> whitespace-nowrap text-right font-medium tabular text-ink-900" data-pdc-an-cell="qty"><?= angka($r['qty']) ?></td>
							<td class="<?= UI_TD ?> whitespace-nowrap text-right font-medium tabular text-ink-900" data-pdc-an-cell="nilai"><?= $money($r['nilai']) ?>
								<?php if ($r['diskon'] > 0): ?><span class="block text-xs font-normal text-ink-600">diskon <?= rupiah($r['diskon']) ?></span><?php endif; ?></td>
							<td class="<?= UI_TD ?> whitespace-nowrap text-right tabular text-ink-700" data-pdc-an-cell="kontribusi">
								<span class="inline-flex items-center gap-2"><span class="hidden h-1.5 w-12 overflow-hidden rounded-full bg-line-100 sm:inline-block" aria-hidden="true">
									<span class="block h-full rounded-full bg-viz-series" style="width: <?= max(2, $share) ?>%"></span></span><?= str_replace('.', ',', (string) round($share, 1)) ?>%</span></td>
							<td class="<?= UI_TD ?> whitespace-nowrap text-right tabular text-ink-700"><?= angka($r['transaksi']) ?>
								<span class="block text-xs text-ink-600"><span data-pdc-an-cell="pembeli"><?= angka($r['pembeli']) ?></span> pembeli</span></td>
							<td class="<?= UI_TD ?> whitespace-nowrap text-right tabular text-ink-700"><?= $r['qty'] > 0 ? rupiah($r['nilai'] / $r['qty']) : '—' ?></td>
							<td class="<?= UI_TD ?> whitespace-nowrap text-right text-xs" data-pdc-an-cell="trend"><?= trend_persen($r[$sort], $r[$sort.'_lalu']) ?></td>
							<td class="<?= UI_TD ?> whitespace-nowrap text-right tabular text-ink-700" data-pdc-an-cell="ulang">
								<?= $r['ulang'] === NULL ? '—' : $r['ulang'].'%' ?>
								<?php if ($r['jeda'] !== NULL): ?><span class="block text-xs text-ink-600">tiap ±<?= angka($r['jeda']) ?> hari</span><?php endif; ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<p class="border-t border-line-200 px-5 py-3 text-xs text-ink-600">Nominal = jumlah per barang setelah diskon. <em>Beli ulang</em> = pembeli periode ini yang
			membeli barang itu di dua hari berbeda atau lebih (sejak awal data); jeda = rata-rata hari antar pembeliannya.</p>
	<?php endif; ?>
</section>

<div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
	<section class="<?= UI_CARD ?>" aria-labelledby="pdc-an-slow-title" data-pdc-an-slow>
		<div class="border-b border-line-200 px-5 py-4">
			<h2 id="pdc-an-slow-title" class="text-base font-semibold text-ink-900">Barang yang melambat</h2>
			<p class="text-sm text-ink-600">Periode lalu terjual ≥ <?= Pdc_item_analytics_model::SLOW_MIN ?> pcs, sekarang turun ≥ <?= Pdc_item_analytics_model::SLOW_DROP ?>%.</p>
		</div>
		<?php if ( ! $slow): ?><p class="px-5 py-4 text-sm text-ink-600">Tidak ada barang yang melambat dibanding periode lalu.</p><?php endif; ?>
		<ul class="divide-y divide-line-100">
			<?php foreach ($slow as $s): ?>
				<li class="flex items-center justify-between gap-3 px-5 py-3 text-sm" data-pdc-an-slow-item="<?= html_escape($s['k']) ?>">
					<a href="<?= $detail($s['k']) ?>" class="min-w-0 underline-offset-2 hover:underline"><?= $item($s['nama'], $s['kode']) ?></a>
					<span class="shrink-0 text-right tabular">
						<span class="block text-ink-700"><?= angka($s['qty_lalu']) ?> → <span class="font-semibold text-ink-900"><?= angka($s['qty']) ?></span> pcs</span>
						<span class="block text-xs font-medium text-brand-pink-800">turun <?= $s['turun'] ?>%</span>
					</span>
				</li>
			<?php endforeach; ?>
		</ul>
	</section>

	<section class="<?= UI_CARD ?>" aria-labelledby="pdc-an-pairs-title" data-pdc-an-pairs>
		<div class="border-b border-line-200 px-5 py-4">
			<h2 id="pdc-an-pairs-title" class="text-base font-semibold text-ink-900">Sering dibeli bersama</h2>
			<p class="text-sm text-ink-600">Pasangan barang dalam satu transaksi (minimal <?= Pdc_item_analytics_model::PAIR_MIN ?> transaksi) — bahan bundling & rekomendasi.</p>
		</div>
		<?php if ( ! $pairs): ?><p class="px-5 py-4 text-sm text-ink-600">Belum ada pasangan barang yang berulang di periode ini.</p><?php endif; ?>
		<ul class="divide-y divide-line-100">
			<?php foreach ($pairs as $pr): $a = isset($names[$pr['ka']]) ? $names[$pr['ka']] : $pr['ka']; $b = isset($names[$pr['kb']]) ? $names[$pr['kb']] : $pr['kb']; ?>
				<li class="flex items-center justify-between gap-3 px-5 py-3 text-sm" data-pdc-an-pair="<?= html_escape($pr['ka'].'+'.$pr['kb']) ?>">
					<span class="min-w-0">
						<a href="<?= $detail($pr['ka']) ?>" class="font-medium text-ink-900 underline-offset-2 hover:underline"><?= html_escape(nama_ringkas($a)) ?></a>
						<span class="text-ink-500">+</span>
						<a href="<?= $detail($pr['kb']) ?>" class="font-medium text-ink-900 underline-offset-2 hover:underline"><?= html_escape(nama_ringkas($b)) ?></a>
					</span>
					<span class="shrink-0 text-right tabular">
						<span class="block font-semibold text-ink-900" data-pdc-an-pair-n><?= angka($pr['n']) ?> transaksi</span>
						<?php if ( ! empty($tx[$pr['ka']])): ?><span class="block text-xs text-ink-600"><?= round($pr['n'] * 100 / $tx[$pr['ka']]) ?>% transaksi barang pertama</span><?php endif; ?>
					</span>
				</li>
			<?php endforeach; ?>
		</ul>
	</section>
</div>
