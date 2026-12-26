<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Analitik toko & wilayah Retail (Analitik::toko, Tahap C). Variabel: $period, $f, $query, $sort (nilai | kunjungan), $rows, $totals,
 * $kota (Retail_store_analytics_model::board), $cities, $retailers, $stores (saringan), $can_export.
 * Baris toko membuka detail /analitik/toko/<id>; tab Nilai | Kunjungan mengurutkan ulang tabel tanpa muat ulang (assets/js/analitik-urut.js).
 */
$t      = $totals;
$few    = Retail_store_analytics_model::FEW;
$detail = function ($id) use ($query) { return site_url('analitik/toko/'.(int) $id).($query ? '?'.http_build_query($query) : ''); };
$money  = function ($v) { return '<span title="'.rupiah($v).'">'.rupiah_singkat($v).'</span>'; };
$tag    = function ($label, $tone, $attr) {
	return '<span class="inline-flex items-center rounded-md border px-1.5 py-0.5 text-xs font-semibold '.$tone.'" '.$attr.'>'.$label.'</span>';
};
$conv   = function ($r) use ($few) {
	if ($r['konversi'] === NULL) return '—';
	return $r['konversi'].'%<span class="block text-xs text-ink-600">'.angka($r['beli']).' dari '.angka($r['kunjungan'])
		.($r['kunjungan'] < $few ? ' · <span data-an-few>data sedikit</span>' : '').'</span>';
};
$head   = function ($id, $title, $desc) {
	return '<div class="border-b border-line-200 px-5 py-4"><h2 id="'.$id.'" class="text-base font-semibold text-ink-900">'.$title.'</h2>'
		.'<p class="text-sm text-ink-600">'.$desc.'</p></div>';
};
$falling = array_values(array_filter($rows, function ($r) { return $r['menurun']; }));
$quiet   = array_values(array_filter($rows, function ($r) { return $r['sepi']; }));
$sort_q  = $sort === 'nilai' ? array() : array('urut' => $sort);
$actions = $can_export ? '<a href="'.site_url('analitik/ekspor_toko').'?'.http_build_query($query + $sort_q).'" class="'.UI_BTN.'" data-an-export>'
	.icon('download', 'h-4 w-4').' Ekspor Excel</a>' : '';
?>

<?= page_header('Analitik', 'Kinerja tiap toko dari LogBook BA: hari kerja, kunjungan, customer baru, konversi, dan nilai — plus toko yang menurun atau sepi.', $actions) ?>

<?php $this->load->view('analitik/_tabs', array('tab' => 'toko', 'query' => $query)); ?>

<?php $this->load->view('analitik/_saring', array('base' => 'analitik/toko', 'keep' => $sort_q)); ?>

<section class="mb-6 grid grid-cols-2 gap-4 xl:grid-cols-4" aria-label="Ringkasan toko">
	<?= stat_tile('Toko aktif', angka($t['aktif']), array('attr' => 'data-an-kpi="aktif"',
		'sub' => array(angka($t['sepi']).' sepi · '.angka($t['menurun']).' menurun'))) ?>
	<?= stat_tile('Kunjungan', angka($t['kunjungan']), array('attr' => 'data-an-kpi="kunjungan"',
		'sub' => array($t['per_hari'] === NULL ? 'belum ada hari kerja' : str_replace('.', ',', (string) $t['per_hari']).' per hari kerja · '.angka($t['hari']).' hari kerja'))) ?>
	<?= stat_tile('Konversi', $t['konversi'] === NULL ? '—' : $t['konversi'].'%', array('attr' => 'data-an-kpi="konversi"',
		'sub' => array(angka($t['beli']).' kunjungan membeli · '.angka($t['baru']).' customer baru'))) ?>
	<?= stat_tile('Nilai penjualan', rupiah_singkat($t['nilai']), array('attr' => 'data-an-kpi="nilai"', 'value_attr' => 'title="'.rupiah($t['nilai']).'"',
		'sub' => array($t['per_toko'] === NULL ? 'belum ada toko aktif' : 'rata-rata '.rupiah($t['per_toko']).' per toko aktif'))) ?>
</section>

