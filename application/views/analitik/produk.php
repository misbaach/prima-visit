<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Analitik produk Retail (Analitik::index). Variabel: $period, $f, $query, $sort (nilai | qty), $rows, $slow, $totals, $names,
 * $store_total (Retail_product_analytics_model::board), $pairs, $cities, $retailers, $stores (Retail_area_filter::options), $can_export.
 * Baris produk membuka detail /analitik/produk/<id>; tab Nilai | Unit mengurutkan ulang tabel tanpa muat ulang (assets/js/analitik-urut.js,
 * kolom "vs periode lalu" disiapkan untuk kedua urutan).
 */
$detail = function ($k) use ($query) { return site_url('analitik/produk/'.(int) $k).($query ? '?'.http_build_query($query) : ''); };
$tx     = array_column($rows, 'kunjungan', 'k');
$t      = $totals;
$ranks  = function ($r) { return implode('', array_map(function ($k, $n) { return ' data-rank-'.$k.'="'.(int) $n.'"'; }, array_keys($r['rank']), $r['rank'])); };
$money  = function ($v) { return '<span title="'.rupiah($v).'">'.rupiah_singkat($v).'</span>'; };
$item   = function ($nama, $kode) {
	return '<span class="block font-medium text-ink-900">'.html_escape(nama_ringkas($nama)).'</span>'
		.($kode !== '' && $kode !== NULL ? '<span class="block font-mono text-xs text-ink-600">'.html_escape($kode).'</span>' : '');
};
$sort_q  = $sort === 'nilai' ? array() : array('urut' => $sort);
$actions = $can_export ? '<a href="'.site_url('analitik/ekspor').'?'.http_build_query($query + $sort_q).'" class="'.UI_BTN.'" data-an-export>'
	.icon('download', 'h-4 w-4').' Ekspor Excel</a>' : '';
?>

<?= page_header('Analitik', 'Produk yang dibeli customer menurut LogBook BA: unit, nilai, sebaran toko, pembeli ulang, produk yang melambat, dan produk yang sering dibeli bersama.', $actions) ?>

<?php $this->load->view('analitik/_tabs', array('tab' => 'produk', 'query' => $query)); ?>

<?php $this->load->view('analitik/_saring', array('base' => 'analitik', 'keep' => $sort_q)); ?>

<section class="mb-6 grid grid-cols-2 gap-4 xl:grid-cols-4" aria-label="Ringkasan produk">
	<?= stat_tile('Unit terjual', angka($t['qty']), array('unit' => 'pcs', 'attr' => 'data-an-kpi="qty"')) ?>
	<?= stat_tile('Nilai penjualan', rupiah_singkat($t['nilai']), array('attr' => 'data-an-kpi="nilai"', 'value_attr' => 'title="'.rupiah($t['nilai']).'"',
		'sub' => array('qty × harga saat dicatat'))) ?>
	<?= stat_tile('Jenis produk terjual', angka($t['jenis']), array('attr' => 'data-an-kpi="jenis"')) ?>
	<?= stat_tile('Kunjungan membeli', angka($t['kunjungan']), array('attr' => 'data-an-kpi="kunjungan"',
		'sub' => array($t['kunjungan'] ? 'rata-rata '.rupiah($t['per_kunjungan']).' per kunjungan' : 'belum ada pembelian'))) ?>
</section>

