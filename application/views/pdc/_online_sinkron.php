<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Status sinkron pesanan online + tombol Sinkron sekarang (izin pdc.sync; POST pdc/online/sinkron, 26 Des 2026), di kepala
 * Pembeli Online. Titik: hijau = sehat, kuning = terlambat (Jubelio_sync_model::STALE_HOURS), merah = gagal.
 * Variabel: $sync (Jubelio_sync_model::health), $can_sync, $can_settings (tautan ke Pengaturan → Sinkronisasi).
 */
$last   = $sync['terakhir'];
$failed = $last && $last['status'] === 'gagal';
$tone   = $failed ? array('bg-red-600', 'text-red-700') : ($sync['ok'] ? array('bg-brand-mint-600', 'text-ink-600') : array('bg-amber-500', 'text-amber-800'));
// teks sehat & jam lengkap hanya di layar sangat lebar agar kepala tetap satu baris di laptop; gagal / terlambat selalu tampil
$quiet  = $last && ! $failed && $sync['ok'];
$when   = function ($t) {
	return waktu_lalu($t).'<span class="hidden 2xl:inline"> ('.tanggal_indo($t, 'short').', '.date('H.i', strtotime($t)).')</span>';
};
?>
<div class="flex flex-wrap items-center gap-x-3 gap-y-2" data-online-sync-bar>
	<p class="flex items-center gap-2 whitespace-nowrap text-sm <?= $tone[1] ?>" data-online-last="<?= $last ? $last['status'] : 'belum' ?>"
		<?= $quiet ? 'title="Sinkron '.waktu_lalu($last['selesai']).'"' : '' ?>>
		<span class="h-2 w-2 shrink-0 rounded-full <?= $tone[0] ?>" aria-hidden="true"></span>
		<span class="<?= $quiet ? 'sr-only 2xl:not-sr-only' : '' ?>"><?php if ( ! $last): ?>Belum pernah sinkron
		<?php elseif ($failed): ?>Sinkron gagal <?= $when($last['selesai']) ?>
			<?php if ($can_settings): ?>· <a href="<?= site_url('pdc/pengaturan/sinkronisasi') ?>" class="font-medium underline underline-offset-2 hover:text-red-900">Lihat detail</a><?php endif; ?>
		<?php else: ?>Sinkron <?= $when($last['selesai']) ?>
		<?php endif; ?></span></p>
	<?php if ($can_sync): ?>
		<form action="<?= site_url('pdc/online/sinkron') ?>" data-ajax-form data-reset="false" novalidate data-online-sync-form>
			<button type="submit" class="<?= UI_BTN ?>"><?= icon('refresh', 'h-4 w-4') ?> Sinkron<span class="hidden 2xl:inline"> sekarang</span></button>
		</form>
	<?php endif; ?>
</div>
