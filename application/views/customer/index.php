<?php defined('BASEPATH') OR exit('No direct script access allowed');
/** Data Customer. Variabel: $rows, $f (filter), $total, $counts (total, baru, aktif, tidak_aktif), $page_no, $pages, $cities, $stores, $can_export,
 *  $lists (pilihan daftar Pembeli Primaderma Center | Semua customer bagi pemegang pdc.serve, keputusan 16 Des 2026 — NULL bila tidak) */
$q = $_GET;
unset($q['page']);
if ($lists) $q['daftar'] = 'semua';   // tetap di daftar ini saat filter / status diganti (bawaan akun PDC = pembeli PDC)
$link = function (array $over) use ($q) { $p = array_filter(array_merge($q, $over), 'strlen'); unset($p['page']); return site_url('customer').($p ? '?'.http_build_query($p) : ''); };
$cards = array(
	''            => array('Semua customer', $counts['total'], 'Sesuai filter'),
	'baru'        => array('Baru', $counts['baru'], 'Bergabung bulan ini'),
	'aktif'       => array('Aktif', $counts['aktif'], 'Datang ≤ '.Customer_model::INACTIVE_DAYS.' hari terakhir'),
	'tidak_aktif' => array('Tidak aktif', $counts['tidak_aktif'], 'Tidak datang > '.Customer_model::INACTIVE_DAYS.' hari'),
);
/* Kunjungan & belanja per unit (buku customer bersama, migrasi 071): angka PDC tampil bila customer pernah belanja di PDC */
$per_unit = function ($retail, $pdc, callable $fmt) {
	if ((int) $pdc === 0) return '<p class="text-ink-900">'.$fmt($retail).'</p>';
	$line = function ($unit, $v, $attr) use ($fmt) { return '<p class="whitespace-nowrap text-ink-900"'.$attr.'><span class="text-xs text-ink-600">'.$unit.'</span> '.$fmt($v).'</p>'; };
	return $line('Retail', $retail, '').$line('PDC', $pdc, ' data-pdc-num');
};
$times = function ($n) { return angka($n).'×'; };
$actions = $can_export ? '<a href="'.site_url('customer/export').'?'.http_build_query($q).'" class="'.UI_BTN.'" title="'.($wilayah ? 'Berisi customer yang bergabung atau pernah datang di wilayah Anda' : 'Semua customer sesuai filter').'" data-export>'
	.icon('download', 'h-4 w-4').($wilayah ? ' Ekspor (wilayah Anda)' : ' Ekspor Excel').'</a>' : '';
?>

<?= page_header('Data Customer', 'Customer se-Indonesia — retail & Primaderma Center — dan toko yang didatanginya. Kode = KOTA-TOKO-NOMOR.', $actions) ?>
<?php $this->load->view('customer/_daftar', array('lists' => $lists, 'on' => 'semua')); ?>

<!-- Ringkasan status (sekaligus filter) -->
<nav class="mb-6 grid grid-cols-2 gap-3 lg:grid-cols-4" aria-label="Filter status customer">
	<?php foreach ($cards as $key => $card): $active = $f['status'] === $key; ?>
		<?= stat_tile($card[0], angka($card[1]), array('href' => $link(array('status' => $key)), 'sub' => $card[2],
			'class' => 'transition-colors hover:border-line-500 '.($active ? 'ring-2 ring-accent ring-offset-1' : ''),
			'attr' => ($active ? 'aria-current="true" ' : '').'data-status-card="'.($key ?: 'semua').'"')) ?>
	<?php endforeach; ?>
</nav>