<section class="<?= UI_CARD ?> mb-6" aria-labelledby="an-items-title">
	<div class="flex flex-wrap items-center justify-between gap-3 border-b border-line-200 px-5 py-4">
		<div>
			<h2 id="an-items-title" class="text-base font-semibold text-ink-900">Semua produk</h2>
			<p class="text-sm text-ink-600">Pilih produk untuk melihat grafik, sebaran kota & toko, profil pembeli, dan pasangan belanjanya.</p>
		</div>
		<nav class="<?= UI_TABS ?>" aria-label="Urutkan produk" data-an-sort="<?= $sort ?>" data-on="<?= UI_TAB_ACTIVE ?>" data-off="<?= UI_TAB ?>"
			data-an-sort-paths="analitik analitik/ekspor">
			<?php foreach (Retail_product_analytics_model::SORTS as $k => $label): $on = $sort === $k; ?>
				<a href="<?= site_url('analitik').'?'.http_build_query($query + ($k === 'nilai' ? array() : array('urut' => $k))) ?>"
					class="<?= $on ? UI_TAB_ACTIVE : UI_TAB ?>" <?= $on ? 'aria-current="true"' : '' ?> data-an-sort-by="<?= $k ?>"><?= $label ?></a>
			<?php endforeach; ?>
		</nav>
	</div>
	<?php if ( ! $rows): ?>
		<?= empty_state('Belum ada produk terjual', 'Tidak ada pembelian yang dicatat di LogBook pada periode & saringan ini.', 'chart') ?>
	<?php else: ?>
		<div class="<?= UI_TABLE_WRAP ?>" tabindex="0" role="region" aria-label="Semua produk terjual">
			<table data-cards class="min-w-full divide-y divide-line-100 text-sm" data-an-items data-an-sort-rows>
				<thead class="bg-paper">
					<tr>
						<th scope="col" data-card="title" class="<?= UI_TH ?>">Produk</th>
						<th scope="col" class="<?= UI_TH ?> text-right">Unit</th>
						<th scope="col" class="<?= UI_TH ?> text-right">Nilai</th>
						<th scope="col" class="<?= UI_TH ?> text-right">Kontribusi</th>
						<th scope="col" class="<?= UI_TH ?> text-right">Kunjungan</th>
						<th scope="col" class="<?= UI_TH ?> text-right">Toko</th>
						<th scope="col" class="<?= UI_TH ?> text-right">vs periode lalu</th>
						<th scope="col" class="<?= UI_TH ?> text-right">Beli ulang</th>
					</tr>
				</thead>
				<tbody class="divide-y divide-line-100">
					<?php foreach ($rows as $r): $share = $t['nilai'] > 0 ? $r['nilai'] / $t['nilai'] * 100 : 0; ?>
						<tr class="hover:bg-paper" data-an-item="<?= (int) $r['k'] ?>"<?= $ranks($r) ?>>
							<td class="<?= UI_TD ?> min-w-44"><a href="<?= $detail($r['k']) ?>" class="underline-offset-2 hover:underline"><?= $item($r['nama'], $r['kode']) ?></a></td>
							<td class="<?= UI_TD ?> whitespace-nowrap text-right font-medium tabular text-ink-900" data-an-cell="qty"><?= angka($r['qty']) ?></td>
							<td class="<?= UI_TD ?> whitespace-nowrap text-right font-medium tabular text-ink-900" data-an-cell="nilai"><?= $money($r['nilai']) ?></td>
							<td class="<?= UI_TD ?> whitespace-nowrap text-right tabular text-ink-700" data-an-cell="kontribusi">
								<span class="inline-flex items-center gap-2"><span class="hidden h-1.5 w-12 overflow-hidden rounded-full bg-line-100 sm:inline-block" aria-hidden="true">
									<span class="block h-full rounded-full bg-viz-series" style="width: <?= max(2, $share) ?>%"></span></span><?= str_replace('.', ',', (string) round($share, 1)) ?>%</span></td>
							<td class="<?= UI_TD ?> whitespace-nowrap text-right tabular text-ink-700"><span data-an-cell="kunjungan"><?= angka($r['kunjungan']) ?></span>
								<span class="block text-xs text-ink-600"><span data-an-cell="pembeli"><?= angka($r['pembeli']) ?></span> pembeli</span></td>
							<td class="<?= UI_TD ?> whitespace-nowrap text-right tabular text-ink-700" data-an-cell="toko"><?= angka($r['toko']) ?>
								<span class="block text-xs text-ink-600">dari <?= angka($store_total) ?> toko aktif</span></td>
							<td class="<?= UI_TD ?> whitespace-nowrap text-right text-xs" data-an-cell="trend"><?php foreach (array_keys(Retail_product_analytics_model::SORTS) as $k): ?>
								<span class="<?= $k === $sort ? '' : 'hidden' ?>" data-an-sort-only="<?= $k ?>"><?= trend_persen($r[$k], $r[$k.'_lalu']) ?></span><?php endforeach; ?></td>
							<td class="<?= UI_TD ?> whitespace-nowrap text-right tabular text-ink-700" data-an-cell="ulang">
								<?= $r['ulang'] === NULL ? '—' : $r['ulang'].'%' ?>
								<?php if ($r['ulang'] !== NULL && $r['basis'] < Retail_product_analytics_model::FEW): ?><span class="block text-xs text-ink-600" data-an-few>data sedikit (<?= $r['basis'] ?> pembeli)</span>
								<?php elseif ($r['jeda'] !== NULL): ?><span class="block text-xs text-ink-600">tiap ±<?= angka($r['jeda']) ?> hari</span><?php endif; ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<p class="border-t border-line-200 px-5 py-3 text-xs text-ink-600">Angka dari pembelian yang dicatat BA di LogBook — bukan penjualan kasir toko.
			<em>Toko</em> = toko yang menjual produk itu di periode ini. <em>Beli ulang</em> = pembeli periode ini yang membeli produk itu di dua hari berbeda
			atau lebih (sejak awal data, saringan sama); jeda = rata-rata hari antar pembeliannya.</p>
	<?php endif; ?>
