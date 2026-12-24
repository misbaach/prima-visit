<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Detail satu produk Retail (Analitik::produk). Variabel: $period, $f, $query, $id, $item, $prev (qty_lalu, nilai_lalu), $repeat
 * (ulang, jeda, basis), $trend (qty, nilai), $kota, $toko, $ba (rincian), $profile (total, gender, usia, kulit, kebutuhan), $pairs
 * (ka = produk ini), $names, $samples (baru, rows) — Retail_product_analytics_model::detail; $cities, $retailers, $stores (saringan).
 */
$daily  = $period['grain'] === 'hari';
$it     = $item;
$detail = function ($k) use ($query) { return site_url('analitik/produk/'.(int) $k).($query ? '?'.http_build_query($query) : ''); };
$range  = rentang_tanggal($period['dari'], $period['sampai']);
$few    = Retail_product_analytics_model::FEW;
$head   = function ($hid, $title, $sub) {
	return '<div class="border-b border-line-200 px-5 py-4"><h2 id="'.$hid.'" class="text-base font-semibold text-ink-900">'.$title.'</h2>'
		.'<p class="text-sm text-ink-600">'.$sub.'</p></div>';
};
$empty  = function ($text) { return '<p class="px-5 py-4 text-sm text-ink-600">'.$text.'</p>'; };
// daftar label => jumlah dengan batang % dari $total (profil pembeli)
$bars   = function (array $counts, $total, $key) {
	$out = '<ul class="mt-2 space-y-2" data-an-profile="'.$key.'">';
	foreach ($counts as $label => $n) {
		$pct  = $total ? round($n * 100 / $total) : 0;
		$out .= '<li class="text-sm"><div class="flex justify-between gap-2"><span class="truncate text-ink-700">'.html_escape($label).'</span>'
			.'<span class="shrink-0 tabular text-ink-600"><span class="font-semibold text-ink-900">'.angka($n).'</span> · '.$pct.'%</span></div>'
			.'<div class="mt-1 h-1.5 overflow-hidden rounded-full bg-line-100" aria-hidden="true"><div class="h-full rounded-full bg-viz-series" style="width: '
			.max(2, $pct).'%"></div></div></li>';
	}
	return $out.'</ul>';
};
// tabel rincian per kota / toko: $sub_col = kolom angka keempat (toko | kunjungan)
$table  = function (array $rows, $label, $sub_col, $attr) {
	$out = '<div class="'.UI_TABLE_WRAP.'" tabindex="0" role="region" aria-label="'.html_escape($label).'"><table data-cards class="min-w-full divide-y divide-line-100 text-sm" '.$attr.'>'
		.'<thead class="bg-paper"><tr><th scope="col" data-card="title" class="'.UI_TH.'">'.html_escape($label).'</th>'
		.'<th scope="col" class="'.UI_TH.' text-right">Unit</th><th scope="col" class="'.UI_TH.' text-right">Nilai</th>'
		.'<th scope="col" class="'.UI_TH.' text-right">'.($sub_col === 'toko' ? 'Toko' : 'Kunjungan').'</th></tr></thead><tbody class="divide-y divide-line-100">';
	foreach ($rows as $r) {
		$out .= '<tr data-an-row="'.(int) $r['id'].'"><td class="'.UI_TD.'"><span class="block font-medium text-ink-900">'.html_escape($r['nama']).'</span>'
			.(isset($r['kota']) ? '<span class="block text-xs text-ink-600">'.html_escape($r['kota']).'</span>' : '').'</td>'
			.'<td class="'.UI_TD.' text-right font-medium tabular text-ink-900" data-an-cell="qty">'.angka((float) $r['qty']).'</td>'
			.'<td class="'.UI_TD.' whitespace-nowrap text-right tabular text-ink-700">'.rupiah($r['nilai']).'</td>'
			.'<td class="'.UI_TD.' text-right tabular text-ink-700">'.angka((int) $r[$sub_col]).'</td></tr>';
	}
	return $out.'</tbody></table></div>';
};
?>

<?= page_header(nama_ringkas($it['nama']), ($it['kode'] !== '' && $it['kode'] !== NULL ? 'Kode '.$it['kode'].' · ' : '').'pembelian yang dicatat BA di LogBook') ?>

<?php $this->load->view('analitik/_saring', array('base' => 'analitik/produk/'.$id)); ?>