<div class="mb-6 grid grid-cols-1 items-start gap-6 lg:grid-cols-2">
	<section class="<?= UI_CARD ?>" aria-labelledby="an-falling-title" data-an-falling>
		<?= $head('an-falling-title', 'Menurun', 'Nilai turun ≥ '.Retail_store_analytics_model::DROP.'% dari periode lalu (periode lalu ≥ '.Retail_store_analytics_model::DROP_MIN.' kunjungan).') ?>
		<?php if ( ! $falling): ?><p class="px-5 py-4 text-sm text-ink-600">Tidak ada toko yang menurun.</p><?php endif; ?>
		<ul class="divide-y divide-line-100">
			<?php foreach ($falling as $r): ?>
				<li class="flex items-center justify-between gap-3 px-5 py-3 text-sm" data-an-falling-item="<?= $r['id'] ?>">
					<a href="<?= $detail($r['id']) ?>" class="min-w-0 underline-offset-2 hover:underline"><span class="block font-medium text-ink-900"><?= html_escape($r['nama']) ?></span>
						<span class="block text-xs text-ink-600"><?= html_escape($r['kota']) ?></span></a>
					<span class="shrink-0 text-right text-xs tabular"><span class="block text-ink-700"><?= rupiah_singkat($r['nilai_lalu']) ?> → <span class="font-semibold text-ink-900"><?= rupiah_singkat($r['nilai']) ?></span></span>
						<?= trend_persen($r['nilai'], $r['nilai_lalu']) ?></span>
				</li>
			<?php endforeach; ?>
		</ul>
	</section>
	<section class="<?= UI_CARD ?>" aria-labelledby="an-quiet-title" data-an-quiet>
		<?= $head('an-quiet-title', 'Sepi', 'Toko aktif dengan BA bertugas, tetapi tanpa LogBook di periode ini.') ?>
		<?php if ( ! $quiet): ?><p class="px-5 py-4 text-sm text-ink-600">Semua toko aktif punya LogBook di periode ini.</p><?php endif; ?>
		<ul class="divide-y divide-line-100">
			<?php foreach ($quiet as $r): ?>
				<li class="flex items-center justify-between gap-3 px-5 py-3 text-sm" data-an-quiet-item="<?= $r['id'] ?>">
					<a href="<?= $detail($r['id']) ?>" class="min-w-0 underline-offset-2 hover:underline"><span class="block font-medium text-ink-900"><?= html_escape($r['nama']) ?></span>
						<span class="block text-xs text-ink-600"><?= html_escape($r['kota']) ?></span></a>
					<span class="shrink-0 text-xs text-ink-600"><?= angka($r['ba']) ?> BA bertugas</span>
				</li>
			<?php endforeach; ?>
		</ul>
	</section>
</div>

<section class="<?= UI_CARD ?> mb-6" aria-labelledby="an-stores-title">
	<div class="flex flex-wrap items-center justify-between gap-3 border-b border-line-200 px-5 py-4">
		<div>
			<h2 id="an-stores-title" class="text-base font-semibold text-ink-900">Semua toko</h2>
			<p class="text-sm text-ink-600">Toko aktif dan toko nonaktif yang masih punya LogBook di periode ini. Pilih toko untuk melihat detailnya.</p>
		</div>
		<nav class="<?= UI_TABS ?>" aria-label="Urutkan toko" data-an-sort="<?= $sort ?>" data-on="<?= UI_TAB_ACTIVE ?>" data-off="<?= UI_TAB ?>"
			data-an-sort-paths="analitik/toko analitik/ekspor_toko">
			<?php foreach (Retail_store_analytics_model::STORE_SORTS as $k => $label): $on = $sort === $k; ?>
				<a href="<?= site_url('analitik/toko').'?'.http_build_query($query + ($k === 'nilai' ? array() : array('urut' => $k))) ?>"
					class="<?= $on ? UI_TAB_ACTIVE : UI_TAB ?>" <?= $on ? 'aria-current="true"' : '' ?> data-an-sort-by="<?= $k ?>"><?= $label ?></a>
			<?php endforeach; ?>
		</nav>
	</div>
	<?php if ( ! $rows): ?>
		<?= empty_state('Belum ada toko', 'Tidak ada toko aktif atau LogBook pada periode & saringan ini.', 'store') ?>
	<?php else: ?>
		<div class="<?= UI_TABLE_WRAP ?>" tabindex="0" role="region" aria-label="Semua toko">
			<table data-cards class="min-w-full divide-y divide-line-100 text-sm" data-an-stores data-an-sort-rows>
				<thead class="bg-paper">
					<tr>
						<th scope="col" data-card="title" class="<?= UI_TH ?>">Toko</th>
						<th scope="col" class="<?= UI_TH ?> text-right">Kunjungan</th>
						<th scope="col" class="<?= UI_TH ?> text-right">Customer baru</th>
						<th scope="col" class="<?= UI_TH ?> text-right">Konversi</th>
						<th scope="col" class="<?= UI_TH ?> text-right">Nilai</th>
						<th scope="col" class="<?= UI_TH ?> text-right">Per kunjungan</th>
						<th scope="col" class="<?= UI_TH ?> text-right">Sample</th>
					</tr>
				</thead>
				<tbody class="divide-y divide-line-100">
					<?php foreach ($rows as $r): ?>
						<tr class="hover:bg-paper" data-an-store="<?= $r['id'] ?>" data-rank-nilai="<?= $r['rank']['nilai'] ?>" data-rank-kunjungan="<?= $r['rank']['kunjungan'] ?>">
							<td class="<?= UI_TD ?> min-w-48"><a href="<?= $detail($r['id']) ?>" class="underline-offset-2 hover:underline">
								<span class="block font-medium text-ink-900"><?= html_escape($r['nama']) ?></span></a>
								<span class="block text-xs text-ink-600"><?= html_escape($r['kota']) ?> · <?= html_escape($r['retailer']) ?></span>
								<?php if ($r['menurun'] || $r['sepi'] || ! $r['aktif']): ?><span class="mt-1 flex flex-wrap gap-1">
									<?= $r['menurun'] ? $tag('Menurun', 'border-brand-pink-700/50 bg-brand-pink-100 text-brand-pink-800', 'data-an-flag="menurun"') : '' ?>
									<?= $r['sepi'] ? $tag('Sepi', 'border-brand-peach-300 bg-brand-peach-100 text-brand-peach-800', 'data-an-flag="sepi"') : '' ?>
									<?= $r['aktif'] ? '' : $tag('Nonaktif', 'border-line-300 bg-line-100 text-ink-700', 'data-an-flag="nonaktif"') ?></span><?php endif; ?></td>
							<td class="<?= UI_TD ?> whitespace-nowrap text-right tabular"><span class="font-medium text-ink-900" data-an-cell="kunjungan"><?= angka($r['kunjungan']) ?></span>
								<span class="block text-xs text-ink-600" data-an-cell="hari"><?= angka($r['hari']) ?> hari kerja<?= $r['per_hari'] !== NULL ? ' · '.str_replace('.', ',', (string) $r['per_hari']).'/hari' : '' ?></span></td>
							<td class="<?= UI_TD ?> whitespace-nowrap text-right tabular text-ink-700" data-an-cell="baru"><?= angka($r['baru']) ?></td>
							<td class="<?= UI_TD ?> whitespace-nowrap text-right tabular text-ink-700" data-an-cell="konversi"><?= $conv($r) ?></td>
							<td class="<?= UI_TD ?> whitespace-nowrap text-right tabular"><span class="font-medium text-ink-900" data-an-cell="nilai"><?= $money($r['nilai']) ?></span>
								<span class="block text-xs" data-an-cell="trend"><?= trend_persen($r['nilai'], $r['nilai_lalu']) ?></span></td>
							<td class="<?= UI_TD ?> whitespace-nowrap text-right tabular text-ink-700" data-an-cell="per"><?= $r['kunjungan'] ? $money($r['per_kunjungan']) : '—' ?></td>
							<td class="<?= UI_TD ?> whitespace-nowrap text-right tabular text-ink-700" data-an-cell="sample"><?= angka($r['sample']) ?> pcs</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<p class="border-t border-line-200 px-5 py-3 text-xs text-ink-600"><em>Hari kerja</em> = hari BA di toko yang berisi LogBook. <em>Konversi</em> = kunjungan
			yang membeli ÷ kunjungan. Nilai dari pembelian yang dicatat BA di LogBook, dibanding periode lalu yang sama panjang.</p>
	<?php endif; ?>
