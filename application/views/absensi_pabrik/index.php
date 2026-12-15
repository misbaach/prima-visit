<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Absensi Pabrik (Absensi_pabrik::index). Variabel: $rows (Ufi_absensi_model::search), $counts (total, valid, invalid, belum),
 * $f (dari, sampai, validasi, tautan), $sync (sinkron absensi terakhir | NULL), $log_tab, $total, $page_no, $pages, $per_page
 */
$time = function ($dt) { return $dt ? substr($dt, 11, 5) : '—'; };
$dur  = function ($a) {
	if ( ! $a['jam_masuk'] || ! $a['jam_pulang']) return '—';
	$m = (int) round((strtotime($a['jam_pulang']) - strtotime($a['jam_masuk'])) / 60);
	return $m >= 60 ? intdiv($m, 60).' j '.($m % 60).' m' : $m.' m';
};
$chips = array('total' => 'Total catatan', 'valid' => 'Valid', 'invalid' => 'Invalid', 'belum' => 'Belum tertaut');
?>

<?= page_header('Absensi Pabrik', 'Absensi & kunjungan dari sistem pabrik, disinkron otomatis setiap jam.') ?>
<?php $this->load->view('jadwal_pabrik/_tabs', array('log_tab' => $log_tab, 'current' => 'absensi')); ?>

<p class="mb-4 text-sm text-ink-600" data-absensi-sync>
	<?php if ($sync): ?>Sinkron terakhir: <b class="font-medium text-ink-900"><?= waktu_lalu($sync['selesai']) ?></b>
		(<?= $sync['status'] === 'berhasil' ? 'berhasil' : '<span class="font-medium text-red-700">gagal</span>' ?>) · <?= html_escape($sync['ringkasan']) ?>
	<?php else: ?>Belum pernah disinkron — jalankan dari Pengaturan → Sinkron data pabrik.<?php endif; ?>
</p>

<section class="<?= UI_CARD ?>">
	<form method="get" action="<?= site_url('absensi-pabrik') ?>" data-filter-form class="grid grid-cols-2 gap-2 border-b border-line-200 p-4 md:grid-cols-3 xl:grid-cols-[repeat(4,minmax(0,1fr))_auto]">
		<input type="date" name="dari" value="<?= $f['dari'] ?>" data-filter-main class="<?= UI_FILTER ?>" aria-label="Dari tanggal">
		<input type="date" name="sampai" value="<?= $f['sampai'] ?>" data-filter-main class="<?= UI_FILTER ?>" aria-label="Sampai tanggal">
		<select name="validasi" class="<?= UI_FILTER ?>" aria-label="Validasi">
			<option value="">Semua validasi</option>
			<?php foreach (Ufi_absensi_model::VALIDASI as $v): ?><option value="<?= $v ?>" <?= $f['validasi'] === $v ? 'selected' : '' ?>><?= ucfirst($v) ?></option><?php endforeach; ?>
		</select>
		<select name="tautan" class="<?= UI_FILTER ?>" aria-label="Tautan ke akun & toko">
			<option value="">Semua tautan</option>
			<option value="tertaut" <?= $f['tautan'] === 'tertaut' ? 'selected' : '' ?>>Sudah tertaut</option>
			<option value="belum" <?= $f['tautan'] === 'belum' ? 'selected' : '' ?>>Belum tertaut</option>
		</select>
		<div class="col-span-2 flex flex-wrap gap-2 md:col-span-1 xl:flex-nowrap" data-filter-actions>
			<?= filter_toggle() ?>
			<a href="<?= site_url('absensi-pabrik') ?>" class="<?= UI_BTN ?> flex-1">Reset</a>
			<button type="submit" class="<?= UI_BTN_PRIMARY ?> flex-1"><?= icon('filter', 'h-4 w-4') ?> Terapkan</button>
		</div>
	</form>

	<dl class="grid grid-cols-2 gap-px border-b border-line-200 bg-line-200 sm:grid-cols-4" data-absensi-counts>
		<?php foreach ($chips as $key => $label): ?>
			<div class="bg-white px-4 py-3" data-count="<?= $key ?>"><dt class="text-xs text-ink-600"><?= $label ?></dt><dd class="text-lg font-semibold tabular text-ink-900"><?= number_format($counts[$key], 0, ',', '.') ?></dd></div>
		<?php endforeach; ?>
	</dl>
	<?php if ($counts['belum']): ?>
		<p class="border-b border-line-200 bg-brand-peach-50 px-4 py-2 text-xs text-brand-peach-800" data-absensi-unlinked>
			<?= number_format($counts['belum'], 0, ',', '.') ?> catatan belum tertaut: kode karyawan/toko dari pabrik belum cocok dengan akun & toko di Prima Field. Tertaut otomatis begitu kodenya diseragamkan vendor.
		</p>
	<?php endif; ?>

	<?php if ( ! $rows): ?>
		<?= empty_state('Belum ada absensi', 'Tidak ada catatan absensi pabrik pada filter ini.', 'clock') ?>
	<?php else: ?>
	<div class="<?= UI_TABLE_WRAP ?>">
		<table data-cards class="min-w-full text-sm">
			<thead class="bg-paper">
				<tr class="border-b border-line-200">
					<th scope="col" class="<?= UI_TH ?>">Tanggal</th>
					<th scope="col" data-card="title" class="<?= UI_TH ?>">Karyawan</th>
					<th scope="col" data-card="more" class="<?= UI_TH ?>">Toko</th>
					<th scope="col" class="<?= UI_TH ?>">Masuk</th>
					<th scope="col" class="<?= UI_TH ?>">Pulang</th>
					<th scope="col" data-card="more" class="<?= UI_TH ?>">Durasi</th>
					<th scope="col" class="<?= UI_TH ?>">Validasi</th>
				</tr>
			</thead>
			<tbody class="divide-y divide-line-100">
				<?php foreach ($rows as $a): ?>
					<tr data-absensi-row>
						<td class="<?= UI_TD ?> whitespace-nowrap tabular text-ink-700"><?= tanggal_indo($a['tanggal'], 'short').' '.substr($a['tanggal'], 0, 4) ?></td>
						<td class="<?= UI_TD ?>"><?= $a['nama_lengkap'] ? '<span class="font-medium text-ink-900">'.html_escape($a['nama_lengkap']).'</span>'
							: '<span class="text-ink-600">Kode '.html_escape($a['kode_karyawan']).'</span> <span class="text-xs text-brand-peach-800">(belum tertaut)</span>' ?></td>
						<td class="<?= UI_TD ?>"><?= $a['nama_toko'] ? html_escape($a['nama_toko'])
							: '<span class="text-ink-600">Kode '.html_escape($a['kode_toko']).'</span> <span class="text-xs text-brand-peach-800">(belum tertaut)</span>' ?></td>
						<td class="<?= UI_TD ?> whitespace-nowrap tabular"><?= $time($a['jam_masuk']) ?></td>
						<td class="<?= UI_TD ?> whitespace-nowrap tabular"><?= $time($a['jam_pulang']) ?></td>
						<td class="<?= UI_TD ?> whitespace-nowrap tabular text-ink-700"><?= $dur($a) ?></td>
						<td class="<?= UI_TD ?>"><?= $a['validasi'] ? status_badge($a['validasi'] === 'valid' ? 'Valid' : 'Invalid') : '—' ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	</div>
	<?php $this->load->view('partials/pagination', array('page_no' => $page_no, 'pages' => $pages, 'total' => $total, 'per_page' => $per_page, 'base' => 'absensi-pabrik')); ?>
	<?php endif; ?>
</section>
