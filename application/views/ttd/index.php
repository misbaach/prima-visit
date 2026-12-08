<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Persetujuan Manager Retail tanpa login (Ttd::index). Halaman mandiri (tanpa layout aplikasi; tidak ada sesi login).
 * Variabel: $link (Approval_link_model::resolve: state, mr_nama, berlaku_sampai), $r (Stock_request_model::find), $surat (HTML surat, gambar ditanam),
 *           $result (NULL | ok, message, sisa), $max_pin, $input (isian sebelumnya bila gagal), $token,
 *           $lampiran (Stock_request_model::attachments), $periksa (MR tahap pertama — kota tanpa TL — wajib memeriksa lampiran),
 *           $audit (Tester_audit_model::for_request — riwayat tester di toko, kosong bila surat tanpa tester)
 */
$fmt  = function ($dt) { return tanggal_indo(substr($dt, 0, 10), 'short').' '.substr($dt, 11, 5); };
$done = $result && $result['ok'];
$states = array(
	'dipakai'     => array('check-circle', 'Link ini sudah dipakai', 'Keputusan untuk surat ini sudah tersimpan. Terima kasih.'),
	'kedaluwarsa' => array('clock', 'Link sudah kedaluwarsa', 'Link berlaku 48 jam. Minta link baru ke pengirim.'),
	'batal'       => array('x-circle', 'Link sudah tidak berlaku', 'Link ini diganti link yang lebih baru, atau PIN salah '.$max_pin.' kali. Minta link baru ke pengirim.'),
	'selesai'     => array('info', 'Surat sudah diproses', 'Surat ini sudah tidak menunggu persetujuan Manager Retail.'),
);
?>
<!DOCTYPE html>
<html lang="id" class="h-full">
<head>
	<meta charset="utf-8">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<meta name="robots" content="noindex, nofollow">
	<title>Persetujuan Surat <?= html_escape($r['nomor']) ?> · Prima Field</title>
	<link rel="preload" href="<?= base_url('assets/fonts/plus-jakarta-sans-latin-wght-normal.woff2') ?>" as="font" type="font/woff2" crossorigin>
	<link rel="stylesheet" href="<?= base_url('assets/css/app.css?v='.@filemtime(FCPATH.'assets/css/app.css')) ?>">
	<link rel="icon" href="data:image/svg+xml,%3Csvg xmlns=%27http://www.w3.org/2000/svg%27 viewBox=%270 0 32 32%27%3E%3Crect width=%2732%27 height=%2732%27 rx=%277%27 fill=%27%239A3038%27/%3E%3Ctext x=%2716%27 y=%2723%27 text-anchor=%27middle%27 font-family=%27Arial,sans-serif%27 font-size=%2720%27 font-weight=%27700%27 fill=%27white%27%3EP%3C/text%3E%3C/svg%3E">
	<meta name="theme-color" content="#F7F6F6">
