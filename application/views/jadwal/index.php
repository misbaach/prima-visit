<?php defined('BASEPATH') OR exit('No direct script access allowed');
/** Variabel: $days, $offset, $grid, $holidays, $hol_dates, $upcoming_holidays, $wilayah, $bas, $stores, $cities, $kota, $can_manage, $can_holiday, $open_rotasi */
$actions = '';
if ($can_holiday)
{
	$actions .= '<button type="button" class="'.UI_BTN.'" data-modal-open="#holiday-modal">'.icon('calendar', 'h-4 w-4').' Hari Libur</button>';
}
if ($can_manage)
{
	$actions .= '<button type="button" class="'.UI_BTN.'" data-modal-open="#rotasi-modal">'.icon('refresh', 'h-4 w-4').' Rotasi Otomatis</button>';
	$actions .= '<button type="button" class="'.UI_BTN_PRIMARY.'" data-modal-open="#schedule-modal" data-title="Buat Jadwal Manual" data-submit-label="Simpan Jadwal">'.icon('plus', 'h-4 w-4').' Jadwal Manual</button>';
}
$week_link = function ($o) use ($kota) { return site_url('jadwal').'?'.http_build_query(array('minggu' => $o, 'kota' => $kota ?: NULL)); };
$store_opts = array();
foreach ($stores as $s) { $store_opts[] = array('id' => $s['id'], 'nama' => $s['nama_toko'], 'kota_id' => $s['kota_id']); }
?>
<?php
// Isi satu sel jadwal (libur / jadwal yang bisa diubah / tombol + Jadwal) — dipakai tabel minggu & agenda HP
$render_cell = function ($row, $d) use ($today, $can_manage) {
	$c    = $row['cells'][$d];
	$hol  = isset($row['libur'][$d]);
	$past = $d < $today || ($c && $c['started']);
	ob_start(); ?>
			<?php if ($hol): ?>
				<span class="inline-block w-full rounded-md border border-dashed border-line-300 px-2 py-2 text-xs text-ink-500" title="<?= html_escape($row['libur'][$d]) ?>">Libur</span>
			<?php elseif ($c): ?>
				<button type="button"
					class="group relative w-full rounded-md border px-2 py-1.5 text-left text-xs transition <?= $past ? 'cursor-default border-line-200 bg-paper text-ink-600' : 'border-line-200 bg-white text-ink-700 hover:border-brand-pink-300 hover:bg-brand-pink-50' ?> <?= $can_manage && ! $past ? '' : 'cursor-default' ?>"
					title="<?= html_escape($c['toko'].' · '.$c['info']) ?><?= $c['started'] ? ' · Sudah check-in, tidak bisa diubah' : '' ?>"
					<?php if ($can_manage && ! $past): ?>data-modal-open="#schedule-modal" data-title="Ubah Jadwal" data-submit-label="Simpan Perubahan" data-fill="<?= json_attr(array('id' => $c['id'], 'ba_id' => $row['ba']['id'], 'store_id' => $c['store_id'], 'tanggal' => $d, '_info' => $c['toko'].' · '.$c['info'])) ?>" aria-label="Ubah jadwal <?= html_escape($row['ba']['nama_lengkap'].' '.tanggal_indo($d, 'short')) ?>"<?php endif; ?>>
					<?php if ($can_manage && ! $past): ?><span class="absolute right-1 top-1 hidden text-accent group-hover:block"><?= icon('pencil', 'h-3 w-3') ?></span><?php endif; ?>
					<?php if ($c['started']): ?><span class="absolute right-1 top-1 text-brand-mint-700" title="Sudah check-in"><?= icon('check', 'h-3 w-3') ?></span><?php endif; ?>
					<span class="block truncate font-medium"><?= html_escape($c['kode']) ?></span>
					<span class="flex items-center gap-1 text-xs text-ink-500"><?= icon($c['jenis'] === 'Manual' ? 'pencil' : 'refresh', 'h-3 w-3') ?><?= $c['jenis'] === 'Manual' ? 'Manual' : 'Rotasi' ?></span>
				</button>
			<?php elseif ($can_manage && ! $past): ?>
				<button type="button" class="w-full rounded-md border border-dashed border-line-200 px-2 py-2 text-xs text-ink-500 hover:border-brand-pink-300 hover:text-accent-strong"
					data-modal-open="#schedule-modal" data-title="Buat Jadwal Manual" data-submit-label="Simpan Jadwal" data-fill="<?= json_attr(array('ba_id' => $row['ba']['id'], 'tanggal' => $d)) ?>">+ Jadwal</button>
			<?php else: ?>
				<span class="text-xs text-ink-500">—</span>
			<?php endif; ?>
	<?php return ob_get_clean();
};
?>

