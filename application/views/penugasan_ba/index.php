<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Penugasan BA (Penugasan_ba::index). Variabel: $stores (Store_ba_model::overview), $bas (id => BA aktif di wilayah pemakai),
 * $cities (nama kota untuk filter), $can_import (Admin/MR: impor & unduh templat)
 */
$reason = function ($s) {
	if ((int) $s['status_aktif'] === 1) return 'Aktif';
	return $s['aktif_pabrik'] === '0' ? 'Ditutup pabrik' : 'Belum ada BA';
};
$active = count(array_filter($stores, function ($s) { return (int) $s['status_aktif'] === 1; }));
$closed = array_filter($stores, function ($s) { return $s['aktif_pabrik'] === '0' && $s['ba_ids']; });
$actions = $can_import ? '<a href="'.site_url('penugasan-ba/templat').'" class="'.UI_BTN.'">'.icon('download', 'h-4 w-4').' Unduh templat</a>'
	.'<button type="button" class="'.UI_BTN_PRIMARY.'" data-modal-open="#impor-modal">'.icon('upload', 'h-4 w-4').' Impor Excel</button>' : '';
?>

<?= page_header('Penugasan BA', 'BA yang bertugas di tiap toko. Toko aktif bila punya minimal satu BA aktif dan tidak ditutup pabrik — hanya toko aktif yang muncul di pilihan toko BA, LogBook, stok & surat.', $actions) ?>

<?php if ($closed): ?>
	<p class="mb-4 flex gap-2 rounded-lg border border-brand-peach-300 bg-brand-peach-50 p-3 text-sm text-brand-peach-800" data-ba-closed>
		<?= icon('warning', 'h-5 w-5 shrink-0') ?>
		<span><b class="font-semibold"><?= count($closed) ?> toko ditutup pabrik masih punya BA:</b> <?= html_escape(implode(', ', array_column($closed, 'nama_toko'))) ?>. Pindahkan BA-nya ke toko lain.</span>
	</p>
<?php endif; ?>

<div class="mb-6 grid grid-cols-3 gap-4" data-ba-stats>
	<div class="<?= UI_CARD ?> p-4"><p class="text-sm text-ink-600">Toko</p><p class="mt-1 text-2xl font-semibold tabular text-ink-900" data-stat="total"><?= count($stores) ?></p></div>
	<div class="<?= UI_CARD ?> p-4"><p class="text-sm text-ink-600">Aktif (ada BA)</p><p class="mt-1 text-2xl font-semibold tabular text-ink-900" data-stat="aktif"><?= $active ?></p></div>
	<div class="<?= UI_CARD ?> p-4"><p class="text-sm text-ink-600">Nonaktif</p><p class="mt-1 text-2xl font-semibold tabular text-ink-900" data-stat="nonaktif"><?= count($stores) - $active ?></p></div>
</div>

