<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Variabel: $stores, $store, $items, $movements, $others, $summary, $products,
 *           $can_adjust (stok.manage — Admin / Admin Wilayah), $can_tester (stok.kondisi_tester), $today_store (BA: toko jadwal hari ini, atau NULL),
 *           $tester_options (Stock_model::$tester_options), $jenis_default (tab awal: Tester untuk BA di toko jadwalnya, selain itu Jual),
 *           $filter (filter dari URL: jenis, status — 'perhatian' = perlu perhatian, q = cari kode/nama)
 */
?>

<?php if ( ! $store): ?>
	<?= page_header('Stok Toko') ?>
	<div class="<?= UI_CARD ?>"><?= empty_state('Belum ada toko', 'Belum ada toko aktif yang bisa ditampilkan stoknya.', 'store') ?></div>
<?php else:
	$is_today = $today_store && $today_store['id'] === $store['id'];
	$actions  = $can_adjust
		? '<button type="button" class="'.UI_BTN.'" data-modal-open="#stock-modal" data-title="Stok Opname" data-fill=\''.json_attr(array('store_id' => $store['id'], 'jenis' => 'Stok Opname')).'\'>'.icon('adjust', 'h-4 w-4').' Stok opname</button>'
		 .'<button type="button" class="'.UI_BTN_PRIMARY.'" data-modal-open="#stock-modal" data-title="Barang Masuk" data-fill=\''.json_attr(array('store_id' => $store['id'], 'jenis' => 'Penambahan Manual')).'\'>'.icon('plus', 'h-4 w-4').' Barang masuk</button>'
		: '';
?>

<?= page_header('Stok Toko', 'Stok Produk Jual per toko berkurang otomatis dari penjualan di LogBook. Tester cukup dicatat kondisinya; Sample tidak dicatat stoknya.', $actions) ?>

<!-- Pilih toko -->
<form method="get" action="<?= site_url('stok') ?>" class="mb-6 flex flex-col gap-2 sm:flex-row sm:items-center">
	<label for="pilih-toko" class="text-sm font-medium text-ink-700">Toko</label>
	<select id="pilih-toko" name="toko" class="<?= UI_FILTER ?> sm:!w-80" data-autosubmit>
		<?php $kota = NULL; foreach ($stores as $s): ?>
			<?php if ($kota !== $s['nama_kota']): ?><?= $kota !== NULL ? '</optgroup>' : '' ?><optgroup label="<?= html_escape($s['nama_kota']) ?>"><?php $kota = $s['nama_kota']; endif; ?>
			<option value="<?= $s['id'] ?>" <?= $s['id'] === $store['id'] ? 'selected' : '' ?>><?= html_escape($s['nama_toko']) ?></option>
		<?php endforeach; ?></optgroup>
	</select>
	<?php foreach ($filter as $k => $v): ?><input type="hidden" name="<?= $k ?>" value="<?= html_escape($v) ?>" data-keep-filter><?php endforeach; ?>
	<span class="text-sm text-ink-600"><?= html_escape($store['nama_retailer']) ?> · <?= html_escape($store['nama_kota']) ?></span>
	<?php if ($is_today): ?>
		<span class="inline-flex w-fit items-center gap-1 rounded-full bg-brand-pink-50 px-2 py-0.5 text-xs font-medium text-accent-strong ring-1 ring-inset ring-accent/20"><?= icon('calendar', 'h-3.5 w-3.5') ?> Toko jadwalmu hari ini</span>
	<?php endif; ?>
</form>

