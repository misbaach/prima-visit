<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Laporan Pembeli Online (Pdc_online_laporan::index, seri v2 PR 4 — dulu tab Online Analitik PDC; tata letak revisi UI PR B). Variabel:
 * $period, $query (periode), $f (kanal, provinsi, kota, banding), $sum & $prev (Online_buyer_model::summary), $mulai (awal data online),
 * $heat & $pos (peta jam online & kasir; $pos NULL tanpa ?banding=toko), $areas (Online_analytics_model::areas), $crumbs, $trend (12 bulan),
 * $items (5 produk terlaris), $gone & $gone_rows (pembeli mulai menghilang: jumlah & 5 belanja terbesar), $due, $advice
 * (Online_analytics_model::advice), penanda (_online_penanda.php, PR 5), pelanggan lama (_online_kembali.php, PR F), $gap (banner hari
 * sepi, Online_marker_model::gap_of — revisi UI PR G bersama Lompat ke & chip KPI). Unduh PDF = cetak browser; navigasi & tombol print:hidden.
 */
$kq    = array_filter(array('kanal' => $f['kanal'], 'banding' => $f['banding']), 'strlen');
$aq    = array_filter(array('provinsi' => $f['provinsi'], 'kota' => $f['kota'],
	'area' => $areas['sort'] === 'pembeli' ? '' : $areas['sort']), 'strlen');
$url   = function (array $over = array(), $area = TRUE) use ($query, $kq, $aq) {
	return site_url('pdc/online/laporan').'?'.http_build_query(array_filter(array_merge($query + $kq + ($area ? $aq : array()), $over), 'strlen'));
};
$pct   = function ($a, $b) { return $b > 0 ? str_replace('.', ',', (string) round($a * 100 / $b, 1)).'%' : '—'; };
$peak  = function ($grid, $unit) { return Online_analytics_model::peak_text($grid, $unit); };
$seg   = function ($s) use ($f) { return site_url('pdc/online').'?'.http_build_query(array_filter(array('pembeli' => $s, 'kanal' => $f['kanal']), 'strlen')); };
$kanal = array('' => 'Semua kanal') + Online_buyer_filter::PLATFORMS;
$day   = function ($t) { return tanggal_indo($t, 'short').' '.date('Y', strtotime($t)); };
$ago   = function ($t) { return (int) round((strtotime(date('Y-m-d')) - strtotime(substr($t, 0, 10))) / 86400); };
$span  = $gone_rows ? max(array_map(function ($b) use ($ago) { return $ago($b['pesanan_terakhir']); }, $gone_rows)) * 1.1 : 1;
// pembeli lama dari sebelum awal data terhitung "baru" → angka kembali terlalu rendah bila data baru mulai < 90 hari sebelum periode
$thin  = $mulai && $mulai > date('Y-m-d', strtotime($period['dari'].' -90 days'));
$acts  = array(
	'waktunya' => array($seg('waktunya'), $due ? 'Lihat '.angka($due) : '', 'bg-accent-soft text-accent-strong'),
	'menghilang' => array($seg('menghilang').'&urut=belanja', $gone ? 'Lihat '.angka($gone) : '', 'bg-amber-100 text-amber-900'),
	'kembali' => array(site_url('pdc/online/pola'), 'Pola produk', 'bg-red-50 text-red-800'),
	'omzet' => array('#online-an-marks-title', 'Lihat penanda', 'bg-red-50 text-red-800'),
	'jam' => array('#online-an-heat-title', 'Lihat peta jam', 'bg-line-100 text-ink-700'),
	'baru' => array(site_url('pdc/online/pola'), 'Pola produk', 'bg-brand-mint-100 text-brand-mint-800'),
);
$cek   = function ($on, $attr, $why) {
	return $on ? ' <span class="ml-1 rounded bg-amber-100 px-1.5 py-0.5 text-xs font-semibold text-amber-900" title="'.$why.'" '.$attr.'>cek</span>' : '';
};
$late  = 'Data beberapa hari terakhir belum lengkap — lihat banner di atas.';
$was   = function ($chip, $text) { return $chip.' <span class="ml-1">'.$text.'</span>'; };
$range = function ($a, $b) {
	return substr($a, 0, 7) === substr($b, 0, 7) ? (int) substr($a, 8).'–'.tanggal_indo($b, 'short') : tanggal_indo($a, 'short').' – '.tanggal_indo($b, 'short');
};
$jump  = array_filter(array('ringkasan' => 'Ringkasan', 'advice-title' => 'Perlu dilakukan', 'compare' => $marker ? 'Dampak penanda' : '',
	'heat-title' => 'Jam ramai', 'gone-title' => 'Menghilang', 'loyal-title' => $can_impact ? 'Belanja lagi' : '', 'area-title' => 'Area', 'items-title' => 'Produk'));
