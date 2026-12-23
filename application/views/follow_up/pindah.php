<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Pindahkan follow up BA nonaktif (Follow_up_pindah, migrasi 098). Tanpa $ba: $bas (inactive_bas). Dengan $ba: $plan (per toko:
 * store_id, nama_toko, nama_kota, terbuka, customer, pengganti, usul) dan $targets (BA aktif). Satu pilihan BA pengganti per toko.
 */
$name = function (array $p) { return $p['store_id'] ? $p['nama_toko'] : 'Tanpa toko'; };
?>

<?php if ( ! $ba): ?>
	<?= page_header('Pindahkan follow up', 'BA nonaktif tidak bisa mengirim follow up. Pilih BA pengganti di tiap toko: follow up terbuka pindah,
		dan follow up otomatis berikutnya untuk customer BA itu dibuat untuk penggantinya.') ?>
	<section class="<?= UI_CARD ?>">
		<?php if ( ! $bas): ?>
			<?= empty_state('Tidak ada BA nonaktif', 'BA yang dinonaktifkan di menu Pengguna muncul di sini bila punya follow up atau LogBook.', 'users') ?>
		<?php else: ?>
			<ul class="divide-y divide-line-100" data-fu-inactive-list>
				<?php foreach ($bas as $b): ?>
					<li class="flex flex-wrap items-center justify-between gap-3 px-5 py-4" data-fu-inactive="<?= (int) $b['id'] ?>">
						<div class="min-w-0">
							<p class="font-medium text-ink-900"><?= html_escape($b['nama_lengkap']) ?></p>
							<p class="text-sm text-ink-600"><?= angka($b['toko']) ?> toko ·
								<?php if ($b['terbuka']): ?><span class="font-medium text-amber-800" data-fu-inactive-open><?= angka($b['terbuka']) ?> follow up terbuka</span>
								<?php else: ?>tidak ada follow up terbuka<?php endif; ?>
								<?php if ($b['dipindah']): ?> · terakhir dipindahkan <?= tanggal_indo(substr($b['dipindah'], 0, 10)) ?><?php endif; ?></p>
						</div>
						<a href="<?= site_url('follow-up/pindah?ba='.(int) $b['id']) ?>" class="<?= $b['terbuka'] ? UI_BTN_PRIMARY : UI_BTN ?>">
							<?= $b['terbuka'] ? 'Pindahkan' : 'Atur pengganti' ?> <?= icon('arrow-right', 'h-4 w-4') ?></a>
					</li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>
	</section>
<?php return; endif; ?>

<?= page_header($ba['nama_lengkap'], 'BA nonaktif. Pilih BA pengganti per toko — follow up terbuka (direncanakan, terkirim, dibalas)
	di toko itu pindah, dan follow up otomatis berikutnya untuk customer yang terakhir dilayani di toko itu dibuat untuk penggantinya.') ?>

<form action="<?= site_url('follow-up/pindah/simpan') ?>" data-ajax-form novalidate data-fu-handover-form>
	<input type="hidden" name="ba" value="<?= (int) $ba['id'] ?>">
	<section class="<?= UI_CARD ?>">
		<?php if ( ! $plan): ?>
			<?= empty_state('Tidak ada yang perlu dipindahkan', 'BA ini tidak punya follow up terbuka maupun customer LogBook.', 'check-circle') ?>
		<?php else: ?>
			<ul class="divide-y divide-line-100">
				<?php foreach ($plan as $p): $sid = (int) $p['store_id']; ?>
					<li class="flex flex-col gap-3 px-5 py-4 md:flex-row md:items-center md:justify-between" data-fu-plan-store="<?= $sid ?>">
						<div class="min-w-0">
							<p class="font-medium text-ink-900"><?= html_escape($name($p)) ?>
								<?php if ($p['nama_kota']): ?><span class="text-sm font-normal text-ink-600">· <?= html_escape($p['nama_kota']) ?></span><?php endif; ?></p>
							<p class="text-sm text-ink-600"><span data-fu-plan-open><?= angka($p['terbuka']) ?> follow up terbuka</span> ·
								<?= angka($p['customer']) ?> customer terakhir dilayani di sini
								<?php if ($p['pengganti']): ?> · <span class="text-accent-strong" data-fu-plan-current>pengganti: <?= html_escape(isset($targets[$p['pengganti']])
									? $targets[$p['pengganti']]['nama_lengkap'] : 'BA nonaktif') ?></span><?php endif; ?></p>
						</div>
						<div class="w-full md:w-72" data-field>
							<label for="fu-ke-<?= $sid ?>" class="sr-only">BA pengganti — <?= html_escape($name($p)) ?></label>
							<select id="fu-ke-<?= $sid ?>" name="ke[<?= $sid ?>]" class="<?= UI_INPUT ?> mt-0">
								<option value="">— Lewati toko ini —</option>
								<?php foreach ($targets as $t): ?>
									<option value="<?= (int) $t['id'] ?>" <?= (int) $t['id'] === (int) $p['usul'] ? 'selected' : '' ?>><?= html_escape($t['nama_lengkap']) ?></option>
								<?php endforeach; ?>
							</select>
						</div>
					</li>
				<?php endforeach; ?>
			</ul>
			<div class="flex flex-wrap items-center justify-between gap-3 border-t border-line-200 px-5 py-4">
				<p class="text-sm text-ink-600">Usulan = BA aktif yang ditugaskan di toko itu. Riwayat pesan tetap tercatat atas nama BA lama.</p>
				<button type="submit" class="<?= UI_BTN_PRIMARY ?>"><?= icon('check', 'h-4 w-4') ?> Pindahkan</button>
			</div>
		<?php endif; ?>
	</section>
</form>
