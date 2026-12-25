<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Stok Toko (revisi UI 25 Des 2026): pilihan toko (+ "stok awal belum diisi") & pil "n produk perlu diisi di toko lain", tiga angka
 * (Produk jual · Menipis · Habis), tab garis bawah Produk jual · Sample · Tester, lalu kelompok Perlu perhatian → Belum diisi /
 * Belum dicek → "n produk aman" (dilipat). Toko yang stok awalnya belum diisi: kartu kosong + "Isi stok awal" (Admin).
 * Skrip: assets/js/stok.js. Variabel: Stok::_store_page.
 */
if ( ! $store): ?>
	<?= page_header('Stok Toko') ?>
	<div class="<?= UI_CARD ?>"><?= empty_state('Belum ada toko', 'Belum ada toko aktif yang bisa ditampilkan stoknya.', 'store') ?></div>
<?php return; endif;

$is_ba  = $user['role'] === Role::BA;
$ready  = in_array((int) $store['id'], $filled, TRUE);
$adjust = site_url('stok/penyesuaian').'?toko='.$store['id'];
$opname = site_url('stok/opname').'?toko='.$store['id'];
$actions = '<a href="'.site_url('stok/rekap').'" class="'.UI_BTN.'" data-recap-link>'.icon('chart', 'h-4 w-4').' Rekap stok</a>'
	.($can_adjust && $ready ? '<a href="'.$adjust.'" class="'.UI_BTN_PRIMARY.'" data-batch-link="penyesuaian">'.icon('adjust', 'h-4 w-4').' Hitung ulang stok</a>' : '')
	.($can_opname ? '<a href="'.$opname.'" class="'.UI_BTN_PRIMARY.'" data-batch-link="opname">'.icon('adjust', 'h-4 w-4').' Stok opname</a>' : '');   // BA (migrasi 049)
$counts = array_count_values(array_column($items, 'jenis')) + array('Jual' => 0, 'Sample' => 0, 'Tester' => 0);
$jenis_opts = array('Jual' => 'Produk jual', 'Sample' => 'Sample', 'Tester' => 'Tester');
$group_label = array(
	'Jual'   => array('perhatian' => 'Perlu perhatian', 'belum' => 'Belum diisi', 'aman' => 'produk aman'),
	'Sample' => array('perhatian' => 'Perlu perhatian', 'belum' => 'Belum diisi', 'aman' => 'sample aman'),
	'Tester' => array('perhatian' => 'Perlu perhatian', 'belum' => 'Belum dicek', 'aman' => 'tester baik'),
);
$tab     = '-mb-px flex min-h-12 flex-1 items-center justify-center gap-1.5 whitespace-nowrap border-b-2 px-3 transition-colors sm:flex-none sm:px-6';
$tab_on  = $tab.' border-accent font-semibold text-accent-strong';
$tab_off = $tab.' border-transparent text-ink-600 hover:border-line-300 hover:text-ink-900';
$rows_of = function ($g) use ($items) { return array_filter($items, function ($p) use ($g) { return Stock_presenter::group($p) === $g; }); };
$opt_label = function ($s) use ($filled) { return $s['nama_toko'].(in_array((int) $s['id'], $filled, TRUE) ? '' : ' · stok awal belum diisi'); };
?>

<?= page_header('Stok Toko', '', $actions) ?>

