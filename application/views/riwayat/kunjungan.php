<?php defined('BASEPATH') OR exit('No direct script access allowed');
/** Variabel: $rows, $stats, $total, $page_no, $pages, $f, $own, $stores, $bas, $can_export */
$avg = $stats['avg'];
$q = $_GET;
unset($q['page']);
$actions = $can_export ? '<a href="'.site_url('riwayat/kunjungan_export').'?'.http_build_query($q).'" class="'.UI_BTN.'">'.icon('download', 'h-4 w-4').' Ekspor Excel</a>' : '';
?>

<?= page_header('Riwayat Kunjungan', $own ? 'Daftar kunjungan yang pernah kamu lakukan.' : 'Daftar kunjungan lampau seluruh Beauty Advisor.', $actions) ?>

<div class="mb-6 grid grid-cols-2 gap-4 lg:grid-cols-4">
	<div class="<?= UI_CARD ?> p-4"><p class="text-sm text-ink-600">Kunjungan</p><p class="mt-1 text-2xl font-semibold text-ink-900"><?= $stats['total'] ?></p></div>
	<div class="<?= UI_CARD ?> p-4"><p class="text-sm text-ink-600">Rata-rata durasi</p><p class="mt-1 text-2xl font-semibold text-ink-900"><?= floor($avg / 60) ?>j <?= $avg % 60 ?>m</p></div>
	<div class="<?= UI_CARD ?> p-4"><p class="text-sm text-ink-600">Total LogBook</p><p class="mt-1 text-2xl font-semibold text-ink-900"><?= number_format($stats['logbook'], 0, ',', '.') ?></p></div>
	<div class="<?= UI_CARD ?> p-4"><p class="flex items-center gap-1.5 text-sm text-ink-600"><?= icon('refresh', 'h-4 w-4 text-brand-peach-600') ?> Ditutup otomatis</p><p class="mt-1 text-2xl font-semibold text-ink-900"><?= $stats['auto'] ?></p></div>
</div>

