<?php 

defined('BASEPATH') OR exit('No direct script access allowed');

/** @var string      $role */
/** @var array       $user */
/** @var array|null  $wilayah */
/** @var string      $today */
/** @var array       $can */
/** @var int         $periode */
/** @var array[]     $chart */
/** @var array       $kpi */
/** @var array[]     $low_stock */
/** @var array[]     $top_products */
/** @var array[]     $latest */
/** @var array[]     $ba_today */
/** @var array[]     $master */
/** @var array[]|null $antrean */
/** @var array[]|null $tl_today */
/** @var string[]|null $kota_tanpa_tl Manager Retail: kota (tanpa TL) yang BA-nya dipantau langsung */

$is_admin   = ($role === Role::ADMIN);
$chart_max  = max(array_column($chart, 'value'));
$axis_max   = max(20, (int) ceil($chart_max / 20) * 20);
$axis_step  = max(20, (int) ceil($axis_max / 5 / 20) * 20);
$axis_max   = (int) ceil($axis_max / $axis_step) * $axis_step;
$axis_ticks = range(0, $axis_max, $axis_step);
$label_step = $periode <= 7 ? 1 : ($periode <= 30 ? 7 : 14);
$top_max    = $top_products ? max(1, max(array_column($top_products, 'qty'))) : 1;
$scope_label   = isset($kota_tanpa_tl) ? 'BA di kota tanpa Team Leader' : ($wilayah ? 'wilayah '.html_escape($wilayah['nama'] ?: 'Anda') : 'seluruh tim');
$logbook_delta = $kpi['logbook_yday'] ? round(($kpi['logbook_today'] - $kpi['logbook_yday']) / $kpi['logbook_yday'] * 100) : 0;

?>

<div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
	<div>
		<h1 class="text-2xl text-ink-900">Hari ini</h1>
		<p class="mt-1 text-sm text-ink-600"><?= tanggal_indo($today) ?> · <?= $scope_label ?></p>
	</div>
	<div class="flex flex-wrap gap-2">
		<?php if ($can['export']): ?>
		<a href="<?= site_url('laporan/penjualan') ?>" class="<?= UI_BTN ?>"><?= icon('download', 'h-4 w-4') ?> Ekspor Laporan</a>
		<?php endif; ?>
	</div>
</div>

<?php if (isset($antrean)): ?>
	<?php if ( ! $user['tanda_tangan_url']): ?>
		<div class="mt-6 flex flex-wrap items-center gap-2 rounded-lg bg-brand-peach-50 px-4 py-3 text-sm text-brand-peach-800">
			<?= icon('warning', 'h-4 w-4 shrink-0') ?> Unggah tanda tangan Anda dulu agar bisa menyetujui surat.
			<a href="<?= site_url('akun/tanda_tangan') ?>" class="font-medium underline">Unggah tanda tangan</a>
		</div>
	<?php endif; ?>
	<div class="mt-6"><?php $this->load->view('dashboard/_antrean_surat', array('antrean' => $antrean, 'class' => '')); ?></div>
<?php endif; ?>

<?php if ($tl_today !== NULL): ?>
	<div class="mt-6"><?php $this->load->view('dashboard/_tl_hari_ini', array('tl_today' => $tl_today)); ?></div>
<?php endif; ?>

<?php if (isset($kota_tanpa_tl)): ?>
	<p class="mt-6 flex items-start gap-2 rounded-lg bg-brand-cream-50 px-4 py-3 text-sm text-ink-700">
		<?= icon('info', 'mt-0.5 h-4 w-4 shrink-0 text-brand-cream-800') ?>
		<span class="max-w-2xl"><?= $kota_tanpa_tl
			? 'Ringkasan BA di bawah hanya untuk kota yang belum punya Team Leader: <b class="font-medium text-ink-900">'.html_escape(implode(', ', $kota_tanpa_tl)).'</b>. Begitu kota punya Team Leader aktif, pemantauan BA-nya otomatis berpindah ke Team Leader tersebut.'
			: 'Semua kota sudah punya Team Leader aktif, jadi pemantauan BA ditangani Team Leader. Pantau kerja Team Leader di menu <a href="'.site_url('kunjungan-tl/pantau').'" class="font-medium text-accent-strong underline">Kunjungan TL</a>.'
			.' Data seluruh BA tetap bisa Anda lihat di Riwayat LogBook, Performa BA, Target &amp; KPI, dan Follow up.' ?></span>
	</p>
