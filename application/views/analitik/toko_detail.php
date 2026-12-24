<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Detail satu toko Retail (Analitik::toko/<id>). Variabel: $period, $f, $query, $id, $store (store_row), $trend (kunjungan, nilai),
 * $ba, $produk, $peluang, $origin (total, tanpa, sama, luar, rows) — Retail_store_analytics_model::store_detail.
 */
$s       = $store;
$daily   = $period['grain'] === 'hari';
$range   = rentang_tanggal($period['dari'], $period['sampai']);
$product = function ($k) use ($period, $id) {
	return site_url('analitik/produk/'.(int) $k).'?'.http_build_query(Sales_period::query($period) + array('toko' => $id));
};
$head    = function ($hid, $title, $sub) {
	return '<div class="border-b border-line-200 px-5 py-4"><h2 id="'.$hid.'" class="text-base font-semibold text-ink-900">'.$title.'</h2>'
		.'<p class="text-sm text-ink-600">'.$sub.'</p></div>';
};
$empty   = function ($text) { return '<p class="px-5 py-4 text-sm text-ink-600">'.$text.'</p>'; };
$share   = function ($n, $of) { return $of ? round($n * 100 / $of) : 0; };
$o       = $origin;
$known   = $o['sama'] + $o['luar'];
?>

<?= page_header($s['nama'], $s['kota'].' · '.$s['retailer'].' · '.($s['aktif'] ? angka($s['ba']).' BA bertugas' : 'nonaktif')
	.' · dari LogBook BA') ?>

<?php $this->load->view('partials/period', array('period' => $period, 'base' => 'analitik/toko/'.$id, 'keep' => Retail_area_filter::query($f))); ?>

<section class="mb-6 grid grid-cols-2 gap-4 xl:grid-cols-5" aria-label="Ringkasan toko">
	<?= stat_tile('Kunjungan', angka($s['kunjungan']), array('attr' => 'data-an-kpi="kunjungan"',
		'sub' => array(trend_persen($s['kunjungan'], $s['kunjungan_lalu'], 'kata'), angka($s['hari']).' hari kerja'))) ?>
	<?= stat_tile('Nilai', rupiah_singkat($s['nilai']), array('attr' => 'data-an-kpi="nilai"', 'value_attr' => 'title="'.rupiah($s['nilai']).'"',
		'sub' => array(trend_persen($s['nilai'], $s['nilai_lalu'], 'kata')))) ?>
	<?= stat_tile('Konversi', $s['konversi'] === NULL ? '—' : $s['konversi'].'%', array('attr' => 'data-an-kpi="konversi"',
		'sub' => array(angka($s['beli']).' dari '.angka($s['kunjungan']).' kunjungan membeli'))) ?>
	<?= stat_tile('Customer baru', angka($s['baru']), array('attr' => 'data-an-kpi="baru"')) ?>
	<?= stat_tile('Sample', angka($s['sample']), array('unit' => 'pcs', 'attr' => 'data-an-kpi="sample"')) ?>
</section>

<div class="mb-6 grid grid-cols-1 gap-6 lg:grid-cols-2">
	<?php foreach (array('kunjungan' => array('Kunjungan', 'kunjungan'), 'nilai' => array('Nilai', 'rupiah')) as $k => $c): ?>
		<section class="<?= UI_CARD ?> p-5" data-an-trend="<?= $k ?>">
			<h2 class="text-base font-semibold text-ink-900"><?= $c[0] ?> per <?= $period['grain'] ?></h2>
			<p class="text-sm text-ink-600"><?= $range ?>. Arahkan kursor atau ketuk batang untuk melihat angkanya.</p>
			<?php $this->load->view('partials/bar_chart', array('series' => $trend[$k], 'daily' => $daily, 'unit' => $c[1], 'label' => $c[0],
				'caption' => $c[0].' per '.$period['grain'])); ?>
		</section>
	<?php endforeach; ?>
</div>

