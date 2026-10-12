<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Kartu kunjungan hari ini (BA) — dipakai di Dashboard BA & halaman Kunjungan.
 * Variabel: $visit (lihat MY_Controller::_visit_card_data)
 *
 * Elemen lain di halaman bisa ikut bereaksi terhadap status kunjungan lewat atribut
 * data-show-when="Belum Mulai,Berjalan,Selesai". Status berasal dari server (tabel visits).
 */
?>
<?php if ( ! $visit['ada']): ?>
	<section class="<?= UI_CARD ?> p-6 text-center">
		<span class="mx-auto block w-fit text-ink-500" aria-hidden="true"><?= icon('calendar', 'h-6 w-6') ?></span>
		<p class="mt-2 font-semibold text-ink-900"><?= $visit['libur'] ? 'Hari ini libur — '.html_escape($visit['libur']) : 'Tidak ada jadwal kunjungan hari ini' ?></p>
		<p class="mt-1 text-sm text-ink-600">Cek jadwal berikutnya di bawah, atau hubungi Team Leader bila jadwal tidak sesuai.</p>
	</section>
<?php else:
	$steps = array(1 => 'Check-in', 2 => 'Isi LogBook', 3 => 'Check-out'); ?>
	<section class="overflow-hidden <?= UI_CARD ?>" data-visit
		data-status="<?= html_escape($visit['status'] === 'Ditutup Otomatis' ? 'Selesai' : $visit['status']) ?>"
		>
		<div class="border-b border-brand-pink-200 bg-brand-pink-50 px-5 py-5">
			<div class="flex items-start justify-between gap-3">
				<div class="min-w-0">
					<p class="text-xs font-semibold uppercase tracking-wider text-brand-pink-800">Kunjungan hari ini · <?= html_escape($visit['retailer']) ?></p>
					<h2 class="mt-1 font-display text-2xl font-semibold text-ink-900"><?= html_escape($visit['toko']) ?></h2>
					<p class="mt-1 flex items-start gap-1.5 text-sm text-ink-700">
						<?= icon('map-pin', 'mt-0.5 h-4 w-4 shrink-0') ?>
						<span><?= html_escape($visit['alamat']) ?> · <?= html_escape($visit['kota']) ?></span>
					</p>
				</div>
				<div class="shrink-0" data-status-badge><?= status_badge($visit['status']) ?></div>
			</div>
		</div>

		<div class="p-5">
			<ol class="grid grid-cols-3 gap-2" aria-label="Langkah kunjungan">
				<?php foreach ($steps as $n => $label): ?>
					<li class="flex flex-col items-center gap-1.5 text-center" data-step="<?= $n ?>">
						<span class="grid h-8 w-8 place-items-center rounded-full border-2 border-line-200 text-sm font-semibold text-ink-500" data-step-dot><?= $n ?></span>
						<span class="text-xs font-medium text-ink-500" data-step-label><?= $label ?></span>
					</li>
				<?php endforeach; ?>
			</ol>

			<dl class="mt-5 grid grid-cols-2 gap-3 text-sm">
				<div class="rounded-lg bg-paper p-3">
					<dt class="text-xs text-ink-600">Check-in</dt>
					<dd class="mt-0.5 text-lg font-semibold text-ink-900 tabular" data-checkin><?= $visit['check_in'] ?: '—' ?></dd>
				</div>
				<div class="rounded-lg bg-paper p-3">
					<dt class="text-xs text-ink-600">Check-out</dt>
					<dd class="mt-0.5 text-lg font-semibold text-ink-900 tabular" data-checkout><?= $visit['check_out'] ?: '—' ?></dd>
				</div>
			</dl>

			<div class="mt-4" data-show-when="Belum Mulai,Berjalan">
				<label for="jam-absen" class="<?= UI_LABEL ?>">Jam absen eksternal <span class="font-normal text-ink-600">(opsional)</span></label>
				<input id="jam-absen" type="time" value="<?= html_escape($visit['absen']) ?>" class="<?= UI_INPUT ?> sm:w-48" data-absen>
				<p class="mt-1 text-xs text-ink-600">Isi sesuai jam pada mesin/aplikasi absensi toko.</p>
			</div>

			<div class="mt-5" data-show-when="Belum Mulai">
				<button type="button" class="flex w-full items-center justify-center gap-2 rounded-lg bg-accent px-4 py-3.5 text-base font-semibold text-white  hover:bg-accent-strong active:bg-brand-pink-800" data-action="checkin">
					<?= icon('play', 'h-5 w-5') ?> Mulai Kunjungan
				</button>
			</div>

			<div class="mt-5 grid grid-cols-1 gap-3 sm:grid-cols-2" data-show-when="Berjalan">
				<a href="<?= site_url('logbook/tambah') ?>" class="flex items-center justify-center gap-2 rounded-lg bg-accent px-4 py-3.5 text-base font-semibold text-white  hover:bg-accent-strong active:bg-brand-pink-800">
					<?= icon('plus', 'h-5 w-5') ?> Tambah LogBook
				</a>
				<button type="button" class="flex items-center justify-center gap-2 rounded-lg border border-line-300 bg-white px-4 py-3.5 text-base font-semibold text-ink-700 hover:bg-paper" data-action="ask-checkout">
					<?= icon('stop', 'h-5 w-5') ?> Selesai Kunjungan
				</button>
			</div>

			<div class="mt-4 hidden rounded-lg border border-brand-peach-200 bg-brand-peach-50 p-4" data-confirm-checkout>
				<div class="flex gap-3">
					<?= icon('warning', 'h-5 w-5 shrink-0 text-brand-peach-700') ?>
					<div class="text-sm">
						<p class="font-medium text-brand-peach-900">Akhiri kunjungan sekarang?</p>
						<p class="mt-0.5 text-brand-peach-800">Setelah check-out, LogBook untuk kunjungan ini tidak bisa ditambah lagi.</p>
						<div class="mt-3 flex gap-2">
							<button type="button" class="rounded-lg bg-brand-peach-700 px-3 py-2 text-sm font-medium text-white hover:bg-brand-peach-800" data-action="checkout">Ya, check-out</button>
							<button type="button" class="rounded-lg border border-brand-peach-300 bg-white px-3 py-2 text-sm font-medium text-brand-peach-800 hover:bg-brand-peach-100" data-action="cancel-checkout">Batal</button>
						</div>
					</div>
				</div>
			</div>

			<div class="mt-5 flex items-center gap-3 rounded-lg bg-brand-mint-50 p-4 text-sm text-brand-mint-800" data-show-when="Selesai">
				<?= icon('check-circle', 'h-6 w-6 shrink-0 text-brand-mint-700') ?>
				<p>Kunjungan selesai. Terima kasih! Semua LogBook hari ini sudah tersimpan.</p>
			</div>
		</div>
	</section>

	<template data-badge="Belum Mulai"><?= status_badge('Belum Mulai') ?></template>
	<template data-badge="Berjalan"><?= status_badge('Berjalan') ?></template>
	<template data-badge="Selesai"><?= status_badge('Selesai') ?></template>

	<?= page_script('visit-card') ?>
<?php endif; ?>
