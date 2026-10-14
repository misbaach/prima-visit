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
/** @var array[]     $visits_today */
/** @var array[]     $low_stock */
/** @var array[]     $top_products */
/** @var array[]     $latest */
/** @var string[]    $week_days */
/** @var array[]     $team_schedule */
/** @var array       $holidays */
/** @var array[]     $master */
/** @var array[]|null $antrean */
/** @var array[]|null $tl_today */
/** @var string[]|null $kota_tanpa_tl Manager Retail: kota (tanpa TL) yang BA-nya dipantau langsung */

$is_admin   = ($role === 'admin');
$first_name = explode(' ', $user['nama_lengkap'])[0];
$chart_max  = max(array_column($chart, 'value'));
$axis_max   = max(20, (int) ceil($chart_max / 20) * 20);
$axis_step  = max(20, (int) ceil($axis_max / 5 / 20) * 20);
$axis_max   = (int) ceil($axis_max / $axis_step) * $axis_step;
$axis_ticks = range(0, $axis_max, $axis_step);
$label_step = $periode <= 7 ? 1 : ($periode <= 30 ? 7 : 14);
$top_max    = $top_products ? max(1, max(array_column($top_products, 'qty'))) : 1;
$visit_seg  = array(
	array('label' => 'Selesai',     'value' => $kpi['visits_done'],    'color' => 'bg-brand-mint-600', 'icon' => 'check-circle'),
	array('label' => 'Berjalan',    'value' => $kpi['visits_active'],  'color' => 'bg-brand-cream-500', 'icon' => 'send'),
	array('label' => 'Belum Mulai', 'value' => $kpi['visits_pending'], 'color' => 'bg-line-300', 'icon' => 'minus-circle'),
);
$scope_label   = isset($kota_tanpa_tl) ? 'BA di kota tanpa Team Leader' : ($wilayah ? 'wilayah '.html_escape($wilayah['nama'] ?: 'Anda') : 'seluruh tim');
$logbook_delta = $kpi['logbook_yday'] ? round(($kpi['logbook_today'] - $kpi['logbook_yday']) / $kpi['logbook_yday'] * 100) : 0;

?>

<div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
	<div>
		<p class="text-sm text-ink-600"><?= tanggal_indo($today) ?></p>
		<h1 class="mt-1 text-2xl font-semibold tracking-tight text-ink-900">Selamat datang, <?= html_escape($first_name) ?></h1>
		<p class="mt-1 text-sm text-ink-600">Ringkasan kunjungan, LogBook, dan stok produk jual <?= $scope_label ?> hari ini.</p>
	</div>
	<div class="flex flex-wrap gap-2">
		<?php if ($can['export']): ?>
		<a href="<?= site_url('laporan/penjualan') ?>" class="<?= UI_BTN ?>"><?= icon('download', 'h-4 w-4') ?> Ekspor Laporan</a>
		<?php endif; ?>
		<?php if ($can['jadwal']): ?>
		<a href="<?= site_url('jadwal') ?>" class="<?= UI_BTN_PRIMARY ?>"><?= icon('plus', 'h-4 w-4') ?> Buat Jadwal</a>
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
		<span><?= $kota_tanpa_tl
			? 'Ringkasan BA di bawah hanya untuk kota yang belum punya Team Leader: <b class="font-medium text-ink-900">'.html_escape(implode(', ', $kota_tanpa_tl)).'</b>. Begitu kota punya Team Leader aktif, pemantauan BA-nya otomatis berpindah ke Team Leader tersebut.'
			: 'Semua kota sudah punya Team Leader aktif, jadi pemantauan BA ditangani Team Leader. Pantau kerja Team Leader di menu <a href="'.site_url('kunjungan-tl/pantau').'" class="font-medium text-accent-strong underline">Kunjungan TL</a>.' ?></span>
	</p>
<?php endif; ?>

