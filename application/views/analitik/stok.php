<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Analitik stok Retail (Analitik::stok, tahap G). Variabel: $period, $f, $query, $hari, $hampir_habis, $per_toko, $diam, $selisih
 * (NULL bila tidak berhak), $permohonan, $permohonan_kota, $permohonan_toko, $terlambat — Retail_stock_analytics_model::report;
 * $cities, $retailers, $stores, $can_gaps (stok.verifikasi_selisih), $can_requests (tautan surat permohonan).
 */
$M    = 'Retail_stock_analytics_model';
$rq   = $permohonan;
$head = function ($id, $title, $desc) {
	return '<div class="border-b border-line-200 px-5 py-4"><h2 id="'.$id.'" class="text-base font-semibold text-ink-900">'.$title.'</h2>'
		.'<p class="text-sm text-ink-600">'.$desc.'</p></div>';
};
$days = function ($v) { return $v === NULL ? '—' : str_replace('.', ',', (string) $v).' hari'; };
$num  = function ($v) { return str_replace('.', ',', (string) $v); };
$jenis = function ($j) { return $j === 'Jual' ? '' : ' <span class="text-xs text-ink-600">('.mb_strtolower($j).')</span>'; };
$req_cols = function ($r) use ($days) {
	return '<td class="'.UI_TD.' whitespace-nowrap text-right tabular text-ink-700" data-an-cell="surat">'.angka($r['surat'])
		.'<span class="block text-xs text-ink-600">'.angka($r['diterima']).' diterima · '.angka($r['ditolak']).' ditolak</span></td>'
		.'<td class="'.UI_TD.' whitespace-nowrap text-right tabular text-ink-700" data-an-cell="putus">'.$days($r['putus']).'</td>'
		.'<td class="'.UI_TD.' whitespace-nowrap text-right tabular text-ink-700" data-an-cell="kirim">'.$days($r['kirim']).'</td>'
		.'<td class="'.UI_TD.' whitespace-nowrap text-right tabular font-medium text-ink-900" data-an-cell="total">'.$days($r['total']).'</td>';
};
?>

<?= page_header('Analitik', 'Kecepatan barang keluar & perkiraan sisa hari stok tiap toko, stok yang tidak bergerak, pola selisih opname, dan lama permohonan barang.') ?>

<?php $this->load->view('analitik/_tabs', array('tab' => 'stok', 'query' => $query)); ?>

<?php $this->load->view('analitik/_saring', array('base' => 'analitik/stok')); ?>

<section class="mb-6 grid grid-cols-2 gap-4 xl:grid-cols-4" aria-label="Ringkasan stok">
	<?= stat_tile('Hampir habis', angka($hampir_habis['total']), array('attr' => 'data-an-kpi="hampir"',
		'sub' => array('sisa ≤ '.$M::LOW_DAYS.' hari dengan kecepatan keluar '.angka($hari).' hari terakhir periode'))) ?>
	<?= stat_tile('Stok tidak bergerak', angka($diam['total']), array('attr' => 'data-an-kpi="diam"',
		'sub' => array(rupiah_singkat($diam['nilai']).' nilai stok · tanpa keluar '.$M::IDLE_DAYS.' hari'))) ?>
	<?= stat_tile('Lama permohonan', $rq['total'] === NULL ? '—' : $num($rq['total']).' hari', array('attr' => 'data-an-kpi="permohonan"',
		'sub' => array('rata-rata dibuat → diterima · '.angka($rq['surat']).' surat di periode ini'))) ?>
	<?= stat_tile('Kiriman tertahan', angka($terlambat['total']), array('attr' => 'data-an-kpi="terlambat"',
		'sub' => array('disetujui > '.$M::LATE_DAYS.' hari tetapi belum diterima toko'))) ?>
</section>

