<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Penjualan Primaderma Center (Pdc_penjualan, migrasi 073). Variabel: $period (Sales_period::resolve), $now & $prev
 * (Pdc_sales_model::totals), $trend, $items, $buyers, $orders, $can_export, $page_no, $pages
 */
$query = $period['kode'] === Sales_period::CUSTOM
	? array('periode' => Sales_period::CUSTOM, 'dari' => $period['dari'], 'sampai' => $period['sampai'])
	: array('periode' => $period['kode']);
$range = function ($a, $b) {
	$year = date('Y', strtotime($a)) !== date('Y', strtotime($b)) ? ' '.date('Y', strtotime($a)) : '';
	return tanggal_indo($a, 'short').$year.' – '.tanggal_indo($b, 'short').' '.date('Y', strtotime($b));
};
$avg  = function (array $t) { return $t['transaksi'] ? $t['omzet'] / $t['transaksi'] : 0; };
$actions = $can_export ? '<a href="'.site_url('pdc/penjualan/ekspor').'?'.http_build_query($query).'" class="'.UI_BTN.'" data-pdc-sales-export>'
	.icon('download', 'h-4 w-4').' Ekspor Excel</a>' : '';

$axis_max = max(1, max($trend));
$ticks    = array(0, $axis_max / 2, $axis_max);
$every    = (int) ceil(count($trend) / 16);   // label sumbu X: maks. ±16 supaya terbaca di tablet
$item_max = $items ? max(1, (float) $items[0]['nilai']) : 1;
$custom   = $period['kode'] === Sales_period::CUSTOM;
?>

<?= page_header('Penjualan', 'Transaksi kasir (POS) Primaderma Center dari Jubelio, dibanding periode sebelumnya yang sama panjang.', $actions) ?>

<!-- Periode -->
<div class="mb-6 flex flex-wrap items-center gap-x-3 gap-y-2" data-pdc-sales-period="<?= html_escape($period['kode']) ?>">
	<nav class="<?= UI_TABS ?>" aria-label="Periode">
		<?php foreach (Sales_period::PRESETS as $kode => $preset): $on = $period['kode'] === $kode; ?>
			<a href="<?= site_url('pdc/penjualan').'?periode='.$kode ?>" class="<?= $on ? UI_TAB_ACTIVE : UI_TAB ?>" <?= $on ? 'aria-current="true"' : '' ?>><?= $preset[0] ?></a>
		<?php endforeach; ?>
		<?php // tanpa JS (CSP script-src 'self'): membuka rentang yang sedang tampil sebagai "pilih sendiri", formnya langsung terbuka ?>
		<a href="<?= site_url('pdc/penjualan').'?'.http_build_query(array('periode' => Sales_period::CUSTOM, 'dari' => $period['dari'], 'sampai' => $period['sampai'])) ?>"
			class="<?= $custom ? UI_TAB_ACTIVE : UI_TAB ?>" <?= $custom ? 'aria-current="true"' : '' ?> data-pdc-sales-custom-tab><?= icon('calendar', 'h-4 w-4') ?> Pilih tanggal</a>
	</nav>
	<p class="text-sm text-ink-600">
		<span class="font-medium text-ink-900" data-pdc-sales-range><?= $range($period['dari'], $period['sampai']) ?></span>
		<span class="whitespace-nowrap">· dibanding <?= $range($period['prev_dari'], $period['prev_sampai']) ?></span>
	</p>
	<?php if ($custom): ?>
		<form method="get" action="<?= site_url('pdc/penjualan') ?>" class="flex w-full flex-wrap items-end gap-3 rounded-lg border border-line-200 bg-white p-4" data-pdc-sales-custom-form>
			<input type="hidden" name="periode" value="<?= Sales_period::CUSTOM ?>">
			<label class="text-sm"><span class="<?= UI_LABEL ?>">Dari</span>
				<input type="date" name="dari" value="<?= $period['dari'] ?>" max="<?= date('Y-m-d') ?>" class="<?= UI_FILTER ?> mt-1.5 !w-auto" required></label>
			<label class="text-sm"><span class="<?= UI_LABEL ?>">Sampai</span>
				<input type="date" name="sampai" value="<?= $period['sampai'] ?>" max="<?= date('Y-m-d') ?>" class="<?= UI_FILTER ?> mt-1.5 !w-auto" required></label>
			<button type="submit" class="<?= UI_BTN_PRIMARY ?>">Tampilkan</button>
			<p class="<?= UI_HELP ?> w-full">Maksimal ±3 tahun. Rentang tidak sah kembali ke <em>Bulan ini</em>.</p>
		</form>
	<?php endif; ?>
