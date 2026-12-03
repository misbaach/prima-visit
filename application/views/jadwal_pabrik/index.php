<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Jadwal & Kehadiran (Jadwal_pabrik::index). Variabel: $rows (Ufi_jadwal_model::search), $counts (total + per status),
 * $f (dari, sampai, status), $sync (sinkron jadwal terakhir | NULL), $ada_jadwal, $log_tab, $is_ba, $total, $page_no, $pages, $per_page
 */
$hm    = function ($t) { return $t ? substr($t, 0, 5) : NULL; };                // TIME 'H:i:s' → 'H:i'
$clock = function ($dt) { return $dt ? substr($dt, 11, 5) : '—'; };           // DATETIME → 'H:i'
$link  = function ($status) use ($f) {
	return site_url('jadwal-pabrik').'?'.http_build_query(array_filter(array('dari' => $f['dari'], 'sampai' => $f['sampai'], 'status' => $status)));
};
$coded = function ($name, $code) {
	return $name !== NULL ? html_escape($name)
		: '<span class="text-ink-600">Kode '.html_escape($code).'</span> <span class="text-xs text-brand-peach-800">(belum tertaut)</span>';
};
$chips = array('' => 'Semua') + Ufi_jadwal_model::STATUS;
$today = date('Y-m-d');
?>

<?= page_header('Jadwal & Kehadiran', $is_ba ? 'Jadwal kunjungan Anda dari sistem pabrik beserta kehadirannya.'
	: 'Jadwal kunjungan dari sistem pabrik, dicocokkan dengan absensinya. Disinkron otomatis setiap jam.') ?>
<?php $this->load->view('jadwal_pabrik/_tabs', array('log_tab' => $log_tab, 'current' => 'jadwal')); ?>

<?php if ($log_tab): ?>
<p class="mb-4 text-sm text-ink-600" data-jadwal-sync>
	<?php if ($sync): ?>Sinkron jadwal terakhir: <b class="font-medium text-ink-900"><?= waktu_lalu($sync['selesai']) ?></b>
		(<?= $sync['status'] === 'berhasil' ? 'berhasil' : '<span class="font-medium text-red-700">gagal</span>' ?>) · <?= html_escape($sync['ringkasan']) ?>
	<?php else: ?>Jadwal belum pernah disinkron — jalankan dari Pengaturan → Sinkron data pabrik.<?php endif; ?>
</p>
<?php endif; ?>

<?php if ( ! $ada_jadwal): ?>
<section class="<?= UI_CARD ?>" data-jadwal-kosong>
	<?= empty_state('Jadwal dari pabrik belum tersedia', 'Begitu jadwal kunjungan diisi di sistem pabrik, jadwal & kehadirannya muncul di sini otomatis.', 'calendar') ?>