</head>
<body class="min-h-full bg-paper font-sans text-ink-900 antialiased">
<main class="mx-auto max-w-3xl px-4 py-6 sm:py-10">
	<div class="mb-6 flex items-center gap-3">
		<span class="grid h-9 w-9 place-items-center rounded-md bg-accent text-base font-bold text-white" aria-hidden="true">PF</span>
		<p class="text-sm leading-tight"><span class="block font-semibold text-ink-900">Prima Field</span><span class="text-ink-600">Persetujuan surat tanpa login</span></p>
	</div>

	<h1 class="text-2xl font-semibold tracking-tight">Surat <?= html_escape($r['nomor']) ?></h1>
	<p class="mt-1 text-sm text-ink-600">Dari <?= html_escape($r['ba_nama']) ?> · <?= html_escape($r['nama_toko'].', '.$r['nama_kota']) ?> · untuk <?= html_escape($link['mr_nama']) ?> (Manager Retail)</p>

	<?php if ($done): ?>
		<section class="<?= UI_CARD ?> mt-6 flex items-start gap-3 p-5 <?= $result['message'] === Stock_request_model::APPROVED ? 'border-brand-mint-300' : 'border-brand-pink-300' ?>" role="status" data-ttd-result="<?= html_escape($result['message']) ?>">
			<?= icon($result['message'] === Stock_request_model::APPROVED ? 'check-circle' : 'x-circle', 'h-6 w-6 shrink-0 '.($result['message'] === Stock_request_model::APPROVED ? 'text-brand-mint-700' : 'text-brand-pink-700')) ?>
			<div>
				<p class="font-semibold">Surat <?= $result['message'] === Stock_request_model::APPROVED ? 'disetujui dengan tanda tangan Anda' : 'ditolak' ?>.</p>
				<p class="mt-1 text-sm text-ink-600"><?= $result['message'] === Stock_request_model::APPROVED ? ($result['selesai'] ? 'Semua tahap selesai.' : 'Surat lanjut ke '.html_escape(Request_approval_model::STEP_LABELS[$result['tahap_berikut']] ?? 'tahap berikutnya').'.') : html_escape($r['ba_nama']).' mendapat notifikasi beserta alasannya.' ?> Halaman ini boleh ditutup.</p>
			</div>
		</section>
	<?php elseif ($link['state'] !== 'aktif'): list($ic, $title, $text) = $states[$link['state']]; ?>
		<section class="<?= UI_CARD ?> mt-6 flex items-start gap-3 p-5" role="status" data-ttd-state="<?= $link['state'] ?>">
			<?= icon($ic, 'h-6 w-6 shrink-0 text-ink-500') ?>
			<div><p class="font-semibold"><?= $title ?></p><p class="mt-1 text-sm text-ink-600"><?= $text ?></p></div>
		</section>
	<?php else: ?>
		<!-- Keputusan: PIN + Setujui / Tolak -->
		<?= form_open(uri_string(), array('class' => UI_CARD.' mt-6 p-5', 'data-ttd-form' => '', 'novalidate' => '')) ?>
			<?php if ($result): ?>
				<p class="mb-4 flex items-start gap-2 rounded-md border border-red-700/40 bg-red-50 p-3 text-sm font-medium text-red-800" role="alert" data-ttd-error><?= icon('x-circle', 'mt-0.5 h-4 w-4 shrink-0') ?><span><?= html_escape($result['message']) ?></span></p>
			<?php endif; ?>
			<p class="text-sm text-ink-600">Periksa isi surat di bawah, lalu masukkan PIN TTD Anda. Link berlaku sampai <b class="font-medium text-ink-900"><?= $fmt($link['berlaku_sampai']) ?></b> dan hanya sekali pakai.</p>
			<?php if ($lampiran): ?>
				<div class="mt-4 flex flex-wrap gap-3" data-ttd-lampiran>
					<?php foreach ($lampiran as $l): $src = site_url('ttd/'.$token.'/lampiran/'.$l['jenis']); ?>
						<a href="<?= $src ?>" target="_blank" rel="noopener noreferrer" class="block w-24"><img src="<?= $src ?>" alt="<?= html_escape($l['judul']) ?>" class="h-28 w-24 rounded-md border border-line-200 bg-line-100 object-cover"><span class="mt-1 block text-xs font-medium leading-tight text-ink-700"><?= html_escape($l['judul']) ?></span></a>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>
			<?php if ($audit): ?><?php $this->load->view('permohonan/_tester_audit', array('audit' => $audit, 'class' => 'mt-4')); ?><?php endif; ?>
			<?php if ($periksa): ?>
				<label class="mt-4 flex cursor-pointer items-start gap-3 rounded-lg border border-line-200 bg-paper p-3 text-sm text-ink-700">
					<input type="checkbox" name="lampiran_ok" value="1" class="mt-0.5 h-5 w-5 shrink-0" data-ttd-periksa>
					<span>Lampiran sudah saya periksa dan sesuai dengan isi surat ini (wajib untuk menyetujui — kota ini belum punya Team Leader).</span>
				</label>
			<?php endif; ?>
			<?php if ($r['status'] === Stock_request_model::PENDING && Request_shipping_model::required($r, array('keputusan' => Stock_request_model::APPROVED))) $this->load->view('permohonan/_cara_kirim', array('prefix' => 'ttd', 'input' => $input)); // Tester & Sample: wajib bila menyetujui ?>
			<label for="ttd-pin" class="<?= UI_LABEL ?> mt-4">PIN TTD <span class="text-red-600">*</span></label>
			<input id="ttd-pin" name="pin" type="password" inputmode="numeric" pattern="\d{4,6}" minlength="4" maxlength="6" required autocomplete="one-time-code" class="<?= UI_INPUT ?> max-w-[12rem] tracking-[0.4em]">
			<label for="ttd-alasan" class="<?= UI_LABEL ?> mt-4">Alasan penolakan <span class="text-xs font-normal text-ink-600">(wajib bila menolak)</span></label>
			<textarea id="ttd-alasan" name="alasan" rows="2" maxlength="1000" class="<?= UI_INPUT ?>" placeholder="Mis. stok gudang sedang kosong, ajukan lagi bulan depan."><?= html_escape((string) $input['alasan']) ?></textarea>
			<div class="mt-5 grid grid-cols-2 gap-2 sm:flex sm:justify-end">
				<button type="submit" name="keputusan" value="Ditolak" class="<?= UI_BTN_DANGER_OUTLINE ?>"><?= icon('x-circle', 'h-4 w-4') ?> Tolak</button>
				<button type="submit" name="keputusan" value="Disetujui" class="<?= UI_BTN_PRIMARY ?>"><?= icon('check-circle', 'h-4 w-4') ?> Setujui &amp; Tanda Tangani</button>
			</div>
		<?= form_close() ?>
	<?php endif; ?>

	<section class="<?= UI_CARD ?> mt-6 overflow-x-auto p-4 sm:p-8" aria-label="Isi surat" data-surat><?= $surat ?></section>
	<p class="mt-6 text-center text-xs text-ink-500">© <?= date('Y') ?> Primaderma · Prima Field. Jangan teruskan link ini ke orang lain.</p>
</main>
<?= page_script('ttd-kirim') ?>
</body>
</html>
