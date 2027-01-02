<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Isi surat permohonan — gaya inline & tabel agar sama di browser dan dompdf (PDF).
 * Variabel: $r (Stock_request_model::find), $ttd (data URI tanda tangan: BA = pemohon, per tahap TL, MR),
 *           $step_labels (Request_approval_model::STEP_LABELS)
 * Kode barang hanya untuk Produk Jual: kolom Kode muncul bila surat memuat Produk Jual; Tester & Sample tanpa kode.
 * Toko: nama + lokasi (tanpa retailer).
 */
$jenis_label = array('Tester' => 'Tester', 'Sample' => 'Sample', 'Jual' => 'Produk Jual');
$warna = array(Stock_request_model::PENDING => '#663217', Stock_request_model::APPROVED => '#124E34', Stock_request_model::REJECTED => '#7A1623', Stock_request_model::CANCELLED => '#5F5450');
// Perihal mengikuti jenis yang benar-benar diminta, mis. "Permohonan Produk Jual dan Sample"
$ada = array_values(array_intersect(array('Jual' => 'Produk Jual', 'Tester' => 'Tester', 'Sample' => 'Sample'), array_map(function ($j) { return $j === 'Jual' ? 'Produk Jual' : $j; }, array_column($r['items'], 'jenis'))));
$perihal = 'Permohonan '.(count($ada) > 1 ? implode(', ', array_slice($ada, 0, -1)).' dan '.end($ada) : implode('', $ada));
$muted = 'color:#5F5450;';
$cell  = 'border:1px solid #D5CAC3; padding:4px 7px; vertical-align:top;';
$n = 0;
$per_jenis = array();
foreach ($r['items'] as $it) $per_jenis[$it['jenis']][] = $it;
$with_code = ! empty($per_jenis['Jual']);
?>
<div style="font-family:'DejaVu Sans', Arial, sans-serif; font-size:11px; line-height:1.45; color:#2B211E;">
	<table style="width:100%; border-collapse:collapse;">
		<tr>
			<td style="vertical-align:top;">
				<div style="font-size:20px; font-weight:bold; letter-spacing:1px; color:#9A3038;">PRIMADERMA</div>
				<div style="font-size:10px; <?= $muted ?>">Dibuat melalui Prima Field</div>
			</td>
			<td style="vertical-align:top; text-align:right;">
				<div style="font-size:14px; font-weight:bold;">SURAT PERMOHONAN PRODUK</div>
				<div style="font-size:11px;">Nomor: <?= html_escape($r['nomor']) ?></div>
				<div style="display:inline-block; margin-top:4px; padding:2px 8px; border:1px solid <?= $warna[$r['status']] ?>; color:<?= $warna[$r['status']] ?>; font-size:10px; font-weight:bold; letter-spacing:1px;"><?= strtoupper(html_escape($r['label'])) ?></div>
			</td>
		</tr>
	</table>
	<div style="border-top:2px solid #9A3038; margin:10px 0 14px;"></div>

	<table style="border-collapse:collapse; margin-bottom:12px;">
		<tr><td style="padding:1px 12px 1px 0; <?= $muted ?>">Tanggal</td><td>: <?= tanggal_indo(substr($r['dibuat_pada'], 0, 10)) ?></td></tr>
		<tr><td style="padding:1px 12px 1px 0; <?= $muted ?>">Perihal</td><td>: <?= $perihal ?></td></tr>
		<tr><td style="padding:1px 12px 1px 0; <?= $muted ?>">Lampiran</td><td>: <?= count($r['items']) ?> jenis produk</td></tr>
	</table>

	<p style="margin:0 0 10px;">Kepada Yth.<br><?php foreach ($r['kepada'] as $k): ?><b><?= html_escape($k) ?></b><br><?php endforeach; ?>di tempat</p>
	<?php if ( ! empty($r['tanpa_tl'])): ?>
		<p style="margin:-4px 0 10px; font-size:10px; font-style:italic; <?= $muted ?>">Wilayah <?= html_escape($r['nama_kota']) ?> belum memiliki Team Leader saat surat ini dibuat, sehingga surat langsung divalidasi Manager Retail.</p>
	<?php endif; ?>

	<p style="margin:0 0 6px;">Dengan hormat,</p>
	<p style="margin:0 0 6px;">Saya yang bertanda tangan di bawah ini:</p>
	<table style="border-collapse:collapse; margin:0 0 10px 12px;">
		<tr><td style="padding:1px 12px 1px 0; <?= $muted ?>">Nama</td><td>: <?= html_escape($r['ba_nama']) ?></td></tr>
		<tr><td style="padding:1px 12px 1px 0; <?= $muted ?>">Jabatan</td><td>: Beauty Advisor</td></tr>
		<tr><td style="padding:1px 12px 1px 0; <?= $muted ?>">Toko</td><td>: <?= html_escape($r['nama_toko']) ?></td></tr>
		<tr><td style="padding:1px 12px 1px 0; <?= $muted ?>">Lokasi toko</td><td>: <?= html_escape($r['lokasi']) ?></td></tr>
		<?php if ($r['ba_hp']): ?><tr><td style="padding:1px 12px 1px 0; <?= $muted ?>">No. HP</td><td>: <?= html_escape(format_hp($r['ba_hp'])) ?></td></tr><?php endif; ?>
	</table>
	<p style="margin:0 0 8px;">mengajukan permohonan produk untuk kebutuhan di toko tersebut dengan rincian sebagai berikut:</p>

	<table style="width:100%; border-collapse:collapse; margin-bottom:12px;">
		<thead>
			<tr style="background:#FAF7F4;">
				<th style="<?= $cell ?> width:28px; text-align:center;">No</th>
				<?php if ($with_code): ?><th style="<?= $cell ?> width:72px; text-align:left;">Kode</th><?php endif; ?>
				<th style="<?= $cell ?> text-align:left;">Nama Produk</th>
				<th style="<?= $cell ?> width:70px; text-align:right;">Jumlah</th>
				<th style="<?= $cell ?> width:150px; text-align:left;">Catatan</th>
			</tr>
		</thead>
		<tbody>
			<?php foreach ($jenis_label as $j => $label): if (empty($per_jenis[$j])) continue; ?>
				<tr><td colspan="<?= $with_code ? 5 : 4 ?>" style="<?= $cell ?> background:#FFF4F3; font-weight:bold; color:#7A1623;"><?= $label ?></td></tr>
				<?php foreach ($per_jenis[$j] as $it): ?>
					<tr>
						<td style="<?= $cell ?> text-align:center;"><?= ++$n ?></td>
						<?php if ($j === 'Jual'): ?>
							<td style="<?= $cell ?> font-family:'DejaVu Sans Mono', monospace; font-size:10px; white-space:nowrap;"><?= html_escape($it['kode_barang']) ?></td>
							<td style="<?= $cell ?>"><?= html_escape($it['nama_produk']) ?></td>
						<?php else: ?>
							<td style="<?= $cell ?>"<?= $with_code ? ' colspan="2"' : '' ?>><?= html_escape($it['nama_produk']) ?></td>
						<?php endif; ?>
						<td style="<?= $cell ?> text-align:right; white-space:nowrap;"><?= number_format((int) $it['jumlah'], 0, ',', '.') ?> <?= html_escape($it['satuan']) ?></td>
						<td style="<?= $cell ?> <?= $muted ?>"><?= $it['catatan'] !== NULL ? html_escape($it['catatan']) : '—' ?></td>
					</tr>
				<?php endforeach; ?>
			<?php endforeach; ?>
		</tbody>
	</table>

	<p style="margin:0 0 4px;"><b>Keperluan:</b></p>
	<p style="margin:0 0 10px;"><?= nl2br(html_escape($r['keperluan'])) ?></p>
	<!-- Penutup + tanda tangan selalu satu halaman -->
	<div style="page-break-inside:avoid;">
	<?php if ($r['jalur'] === 'standar' && ! empty($r['cara_kirim'])): // dipilih Manager Retail saat menyetujui (migrasi 047) ?>
		<p style="margin:0 0 10px;"><b>Cara kirim:</b> <?= html_escape(Request_shipping_model::CARA[$r['cara_kirim']].($r['cara_kirim'] === 'Antar' ? ' oleh '.Request_shipping_model::PENGANTAR[$r['pengantar']] : ( ! empty($r['ekspedisi']) ? ' '.$r['ekspedisi'] : '').($r['no_resi'] ? ', no. resi '.$r['no_resi'] : ''))) ?></p>
	<?php endif; ?>
	<p style="margin:0 0 14px;">Demikian surat permohonan ini saya sampaikan. Atas perhatian dan persetujuannya saya ucapkan terima kasih.</p>
	<?php
	// Blok tanda tangan: Pemohon + tiap tahap jalur (TL, MR)
	$blocks = array(array('judul' => 'Pemohon,', 'img' => isset($ttd['BA']) ? $ttd['BA'] : NULL, 'nama' => $r['ba_nama'],
		'ket' => 'Beauty Advisor · diajukan '.tanggal_indo(substr($r['dibuat_pada'], 0, 10), 'short').' '.substr($r['dibuat_pada'], 11, 5)));
	foreach ($r['steps'] as $step)
	{
		$b = array('judul' => 'Menyetujui,', 'img' => NULL, 'nama' => NULL, 'ket' => NULL, 'tolak' => NULL, 'tunggu' => NULL);
		if (isset($r['approvals'][$step]))
		{
			$a = $r['approvals'][$step];
			$when = tanggal_indo(substr($a['waktu'], 0, 10), 'short').' '.substr($a['waktu'], 11, 5);
			if ($a['keputusan'] === Stock_request_model::REJECTED)
			{
				$b['tolak'] = array('oleh' => $a['nama_lengkap'], 'role' => $a['nama_role'], 'waktu' => $when, 'alasan' => $a['alasan']);
			}
			else
			{
				$b['img']  = isset($ttd[$step]) ? $ttd[$step] : NULL;
				$b['nama'] = $a['nama_lengkap'];
				$b['ket']  = $a['nama_role'].' · disetujui '.$when;
			}
		}
		if ( ! $b['nama'] && ! $b['tolak'])
		{
			$b['tunggu'] = $r['status'] === Stock_request_model::PENDING && $r['tahap'] === $step
				? '(menunggu persetujuan '.$step_labels[$step].')'
				: ($r['status'] === Stock_request_model::PENDING ? '(belum sampai tahap ini)' : '—');
			$b['ket'] = $step_labels[$step];
		}
		$blocks[] = $b;
	}
	?>
	<table style="width:100%; border-collapse:collapse;">
		<?php foreach (array_chunk($blocks, 3) as $row): ?>
			<tr>
				<?php foreach ($row as $b): ?>
					<td style="width:33.33%; vertical-align:top; text-align:center; padding:0 4px 14px;">
						<div><?= $b['judul'] ?></div>
						<?php if ( ! empty($b['tolak'])): ?>
							<div style="margin:6px auto 0; max-width:220px; border:1px solid #FFBEBD; background:#FFE8E8; color:#7A1623; padding:6px; text-align:left; font-size:10px;">
								<b>DITOLAK</b> oleh <?= html_escape($b['tolak']['oleh']) ?> (<?= html_escape($b['tolak']['role']) ?>), <?= $b['tolak']['waktu'] ?><br>
								Alasan: <?= nl2br(html_escape($b['tolak']['alasan'])) ?>
							</div>
						<?php elseif ( ! empty($b['nama'])): ?>
							<div style="height:62px;"><?php if ($b['img']): ?><img src="<?= $b['img'] ?>" alt="Tanda tangan <?= html_escape($b['nama']) ?>" style="display:inline-block; vertical-align:bottom; max-height:60px; max-width:100%;"><?php endif; ?></div>
							<div style="font-weight:bold; text-decoration:underline;"><?= html_escape($b['nama']) ?></div>
							<div style="font-size:9px; <?= $muted ?>"><?= html_escape($b['ket']) ?></div>
						<?php else: ?>
							<div style="height:62px;"></div>
							<div style="<?= $muted ?> font-style:italic; font-size:10px;"><?= $b['tunggu'] ?></div>
							<div style="font-size:9px; <?= $muted ?>"><?= html_escape($b['ket']) ?></div>
						<?php endif; ?>
					</td>
				<?php endforeach; ?>
				<?php for ($i = count($row); $i < 3; $i++): ?><td style="width:33.33%;"></td><?php endfor; ?>
			</tr>
		<?php endforeach; ?>
	</table>
	</div>
</div>
