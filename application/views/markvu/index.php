<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Daftar hasil Analisis Kulit Mark-Vu (migrasi 102), terbaru dulu. Variabel: $rows (Markvu_model::search), $f (q, status), $total,
 * $page_no, $pages, $can_scan (markvu.scan), $can_archive (arsip LineVu lapangan — Admin)
 */
$actions = $can_scan ? '<a href="'.site_url('analisis-kulit/pindai').'" class="'.UI_BTN_PRIMARY.'" data-markvu-scan-link>'
	.icon('qr-code', 'h-4 w-4').' Pindai QR Mark-Vu</a>' : '';
$filtered = $f['q'] !== '' || $f['status'] !== '';
?>

<?= page_header('Analisis Kulit', 'Hasil cek kulit Mark-Vu di toko. Pindai QR yang muncul di alat setelah cek selesai.', $actions) ?>

<section class="<?= UI_CARD ?>">
	<form method="get" action="<?= site_url('analisis-kulit') ?>" class="flex flex-col gap-2 border-b border-line-200 p-4 sm:flex-row">
		<label for="q" class="sr-only">Cari customer</label>
		<input id="q" type="search" name="q" value="<?= html_escape($f['q']) ?>" placeholder="Cari nama, kode, atau nomor HP" class="<?= UI_FILTER ?> sm:max-w-sm">
		<label for="status" class="sr-only">Status</label>
		<select id="status" name="status" class="<?= UI_FILTER ?> sm:max-w-[12rem]">
			<option value="">Semua status</option>
			<?php foreach (Markvu_model::STATUSES as $k => $label): ?>
				<option value="<?= $k ?>"<?= $f['status'] === $k ? ' selected' : '' ?>><?= $label ?></option>
			<?php endforeach; ?>
		</select>
		<div class="flex gap-2">
			<?php if ($filtered): ?><a href="<?= site_url('analisis-kulit') ?>" class="<?= UI_BTN ?> flex-1">Reset</a><?php endif; ?>
			<button type="submit" class="<?= UI_BTN_PRIMARY ?> flex-1"><?= icon('search', 'h-4 w-4') ?> Cari</button>
		</div>
	</form>

	<?php if ( ! $rows): ?>
		<?= $filtered ? empty_state('Tidak ditemukan', 'Tidak ada hasil analisis untuk pencarian ini.', 'search')
			: empty_state('Belum ada hasil Mark-Vu', $can_scan ? 'Setelah cek kulit selesai, pindai QR di layar alat lewat tombol di atas.' : 'Hasil cek kulit yang disimpan BA akan muncul di sini.', 'sparkles') ?>
	<?php else: ?>
	<div class="<?= UI_TABLE_WRAP ?>" tabindex="0" role="region" aria-label="Daftar hasil analisis kulit Mark-Vu">
		<table data-cards class="min-w-full divide-y divide-line-100 text-sm">
			<thead class="bg-paper">
				<tr>
					<th scope="col" data-card="title" class="<?= UI_TH ?>">Customer</th>
					<th scope="col" class="<?= UI_TH ?>">Tanggal cek</th>
					<th scope="col" class="<?= UI_TH ?> text-right">Skor</th>
					<th scope="col" class="<?= UI_TH ?> text-right">Usia kulit</th>
					<th scope="col" class="<?= UI_TH ?>">Masalah utama</th>
					<th scope="col" data-card="more" class="<?= UI_TH ?>">Toko</th>
					<th scope="col" data-card="more" class="<?= UI_TH ?>">Disimpan oleh</th>
					<th scope="col" data-card="actions" class="<?= UI_TH ?>"><span class="sr-only">Aksi</span></th>
				</tr>
			</thead>
			<tbody class="divide-y divide-line-100">
				<?php foreach ($rows as $r): $url = site_url('analisis-kulit/lihat/'.$r['id']); $wait = $r['status'] === Markvu_model::PENDING; ?>
					<tr class="hover:bg-paper" data-markvu-row="<?= (int) $r['id'] ?>">
						<td class="<?= UI_TD ?>">
							<a href="<?= $url ?>" class="font-medium text-ink-900 underline-offset-2 hover:text-accent-strong hover:underline"><?= html_escape($r['customer_id'] ? $r['nama_customer'] : $r['nama']) ?></a>
							<p class="mt-0.5 flex flex-wrap items-center gap-1.5 text-xs tabular text-ink-500"><?= $r['customer_id'] ? html_escape($r['kode'] ?: '') : markvu_status_badge(NULL, $wait) ?></p>
						</td>
						<td class="<?= UI_TD ?> whitespace-nowrap tabular text-ink-700"><?= $wait ? '<span class="text-ink-500">Disimpan '.tanggal_indo($r['dibuat_pada'], 'short').'</span>' : tanggal_indo($r['tanggal_pemeriksaan'], 'short') ?></td>
						<td class="<?= UI_TD ?> text-right font-medium tabular text-ink-900"><?= $r['skor'] !== NULL ? (int) $r['skor'] : '—' ?></td>
						<td class="<?= UI_TD ?> text-right tabular text-ink-700"><?= $r['usia_kulit'] !== NULL ? (int) $r['usia_kulit'] : '—' ?></td>
						<td class="<?= UI_TD ?> text-ink-700"><?= html_escape($r['masalah_utama'] ?: '—') ?></td>
						<td class="<?= UI_TD ?> text-ink-700"><?= html_escape($r['nama_toko']) ?><p class="text-xs text-ink-500"><?= html_escape($r['nama_kota']) ?></p></td>
						<td class="<?= UI_TD ?> whitespace-nowrap text-ink-600"><?= html_escape($r['pembuat']) ?></td>
						<td class="<?= UI_TD ?> whitespace-nowrap text-right"><a href="<?= $url ?>" class="<?= UI_BTN ?>"><?= icon('eye', 'h-4 w-4') ?> Lihat</a></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	</div>
	<?php endif; ?>
	<?php $this->load->view('partials/pagination', array('page_no' => $page_no, 'pages' => $pages, 'total' => $total, 'per_page' => Markvu_model::PER_PAGE, 'base' => 'analisis-kulit')); ?>
</section>

<?php if ($can_archive): ?>
	<p class="mt-4 text-sm text-ink-600" data-markvu-archive>Hasil LineVu lapangan sebelum 18 Nov 2026:
		<a href="<?= site_url('analisis-kulit/arsip') ?>" class="<?= UI_LINK ?>">buka arsip</a></p>
<?php endif; ?>
