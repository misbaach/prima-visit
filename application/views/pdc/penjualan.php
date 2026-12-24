<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Penjualan Primaderma Center (Pdc_penjualan, migrasi 073; revisi UI 17 Des 2026). Variabel: $period (Sales_period::resolve),
 * $query (query string periode), $now & $prev (Pdc_sales_model::totals), $last (transaksi terakhir), $insight
 * (Sales_period::insight), $trend, $items, $buyers, $orders (5 terbaru), $can_export; $kinerja & $can_link (078)
 */
$avg    = function (array $t) { return $t['transaksi'] ? $t['omzet'] / $t['transaksi'] : 0; };
$daily  = $period['grain'] === 'hari';
$actions = $can_export ? '<a href="'.site_url('pdc/penjualan/ekspor').'?'.http_build_query($query).'" class="'.UI_BTN_ACCENT_OUTLINE.'" data-pdc-sales-export>'
	.icon('download', 'h-4 w-4').' Ekspor Excel</a>' : '';
$synced = $last ? 'terakhir '.tanggal_indo($last, 'short').(substr($last, 0, 4) !== date('Y') ? ' '.substr($last, 0, 4) : '').' '.date('H.i', strtotime($last))
	: 'belum ada transaksi tersimpan';

$one_month = substr($period['dari'], 0, 7) === substr($period['sampai'], 0, 7);
$item_max = $items ? max(1, (float) $items[0]['nilai']) : 1;
$tones = array(
	'turun' => array('border-brand-pink-300 bg-brand-pink-50 text-brand-pink-900', 'trend-down', 'text-accent'),
	'naik'  => array('border-brand-mint-300 bg-brand-mint-50 text-brand-mint-900', 'trend-up', 'text-brand-mint-800'),
	'tetap' => array('border-line-200 bg-white text-ink-700', 'info', 'text-ink-500'),
);
?>

<?= page_header('Penjualan', 'Transaksi kasir dari Jubelio, '.$synced.'.', $actions) ?>

<!-- Periode -->
<?php $this->load->view('partials/period', array('period' => $period, 'base' => 'pdc/penjualan')); ?>

<?php if ($insight): list($tone_cls, $tone_icon, $icon_cls) = $tones[$insight['tone']]; ?>
	<p class="mb-5 flex items-start gap-2.5 rounded-lg border px-4 py-3 text-sm <?= $tone_cls ?>" data-pdc-sales-insight="<?= $insight['tone'] ?>">
		<?= icon($tone_icon, 'mt-0.5 h-4 w-4 shrink-0 '.$icon_cls) ?><span><?= html_escape($insight['text']) ?></span>
	</p>
<?php endif; ?>

<!-- Angka utama -->
<section class="mb-6 grid grid-cols-2 gap-4 xl:grid-cols-4" aria-label="Ringkasan periode">
	<?= stat_tile('Omzet', rupiah_singkat($now['omzet']), array('attr' => 'data-pdc-sales-kpi="omzet"', 'size' => 'whitespace-nowrap text-2xl',
		'value_attr' => 'title="'.rupiah($now['omzet']).'"', 'sub' => trend_persen($now['omzet'], $prev['omzet'], 'kata'))) ?>
	<?= stat_tile('Transaksi', angka($now['transaksi']), array('attr' => 'data-pdc-sales-kpi="transaksi"',
		'sub' => trend_persen($now['transaksi'], $prev['transaksi'], 'kata'))) ?>
	<?= stat_tile('Rata-rata per transaksi', rupiah_singkat($avg($now)), array('attr' => 'data-pdc-sales-kpi="rata"',
		'size' => 'whitespace-nowrap text-2xl',
		'value_attr' => 'title="'.rupiah($avg($now)).'"', 'sub' => trend_persen($avg($now), $avg($prev), 'kata'))) ?>
	<?= stat_tile('Customer', angka($now['customer']), array('attr' => 'data-pdc-sales-kpi="customer"',
		'sub' => '<span data-pdc-sales-new>'.angka($now['baru']).'</span> baru'
			.($now['umum'] ? ', '.angka($now['umum']).' transaksi umum' : ''))) ?>
</section>