<section class="mt-6 grid grid-cols-2 rounded-lg border border-line-200 bg-white xl:grid-cols-4 xl:divide-x xl:divide-line-200" aria-label="Ringkasan">
	<div class="border-b border-r border-line-200 p-4 sm:p-5 xl:border-0">
		<p class="text-sm font-medium text-ink-600">Kunjungan hari ini</p>
		<p class="mt-1.5 text-2xl font-semibold sm:mt-2 sm:text-3xl text-ink-900 tabular">
			<?= $kpi['visits_active'] + $kpi['visits_done'] ?><span class="text-lg font-normal text-ink-600"> / <?= $kpi['visits_total'] ?></span>
		</p>
		<p class="mt-1 text-sm text-ink-600">BA sudah check-in</p>
	</div>

	<div class="border-b border-line-200 p-4 sm:p-5 xl:border-0">
		<p class="text-sm font-medium text-ink-600">LogBook hari ini</p>
		<p class="mt-1.5 text-2xl font-semibold sm:mt-2 sm:text-3xl text-ink-900 tabular"><?= $kpi['logbook_today'] ?></p>
		<p class="mt-1 inline-flex items-center gap-1 text-sm text-ink-600">
			<?= icon($logbook_delta >= 0 ? 'trend-up' : 'trend-down', 'h-4 w-4') ?>
			<?= ($logbook_delta >= 0 ? '+' : '−').abs($logbook_delta) ?>% vs kemarin (<?= $kpi['logbook_yday'] ?>)
		</p>
	</div>

	<div class="border-r border-line-200 p-4 sm:p-5 xl:border-0">
		<p class="text-sm font-medium text-ink-600">Terjual hari ini</p>
		<p class="mt-1.5 text-2xl font-semibold sm:mt-2 sm:text-3xl text-ink-900 tabular"><?= $kpi['sales_today'] ?> <span class="text-lg font-normal text-ink-600">unit</span></p>
		<p class="mt-1 text-sm text-ink-600"><?= $kpi['sample_today'] ?> sample dibagikan</p>
	</div>

	<a href="#stok" class="group block p-4 transition-colors hover:bg-paper sm:p-5">
		<p class="flex items-center justify-between text-sm font-medium text-ink-600">Stok menipis <?= icon('chevron-right', 'h-4 w-4 text-ink-500 group-hover:text-ink-900') ?></p>
		<p class="mt-1.5 text-2xl font-semibold sm:mt-2 sm:text-3xl text-ink-900 tabular"><?= $kpi['low_stock_count'] ?> <span class="text-lg font-normal text-ink-600">item</span></p>
		<p class="mt-1 text-sm text-ink-600">Produk jual di <?= $wilayah ? "toko wilayah Anda" : "semua toko" ?><?php if ($kpi['out_of_stock']): ?>, <span class="font-semibold text-red-700"><?= $kpi['out_of_stock'] ?> habis</span><?php endif; ?></p>
	</a>
</section>

