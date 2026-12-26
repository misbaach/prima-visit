<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Laporan Pembeli Online (Pdc_online_laporan::index, seri v2 PR 4 — dulu tab Online Analitik PDC). Variabel: $period, $query (periode),
 * $f (kanal, provinsi, kota, banding), $sum & $prev (Online_buyer_model::summary), $heat & $pos (peta jam online & kasir; $pos NULL tanpa
 * ?banding=toko), $areas (Online_analytics_model::areas), $crumbs, $trend (12 bulan), $items (5 produk terlaris), $gone & $gone_rows
 * (pembeli mulai menghilang: jumlah & 5 belanja terbesar), $due, $advice (Online_analytics_model::advice), penanda (_online_penanda.php,
 * PR 5). Unduh PDF = cetak browser; navigasi & tombol print:hidden.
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
$tips  = array('waktunya' => $seg('waktunya'), 'menghilang' => $seg('menghilang').'&urut=belanja', 'baru' => site_url('pdc/online/pola'));
$kanal = array('' => 'Semua kanal') + Online_buyer_filter::PLATFORMS;
$day   = function ($t) { return tanggal_indo($t, 'short').' '.date('Y', strtotime($t)); };
$terms = array(
	'Pembeli baru' => 'Pesanan pertamanya seumur jatuh di periode ini.',
	'Pembeli kembali' => 'Belanja di periode ini dan pernah belanja sebelum periode ini.',
	'Biasanya tiap N hari' => 'Rentang hari belanja pertama–terakhir dibagi (jumlah hari belanja − 1); dua pesanan di hari yang sama dihitung satu.',
	'Waktunya belanja lagi' => 'Sejak belanja terakhir sudah lewat jarak biasanya, belum sampai 2×.',
	'Mulai menghilang' => 'Belum belanja lagi lebih dari 2× jarak biasanya; hanya pembeli dengan minimal 3 hari belanja.',
	'Reseller' => 'Ditandai tim PDC di profil, atau kemungkinan reseller: ≥ 3 pcs barang yang sama di ≥ 2 pesanan.',
	'Pembeli ulang (daerah)' => 'Pembeli di periode ini yang seumur sudah belanja 2× atau lebih.',
	'Omzet' => 'Nilai barang setelah diskon, tanpa ongkir, dari pesanan selesai.',
	'Periode lalu' => 'Rentang yang sama panjang tepat sebelum periode terpilih (Bulan ini ↔ bulan lalu di tanggal yang sama).',
);
?>

<?= page_header('Pembeli Online', 'Laporan pesanan selesai Shopee & Tokopedia: dibanding periode lalu, siapa yang kembali, kapan ramai, dari mana, produk apa.',
	'<button type="button" class="'.UI_BTN.' print:hidden" data-print data-online-an-pdf>'.icon('download', 'h-4 w-4').' Unduh PDF</button>') ?>

<div class="print:hidden">
	<?php $this->load->view('pdc/_online_tabs', array('current' => 'laporan')); ?>

	<?php $this->load->view('partials/period', array('period' => $period, 'base' => 'pdc/online/laporan', 'keep' => $kq + $aq)); ?>

	<nav class="<?= UI_TABS ?> mb-5 w-fit max-w-full" aria-label="Kanal" data-online-an-kanal="<?= $f['kanal'] ?: 'semua' ?>">
		<?php foreach ($kanal as $k => $text): $on = $f['kanal'] === $k; ?>
			<a href="<?= $url(array('kanal' => $k)) ?>" class="<?= $on ? UI_TAB_ACTIVE : UI_TAB ?>" <?= $on ? 'aria-current="true"' : '' ?>><?= $text ?></a>
		<?php endforeach; ?>
	</nav>
</div>
<p class="mb-4 hidden text-sm text-ink-700 print:block" data-online-an-print-period>Periode <?= $day($period['dari']) ?> – <?= $day($period['sampai']) ?>
	dibanding <?= $day($period['prev_dari']) ?> – <?= $day($period['prev_sampai']) ?> · <?= $kanal[$f['kanal']] ?> · dicetak <?= $day(date('Y-m-d')) ?></p>

<section class="mb-6 grid grid-cols-2 gap-4 xl:grid-cols-4" aria-label="Ringkasan pesanan online">
	<?= stat_tile('Pesanan', angka($sum['pesanan']), array('attr' => 'data-online-an-kpi="pesanan"',
		'sub' => array(trend_persen($sum['pesanan'], $prev['pesanan'], 'kata'), 'periode lalu '.angka($prev['pesanan'])))) ?>
	<?= stat_tile('Omzet', rupiah_singkat($sum['omzet']), array('attr' => 'data-online-an-kpi="omzet"', 'size' => 'whitespace-nowrap text-2xl',
		'value_attr' => 'title="'.rupiah($sum['omzet']).'"', 'sub' => array(trend_persen($sum['omzet'], $prev['omzet'], 'kata'),
		'rata-rata '.rupiah_singkat($sum['rata']).' per pesanan'))) ?>
	<?= stat_tile('Pembeli', angka($sum['pembeli']), array('attr' => 'data-online-an-kpi="pembeli"',
		'sub' => array(trend_persen($sum['pembeli'], $prev['pembeli'], 'kata'), 'periode lalu '.angka($prev['pembeli'])))) ?>
	<?= stat_tile('Pembeli kembali', $pct($sum['kembali'], $sum['pembeli']), array('attr' => 'data-online-an-kpi="kembali"',
		'sub' => array(angka($sum['kembali']).' kembali · '.angka($sum['baru']).' baru', 'periode lalu '.$pct($prev['kembali'], $prev['pembeli'])))) ?>