</section>
<?php else: ?>
<section class="<?= UI_CARD ?>">
	<form method="get" action="<?= site_url('jadwal-pabrik') ?>" class="grid grid-cols-2 gap-2 border-b border-line-200 p-4 md:grid-cols-[1fr_1fr_auto]">
		<input type="date" name="dari" value="<?= $f['dari'] ?>" class="<?= UI_FILTER ?>" aria-label="Dari tanggal">
		<input type="date" name="sampai" value="<?= $f['sampai'] ?>" class="<?= UI_FILTER ?>" aria-label="Sampai tanggal">
		<?php if ($f['status'] !== ''): ?><input type="hidden" name="status" value="<?= $f['status'] ?>"><?php endif; ?>
		<div class="col-span-2 flex gap-2 md:col-span-1">
			<a href="<?= site_url('jadwal-pabrik') ?>" class="<?= UI_BTN ?> flex-1">Reset</a>
			<button type="submit" class="<?= UI_BTN_PRIMARY ?> flex-1"><?= icon('filter', 'h-4 w-4') ?> Terapkan</button>
		</div>
	</form>

	<nav class="grid grid-cols-3 gap-px border-b border-line-200 bg-line-200 sm:grid-cols-6" aria-label="Saring status kehadiran" data-jadwal-counts>
		<?php foreach ($chips as $key => $label): $on = $f['status'] === $key; $n = $counts[$key === '' ? 'total' : $key]; ?>
			<a href="<?= $link($key) ?>" data-count="<?= $key === '' ? 'total' : $key ?>" <?= $on ? 'aria-current="true"' : '' ?>
				class="block min-h-11 px-3 py-2.5 transition-colors <?= $on ? 'bg-brand-pink-100' : 'bg-white hover:bg-paper' ?>">
				<span class="block text-xs <?= $on ? 'font-semibold text-ink-900' : 'text-ink-600' ?>"><?= $label ?></span>
				<span class="block text-lg font-semibold tabular text-ink-900"><?= number_format($n, 0, ',', '.') ?></span>
			</a>
		<?php endforeach; ?>
	</nav>

	<?php if ( ! $rows): ?>
		<?= empty_state('Tidak ada jadwal', 'Tidak ada jadwal atau kehadiran pada filter ini.', 'calendar') ?>
	<?php else: ?>
	<div class="<?= UI_TABLE_WRAP ?>">
		<table data-cards class="min-w-full text-sm">
			<thead class="bg-paper">
				<tr class="border-b border-line-200">
					<th scope="col" data-card="title" class="<?= UI_TH ?>">Tanggal</th>
					<?php if ( ! $is_ba): ?><th scope="col" class="<?= UI_TH ?>">Karyawan</th><?php endif; ?>
					<th scope="col" class="<?= UI_TH ?>">Toko</th>
					<th scope="col" class="<?= UI_TH ?>">Jadwal</th>
					<th scope="col" class="<?= UI_TH ?>">Masuk</th>
					<th scope="col" class="<?= UI_TH ?>">Pulang</th>
					<th scope="col" class="<?= UI_TH ?>">Status</th>
				</tr>
			</thead>
			<tbody class="divide-y divide-line-100">
				<?php foreach ($rows as $a): $jam = $hm($a['jam_mulai']); ?>
					<tr data-jadwal-row data-status="<?= $a['status'] ?>" class="<?= $a['tanggal'] === $today ? 'bg-brand-mint-50' : '' ?>">
						<td class="<?= UI_TD ?> whitespace-nowrap tabular text-ink-700">
							<?= tanggal_indo($a['tanggal'], 'day').', '.tanggal_indo($a['tanggal'], 'short') ?>
							<?php if ($a['tanggal'] === $today): ?><span class="ml-1 text-xs font-semibold text-brand-mint-800">Hari ini</span><?php endif; ?>
						</td>
						<?php if ( ! $is_ba): ?><td class="<?= UI_TD ?>"><?= $coded($a['nama_lengkap'], $a['kode_karyawan']) ?></td><?php endif; ?>
						<td class="<?= UI_TD ?>"><?= $coded($a['nama_toko'], $a['kode_toko']) ?></td>
						<td class="<?= UI_TD ?> whitespace-nowrap tabular"><?= $jam ? $jam.($hm($a['jam_selesai']) ? '–'.$hm($a['jam_selesai']) : '') : '—' ?></td>
						<td class="<?= UI_TD ?> whitespace-nowrap tabular"><?= $clock($a['jam_masuk']) ?></td>
						<td class="<?= UI_TD ?> whitespace-nowrap tabular"><?= $clock($a['jam_pulang']) ?></td>
						<td class="<?= UI_TD ?>">
							<?= status_badge(Ufi_jadwal_model::STATUS[$a['status']]) ?>
							<?php if ($a['validasi'] === 'invalid'): ?><span class="mt-1 block text-xs text-red-700">Absen tidak valid</span><?php endif; ?>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	</div>
	<?php $this->load->view('partials/pagination', array('page_no' => $page_no, 'pages' => $pages, 'total' => $total, 'per_page' => $per_page, 'base' => 'jadwal-pabrik')); ?>
	<?php endif; ?>
</section>
<?php endif; ?>