<div class="mt-6 grid grid-cols-1 gap-6 lg:grid-cols-3">

	<section id="grafik" class="scroll-mt-24 rounded-lg border border-line-200 bg-white p-5  lg:col-span-2">
		<div class="flex flex-wrap items-start justify-between gap-3">
			<div>
				<h2 class="text-base font-semibold text-ink-900">Entri LogBook per Hari</h2>
				<p class="text-sm text-ink-600"><?= $periode ?> hari terakhir, <?= $wilayah ? "wilayah ".html_escape($wilayah["nama"] ?: "Anda") : "seluruh tim" ?></p>
			</div>
			<div class="flex rounded-lg bg-line-100 p-0.5 text-xs font-medium" role="group" aria-label="Periode">
				<?php foreach (array(7, 30, 90) as $pd): ?>
					<a href="<?= site_url('dashboard').'?periode='.$pd.'#grafik' ?>" class="inline-flex min-h-10 items-center rounded-md px-3 py-1 xl:min-h-0 xl:px-2.5 <?= $periode === $pd ? 'bg-white text-ink-900 ring-1 ring-line-300' : 'text-ink-600 hover:text-ink-700' ?>" <?= $periode === $pd ? 'aria-current="true"' : '' ?>><?= $pd ?> hari</a>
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

	<section class="flex flex-col rounded-lg border border-line-200 bg-white p-5 ">
		<h2 class="text-base font-semibold text-ink-900">Status Kunjungan</h2>
		<p class="text-sm text-ink-600"><?= $kpi['visits_total'] ?> kunjungan terjadwal hari ini</p>

		<?php if ( ! $kpi['visits_total']): ?>
			<p class="mt-6 rounded-lg bg-paper p-3 text-sm text-ink-600"><?= isset($holidays[$today]) ? 'Hari ini libur tim ('.html_escape($holidays[$today]['keterangan']).').' : 'Belum ada jadwal kunjungan hari ini.' ?></p>
		<?php endif; ?>
		<div class="mt-6 flex h-3 gap-0.5 overflow-hidden rounded-full bg-white" role="img"
		     aria-label="<?php foreach ($visit_seg as $s) echo $s['label'].' '.$s['value'].', '; ?>">
			<?php foreach ($visit_seg as $s): if ( ! $s['value']) continue; ?>
				<div class="<?= $s['color'] ?> h-full" style="width: <?= $s['value'] / max(1, $kpi['visits_total']) * 100 ?>%" title="<?= $s['label'] ?>: <?= $s['value'] ?>"></div>
			<?php endforeach; ?>
		</div>

		<ul class="mt-5 space-y-3">
			<?php foreach ($visit_seg as $s): ?>
				<li class="flex items-center justify-between text-sm">
					<span class="inline-flex items-center gap-2 text-ink-600">
						<span class="h-2.5 w-2.5 rounded-sm <?= $s['color'] ?>"></span>
						<?= icon($s['icon'], 'h-4 w-4 text-ink-500') ?>
						<?= $s['label'] ?>
					</span>
					<span class="font-semibold text-ink-900 tabular"><?= $s['value'] ?></span>
				</li>
			<?php endforeach; ?>
		</ul>

		<?php if ($kpi['auto_closed']): ?>
		<div class="mt-auto pt-5">
			<div class="flex gap-2 rounded-lg bg-brand-peach-50 p-3 text-sm text-brand-peach-800">
				<?= icon('refresh', 'mt-0.5 h-4 w-4 shrink-0') ?>
				<p><span class="font-medium"><?= $kpi['auto_closed'] ?> kunjungan kemarin</span> ditutup otomatis oleh sistem karena belum check-out.</p>
			</div>
		</div>
		<?php endif; ?>
	</section>

	<section class="rounded-lg border border-line-200 bg-white  lg:col-span-2">
		<div class="flex flex-wrap items-center justify-between gap-3 border-b border-line-200 px-5 py-4">
			<div>
				<h2 class="text-base font-semibold text-ink-900">Kunjungan Hari Ini</h2>
				<p class="text-sm text-ink-600">Pantauan check-in &amp; check-out Beauty Advisor</p>
			</div>
			<a href="<?= site_url('riwayat/kunjungan') ?>" class="inline-flex min-h-10 items-center gap-1 text-sm font-medium text-accent-strong hover:text-brand-pink-800">Lihat semua <?= icon('chevron-right', 'h-4 w-4') ?></a>
		</div>
		<?php if ( ! $visits_today): ?>
			<p class="px-5 py-6 text-center text-sm text-ink-600"><?= isset($holidays[$today]) ? 'Hari ini libur tim.' : 'Belum ada kunjungan terjadwal hari ini.' ?></p>
		<?php else: ?>
		<div class="overflow-x-auto scrollbar-thin">
			<table data-cards class="min-w-full text-sm">
				<thead class="whitespace-nowrap bg-paper text-left text-xs font-medium uppercase tracking-wide text-ink-600">
					<tr>
						<th scope="col" data-card="title" class="px-5 py-3">Beauty Advisor</th>
						<th scope="col" class="px-3 py-3">Toko</th>
						<th scope="col" class="px-3 py-3">Waktu</th>
						<th scope="col" class="px-3 py-3 text-right">LogBook</th>
						<th scope="col" class="px-5 py-3">Status</th>
					</tr>
				</thead>
				<tbody class="divide-y divide-line-100">
					<?php foreach ($visits_today as $v): ?>
						<tr class="hover:bg-paper">
							<td class="whitespace-nowrap px-5 py-3">
								<div class="flex items-center gap-3">
									<?= avatar($v['ba']) ?>
									<span class="font-medium text-ink-900"><?= html_escape($v['ba']) ?></span>
								</div>
							</td>
							<td class="min-w-[10rem] px-3 py-3">
								<p class="text-ink-700"><?= html_escape($v['toko']) ?></p>
								<p class="text-xs text-ink-500"><?= html_escape($v['kota']) ?></p>
							</td>
							<td class="whitespace-nowrap px-3 py-3 text-ink-700 tabular"><?= $v['in'] ?: '—' ?><span class="text-ink-500"> – </span><?= $v['out'] ?: '—' ?></td>
							<td class="whitespace-nowrap px-3 py-3 text-right font-medium text-ink-900 tabular"><?= $v['logbook'] ?></td>
							<td class="whitespace-nowrap px-5 py-3"><?= status_badge($v['status']) ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<?php endif; ?>
	</section>

	<section id="stok" class="scroll-mt-24 rounded-lg border border-line-200 bg-white ">
		<div class="flex items-center justify-between border-b border-line-200 px-5 py-4">
			<div>
				<h2 class="text-base font-semibold text-ink-900">Stok Menipis per Toko</h2>
				<p class="text-sm text-ink-600">Produk jual ≤ batas minimum</p>
			</div>
		</div>
		<?php if ( ! $low_stock): ?>
			<p class="px-5 py-6 text-center text-sm text-ink-600">Semua stok produk jual aman.</p>
		<?php endif; ?>
		<ul class="divide-y divide-line-100">
			<?php foreach ($low_stock as $s): ?>
				<li class="flex items-center gap-3 px-5 py-3">
					<div class="min-w-0 flex-1">
						<p class="truncate text-sm font-medium text-ink-900" title="<?= html_escape($s['produk']) ?>"><?= html_escape($s['produk']) ?></p>
						<p class="truncate text-xs text-ink-600"><?= html_escape($s['toko']) ?> · sisa <span class="font-semibold tabular text-ink-700"><?= $s['stok'] ?></span> <?= html_escape($s['satuan']) ?></p>
					</div>
					<?= status_badge($s['stok'] === 0 ? 'Habis' : 'Menipis') ?>
				</li>
			<?php endforeach; ?>
		</ul>
		<div class="border-t border-line-200 px-5 py-3">
			<?php if ($can['stok']): ?><a href="<?= site_url('stok') ?>" class="inline-flex min-h-10 items-center gap-1 text-sm font-medium text-accent-strong hover:text-brand-pink-800"><?= icon('plus', 'h-4 w-4') ?> Tambah stok</a><?php elseif ($can['stok_view']): ?><a href="<?= site_url('stok') ?>" class="inline-flex min-h-10 items-center gap-1 text-sm font-medium text-accent-strong hover:text-brand-pink-800">Lihat stok <?= icon('chevron-right', 'h-4 w-4') ?></a><?php else: ?><p class="text-xs text-ink-600">Detail stok per toko dikelola Admin Wilayah.</p><?php endif; ?>
		</div>
	</section>

	<section class="rounded-lg border border-line-200 bg-white lg:col-span-2" data-latest-logbook>
		<div class="flex flex-wrap items-center justify-between gap-3 border-b border-line-200 px-5 py-4">
			<div>
				<h2 class="text-base font-semibold text-ink-900">LogBook Terbaru</h2>
				<p class="text-sm text-ink-600">Entri terakhir dari BA<?= $wilayah ? ' di wilayah Anda' : '' ?></p>
			</div>
			<a href="<?= site_url('logbook') ?>" class="inline-flex items-center gap-1 text-sm font-medium text-accent-strong hover:text-brand-pink-800">Riwayat LogBook <?= icon('chevron-right', 'h-4 w-4') ?></a>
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
	<section class="rounded-lg border border-line-200 bg-white p-5 ">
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
				<dt class="text-xs text-ink-600">Terjual hari ini</dt>
				<dd class="mt-0.5 text-lg font-semibold text-ink-900"><?= $kpi['sales_today'] ?> <span class="text-sm font-normal text-ink-500">unit</span></dd>
			</div>
			<div>
				<dt class="text-xs text-ink-600">Sample terpakai</dt>
				<dd class="mt-0.5 text-lg font-semibold text-ink-900"><?= $kpi['sample_today'] ?> <span class="text-sm font-normal text-ink-500">sachet</span></dd>
			</div>
		</dl>
	</section>

	<section class="rounded-lg border border-line-200 bg-white lg:col-span-3">
		<div class="flex flex-wrap items-center justify-between gap-3 border-b border-line-200 px-5 py-4">
			<div>
				<h2 class="text-base font-semibold text-ink-900">Jadwal Tim Minggu Ini</h2>
				<p class="text-sm text-ink-600"><?= tanggal_indo($week_days[0], 'short') ?> – <?= tanggal_indo(end($week_days), 'short') ?></p>
			</div>
			<div class="flex gap-2">
				<?php if ($can['jadwal']): ?>
				<a href="<?= site_url('jadwal?rotasi=1') ?>" class="inline-flex items-center gap-1.5 rounded-lg border border-line-200 px-3 py-1.5 text-sm font-medium text-ink-700 hover:bg-paper"><?= icon('refresh', 'h-4 w-4') ?> Rotasi Otomatis</a>
				<?php endif; ?>
				<a href="<?= site_url('jadwal') ?>" class="inline-flex items-center gap-1 rounded-lg px-2 py-1.5 text-sm font-medium text-accent-strong hover:text-brand-pink-800">Kelola <?= icon('chevron-right', 'h-4 w-4') ?></a>
			</div>
		</div>
		<?php if ( ! $team_schedule): ?>
			<p class="px-5 py-6 text-center text-sm text-ink-600">Belum ada jadwal tim minggu ini.</p>
		<?php else: ?>
		<div class="overflow-x-auto scrollbar-thin">
			<table data-matrix class="min-w-full text-sm">
				<thead>
					<tr class="text-xs text-ink-600">
						<th scope="col" class="sticky left-0 bg-white px-5 py-3 text-left font-medium">Beauty Advisor</th>
						<?php foreach ($week_days as $d): $is_today = ($d === $today); ?>
							<th scope="col" class="px-2 py-3 text-center font-medium <?= $is_today ? 'text-accent-strong' : '' ?>">
								<?= tanggal_indo($d, 'day') ?>
								<span class="block text-xs font-normal <?= $is_today ? 'text-accent' : 'text-ink-500' ?>"><?= date('j', strtotime($d)) ?></span>
							</th>
						<?php endforeach; ?>
					</tr>
				</thead>
				<tbody class="divide-y divide-line-100">
					<?php foreach ($team_schedule as $row): ?>
						<tr>
							<th scope="row" class="sticky left-0 whitespace-nowrap bg-white px-5 py-2.5 text-left font-medium text-ink-700"><?= html_escape($row['ba']) ?></th>
							<?php foreach ($row['toko'] as $i => $t): $is_today = ($week_days[$i] === $today); ?>
								<td class="px-1.5 py-2 text-center <?= $is_today ? 'bg-brand-pink-50/60' : '' ?>">
									<?php if ($t): ?>
										<span class="inline-block min-w-[3.5rem] rounded-md bg-line-100 px-2 py-1 text-xs font-medium text-ink-700"><?= html_escape($t) ?></span>
									<?php elseif (isset($holidays[$week_days[$i]])): ?>
										<span class="inline-block min-w-[3.5rem] rounded-md border border-dashed border-line-300 px-2 py-1 text-xs text-ink-500">Libur</span>
									<?php else: ?>
										<span class="text-xs text-ink-500">—</span>
									<?php endif; ?>
								</td>
							<?php endforeach; ?>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<?php endif; ?>
	</section>

</div>

<?php if ($is_admin && $can['master']): ?>
<section class="mt-6">
	<div class="flex items-center justify-between">
		<h2 class="text-base font-semibold text-ink-900">Data Master</h2>
		<a href="<?= site_url('permission') ?>" class="inline-flex items-center gap-1 text-sm font-medium text-accent-strong hover:text-brand-pink-800"><?= icon('shield', 'h-4 w-4') ?> Atur permission</a>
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