<section class="<?= UI_CARD ?>">
	<form method="get" action="<?= site_url('riwayat/kunjungan') ?>" data-filter-form class="grid grid-cols-2 gap-2 border-b border-line-200 p-4 md:grid-cols-3 <?= $own ? 'xl:grid-cols-5' : 'xl:grid-cols-6' ?>">
		<input type="date" name="dari" value="<?= $f['dari'] ?>" data-filter-main class="<?= UI_FILTER ?>" aria-label="Dari tanggal">
		<input type="date" name="sampai" value="<?= $f['sampai'] ?>" data-filter-main class="<?= UI_FILTER ?>" aria-label="Sampai tanggal">
		<select name="toko" class="<?= UI_FILTER ?>" aria-label="Toko">
			<option value="">Semua toko</option>
			<?php foreach ($stores as $s): ?><option value="<?= $s['id'] ?>" <?= $f['toko'] === $s['id'] ? 'selected' : '' ?>><?= html_escape($s['nama_toko']) ?></option><?php endforeach; ?>
		</select>
		<?php if ( ! $own): ?>
		<select name="ba" class="<?= UI_FILTER ?>" aria-label="Beauty Advisor">
			<option value="">Semua BA</option>
			<?php foreach ($bas as $b): ?><option value="<?= $b['id'] ?>" <?= $f['ba'] === $b['id'] ? 'selected' : '' ?>><?= html_escape($b['nama_lengkap']) ?></option><?php endforeach; ?>
		</select>
		<?php endif; ?>
		<select name="status" class="<?= UI_FILTER ?>" aria-label="Status">
			<option value="">Semua status</option>
			<?php foreach (array('Selesai', 'Ditutup Otomatis', 'Berjalan') as $s): ?><option <?= $f['status'] === $s ? 'selected' : '' ?>><?= $s ?></option><?php endforeach; ?>
		</select>
		<div class="col-span-2 flex flex-wrap gap-2 md:col-span-1" data-filter-actions>
			<?= filter_toggle() ?>
			<a href="<?= site_url('riwayat/kunjungan') ?>" class="<?= UI_BTN ?> flex-1">Reset</a>
			<button type="submit" class="<?= UI_BTN_PRIMARY ?> flex-1"><?= icon('filter', 'h-4 w-4') ?> Terapkan</button>
		</div>
	</form>

	<?php if ( ! $rows): ?>
		<?= empty_state('Tidak ada kunjungan', 'Coba ubah rentang tanggal atau filter.', 'store') ?>
	<?php else: ?>
	<div class="<?= UI_TABLE_WRAP ?>">
		<table data-cards class="min-w-full divide-y divide-line-100 text-sm">
			<thead class="bg-paper">
				<tr>
					<th scope="col" data-card="title" class="<?= UI_TH ?>">Tanggal</th>
					<?php if ( ! $own): ?><th scope="col" class="<?= UI_TH ?>">Beauty Advisor</th><?php endif; ?>
					<th scope="col" class="<?= UI_TH ?>">Toko</th>
					<th scope="col" class="<?= UI_TH ?>">Check-in</th>
					<th scope="col" class="<?= UI_TH ?>">Check-out</th>
					<th scope="col" class="<?= UI_TH ?>">Absen eksternal</th>
					<th scope="col" class="<?= UI_TH ?>">Durasi</th>
					<th scope="col" class="<?= UI_TH ?> text-right">LogBook</th>
					<th scope="col" class="<?= UI_TH ?>">Status</th>
				</tr>
			</thead>
			<tbody class="divide-y divide-line-100">
				<?php foreach ($rows as $v): ?>
					<tr class="hover:bg-paper">
						<td class="<?= UI_TD ?> whitespace-nowrap"><span class="font-medium text-ink-900"><?= tanggal_indo($v['tanggal'], 'day') ?>, <?= tanggal_indo($v['tanggal'], 'short') ?></span></td>
						<?php if ( ! $own): ?>
						<td class="<?= UI_TD ?> whitespace-nowrap"><div class="flex items-center gap-2"><?= avatar($v['ba'], 'h-7 w-7 text-xs') ?><span class="text-ink-700"><?= html_escape($v['ba']) ?></span></div></td>
						<?php endif; ?>
						<td class="<?= UI_TD ?> min-w-[11rem]"><p class="text-ink-700"><?= html_escape($v['toko']) ?></p><p class="text-xs text-ink-500"><?= html_escape($v['kota']) ?></p></td>
						<td class="<?= UI_TD ?> tabular text-ink-600"><?= $v['waktu_check_in'] ?: '—' ?></td>
						<td class="<?= UI_TD ?> tabular text-ink-600"><?= $v['status'] === 'Ditutup Otomatis' ? '<span class="text-brand-peach-800" title="Ditutup sistem">auto</span>' : ($v['waktu_check_out'] ?: '—') ?></td>
						<td class="<?= UI_TD ?> tabular text-ink-600"><?= $v['jam_absen_eksternal'] ?: '<span class="text-ink-500">—</span>' ?></td>
						<td class="<?= UI_TD ?> whitespace-nowrap tabular text-ink-600"><?= $v['durasi'] ?: '<span class="text-ink-500">—</span>' ?></td>
						<td class="<?= UI_TD ?> text-right font-medium tabular text-ink-900">
							<a href="<?= site_url('logbook').'?'.http_build_query(array('dari' => $v['tanggal'], 'sampai' => $v['tanggal'], 'toko' => $v['store_id'], 'ba' => $own ? NULL : $v['ba_id'])) ?>" class="hover:text-accent-strong hover:underline"><?= $v['logbook_count'] ?></a>
						</td>
						<td class="<?= UI_TD ?> whitespace-nowrap"><?= status_badge($v['status']) ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	</div>
	<?php endif; ?>
	<?php $this->load->view('partials/pagination', array('page_no' => $page_no, 'pages' => $pages, 'total' => $total, 'per_page' => 20, 'base' => 'riwayat/kunjungan')); ?>
</section>
