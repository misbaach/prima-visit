<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Pengaturan → Kesehatan sistem (Pengaturan::kesehatan, Admin). Variabel: $cek (System_health_model::checks), $masalah (jumlah warn).
 * Menggantikan halaman Tugas harian (26 Des 2026). Hanya status & waktu — isi log dan backup tidak ditampilkan.
 */
$labels = array('ok' => 'Normal', 'warn' => 'Perlu dicek', 'off' => 'Tidak dipantau');
?>

<?= page_header('Kesehatan sistem', 'Tugas otomatis, backup, dan galat aplikasi — dicek setiap malam.') ?>

<div class="max-w-3xl space-y-4">
<section class="<?= UI_CARD ?>" aria-labelledby="kesehatan-title" data-health data-health-problems="<?= (int) $masalah ?>">
	<div class="flex flex-wrap items-center justify-between gap-2 border-b border-line-200 px-5 py-4">
		<h2 id="kesehatan-title" class="flex items-center gap-2 text-base font-semibold text-ink-900"><?= icon('shield', 'h-5 w-5 text-ink-500') ?> Kesehatan sistem</h2>
		<span class="flex items-center gap-2 text-sm text-ink-700"><?= $masalah ? $masalah.' hal' : '' ?> <?= status_badge($masalah ? 'Perlu dicek' : 'Normal') ?></span>
	</div>
	<ul class="divide-y divide-line-200 text-sm" role="list">
		<?php foreach ($cek as $c): ?>
			<li class="flex items-start gap-3 px-5 py-3" data-health-check="<?= $c['kunci'] ?>" data-health-status="<?= $c['status'] ?>">
				<?= icon($c['ikon'], 'mt-0.5 h-5 w-5 shrink-0 '.($c['status'] === 'warn' ? 'text-brand-pink-700' : 'text-ink-500')) ?>
				<div class="min-w-0 flex-1">
					<div class="flex flex-wrap items-center justify-between gap-x-2 gap-y-1">
						<span class="font-medium text-ink-900"><?= html_escape($c['judul']) ?></span>
						<?= status_badge($labels[$c['status']]) ?>
					</div>
					<p class="mt-0.5 break-words <?= $c['status'] === 'off' ? 'text-ink-600' : 'text-ink-700' ?>" data-health-text><?= html_escape($c['teks']) ?></p>
				</div>
			</li>
		<?php endforeach; ?>
	</ul>
	<p class="border-t border-line-200 px-5 py-3 text-xs text-ink-600"><span class="block max-w-xl">Setiap malam (Cron harian 00.05) pemeriksaan
		ini dijalankan otomatis. Bila ada yang perlu dicek, Admin aktif menerima email ringkas — sekali sehari untuk masalah yang sama.
		Log aplikasi lebih dari 30 hari dihapus otomatis. <b class="font-medium">Tidak dipantau</b> = tidak dipakai di mesin ini
		(mis. laptop tanpa backup foto). Penanganan: panduan operasional §5–6.</span></p>
</section>
</div>
