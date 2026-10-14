<?php 

defined('BASEPATH') OR exit('No direct script access allowed');

$first = explode(' ', $user['nama_lengkap'])[0];
$area  = $wilayah && $wilayah['nama'] ? $wilayah['nama'] : 'wilayah Anda';
$kpi   = array(
	array('label' => 'Toko aktif', 'value' => $stock_kpi['stores'], 'note' => $area, 'url' => 'stok'),
	array('label' => 'Produk menipis', 'value' => $stock_kpi['low'], 'note' => 'stok ≤ batas minimum', 'url' => NULL),
	array('label' => 'Produk habis', 'value' => $stock_kpi['out'], 'note' => 'stok 0', 'url' => NULL),
	array('label' => 'Surat menunggu Anda', 'value' => $stock_kpi['waiting'], 'note' => 'permintaan produk jual', 'url' => 'permohonan?status=aksi'),
);

?>

<div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
	<div>
		<p class="text-sm text-ink-600"><?= tanggal_indo(date('Y-m-d')) ?></p>
		<h1 class="mt-1 text-2xl text-ink-900 sm:text-3xl">Halo, <?= html_escape($first) ?></h1>
		<p class="mt-1 text-sm text-ink-600">Stok Produk Jual di toko <?= html_escape($area) ?>: barang masuk, stok opname, dan permintaan produk jual.</p>
	</div>
	<?php if ($can['stok']): ?>
		<a href="<?= site_url('stok') ?>" class="<?= UI_BTN_PRIMARY ?>"><?= icon('plus', 'h-4 w-4') ?> Catat barang masuk</a>
	<?php endif; ?>
</div>

<section class="mt-6 grid grid-cols-2 rounded-lg border border-line-200 bg-white xl:grid-cols-4 xl:divide-x xl:divide-line-200" aria-label="Ringkasan stok" data-aw-kpi>
	<?php foreach ($kpi as $i => $k): ?>
		<?php $tag = $k['url'] ? 'a href="'.site_url($k['url']).'"' : 'div'; ?>
		<<?= $tag ?> class="block p-4 sm:p-5 <?= $i < 2 ? 'border-b border-line-200 xl:border-0' : '' ?> <?= $i % 2 === 0 ? 'border-r border-line-200 xl:border-r-0' : '' ?> <?= $k['url'] ? 'hover:bg-paper' : '' ?>">
			<p class="text-sm font-medium text-ink-600"><?= $k['label'] ?></p>
			<p class="mt-1.5 text-2xl font-semibold tabular text-ink-900 sm:mt-2 sm:text-3xl"><?= (int) $k['value'] ?></p>
			<p class="mt-1 truncate text-xs text-ink-600"><?= html_escape($k['note']) ?></p>
		</<?= $k['url'] ? 'a' : 'div' ?>>
	<?php endforeach; ?>
</section>

<?php if ( ! $user['tanda_tangan_url']): ?>
	<div class="mt-6 flex flex-wrap items-center gap-2 rounded-lg bg-brand-peach-50 px-4 py-3 text-sm text-brand-peach-800">
		<?= icon('warning', 'h-4 w-4 shrink-0') ?> Unggah tanda tangan Anda dulu agar bisa menyetujui surat permohonan produk jual.
		<a href="<?= site_url('akun/tanda_tangan') ?>" class="font-medium underline">Unggah tanda tangan</a>
	</div>
<?php endif; ?>