<section class="<?= UI_CARD ?>">
	<form method="get" action="<?= site_url('customer') ?>" data-filter-form class="grid grid-cols-2 gap-2 border-b border-line-200 p-4 md:grid-cols-3 xl:grid-cols-6">
		<?php if ($f['status']): ?><input type="hidden" name="status" value="<?= $f['status'] ?>"><?php endif; ?>
		<?php if ($lists): ?><input type="hidden" name="daftar" value="semua"><?php endif; ?>
		<div class="relative col-span-2 md:col-span-3 xl:col-span-2" data-filter-main>
			<span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-ink-500"><?= icon('search', 'h-4 w-4') ?></span>
			<input type="search" name="q" value="<?= html_escape($f['q']) ?>" placeholder="Cari nama, no. HP, atau kode customer…" class="<?= UI_FILTER ?> pl-9" aria-label="Cari customer">
		</div>
		<select name="kota" class="<?= UI_FILTER ?>" aria-label="Kota (bergabung atau pernah datang)" title="Customer yang bergabung atau pernah datang ke toko di kota ini" data-autosubmit>
			<option value="">Semua kota</option>
			<?php foreach ($cities as $c): ?><option value="<?= $c['id'] ?>" <?= $f['kota'] === $c['id'] ? 'selected' : '' ?>><?= html_escape($c['nama_kota']) ?></option><?php endforeach; ?>
		</select>
		<select name="toko" class="<?= UI_FILTER ?>" aria-label="Toko (bergabung atau pernah datang)" title="Customer yang bergabung atau pernah datang ke toko ini" data-autosubmit>
			<option value="">Semua toko</option>
			<?php foreach ($stores as $s): ?><option value="<?= $s['id'] ?>" <?= $f['toko'] === $s['id'] ? 'selected' : '' ?>><?= html_escape($s['nama_toko'].($f['kota'] ? '' : ' — '.$s['nama_kota'])) ?></option><?php endforeach; ?>
		</select>
		<input type="date" name="dari" value="<?= $f['dari'] ?>" class="<?= UI_FILTER ?>" aria-label="Bergabung dari tanggal" title="Bergabung dari tanggal">
		<input type="date" name="sampai" value="<?= $f['sampai'] ?>" class="<?= UI_FILTER ?>" aria-label="Bergabung sampai tanggal" title="Bergabung sampai tanggal">
		<div class="col-span-2 flex flex-wrap gap-2 md:col-span-3 xl:col-span-full xl:justify-end" data-filter-actions>
			<?= filter_toggle() ?>
			<a href="<?= site_url('customer').($lists ? '?daftar=semua' : '') ?>" class="<?= UI_BTN ?>">Reset</a>
			<button type="submit" class="<?= UI_BTN_PRIMARY ?>"><?= icon('filter', 'h-4 w-4') ?> Terapkan</button>
		</div>
	</form>

	<?php if ( ! $rows): ?>
		<?= empty_state('Tidak ada customer', 'Coba ubah pencarian atau filter.', 'user') ?>
	<?php else: ?>
	<div class="<?= UI_TABLE_WRAP ?>">
		<table data-cards class="min-w-full divide-y divide-line-100 text-sm" data-customer-table>
			<thead class="bg-paper">
				<tr>
					<th scope="col" data-card="title" class="<?= UI_TH ?>">Customer</th>
					<th scope="col" data-card="more" class="<?= UI_TH ?>">Bergabung</th>
					<th scope="col" data-card="more" class="<?= UI_TH ?> text-right">Kunjungan</th>
					<th scope="col" class="<?= UI_TH ?> text-right">Total belanja</th>
					<th scope="col" class="<?= UI_TH ?>">Terakhir datang</th>
					<th scope="col" class="<?= UI_TH ?>">Status</th>
					<th scope="col" data-card="actions" class="<?= UI_TH ?>"><span class="sr-only">Aksi</span></th>
				</tr>
			</thead>
			<tbody class="divide-y divide-line-100">
				<?php foreach ($rows as $c): ?>
					<tr class="hover:bg-paper" data-customer-row="<?= $c['id'] ?>">
						<td class="<?= UI_TD ?> whitespace-nowrap">
							<a href="<?= site_url('customer/lihat/'.$c['id']) ?>" class="font-medium text-ink-900 hover:text-accent-strong"><?= html_escape($c['nama_customer']) ?></a>
							<p class="text-xs text-ink-600"><span class="font-mono tabular" data-customer-code><?= html_escape($c['kode']) ?></span> · <?= format_hp($c['no_hp']) ?></p>
						</td>
						<td class="<?= UI_TD ?> min-w-[11rem]">
							<p class="text-ink-900"><?= tanggal_indo($c['bergabung_pada'], 'short') ?></p>
							<p class="text-xs text-ink-600"><?= html_escape(implode(' · ', array_filter(array($c['toko_bergabung'], $c['kota_bergabung'])))) ?: '—' ?></p>
						</td>
						<td class="<?= UI_TD ?> text-right tabular" data-customer-visits><?= $per_unit($c['kunjungan'], $c['pdc_kunjungan'], $times) ?></td>
						<td class="<?= UI_TD ?> whitespace-nowrap text-right tabular" title="<?= rupiah($c['total_belanja']).($c['pdc_belanja'] > 0 ? ' · PDC '.rupiah($c['pdc_belanja']) : '') ?>" data-customer-spend><?= $per_unit($c['total_belanja'], $c['pdc_belanja'], 'rupiah_singkat') ?></td>
						<td class="<?= UI_TD ?> min-w-[9rem]">
							<p class="text-ink-900"><?= $c['terakhir_datang'] ? tanggal_indo($c['terakhir_datang'], 'short') : '—' ?></p>
							<p class="text-xs text-ink-600"><?= html_escape($c['toko_terakhir'] ?: '—') ?><?php if ($c['n_toko'] > 1): ?> · <span class="font-medium text-ink-700" data-n-toko><?= $c['n_toko'] ?> toko</span><?php endif; ?></p>
						</td>
						<td class="<?= UI_TD ?> whitespace-nowrap"><?= status_badge($c['status']) ?></td>
						<td class="<?= UI_TD ?> text-right"><a href="<?= site_url('customer/lihat/'.$c['id']) ?>" class="<?= UI_BTN ?> py-1.5"><?= icon('eye', 'h-4 w-4') ?> Detail</a></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	</div>
	<?php endif; ?>

	<?php $this->load->view('partials/pagination', array('page_no' => $page_no, 'pages' => $pages, 'total' => $total, 'per_page' => Customer_model::PER_PAGE, 'base' => 'customer')); ?>
	<p class="border-t border-line-200 px-5 py-3 text-xs text-ink-600"><span class="block max-w-xl">
		Baru = bergabung bulan ini · Aktif = datang (LogBook / analisis kulit) dalam <?= Customer_model::INACTIVE_DAYS ?> hari terakhir · Tidak aktif = lebih dari <?= Customer_model::INACTIVE_DAYS ?> hari tidak datang.
		Asal bergabung dicatat sekali saat customer pertama tercatat dan tidak berubah. Filter kota/toko mencakup customer yang bergabung atau pernah datang ke sana.
	</span></p>
</section>