<div class="mb-6 flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
	<?php if ($is_ba): ?>
		<?php $this->load->view('partials/store_picker', array('url' => 'stok', 'class' => 'w-full lg:max-w-xl',
			'note' => $can_opname ? 'tugasmu: catat kondisi tester & stok opname produk jual' : ($can_tester ? 'stok jual diurus Admin, tugasmu catat kondisi tester' : 'stok jual diurus Admin'))); ?>
	<?php else: ?>
		<form method="get" action="<?= site_url('stok') ?>" class="flex flex-col gap-2 sm:flex-row sm:items-center sm:gap-3">
			<label for="pilih-toko" class="text-sm font-medium text-ink-700">Toko</label>
			<select id="pilih-toko" name="toko" class="<?= UI_FILTER ?> sm:!w-96" data-autosubmit>
				<?php $kota = NULL; foreach ($stores as $s): ?>
					<?php if ($kota !== $s['nama_kota']): ?><?= $kota !== NULL ? '</optgroup>' : '' ?><optgroup label="<?= html_escape($s['nama_kota']) ?>"><?php $kota = $s['nama_kota']; endif; ?>
					<option value="<?= $s['id'] ?>" <?= $s['id'] === $store['id'] ? 'selected' : '' ?>><?= html_escape($opt_label($s)) ?></option>
				<?php endforeach; ?></optgroup>
			</select>
			<?php foreach ($filter as $k => $v): ?><input type="hidden" name="<?= $k ?>" value="<?= html_escape($v) ?>" data-keep-filter><?php endforeach; ?>
			<span class="text-sm text-ink-600 max-sm:hidden"><?= html_escape($store['nama_kota']) ?></span>
		</form>
	<?php endif; ?>

	<?php if ($others): ?>
		<div class="relative self-start lg:self-auto" data-others-panel>
			<button type="button" class="inline-flex min-h-11 items-center gap-2 rounded-full border border-amber-200 bg-amber-50 px-4 text-sm font-medium text-amber-900 transition-colors hover:bg-amber-100"
				data-dropdown-toggle="#stok-others" aria-controls="stok-others">
				<span class="tabular"><?= count($others) ?></span> produk perlu diisi di toko lain <?= icon('chevron-right', 'h-4 w-4') ?>
			</button>
			<div id="stok-others" class="absolute left-0 z-30 mt-2 hidden w-[min(22rem,calc(100vw-2rem))] overflow-hidden rounded-lg border border-line-200 bg-white shadow-lg lg:left-auto lg:right-0" data-dropdown>
				<p class="border-b border-line-200 px-4 py-2.5 text-xs text-ink-600">Produk jual &amp; sample menipis / habis</p>
				<ul class="scrollbar-thin max-h-80 divide-y divide-line-100 overflow-y-auto">
					<?php foreach ($others as $o): ?>
						<li>
							<a href="<?= site_url('stok').'?toko='.$o['store_id'].'&jenis='.$o['jenis'] ?>" class="flex min-h-11 items-center justify-between gap-3 px-4 py-2.5 text-sm hover:bg-paper">
								<span class="min-w-0">
									<span class="block truncate font-medium text-ink-900"><?= html_escape($o['produk']) ?></span>
									<span class="block truncate text-xs text-ink-600"><?= $o['jenis'] === 'Sample' ? 'Sample · ' : '' ?><?= html_escape($o['toko']) ?></span>
								</span>
								<span class="shrink-0 text-right text-base font-semibold tabular <?= $o['stok'] <= 0 ? 'text-accent-strong' : 'text-amber-800' ?>"><?= $o['stok'] ?></span>
							</a>
						</li>
					<?php endforeach; ?>
				</ul>
			</div>
		</div>
	<?php endif; ?>
</div>

<?php if ( ! $ready): ?>
	<section class="<?= UI_CARD ?> mb-6 px-6 py-12 text-center sm:py-16" data-stock-unfilled>
		<span class="mx-auto grid h-14 w-14 place-items-center rounded-2xl bg-brand-pink-50 text-accent" aria-hidden="true"><?= icon('cube', 'h-7 w-7') ?></span>
		<h2 class="mt-5 text-xl font-semibold text-ink-900">Stok awal <?= html_escape($store['nama_toko']) ?> belum diisi</h2>
		<p class="mx-auto mt-2 max-w-2xl text-ink-600">Ada <?= $counts['Jual'] ?> produk jual, <?= $counts['Sample'] ?> sample, dan <?= $counts['Tester'] ?> tester.
			Selama stok awal kosong, status menipis &amp; habis belum bisa dihitung dan produk belum bisa dicatat terjual atau dibagikan di LogBook.</p>
		<?php if ($can_adjust): ?>
			<a href="<?= $adjust ?>" class="<?= UI_BTN_PRIMARY ?> mt-6" data-batch-link="penyesuaian">Isi stok awal</a>
		<?php else: ?>
			<p class="mt-4 text-sm font-medium text-ink-700">Minta Admin mengisi stok awal toko ini.</p>
		<?php endif; ?>
	</section>