<div class="mt-6 grid grid-cols-1 gap-6 lg:grid-cols-3">
	<section class="<?= UI_CARD ?> lg:col-span-2" data-aw-low-stock>
		<div class="flex items-center justify-between border-b border-line-200 px-5 py-4">
			<div>
				<h2 class="text-base font-semibold text-ink-900">Stok Perlu Perhatian</h2>
				<p class="text-sm text-ink-600">Produk jual ≤ batas minimum, per toko</p>
			</div>
		</div>
		<?php if ( ! $low_stores): ?>
			<?= empty_state('Semua stok aman', 'Tidak ada produk jual yang menipis atau habis di toko '.$area.'.', 'check-circle') ?>
		<?php else: ?>
			<ul class="divide-y divide-line-100">
				<?php foreach ($low_stores as $store): ?>
					<li class="px-5 py-3">
						<div class="flex items-center justify-between gap-3">
							<p class="flex min-w-0 items-center gap-2 font-medium text-ink-900"><?= icon('store', 'h-4 w-4 shrink-0 text-ink-500') ?><span class="truncate"><?= html_escape($store['toko']) ?></span></p>
							<a href="<?= site_url('stok?toko='.$store['store_id']) ?>" class="inline-flex min-h-10 shrink-0 items-center gap-1 text-sm font-medium text-accent-strong hover:text-brand-pink-800">Buka stok <?= icon('chevron-right', 'h-4 w-4') ?></a>
						</div>
						<ul class="mt-1 space-y-1.5">
							<?php foreach ($store['items'] as $s): ?>
								<li class="flex items-center gap-3 text-sm">
									<span class="min-w-0 flex-1 truncate text-ink-700" title="<?= html_escape($s['produk']) ?>"><?= html_escape($s['produk']) ?></span>
									<span class="shrink-0 text-xs text-ink-600">sisa <b class="font-semibold tabular text-ink-900"><?= $s['stok'] ?></b> / min <?= $s['min'] ?></span>
									<?= status_badge($s['stok'] <= 0 ? 'Habis' : 'Menipis') ?>
								</li>
							<?php endforeach; ?>
						</ul>
						<?php if ($store['lainnya']): ?>
							<a href="<?= site_url('stok?toko='.$store['store_id']) ?>" class="mt-1.5 inline-flex min-h-10 items-center text-xs font-medium text-accent-strong hover:text-brand-pink-800 md:min-h-0">+<?= $store['lainnya'] ?> produk lain perlu perhatian</a>
						<?php endif; ?>
					</li>
				<?php endforeach; ?>
			</ul>
			<?php if ($low_more): ?>
				<p class="border-t border-line-200 px-5 py-3 text-sm text-ink-600">Dan <?= $low_more ?> toko lain perlu perhatian — <a href="<?= site_url('stok') ?>" class="font-medium text-accent-strong hover:text-brand-pink-800">buka Stok Toko</a>.</p>
			<?php endif; ?>
		<?php endif; ?>
	</section>

	<?php $this->load->view('dashboard/_antrean_surat', array('antrean' => $antrean, 'class' => '')); ?>

	<section class="<?= UI_CARD ?> lg:col-span-3" data-aw-movements>
		<div class="flex items-center justify-between border-b border-line-200 px-5 py-4">
			<div>
				<h2 class="text-base font-semibold text-ink-900">Pergerakan Stok Terbaru</h2>
				<p class="text-sm text-ink-600">Barang masuk, stok opname, dan penjualan di toko <?= html_escape($area) ?></p>
			</div>
			<a href="<?= site_url('stok') ?>" class="inline-flex min-h-10 items-center gap-1 text-sm font-medium text-accent-strong hover:text-brand-pink-800">Stok Toko <?= icon('chevron-right', 'h-4 w-4') ?></a>
		</div>
		<?php if ( ! $movements): ?>
			<p class="px-5 py-6 text-center text-sm text-ink-600">Belum ada pergerakan stok.</p>
		<?php else: ?>
			<ul class="divide-y divide-line-100">
				<?php foreach ($movements as $m): $in = $m['jenis_pergerakan'] === 'Masuk'; $sold = $m['sumber'] === 'LogBook'; ?>
					<li class="flex items-start gap-3 px-5 py-3 text-sm">
						<span class="mt-0.5 grid h-8 w-8 shrink-0 place-items-center rounded-full <?= $in ? 'bg-brand-mint-50 text-brand-mint-700' : 'bg-line-100 text-ink-600' ?>"><?= icon($in ? 'trend-up' : 'trend-down', 'h-4 w-4') ?></span>
						<div class="min-w-0 flex-1">
							<p class="truncate font-medium text-ink-900"><?= html_escape($m['produk']) ?></p>
							<p class="truncate text-xs text-ink-600"><?= html_escape($m['toko']) ?> · <?= html_escape(isset(Stock_model::MOVEMENT_LABELS[$m['sumber']]) ? Stock_model::MOVEMENT_LABELS[$m['sumber']] : $m['sumber']) ?><?= $sold ? '' : ' · '.html_escape($m['oleh']) ?> · <?= tanggal_indo($m['waktu'], 'short') ?> <?= substr($m['waktu'], 11, 5) ?></p>
						</div>
						<span class="shrink-0 font-semibold tabular <?= $in ? 'text-brand-mint-800' : 'text-ink-700' ?>"><?= $in ? '+' : '−' ?><?= (int) $m['jumlah'] ?></span>
					</li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>
	</section>
</div>
