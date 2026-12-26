<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Email peringatan Kesehatan sistem ke Admin (System_health_model::alert, Cron harian). Variabel: $masalah (cek berstatus warn).
 * Hanya judul & keterangan singkat — tanpa isi log atau data customer.
 */
?>
<div style="font-family:Arial, Helvetica, sans-serif; font-size:14px; line-height:1.5; color:#2B211E; max-width:560px;">
	<p style="margin:0 0 4px; font-size:18px; font-weight:bold; color:#9A3038;">PRIMADERMA</p>
	<p style="margin:0 0 16px; color:#5F5450;">Kesehatan sistem Prima Field</p>
	<p>Pemeriksaan otomatis malam ini menemukan <b><?= count($masalah) ?> hal yang perlu dicek</b>:</p>
	<ul style="padding-left:20px;">
		<?php foreach ($masalah as $m): ?>
			<li style="margin-bottom:6px;"><b><?= html_escape($m['judul']) ?></b> — <?= html_escape($m['teks']) ?></li>
		<?php endforeach; ?>
	</ul>
	<p>Rinciannya ada di Prima Field: <b>Pengaturan → Kesehatan sistem</b>. Panduan penanganan: docs/OPERASIONAL.md §5–6.</p>
	<p style="margin-top:16px; color:#5F5450; font-size:12px;">Dikirim <?= date('d-m-Y H:i') ?> · masalah yang sama tidak dikirim ulang di hari yang sama · tidak perlu dibalas.</p>
</div>