$terms = array(
	'Pembeli baru' => 'Pesanan pertamanya seumur jatuh di periode ini.',
	'Pembeli kembali' => 'Belanja di periode ini dan pernah belanja sebelum periode ini.',
	'Pelanggan lama' => 'Belanja di periode ini dan sampai akhir periode sudah punya 2 pesanan atau lebih.',
	'Biasanya tiap N hari' => 'Rentang hari belanja pertama–terakhir dibagi (jumlah hari belanja − 1); dua pesanan di hari yang sama dihitung satu.',
	'Waktunya belanja lagi' => 'Sejak belanja terakhir sudah lewat jarak biasanya, belum sampai 2×.',
	'Mulai menghilang' => 'Belum belanja lagi lebih dari 2× jarak biasanya; hanya pembeli dengan minimal 3 hari belanja.',
	'Reseller' => 'Ditandai tim PDC di profil, atau kemungkinan reseller: ≥ 3 pcs barang yang sama di ≥ 2 pesanan.',
	'Pembeli ulang (daerah)' => 'Pembeli di periode ini yang seumur sudah belanja 2× atau lebih.',
	'Omzet' => 'Nilai barang setelah diskon, tanpa ongkir, dari pesanan selesai.',
	'Periode lalu' => 'Rentang yang sama panjang tepat sebelum periode terpilih (Bulan ini ↔ bulan lalu di tanggal yang sama).',
);
?>

<?php $this->load->view('pdc/_online_head', array('current' => 'laporan',
	'actions' => '<button type="button" class="'.UI_BTN_PRIMARY.'" data-print data-online-an-pdf>'.icon('download', 'h-4 w-4').' Unduh PDF</button>')); ?>
<h2 class="mb-1 hidden text-xl font-semibold text-ink-900 print:block">Laporan Pembeli Online</h2>

<div class="print:hidden">
	<?php ob_start(); ?>
	<nav class="<?= UI_TABS ?> w-fit max-w-full" aria-label="Kanal" data-online-an-kanal="<?= $f['kanal'] ?: 'semua' ?>">
		<?php foreach ($kanal as $k => $text): $on = $f['kanal'] === $k; ?>
			<a href="<?= $url(array('kanal' => $k)) ?>" class="<?= $on ? UI_TAB_ACTIVE : UI_TAB ?>" <?= $on ? 'aria-current="true"' : '' ?>><?= $k === '' ? 'Semua' : $text ?></a>
		<?php endforeach; ?>
	</nav>
	<?php $this->load->view('partials/period', array('period' => $period, 'base' => 'pdc/online/laporan', 'keep' => $kq + $aq, 'side' => ob_get_clean())); ?>
</div>
<p class="mb-4 hidden text-sm text-ink-700 print:block" data-online-an-print-period>Periode <?= $day($period['dari']) ?> – <?= $day($period['sampai']) ?>
	dibanding <?= $day($period['prev_dari']) ?> – <?= $day($period['prev_sampai']) ?> · <?= $kanal[$f['kanal']] ?> · dicetak <?= $day(date('Y-m-d')) ?></p>

