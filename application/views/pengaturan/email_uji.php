<?php defined('BASEPATH') OR exit('No direct script access allowed');
/** Isi email uji dari halaman Pengaturan. Variabel: $pengirim (alamat pengirim) */
?>
<div style="font-family:Arial, Helvetica, sans-serif; font-size:14px; line-height:1.5; color:#2B211E; max-width:560px;">
	<p style="margin:0 0 4px; font-size:18px; font-weight:bold; color:#9A3038;">PRIMADERMA</p>
	<p style="margin:0 0 16px; color:#5F5450;">Email uji Prima Field</p>
	<p>Email ini dikirim dari halaman <b>Pengaturan</b> Prima Field untuk memastikan pengiriman email berjalan.</p>
	<p>Bila Anda menerimanya, surat permohonan yang disetujui Manager Retail akan terkirim dari <b><?= html_escape($pengirim) ?></b> ke email distributor dan pabrik / gudang.</p>
	<p style="margin-top:16px; color:#5F5450; font-size:12px;">Dikirim <?= date('d-m-Y H:i') ?> · tidak perlu dibalas.</p>
</div>