<?php if ( ! $can_adjust): ?>
	<div class="mb-6 flex flex-wrap items-center gap-2 rounded-lg bg-line-100 px-4 py-3 text-sm text-ink-600">
		<?= icon('info', 'h-4 w-4 shrink-0 text-ink-500') ?>
		<?php if ($can_tester): ?>
			<span>Stok produk jual diurus Admin Wilayah. Tugasmu di sini cukup <b class="font-medium text-ink-900">catat kondisi tester</b> lewat tombol di tiap tester.</span>
		<?php elseif ($today_store && ! $is_today): ?>
			<span>Hanya bisa dilihat. Kondisi tester dicatat di toko jadwalmu hari ini:</span>
			<a href="<?= site_url('stok').'?jenis=Tester&toko='.$today_store['id'] ?>" class="font-medium text-accent-strong hover:text-brand-pink-800"><?= html_escape($today_store['nama_toko']) ?></a>
		<?php else: ?>
			<span>Stok & kondisi tester hanya bisa dilihat. Stok produk jual diurus Admin Wilayah.</span>
		<?php endif; ?>
	</div>
<?php endif; ?>

<!-- Ringkasan toko -->
<?php $this->load->view('stok/_summary', array('summary' => $summary)); ?>

<div class="grid grid-cols-1 gap-6 xl:grid-cols-5">
	<!-- Daftar stok toko -->
	<section class="<?= UI_CARD ?> xl:col-span-3">
		<?php
		$jenis_opts  = array('Jual' => 'Produk jual', 'Tester' => 'Tester');
		// Status berbeda per jenis: produk jual = jumlah stok, tester = kondisi
		$status_opts = array(
			'Jual'   => array('' => 'Semua', 'perhatian' => 'Perlu perhatian', 'Habis' => 'Habis', 'Menipis' => 'Menipis', 'Belum diisi' => 'Belum diisi', 'Aman' => 'Aman'),
			'Tester' => array('' => 'Semua', 'perhatian' => 'Perlu perhatian', 'Kurang baik' => 'Kurang baik', 'Belum dicek' => 'Belum dicek', 'Baik' => 'Baik'),
		);
		$chip     = 'inline-flex min-h-10 xl:min-h-[36px] items-center gap-1.5 rounded-md border px-2.5 text-sm transition-colors sm:px-3';
		$tab      = 'flex min-h-[40px] flex-1 items-center justify-center gap-1.5 whitespace-nowrap rounded px-3 transition-colors sm:flex-none';
		$tab_off  = $tab.' text-ink-600 hover:text-ink-900';
		$tab_on   = $tab.' bg-white font-semibold text-ink-900 ring-1 ring-line-300';
		$chip_off = $chip.' border-line-300 bg-white text-ink-700 hover:border-line-500 hover:text-ink-900';
		$chip_on  = $chip.' border-accent bg-brand-pink-50 font-semibold text-accent-strong';
		?>
		<!-- Menempel di bawah topbar saat digulir: jenis + pencarian selalu terjangkau -->
		<div class="sticky top-16 z-10 space-y-3 rounded-t-lg border-b border-line-200 bg-white px-4 py-3 sm:px-5" data-stock-filters>
			<div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-2">
				<h2 class="min-w-0 truncate text-base font-semibold text-ink-900">Stok di <?= html_escape($store['nama_toko']) ?></h2>
				<div class="<?= UI_TABS ?> w-full sm:w-fit" role="group" aria-label="Jenis produk">
					<?php foreach ($jenis_opts as $v => $l): $on = $filter['jenis'] === $v; ?>
						<button type="button" class="<?= $on ? $tab_on : $tab_off ?>" data-filter-jenis="<?= $v ?>" aria-pressed="<?= $on ? 'true' : 'false' ?>"><?= $l ?> <span class="text-xs font-normal tabular text-ink-600" data-count></span></button>
					<?php endforeach; ?>
				</div>
			</div>
			<div class="relative">
				<label for="stok-cari" class="sr-only">Cari produk</label>
				<span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-ink-500" aria-hidden="true"><?= icon('search', 'h-4 w-4') ?></span>
				<input id="stok-cari" type="search" inputmode="search" autocomplete="off" value="<?= html_escape($filter['q']) ?>" placeholder="Cari kode atau nama produk…" class="<?= UI_INPUT ?> !mt-0 pl-9" data-filter-q>
			</div>
		</div>
		<div class="space-y-2 border-b border-line-200 px-4 py-3 sm:px-5">
			<?php foreach ($status_opts as $j => $opts): ?>
				<div class="flex flex-wrap gap-2 <?= $filter['jenis'] === $j ? '' : 'hidden' ?>" role="group" aria-label="Filter status <?= $jenis_opts[$j] ?>" data-status-group="<?= $j ?>">
					<?php foreach ($opts as $v => $l): $on = $filter['jenis'] === $j && $filter['status'] === $v; ?>
						<button type="button" class="<?= $on ? $chip_on : $chip_off ?>" data-filter-status="<?= $v ?>" aria-pressed="<?= $on ? 'true' : 'false' ?>"><?= $l ?> <span class="text-xs font-normal tabular text-ink-600" data-count></span></button>
					<?php endforeach; ?>
				</div>
			<?php endforeach; ?>
			<div class="flex min-h-[32px] flex-wrap items-center justify-between gap-2 text-sm">
				<p class="text-ink-600" data-result role="status"></p>
				<button type="button" class="hidden min-h-[32px] items-center gap-1 rounded-md px-2 font-medium text-accent-strong hover:bg-brand-pink-50 hover:text-brand-pink-800" data-filter-clear><?= icon('x', 'h-4 w-4') ?> Hapus filter</button>
			</div>
		</div>
		<ul class="divide-y divide-line-100" id="stock-table">
			<?php foreach ($items as $p) $this->load->view('stok/_row', array('p' => $p, 'store' => $store, 'can_adjust' => $can_adjust, 'can_tester' => $can_tester, 'tester_options' => $tester_options)); ?>
			<li class="hidden px-6 py-12 text-center" data-empty-row>
				<span class="mx-auto block w-fit text-ink-500" aria-hidden="true"><?= icon('search', 'h-6 w-6') ?></span>
				<p class="mt-2 font-medium text-ink-900">Tidak ada produk yang cocok</p>
				<p class="mt-1 text-sm text-ink-600" data-empty-text></p>
				<button type="button" class="<?= UI_BTN ?> mt-4" data-filter-clear><?= icon('x', 'h-4 w-4') ?> Hapus filter</button>
			</li>
		</ul>
		<p class="flex items-center gap-2 border-t border-line-200 px-5 py-3 text-xs text-ink-600" data-min-legend><span class="inline-block h-3 w-0.5 rounded bg-ink-600"></span> Garis = batas stok minimum (diatur per produk di Data Master) · Terjual = 7 hari terakhir</p>
	</section>

	<div class="space-y-6 xl:col-span-2">
		<?php if ($others): ?>
		<!-- Toko lain yang perlu diisi -->
		<section class="<?= UI_CARD ?>">
			<div class="border-b border-line-200 px-5 py-4">
				<h2 class="text-base font-semibold text-ink-900">Perlu Diisi di Toko Lain</h2>
				<p class="text-sm text-ink-600">Produk jual menipis / habis</p>
			</div>
			<ul class="divide-y divide-line-100">
				<?php foreach ($others as $o): ?>
					<li>
						<a href="<?= site_url('stok').'?toko='.$o['store_id'] ?>" class="flex items-center justify-between gap-3 px-5 py-3 text-sm hover:bg-paper">
							<span class="min-w-0">
								<span class="block truncate font-medium text-ink-900"><?= html_escape($o['produk']) ?></span>
								<span class="block truncate text-xs text-ink-600"><?= html_escape($o['toko']) ?></span>
							</span>
							<span class="flex shrink-0 items-center gap-2"><?= status_badge($o['stok'] <= 0 ? 'Habis' : 'Menipis') ?><span class="font-semibold tabular text-ink-900"><?= $o['stok'] ?></span></span>
						</a>
					</li>
				<?php endforeach; ?>
			</ul>
		</section>
		<?php endif; ?>

		<!-- Riwayat pergerakan toko -->
		<section class="<?= UI_CARD ?>">
			<div class="border-b border-line-200 px-5 py-4">
				<h2 class="text-base font-semibold text-ink-900">Riwayat Pergerakan Stok</h2>
				<p class="text-sm text-ink-600">20 pergerakan terbaru di toko ini</p>
			</div>
			<?php $this->load->view('stok/_movements', array('movements' => $movements)); ?>
		</section>
	</div>
