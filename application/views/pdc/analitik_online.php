<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Analitik PDC tab Online (Pdc_analitik_online::index, Pembeli Online PR 3). Variabel: $period, $query (periode), $f (kanal, provinsi,
 * kota, banding), $sum & $prev (Online_buyer_model::summary), $heat & $pos (peta jam online & kasir; $pos NULL tanpa ?banding=toko),
 * $areas (Online_analytics_model::areas), $crumbs (kode => nama wilayah yang dibuka), $trend (12 bulan), $items (produk terlaris).
 */
$kq    = array_filter(array('kanal' => $f['kanal'], 'banding' => $f['banding']), 'strlen');
$aq    = array_filter(array('provinsi' => $f['provinsi'], 'kota' => $f['kota'],
	'area' => $areas['sort'] === 'pembeli' ? '' : $areas['sort']), 'strlen');
$url   = function (array $over = array(), $area = TRUE) use ($query, $kq, $aq) {
	return site_url('pdc/analitik/online').'?'.http_build_query(array_filter(array_merge($query + $kq + ($area ? $aq : array()), $over), 'strlen'));
};
$pct   = function ($a, $b) { return $b > 0 ? str_replace('.', ',', (string) round($a * 100 / $b, 1)).'%' : '—'; };
$peak  = function ($grid, $unit) {
	$p = Online_analytics_model::peak($grid);
	return $p ? 'Paling ramai '.Pdc_order_filter::DAYS[$p['d']].' '.Pdc_order_filter::hours_label((string) $p['h'], (string) $p['h'])
		.' ('.angka($p['n']).' '.$unit.')' : '';
};
$kanal = array('' => 'Semua kanal') + Online_buyer_filter::PLATFORMS;
?>

<?= page_header('Analitik', 'Pesanan selesai Shopee & Tokopedia dari Jubelio: kapan ramai, dari mana pembelinya, dan produk apa yang laku.') ?>

<?php $this->load->view('pdc/_analitik_tabs', array('tab' => 'online', 'query' => $query)); ?>

<?php $this->load->view('partials/period', array('period' => $period, 'base' => 'pdc/analitik/online', 'keep' => $kq + $aq)); ?>

<nav class="<?= UI_TABS ?> mb-5 w-fit max-w-full" aria-label="Kanal" data-online-an-kanal="<?= $f['kanal'] ?: 'semua' ?>">
	<?php foreach ($kanal as $k => $text): $on = $f['kanal'] === $k; ?>
		<a href="<?= $url(array('kanal' => $k)) ?>" class="<?= $on ? UI_TAB_ACTIVE : UI_TAB ?>" <?= $on ? 'aria-current="true"' : '' ?>><?= $text ?></a>
	<?php endforeach; ?>
</nav>

<section class="mb-6 grid grid-cols-2 gap-4 xl:grid-cols-4" aria-label="Ringkasan pesanan online">
	<?= stat_tile('Pesanan', angka($sum['pesanan']), array('attr' => 'data-online-an-kpi="pesanan"',
		'sub' => array(trend_persen($sum['pesanan'], $prev['pesanan'], 'kata')))) ?>
	<?= stat_tile('Omzet', rupiah_singkat($sum['omzet']), array('attr' => 'data-online-an-kpi="omzet"', 'size' => 'whitespace-nowrap text-2xl',
		'value_attr' => 'title="'.rupiah($sum['omzet']).'"', 'sub' => array(trend_persen($sum['omzet'], $prev['omzet'], 'kata'),
		'rata-rata '.rupiah_singkat($sum['rata']).' per pesanan'))) ?>
	<?= stat_tile('Pembeli', angka($sum['pembeli']), array('attr' => 'data-online-an-kpi="pembeli"',
		'sub' => array(trend_persen($sum['pembeli'], $prev['pembeli'], 'kata'), angka($sum['baru']).' pembeli baru'))) ?>
	<?= stat_tile('Pembeli ulang', $pct($sum['ulang'], $sum['pembeli']), array('attr' => 'data-online-an-kpi="ulang"',
		'sub' => array(angka($sum['ulang']).' pembeli dengan ≥ 2 pesanan', 'periode lalu '.$pct($prev['ulang'], $prev['pembeli'])))) ?>
</section>

<section class="<?= UI_CARD ?> mb-6 min-w-0" aria-labelledby="online-an-heat-title" data-online-an-heat-card>
	<div class="flex flex-wrap items-start justify-between gap-3 border-b border-line-200 px-5 py-4">
		<div class="min-w-0">
			<h2 id="online-an-heat-title" class="text-base font-semibold text-ink-900">Hari &amp; jam ramai</h2>
			<p class="text-sm text-ink-600">Jumlah pesanan online per jam (waktu pesanan dibuat).
				<span class="font-medium text-ink-900" data-online-an-peak><?= $peak($heat, 'pesanan') ?></span></p>
		</div>
		<a href="<?= $url(array('banding' => $pos ? '' : 'toko')) ?>" class="<?= UI_BTN ?>" data-online-an-compare="<?= $pos ? 'tutup' : 'buka' ?>">
			<?= icon('store', 'h-4 w-4') ?> <?= $pos ? 'Sembunyikan toko fisik' : 'Bandingkan dengan toko fisik' ?></a>
	</div>
	<?php if ( ! $sum['pesanan']): ?>
		<?= empty_state('Belum ada pesanan online', 'Tidak ada pesanan Shopee / Tokopedia di periode ini.', 'clock') ?>
	<?php else: ?>
		<?php $this->load->view('pdc/_peta_jam', array('heat' => $heat, 'unit' => 'pesanan', 'name' => 'online-an',
			'label' => 'Peta pesanan online per hari dan jam', 'href' => NULL)); ?>
	<?php endif; ?>
	<?php if ($pos): ?>
		<div class="border-t border-line-200 px-5 pt-4" data-online-an-pos>
			<h3 class="text-sm font-semibold text-ink-900">Kasir toko fisik (POS) — periode sama</h3>
			<p class="text-sm text-ink-600">Transaksi kasir Primaderma Center per jam.
				<span class="font-medium text-ink-900" data-online-an-pos-peak><?= $peak($pos, 'transaksi') ?></span></p>
		</div>
		<?php if ($pos['max']): ?>
			<?php $this->load->view('pdc/_peta_jam', array('heat' => $pos, 'unit' => 'transaksi', 'name' => 'online-an-pos',
				'label' => 'Peta transaksi kasir per hari dan jam', 'href' => NULL)); ?>
		<?php else: ?>
			<p class="px-5 pb-5 pt-2 text-sm text-ink-600">Belum ada transaksi kasir di periode ini.</p>
		<?php endif; ?>
	<?php endif; ?>
</section>

<?php $this->load->view('pdc/_online_area', array('url' => $url)); ?>

<?php $this->load->view('pdc/_online_tren'); ?>