<?= page_header('Jadwal Tim'.($wilayah && $wilayah['nama'] ? ' — '.html_escape($wilayah['nama']) : ''), 'Satu BA hanya mendapat satu toko per hari, dan toko harus berada di kota yang sama dengan BA.', $actions) ?>

<section class="<?= UI_CARD ?>">
	<!-- Navigasi minggu & filter -->
	<div class="flex flex-wrap items-center justify-between gap-3 border-b border-line-200 px-5 py-4">
		<div class="flex items-center gap-2">
			<a href="<?= $week_link($offset - 1) ?>" class="<?= UI_ICON_BTN ?> border border-line-200" aria-label="Minggu sebelumnya"><?= icon('chevron-left', 'h-4 w-4') ?></a>
			<a href="<?= $week_link($offset + 1) ?>" class="<?= UI_ICON_BTN ?> border border-line-200" aria-label="Minggu berikutnya"><?= icon('chevron-right', 'h-4 w-4') ?></a>
			<h2 class="ml-1 text-base font-semibold text-ink-900"><?= tanggal_indo($days[0], 'short') ?> – <?= tanggal_indo($days[6], 'short') ?> <?= date('Y', strtotime($days[6])) ?></h2>
			<?php if ($offset !== 0): ?><a href="<?= $week_link(0) ?>" class="ml-1 text-sm font-medium text-accent-strong hover:text-brand-pink-800">Minggu ini</a><?php endif; ?>
		</div>
		<?php if ( ! $wilayah): ?>
		<form method="get" class="flex items-center gap-2">
			<input type="hidden" name="minggu" value="<?= $offset ?>">
			<select name="kota" class="<?= UI_FILTER ?> !w-auto py-1.5" data-autosubmit aria-label="Filter kota">
				<option value="">Semua kota</option>
				<?php foreach ($cities as $c): ?><option value="<?= $c['id'] ?>" <?= $kota === $c['id'] ? 'selected' : '' ?>><?= html_escape($c['nama_kota']) ?></option><?php endforeach; ?>
			</select>
		</form>
		<?php endif; ?>
	</div>

	<!-- HP & tablet: agenda per hari (pilih hari, lalu daftar BA → toko). Desktop: tabel minggu. -->
	<div class="xl:hidden" data-agenda>
		<div class="grid grid-cols-7 gap-1 border-b border-line-200 p-2" role="tablist" aria-label="Pilih hari">
			<?php $sel = in_array($today, $days, TRUE) ? $today : $days[0];
			foreach ($days as $d): $on = $d === $sel; $hol = isset($holidays[$d]); ?>
				<button type="button" role="tab" id="agenda-tab-<?= $d ?>" aria-controls="agenda-<?= $d ?>" aria-selected="<?= $on ? 'true' : 'false' ?>" data-agenda-day="<?= $d ?>"
					class="flex min-h-14 flex-col items-center justify-center rounded-md text-xs transition-colors aria-selected:bg-accent aria-selected:font-semibold aria-selected:text-white <?= $d === $today ? 'text-accent-strong' : 'text-ink-600' ?> hover:bg-paper aria-selected:hover:bg-accent">
					<span><?= tanggal_indo($d, 'day') ?></span>
					<span class="text-base font-semibold tabular"><?= date('j', strtotime($d)) ?></span>
					<?php if ($hol): ?><span class="sr-only">libur</span><span class="h-1 w-1 rounded-full bg-current" aria-hidden="true"></span><?php endif; ?>
				</button>
			<?php endforeach; ?>
		</div>
		<?php foreach ($days as $d): $hol = isset($holidays[$d]) ? $holidays[$d] : NULL; ?>
			<div id="agenda-<?= $d ?>" role="tabpanel" aria-labelledby="agenda-tab-<?= $d ?>" class="<?= $d === $sel ? '' : 'hidden' ?>" data-agenda-panel="<?= $d ?>">
				<p class="border-b border-line-100 px-4 py-2.5 text-sm font-medium text-ink-900"><?= tanggal_indo($d) ?><?= $d === $today ? ' · <span class="text-accent-strong">Hari ini</span>' : '' ?><?= $hol ? ' · <span class="text-ink-600">Libur: '.html_escape($hol['keterangan']).'</span>' : '' ?></p>
				<ul class="divide-y divide-line-100">
					<?php foreach ($grid as $row): ?>
						<li class="grid grid-cols-[minmax(0,1fr)_minmax(0,1.1fr)] items-center gap-3 px-4 py-2.5 md:grid-cols-[minmax(0,1fr)_16rem]">
							<div class="flex min-w-0 items-center gap-2.5">
								<?= avatar($row['ba']['nama_lengkap']) ?>
								<div class="min-w-0 leading-tight">
									<p class="truncate font-medium text-ink-900"><?= html_escape($row['ba']['nama_lengkap']) ?></p>
									<p class="text-xs text-ink-600"><?= html_escape($row['kota']) ?></p>
								</div>
							</div>
							<div class="[&_button]:min-h-11 [&_span.inline-block]:py-2.5"><?= $render_cell($row, $d) ?></div>
						</li>
					<?php endforeach; ?>
				</ul>
			</div>
		<?php endforeach; ?>
	</div>

	<div class="hidden overflow-x-auto scrollbar-thin xl:block">
		<table data-matrix class="min-w-full text-sm">
			<thead>
				<tr class="border-b border-line-200 bg-paper">
					<th scope="col" class="sticky left-0 z-10 bg-paper px-5 py-3 text-left text-xs font-medium uppercase tracking-wide text-ink-600">Beauty Advisor</th>
					<?php foreach ($days as $d):
						$is_today = $d === $today;
						$hol = isset($holidays[$d]) ? $holidays[$d] : NULL; ?>
						<th scope="col" class="min-w-[7.5rem] px-2 py-3 text-center text-xs font-medium <?= $is_today ? 'text-accent-strong' : 'text-ink-600' ?>">
							<?= tanggal_indo($d, 'day') ?> <span class="<?= $is_today ? 'rounded-full bg-accent px-1.5 py-0.5 text-white' : '' ?>"><?= date('j', strtotime($d)) ?></span>
							<?php if ($hol): ?><span class="mt-0.5 block text-xs font-normal text-ink-500"><?= html_escape($hol['keterangan']) ?></span><?php endif; ?>
						</th>
					<?php endforeach; ?>
				</tr>
			</thead>
			<tbody class="divide-y divide-line-100">
				<?php foreach ($grid as $row): ?>
					<tr>
						<th scope="row" class="sticky left-0 z-10 bg-white px-5 py-3 text-left font-normal">
							<div class="flex items-center gap-2.5">
								<?= avatar($row['ba']['nama_lengkap']) ?>
								<div class="leading-tight">
									<p class="whitespace-nowrap font-medium text-ink-900"><?= html_escape($row['ba']['nama_lengkap']) ?></p>
									<p class="text-xs text-ink-600"><?= html_escape($row['kota']) ?></p>
								</div>
							</div>
						</th>
						<?php foreach ($row['cells'] as $d => $c):
							$hol = isset($row['libur'][$d]);
							$past = $d < $today || ($c && $c['started']); ?>
							<td class="px-1.5 py-2 text-center align-middle <?= $d === $today ? 'bg-brand-pink-50/50' : '' ?> <?= $hol ? 'bg-paper' : '' ?>">
								<?= $render_cell($row, $d) ?>
							</td>
						<?php endforeach; ?>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	</div>
	<div class="flex flex-wrap gap-x-5 gap-y-2 border-t border-line-200 px-5 py-3 text-xs text-ink-600">
		<span class="inline-flex items-center gap-1.5"><?= icon('pencil', 'h-3.5 w-3.5') ?> Jadwal manual</span>
		<span class="inline-flex items-center gap-1.5"><?= icon('refresh', 'h-3.5 w-3.5') ?> Rotasi otomatis</span>
		<span class="inline-flex items-center gap-1.5"><span class="h-3 w-5 rounded border border-dashed border-line-300"></span> Hari libur (tidak dijadwalkan)</span>
		<?php if ($can_manage): ?><span>Klik sel untuk membuat atau mengubah jadwal.</span><?php endif; ?>
	</div>
