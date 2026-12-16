<?php defined('BASEPATH') OR exit('No direct script access allowed');
/** Satu baris per customer (pemeriksaan terakhir). Variabel: $rows, $f (q), $total (jumlah customer), $page_no, $pages, $can_import,
 *  $arsip (fitur 8: impor ditutup, data lama hanya dibaca), $skin_base (analisis-kulit | pdc/analisis-kulit, migrasi 082) */
$actions = $can_import ? '<a href="'.site_url($skin_base.'/tambah').'" class="'.UI_BTN_PRIMARY.'">'.icon('upload', 'h-4 w-4').' Impor laporan LineVu</a>' : '';
?>

<?= page_header('Analisis Kulit', $arsip ? 'Arsip hasil analisis kulit sebelumnya — hanya untuk dibaca.' : 'Kondisi kulit terakhir tiap customer. Buka untuk detail & perbandingan.', $actions) ?>

<?php if ($arsip): ?>
	<div class="mb-6 flex items-start gap-2 rounded-lg bg-line-100 px-4 py-3 text-sm text-ink-700" data-arsip>
		<?= icon('info', 'mt-0.5 h-4 w-4 shrink-0 text-ink-500') ?>
		<span><b class="font-medium text-ink-900">Diarsipkan.</b> Impor laporan LineVu dinonaktifkan sampai alatnya siap. Hasil yang sudah tersimpan tetap bisa dibuka di bawah.</span>
	</div>
<?php endif; ?>

<section class="<?= UI_CARD ?>">
	<form method="get" action="<?= site_url($skin_base) ?>" class="flex flex-col gap-2 border-b border-line-200 p-4 sm:flex-row">
		<label for="q" class="sr-only">Cari customer</label>
		<input id="q" type="search" name="q" value="<?= html_escape($f['q']) ?>" placeholder="Cari nama atau nomor HP customer" class="<?= UI_FILTER ?> sm:max-w-sm">
		<div class="flex gap-2">
			<?php if ($f['q'] !== ''): ?><a href="<?= site_url($skin_base) ?>" class="<?= UI_BTN ?> flex-1">Reset</a><?php endif; ?>
			<button type="submit" class="<?= UI_BTN_PRIMARY ?> flex-1"><?= icon('search', 'h-4 w-4') ?> Cari</button>
		</div>
	</form>

	<?php if ( ! $rows): ?>
		<?= $f['q'] !== '' ? empty_state('Tidak ditemukan', 'Tidak ada hasil analisis untuk pencarian ini.', 'search')
			: empty_state('Belum ada hasil analisis', $can_import ? 'Impor laporan PDF dari mesin LineVu untuk memulai.' : ($arsip ? 'Tidak ada hasil analisis yang tersimpan.' : 'Hasil analisis yang diinput BA akan muncul di sini.'), 'sparkles') ?>
	<?php else: ?>
	<div class="<?= UI_TABLE_WRAP ?>" tabindex="0" role="region" aria-label="Daftar customer analisis kulit">
		<table data-cards class="min-w-full divide-y divide-line-100 text-sm">
			<thead class="bg-paper">
				<tr>
					<th scope="col" data-card="title" class="<?= UI_TH ?>">Customer</th>
					<th scope="col" class="<?= UI_TH ?>">Pemeriksaan terakhir</th>
						<th scope="col" data-card="more" class="<?= UI_TH ?> text-right">Jumlah cek</th>
					<th scope="col" class="<?= UI_TH ?> text-right">Usia kulit</th>
					<th scope="col" class="<?= UI_TH ?>">Tipe kulit</th>
					<th scope="col" data-card="more" class="<?= UI_TH ?>">Toko</th>
					<th scope="col" data-card="more" class="<?= UI_TH ?>">Diinput oleh</th>
					<th scope="col" data-card="actions" class="<?= UI_TH ?>"><span class="sr-only">Aksi</span></th>
				</tr>
			</thead>
			<tbody class="divide-y divide-line-100">
				<?php foreach ($rows as $r): ?>
					<tr class="hover:bg-paper">
						<td class="<?= UI_TD ?> whitespace-nowrap"><a href="<?= site_url($skin_base.'/lihat/'.$r['id']) ?>" class="font-medium text-ink-900 underline-offset-2 hover:text-accent-strong hover:underline"><?= html_escape($r['nama_customer']) ?></a><p class="text-xs tabular text-ink-500"><?= html_escape(format_hp($r['no_hp'])) ?></p></td>
						<td class="<?= UI_TD ?> whitespace-nowrap tabular text-ink-700"><?= tanggal_indo($r['tanggal_pemeriksaan'], 'short') ?></td>
						<td class="<?= UI_TD ?> text-right tabular text-ink-700"><?= (int) $r['jumlah'] ?>×</td>
						<td class="<?= UI_TD ?> text-right font-medium tabular text-ink-900"><?= $r['usia_kulit'] !== NULL ? (int) $r['usia_kulit'] : '—' ?></td>
						<td class="<?= UI_TD ?> whitespace-nowrap text-ink-700"><?= html_escape($r['tipe_kulit'] ?: '—') ?></td>
						<td class="<?= UI_TD ?> text-ink-700"><?= html_escape($r['nama_toko'] ?: '—') ?></td>
						<td class="<?= UI_TD ?> whitespace-nowrap text-ink-600"><?= html_escape($r['pembuat']) ?></td>
						<td class="<?= UI_TD ?> whitespace-nowrap text-right"><a href="<?= site_url($skin_base.'/lihat/'.$r['id']) ?>" class="<?= UI_BTN ?>"><?= icon('eye', 'h-4 w-4') ?> Lihat</a></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	</div>
	<?php endif; ?>
	<?php $this->load->view('partials/pagination', array('page_no' => $page_no, 'pages' => $pages, 'total' => $total, 'per_page' => Skin_analysis_model::PER_PAGE, 'base' => $skin_base)); ?>
</section>