</div>

<!-- Angka utama -->
<section class="mb-6 grid grid-cols-2 gap-4 xl:grid-cols-4" aria-label="Ringkasan periode">
	<div class="<?= UI_CARD ?> p-4" data-pdc-sales-kpi="omzet">
		<p class="text-sm text-ink-600">Omzet</p>
		<p class="mt-1 whitespace-nowrap text-2xl font-semibold tabular text-ink-900" title="<?= rupiah($now['omzet']) ?>"><?= rupiah_singkat($now['omzet']) ?></p>
		<p class="mt-0.5 text-xs"><?= trend_persen($now['omzet'], $prev['omzet']) ?></p>
	</div>
	<div class="<?= UI_CARD ?> p-4" data-pdc-sales-kpi="transaksi">
		<p class="text-sm text-ink-600">Transaksi</p>
		<p class="mt-1 text-2xl font-semibold tabular text-ink-900"><?= angka($now['transaksi']) ?></p>
		<p class="mt-0.5 text-xs"><?= trend_persen($now['transaksi'], $prev['transaksi']) ?></p>
	</div>
	<div class="<?= UI_CARD ?> p-4" data-pdc-sales-kpi="rata">
		<p class="text-sm text-ink-600">Rata-rata per transaksi</p>
		<p class="mt-1 whitespace-nowrap text-2xl font-semibold tabular text-ink-900" title="<?= rupiah($avg($now)) ?>"><?= rupiah_singkat($avg($now)) ?></p>
		<p class="mt-0.5 text-xs"><?= trend_persen($avg($now), $avg($prev)) ?></p>
	</div>
	<div class="<?= UI_CARD ?> p-4" data-pdc-sales-kpi="customer">
		<p class="text-sm text-ink-600">Customer</p>
		<p class="mt-1 text-2xl font-semibold tabular text-ink-900"><?= angka($now['customer']) ?></p>
		<p class="mt-0.5 text-xs text-ink-600"><span class="font-medium text-ink-900" data-pdc-sales-new><?= angka($now['baru']) ?></span> baru<?= $now['umum']
			? ' · '.angka($now['umum']).' transaksi pembeli umum' : '' ?></p>
	</div>
</section>