</section>

<section class="<?= UI_CARD ?> mb-6 border-l-4 border-l-accent" aria-labelledby="online-an-advice-title" data-online-an-advice>
	<div class="px-5 py-4">
		<h2 id="online-an-advice-title" class="text-base font-semibold text-ink-900">Rekomendasi</h2>
		<?php if ( ! $advice): ?>
			<p class="mt-1 text-sm text-ink-600">Belum ada saran untuk periode ini.</p>
		<?php else: ?>
			<ul class="mt-2 list-disc space-y-1.5 pl-5 text-sm text-ink-700">
				<?php foreach ($advice as $k => $text): ?>
					<li data-online-an-tip="<?= $k ?>"><?= html_escape($text) ?><?php if (isset($tips[$k])): ?>
						<a href="<?= $tips[$k] ?>" class="ml-1 whitespace-nowrap font-medium text-accent-strong hover:underline print:hidden">Buka</a><?php endif; ?></li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>
		<p class="<?= UI_HELP ?>">Saran otomatis dari angka di halaman ini; keputusan tetap di tim.</p>
	</div>
</section>

<?php $this->load->view('pdc/_online_penanda', array('url' => $url)); ?>

<section class="<?= UI_CARD ?> mb-6" aria-labelledby="online-an-gone-title" data-online-an-gone>
	<div class="flex flex-wrap items-start justify-between gap-3 border-b border-line-200 px-5 py-4">
		<div class="min-w-0">
			<h2 id="online-an-gone-title" class="text-base font-semibold text-ink-900">Mulai menghilang</h2>
			<p class="text-sm text-ink-600" data-online-an-gone-count><?= angka($gone) ?> pembeli belum belanja lagi lebih dari 2× jarak biasanya (hari ini).
				Belanja terbesar dulu — layak diajak kembali.</p>
		</div>
		<?php if ($gone): ?>
			<a href="<?= site_url('pdc/online').'?'.http_build_query(array_filter(array('pembeli' => 'menghilang', 'urut' => 'belanja', 'kanal' => $f['kanal']), 'strlen')) ?>"
				class="<?= UI_BTN ?> print:hidden" data-online-an-gone-all>Lihat semua <?= angka($gone) ?></a>
		<?php endif; ?>
	</div>
	<?php if ( ! $gone_rows): ?>
		<?= empty_state('Tidak ada yang mulai menghilang', 'Pembeli dengan minimal 3 hari belanja masih belanja sesuai jaraknya.', 'users') ?>
	<?php else: ?>
		<ul class="divide-y divide-line-100">
			<?php foreach ($gone_rows as $b): ?>
				<li class="flex flex-wrap items-center justify-between gap-x-4 gap-y-1 px-5 py-3" data-online-an-gone-row="<?= $b['id'] ?>">
					<div class="min-w-0">
						<a href="<?= site_url('pdc/online/'.$b['id']) ?>" class="font-medium text-ink-900 hover:text-accent-strong"><?= html_escape(Online_profile_model::name($b)) ?></a>
						<p class="text-xs text-ink-600"><?= Online_buyer_filter::PLATFORMS[$b['platform']] ?> · biasanya tiap <?= angka($b['jarak']) ?> hari ·
							terakhir <?= $day($b['pesanan_terakhir']) ?></p>
					</div>
					<span class="text-sm font-semibold tabular text-ink-900"><?= rupiah($b['total_belanja']) ?>
						<span class="font-normal text-ink-600">· <?= angka($b['jumlah_pesanan']) ?>×</span></span>
				</li>
			<?php endforeach; ?>
		</ul>
	<?php endif; ?>
</section>

<section class="<?= UI_CARD ?> mb-6 min-w-0" aria-labelledby="online-an-heat-title" data-online-an-heat-card>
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

<?php $this->load->view('pdc/_online_area', array('url' => $url)); ?>

<?php $this->load->view('pdc/_online_tren'); ?>

<details class="<?= UI_CARD ?> group mt-6" data-online-an-glossary>
	<summary class="flex min-h-11 cursor-pointer list-none items-center justify-between gap-3 px-5 py-3 [&::-webkit-details-marker]:hidden">
		<span class="text-base font-semibold text-ink-900">Arti istilah</span>
		<?= icon('chevron-down', 'h-5 w-5 text-ink-500 transition-transform group-open:rotate-180') ?>
	</summary>
	<dl class="grid gap-x-6 gap-y-3 border-t border-line-200 px-5 py-4 text-sm sm:grid-cols-2">
		<?php foreach ($terms as $term => $text): ?>
			<div><dt class="font-semibold text-ink-900"><?= $term ?></dt><dd class="text-ink-700"><?= $text ?></dd></div>
		<?php endforeach; ?>
	</dl>
</details>