<section class="mb-6 grid grid-cols-2 gap-4 xl:grid-cols-5" aria-label="Ringkasan produk">
	<?= stat_tile('Unit terjual', angka($it['qty']), array('unit' => 'pcs', 'attr' => 'data-an-kpi="qty"',
		'sub' => array(trend_persen($it['qty'], $prev['qty_lalu'], 'kata')))) ?>
	<?= stat_tile('Nilai', rupiah_singkat($it['nilai']), array('attr' => 'data-an-kpi="nilai"', 'value_attr' => 'title="'.rupiah($it['nilai']).'"',
		'sub' => array(trend_persen($it['nilai'], $prev['nilai_lalu'], 'kata')))) ?>
	<?= stat_tile('Kunjungan', angka($it['kunjungan']), array('attr' => 'data-an-kpi="kunjungan"', 'sub' => array(angka($it['pembeli']).' pembeli'))) ?>
	<?= stat_tile('Toko', angka($it['toko']), array('attr' => 'data-an-kpi="toko"', 'sub' => array('di '.angka(count($kota)).' kota'))) ?>
	<?= stat_tile('Beli ulang', $repeat['ulang'] === NULL ? '—' : $repeat['ulang'].'%', array('attr' => 'data-an-kpi="ulang"',
		'sub' => array($repeat['ulang'] !== NULL && $repeat['basis'] < $few ? 'data sedikit ('.$repeat['basis'].' pembeli)'
			: ($repeat['jeda'] === NULL ? 'belum ada pembelian ulang' : 'jeda rata-rata '.angka($repeat['jeda']).' hari')))) ?>
</section>

<div class="mb-6 grid grid-cols-1 gap-6 lg:grid-cols-2">
	<?php foreach (array('qty' => array('Unit terjual', 'pcs'), 'nilai' => array('Nilai', 'rupiah')) as $k => $c): ?>
		<section class="<?= UI_CARD ?> p-5" data-an-trend="<?= $k ?>">
			<h2 class="text-base font-semibold text-ink-900"><?= $c[0] ?> per <?= $period['grain'] ?></h2>
			<p class="text-sm text-ink-600"><?= $range ?>. Arahkan kursor atau ketuk batang untuk melihat angkanya.</p>
			<?php $this->load->view('partials/bar_chart', array('series' => $trend[$k], 'daily' => $daily, 'unit' => $c[1], 'label' => $c[0],
				'caption' => $c[0].' per '.$period['grain'])); ?>
		</section>
	<?php endforeach; ?>
</div>

<div class="mb-6 grid grid-cols-1 gap-6 lg:grid-cols-2">
	<section class="<?= UI_CARD ?>" aria-labelledby="an-city-title" data-an-cities>
		<?= $head('an-city-title', 'Per kota', 'Di kota mana produk ini paling laku') ?>
		<?= $kota ? $table($kota, 'Kota', 'toko', 'data-an-city-table') : $empty('Belum ada pembelian di periode ini.') ?>
	</section>
	<section class="<?= UI_CARD ?>" aria-labelledby="an-store-title" data-an-stores>
		<?= $head('an-store-title', Retail_product_analytics_model::TOP.' toko teratas', 'Toko dengan nilai penjualan produk ini terbesar') ?>
		<?= $toko ? $table($toko, 'Toko', 'kunjungan', 'data-an-store-table') : $empty('Belum ada pembelian di periode ini.') ?>
	</section>
</div>