<?php else: ?>
	<?php $this->load->view('stok/_summary', array('summary' => $summary)); ?>
<?php endif; ?>

<?php if ($ready || ($is_ba && $can_tester)):   // toko kosong: BA tetap bisa mencatat kondisi tester ?>
<section class="mb-6" aria-label="Daftar stok <?= html_escape($store['nama_toko']) ?>">
	<div class="sticky top-16 z-10 -mx-4 bg-paper px-4 sm:-mx-6 sm:px-6 lg:mx-0 lg:px-0" data-stock-filters>
		<div class="flex border-b border-line-200" role="group" aria-label="Jenis produk">
			<?php foreach ($jenis_opts as $v => $l): $on = $filter['jenis'] === $v; ?>
				<button type="button" class="<?= $on ? $tab_on : $tab_off ?>" data-filter-jenis="<?= $v ?>" aria-pressed="<?= $on ? 'true' : 'false' ?>"><?= $l ?> <span class="font-normal tabular text-ink-600" data-count><?= $counts[$v] ?></span></button>
			<?php endforeach; ?>
		</div>
		<div class="flex items-center gap-2 py-3">
			<div class="relative min-w-0 flex-1">
				<label for="stok-cari" class="sr-only">Cari produk</label>
				<span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-ink-500" aria-hidden="true"><?= icon('search', 'h-4 w-4') ?></span>
				<input id="stok-cari" type="search" inputmode="search" autocomplete="off" value="<?= html_escape($filter['q']) ?>" placeholder="Cari kode atau nama produk" class="<?= UI_INPUT ?> !mt-0 bg-white pl-9" data-filter-q>
			</div>
			<button type="button" class="hidden min-h-11 shrink-0 items-center gap-1 rounded-md px-2 text-sm font-medium text-accent-strong hover:bg-brand-pink-50 mouse:lg:min-h-9" data-filter-clear><?= icon('x', 'h-4 w-4') ?> Hapus filter</button>
		</div>
	</div>

	<p class="sr-only mb-2 text-sm text-ink-600" data-result role="status"></p>
	<?php foreach (array('Jual' => 'produk jual', 'Sample' => 'sample') as $j => $what): if (empty($restock[$j])) continue; ?>
		<div class="mb-3 flex flex-wrap items-center justify-between gap-2 rounded-lg bg-brand-peach-50 px-3 py-2 text-sm text-brand-peach-900 <?= $filter['jenis'] === $j ? '' : 'hidden' ?>" data-restock="<?= $j ?>">
			<p class="flex items-center gap-2"><?= icon('warning', 'h-4 w-4 shrink-0') ?> <span><b class="font-semibold tabular"><?= $restock[$j] ?></b> <?= $what ?> menipis / habis di toko ini.</span></p>
			<a href="<?= site_url('permohonan/buat').'?toko='.$store['id'].'&isi='.$j ?>" class="<?= UI_BTN_PRIMARY ?>" data-restock-link><?= icon('document', 'h-4 w-4') ?> Ajukan surat</a>
		</div>
	<?php endforeach; ?>

	<div class="space-y-6" id="stock-table">
		<?php foreach (array('perhatian', 'belum') as $g): $list = $rows_of($g); ?>
			<section data-stock-group="<?= $g ?>">
				<h3 class="mb-2 px-1 text-sm font-semibold text-ink-600"><span data-group-label><?= $group_label[$filter['jenis']][$g] ?></span> · <span class="tabular" data-group-count><?= count($list) ?></span></h3>
				<ul class="grid gap-2 xl:grid-cols-2" data-group-list>
					<?php foreach ($list as $p) $this->load->view('stok/_row', array('p' => $p, 'store' => $store, 'can_tester' => $can_tester, 'tester_options' => $tester_options)); ?>
				</ul>
			</section>
		<?php endforeach; ?>
		<section data-stock-group="aman">
			<button type="button" class="group/safe flex min-h-14 w-full items-center justify-between gap-3 rounded-xl border border-line-200 bg-white px-4 text-left font-medium text-ink-900 transition-colors hover:border-line-300 sm:px-5"
				data-safe-toggle aria-expanded="false">
				<span><span class="tabular" data-group-count><?= count($rows_of('aman')) ?></span> <span data-group-label><?= $group_label[$filter['jenis']]['aman'] ?></span></span>
				<?= icon('chevron-right', 'h-5 w-5 shrink-0 text-ink-600 transition-transform group-aria-expanded/safe:rotate-90') ?>
			</button>
			<ul class="mt-2 hidden gap-2 xl:grid-cols-2 [&:not(.hidden)]:grid" data-group-list>
				<?php foreach ($rows_of('aman') as $p) $this->load->view('stok/_row', array('p' => $p, 'store' => $store, 'can_tester' => $can_tester, 'tester_options' => $tester_options)); ?>
			</ul>
		</section>
		<div class="hidden rounded-xl border border-dashed border-line-300 px-6 py-10 text-center" data-empty-row>
			<span class="mx-auto block w-fit text-ink-500" aria-hidden="true"><?= icon('search', 'h-6 w-6') ?></span>
			<p class="mt-2 font-medium text-ink-900">Tidak ada produk yang cocok</p>
			<p class="mt-1 text-sm text-ink-600" data-empty-text></p>
			<button type="button" class="<?= UI_BTN ?> mt-4" data-filter-clear><?= icon('x', 'h-4 w-4') ?> Hapus filter</button>
		</div>
	</div>
