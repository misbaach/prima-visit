<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Pratinjau unggah ekspor bulanan (Pdc_live_ekspor::unggah tanpa simpan=1, migrasi 085) — disisipkan ke modal oleh pdc-live-ekspor.js.
 * Variabel: $akun, $bulan (Y-m), $x (Live_export_parser::fit), $match, $replaces (sudah ada ekspor aktif → akan digantikan).
 */
$platform = Pdc_live_setting_model::PLATFORMS;
$shown    = array_slice($x['ditolak'], 0, 10);
?>
<div class="space-y-4" data-export-preview-body>
	<p class="text-sm font-semibold text-ink-900">Pratinjau — <?= html_escape($akun['nama_toko']) ?> · <?= $platform[$akun['platform']] ?>, <?= tanggal_indo($bulan.'-01', 'bulan') ?></p>
	<?php $this->load->view('pdc/_live_ekspor_ringkasan', array('sum' => array('platform' => $akun['platform']) + $x['ringkasan'],
		'periode' => $x['periode'], 'match' => $match)); ?>
	<?php foreach ($x['peringatan'] as $w): ?>
		<p class="flex items-start gap-2 rounded-lg bg-amber-100/70 px-3 py-2 text-sm text-amber-900" data-export-warning><?= icon('warning', 'mt-0.5 h-4 w-4 shrink-0') ?> <?= html_escape($w) ?></p>
	<?php endforeach; ?>
	<?php if ($x['ditolak']): ?>
		<div class="rounded-lg bg-amber-100/70 px-3 py-2 text-sm text-amber-900" data-export-rejected="<?= count($x['ditolak']) ?>">
			<p class="font-medium"><?= count($x['ditolak']) ?> baris tidak ikut disimpan:</p>
			<ul class="mt-1 list-disc space-y-0.5 pl-5">
				<?php foreach ($shown as $r): ?><li><?= is_int($r[0]) ? 'Baris '.$r[0] : html_escape($r[0]) ?>: <?= html_escape($r[1]) ?></li><?php endforeach; ?>
				<?php if (count($x['ditolak']) > count($shown)): ?><li>dan <?= count($x['ditolak']) - count($shown) ?> baris lainnya.</li><?php endif; ?>
			</ul>
		</div>
	<?php endif; ?>
	<?php if ($replaces): ?>
		<p class="flex items-start gap-2 text-sm text-ink-700" data-export-replaces><?= icon('info', 'mt-0.5 h-4 w-4 shrink-0') ?> Ekspor akun ini untuk bulan yang sama akan digantikan. Unggahan lama tetap tersimpan di riwayat.</p>
	<?php endif; ?>
	<p class="text-xs text-ink-600">Tanda tidak menghalangi penyimpanan — Supervisor PDC yang memeriksanya saat verifikasi.</p>
</div>