<div class="mb-6 grid grid-cols-1 items-start gap-6 xl:grid-cols-2">
	<section class="<?= UI_CARD ?>" aria-labelledby="an-low-title" data-an-low="<?= $hampir_habis['total'] ?>">
		<?= $head('an-low-title', 'Hampir habis', 'Sisa hari = stok sekarang ÷ rata-rata keluar lewat LogBook per hari di periode ini. Paling cepat habis di atas.') ?>
		<?php if ( ! $hampir_habis['rows']): ?><p class="px-5 py-4 text-sm text-ink-600">Tidak ada stok yang diperkirakan habis dalam <?= $M::LOW_DAYS ?> hari.</p><?php endif; ?>
		<ul class="divide-y divide-line-100">
			<?php foreach ($hampir_habis['rows'] as $r): ?>
				<li class="flex items-center justify-between gap-3 px-5 py-3 text-sm" data-an-low-item="<?= (int) $r['store_id'].'-'.(int) $r['produk_id'] ?>">
					<span class="min-w-0"><span class="block font-medium text-ink-900"><?= html_escape(nama_ringkas($r['nama'])) ?><?= $jenis($r['jenis']) ?></span>
						<span class="block text-xs text-ink-600"><?= html_escape($r['toko']) ?> · <?= html_escape($r['kota']) ?></span></span>
					<span class="shrink-0 text-right text-xs tabular"><span class="block text-sm font-semibold <?= $r['sisa'] <= 3 ? 'text-brand-pink-800' : 'text-ink-900' ?>" data-an-cell="sisa"><?= $r['stok'] <= 0 ? 'habis' : angka($r['sisa']).' hari' ?></span>
						<span class="text-ink-600">stok <?= angka($r['stok']) ?> · <?= $num($r['per_hari']) ?>/hari</span></span>
				</li>
			<?php endforeach; ?>
		</ul>
		<?php if ($hampir_habis['total'] > count($hampir_habis['rows'])): ?><p class="border-t border-line-200 px-5 py-3 text-sm text-ink-600">dan <?= angka($hampir_habis['total'] - count($hampir_habis['rows'])) ?> lainnya.</p><?php endif; ?>
	</section>

	<section class="<?= UI_CARD ?>" aria-labelledby="an-idle-title" data-an-idle="<?= $diam['total'] ?>">
		<?= $head('an-idle-title', 'Stok tidak bergerak', 'Stok (bukan tester) tanpa barang keluar lewat LogBook dalam '.$M::IDLE_DAYS.' hari terakhir. Nilai stok terbesar di atas.') ?>
		<?php if ( ! $diam['rows']): ?><p class="px-5 py-4 text-sm text-ink-600">Semua stok bergerak dalam <?= $M::IDLE_DAYS ?> hari terakhir.</p><?php endif; ?>
		<ul class="divide-y divide-line-100">
			<?php foreach ($diam['rows'] as $r): ?>
				<li class="flex items-center justify-between gap-3 px-5 py-3 text-sm" data-an-idle-item>
					<span class="min-w-0"><span class="block font-medium text-ink-900"><?= html_escape(nama_ringkas($r['nama'])) ?><?= $jenis($r['jenis']) ?></span>
						<span class="block text-xs text-ink-600"><?= html_escape($r['toko']) ?> · <?= html_escape($r['kota']) ?></span></span>
					<span class="shrink-0 text-right text-xs tabular"><span class="block text-sm font-semibold text-ink-900"><?= angka($r['stok']) ?> pcs</span>
						<span class="text-ink-600"><?= (float) $r['nilai'] > 0 ? rupiah_singkat($r['nilai']).' · ' : '' ?><?= $r['terakhir'] ? 'keluar terakhir '.tanggal_indo($r['terakhir'], 'short').' '.substr($r['terakhir'], 0, 4) : 'belum pernah keluar' ?></span></span>
				</li>
			<?php endforeach; ?>
		</ul>
		<?php if ($diam['total'] > count($diam['rows'])): ?><p class="border-t border-line-200 px-5 py-3 text-sm text-ink-600">dan <?= angka($diam['total'] - count($diam['rows'])) ?> lainnya.</p><?php endif; ?>
	</section>
</div>

<section class="<?= UI_CARD ?> mb-6" aria-labelledby="an-stock-store-title" data-an-stock-stores="<?= count($per_toko) ?>">
	<?= $head('an-stock-store-title', 'Per toko', 'Barang keluar lewat LogBook di periode ini, produk yang hampir habis atau sudah habis padahal laku, dan nilai stok sekarang.') ?>
	<?php if ( ! $per_toko): ?>
		<?= empty_state('Belum ada stok', 'Tidak ada stok atau barang keluar di toko dalam saringan ini.', 'cube') ?>
	<?php else: ?>
		<div class="<?= UI_TABLE_WRAP ?>" tabindex="0" role="region" aria-label="Stok per toko">
			<table data-cards class="min-w-full divide-y divide-line-100 text-sm">
				<thead class="bg-paper">
					<tr>
						<th scope="col" data-card="title" class="<?= UI_TH ?>">Toko</th>
						<th scope="col" class="<?= UI_TH ?> text-right">Produk berstok</th>
						<th scope="col" class="<?= UI_TH ?> text-right">Keluar</th>
						<th scope="col" class="<?= UI_TH ?> text-right">Hampir habis</th>
						<th scope="col" class="<?= UI_TH ?> text-right">Habis</th>
						<th scope="col" class="<?= UI_TH ?> text-right">Nilai stok</th>
					</tr>
				</thead>
				<tbody class="divide-y divide-line-100">
					<?php foreach ($per_toko as $r): ?>
						<tr data-an-stock-store="<?= $r['store_id'] ?>">
							<td class="<?= UI_TD ?> min-w-48"><span class="block font-medium text-ink-900"><?= html_escape($r['toko']) ?></span>
								<span class="block text-xs text-ink-600"><?= html_escape($r['kota']) ?></span></td>
							<td class="<?= UI_TD ?> whitespace-nowrap text-right tabular text-ink-700" data-an-cell="produk"><?= angka($r['produk']) ?></td>
							<td class="<?= UI_TD ?> whitespace-nowrap text-right tabular text-ink-700" data-an-cell="keluar"><?= angka($r['keluar']) ?> pcs</td>
							<td class="<?= UI_TD ?> whitespace-nowrap text-right tabular <?= $r['hampir'] ? 'font-semibold text-ink-900' : 'text-ink-700' ?>" data-an-cell="hampir"><?= angka($r['hampir']) ?></td>
							<td class="<?= UI_TD ?> whitespace-nowrap text-right tabular <?= $r['habis'] ? 'font-semibold text-brand-pink-800' : 'text-ink-700' ?>" data-an-cell="habis"><?= angka($r['habis']) ?></td>
							<td class="<?= UI_TD ?> whitespace-nowrap text-right tabular text-ink-900" data-an-cell="nilai"><?= rupiah_singkat($r['nilai']) ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
	<?php endif; ?>