<div class="mb-6 grid grid-cols-1 items-start gap-6 lg:grid-cols-3">
	<section class="<?= UI_CARD ?>" aria-labelledby="an-ba-title" data-an-bas>
		<?= $head('an-ba-title', 'BA', 'BA yang bertugas & mencatat LogBook di toko ini, dengan kontribusi nilainya.') ?>
		<?php if ( ! $ba): ?><?= $empty('Belum ada BA yang bertugas atau mencatat LogBook.') ?><?php endif; ?>
		<ul class="divide-y divide-line-100">
			<?php foreach ($ba as $b): ?>
				<li class="flex items-center justify-between gap-3 px-5 py-3 text-sm" data-an-ba="<?= (int) $b['id'] ?>">
					<span class="min-w-0"><span class="flex items-center gap-2"><?= avatar($b['nama'], 'h-7 w-7 text-xs') ?><span class="truncate font-medium text-ink-900"><?= html_escape($b['nama']) ?></span></span>
						<span class="mt-0.5 block text-xs text-ink-600"><?= $b['ditugaskan'] ? 'ditugaskan di toko ini' : 'tidak ditugaskan di sini' ?></span></span>
					<span class="shrink-0 text-right tabular"><span class="block font-semibold text-ink-900"><?= $share($b['nilai'], $s['nilai']) ?>%</span>
						<span class="block text-xs text-ink-600"><?= rupiah_singkat($b['nilai']) ?> · <?= angka($b['kunjungan']) ?> kunjungan</span></span>
				</li>
			<?php endforeach; ?>
		</ul>
	</section>

	<section class="<?= UI_CARD ?>" aria-labelledby="an-top-title" data-an-top>
		<?= $head('an-top-title', 'Produk terlaris', Retail_store_analytics_model::TOP.' produk dengan nilai terbesar di toko ini.') ?>
		<?php if ( ! $produk): ?><?= $empty('Belum ada pembelian di periode ini.') ?><?php endif; ?>
		<ol class="divide-y divide-line-100">
			<?php foreach ($produk as $r): ?>
				<li class="flex items-center justify-between gap-3 px-5 py-3 text-sm" data-an-top-item="<?= (int) $r['k'] ?>">
					<a href="<?= $product($r['k']) ?>" class="min-w-0 font-medium text-ink-900 underline-offset-2 hover:underline"><?= html_escape(nama_ringkas($r['nama'])) ?></a>
					<span class="shrink-0 text-right tabular"><span class="block font-semibold text-ink-900"><?= rupiah_singkat($r['nilai']) ?></span>
						<span class="block text-xs text-ink-600"><?= angka($r['qty']) ?> pcs</span></span>
				</li>
			<?php endforeach; ?>
		</ol>
	</section>

	<section class="<?= UI_CARD ?>" aria-labelledby="an-chance-title" data-an-chances>
		<?= $head('an-chance-title', 'Peluang produk', 'Produk '.Retail_store_analytics_model::TOP.' terlaris di '.html_escape($s['kota']).' yang belum terjual di toko ini.') ?>
		<?php if ( ! $peluang): ?><?= $empty('Semua produk terlaris di kota ini sudah terjual di toko ini.') ?><?php endif; ?>
		<ul class="divide-y divide-line-100">
			<?php foreach ($peluang as $r): ?>
				<li class="flex items-center justify-between gap-3 px-5 py-3 text-sm" data-an-chance="<?= (int) $r['k'] ?>">
					<span class="min-w-0 font-medium text-ink-900"><?= html_escape(nama_ringkas($r['nama'])) ?></span>
					<span class="shrink-0 text-right text-xs tabular text-ink-600"><?= rupiah_singkat($r['nilai']) ?> di kota ini<span class="block"><?= angka($r['toko']) ?> toko</span></span>
				</li>
			<?php endforeach; ?>
		</ul>
	</section>
</div>

<section class="<?= UI_CARD ?>" aria-labelledby="an-origin-title" data-an-origin="<?= (int) $o['total'] ?>">
	<?= $head('an-origin-title', 'Asal customer', angka($o['total']).' customer yang tercatat di LogBook toko ini selama periode, menurut kecamatan di data customer.') ?>
	<?php if ( ! $o['total']): ?><?= $empty('Belum ada customer di periode ini.') ?><?php else: ?>
		<div class="grid grid-cols-1 gap-6 px-5 py-4 md:grid-cols-2">
			<div>
				<?php foreach (array('sama' => 'Dari kab/kota '.$s['kota'], 'luar' => 'Dari luar kab/kota') as $k => $label): $pct = $share($o[$k], $known); ?>
					<div class="mb-3 text-sm" data-an-origin-share="<?= $k ?>">
						<div class="flex justify-between gap-2"><span class="text-ink-700"><?= html_escape($label) ?></span>
							<span class="tabular text-ink-600"><span class="font-semibold text-ink-900"><?= angka($o[$k]) ?></span> · <?= $pct ?>%</span></div>
						<div class="mt-1 h-1.5 overflow-hidden rounded-full bg-line-100" aria-hidden="true"><div class="h-full rounded-full bg-viz-series" style="width: <?= max(2, $pct) ?>%"></div></div>
					</div>
				<?php endforeach; ?>
				<p class="text-xs text-ink-600" data-an-origin-share="tanpa"><?= angka($o['tanpa']) ?> customer belum diisi kecamatannya (tidak ikut persentase).</p>
			</div>
			<div>
				<h3 class="text-sm font-semibold text-ink-900">Kecamatan terbanyak</h3>
				<?php if ( ! $o['rows']): ?><p class="mt-2 text-sm text-ink-600">Belum ada customer dengan kecamatan.</p><?php endif; ?>
				<ol class="mt-2 space-y-1.5">
					<?php foreach ($o['rows'] as $r): ?>
						<li class="flex justify-between gap-2 text-sm" data-an-district>
							<span class="min-w-0"><span class="text-ink-900"><?= html_escape($r['kecamatan']) ?></span>
								<span class="text-xs text-ink-600">· <?= html_escape($r['kabupaten']) ?></span></span>
							<span class="shrink-0 font-semibold tabular text-ink-900"><?= angka($r['n']) ?></span>
						</li>
					<?php endforeach; ?>
				</ol>
			</div>
		</div>
	<?php endif; ?>
</section>