</section>

<?php if ($can_manage): ?>
<!-- Modal jadwal manual -->
<div id="schedule-modal" class="fixed inset-0 z-50 hidden items-end justify-center bg-ink-900/40 p-4 sm:items-center" data-modal role="dialog" aria-modal="true" aria-labelledby="schedule-title">
	<form class="w-full max-w-md rounded-lg bg-white shadow-xl" action="<?= site_url('jadwal/simpan') ?>" data-ajax-form data-schedule-form>
		<input type="hidden" name="id">
		<div class="flex items-center justify-between border-b border-line-200 px-5 py-4">
			<h3 id="schedule-title" class="text-base font-semibold text-ink-900" data-modal-title>Buat Jadwal Manual</h3>
			<button type="button" class="<?= UI_ICON_BTN ?>" data-modal-close aria-label="Tutup"><?= icon('x', 'h-5 w-5') ?></button>
		</div>
		<div class="space-y-4 px-5 py-4">
			<div class="hidden rounded-lg bg-paper px-3 py-2.5 text-xs text-ink-600" data-schedule-info>
				<p class="font-medium text-ink-700" data-schedule-info-text></p>
				<p class="mt-0.5 text-ink-600">Ganti BA, toko, atau tanggal untuk memindahkan jadwal ini.</p>
			</div>
			<div>
				<label class="<?= UI_LABEL ?>" for="sc-ba">Beauty Advisor <span class="text-red-600">*</span></label>
				<select id="sc-ba" name="ba_id" required class="<?= UI_INPUT ?>" data-ba-select>
					<option value="">Pilih BA</option>
					<?php foreach ($bas as $b): ?><option value="<?= $b['id'] ?>" data-kota="<?= $b['kota_id'] ?>"><?= html_escape($b['nama_lengkap']) ?> — <?= html_escape($b['kota'] ?: '-') ?></option><?php endforeach; ?>
				</select>
			</div>
			<div>
				<label class="<?= UI_LABEL ?>" for="sc-store">Toko <span class="text-red-600">*</span></label>
				<select id="sc-store" name="store_id" required class="<?= UI_INPUT ?>" data-store-select>
					<option value="">Pilih BA terlebih dahulu</option>
				</select>
				<p class="mt-1 text-xs text-ink-600">Hanya toko di kota yang sama dengan BA.</p>
			</div>
			<div>
				<label class="<?= UI_LABEL ?>" for="sc-date">Tanggal <span class="text-red-600">*</span></label>
				<input id="sc-date" name="tanggal" type="date" required min="<?= $today ?>" class="<?= UI_INPUT ?>" data-date-input>
				<p class="mt-1 hidden text-xs text-brand-peach-800" data-holiday-warn>Tanggal ini ditandai sebagai hari libur.</p>
			</div>
		</div>
		<div class="flex items-center justify-between gap-2 border-t border-line-200 px-5 py-4">
			<button type="button" class="hidden text-sm font-medium text-red-600 hover:text-red-700" data-delete-schedule
				data-confirm="Jadwal ini akan dibatalkan dan BA tidak akan melihatnya lagi." data-confirm-title="Batalkan jadwal?" data-confirm-ok="Batalkan Jadwal">Batalkan jadwal</button>
			<div class="ml-auto flex gap-2">
				<button type="button" class="<?= UI_BTN ?>" data-modal-close>Batal</button>
				<button type="submit" class="<?= UI_BTN_PRIMARY ?>" data-modal-submit>Simpan Jadwal</button>
			</div>
		</div>
	</form>