<section class="<?= UI_CARD ?>">
	<div class="grid grid-cols-1 gap-2 border-b border-line-200 p-4 sm:grid-cols-2 xl:flex xl:items-center">
		<div class="relative sm:col-span-2 xl:flex-1">
			<span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-ink-500"><?= icon('search', 'h-4 w-4') ?></span>
			<input type="search" placeholder="Cari toko atau BA…" class="<?= UI_FILTER ?> pl-9" data-table-search="#ba-table" aria-label="Cari toko atau BA">
		</div>
		<select class="<?= UI_FILTER ?> xl:w-44" data-table-filter="#ba-table" data-filter-key="kota" aria-label="Semua kota">
			<option value="">Semua kota</option>
			<?php foreach ($cities as $c): ?><option><?= html_escape($c) ?></option><?php endforeach; ?>
		</select>
		<select class="<?= UI_FILTER ?> xl:w-48" data-table-filter="#ba-table" data-filter-key="status" aria-label="Semua status">
			<option value="">Semua status</option>
			<?php foreach (array('Aktif', 'Belum ada BA', 'Ditutup pabrik') as $o): ?><option><?= $o ?></option><?php endforeach; ?>
		</select>
	</div>

	<div class="<?= UI_TABLE_WRAP ?>">
		<table data-cards class="min-w-full divide-y divide-line-100 text-sm" id="ba-table">
			<thead class="bg-paper">
				<tr>
					<th scope="col" data-card="title" class="<?= UI_TH ?>">Toko</th>
					<th scope="col" class="<?= UI_TH ?>">Kota</th>
					<th scope="col" class="<?= UI_TH ?>">BA bertugas</th>
					<th scope="col" class="<?= UI_TH ?>">Status</th>
					<th scope="col" data-card="actions" class="<?= UI_TH ?>"><span class="sr-only">Aksi</span></th>
				</tr>
			</thead>
			<tbody class="divide-y divide-line-100">
				<?php foreach ($stores as $s): $why = $reason($s); $ids = $s['ba_ids'] ? array_map('intval', explode(',', $s['ba_ids'])) : array(); ?>
					<tr class="hover:bg-paper" data-row data-ba-row="<?= (int) $s['id'] ?>" data-f-kota="<?= html_escape($s['nama_kota']) ?>" data-f-status="<?= $why ?>">
						<td class="<?= UI_TD ?> min-w-[14rem]">
							<p class="font-medium text-ink-900"><?= html_escape($s['nama_toko']) ?></p>
							<p class="mt-0.5 text-xs text-ink-600"><?= html_escape($s['kode_pabrik'] ?: $s['kode']) ?><?= $s['kode_pabrik'] ? '' : ' · manual' ?></p>
						</td>
						<td class="<?= UI_TD ?> whitespace-nowrap text-ink-700"><?= html_escape($s['nama_kota']) ?></td>
						<td class="<?= UI_TD ?>"><?= $s['ba'] ? html_escape($s['ba']) : '<span class="text-ink-500">—</span>' ?></td>
						<td class="<?= UI_TD ?> whitespace-nowrap">
							<?= status_badge($why === 'Aktif' ? 'Aktif' : 'Nonaktif') ?>
							<?php if ($why !== 'Aktif'): ?><span class="mt-1 block text-xs text-ink-600"><?= $why ?></span><?php endif; ?>
						</td>
						<td class="<?= UI_TD ?> whitespace-nowrap text-right">
							<button type="button" class="<?= UI_BTN ?>" data-modal-open="#ba-modal" data-title="BA di <?= html_escape($s['nama_toko']) ?>"
								data-fill="<?= json_attr(array('store_id' => (int) $s['id'], 'ba_ids[]' => $ids)) ?>" aria-label="Atur BA di <?= html_escape($s['nama_toko']) ?>">
								<?= icon('users', 'h-4 w-4') ?> Atur BA
							</button>
						</td>
					</tr>
				<?php endforeach; ?>
				<tr class="hidden" data-empty-row><td colspan="5"><?= empty_state('Tidak ada toko', 'Tidak ada toko yang cocok dengan pencarian.', 'store') ?></td></tr>
			</tbody>
		</table>
	</div>
	<p class="border-t border-line-200 px-5 py-3 text-sm text-ink-600"><span class="font-medium tabular text-ink-700" data-table-count="#ba-table"><?= count($stores) ?></span> toko</p>
</section>