<?php endif; ?>

<section class="mt-6 grid grid-cols-1 divide-y divide-line-200 rounded-lg border border-line-200 bg-white sm:grid-cols-3 sm:divide-x sm:divide-y-0" aria-label="Ringkasan">
	<div class="p-4 sm:p-5">
		<p class="text-sm font-medium text-ink-600">LogBook hari ini</p>
		<p class="mt-1.5 text-2xl font-semibold sm:mt-2 sm:text-3xl text-ink-900 tabular"><?= $kpi['logbook_today'] ?></p>
		<?php if ($kpi['logbook_yday']): ?>
		<p class="mt-1 inline-flex items-center gap-1 text-sm text-ink-600">
			<?= icon($logbook_delta >= 0 ? 'trend-up' : 'trend-down', 'h-4 w-4') ?>
			<?= ($logbook_delta >= 0 ? '+' : '−').abs($logbook_delta) ?>% vs kemarin (<?= $kpi['logbook_yday'] ?>)
		</p>
		<?php else: ?>
		<p class="mt-1 text-sm text-ink-600">Kemarin tidak ada entri</p>
		<?php endif; ?>
	</div>

	<div class="p-4 sm:p-5">
		<p class="text-sm font-medium text-ink-600">Terjual hari ini</p>
		<p class="mt-1.5 text-2xl font-semibold sm:mt-2 sm:text-3xl text-ink-900 tabular"><?= $kpi['sales_today'] ?> <span class="text-lg font-normal text-ink-600">unit</span></p>
		<p class="mt-1 text-sm text-ink-600"><?= $kpi['sample_today'] ?> sample dibagikan</p>
	</div>

	<a href="#stok" class="group block p-4 transition-colors hover:bg-paper sm:p-5">
		<p class="flex items-center justify-between text-sm font-medium text-ink-600">Stok menipis <?= icon('chevron-right', 'h-4 w-4 text-ink-500 group-hover:text-ink-900') ?></p>
		<p class="mt-1.5 text-2xl font-semibold sm:mt-2 sm:text-3xl text-ink-900 tabular"><?= $kpi['low_stock_count'] ?> <span class="text-lg font-normal text-ink-600">item</span></p>
		<p class="mt-1 text-sm text-ink-600">Produk jual &amp; sample di <?= $wilayah ? "toko wilayah Anda" : "semua toko" ?><?php if ($kpi['out_of_stock']): ?>, <span class="font-semibold text-red-700"><?= $kpi['out_of_stock'] ?> habis</span><?php endif; ?></p>
	</a>
</section>

<div class="mt-6"><?php $this->load->view('dashboard/_ba_hari_ini', array('ba_today' => $ba_today, 'today' => $today)); ?></div>

<!-- Dua tumpukan kolom (kiri 2/3, kanan 1/3) di desktop: kartu tidak diregangkan setinggi pasangannya. Di HP/tablet
     pembungkus "contents" → kartu ikut grid induk, urutan tampil lewat order-* (grafik, stok, LogBook, produk). -->