</section>

<?php if ($selisih !== NULL): $g = $selisih; ?>
<section class="<?= UI_CARD ?> mb-6" aria-labelledby="an-gap-title" data-an-gaps="<?= count($g['rows']) ?>">
	<div class="flex flex-wrap items-center justify-between gap-3 border-b border-line-200 px-5 py-4">
		<div>
			<h2 id="an-gap-title" class="text-base font-semibold text-ink-900">Pola selisih opname</h2>
			<p class="text-sm text-ink-600"><?= angka($g['total']['kejadian']) ?> selisih kurang (<?= angka($g['total']['pcs']) ?> pcs, <?= rupiah_singkat($g['total']['nilai']) ?>) — periode lalu <?= angka($g['total']['kejadian_lalu']) ?> kejadian.
				<?= $g['total']['menunggu'] ? angka($g['total']['menunggu']).' belum dicek.' : '' ?></p>
		</div>
		<a href="<?= site_url('stok/rekap-selisih') ?>" class="<?= UI_LINK ?>" data-an-gap-recap>Rekap selisih <?= icon('arrow-right', 'h-4 w-4') ?></a>
	</div>
	<?php if ( ! $g['rows']): ?>
		<p class="px-5 py-4 text-sm text-ink-600">Tidak ada selisih opname di periode ini.</p>
	<?php else: ?>
		<div class="<?= UI_TABLE_WRAP ?>" tabindex="0" role="region" aria-label="Pola selisih opname per toko">
			<table data-cards class="min-w-full divide-y divide-line-100 text-sm">
				<thead class="bg-paper">
					<tr>
						<th scope="col" data-card="title" class="<?= UI_TH ?>">Toko</th>
						<th scope="col" class="<?= UI_TH ?> text-right">Kejadian</th>
						<th scope="col" class="<?= UI_TH ?> text-right">Nilai</th>
						<th scope="col" class="<?= UI_TH ?>">Alasan terbanyak</th>
						<th scope="col" class="<?= UI_TH ?> text-right">Hasil cek</th>
					</tr>
				</thead>
				<tbody class="divide-y divide-line-100">
					<?php foreach ($g['rows'] as $r): ?>
						<tr data-an-gap="<?= (int) $r['id'] ?>">
							<td class="<?= UI_TD ?> min-w-48"><span class="block font-medium text-ink-900"><?= html_escape($r['toko']) ?></span>
								<span class="block text-xs text-ink-600"><?= html_escape($r['kota']) ?></span></td>
							<td class="<?= UI_TD ?> whitespace-nowrap text-right tabular text-ink-700"><span data-an-cell="kejadian"><?= angka($r['kejadian']) ?></span> · <?= angka($r['pcs']) ?> pcs
								<span class="block text-xs"><?= trend_persen($r['kejadian'], $r['kejadian_lalu']) ?></span></td>
							<td class="<?= UI_TD ?> whitespace-nowrap text-right tabular text-ink-900" data-an-cell="nilai"><?= rupiah_singkat($r['nilai']) ?></td>
							<td class="<?= UI_TD ?> whitespace-nowrap text-ink-700" data-an-cell="alasan"><?= html_escape($r['alasan']) ?></td>
							<td class="<?= UI_TD ?> whitespace-nowrap text-right text-xs tabular text-ink-700"><?= angka($r['sesuai']) ?> sesuai · <?= angka($r['tidak_sesuai']) ?> tidak sesuai
								<?php if ($r['menunggu']): ?><span class="block font-medium text-brand-peach-800"><?= angka($r['menunggu']) ?> menunggu</span><?php endif; ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
	<?php endif; ?>