<div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
	<!-- Tren omzet -->
	<section class="<?= UI_CARD ?> p-5 lg:col-span-2" data-pdc-sales-trend="<?= $period['grain'] ?>">
		<h2 class="text-base font-semibold text-ink-900">Omzet per <?= $period['grain'] ?></h2>
		<p class="text-sm text-ink-600">Ketuk batang untuk melihat angkanya.</p>
		<div class="mt-6 flex gap-2">
			<div class="relative h-52 w-14 shrink-0 text-right text-xs text-viz-muted tabular" aria-hidden="true">
				<?php foreach ($ticks as $t): ?><span class="absolute right-0 translate-y-1/2" style="bottom: <?= $t / $axis_max * 100 ?>%"><?= str_replace('Rp ', '', rupiah_singkat($t)) ?></span><?php endforeach; ?>
			</div>
			<div class="min-w-0 flex-1">
				<div class="relative h-52">
					<?php foreach ($ticks as $t): ?><div class="absolute inset-x-0 border-t <?= $t == 0 ? 'border-viz-axis' : 'border-viz-grid' ?>" style="bottom: <?= $t / $axis_max * 100 ?>%"></div><?php endforeach; ?>
					<div class="absolute inset-0 flex items-end">
						<?php foreach ($trend as $k => $v): $label = $period['grain'] === 'hari' ? tanggal_indo($k, 'day').', '.tanggal_indo($k, 'short') : tanggal_indo($k.'-01', 'bulan'); ?>
							<div class="group relative flex h-full flex-1 items-end justify-center rounded-md hover:bg-line-100/70 focus:bg-line-100/70 focus:outline-none" tabindex="0">
								<div class="relative w-full max-w-[28px] rounded-t bg-viz-series" style="height: <?= $v / $axis_max * 100 ?>%"></div>
								<div class="pointer-events-none absolute bottom-full left-1/2 z-10 mb-2 hidden w-44 -translate-x-1/2 rounded-lg border border-line-200 bg-white p-2 text-xs shadow-lg group-hover:block group-focus:block">
									<p class="font-medium text-ink-900"><?= $label ?></p>
									<p class="mt-1 flex justify-between text-ink-600"><span>Omzet</span><span class="font-semibold text-ink-900 tabular"><?= rupiah($v) ?></span></p>
								</div>
							</div>
						<?php endforeach; ?>
					</div>
				</div>
				<div class="mt-2 flex text-xs text-viz-muted" aria-hidden="true">
					<?php $i = 0; foreach ($trend as $k => $v): ?>
						<div class="flex-1 text-center <?= $i++ % $every ? 'invisible' : '' ?>"><?= $period['grain'] === 'hari' ? date('j', strtotime($k)) : substr(tanggal_indo($k.'-01', 'short'), -3) ?></div>
					<?php endforeach; ?>
				</div>
			</div>
		</div>
		<table class="sr-only">
			<caption>Omzet per <?= $period['grain'] ?></caption>
			<tr><th>Periode</th><th>Omzet</th></tr>
			<?php foreach ($trend as $k => $v): ?><tr><td><?= $period['grain'] === 'hari' ? tanggal_indo($k) : tanggal_indo($k.'-01', 'bulan') ?></td><td><?= rupiah($v) ?></td></tr><?php endforeach; ?>
		</table>
	</section>

	<!-- Barang terlaris -->
	<section class="<?= UI_CARD ?> p-5" aria-labelledby="pdc-items-title">
		<h2 id="pdc-items-title" class="text-base font-semibold text-ink-900">Barang terlaris</h2>
		<p class="text-sm text-ink-600">Nilai penjualan · jumlah</p>
		<?php if ( ! $items): ?><p class="mt-6 text-sm text-ink-600">Belum ada penjualan di periode ini.</p><?php endif; ?>
		<ol class="mt-5 space-y-4">
			<?php foreach ($items as $it): ?>
				<li data-pdc-sales-item="<?= html_escape($it['kode']) ?>">
					<p class="truncate text-sm text-ink-700" title="<?= html_escape($it['kode'].' '.$it['nama']) ?>"><?= html_escape($it['nama'] ?: $it['kode']) ?></p>
					<div class="mt-1.5 flex items-center gap-2">
						<div class="h-2.5 rounded-r bg-viz-series" style="width: <?= max(1, $it['nilai'] / $item_max * 60) ?>%"></div>
						<span class="text-xs font-semibold tabular text-ink-900"><?= rupiah_singkat($it['nilai']) ?></span>
						<span class="ml-auto text-xs tabular text-ink-600"><?= angka((float) $it['qty']) ?> pcs</span>
					</div>
				</li>
			<?php endforeach; ?>
		</ol>
	</section>

	<!-- Daftar transaksi -->
	<section class="<?= UI_CARD ?> lg:col-span-2" aria-labelledby="pdc-orders-title">
		<div class="border-b border-line-200 px-5 py-4">
			<h2 id="pdc-orders-title" class="text-base font-semibold text-ink-900">Transaksi</h2>
			<p class="text-sm text-ink-600">Terbaru di atas, lengkap dengan barangnya.</p>
		</div>
		<?php if ( ! $orders): ?>
			<?= empty_state('Belum ada transaksi', 'Tidak ada transaksi POS Primaderma Center di periode ini.', 'chart') ?>
		<?php else: ?>
		<div class="<?= UI_TABLE_WRAP ?>">
			<table data-cards class="min-w-full divide-y divide-line-100 text-sm">
				<thead class="bg-paper">
					<tr>
						<th scope="col" class="<?= UI_TH ?>">Waktu</th>
						<th scope="col" data-card="title" class="<?= UI_TH ?>">Pembeli</th>
						<th scope="col" class="<?= UI_TH ?>">Barang</th>
						<th scope="col" class="<?= UI_TH ?> text-right">Total</th>
					</tr>
				</thead>
				<tbody class="divide-y divide-line-100">
					<?php foreach ($orders as $o): ?>
						<tr class="align-top" data-pdc-sales-order="<?= html_escape($o['no']) ?>">
							<td class="<?= UI_TD ?> whitespace-nowrap tabular text-ink-700"><?= tanggal_indo($o['tanggal'], 'short') ?> <?= date('Y', strtotime($o['tanggal'])) ?>
								<span class="block text-xs text-ink-600"><?= date('H.i', strtotime($o['tanggal'])) ?> · <?= html_escape($o['no']) ?></span></td>
							<td class="<?= UI_TD ?>">
								<?php if ($o['customer_id']): ?>
									<a href="<?= site_url('customer/lihat/'.$o['customer_id']) ?>" class="font-medium text-ink-900 underline-offset-2 hover:underline"><?= html_escape($o['nama_customer']) ?></a>
									<span class="block font-mono text-xs text-ink-600"><?= html_escape($o['kode']) ?></span>
								<?php else: ?>
									<span class="text-ink-700"><?= html_escape($o['nama_pembeli'] ?: 'Tanpa nama') ?></span>
									<span class="block text-xs text-ink-600">Pembeli umum</span>
								<?php endif; ?>
							</td>
							<td class="<?= UI_TD ?>">
								<div class="flex flex-wrap gap-1.5">
									<?php foreach ($o['items'] as $it): ?>
										<span class="rounded bg-line-100 px-1.5 py-0.5 text-ink-700" title="<?= html_escape($it['kode_barang']) ?>"><?= (float) $it['qty'] ? angka((float) $it['qty']).'× ' : '' ?><?= html_escape($it['nama_barang'] ?: $it['kode_barang']) ?></span>
									<?php endforeach; ?>
									<?php if ( ! $o['items']): ?><span class="text-ink-500">—</span><?php endif; ?>
								</div>
							</td>
							<td class="<?= UI_TD ?> whitespace-nowrap text-right font-medium tabular text-ink-900"><?= rupiah($o['total']) ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<?php $this->load->view('partials/pagination', array('page_no' => $page_no, 'pages' => $pages, 'total' => $now['transaksi'],
			'per_page' => Pdc_sales_model::PER_PAGE, 'base' => 'pdc/penjualan')); ?>
		<?php endif; ?>
	</section>

	<!-- Customer belanja terbesar -->
	<section class="<?= UI_CARD ?>" aria-labelledby="pdc-buyers-title">
		<div class="border-b border-line-200 px-5 py-4">
			<h2 id="pdc-buyers-title" class="text-base font-semibold text-ink-900">Customer belanja terbesar</h2>
			<p class="text-sm text-ink-600">Ketuk nama untuk membuka profil customer.</p>
		</div>
		<?php if ( ! $buyers): ?><p class="px-5 py-4 text-sm text-ink-600">Belum ada customer di periode ini.</p><?php endif; ?>
		<ol class="divide-y divide-line-100">
			<?php foreach ($buyers as $b): ?>
				<li data-pdc-sales-buyer="<?= html_escape($b['kode']) ?>">
					<a href="<?= site_url('customer/lihat/'.$b['id']) ?>" class="flex min-h-11 items-center justify-between gap-3 px-5 py-3 text-sm hover:bg-paper">
						<span class="min-w-0"><span class="block truncate font-medium text-ink-900"><?= html_escape($b['nama']) ?></span>
							<span class="block text-xs text-ink-600"><span class="font-mono"><?= html_escape($b['kode']) ?></span> · <?= angka($b['transaksi']) ?> transaksi</span></span>
						<span class="shrink-0 font-semibold tabular text-ink-900" title="<?= rupiah($b['nilai']) ?>"><?= rupiah_singkat($b['nilai']) ?></span>
					</a>
				</li>
			<?php endforeach; ?>
		</ol>
	</section>
</div>
