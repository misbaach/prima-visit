<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Toko & wilayah Retail di tab Toko & tim (analitik/tim; dulu halaman /analitik/toko, Tahap C; revisi UI 28 Des 2026). Variabel:
 * $area_q (periode + saringan wilayah), $base, $sort (STORE_SORTS), $rows, $totals, $kota (Retail_store_analytics_model::board).
 * Toko sepi (BA bertugas, tanpa LogBook) tidak masuk tabel tetapi berjajar di bawahnya; toko menurun cukup bertanda di barisnya.
 * Baris toko membuka detail /analitik/toko/<id>; Nilai | Kunjungan | Konversi mengurutkan ulang tanpa muat ulang (analitik-urut.js).
 * Per kota berdampingan dengan hari & jam ramai (_tim_jam).
 */
$t      = $totals;
$few    = Retail_store_analytics_model::FEW;
$detail = function ($id) use ($area_q) { return site_url('analitik/toko/'.(int) $id).($area_q ? '?'.http_build_query($area_q) : ''); };
$money  = function ($v) { return '<span title="'.rupiah($v).'">'.rupiah_singkat($v).'</span>'; };
$tag    = function ($label, $tone, $attr) {
	return '<span class="inline-flex items-center rounded-md border px-1.5 py-0.5 text-xs font-semibold '.$tone.'" '.$attr.'>'.$label.'</span>';
};
$bar    = function ($pct, $class) {
	return '<span class="h-2 shrink-0 overflow-hidden rounded-full bg-line-100 '.$class.'" aria-hidden="true"><span class="block h-full rounded-full bg-accent"'
		.' style="width: '.max(0, min(100, $pct)).'%"></span></span>';
};
$conv   = function ($r) use ($few) {
	if ($r['konversi'] === NULL) return '<span class="text-ink-500">—</span>';
	return '<span class="font-semibold text-ink-900">'.$r['konversi'].'%</span> <span class="text-xs text-ink-600">'.angka($r['beli']).' dari '
		.angka($r['kunjungan']).($r['kunjungan'] < $few ? ' · <span data-an-few title="data sedikit (&lt; '.$few.' kunjungan)">sedikit</span>' : '').'</span>';
};
$head   = function ($id, $title, $desc) {
	return '<div class="border-b border-line-200 px-5 py-4"><h2 id="'.$id.'" class="text-base font-semibold text-ink-900">'.$title.'</h2>'
		.'<p class="text-sm text-ink-600">'.$desc.'</p></div>';
};
$quiet  = array_values(array_filter($rows, function ($r) { return $r['sepi']; }));
$shown  = array_values(array_filter($rows, function ($r) { return ! $r['sepi']; }));
$top    = max(1, max(array_merge(array(0), array_column($kota, 'nilai'))));
$per_hari = function ($v) { return str_replace('.', ',', (string) $v); };
?>
<section class="mb-6 grid grid-cols-2 gap-4 xl:grid-cols-4" aria-label="Ringkasan toko">
	<?= stat_tile('Toko aktif', angka($t['aktif']), array('attr' => 'data-an-kpi="aktif"',
		'sub' => array(angka($t['aktif'] - $t['sepi']).' ada kunjungan · '.angka($t['sepi']).' sepi'))) ?>
	<?= stat_tile('Kunjungan', angka($t['kunjungan']), array('attr' => 'data-an-kpi="kunjungan"',
		'sub' => array(($t['per_hari'] === NULL ? 'belum ada hari kerja' : $per_hari($t['per_hari']).' per hari kerja').' · '.angka($t['baru']).' customer baru'))) ?>
	<?= stat_tile('Konversi', $t['konversi'] === NULL ? '—' : $t['konversi'].'%', array('attr' => 'data-an-kpi="konversi"',
		'sub' => array(angka($t['beli']).' dari '.angka($t['kunjungan']).' kunjungan membeli'))) ?>
	<?= stat_tile('Nilai penjualan', rupiah_singkat($t['nilai']), array('attr' => 'data-an-kpi="nilai"', 'value_attr' => 'title="'.rupiah($t['nilai']).'"',
		'sub' => array('harga toko mitra · '.($t['per_toko'] === NULL ? 'belum ada toko aktif' : rupiah_singkat($t['per_toko']).' per toko')))) ?>
</section>

