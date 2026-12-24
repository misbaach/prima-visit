<?php defined('BASEPATH') OR exit('No direct script access allowed');
/** Pengaturan → Sinkron data pabrik (Pengaturan::pabrik, Admin). Variabel: $pabrik (Ufi_sync_model::last_runs) */
?>

<?= page_header('Sinkron data pabrik', 'Toko & akun karyawan dari sistem pabrik, otomatis setiap jam.') ?>

<div class="max-w-3xl">
<!-- Sinkron data pabrik (Cron::ufi per jam + tombol): status terakhir tiap jenis -->
<section class="<?= UI_CARD ?>" aria-labelledby="pabrik-title" data-factory-sync>
	<div class="flex flex-wrap items-center justify-between gap-2 border-b border-line-200 px-5 py-4">
		<h2 id="pabrik-title" class="flex items-center gap-2 text-base font-semibold text-ink-900"><?= icon('refresh', 'h-5 w-5 text-ink-500') ?> Sinkron data pabrik</h2>
		<form action="<?= site_url('pengaturan/sinkron_pabrik') ?>" data-ajax-form data-reset="false" novalidate data-factory-sync-form>
			<button type="submit" class="<?= UI_BTN ?>"><?= icon('refresh', 'h-4 w-4') ?> Sinkron sekarang</button>
		</form>
	</div>
	<ul class="divide-y divide-line-200 text-sm" role="list">
		<?php foreach (Ufi_sync_model::JENIS as $jenis => $label): $run = isset($pabrik[$jenis]) ? $pabrik[$jenis] : NULL; $aktif = in_array($jenis, Ufi_sync_model::active(), TRUE); ?>
			<li class="px-5 py-3" data-factory-run="<?= $jenis ?>">
				<div class="flex flex-wrap items-center justify-between gap-2">
					<span class="font-medium text-ink-900"><?= $label ?></span>
					<?php $st = ! $aktif ? array('menyusul', 'Menyusul') : ( ! $run ? array('belum', 'Belum pernah')
						: ($run['status'] === 'gagal' ? array('gagal', 'Gagal') : array('berhasil', 'Berhasil'))); ?>
					<span data-factory-status="<?= $st[0] ?>"><?= status_badge($st[1]) ?></span>
				</div>
				<?php if ($run): ?>
					<p class="mt-1 text-xs text-ink-600"><?= tanggal_indo($run['selesai']).' '.date('H.i', strtotime($run['selesai'])).' ('.waktu_lalu($run['selesai']).')' ?></p>
					<p class="mt-1 text-ink-700" data-factory-summary><?= html_escape($run['ringkasan']) ?></p>
				<?php endif; ?>
			</li>
		<?php endforeach; ?>
	</ul>
	<p class="border-t border-line-200 px-5 py-3 text-xs text-ink-600"><span class="block max-w-xl">Toko & akun karyawan mengikuti sistem pabrik (nama, kota toko, alamat, peran, status aktif); retailer toko serta kota tugas BA/TL tetap diatur di Prima Field. Akun baru dibuat dengan kata sandi acak — bagikan lewat Pengguna → Reset sandi. Berjalan otomatis setiap jam lewat Cron cPanel — lihat panduan operasional.</span></p>
</section>
</div>
