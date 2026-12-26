<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Kepala Pembeli Online: kapan pesanan online terakhir disinkron + tombol Sinkron sekarang (izin pdc.sync; POST pdc/online/sinkron,
 * 26 Des 2026). Variabel: $sync (Jubelio_sync_model::health), $can_sync, $can_settings (tautan ke Pengaturan → Sinkronisasi).
 */
$last   = $sync['terakhir'];
$failed = $last && $last['status'] === 'gagal';
$when   = function ($t) { return waktu_lalu($t).' ('.tanggal_indo($t, 'short').', '.date('H.i', strtotime($t)).')'; };
?>
<div class="flex flex-wrap items-center gap-x-3 gap-y-2" data-online-sync-bar>
	<p class="text-sm <?= $failed ? 'text-red-700' : 'text-ink-600' ?>" data-online-last="<?= $last ? $last['status'] : 'belum' ?>">
		<?php if ( ! $last): ?>Belum pernah sinkron
		<?php elseif ($failed): ?><?= icon('warning', 'mr-1 inline h-4 w-4 align-[-3px]') ?>Sinkron gagal <?= $when($last['selesai']) ?>
			<?php if ($can_settings): ?>· <a href="<?= site_url('pdc/pengaturan/sinkronisasi') ?>" class="font-medium underline underline-offset-2 hover:text-red-900">Lihat detail</a><?php endif; ?>
		<?php else: ?>Sinkron terakhir <?= $when($last['selesai']) ?>
		<?php endif; ?></p>
	<?php if ($can_sync): ?>
		<form action="<?= site_url('pdc/online/sinkron') ?>" data-ajax-form data-reset="false" novalidate data-online-sync-form>
			<button type="submit" class="<?= UI_BTN ?>"><?= icon('refresh', 'h-4 w-4') ?> Sinkron sekarang</button>
		</form>
	<?php endif; ?>
</div>
