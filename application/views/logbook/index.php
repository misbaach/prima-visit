<?php defined('BASEPATH') OR exit('No direct script access allowed');
/** Variabel: $rows, $f (filter), $total, $page_no, $pages, $per_page, $all, $stores, $bas, $can_export, $can_edit (logbook.edit) */
$q = $_GET;
unset($q['page']);

$actions = '';
if ($can_export)
{
	$actions .= '<a href="'.site_url('logbook/export').'?'.http_build_query($q).'" class="'.UI_BTN.'">'.icon('download', 'h-4 w-4').' Ekspor Excel</a>';
}
if ( ! $all)
{
	$actions .= '<a href="'.site_url('logbook/tambah').'" class="'.UI_BTN_PRIMARY.'">'.icon('plus', 'h-4 w-4').' Input LogBook</a>';
}
?>

<?= page_header('Riwayat LogBook', $all ? 'Semua catatan customer dari seluruh Beauty Advisor.' : 'Semua catatan customer yang pernah kamu input.', $actions) ?>


<section class="<?= UI_CARD ?>">
	<!-- Filter -->
	<form method="get" action="<?= site_url('logbook') ?>" data-filter-form class="grid grid-cols-2 gap-2 border-b border-line-200 p-4 md:grid-cols-3 <?= $all ? 'xl:grid-cols-6' : 'xl:grid-cols-5' ?>">
		<div class="relative col-span-2 md:col-span-3 xl:col-span-2" data-filter-main>
			<span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-ink-500"><?= icon('search', 'h-4 w-4') ?></span>
			<input type="search" name="q" value="<?= html_escape($f['q']) ?>" placeholder="Cari nama, no. HP, topik, #ID…" class="<?= UI_FILTER ?> pl-9" aria-label="Cari">
		</div>
		<input type="date" name="dari" value="<?= $f['dari'] ?>" class="<?= UI_FILTER ?>" aria-label="Dari tanggal">
		<input type="date" name="sampai" value="<?= $f['sampai'] ?>" class="<?= UI_FILTER ?>" aria-label="Sampai tanggal">
		<select name="toko" class="<?= UI_FILTER ?>" aria-label="Toko" data-autosubmit>
			<option value="">Semua toko</option>
			<?php foreach ($stores as $s): ?><option value="<?= $s['id'] ?>" <?= $f['toko'] === $s['id'] ? 'selected' : '' ?>><?= html_escape($s['nama_toko']) ?></option><?php endforeach; ?>
		</select>
		<?php if ($all): ?>
		<select name="ba" class="<?= UI_FILTER ?>" aria-label="Beauty Advisor" data-autosubmit>
			<option value="">Semua BA</option>
			<?php foreach ($bas as $b): ?><option value="<?= $b['id'] ?>" <?= $f['ba'] === $b['id'] ? 'selected' : '' ?>><?= html_escape($b['nama_lengkap']) ?></option><?php endforeach; ?>
		</select>
		<?php endif; ?>
		<div class="col-span-2 flex flex-wrap gap-2 md:col-span-3 xl:col-span-full xl:justify-end" data-filter-actions>
			<?= filter_toggle() ?>
			<a href="<?= site_url('logbook') ?>" class="<?= UI_BTN ?>">Reset</a>
			<button type="submit" class="<?= UI_BTN_PRIMARY ?>"><?= icon('filter', 'h-4 w-4') ?> Terapkan</button>
		</div>
	</form>

	<?php if ( ! $rows): ?>
		<?= empty_state('Tidak ada LogBook', 'Coba ubah rentang tanggal atau filter lainnya.', 'book') ?>
	<?php else: ?>
	<div class="<?= UI_TABLE_WRAP ?>">
		<table data-cards class="min-w-full divide-y divide-line-100 text-sm">
			<thead class="bg-paper">
				<tr>
					<th scope="col" class="<?= UI_TH ?>">Waktu</th>
					<th scope="col" data-card="title" class="<?= UI_TH ?>">Customer</th>
					<?php if ($all): ?><th scope="col" data-card="more" class="<?= UI_TH ?>">Beauty Advisor</th><?php endif; ?>
					<th scope="col" class="<?= UI_TH ?>">Toko</th>
					<th scope="col" class="<?= UI_TH ?>">Topik &amp; produk</th>
					<th scope="col" data-card="more" class="<?= UI_TH ?>">Wilayah customer</th>
					<th scope="col" data-card="actions" class="<?= UI_TH ?>"><span class="sr-only">Aksi</span></th>
				</tr>
			</thead>
			<tbody class="divide-y divide-line-100">
				<?php foreach ($rows as $lb): ?>
					<tr class="hover:bg-paper" data-lb-row="<?= $lb['id'] ?>">
						<td class="<?= UI_TD ?> whitespace-nowrap">
							<p class="font-medium text-ink-900"><?= tanggal_indo($lb['tanggal'], 'short') ?></p>
							<p class="text-xs text-ink-600 tabular"><?= $lb['jam_kunjungan'] ?> · #<?= $lb['id'] ?></p>
						</td>
						<td class="<?= UI_TD ?> whitespace-nowrap">
							<p class="flex items-center gap-1.5 font-medium text-ink-900"><?= html_escape($lb['nama_customer']) ?><?php if ($lb['foto_url']): ?><span class="text-ink-500" title="Ada foto bersama customer" data-lb-has-photo><?= icon('camera', 'h-4 w-4') ?><span class="sr-only">(ada foto)</span></span><?php endif; ?></p>
							<p class="text-xs text-ink-600"><?= html_escape($lb['no_hp']) ?></p>
						</td>
						<?php if ($all): ?><td class="<?= UI_TD ?> whitespace-nowrap text-ink-700"><?= html_escape($lb['ba_nama']) ?></td><?php endif; ?>
						<td class="<?= UI_TD ?> min-w-[10rem] text-ink-700"><?= html_escape($lb['toko_nama']) ?></td>
						<td class="<?= UI_TD ?> min-w-[14rem]">
							<p class="line-clamp-1 text-ink-700"><?= html_escape($lb['topik_edukasi']) ?></p>
							<div class="mt-1 flex flex-wrap gap-1">
								<?php foreach ($lb['ringkas'] as $r): ?><span class="rounded bg-line-100 px-1.5 py-0.5 text-xs text-ink-600"><?= $r ?></span><?php endforeach; ?>
							</div>
						</td>
						<td class="<?= UI_TD ?> min-w-[9rem]">
							<?php if ($lb['kecamatan']): ?>
								<p class="text-ink-700"><?= html_escape($lb['kecamatan']) ?></p>
								<p class="text-xs text-ink-600"><?= html_escape($lb['kabupaten']) ?></p>
							<?php else: ?><span class="text-xs text-ink-500">—</span><?php endif; ?>
						</td>
						<td class="<?= UI_TD ?> text-right">
							<button type="button" class="<?= UI_BTN ?> py-1.5" data-lb-open="<?= json_attr($lb) ?>"><?= icon('eye', 'h-4 w-4') ?> Detail</button>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	</div>
	<?php endif; ?>

	<?php $this->load->view('partials/pagination', array('page_no' => $page_no, 'pages' => $pages, 'total' => $total, 'per_page' => $per_page, 'base' => 'logbook')); ?>
</section>

<?php $this->load->view('partials/logbook_drawer', array('can_edit' => $can_edit)); ?>