</div>

<?php if ($can_adjust): ?>
<!-- Modal tambah / penyesuaian stok -->
<div id="stock-modal" class="fixed inset-0 z-50 hidden items-end justify-center bg-ink-900/40 p-4 sm:items-center" data-modal role="dialog" aria-modal="true" aria-labelledby="stock-title">
	<form class="w-full max-w-md rounded-lg bg-white shadow-xl" action="<?= site_url('stok/simpan') ?>" data-ajax-form data-reload="false" data-stock-form>
		<input type="hidden" name="view_store" value="<?= $store['id'] ?>" data-keep>
		<div class="flex items-center justify-between border-b border-line-200 px-5 py-4">
			<h3 id="stock-title" class="text-base font-semibold text-ink-900" data-modal-title>Tambah Stok</h3>
			<button type="button" class="<?= UI_ICON_BTN ?>" data-modal-close aria-label="Tutup"><?= icon('x', 'h-5 w-5') ?></button>
		</div>
		<div class="space-y-4 px-5 py-4">
			<div data-field>
				<label class="<?= UI_LABEL ?>" for="sm-toko">Toko <span class="text-red-600">*</span></label>
				<select id="sm-toko" name="store_id" required class="<?= UI_INPUT ?>">
					<?php foreach ($stores as $s): ?><option value="<?= $s['id'] ?>"><?= html_escape($s['nama_toko']) ?> — <?= html_escape($s['nama_kota']) ?></option><?php endforeach; ?>
				</select>
			</div>
			<div data-field>
				<label class="<?= UI_LABEL ?>" for="sm-produk">Produk <span class="text-red-600">*</span></label>
				<select id="sm-produk" name="produk_id" required class="<?= UI_INPUT ?>">
					<option value="">Pilih produk</option>
					<?php foreach ($products as $pr): ?><option value="<?= $pr['id'] ?>"><?= html_escape($pr['kode_barang'].' · '.$pr['nama_produk']) ?></option><?php endforeach; ?>
				</select>
			</div>
			<div class="grid grid-cols-2 gap-4">
				<div data-field>
					<label class="<?= UI_LABEL ?>" for="sm-jenis">Jenis</label>
					<select id="sm-jenis" name="jenis" class="<?= UI_INPUT ?>">
						<option value="Penambahan Manual">Barang masuk</option>
						<option value="Stok Opname">Stok opname</option>
					</select>
				</div>
				<div data-field>
					<label class="<?= UI_LABEL ?>" for="sm-jumlah"><span data-jumlah-label>Jumlah masuk</span> <span class="text-red-600">*</span></label>
					<input id="sm-jumlah" name="jumlah" type="number" required min="1" step="1" class="<?= UI_INPUT ?>" placeholder="0" data-jumlah>
				</div>
			</div>
			<div data-field>
				<label class="<?= UI_LABEL ?>" for="sm-catatan">Catatan</label>
				<textarea id="sm-catatan" name="catatan" rows="2" class="<?= UI_INPUT ?>" placeholder="Mis. kiriman gudang batch Oktober / 2 rusak"></textarea>
				<p class="mt-1 text-xs text-ink-600" data-jenis-help></p>
			</div>
		</div>
		<div class="flex justify-end gap-2 border-t border-line-200 px-5 py-4">
			<button type="button" class="<?= UI_BTN ?>" data-modal-close>Batal</button>
			<button type="submit" class="<?= UI_BTN_PRIMARY ?>">Simpan</button>
		</div>
	</form>
