<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Rincian satu unggahan ekspor bulanan (Pdc_live_ekspor::lihat, migrasi 085). Variabel: $e (ekspor + akun + pengunggah),
 * $sessions (sesi ekspor TikTok), $match (Live_export_match), $history (semua unggahan akun & bulan itu, terbaru dulu).
 */
$platform = Pdc_live_setting_model::PLATFORMS;
$label    = tanggal_indo($e['bulan'].'-01', 'bulan');
$current  = $history ? $history[0] : NULL;
$tones    = array('cocok' => 'bg-brand-mint-50 text-brand-mint-800', 'durasi' => 'bg-amber-100 text-amber-900',
	'tanpa_laporan' => 'bg-amber-100 text-amber-900', 'tanpa_ekspor' => 'bg-amber-100 text-amber-900');
$actions  = '<a href="'.site_url('pdc/live/ekspor/berkas/'.$e['id']).'" class="'.UI_BTN.'" data-export-download>'
	.icon('download', 'h-4 w-4').' Unduh file CSV</a>';
?>

<?= page_header('Ekspor '.$e['nama_toko'], $platform[$e['platform']].' · '.$label.'. Diunggah '.tanggal_indo(substr($e['diunggah_pada'], 0, 10), 'short')
	.' '.jam($e['diunggah_pada']).($e['pengunggah'] ? ' oleh '.$e['pengunggah'] : '').'.', $actions) ?>

<?php if ( ! $e['aktif']): ?>
	<p class="mb-4 flex items-start gap-2 rounded-lg bg-amber-100/70 px-4 py-3 text-sm text-amber-900" data-export-replaced>
		<?= icon('info', 'mt-0.5 h-4 w-4 shrink-0') ?>
		<span>Unggahan ini sudah digantikan.<?php if ($current && $current['aktif']): ?> <a href="<?= site_url('pdc/live/ekspor/lihat/'.$current['id']) ?>" class="font-medium underline underline-offset-2">Lihat unggahan terbaru</a>.<?php endif; ?></span></p>
<?php endif; ?>

<section class="<?= UI_CARD ?> mb-6 p-5" aria-label="Ringkasan ekspor">
	<?php $this->load->view('pdc/_live_ekspor_ringkasan', array('sum' => $e, 'periode' => $e['periode_awal'] ? array($e['periode_awal'], $e['periode_akhir']) : NULL,
		'match' => $match)); ?>
</section>

<?php if ($e['platform'] === 'tiktok'): ?>
<section class="<?= UI_CARD ?> mb-6" aria-labelledby="export-sessions-title">
	<div class="border-b border-line-200 px-5 py-4">
		<h2 id="export-sessions-title" class="text-base font-semibold text-ink-900">Sesi ekspor &amp; laporan harian</h2>
		<p class="text-sm text-ink-600">Setiap sesi di file dipasangkan dengan laporan BA pada akun yang sama.</p>
	</div>
	<?php if ( ! $match): ?>
		<?= empty_state('Tidak ada sesi', 'File ini dan laporan harian sama-sama kosong untuk '.$label.'.', 'play') ?>
	<?php else: ?>
	<div class="<?= UI_TABLE_WRAP ?>" tabindex="0" role="region" aria-label="Pencocokan sesi">
		<table data-cards class="min-w-full divide-y divide-line-100 text-sm" data-export-rows>
			<thead class="bg-paper">
				<tr>
					<th scope="col" data-card="title" class="<?= UI_TH ?>">Mulai</th>
					<th scope="col" class="<?= UI_TH ?>">Sesi di ekspor</th>
					<th scope="col" class="<?= UI_TH ?>">Laporan BA</th>
					<th scope="col" class="<?= UI_TH ?> text-right">GMV</th>
					<th scope="col" class="<?= UI_TH ?>">Status</th>
				</tr>
			</thead>
			<tbody class="divide-y divide-line-100">
				<?php foreach ($match as $r): $x = $r['ekspor']; $l = $r['laporan']; $start = $x ? $x['mulai'] : $l['mulai']; ?>
					<tr data-export-row="<?= $r['status'] ?>">
						<td class="<?= UI_TD ?> whitespace-nowrap font-medium text-ink-900"><?= tanggal_indo(substr($start, 0, 10), 'short') ?> · <span class="tabular"><?= jam($start) ?></span></td>
						<td class="<?= UI_TD ?> text-ink-700">
							<?php if ($x): ?>
								<span class="tabular"><?= jam($x['mulai']) ?>–<?= jam($x['selesai']) ?></span> · <b class="tabular text-ink-900"><?= jam_menit($x['durasi_detik']) ?></b>
								<?php if ($x['judul']): ?><p class="max-w-xs truncate text-xs text-ink-600" title="<?= html_escape($x['judul']) ?>"><?= html_escape($x['judul']) ?></p><?php endif; ?>
							<?php else: ?>—<?php endif; ?>
						</td>
						<td class="<?= UI_TD ?> text-ink-700">
							<?php if ($l): ?>
								<span class="tabular"><?= jam($l['mulai']) ?></span> · <b class="tabular text-ink-900"><?= jam_menit($l['durasi_detik']) ?></b>
								<p class="text-xs text-ink-600"><?= html_escape($l['nama_lengkap']) ?></p>
							<?php else: ?>—<?php endif; ?>
						</td>
						<td class="<?= UI_TD ?> whitespace-nowrap text-right tabular text-ink-900"><?= $x ? rupiah($x['gmv']) : '—' ?></td>
						<td class="<?= UI_TD ?>"><span class="inline-flex whitespace-nowrap rounded px-2 py-0.5 text-xs font-medium <?= $tones[$r['status']] ?>"><?= Live_export_match::STATUS[$r['status']] ?></span></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	</div>
	<?php endif; ?>
</section>
<?php endif; ?>

<section class="<?= UI_CARD ?>" aria-labelledby="export-history-title">
	<div class="border-b border-line-200 px-5 py-4">
		<h2 id="export-history-title" class="text-base font-semibold text-ink-900">Riwayat unggahan</h2>
		<p class="text-sm text-ink-600">Unggahan terbaru menggantikan yang lama; yang lama tetap tersimpan sebagai bukti.</p>
	</div>
	<ul class="divide-y divide-line-100" data-export-history>
		<?php foreach ($history as $h): ?>
			<li class="flex flex-wrap items-center justify-between gap-2 px-5 py-3 text-sm">
				<div class="min-w-0">
					<p class="font-medium text-ink-900"><?= tanggal_indo(substr($h['diunggah_pada'], 0, 10), 'short') ?> <?= jam($h['diunggah_pada']) ?> · <?= html_escape((string) $h['pengunggah']) ?>
						<?php if ($h['aktif']): ?><span class="ml-1 rounded bg-brand-mint-50 px-1.5 py-0.5 text-xs font-medium text-brand-mint-800">Dipakai</span><?php endif; ?></p>
					<p class="truncate text-xs text-ink-600"><?= html_escape($h['nama_berkas']) ?> · omzet <?= rupiah($h['omzet']) ?></p>
				</div>
				<?php if ((int) $h['id'] !== (int) $e['id']): ?><a href="<?= site_url('pdc/live/ekspor/lihat/'.$h['id']) ?>" class="<?= UI_BTN ?>"><?= icon('eye', 'h-4 w-4') ?> Lihat</a><?php endif; ?>
			</li>
		<?php endforeach; ?>
	</ul>
</section>