</section>
<?php endif; ?>

<section class="<?= UI_CARD ?> mb-6" aria-labelledby="an-req-title" data-an-requests="<?= $rq['surat'] ?>">
	<?= $head('an-req-title', 'Lama permohonan barang', 'Surat yang dibuat di periode ini: rata-rata hari dari dibuat sampai diputuskan, dari diputuskan sampai diterima toko, dan totalnya.') ?>
	<?php if ( ! $rq['surat']): ?>
		<p class="px-5 py-4 text-sm text-ink-600">Tidak ada surat permohonan yang dibuat di periode ini.</p>
	<?php else: ?>
		<?php foreach (array('kota' => array('Kota', $permohonan_kota), 'toko' => array('Toko', $permohonan_toko)) as $key => $grp): if ($key === 'kota' && count($grp[1]) < 2) continue; ?>
			<div class="<?= UI_TABLE_WRAP ?>" tabindex="0" role="region" aria-label="Lama permohonan per <?= mb_strtolower($grp[0]) ?>">
				<table data-cards class="min-w-full divide-y divide-line-100 text-sm" data-an-req-group="<?= $key ?>">
					<thead class="bg-paper">
						<tr>
							<th scope="col" data-card="title" class="<?= UI_TH ?>"><?= $grp[0] ?></th>
							<th scope="col" class="<?= UI_TH ?> text-right">Surat</th>
							<th scope="col" class="<?= UI_TH ?> text-right">Dibuat → diputuskan</th>
							<th scope="col" class="<?= UI_TH ?> text-right">Diputuskan → diterima</th>
							<th scope="col" class="<?= UI_TH ?> text-right">Total</th>
						</tr>
					</thead>
					<tbody class="divide-y divide-line-100">
						<?php foreach ($grp[1] as $r): ?>
							<tr data-an-req="<?= html_escape($r['nama']) ?>">
								<td class="<?= UI_TD ?> min-w-44"><span class="block font-medium text-ink-900"><?= html_escape($r['nama']) ?></span>
									<?php if ($key === 'toko'): ?><span class="block text-xs text-ink-600"><?= html_escape($r['kota']) ?></span><?php endif; ?></td>
								<?= $req_cols($r) ?>
							</tr>
						<?php endforeach; ?>
						<?php if ($key === 'toko'): ?>
							<tr class="bg-paper xl:sticky xl:bottom-0 xl:shadow-[0_-1px_0_theme(colors.line.300)]" data-an-req-total>   <!-- di tbody: tablet & HP jadi kartu -->
								<td class="<?= UI_TD ?> font-semibold text-ink-900">Semua</td><?= $req_cols($rq) ?></tr>
						<?php endif; ?>
					</tbody>
				</table>
			</div>
		<?php endforeach; ?>
	<?php endif; ?>
	<?php if ($terlambat['rows']): ?>
		<h3 class="border-t border-line-200 px-5 pt-4 text-sm font-semibold text-ink-900">Disetujui tetapi belum diterima &gt; <?= $M::LATE_DAYS ?> hari</h3>
		<ul class="divide-y divide-line-100 px-5 pb-2 text-sm" data-an-late="<?= $terlambat['total'] ?>">
			<?php foreach ($terlambat['rows'] as $r): ?>
				<li class="flex items-center justify-between gap-3 py-2" data-an-late-item="<?= (int) $r['id'] ?>">
					<span class="min-w-0"><?= $can_requests ? '<a href="'.site_url('permohonan/lihat/'.(int) $r['id']).'" class="font-medium text-ink-900 underline-offset-2 hover:underline">'.html_escape($r['nomor']).'</a>'
						: '<span class="font-medium text-ink-900">'.html_escape($r['nomor']).'</span>' ?>
						<span class="block text-xs text-ink-600"><?= html_escape($r['toko']) ?> · <?= html_escape($r['kota']) ?></span></span>
					<span class="shrink-0 text-sm font-semibold tabular text-brand-pink-800"><?= angka($r['hari']) ?> hari</span>
				</li>
			<?php endforeach; ?>
		</ul>
		<?php if ($terlambat['total'] > count($terlambat['rows'])): ?><p class="border-t border-line-200 px-5 py-3 text-sm text-ink-600">dan <?= angka($terlambat['total'] - count($terlambat['rows'])) ?> surat lainnya.</p><?php endif; ?>
	<?php endif; ?>
</section>
