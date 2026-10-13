<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Badan email surat permohonan produk jual (ke distributor & Admin Wilayah). PDF surat terlampir.
 * Variabel: $r (Stock_request_model::find, status Disetujui)
 */
$cell = 'border:1px solid #D5CAC3; padding:6px 8px; text-align:left;';
$with_code = in_array('Jual', array_column($r['items'], 'jenis'), TRUE); // kode barang hanya untuk Produk Jual
?>
<div style="font-family:Arial, Helvetica, sans-serif; font-size:14px; line-height:1.5; color:#2B211E; max-width:640px;">
	<p style="margin:0 0 4px; font-size:18px; font-weight:bold; color:#9A3038;">PRIMADERMA</p>
	<p style="margin:0 0 16px; color:#5F5450;">Surat Permohonan Produk <?= html_escape($r['nomor']) ?></p>

	<p>Yth. Distributor PRIMADERMA wilayah <?= html_escape($r['nama_kota']) ?>,</p>
	<p>Surat permohonan berikut telah disetujui <?= empty($r['tanpa_tl']) ? 'Team Leader, ' : '' ?>Manager Retail, dan Admin Wilayah, serta ditandatangani pihak toko.
		Mohon pengiriman produk ke toko di bawah ini. Surat lengkap terlampir (PDF).</p>

	<table style="border-collapse:collapse; margin:12px 0;">
		<tr><td style="padding:2px 14px 2px 0; color:#5F5450;">Toko</td><td><b><?= html_escape($r['nama_toko']) ?></b></td></tr>
		<tr><td style="padding:2px 14px 2px 0; color:#5F5450;">Lokasi</td><td><?= html_escape($r['lokasi']) ?></td></tr>
		<tr><td style="padding:2px 14px 2px 0; color:#5F5450;">Pemohon</td><td><?= html_escape($r['ba_nama']) ?> (Beauty Advisor)<?= $r['ba_hp'] ? ' · '.html_escape(format_hp($r['ba_hp'])) : '' ?></td></tr>
		<tr><td style="padding:2px 14px 2px 0; color:#5F5450;">Diterima toko</td><td><?= html_escape($r['ttd_toko_nama']) ?><?= $r['ttd_toko_jabatan'] ? ', '.html_escape($r['ttd_toko_jabatan']) : '' ?></td></tr>
	</table>

	<table style="border-collapse:collapse; width:100%;">
		<tr style="background:#FAF7F4;"><?php if ($with_code): ?><th style="<?= $cell ?>">Kode</th><?php endif; ?><th style="<?= $cell ?>">Produk</th><th style="<?= $cell ?> text-align:right;">Jumlah</th></tr>
		<?php foreach ($r['items'] as $it): ?>
			<tr>
				<?php if ($with_code): ?><td style="<?= $cell ?> font-family:monospace;"><?= $it['jenis'] === 'Jual' ? html_escape($it['kode_barang']) : '' ?></td><?php endif; ?>
				<td style="<?= $cell ?>"><?= html_escape($it['nama_produk']) ?> <span style="color:#5F5450;">(<?= html_escape($it['jenis'] === 'Jual' ? 'Produk Jual' : $it['jenis']) ?>)</span></td>
				<td style="<?= $cell ?> text-align:right;"><?= number_format((int) $it['jumlah'], 0, ',', '.') ?> <?= html_escape($it['satuan']) ?></td>
			</tr>
		<?php endforeach; ?>
	</table>

	<p style="margin-top:16px; color:#5F5450; font-size:12px;">Setelah barang diterima toko, Admin Wilayah mencatat <b>Barang masuk</b> di aplikasi Prima Field.
		Email ini dikirim otomatis oleh sistem; balas ke Admin Wilayah <?= html_escape($r['nama_provinsi'] ?: $r['nama_kota']) ?> bila ada pertanyaan.</p>
</div>