</div>

<!-- Modal rotasi otomatis -->
<div id="rotasi-modal" class="fixed inset-0 z-50 hidden items-end justify-center bg-ink-900/40 p-4 sm:items-center" data-modal role="dialog" aria-modal="true" aria-labelledby="rotasi-title">
	<form class="flex max-h-[90vh] w-full max-w-lg flex-col rounded-lg bg-white shadow-xl" action="<?= site_url('jadwal/rotasi') ?>" data-ajax-form data-rotasi-form>
		<div class="flex items-center justify-between border-b border-line-200 px-5 py-4">
			<div>
				<h3 id="rotasi-title" class="text-base font-semibold text-ink-900">Rotasi Otomatis</h3>
				<p class="text-xs text-ink-600">BA digilir ke toko-toko di kotanya masing-masing.</p>
			</div>
			<button type="button" class="<?= UI_ICON_BTN ?>" data-modal-close aria-label="Tutup"><?= icon('x', 'h-5 w-5') ?></button>
		</div>
		<div class="scrollbar-thin space-y-4 overflow-y-auto px-5 py-4">
			<div class="grid grid-cols-2 gap-4">
				<div>
					<label class="<?= UI_LABEL ?>" for="rt-from">Dari <span class="text-red-600">*</span></label>
					<input id="rt-from" name="dari" type="date" required min="<?= $today ?>" value="<?= date('Y-m-d', strtotime('monday next week')) ?>" class="<?= UI_INPUT ?>">
				</div>
				<div>
					<label class="<?= UI_LABEL ?>" for="rt-to">Sampai <span class="text-red-600">*</span></label>
					<input id="rt-to" name="sampai" type="date" required min="<?= $today ?>" value="<?= date('Y-m-d', strtotime('sunday next week')) ?>" class="<?= UI_INPUT ?>">
				</div>
			</div>
			<div>
				<label class="<?= UI_LABEL ?>" for="rt-pola">Pola rotasi</label>
				<select id="rt-pola" name="pola" class="<?= UI_INPUT ?>">
					<option value="1">Ganti toko setiap hari</option>
					<option value="2">Ganti toko setiap 2 hari</option>
					<option value="7">Ganti toko setiap minggu</option>
				</select>
			</div>
			<fieldset>
				<div class="flex items-center justify-between">
					<legend class="<?= UI_LABEL ?>">Beauty Advisor</legend>
					<label class="flex items-center gap-1.5 text-xs text-ink-600"><input type="checkbox" class="h-3.5 w-3.5 rounded border-line-300 text-accent focus:ring-brand-pink-600" data-check-all checked> Pilih semua</label>
				</div>
				<div class="mt-2 grid grid-cols-1 gap-1.5 sm:grid-cols-2">
					<?php foreach ($bas as $b): ?>
						<label class="flex items-center gap-2 rounded-lg border border-line-200 px-3 py-2 text-sm hover:bg-paper">
							<input type="checkbox" name="ba[]" value="<?= $b['id'] ?>" checked class="h-4 w-4 rounded border-line-300 text-accent focus:ring-brand-pink-600" data-rot-ba>
							<span class="min-w-0 truncate"><?= html_escape($b['nama_lengkap']) ?> <span class="text-xs text-ink-500"><?= html_escape($b['kota_id'] && isset($cities[$b['kota_id']]) ? $cities[$b['kota_id']]['kode_kota'] : '-') ?></span></span>
						</label>
					<?php endforeach; ?>
				</div>
			</fieldset>
			<label class="flex items-start gap-2 text-sm text-ink-700">
				<input type="checkbox" name="lewati_libur" checked class="mt-0.5 h-4 w-4 rounded border-line-300 text-accent focus:ring-brand-pink-600">
				<span>Lewati hari libur<span class="block text-xs text-ink-600">Tanggal yang ditandai libur tidak akan dijadwalkan.</span></span>
			</label>
			<label class="flex items-start gap-2 text-sm text-ink-700">
				<input type="checkbox" name="timpa" class="mt-0.5 h-4 w-4 rounded border-line-300 text-accent focus:ring-brand-pink-600">
				<span>Timpa jadwal yang sudah ada<span class="block text-xs text-ink-600">Bila tidak dicentang, jadwal manual tetap dipertahankan.</span></span>
			</label>
			<div class="rounded-lg bg-paper p-3 text-sm text-ink-600" data-rotasi-preview></div>
		</div>
		<div class="flex justify-end gap-2 border-t border-line-200 px-5 py-4">
			<button type="button" class="<?= UI_BTN ?>" data-modal-close>Batal</button>
			<button type="submit" class="<?= UI_BTN_PRIMARY ?>"><?= icon('refresh', 'h-4 w-4') ?> Buat Rotasi</button>
		</div>
	</form>
