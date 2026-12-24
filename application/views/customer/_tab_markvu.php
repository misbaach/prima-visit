<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Bagian Mark-Vu di tab Analisis kulit profil (Tahap 1B, keputusan 24 Des 2026): semua peran melihat hasil yang terhubung; tanggal
 * membuka halaman hasil (analisis-kulit/lihat — terbuka lewat profil). Grafik hanya antar hasil Mark-Vu (angkanya tidak setara
 * dengan LineVu). Variabel: $markvu (Markvu_model::for_customer — terlama dulu), $day.
 */
$labels = array_map(function ($r) { return date('d/m/y', strtotime($r['tanggal_pemeriksaan'])); }, $markvu);
$skor   = array_map(function ($r) { return $r['skor'] === NULL ? NULL : (int) $r['skor']; }, $markvu);
?>
<section class="<?= UI_CARD ?> mb-6 overflow-hidden" aria-labelledby="markvu-recap" data-markvu-recap>
	<div class="px-5 py-4">
		<h2 id="markvu-recap" class="text-base font-semibold text-ink-900">Cek kulit Mark-Vu</h2>
		<p class="mt-0.5 text-sm text-ink-600">Dari alat Mark-Vu di toko. Skor total 0–100 menurut alat.</p>
	</div>
	<?php if (count(array_filter($skor, 'is_int')) > 1): ?>
		<div class="px-5 pb-4" data-markvu-chart><?= line_chart($labels, array(array('label' => 'Skor total', 'values' => $skor, 'tone' => 'pink')),
			'Grafik skor total Mark-Vu per tanggal cek', 960) ?></div>
	<?php endif; ?>
	<div class="<?= UI_TABLE_WRAP ?>">
		<table data-cards class="min-w-full divide-y divide-line-100 text-sm">
			<thead class="bg-paper"><tr>
				<th scope="col" data-card="title" class="<?= UI_TH ?>">Tanggal</th>
				<th scope="col" class="<?= UI_TH ?>">Skor</th>
				<th scope="col" class="<?= UI_TH ?>">Usia kulit</th>
				<th scope="col" class="<?= UI_TH ?>">Masalah utama</th>
				<th scope="col" class="<?= UI_TH ?>">Toko</th>
			</tr></thead>
			<tbody class="divide-y divide-line-100">
				<?php foreach (array_reverse($markvu) as $r): ?>
					<tr data-markvu-profile-row="<?= (int) $r['id'] ?>">
						<td class="<?= UI_TD ?> whitespace-nowrap"><a href="<?= site_url('analisis-kulit/lihat/'.(int) $r['id']) ?>" class="<?= UI_LINK ?> font-semibold"><?= $day($r['tanggal_pemeriksaan']) ?></a></td>
						<td class="<?= UI_TD ?> whitespace-nowrap tabular text-ink-900"><?= $r['skor'] === NULL ? '—' : angka($r['skor']) ?></td>
						<td class="<?= UI_TD ?> whitespace-nowrap tabular text-ink-900"><?= $r['usia_kulit'] === NULL ? '—' : angka($r['usia_kulit']).' th' ?></td>
						<td class="<?= UI_TD ?> text-ink-900"><?= html_escape((string) $r['masalah_utama']) ?: '—' ?></td>
						<td class="<?= UI_TD ?> text-ink-700"><?= html_escape($r['nama_toko'].' · '.$r['nama_kota']) ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	</div>
</section>