<!-- Modal atur BA satu toko -->
<div id="ba-modal" class="fixed inset-0 z-50 hidden items-end justify-center bg-ink-900/40 p-4 sm:items-center" data-modal role="dialog" aria-modal="true" aria-labelledby="ba-modal-title">
	<form class="flex max-h-[90vh] w-full max-w-lg flex-col rounded-lg bg-white shadow-xl" action="<?= site_url('penugasan-ba/simpan') ?>" data-ajax-form>
		<input type="hidden" name="store_id">
		<div class="flex items-center justify-between border-b border-line-200 px-5 py-4">
			<h3 id="ba-modal-title" class="text-base font-semibold text-ink-900" data-modal-title>Atur BA</h3>
			<button type="button" class="<?= UI_ICON_BTN ?>" data-modal-close aria-label="Tutup"><?= icon('x', 'h-5 w-5') ?></button>
		</div>
		<fieldset class="scrollbar-thin overflow-y-auto px-5 py-4">
			<legend class="sr-only">BA yang bertugas di toko ini</legend>
			<?php if ( ! $bas): ?>
				<?= empty_state('Belum ada BA aktif', 'Tambahkan akun BA lebih dulu di Pengguna / Data Master BA.', 'users') ?>
			<?php else: ?>
				<input type="search" class="<?= UI_INPUT ?> mb-2" placeholder="Cari BA…" aria-label="Cari BA" data-ba-search>
				<div class="grid gap-1" data-error-for="ba_ids">
					<?php foreach ($bas as $b): ?>
						<label class="flex min-h-11 items-center gap-3 rounded px-2 text-sm hover:bg-paper mouse:lg:min-h-9" data-ba-option="<?= html_escape(mb_strtolower($b['nama_lengkap'].' '.$b['kota'], 'UTF-8')) ?>">
							<input type="checkbox" name="ba_ids[]" value="<?= (int) $b['id'] ?>" class="h-4 w-4 rounded border-line-500 text-accent focus:ring-accent">
							<span class="min-w-0"><span class="block font-medium text-ink-900"><?= html_escape($b['nama_lengkap']) ?></span>
								<span class="block text-xs text-ink-600"><?= html_escape($b['kota'] ?: 'Belum ada kota tugas') ?></span></span>
						</label>
					<?php endforeach; ?>
				</div>
				<p class="mt-3 flex gap-2 rounded-lg bg-paper p-3 text-xs text-ink-600"><?= icon('info', 'h-4 w-4 shrink-0 text-ink-500') ?>
					Kosongkan semua centang bila toko tidak lagi punya BA (toko menjadi nonaktif). Kota toko otomatis ditambahkan ke kota tugas BA yang belum memegangnya.</p>
			<?php endif; ?>
		</fieldset>
		<div class="flex justify-end gap-2 border-t border-line-200 px-5 py-4">
			<button type="button" class="<?= UI_BTN ?>" data-modal-close>Batal</button>
			<button type="submit" class="<?= UI_BTN_PRIMARY ?>" data-modal-submit>Simpan</button>
		</div>
	</form>
</div>

<?php if ($can_import): ?>
<!-- Modal impor Excel -->
<div id="impor-modal" class="fixed inset-0 z-50 hidden items-end justify-center bg-ink-900/40 p-4 sm:items-center" data-modal role="dialog" aria-modal="true" aria-labelledby="impor-title">
	<form class="flex max-h-[90vh] w-full max-w-lg flex-col rounded-lg bg-white shadow-xl" action="<?= site_url('penugasan-ba/impor') ?>" data-ajax-form enctype="multipart/form-data">
		<div class="flex items-center justify-between border-b border-line-200 px-5 py-4">
			<h3 id="impor-title" class="text-base font-semibold text-ink-900">Impor penugasan BA</h3>
			<button type="button" class="<?= UI_ICON_BTN ?>" data-modal-close aria-label="Tutup"><?= icon('x', 'h-5 w-5') ?></button>
		</div>
		<div class="scrollbar-thin space-y-3 overflow-y-auto px-5 py-4 text-sm text-ink-700">
			<ol class="list-decimal space-y-1 pl-5">
				<li><a href="<?= site_url('penugasan-ba/templat') ?>" class="font-medium text-accent-strong underline">Unduh templat</a> — berisi semua toko & BA yang sedang bertugas.</li>
				<li>Isi <b class="font-medium text-ink-900">Email BA 1–3</b> per toko (email akun BA). Kosongkan bila toko tidak punya BA.</li>
				<li>Toko yang belum punya kode pabrik dicocokkan lewat <b class="font-medium text-ink-900">Nama Toko + Kota</b> persis seperti di Data Master Toko.</li>
			</ol>
			<p class="text-xs text-ink-600">Setiap toko di berkas: BA-nya diganti persis sesuai berkas. Toko yang tidak ada di berkas tidak diubah.</p>
			<div>
				<label for="impor-berkas" class="<?= UI_LABEL ?>">Berkas Excel (.xlsx) <span class="text-red-600">*</span></label>
				<input id="impor-berkas" type="file" name="berkas" accept=".xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" required class="<?= UI_INPUT ?>">
			</div>
		</div>
		<div class="flex justify-end gap-2 border-t border-line-200 px-5 py-4">
			<button type="button" class="<?= UI_BTN ?>" data-modal-close>Batal</button>
			<button type="submit" class="<?= UI_BTN_PRIMARY ?>"><?= icon('upload', 'h-4 w-4') ?> Impor</button>
		</div>
	</form>
</div>
<?php endif; ?>

<?= page_script('penugasan-ba') ?>