<section class="<?= UI_CARD ?> mb-6" aria-labelledby="an-stores-title">
	<div class="flex flex-wrap items-center justify-between gap-3 border-b border-line-200 px-5 py-4">
		<div>
			<h2 id="an-stores-title" class="text-base font-semibold text-ink-900">Semua toko</h2>
			<p class="text-sm text-ink-600">Toko yang punya LogBook di periode ini · klik toko untuk melihat detailnya</p>
		</div>
		<div class="flex items-center gap-2 text-sm text-ink-600">Urutkan
			<nav class="<?= UI_TABS ?>" aria-label="Urutkan toko" data-an-sort="<?= $sort ?>" data-on="<?= UI_TAB_ACTIVE ?>" data-off="<?= UI_TAB ?>"
				data-an-sort-paths="<?= $base ?> analitik/ekspor_toko">
				<?php foreach (Retail_store_analytics_model::STORE_SORTS as $k => $label): $on = $sort === $k; ?>
					<a href="<?= site_url($base).'?'.http_build_query($area_q + ($k === 'nilai' ? array() : array('urut' => $k))) ?>"
						class="<?= $on ? UI_TAB_ACTIVE : UI_TAB ?>" <?= $on ? 'aria-current="true"' : '' ?> data-an-sort-by="<?= $k ?>"><?= $label ?></a>
				<?php endforeach; ?>
			</nav>
		</div>
	</div>
	<?php if ( ! $rows): ?>
		<?= empty_state('Belum ada toko', 'Tidak ada toko aktif atau LogBook pada periode & saringan ini.', 'store') ?>
	<?php endif; ?>
	<?php if ($shown): ?>
		<div class="<?= UI_TABLE_WRAP ?>" tabindex="0" role="region" aria-label="Semua toko">
			<table data-cards class="min-w-full divide-y divide-line-100 text-sm" data-an-stores data-an-sort-rows>
				<thead class="bg-paper">
					<tr>
						<th scope="col" data-card="title" class="<?= UI_TH ?>">Toko</th>
						<th scope="col" class="<?= UI_TH ?> text-right">Kunjungan</th>
						<th scope="col" class="<?= UI_TH ?> text-right">Cust. baru</th>
						<th scope="col" class="<?= UI_TH ?>">Konversi</th>
						<th scope="col" class="<?= UI_TH ?> text-right">Nilai</th>
						<th scope="col" class="<?= UI_TH ?> text-right">Per kunjungan</th>
						<th scope="col" class="<?= UI_TH ?> text-right">Sample</th>
					</tr>
				</thead>
				<tbody class="divide-y divide-line-100">
					<?php foreach ($shown as $r): ?>
						<tr class="hover:bg-paper" data-an-store="<?= $r['id'] ?>" <?php foreach ($r['rank'] as $k => $n): ?>data-rank-<?= $k ?>="<?= $n ?>" <?php endforeach; ?>>
							<td class="<?= UI_TD ?> min-w-48"><a href="<?= $detail($r['id']) ?>" class="underline-offset-2 hover:underline">
								<span class="block font-medium text-ink-900"><?= html_escape($r['nama']) ?></span></a>
								<span class="block text-xs text-ink-600"><?= html_escape($r['kota']) ?> · <?= html_escape($r['retailer']) ?></span>
								<?php if ($r['menurun'] || ! $r['aktif']): ?><span class="mt-1 flex flex-wrap gap-1">
									<?= $r['menurun'] ? $tag('Menurun', 'border-brand-pink-700/50 bg-brand-pink-100 text-brand-pink-800', 'data-an-flag="menurun"') : '' ?>
									<?= $r['aktif'] ? '' : $tag('Nonaktif', 'border-line-300 bg-line-100 text-ink-700', 'data-an-flag="nonaktif"') ?></span><?php endif; ?></td>
							<td class="<?= UI_TD ?> whitespace-nowrap text-right tabular"><span class="font-semibold text-ink-900" data-an-cell="kunjungan"><?= angka($r['kunjungan']) ?></span>
								<span class="block text-xs text-ink-600" data-an-cell="hari"><?= angka($r['hari']) ?> hari<?= $r['per_hari'] !== NULL ? ' · '.$per_hari($r['per_hari']).'/hari' : '' ?></span></td>
							<td class="<?= UI_TD ?> whitespace-nowrap text-right tabular text-ink-700" data-an-cell="baru"><?= angka($r['baru']) ?></td>
							<td class="<?= UI_TD ?> whitespace-nowrap tabular" data-an-cell="konversi"><span class="flex items-center gap-3">
								<?= $bar((int) $r['konversi'], 'hidden w-28 xl:block') ?><span><?= $conv($r) ?></span></span></td>
							<td class="<?= UI_TD ?> whitespace-nowrap text-right tabular"><span class="font-semibold text-ink-900" data-an-cell="nilai"><?= $money($r['nilai']) ?></span>
								<?php if ($r['nilai_lalu'] > 0): ?><span class="block text-xs" data-an-cell="trend"><?= trend_persen($r['nilai'], $r['nilai_lalu']) ?></span><?php endif; ?></td>
							<td class="<?= UI_TD ?> whitespace-nowrap text-right tabular text-ink-700" data-an-cell="per"><?= $r['kunjungan'] ? $money($r['per_kunjungan']) : '—' ?></td>
							<td class="<?= UI_TD ?> whitespace-nowrap text-right tabular text-ink-700" data-an-cell="sample"><?= angka($r['sample']) ?> pcs</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
	<?php endif; ?>
	<?php if ($quiet): ?>
		<div class="border-t border-line-200 bg-paper px-5 py-4" data-an-quiet>
			<p class="mb-3 text-sm text-ink-600"><b class="font-semibold text-ink-900">Sepi · <?= angka(count($quiet)) ?> toko</b>
				BA bertugas, tetapi tidak ada LogBook di periode ini</p>
			<ul class="grid gap-2 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-6">
				<?php foreach ($quiet as $r): ?>
					<li data-an-quiet-item="<?= $r['id'] ?>"><a href="<?= $detail($r['id']) ?>"
						class="block rounded-md border border-line-200 bg-white px-3 py-2 text-sm transition-colors hover:border-line-300 hover:bg-line-100">
						<span class="block truncate font-medium text-ink-900"><?= html_escape($r['nama']) ?></span>
						<span class="block truncate text-xs text-ink-600"><?= html_escape($r['kota']) ?> · <?= angka($r['ba']) ?> BA</span></a></li>
				<?php endforeach; ?>
			</ul>
		</div>
	<?php endif; ?>
	<?php if ($rows): ?>
		<p class="border-t border-line-200 px-5 py-3 text-xs text-ink-600"><em>Hari</em> = hari BA di toko yang berisi LogBook. <em>Konversi</em> = kunjungan
			yang membeli ÷ kunjungan. Nilai dari pembelian yang dicatat BA di LogBook (harga toko mitra), dibanding periode lalu yang sama panjang.</p>
	<?php endif; ?>