</div>

<?php endif; ?>

<?php if ($can_tester): ?>
<!-- Modal kondisi tester -->
<div id="tester-modal" class="fixed inset-0 z-50 hidden items-end justify-center bg-ink-900/40 p-4 sm:items-center" data-modal role="dialog" aria-modal="true" aria-labelledby="tester-title">
	<form class="flex max-h-full w-full max-w-lg flex-col rounded-lg bg-white shadow-xl" action="<?= site_url('stok/kondisi_tester') ?>" data-ajax-form data-reload="false">
		<input type="hidden" name="view_store" value="<?= $store['id'] ?>" data-keep>
		<div class="flex items-center justify-between border-b border-line-200 px-5 py-4">
			<h3 id="tester-title" class="text-base font-semibold text-ink-900" data-modal-title>Kondisi Tester</h3>
			<button type="button" class="<?= UI_ICON_BTN ?>" data-modal-close aria-label="Tutup"><?= icon('x', 'h-5 w-5') ?></button>
		</div>
		<div class="scrollbar-thin space-y-5 overflow-y-auto px-5 py-4">
			<input type="hidden" name="store_id">
			<input type="hidden" name="produk_id">
			<div class="flex items-center gap-3 rounded-lg bg-paper px-3 py-2.5">
				<?= icon('beaker', 'h-5 w-5 shrink-0 text-ink-500') ?>
				<div class="min-w-0 text-sm">
					<p class="truncate font-medium text-ink-900" data-tester-name></p>
					<p class="text-xs text-ink-600"><?= html_escape($store['nama_toko']) ?> · catatan baru menggantikan catatan sebelumnya</p>
				</div>
			</div>
			<?php
			$groups = array(
				'isi'      => array('Isi tester', 'Perkiraan sisa isi tester yang dipajang.'),
				'wadah'    => array('Wadah / kemasan', 'Botol, tube, tutup, pump, dan label.'),
				'kualitas' => array('Kualitas isi', 'Warna, aroma, tekstur, dan tanggal kedaluwarsa.'),
			);
			foreach ($groups as $name => $g): ?>
				<fieldset data-field>
					<legend class="<?= UI_LABEL ?>"><?= $g[0] ?> <span class="text-red-600">*</span></legend>
					<p class="-mt-0.5 mb-2 text-xs text-ink-600"><?= $g[1] ?></p>
					<div class="grid grid-cols-2 gap-2">
						<?php foreach ($tester_options[$name] as $opt => $bobot): ?>
							<label class="flex min-h-[40px] cursor-pointer items-center gap-2 rounded-md border border-line-300 px-3 py-2 text-sm text-ink-900 hover:border-line-500 has-[:checked]:border-accent has-[:checked]:bg-brand-pink-50 has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-accent">
								<input type="radio" name="<?= $name ?>" value="<?= html_escape($opt) ?>" required class="h-4 w-4 shrink-0">
								<span><?= html_escape($opt) ?></span>
							</label>
						<?php endforeach; ?>
					</div>
				</fieldset>
			<?php endforeach; ?>
			<div data-field>
				<label class="<?= UI_LABEL ?>" for="tc-catatan">Catatan</label>
				<textarea id="tc-catatan" name="catatan" rows="2" maxlength="255" class="<?= UI_INPUT ?>" placeholder="Mis. pump macet, label pudar, sudah minta ganti ke TL"></textarea>
			</div>
		</div>
		<div class="flex justify-end gap-2 border-t border-line-200 px-5 py-4">
			<button type="button" class="<?= UI_BTN ?>" data-modal-close>Batal</button>
			<button type="submit" class="<?= UI_BTN_PRIMARY ?>">Simpan kondisi</button>
		</div>
	</form>
</div>
<?php endif; ?>
<?= page_data('stok-data', array(
	'cls'          => array('tab' => $tab_off, 'tabOn' => $tab_on, 'chip' => $chip_off, 'chipOn' => $chip_on),
	'label'        => array('jenis' => $jenis_opts, 'status' => $status_opts),
	'defaultJenis' => $jenis_default,
	'filter'       => array('jenis' => $filter['jenis'], 'status' => $filter['status'], 'q' => $filter['q']),
)) ?>
<?= page_script('stok') ?>
<?php endif; ?>
