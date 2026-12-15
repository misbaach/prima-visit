<?php defined('BASEPATH') OR exit('No direct script access allowed');
/** Variabel: $rows, $stats, $rekap, $today_tl, $tls, $stores, $f, $total, $page_no, $pages, $per_page, $can_export */
$q = $_GET;
unset($q['page']);
$actions = $can_export ? '<a href="'.site_url('kunjungan-tl/export').'?'.http_build_query($q).'" class="'.UI_BTN.'">'.icon('download', 'h-4 w-4').' Ekspor Excel</a>' : '';
$menit   = function ($m) { return $m ? floor($m / 60).'j '.($m % 60).'m' : '—'; };
$filter_link = function (array $extra) use ($f) { return site_url('kunjungan-tl/pantau').'?'.http_build_query(array_filter(array_merge($f, $extra))); };
?>

<?= page_header('Kunjungan Team Leader', 'Pantau kunjungan Team Leader ke toko-toko di wilayahnya beserta catatan hasil kunjungan.', $actions) ?>

<section class="<?= UI_CARD ?> mb-6" aria-labelledby="tl-hari-ini">
	<div class="border-b border-line-200 px-5 py-4">
		<h2 id="tl-hari-ini" class="text-base font-semibold text-ink-900">Hari ini</h2>
		<p class="text-sm text-ink-600"><?= tanggal_indo($today) ?> · posisi Team Leader aktif</p>
	</div>
	<?php if ( ! $today_tl): ?>
		<?= empty_state('Belum ada Team Leader aktif', 'Kota tanpa Team Leader dipantau langsung lewat LogBook dan Performa BA.', 'users') ?>
	<?php else: ?>
	<ul class="grid grid-cols-1 divide-y divide-line-100 sm:grid-cols-2 sm:divide-y-0 xl:grid-cols-3">
		<?php foreach ($today_tl as $t): ?>
			<li class="flex items-center gap-3 px-5 py-3">
				<?= avatar($t['tl'], 'h-9 w-9 text-xs') ?>
				<div class="min-w-0 flex-1 text-sm">
					<p class="truncate font-medium text-ink-900"><?= html_escape($t['tl']) ?> <span class="font-normal text-ink-500">· <?= html_escape($t['kota'] ?: 'tanpa kota') ?></span></p>
					<?php if ($t['di_toko']): ?>
						<p class="truncate text-brand-mint-800">Sedang di <?= html_escape($t['di_toko']) ?></p>
					<?php else: ?>
						<p class="text-ink-600"><?= $t['kunjungan'] ? $t['kunjungan'].' kunjungan selesai' : 'Belum ada kunjungan' ?></p>
					<?php endif; ?>
				</div>
				<?php if ($t['di_toko']): ?><?= status_badge(Tl_visit_model::RUNNING) ?><?php endif; ?>
			</li>
		<?php endforeach; ?>
	</ul>
	<?php endif; ?>
</section>

<div class="mb-6 grid grid-cols-2 gap-4 lg:grid-cols-4">
	<div class="<?= UI_CARD ?> p-4"><p class="text-sm text-ink-600">Kunjungan</p><p class="mt-1 text-2xl font-semibold text-ink-900"><?= $stats['total'] ?></p></div>
	<div class="<?= UI_CARD ?> p-4"><p class="text-sm text-ink-600">Toko dikunjungi</p><p class="mt-1 text-2xl font-semibold text-ink-900"><?= $stats['toko'] ?></p></div>
	<div class="<?= UI_CARD ?> p-4"><p class="text-sm text-ink-600">Rata-rata durasi</p><p class="mt-1 text-2xl font-semibold text-ink-900"><?= $menit($stats['avg']) ?></p></div>
	<div class="<?= UI_CARD ?> p-4"><p class="flex items-center gap-1.5 text-sm text-ink-600"><?= icon('refresh', 'h-4 w-4 text-brand-peach-600') ?> Lupa check-out</p><p class="mt-1 text-2xl font-semibold text-ink-900"><?= $stats['auto'] ?></p></div>
</div>

