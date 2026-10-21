<?php defined('BASEPATH') OR exit('No direct script access allowed'); ?>

<?= page_header('Kunjungan Hari Ini', tanggal_indo($today).' · Check-in → isi LogBook → check-out') ?>

<div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
	<div class="space-y-6 lg:col-span-2">
		<?php $this->load->view('partials/visit_card', array('visit' => $visit)); ?>

		<!-- Timeline aktivitas -->
		<?php if ($visit['ada']): ?>
		<section class="<?= UI_CARD ?>">
			<div class="flex items-center justify-between gap-3 border-b border-line-200 px-5 py-4">
				<div>
					<h2 class="text-base font-semibold text-ink-900">Aktivitas Kunjungan</h2>
					<p class="text-sm text-ink-600"><?= count($logbooks) ?> customer dilayani</p>
				</div>
				<a href="<?= site_url('logbook/tambah') ?>" class="<?= UI_BTN_PRIMARY ?>" data-show-when="Berjalan"><?= icon('plus', 'h-4 w-4') ?> Tambah LogBook</a>
			</div>
			<ol class="relative px-5 py-5">
				<?php if ($visit['check_in']): ?>
					<li class="relative flex gap-4 pb-6">
						<span class="absolute left-[15px] top-8 h-full w-px bg-line-200" aria-hidden="true"></span>
						<span class="relative grid h-8 w-8 shrink-0 place-items-center rounded-full bg-brand-mint-50 text-brand-mint-700 ring-4 ring-white"><?= icon('play', 'h-4 w-4') ?></span>
						<div class="pt-1 text-sm">
							<p class="font-medium text-ink-900">Check-in di <?= html_escape($visit['toko']) ?></p>
							<p class="text-ink-600 tabular"><?= $visit['check_in'] ?><?= $visit['absen'] ? ' · absen eksternal '.$visit['absen'] : '' ?></p>
						</div>
					</li>
				<?php endif; ?>
				<?php foreach ($logbooks as $lb): ?>
					<li class="relative flex gap-4 pb-6">
						<span class="absolute left-[15px] top-8 h-full w-px bg-line-200" aria-hidden="true"></span>
						<span class="relative grid h-8 w-8 shrink-0 place-items-center rounded-full bg-brand-pink-50 text-accent ring-4 ring-white"><?= icon('user', 'h-4 w-4') ?></span>
						<div class="min-w-0 flex-1 pt-1 text-sm">
							<p class="font-medium text-ink-900"><?= html_escape($lb['nama_customer']) ?> <span class="font-normal text-ink-500">· <?= $lb['jam_kunjungan'] ?></span></p>
							<p class="mt-0.5 text-ink-600"><?= html_escape($lb['topik_edukasi']) ?></p>
							<div class="mt-1.5 flex flex-wrap gap-1.5">
								<?php foreach ($lb['ringkas'] as $r): ?><span class="rounded bg-line-100 px-1.5 py-0.5 text-xs text-ink-600"><?= $r ?></span><?php endforeach; ?>
							</div>
						</div>
					</li>
				<?php endforeach; ?>
				<li class="flex gap-4">
					<span class="grid h-8 w-8 shrink-0 place-items-center rounded-full border-2 border-dashed border-line-300 text-ink-500"><?= icon('stop', 'h-4 w-4') ?></span>
					<p class="pt-1.5 text-sm text-ink-600" data-show-when="Belum Mulai,Berjalan">Check-out saat kunjungan selesai. Bila lupa, sistem menutup otomatis keesokan hari.</p>
					<p class="hidden pt-1.5 text-sm font-medium text-ink-900" data-show-when="Selesai">Kunjungan ditutup.</p>
				</li>
			</ol>
		</section>
		<?php endif; ?>
	</div>

	<aside class="space-y-6">
		<section class="<?= UI_CARD ?> p-5">
			<h2 class="text-base font-semibold text-ink-900">Panduan singkat</h2>
			<ol class="mt-3 space-y-3 text-sm text-ink-600">
				<li class="flex gap-3"><span class="grid h-6 w-6 shrink-0 place-items-center rounded-full bg-brand-pink-50 text-xs font-semibold text-accent-strong">1</span><span>Tekan <b class="font-medium text-ink-900">Mulai Kunjungan</b> begitu tiba di toko.</span></li>
				<li class="flex gap-3"><span class="grid h-6 w-6 shrink-0 place-items-center rounded-full bg-brand-pink-50 text-xs font-semibold text-accent-strong">2</span><span>Isi LogBook untuk setiap customer. Sample otomatis memotong stok.</span></li>
				<li class="flex gap-3"><span class="grid h-6 w-6 shrink-0 place-items-center rounded-full bg-brand-pink-50 text-xs font-semibold text-accent-strong">3</span><span>Tekan <b class="font-medium text-ink-900">Selesai Kunjungan</b> sebelum pulang.</span></li>
			</ol>
		</section>

		<section class="<?= UI_CARD ?>">
			<div class="flex items-center justify-between border-b border-line-200 px-5 py-4">
				<h2 class="text-base font-semibold text-ink-900">Kunjungan Sebelumnya</h2>
				<a href="<?= site_url('riwayat/kunjungan') ?>" class="-my-2 inline-flex min-h-11 items-center px-2 text-sm font-medium text-accent-strong hover:text-brand-pink-800">Semua</a>
			</div>
			<ul class="divide-y divide-line-100">
				<?php foreach ($recent as $v): ?>
					<li class="px-5 py-3 text-sm">
						<div class="flex items-center justify-between gap-2">
							<p class="truncate font-medium text-ink-900"><?= html_escape($v['toko']) ?></p>
							<?= status_badge($v['status']) ?>
						</div>
						<p class="mt-0.5 text-xs text-ink-600 tabular"><?= tanggal_indo($v['tanggal'], 'day') ?>, <?= tanggal_indo($v['tanggal'], 'short') ?> · <?= $v['waktu_check_in'] ?>–<?= $v['waktu_check_out'] ?> · <?= $v['logbook_count'] ?> LogBook</p>
					</li>
				<?php endforeach; ?>
			</ul>
		</section>
	</aside>
</div>