<div class="mt-6 grid grid-cols-1 gap-6 lg:grid-cols-3 lg:items-start">
	<div class="contents lg:col-span-2 lg:flex lg:flex-col lg:gap-6">
		<section id="grafik" class="scroll-mt-24 rounded-lg border border-line-200 bg-white p-5 order-1">
			<div class="flex flex-wrap items-start justify-between gap-3">
				<div>
					<h2 class="text-base font-semibold text-ink-900">Entri LogBook per Hari</h2>
					<p class="text-sm text-ink-600"><?= $periode ?> hari terakhir, <?= $wilayah ? "wilayah ".html_escape($wilayah["nama"] ?: "Anda") : "seluruh tim" ?></p>
				</div>
				<div class="flex rounded-lg bg-line-100 p-0.5 text-xs font-medium" role="group" aria-label="Periode">
					<?php foreach (array(7, 30, 90) as $pd): ?>
						<a href="<?= site_url('dashboard').'?periode='.$pd.'#grafik' ?>" class="inline-flex min-h-11 items-center rounded-md px-3 py-1 mouse:xl:min-h-0 xl:px-2.5 <?= $periode === $pd ? 'bg-white text-ink-900 ring-1 ring-line-300' : 'text-ink-600 hover:text-ink-700' ?>" <?= $periode === $pd ? 'aria-current="true"' : '' ?>><?= $pd ?> hari</a>
					<?php endforeach; ?>
				</div>
			</div>

			<div class="mt-6 flex gap-2">
				<div class="relative h-56 w-7 shrink-0 text-right text-xs text-viz-muted tabular" aria-hidden="true">
					<?php foreach ($axis_ticks as $t): ?>
						<span class="absolute right-0 translate-y-1/2" style="bottom: <?= $t / $axis_max * 100 ?>%"><?= $t ?></span>
					<?php endforeach; ?>
				</div>

				<div class="min-w-0 flex-1">
					<div class="relative h-56">
						<?php foreach ($axis_ticks as $t): ?>
							<div class="absolute inset-x-0 border-t <?= $t === 0 ? 'border-viz-axis' : 'border-viz-grid' ?>" style="bottom: <?= $t / $axis_max * 100 ?>%"></div>
						<?php endforeach; ?>

						<div class="absolute inset-0 flex items-end">
							<?php foreach ($chart as $i => $d):
								$is_today = ($i === count($chart) - 1);
								$h = $d['value'] / $axis_max * 100; ?>
								<div class="group relative flex h-full flex-1 cursor-default items-end justify-center rounded-md <?= $periode > 7 ? 'px-px' : '' ?> hover:bg-line-100/70" tabindex="0">
									<div class="relative w-full max-w-[24px] rounded-t bg-viz-series" style="height: <?= $h ?>%">
										<?php if ($is_today): ?>
											<span class="absolute -top-5 left-1/2 -translate-x-1/2 text-xs font-semibold text-ink-900 tabular group-hover:invisible group-focus:invisible"><?= $d['value'] ?></span>
										<?php endif; ?>
										<div class="pointer-events-none absolute bottom-full left-1/2 z-10 mb-2 hidden w-40 -translate-x-1/2 rounded-lg border border-line-200 bg-white p-2.5 text-xs shadow-lg group-hover:block group-focus:block">
											<p class="font-medium text-ink-900"><?= tanggal_indo($d['date']) ?></p>
											<div class="mt-1.5 flex items-center justify-between text-ink-600">
												<span class="inline-flex items-center gap-1.5"><span class="h-2 w-2 rounded-sm bg-viz-series"></span>Entri</span>
												<span class="font-semibold text-ink-900 tabular"><?= $d['value'] ?></span>
											</div>
										</div>
									</div>
								</div>
							<?php endforeach; ?>
						</div>
					</div>

					<div class="mt-2 flex text-xs text-viz-muted" aria-hidden="true">
						<?php $last = count($chart) - 1; foreach ($chart as $i => $d): $show = (($last - $i) % $label_step === 0); ?>
							<div class="relative flex-1 text-center <?= $i === $last ? 'font-semibold text-ink-700' : '' ?>">
								<?php if ($periode <= 7): ?>
									<?= $i === $last ? 'Hari ini' : tanggal_indo($d['date'], 'day') ?>
									<span class="hidden sm:block"><?= tanggal_indo($d['date'], 'short') ?></span>
								<?php elseif ($show): ?>
									<span class="absolute left-1/2 -translate-x-1/2 whitespace-nowrap"><?= $i === $last ? 'Hari ini' : tanggal_indo($d['date'], 'short') ?></span>&nbsp;
								<?php endif; ?>
							</div>
						<?php endforeach; ?>
					</div>
				</div>
			</div>

			<table class="sr-only">
				<caption>Entri LogBook per hari, <?= $periode ?> hari terakhir</caption>
				<thead><tr><th>Tanggal</th><th>Entri</th></tr></thead>
				<tbody>
					<?php foreach ($chart as $d): ?>
						<tr><td><?= tanggal_indo($d['date']) ?></td><td><?= $d['value'] ?></td></tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</section>

		<section class="rounded-lg border border-line-200 bg-white order-3" data-latest-logbook>
			<div class="flex flex-wrap items-center justify-between gap-3 border-b border-line-200 px-5 py-4">
				<div>
					<h2 class="text-base font-semibold text-ink-900">LogBook Terbaru</h2>
				</div>
				<a href="<?= site_url('logbook') ?>" class="-my-2 inline-flex min-h-11 items-center gap-1 text-sm font-medium text-accent-strong hover:text-brand-pink-800">Riwayat LogBook <?= icon('chevron-right', 'h-4 w-4') ?></a>
			</div>
			<?php if ( ! $latest): ?>
				<p class="px-5 py-6 text-center text-sm text-ink-600">Belum ada LogBook.</p>
			<?php endif; ?>
			<ul class="divide-y divide-line-100">
				<?php foreach ($latest as $p): ?>
					<li class="px-5 py-4">
						<div class="flex flex-wrap items-center gap-x-2 gap-y-1">
							<p class="font-medium text-ink-900"><?= html_escape($p['customer']) ?></p>
							<span class="inline-flex items-center gap-1 text-xs text-ink-600"><?= icon('phone', 'h-3.5 w-3.5') ?><?= html_escape($p['hp']) ?></span>
							<?php if ($p['wilayah']): ?><span class="inline-flex items-center gap-1 text-xs text-ink-600"><?= icon('map-pin', 'h-3.5 w-3.5') ?><?= html_escape($p['wilayah']) ?></span><?php endif; ?>
							<span class="text-xs text-ink-500">#<?= $p['id'] ?></span>
						</div>
						<p class="mt-0.5 text-sm text-ink-600"><?= html_escape($p['topik']) ?></p>
						<div class="mt-1.5 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-ink-600">
							<span class="inline-flex items-center gap-1"><?= icon('user', 'h-3.5 w-3.5') ?><?= html_escape($p['ba']) ?></span>
							<span class="inline-flex items-center gap-1"><?= icon('store', 'h-3.5 w-3.5') ?><?= html_escape($p['toko']) ?></span>
							<span class="inline-flex items-center gap-1 tabular"><?= icon('clock', 'h-3.5 w-3.5') ?><?= $p['tanggal'] === $today ? '' : tanggal_indo($p['tanggal'], 'short').' · ' ?><?= $p['jam'] ?></span>
							<?php foreach ($p['items'] as $it): ?>
								<span class="rounded bg-line-100 px-1.5 py-0.5 text-ink-600"><?= $it ?></span>
							<?php endforeach; ?>
						</div>
					</li>
				<?php endforeach; ?>
			</ul>
		</section>
	</div>
	<div class="contents lg:flex lg:flex-col lg:gap-6">
		<section id="stok" class="scroll-mt-24 rounded-lg border border-line-200 bg-white order-2">
			<div class="flex items-center justify-between border-b border-line-200 px-5 py-4">
				<div>
					<h2 class="text-base font-semibold text-ink-900">Stok Menipis per Toko</h2>
					<p class="text-sm text-ink-600">Produk jual &amp; sample ≤ batas minimum</p>
				</div>
			</div>
			<?php if ( ! $low_stock): ?>
				<p class="px-5 py-6 text-center text-sm text-ink-600">Semua stok produk jual &amp; sample aman.</p>
			<?php endif; ?>
			<ul class="divide-y divide-line-100">
				<?php foreach ($low_stock as $s): ?>
					<li class="flex items-center gap-3 px-5 py-3">
						<div class="min-w-0 flex-1">
							<p class="truncate text-sm font-medium text-ink-900" title="<?= html_escape($s['produk']) ?>"><?= html_escape($s['produk']) ?></p>
							<p class="truncate text-xs text-ink-600"><?= $s['jenis'] === 'Sample' ? 'Sample · ' : '' ?><?= html_escape($s['toko']) ?> · sisa <span class="font-semibold tabular text-ink-700"><?= $s['stok'] ?></span> <?= html_escape($s['satuan']) ?></p>
						</div>
						<?= status_badge($s['stok'] === 0 ? 'Habis' : 'Menipis') ?>
					</li>
				<?php endforeach; ?>
			</ul>
			<div class="border-t border-line-200 px-5 py-3">
				<?php if ($can['stok']): ?><a href="<?= site_url('stok') ?>" class="<?= UI_LINK ?>"><?= icon('plus', 'h-4 w-4') ?> Tambah stok</a><?php elseif ($can['stok_view']): ?><a href="<?= site_url('stok') ?>" class="inline-flex min-h-11 mouse:lg:min-h-10 items-center gap-1 text-sm font-medium text-accent-strong hover:text-brand-pink-800">Lihat stok <?= icon('chevron-right', 'h-4 w-4') ?></a><?php else: ?><p class="text-xs text-ink-600">Detail stok per toko dikelola Admin.</p><?php endif; ?>
			</div>
		</section>

		<section class="rounded-lg border border-line-200 bg-white p-5 order-4">
			<h2 class="text-base font-semibold text-ink-900">Produk Terlaris</h2>
			<p class="text-sm text-ink-600">Unit terjual minggu ini dari LogBook</p>

			<ul class="mt-5 space-y-4">
				<?php foreach ($top_products as $tp): ?>
					<li class="group">
						<p class="truncate text-sm text-ink-700"><?= html_escape($tp['produk']) ?></p>
						<div class="mt-1.5 flex items-center gap-2">
							<div class="h-2.5 rounded-r bg-viz-series transition-opacity group-hover:opacity-80" style="width: <?= $tp['qty'] / $top_max * 85 ?>%"></div>
							<span class="text-xs font-semibold text-ink-900 tabular"><?= $tp['qty'] ?></span>
						</div>
					</li>
				<?php endforeach; ?>
			</ul>

			<dl class="mt-6 grid grid-cols-2 gap-3 border-t border-line-200 pt-4">
				<div>
					<dt class="text-sm text-ink-600">Terjual hari ini</dt>
					<dd class="mt-0.5 text-lg font-semibold text-ink-900"><?= $kpi['sales_today'] ?> <span class="text-sm font-normal text-ink-500">unit</span></dd>
				</div>
				<div>
					<dt class="text-sm text-ink-600">Sample terpakai</dt>
					<dd class="mt-0.5 text-lg font-semibold text-ink-900"><?= $kpi['sample_today'] ?> <span class="text-sm font-normal text-ink-500">sachet</span></dd>
				</div>
			</dl>
		</section>
	</div>
</div>

<?php if ($is_admin && $can['master']): ?>
<section class="mt-6">
	<div class="flex items-center justify-between">
		<h2 class="text-base font-semibold text-ink-900">Data Master</h2>
		<a href="<?= site_url('permission') ?>" class="<?= UI_LINK ?>"><?= icon('shield', 'h-4 w-4') ?> Atur permission</a>
	</div>
	<div class="mt-3 grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">
		<?php foreach ($master as $m): ?>
			<a href="<?= site_url($m['url']) ?>" class="group flex items-center gap-3 rounded-lg border border-line-200 bg-white p-4 transition-colors hover:border-line-500 hover:bg-paper">
				<div class="min-w-0">
					<p class="text-lg font-semibold leading-tight text-ink-900"><?= $m['value'] ?></p>
					<p class="truncate text-xs text-ink-600"><?= $m['label'] ?></p>
				</div>
			</a>
		<?php endforeach; ?>
	</div>
</section>
<?php endif; ?>