<div class="grid grid-cols-1 items-start gap-6 lg:grid-cols-3">
	<section class="<?= UI_CARD ?>" aria-labelledby="an-profile-title" data-an-buyers="<?= (int) $profile['total'] ?>">
		<?= $head('an-profile-title', 'Profil pembeli', angka($profile['total']).' customer yang membeli di periode ini') ?>
		<?php if ( ! $profile['total']): ?><?= $empty('Belum ada pembeli di periode ini.') ?><?php else: ?>
			<div class="space-y-5 px-5 py-4">
				<?php foreach (array('gender' => 'Gender', 'usia' => 'Usia', 'kulit' => 'Tipe kulit', 'kebutuhan' => 'Kebutuhan kulit terbanyak') as $k => $label): ?>
					<?php if ($profile[$k]): ?>
						<div><h3 class="text-sm font-semibold text-ink-900"><?= $label ?></h3><?= $bars($profile[$k], $profile['total'], $k) ?></div>
					<?php endif; ?>
				<?php endforeach; ?>
				<?php if ($profile['total'] < $few): ?><p class="text-xs text-ink-600" data-an-few>Data sedikit — baca sebagai gambaran awal.</p><?php endif; ?>
			</div>
		<?php endif; ?>
	</section>

	<section class="<?= UI_CARD ?>" aria-labelledby="an-ba-title" data-an-bas>
		<?= $head('an-ba-title', 'Per BA', Retail_product_analytics_model::TOP.' BA yang paling banyak menjual produk ini') ?>
		<?php if ( ! $ba): ?><?= $empty('Belum ada penjualan di periode ini.') ?><?php endif; ?>
		<ul class="divide-y divide-line-100">
			<?php foreach ($ba as $b): ?>
				<li class="flex items-center justify-between gap-3 px-5 py-3 text-sm" data-an-ba="<?= (int) $b['id'] ?>">
					<span class="flex min-w-0 items-center gap-2"><?= avatar($b['nama'], 'h-7 w-7 text-xs') ?><span class="truncate font-medium text-ink-900"><?= html_escape($b['nama']) ?></span></span>
					<span class="shrink-0 text-right tabular"><span class="block font-semibold text-ink-900"><?= angka((float) $b['qty']) ?> pcs</span>
						<span class="block text-xs text-ink-600"><?= rupiah($b['nilai']) ?> · <?= angka($b['kunjungan']) ?> kunjungan</span></span>
				</li>
			<?php endforeach; ?>
		</ul>
	</section>

	<div class="space-y-6">
		<section class="<?= UI_CARD ?>" aria-labelledby="an-with-title" data-an-with>
			<?= $head('an-with-title', 'Sering dibeli bersama', 'Produk lain di kunjungan yang sama (minimal '.Retail_product_analytics_model::PAIR_MIN.' kunjungan)') ?>
			<?php if ( ! $pairs): ?><?= $empty('Belum ada pasangan yang berulang di periode ini.') ?><?php endif; ?>
			<ul class="divide-y divide-line-100">
				<?php foreach ($pairs as $pr): ?>
					<li class="flex items-center justify-between gap-3 px-5 py-3 text-sm" data-an-with-item="<?= (int) $pr['kb'] ?>">
						<a href="<?= $detail($pr['kb']) ?>" class="min-w-0 font-medium text-ink-900 underline-offset-2 hover:underline"><?= html_escape(nama_ringkas(isset($names[$pr['kb']]) ? $names[$pr['kb']] : '#'.$pr['kb'])) ?></a>
						<span class="shrink-0 text-right tabular"><span class="block font-semibold text-ink-900"><?= angka($pr['n']) ?> kunjungan</span>
							<?php if ($it['kunjungan'] > 0): ?><span class="block text-xs text-ink-600"><?= round($pr['n'] * 100 / $it['kunjungan']) ?>% kunjungan produk ini</span><?php endif; ?></span>
					</li>
				<?php endforeach; ?>
			</ul>
		</section>

		<section class="<?= UI_CARD ?>" aria-labelledby="an-sample-title" data-an-samples="<?= (int) $samples['baru'] ?>">
			<?= $head('an-sample-title', 'Sample sebelum membeli', 'Sample yang diterima ≤ '.Retail_product_analytics_model::SAMPLE_DAYS
				.' hari sebelum customer pertama kali membeli produk ini') ?>
			<?php if ( ! $samples['baru']): ?><?= $empty('Tidak ada customer yang pertama kali membeli produk ini di periode ini.') ?>
			<?php elseif ( ! $samples['rows']): ?><?= $empty(angka($samples['baru']).' customer pertama kali membeli; tidak ada yang menerima sample sebelumnya.') ?><?php endif; ?>
			<ul class="divide-y divide-line-100">
				<?php foreach ($samples['rows'] as $s): ?>
					<li class="flex items-center justify-between gap-3 px-5 py-3 text-sm" data-an-sample="<?= (int) $s['k'] ?>">
						<span class="min-w-0 truncate font-medium text-ink-900"><?= html_escape(nama_ringkas($s['nama'])) ?></span>
						<span class="shrink-0 text-right tabular"><span class="block font-semibold text-ink-900"><?= angka($s['pembeli']) ?> customer</span>
							<span class="block text-xs text-ink-600">dari <?= angka($samples['baru']) ?> pembeli pertama</span></span>
					</li>
				<?php endforeach; ?>
			</ul>
		</section>
	</div>
</div>