<nav class="mb-4 flex items-center gap-2 overflow-x-auto print:hidden" aria-label="Lompat ke bagian laporan" data-online-an-jump>
	<span class="shrink-0 text-sm text-ink-600">Lompat ke</span>
	<?php foreach ($jump as $id => $text): ?>
		<a href="#online-an-<?= $id ?>" class="inline-flex min-h-11 shrink-0 items-center whitespace-nowrap rounded-full border border-line-300 bg-white px-3 text-sm
			font-medium text-ink-700 transition-colors hover:border-line-500 hover:text-ink-900 mouse:lg:min-h-0 mouse:lg:py-1"><?= $text ?></a>
	<?php endforeach; ?>
</nav>

<?php if ($gap): ?>
	<div class="mb-4 flex flex-wrap items-start gap-3 rounded-lg border border-amber-300 bg-amber-50 px-4 py-3 sm:flex-nowrap sm:items-center" role="status"
		data-online-an-gap>
		<span class="grid h-8 w-8 shrink-0 place-items-center rounded-full bg-amber-100 text-amber-900"><?= icon('warning', 'h-5 w-5') ?></span>
		<p class="min-w-0 flex-1 basis-60 text-sm text-ink-900"><span class="font-semibold">Pesanan <?= $range($gap['dari'], $gap['sampai']) ?> hampir kosong</span>
			(<?= $gap['min'] === $gap['max'] ? angka($gap['min']) : angka($gap['min']).'–'.angka($gap['max']) ?> per hari, padahal
			<?= $range($gap['base_dari'], $gap['base_sampai']) ?> rata-rata <?= angka(round($gap['avg'])) ?> per hari). Kemungkinan besar data Jubelio
			belum masuk, bukan pembeli berhenti. Semua angka periode ini, termasuk dampak penanda, bisa berubah setelah sinkron.</p>
		<?php if ($can_settings): ?>
			<a href="<?= site_url('pdc/pengaturan/sinkronisasi') ?>" class="<?= UI_BTN ?> ml-11 shrink-0 sm:ml-0 print:hidden" data-online-an-gap-check>Cek sinkron Jubelio</a>
		<?php endif; ?>
	</div>
<?php endif; ?>

<section id="online-an-ringkasan" class="mb-6 grid grid-cols-2 gap-4 sm:grid-cols-3 xl:grid-cols-5" aria-label="Ringkasan pesanan online">
	<?= stat_tile('Pesanan', angka($sum['pesanan']), array('attr' => 'data-online-an-kpi="pesanan"',
		'label_html' => 'Pesanan'.$cek($gap, 'data-online-an-gap-cek', $late),
		'sub' => array($was(trend_persen($sum['pesanan'], $prev['pesanan'], 'chip'), 'lalu '.angka($prev['pesanan']))))) ?>
	<?= stat_tile('Omzet', rupiah_singkat($sum['omzet']), array('attr' => 'data-online-an-kpi="omzet"', 'size' => 'whitespace-nowrap text-2xl',
		'label_html' => 'Omzet'.$cek($gap, 'data-online-an-gap-cek', $late), 'value_attr' => 'title="'.rupiah($sum['omzet']).'"',
		'sub' => array($was(trend_persen($sum['omzet'], $prev['omzet'], 'chip'), 'lalu '.rupiah_singkat($prev['omzet']))))) ?>
	<?= stat_tile('Rata-rata per pesanan', rupiah_singkat($sum['rata']), array('attr' => 'data-online-an-kpi="rata"', 'size' => 'whitespace-nowrap text-2xl',
		'value_attr' => 'title="'.rupiah($sum['rata']).'"', 'sub' => array($was(trend_persen($sum['rata'], $prev['rata'], 'chip'), 'omzet ÷ pesanan')))) ?>
	<?= stat_tile('Pembeli', angka($sum['pembeli']), array('attr' => 'data-online-an-kpi="pembeli"',
		'sub' => array($was(trend_persen($sum['pembeli'], $prev['pembeli'], 'chip'), 'lalu '.angka($prev['pembeli']))))) ?>
	<?= stat_tile('Pembeli kembali', $pct($sum['kembali'], $sum['pembeli']), array('attr' => 'data-online-an-kpi="kembali"',
		'class' => 'col-span-2 sm:col-span-1', 'label_html' => 'Pembeli kembali'.$cek($thin, 'data-online-an-thin', 'Pembeli lama sebelum awal data terhitung baru.'), 'sub' => array_filter(array(
		'<span class="rounded bg-line-100 px-1.5 py-0.5 font-semibold text-ink-700">lalu '.$pct($prev['kembali'], $prev['pembeli']).'</span>',
		angka($sum['kembali']).' kembali · '.angka($sum['baru']).' baru', $thin ? '<span class="text-amber-800">Data online baru mulai '.$day($mulai)
		.'</span>' : '')))) ?>