</section>

<div class="mb-6 grid grid-cols-1 items-start gap-6 min-[1440px]:grid-cols-[minmax(0,5fr)_minmax(0,7fr)]">
	<section class="<?= UI_CARD ?> min-w-0" aria-labelledby="an-kota-title">
		<?= $head('an-kota-title', 'Per kota', angka(count($kota)).' kota · urut dari nilai terbesar') ?>
		<?php if ( ! $kota): ?><p class="px-5 py-4 text-sm text-ink-600">Belum ada data.</p><?php else: ?>
			<div class="<?= UI_TABLE_WRAP ?>" tabindex="0" role="region" aria-label="Per kota">
				<table data-cards class="min-w-full divide-y divide-line-100 text-sm" data-an-group="kota">
					<thead class="bg-paper">
						<tr>
							<th scope="col" data-card="title" class="<?= UI_TH ?>">Kota</th>
							<th scope="col" class="<?= UI_TH ?> text-right">Toko</th>
							<th scope="col" class="<?= UI_TH ?> text-right">Kunjungan</th>
							<th scope="col" class="<?= UI_TH ?> text-right">Konversi</th>
							<th scope="col" class="<?= UI_TH ?> text-right">Nilai</th>
						</tr>
					</thead>
					<tbody class="divide-y divide-line-100">
						<?php foreach ($kota as $r): $none = ! $r['kunjungan']; ?>
							<tr data-an-group-row="<?= html_escape($r['nama']) ?>" class="<?= $none ? 'text-ink-500' : '' ?>">
								<td class="<?= UI_TD ?> font-medium <?= $none ? '' : 'text-ink-900' ?>"><?= html_escape($r['nama']) ?></td>
								<td class="<?= UI_TD ?> whitespace-nowrap text-right tabular" data-an-cell="aktif"><?= angka($r['aktif']) ?></td>
								<td class="<?= UI_TD ?> whitespace-nowrap text-right tabular" data-an-cell="kunjungan"><?= angka($r['kunjungan']) ?></td>
								<td class="<?= UI_TD ?> whitespace-nowrap text-right tabular" data-an-cell="konversi"><?= $none ? '—' : $r['konversi'].'%'
									.($r['kunjungan'] < $few ? ' <span class="text-xs text-ink-600" data-an-few>· sedikit</span>' : '') ?></td>
								<td class="<?= UI_TD ?> whitespace-nowrap text-right tabular"><span class="flex items-center justify-end gap-2">
									<?= $bar($r['nilai'] * 100 / $top, 'hidden w-12 xl:block') ?><span class="font-semibold <?= $none ? '' : 'text-ink-900' ?>"
									data-an-cell="nilai"><?= $none ? '—' : $money($r['nilai']) ?></span></span>
									<?php if ( ! $none && $r['aktif'] > 1): ?><span class="block text-xs text-ink-600"><?= rupiah_singkat($r['per_toko']) ?>/toko</span><?php endif; ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
		<?php endif; ?>
	</section>
	<?php $this->load->view('analitik/_tim_jam'); ?>
</div>

<?= page_script('analitik-urut') ?>