<div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
	<!-- Tren omzet -->
	<section class="<?= UI_CARD ?> p-5 lg:col-span-2" data-pdc-sales-trend="<?= $period['grain'] ?>">
		<h2 class="text-base font-semibold text-ink-900">Omzet per <?= $period['grain'] ?></h2>
		<p class="text-sm text-ink-600"><?= $one_month ? tanggal_indo($period['dari'], 'bulan') : rentang_tanggal($period['dari'], $period['sampai']) ?>.
			Arahkan kursor atau ketuk batang untuk melihat angkanya.</p>
		<?php $this->load->view('partials/bar_chart', array('series' => $trend, 'daily' => $daily, 'unit' => 'rupiah', 'label' => 'Omzet',
			'caption' => 'Omzet per '.$period['grain'])); ?>
	</section>

	<!-- Barang terlaris -->
	<section class="<?= UI_CARD ?> p-5" aria-labelledby="pdc-items-title">
		<h2 id="pdc-items-title" class="text-base font-semibold text-ink-900">Barang terlaris</h2>
		<p class="text-sm text-ink-600">Diurutkan dari nilai penjualan</p>
		<?php if ( ! $items): ?><p class="mt-6 text-sm text-ink-600">Belum ada penjualan di periode ini.</p><?php endif; ?>
		<ol class="mt-5 space-y-5">
			<?php foreach ($items as $it): ?>
				<li data-pdc-sales-item="<?= html_escape($it['kode']) ?>">
					<p class="truncate text-sm font-medium text-ink-900" title="<?= html_escape($it['kode'].' '.$it['nama']) ?>"><?= html_escape(nama_ringkas($it['nama'] ?: $it['kode'])) ?></p>
					<div class="mt-2 flex items-center gap-3">
						<div class="h-2 flex-1 overflow-hidden rounded-full bg-line-100" aria-hidden="true">
							<div class="h-full rounded-full bg-viz-series" style="width: <?= max(2, $it['nilai'] / $item_max * 100) ?>%"></div>
						</div>
						<span class="w-16 shrink-0 text-right text-sm font-semibold tabular text-ink-900" title="<?= rupiah($it['nilai']) ?>"><?= rupiah_singkat($it['nilai']) ?></span>
						<span class="w-12 shrink-0 text-right text-xs tabular text-ink-600"><?= angka((float) $it['qty']) ?> pcs</span>
					</div>
				</li>
			<?php endforeach; ?>
		</ol>
		<?php if ($items): ?>
			<a href="<?= site_url('pdc/analitik').'?'.http_build_query($query) ?>" class="<?= UI_LINK ?> mt-5" data-pdc-sales-analytics>
				Analitik semua barang <?= icon('chevron-right', 'h-4 w-4') ?></a>
		<?php endif; ?>
	</section>

	<!-- Kinerja per penjual (migrasi 078) -->
	<?php $this->load->view('pdc/_penjualan_kinerja', array('kinerja' => $kinerja, 'now' => $now, 'can_link' => $can_link)); ?>

	<!-- Transaksi terbaru -->
	<section class="<?= UI_CARD ?> lg:col-span-2" aria-labelledby="pdc-orders-title">
		<div class="border-b border-line-200 px-5 py-4">
			<h2 id="pdc-orders-title" class="text-base font-semibold text-ink-900">Transaksi terbaru</h2>
		</div>
		<?php if ( ! $orders): ?>
			<?= empty_state('Belum ada transaksi', 'Tidak ada transaksi kasir Primaderma Center di periode ini.', 'chart') ?>
		<?php else: ?>
			<?php $this->load->view('pdc/_penjualan_orders', array('orders' => $orders)); ?>
			<?php if ($now['transaksi'] > count($orders)): ?>
				<div class="border-t border-line-200 px-5 py-3">
					<a href="<?= site_url('pdc/penjualan/transaksi').'?'.http_build_query($query) ?>" class="<?= UI_LINK ?>" data-pdc-sales-all>
						Lihat semua <?= angka($now['transaksi']) ?> transaksi <?= icon('chevron-right', 'h-4 w-4') ?></a>
				</div>
			<?php endif; ?>
		<?php endif; ?>
	</section>

	<!-- Customer belanja terbesar -->
	<section class="<?= UI_CARD ?>" aria-labelledby="pdc-buyers-title">
		<div class="border-b border-line-200 px-5 py-4">
			<h2 id="pdc-buyers-title" class="text-base font-semibold text-ink-900">Belanja terbesar</h2>
			<p class="text-sm text-ink-600">Customer dengan nilai belanja tertinggi</p>
		</div>
		<?php if ( ! $buyers): ?><p class="px-5 py-4 text-sm text-ink-600">Belum ada customer di periode ini.</p><?php endif; ?>
		<ol class="divide-y divide-line-100">
			<?php foreach ($buyers as $b): ?>
				<li class="flex items-center justify-between gap-3 px-5 py-1.5 text-sm mouse:lg:py-3" data-pdc-sales-buyer="<?= html_escape($b['kode']) ?>">
					<a href="<?= site_url('customer/lihat/'.$b['id']) ?>" class="flex min-h-11 min-w-0 items-center font-medium text-accent-strong underline underline-offset-2 hover:text-brand-pink-800 mouse:lg:min-h-0"
						title="<?= html_escape($b['kode']) ?>"><span class="truncate"><?= html_escape($b['nama']) ?></span></a>
					<span class="flex shrink-0 items-baseline gap-3 tabular">
						<span class="text-xs text-ink-600"><?= angka($b['transaksi']) ?> transaksi</span>
						<span class="font-semibold text-ink-900" title="<?= rupiah($b['nilai']) ?>"><?= rupiah_singkat($b['nilai']) ?></span>
					</span>
				</li>
			<?php endforeach; ?>
		</ol>
	</section>
</div>