</section>

<div class="mb-6 grid gap-6 xl:grid-cols-3">
	<section class="<?= UI_CARD ?> min-w-0 xl:col-span-2" aria-labelledby="online-an-advice-title" data-online-an-advice>
		<div class="flex flex-wrap items-baseline gap-x-3 border-b border-line-200 px-5 py-4">
			<h2 id="online-an-advice-title" class="text-base font-semibold text-ink-900">Yang perlu dilakukan</h2>
			<p class="text-sm text-ink-600">urut prioritas · keputusan tetap di tim</p>
		</div>
		<?php if ( ! $advice): ?>
			<p class="px-5 py-4 text-sm text-ink-600">Belum ada saran untuk periode ini.</p>
		<?php else: ?>
			<ul class="divide-y divide-line-100">
				<?php foreach ($advice as $k => $t): list($href, $go, $tone) = $acts[$k]; ?>
					<li class="flex items-start gap-3 px-5 py-3" data-online-an-tip="<?= $k ?>">
						<span class="grid h-10 min-w-10 shrink-0 place-items-center rounded-md px-2 text-sm font-semibold tabular <?= $tone ?>">
							<?= $t['n'] !== NULL ? $t['n'] : icon('clock', 'h-5 w-5') ?></span>
						<div class="flex min-w-0 flex-1 flex-wrap items-center justify-between gap-x-4 gap-y-2">
							<div class="min-w-0">
								<p class="font-medium text-ink-900"><?= html_escape($t['judul']) ?></p>
								<p class="text-sm text-ink-600"><?= html_escape($t['teks']) ?></p>
							</div>
							<a href="<?= $href ?>" class="<?= UI_BTN ?> shrink-0 print:hidden"><?= $go ?></a>
						</div>
					</li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>
	</section>

	<?php $this->load->view('pdc/_online_penanda', array('url' => $url, 'scope_default' => 'online')); ?>
</div>

