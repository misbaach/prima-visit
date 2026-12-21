<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Pengaturan → Sinkronisasi (Pdc_template::sinkronisasi — izin pdc.settings; di dalam views/pdc/pengaturan.php): kartu sinkron
 * Jubelio (views/pdc/_jubelio_sync.php — $jubelio, $can_sync) + ringkasan tautan penjual Jubelio ↔ akun ($sellers: semua, tertaut).
 */
?>

<div class="mb-4 min-w-0">
	<h2 class="text-lg font-semibold text-ink-900">Sinkronisasi</h2>
	<p class="max-w-3xl text-sm text-ink-600">Transaksi kasir Primaderma Center ditarik dari Jubelio setiap jam; setiap sinkron juga membuat
		follow up otomatis dari belanja baru.</p>
</div>

<div class="space-y-6">
	<?php $this->load->view('pdc/_jubelio_sync'); ?>

	<section class="<?= UI_CARD ?> flex flex-wrap items-center justify-between gap-3 px-5 py-4" data-settings-sellers>
		<div class="min-w-0">
			<h3 class="flex items-center gap-2 text-base font-semibold text-ink-900"><?= icon('users', 'h-5 w-5 text-ink-500') ?> Penjual Jubelio</h3>
			<p class="max-w-3xl text-sm text-ink-600">Tautkan penjual/kasir Jubelio ke akun BA agar follow up otomatis masuk ke
				<b class="font-medium text-ink-800">Milik saya</b> dan <code class="font-mono text-ink-800">{nama_ba}</code> berisi nama BA itu.
				<span class="font-medium tabular text-ink-800" data-sellers-count><?= angka($sellers['tertaut']) ?> dari <?= angka($sellers['semua']) ?> penjual</span>
				sudah ditautkan.</p>
		</div>
		<a href="<?= site_url('pdc/penjual') ?>" class="<?= UI_BTN ?>" data-sellers-open><?= icon('users', 'h-4 w-4') ?> Atur penjual</a>
	</section>
</div>
