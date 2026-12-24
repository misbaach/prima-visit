<?php defined('BASEPATH') OR exit('No direct script access allowed');
/** Pengaturan → Tugas harian (Pengaturan::harian, Admin). Variabel: $harian (terakhir, telat — Setting_model) */
?>

<?= page_header('Tugas harian (Cron)', 'Pekerjaan otomatis setiap malam.') ?>

<div class="max-w-3xl">
<!-- Tugas harian (Cron::harian): tutup kunjungan TL yang lupa check-out & cek stok -->
<section class="<?= UI_CARD ?>" aria-labelledby="harian-title" data-daily-run>
	<div class="flex flex-wrap items-center justify-between gap-2 border-b border-line-200 px-5 py-4">
		<h2 id="harian-title" class="flex items-center gap-2 text-base font-semibold text-ink-900"><?= icon('clock', 'h-5 w-5 text-ink-500') ?> Tugas harian (Cron)</h2>
		<span data-daily-status="<?= $harian['telat'] ? 'telat' : 'aktif' ?>"><?= status_badge($harian['telat'] ? ($harian['terakhir'] ? 'Terlambat' : 'Belum berjalan') : 'Berjalan') ?></span>
	</div>
	<div class="space-y-2 p-5 text-sm text-ink-700">
		<p>Terakhir berjalan: <b class="font-medium text-ink-900" data-daily-last><?= $harian['terakhir'] ? tanggal_indo($harian['terakhir']).' '.date('H.i', strtotime($harian['terakhir'])).' ('.waktu_lalu($harian['terakhir']).')' : 'belum pernah' ?></b></p>
		<p class="text-ink-600">Menutup kunjungan Team Leader yang lupa check-out (jam tutup 23.59) dan mencatat stok menipis. Dipasang sebagai Cron cPanel setiap hari pukul 00.05 — lihat panduan operasional.</p>
	</div>
</section>
</div>