<div class="mb-6 grid gap-6 xl:grid-cols-5">
	<section class="<?= UI_CARD ?> min-w-0 xl:col-span-3" aria-labelledby="online-an-heat-title" data-online-an-heat-card>
		<div class="flex flex-wrap items-start justify-between gap-3 border-b border-line-200 px-5 py-4">
			<div class="min-w-0">
				<h2 id="online-an-heat-title" class="text-base font-semibold text-ink-900">Hari &amp; jam ramai</h2>
				<p class="text-sm text-ink-600">Jumlah pesanan online per jam (waktu pesanan dibuat).
					<span class="font-medium text-ink-900" data-online-an-peak><?= $peak($heat, 'pesanan') ?></span></p>
			</div>
			<a href="<?= $url(array('banding' => $pos ? '' : 'toko')) ?>" class="<?= UI_BTN ?> print:hidden" data-online-an-compare="<?= $pos ? 'tutup' : 'buka' ?>">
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

	<section class="<?= UI_CARD ?> flex min-w-0 flex-col xl:col-span-2" aria-labelledby="online-an-gone-title" data-online-an-gone>
		<div class="flex flex-wrap items-start justify-between gap-3 border-b border-line-200 px-5 py-4">
			<div class="min-w-0">
				<h2 id="online-an-gone-title" class="flex items-center gap-2 text-base font-semibold text-ink-900">Mulai menghilang
					<span class="rounded-full bg-amber-100 px-2 py-0.5 text-sm tabular text-amber-900" data-online-an-gone-count><?= angka($gone) ?></span></h2>
				<p class="text-sm text-ink-600">lewat 2× jarak biasanya · belanja terbesar dulu</p>
			</div>
			<?php if ($gone): ?>
				<a href="<?= $seg('menghilang').'&urut=belanja' ?>" class="<?= UI_BTN ?> print:hidden" data-online-an-gone-all>Lihat semua <?= angka($gone) ?></a>
			<?php endif; ?>
		</div>
		<?php if ( ! $gone_rows): ?>
			<?= empty_state('Tidak ada yang mulai menghilang', 'Pembeli dengan minimal 3 hari belanja masih belanja sesuai jaraknya.', 'users') ?>
		<?php else: ?>
			<ul class="flex-1 divide-y divide-line-100">
				<?php foreach ($gone_rows as $b): $n = $ago($b['pesanan_terakhir']); ?>
					<li class="px-5 py-3" data-online-an-gone-row="<?= $b['id'] ?>">
						<div class="flex flex-wrap items-baseline justify-between gap-x-3">
							<p class="min-w-0"><a href="<?= site_url('pdc/online/'.$b['id']) ?>" class="font-medium text-ink-900 hover:text-accent-strong"><?=
								html_escape(Online_profile_model::name($b)) ?></a><?php if ((int) $b['hari'] === 3): ?>
								<span class="ml-1 rounded bg-line-100 px-1.5 py-0.5 text-xs font-medium text-ink-700" title="Baru 3 hari belanja: jarak biasanya belum pasti"
									data-online-an-gone-thin>data tipis</span><?php endif; ?></p>
							<span class="text-sm font-semibold tabular text-ink-900"><?= rupiah_singkat($b['total_belanja']) ?>
								<span class="font-normal text-ink-600">· <?= angka($b['jumlah_pesanan']) ?>× belanja</span></span>
						</div>
						<div class="mt-2 flex items-center gap-3">
							<span class="relative h-2 flex-1 rounded-full bg-line-100" aria-hidden="true">
								<span class="absolute inset-y-0 left-0 rounded-full bg-amber-500" style="width: <?= min(100, round($n * 100 / $span, 1)) ?>%"></span>
								<span class="absolute -inset-y-1 w-0.5 rounded bg-ink-900" style="left: <?= min(100, round($b['jarak'] * 100 / $span, 1)) ?>%"></span>
							</span>
							<span class="whitespace-nowrap text-xs font-medium tabular text-ink-700">tiap <?= angka($b['jarak']) ?> hr · sudah <?= angka($n) ?> hr</span>
						</div>
						<p class="mt-1 text-xs text-ink-600"><?= Online_buyer_filter::PLATFORMS[$b['platform']] ?> · terakhir <?= $day($b['pesanan_terakhir']) ?></p>
					</li>
				<?php endforeach; ?>
			</ul>
			<p class="border-t border-line-200 px-5 py-3 text-xs text-ink-600">Garis hitam = jarak biasanya · batang = sudah berapa hari tidak belanja.</p>
		<?php endif; ?>
	</section>
</div>

<div class="mb-6 grid gap-6 xl:items-start <?= $can_impact ? 'xl:grid-cols-2' : '' ?>">
	<?php if ($can_impact) $this->load->view('pdc/_online_kembali', compact('thin', 'day', 'pct')); // kartu dampak & pelanggan lama: analitik.dampak ?>
	<?php $this->load->view('pdc/_online_tren'); ?>
</div>

<div class="mb-6 grid gap-6 xl:grid-cols-2 xl:items-start">
	<?php $this->load->view('pdc/_online_area', array('url' => $url)); ?>
	<?php $this->load->view('pdc/_online_produk'); ?>
</div>

<section class="<?= UI_CARD ?>" aria-labelledby="online-an-terms-title" data-online-an-glossary>
	<h2 id="online-an-terms-title" class="border-b border-line-200 px-5 py-4 text-base font-semibold text-ink-900">Arti istilah</h2>
	<dl class="grid gap-x-6 gap-y-3 px-5 py-4 text-sm sm:grid-cols-2 lg:grid-cols-3">
		<?php foreach ($terms as $term => $text): ?>
			<div><dt class="font-semibold text-ink-900"><?= $term ?></dt><dd class="text-ink-700"><?= $text ?></dd></div>
		<?php endforeach; ?>
	</dl>
</section>