</section>
<?php endif; ?>

<p class="mb-6 rounded-xl border border-dashed border-line-300 px-4 py-3 text-sm text-ink-600 sm:px-5" data-stock-note>
	<?php if ($can_adjust): ?>
		Stok berkurang otomatis dari LogBook dan bertambah dari surat yang diterima. Kalau jumlah di rak berbeda, sesuaikan lewat
		<a href="<?= $adjust ?>" class="<?= UI_LINK ?>"><?= $ready ? 'Hitung ulang stok' : 'Isi stok awal' ?></a>.
	<?php elseif ($can_opname): ?>
		Stok berkurang otomatis dari LogBook. Kalau jumlah di rak berbeda, laporkan lewat <a href="<?= $opname ?>" class="<?= UI_LINK ?>">Stok opname</a> — Team Leader akan mengecek.
	<?php else: ?>
		Stok berkurang otomatis dari LogBook dan diurus Admin.<?= $can_tester ? ' Tugasmu di sini cukup mencatat kondisi tester.' : ' Halaman ini hanya untuk melihat.' ?>
	<?php endif; ?>
</p>

<details class="<?= UI_CARD ?> group" data-movements-panel>
	<summary class="flex min-h-11 cursor-pointer list-none items-center justify-between gap-3 px-5 py-4 [&::-webkit-details-marker]:hidden">
		<span class="flex min-w-0 items-center gap-3">
			<span class="grid h-9 w-9 shrink-0 place-items-center rounded-lg bg-line-100 text-ink-600"><?= icon('clock', 'h-5 w-5') ?></span>
			<span class="min-w-0"><span class="block text-base font-semibold text-ink-900">Riwayat Pergerakan Stok</span><span class="block text-sm text-ink-600">Barang masuk dari surat, terjual, sample dibagikan &amp; penyesuaian di toko ini</span></span>
		</span>
		<?= icon('chevron-down', 'h-5 w-5 shrink-0 text-ink-500 transition-transform group-open:rotate-180') ?>
	</summary>
	<div class="border-t border-line-200"><?php $this->load->view('stok/_movements', $moves); ?></div>
</details>

<?php if ($can_tester) $this->load->view('stok/_tester_modal', array('store' => $store, 'tester_adjust' => $tester_adjust, 'tester_options' => $tester_options)); ?>
<?= page_data('stok-data', array(
	'cls'          => array('tab' => $tab_off, 'tabOn' => $tab_on),
	'label'        => array('jenis' => $jenis_opts, 'group' => $group_label),
	'defaultJenis' => $jenis_default,
	'filter'       => array('jenis' => $filter['jenis'], 'status' => $filter['status'], 'q' => $filter['q']),
)) ?>
<?= page_script('stok') ?>