</div>
<?php endif; ?>

<?php if ($can_holiday): ?>
<!-- Modal hari libur -->
<div id="holiday-modal" class="fixed inset-0 z-50 hidden items-end justify-center bg-ink-900/40 p-4 sm:items-center" data-modal role="dialog" aria-modal="true" aria-labelledby="holiday-title">
	<div class="w-full max-w-md rounded-lg bg-white shadow-xl">
		<div class="flex items-center justify-between border-b border-line-200 px-5 py-4">
			<div>
				<h3 id="holiday-title" class="text-base font-semibold text-ink-900">Hari Libur Tim</h3>
				<p class="text-xs text-ink-600"><?= $wilayah ? 'Libur nasional berlaku untuk semua kota. Libur yang Anda tambahkan hanya berlaku di '.($wilayah['provinsi'] ? 'kota yang Anda pilih' : 'wilayah '.html_escape($wilayah['nama'] ?: 'Anda')).'.' : 'Tanggal yang dilewati saat penjadwalan. Pilih kota untuk libur khusus satu wilayah.' ?></p>
			</div>
			<button type="button" class="<?= UI_ICON_BTN ?>" data-modal-close aria-label="Tutup"><?= icon('x', 'h-5 w-5') ?></button>
		</div>
		<form class="grid grid-cols-5 gap-2 border-b border-line-200 px-5 py-4" action="<?= site_url('jadwal/libur_tambah') ?>" data-ajax-form>
			<input type="date" name="tanggal" required min="<?= $today ?>" class="<?= UI_FILTER ?> col-span-2" aria-label="Tanggal libur">
			<input type="text" name="keterangan" required placeholder="Keterangan" class="<?= UI_FILTER ?> col-span-2" aria-label="Keterangan">
			<button type="submit" class="<?= UI_BTN_PRIMARY ?>" aria-label="Tambah hari libur"><?= icon('plus', 'h-4 w-4') ?></button>
			<?php if ( ! $wilayah || $wilayah['provinsi']): // Admin Wilayah: kota di provinsinya, tanpa pilihan nasional ?>
				<select name="kota_id" class="<?= UI_FILTER ?> col-span-5" aria-label="Berlaku untuk"<?= $wilayah ? ' required' : '' ?>>
					<option value=""><?= $wilayah ? 'Pilih kota…' : 'Libur nasional (semua kota)' ?></option>
					<?php foreach ($cities as $c): ?><option value="<?= $c['id'] ?>">Hanya <?= html_escape($c['nama_kota']) ?></option><?php endforeach; ?>
				</select>
			<?php endif; ?>
		</form>
		<ul class="scrollbar-thin max-h-72 divide-y divide-line-100 overflow-y-auto" data-holiday-list>
			<?php foreach ($upcoming_holidays as $h): ?>
				<li class="flex items-center justify-between gap-3 px-5 py-2.5 text-sm">
					<div>
						<p class="font-medium text-ink-900"><?= tanggal_indo($h['tanggal']) ?>
							<span class="ml-1 rounded-full px-1.5 py-0.5 text-xs font-medium <?= $h['kota_id'] ? 'bg-brand-pink-50 text-accent-strong' : 'bg-line-100 text-ink-600' ?>" data-holiday-scope><?= $h['kota_id'] ? html_escape($h['nama_kota']) : 'Nasional' ?></span></p>
						<p class="text-xs text-ink-600"><?= html_escape($h['keterangan']) ?></p>
					</div>
					<?php if ($h['can_delete']): ?>
						<button type="button" class="<?= UI_ICON_BTN ?> hover:text-red-600" aria-label="Hapus" data-confirm="Hapus <?= tanggal_indo($h['tanggal']) ?> dari daftar hari libur?" data-confirm-title="Hapus hari libur" data-confirm-ok="Hapus" data-confirm-url="jadwal/libur_hapus/<?= $h['id'] ?>"><?= icon('trash', 'h-4 w-4') ?></button>
					<?php else: ?>
						<span class="shrink-0 text-xs text-ink-500" title="Libur nasional dikelola Admin">Diatur Admin</span>
					<?php endif; ?>
				</li>
			<?php endforeach; ?>
		</ul>
	</div>
</div>
<?php endif; ?>

<?= page_data('jadwal-data', array('stores' => $store_opts, 'holidays' => (object) $hol_dates, 'kota' => $wilayah ? (int) $wilayah['kota_id'] : 0, 'openRotasi' => (bool) $open_rotasi)) ?>
<?= page_script('jadwal') ?>