</section>

<div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
	<section class="<?= UI_CARD ?>" aria-labelledby="an-slow-title" data-an-slow>
		<div class="border-b border-line-200 px-5 py-4">
			<h2 id="an-slow-title" class="text-base font-semibold text-ink-900">Produk yang melambat</h2>
			<p class="text-sm text-ink-600">Periode lalu terjual ≥ <?= Retail_product_analytics_model::SLOW_MIN ?> pcs, sekarang turun ≥ <?= Retail_product_analytics_model::SLOW_DROP ?>%.</p>
		</div>
		<?php if ( ! $slow): ?><p class="px-5 py-4 text-sm text-ink-600">Tidak ada produk yang melambat dibanding periode lalu.</p><?php endif; ?>
		<ul class="divide-y divide-line-100">
			<?php foreach ($slow as $s): ?>
				<li class="flex items-center justify-between gap-3 px-5 py-3 text-sm" data-an-slow-item="<?= (int) $s['k'] ?>">
					<a href="<?= $detail($s['k']) ?>" class="min-w-0 underline-offset-2 hover:underline"><?= $item($s['nama'], $s['kode']) ?></a>
					<span class="shrink-0 text-right tabular">
						<span class="block text-ink-700"><?= angka($s['qty_lalu']) ?> → <span class="font-semibold text-ink-900"><?= angka($s['qty']) ?></span> pcs</span>
						<span class="block text-xs font-medium text-brand-pink-800">turun <?= $s['turun'] ?>%</span>
					</span>
				</li>
			<?php endforeach; ?>
		</ul>
	</section>

	<section class="<?= UI_CARD ?>" aria-labelledby="an-pairs-title" data-an-pairs>
		<div class="border-b border-line-200 px-5 py-4">
			<h2 id="an-pairs-title" class="text-base font-semibold text-ink-900">Sering dibeli bersama</h2>
			<p class="text-sm text-ink-600">Pasangan produk dalam satu kunjungan (minimal <?= Retail_product_analytics_model::PAIR_MIN ?> kunjungan) — bahan paket & rekomendasi BA.</p>
		</div>
		<?php if ( ! $pairs): ?><p class="px-5 py-4 text-sm text-ink-600">Belum ada pasangan produk yang berulang di periode ini.</p><?php endif; ?>
		<ul class="divide-y divide-line-100">
			<?php foreach ($pairs as $pr): $a = isset($names[$pr['ka']]) ? $names[$pr['ka']] : '#'.$pr['ka']; $b = isset($names[$pr['kb']]) ? $names[$pr['kb']] : '#'.$pr['kb']; ?>
				<li class="flex items-center justify-between gap-3 px-5 py-3 text-sm" data-an-pair="<?= (int) $pr['ka'].'+'.(int) $pr['kb'] ?>">
					<span class="min-w-0">
						<a href="<?= $detail($pr['ka']) ?>" class="font-medium text-ink-900 underline-offset-2 hover:underline"><?= html_escape(nama_ringkas($a)) ?></a>
						<span class="text-ink-500">+</span>
						<a href="<?= $detail($pr['kb']) ?>" class="font-medium text-ink-900 underline-offset-2 hover:underline"><?= html_escape(nama_ringkas($b)) ?></a>
					</span>
					<span class="shrink-0 text-right tabular">
						<span class="block font-semibold text-ink-900" data-an-pair-n><?= angka($pr['n']) ?> kunjungan</span>
						<?php if ( ! empty($tx[$pr['ka']])): ?><span class="block text-xs text-ink-600"><?= round($pr['n'] * 100 / $tx[$pr['ka']]) ?>% kunjungan produk pertama</span><?php endif; ?>
					</span>
				</li>
			<?php endforeach; ?>
		</ul>
	</section>
</div>

<?= page_script('analitik-urut') ?>