<section class="<?= UI_CARD ?>">
	<form method="get" action="<?= site_url('kunjungan-tl/pantau') ?>" data-filter-form class="grid grid-cols-2 gap-2 border-b border-line-200 p-4 md:grid-cols-3 xl:grid-cols-[repeat(5,minmax(0,1fr))_auto]">
		<input type="date" name="dari" value="<?= $f['dari'] ?>" data-filter-main class="<?= UI_FILTER ?>" aria-label="Dari tanggal">
		<input type="date" name="sampai" value="<?= $f['sampai'] ?>" data-filter-main class="<?= UI_FILTER ?>" aria-label="Sampai tanggal">
		<select name="tl" class="<?= UI_FILTER ?>" aria-label="Team Leader">
			<option value="">Semua TL</option>
			<?php foreach ($tls as $t): ?><option value="<?= $t['id'] ?>" <?= $f['tl'] === $t['id'] ? 'selected' : '' ?>><?= html_escape($t['nama_lengkap']).($t['aktif'] ? '' : ' (nonaktif)') ?></option><?php endforeach; ?>
		</select>
		<select name="toko" class="<?= UI_FILTER ?>" aria-label="Toko">
			<option value="">Semua toko</option>
			<?php foreach ($stores as $s): ?><option value="<?= $s['id'] ?>" <?= $f['toko'] === $s['id'] ? 'selected' : '' ?>><?= html_escape($s['nama_toko']) ?></option><?php endforeach; ?>
		</select>
		<select name="status" class="<?= UI_FILTER ?>" aria-label="Status">
			<option value="">Semua status</option>
			<?php foreach (Tl_visit_model::STATUSES as $s): ?><option <?= $f['status'] === $s ? 'selected' : '' ?>><?= $s ?></option><?php endforeach; ?>
		</select>
		<div class="col-span-2 flex flex-wrap gap-2 md:col-span-1 xl:flex-nowrap" data-filter-actions>
			<?= filter_toggle() ?>
			<a href="<?= site_url('kunjungan-tl/pantau') ?>" class="<?= UI_BTN ?> flex-1">Reset</a>
			<button type="submit" class="<?= UI_BTN_PRIMARY ?> flex-1"><?= icon('filter', 'h-4 w-4') ?> Terapkan</button>
		</div>
	</form>

	<?php if ($rekap): ?>
	<div class="border-b border-line-200">
		<h2 class="px-5 pt-4 text-base font-semibold text-ink-900">Rekap per Team Leader</h2>
		<p class="px-5 text-sm text-ink-600"><?= tanggal_indo($f['dari'], 'short') ?> – <?= tanggal_indo($f['sampai'], 'short') ?></p>
		<div class="<?= UI_TABLE_WRAP ?> mt-3" tabindex="0" role="region" aria-label="Rekap per Team Leader">
			<table data-cards class="min-w-full divide-y divide-line-100 text-sm">
				<thead class="bg-paper">
					<tr>
						<th scope="col" data-card="title" class="<?= UI_TH ?>">Team Leader</th>
						<th scope="col" class="<?= UI_TH ?> text-right">Kunjungan</th>
						<th scope="col" class="<?= UI_TH ?> text-right">Toko berbeda</th>
						<th scope="col" class="<?= UI_TH ?>">Rata-rata durasi</th>
						<th scope="col" class="<?= UI_TH ?> text-right">Lupa check-out</th>
						<th scope="col" class="<?= UI_TH ?>">Terakhir</th>
					</tr>
				</thead>
				<tbody class="divide-y divide-line-100">
					<?php foreach ($rekap as $r): ?>
						<tr class="hover:bg-paper">
							<td class="<?= UI_TD ?> whitespace-nowrap"><a href="<?= $filter_link(array('tl' => $r['tl_id'])) ?>" class="flex items-center gap-2 hover:text-accent-strong"><?= avatar($r['tl'], 'h-7 w-7 text-xs') ?><span><span class="block font-medium text-ink-900"><?= html_escape($r['tl']) ?></span><span class="block text-xs text-ink-500"><?= html_escape($r['kota']) ?></span></span></a></td>
							<td class="<?= UI_TD ?> text-right font-medium tabular text-ink-900"><?= $r['kunjungan'] ?></td>
							<td class="<?= UI_TD ?> text-right tabular text-ink-700"><?= $r['toko'] ?></td>
							<td class="<?= UI_TD ?> whitespace-nowrap tabular text-ink-600"><?= $menit($r['avg']) ?></td>
							<td class="<?= UI_TD ?> text-right tabular text-ink-600"><?= $r['auto'] ?></td>
							<td class="<?= UI_TD ?> whitespace-nowrap tabular text-ink-600"><?= tanggal_indo(substr($r['terakhir'], 0, 10), 'short') ?>, <?= substr($r['terakhir'], 11, 5) ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
	</div>
	<?php endif; ?>

	<h2 class="px-5 pt-4 text-base font-semibold text-ink-900">Detail kunjungan</h2>
	<?php if ( ! $rows): ?>
		<?= empty_state('Tidak ada kunjungan', 'Coba ubah rentang tanggal atau filter.', 'store') ?>
	<?php else: ?>
	<div class="<?= UI_TABLE_WRAP ?> mt-3" tabindex="0" role="region" aria-label="Detail kunjungan Team Leader">
		<table data-cards class="min-w-full divide-y divide-line-100 text-sm">
			<thead class="bg-paper">
				<tr>
					<th scope="col" data-card="title" class="<?= UI_TH ?>">Tanggal</th>
					<th scope="col" class="<?= UI_TH ?>">Team Leader</th>
					<th scope="col" class="<?= UI_TH ?>">Toko</th>
					<th scope="col" data-card="more" class="<?= UI_TH ?>">Waktu</th>
					<th scope="col" data-card="more" class="<?= UI_TH ?>">Durasi</th>
					<th scope="col" class="<?= UI_TH ?>">Hasil</th>
					<th scope="col" data-card="more" class="<?= UI_TH ?>">Catatan</th>
					<th scope="col" class="<?= UI_TH ?>">Status</th>
					<th scope="col" data-card="actions" class="<?= UI_TH ?>"><span class="sr-only">Aksi</span></th>
				</tr>
			</thead>
			<tbody class="divide-y divide-line-100">
				<?php foreach ($rows as $v): ?>
					<tr class="hover:bg-paper">
						<td class="<?= UI_TD ?> whitespace-nowrap"><span class="font-medium text-ink-900"><?= tanggal_indo($v['tanggal'], 'day') ?>, <?= tanggal_indo($v['tanggal'], 'short') ?></span></td>
						<td class="<?= UI_TD ?> whitespace-nowrap"><div class="flex items-center gap-2"><?= avatar($v['tl'], 'h-7 w-7 text-xs') ?><span class="text-ink-700"><?= html_escape($v['tl']) ?></span></div></td>
						<td class="<?= UI_TD ?> min-w-[11rem]"><p class="text-ink-700"><?= html_escape($v['toko']) ?></p><p class="text-xs text-ink-500"><?= html_escape($v['retailer'].' · '.$v['kota']) ?></p></td>
						<td class="<?= UI_TD ?> whitespace-nowrap tabular text-ink-600"><?= $v['check_in'] ?>–<?= $v['status'] === Tl_visit_model::AUTO_CLOSED ? '<span class="text-brand-peach-800" title="Ditutup sistem">auto</span>' : ($v['check_out'] ?: '…') ?></td>
						<td class="<?= UI_TD ?> whitespace-nowrap tabular text-ink-600"><?= $v['durasi'] ?: '<span class="text-ink-500">—</span>' ?></td>
						<td class="<?= UI_TD ?> whitespace-nowrap" data-visit-result><?= $v['nilai'] ? status_badge($v['nilai']).' <span class="ml-1 text-xs font-semibold tabular text-ink-700">'.($v['skor'] !== NULL ? (int) $v['skor'].'%' : '').'</span>' : '<span class="text-ink-500">—</span>' ?></td>
						<td class="<?= UI_TD ?> min-w-[16rem] max-w-md whitespace-pre-line text-ink-700"><?= $v['catatan'] !== NULL && $v['catatan'] !== '' ? html_escape($v['catatan']) : '<span class="text-ink-500">—</span>' ?></td>
						<td class="<?= UI_TD ?> whitespace-nowrap"><?= status_badge($v['status']) ?></td>
						<td class="<?= UI_TD ?> text-right"><a href="<?= site_url('kunjungan-tl/lihat/'.$v['id']) ?>" class="<?= UI_BTN ?> py-1.5" data-visit-detail><?= icon('eye', 'h-4 w-4') ?> Detail</a></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	</div>
	<?php endif; ?>
	<?php $this->load->view('partials/pagination', array('page_no' => $page_no, 'pages' => $pages, 'total' => $total, 'per_page' => $per_page, 'base' => 'kunjungan-tl/pantau')); ?>
</section>