</section>

<section class="<?= UI_CARD ?>" aria-labelledby="an-kota-title">
	<?= $head('an-kota-title', 'Per kota', 'Toko aktif, kunjungan, customer baru, konversi, dan nilai per toko aktif.') ?>
	<?php if ( ! $kota): ?><p class="px-5 py-4 text-sm text-ink-600">Belum ada data.</p><?php else: ?>
		<div class="<?= UI_TABLE_WRAP ?>" tabindex="0" role="region" aria-label="Per kota">
			<table data-cards class="min-w-full divide-y divide-line-100 text-sm" data-an-group="kota">
				<thead class="bg-paper">
					<tr>
						<th scope="col" data-card="title" class="<?= UI_TH ?>">Kota</th>
						<th scope="col" class="<?= UI_TH ?> text-right">Toko aktif</th>
						<th scope="col" class="<?= UI_TH ?> text-right">Kunjungan</th>
						<th scope="col" class="<?= UI_TH ?> text-right">Konversi</th>
						<th scope="col" class="<?= UI_TH ?> text-right">Nilai</th>
					</tr>
				</thead>
				<tbody class="divide-y divide-line-100">
					<?php foreach ($kota as $r): ?>
						<tr data-an-group-row="<?= html_escape($r['nama']) ?>">
							<td class="<?= UI_TD ?> font-medium text-ink-900"><?= html_escape($r['nama']) ?></td>
							<td class="<?= UI_TD ?> whitespace-nowrap text-right tabular text-ink-700" data-an-cell="aktif"><?= angka($r['aktif']) ?></td>
							<td class="<?= UI_TD ?> whitespace-nowrap text-right tabular text-ink-700"><span data-an-cell="kunjungan"><?= angka($r['kunjungan']) ?></span>
								<span class="block text-xs text-ink-600"><?= angka($r['baru']) ?> customer baru</span></td>
							<td class="<?= UI_TD ?> whitespace-nowrap text-right tabular text-ink-700" data-an-cell="konversi"><?= $conv($r) ?></td>
							<td class="<?= UI_TD ?> whitespace-nowrap text-right tabular"><span class="font-medium text-ink-900" data-an-cell="nilai"><?= $money($r['nilai']) ?></span>
								<span class="block text-xs text-ink-600"><?= $r['per_toko'] === NULL ? '—' : rupiah_singkat($r['per_toko']).' per toko' ?></span></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
	<?php endif; ?>
</section>

<?= page_script('analitik-urut') ?>
