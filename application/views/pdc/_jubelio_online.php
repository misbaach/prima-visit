<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Kartu sinkron pesanan online Shopee & Tokopedia (Pengaturan → Sinkronisasi; migrasi 110). Variabel: $online
 * (Jubelio_online_sync_model::status), $can_sync (izin pdc.sync: tombol Sinkron sekarang → pdc/online/sinkron, 26 Des 2026).
 * Berjalan di Cron jubelio setelah sinkron POS berhasil, atau lewat tombol (cek perusahaan Jubelio sendiri). Kesehatan seperti
 * POS: merah bila sukses terakhir > 3 jam lalu atau 3 kali gagal berturut-turut. Hanya angka (tanpa data pembeli).
 */
$ol   = $online; $last = $ol['runs'] ? $ol['runs'][0] : NULL;
$day_year = function ($d) { return tanggal_indo($d, 'short').' '.date('Y', strtotime($d)); };
$history = $ol['riwayat'] === NULL ? 'Belum mulai' : ($ol['riwayat'] <= $ol['mulai'].' 00:00:00' ? $day_year($ol['mulai'])
	: $day_year(substr($ol['riwayat'], 0, 10)).'<span class="mt-0.5 block text-xs font-normal text-ink-600">sedang ditarik sampai '
	.$day_year($ol['mulai']).'</span>');
$per = $ol['per_platform'] + array('shopee' => 0, 'tokopedia' => 0);
$h = $ol['sehat']; $sick = $h['pantau'] && ! $h['ok'];
$stats = array(
	array('Pesanan online tersimpan', angka($ol['order']).'<span class="mt-0.5 block text-xs font-normal text-ink-600">Shopee '
		.angka($per['shopee']).' · Tokopedia '.angka($per['tokopedia']).'</span>', 'data-online-orders'),
	array('Pembeli online', angka($ol['pembeli']), 'data-online-buyers'),
	array('Pesanan terakhir', $ol['terakhir'] ? tanggal_indo($ol['terakhir'], 'short').', '.date('H.i', strtotime($ol['terakhir'])) : '—', ''),
	array('Data tersedia sejak', $history, 'data-online-history'),
);
$summary = 'flex min-h-11 cursor-pointer list-none items-center gap-2 px-5 text-sm font-medium mouse:lg:min-h-10 [&::-webkit-details-marker]:hidden';
?>
<section class="<?= UI_CARD ?><?= $sick ? ' border-red-300' : '' ?>" aria-labelledby="pdc-online-title" data-online-sync
	data-online-health="<?= ! $h['pantau'] ? 'belum' : ($sick ? 'bermasalah' : 'sehat') ?>">
	<div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2 border-b border-line-200 px-5 py-4">
		<h2 id="pdc-online-title" class="flex items-center gap-2 text-base font-semibold text-ink-900">
			<?= icon('refresh', 'h-5 w-5 text-ink-500') ?> Pesanan online dari Jubelio</h2>
		<div class="flex flex-wrap items-center gap-3">
			<span class="text-sm text-ink-600">Shopee &amp; Tokopedia · otomatis setiap jam</span>
			<?php if ($can_sync): ?>
				<form action="<?= site_url('pdc/online/sinkron') ?>" data-ajax-form data-reset="false" novalidate data-online-sync-form>
					<button type="submit" class="<?= UI_BTN ?>"><?= icon('refresh', 'h-4 w-4') ?> Sinkron sekarang</button>
				</form>
			<?php endif; ?>
		</div>
	</div>

	<div class="space-y-4 p-5">
		<?php if ($sick): ?>
			<div class="flex gap-2 rounded-md border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert" data-online-alert>
				<?= icon('warning', 'mt-0.5 h-4 w-4 shrink-0') ?>
				<p><b class="font-semibold">Sinkron pesanan online bermasalah:</b>
					<?= $h['gagal'] >= Jubelio_sync_model::FAIL_STREAK ? 'gagal '.$h['gagal'].' kali berturut-turut'
						: ($h['sejak'] ? 'terakhir berhasil '.waktu_lalu($h['sejak']) : 'belum pernah berhasil') ?>
					— pesanan online baru belum masuk. Sinkron ini hanya berjalan setelah sinkron POS di atas berhasil; baca pesan di bawah.</p>
			</div>
		<?php endif; ?>

		<?php if ($last): $failed = $last['status'] === 'gagal'; ?>
			<div class="flex gap-2 rounded-md border px-4 py-3 text-sm <?= $failed ? 'border-red-200 bg-red-50 text-red-800' : 'border-brand-mint-200 bg-brand-mint-50 text-brand-mint-900' ?>"
				data-online-status="<?= $last['status'] ?>">
				<?= icon($failed ? 'x-circle' : 'check-circle', 'mt-0.5 h-4 w-4 shrink-0') ?>
				<p><b class="font-semibold">Sinkron <?= $failed ? 'gagal' : 'berhasil' ?></b>
					<?= waktu_lalu($last['selesai']).' ('.$day_year($last['selesai']).', '.date('H.i', strtotime($last['selesai'])).').' ?>
					<span data-online-summary><?= html_escape($last['ringkasan']) ?></span></p>
			</div>
		<?php else: ?>
			<p class="rounded-md border border-line-200 bg-paper px-4 py-3 text-sm text-ink-600" data-online-status="belum">
				Belum pernah sinkron — mulai berjalan pada Cron Jubelio berikutnya.</p>
		<?php endif; ?>

		<dl class="grid grid-cols-2 gap-3 lg:grid-cols-4">
			<?php foreach ($stats as $s): ?>
				<div class="rounded-md border border-line-200 px-4 py-3">
					<dt class="text-xs text-ink-600"><?= $s[0] ?></dt>
					<dd class="mt-1 text-lg font-semibold tabular text-ink-900"<?= $s[2] ? ' '.$s[2] : '' ?>><?= $s[1] ?></dd>
				</div>
			<?php endforeach; ?>
		</dl>
	</div>

	<details class="group border-t border-line-200" data-online-help>
		<summary class="<?= $summary ?> text-ink-700 hover:text-ink-900">
			<?= icon('chevron-right', 'h-4 w-4 shrink-0 transition-transform group-open:rotate-90') ?> Cara kerja sinkronisasi</summary>
		<ul class="list-disc space-y-1 px-5 pb-4 pl-11 text-sm text-ink-700">
			<li>Hanya pesanan selesai dari toko: <?= html_escape(implode(', ', $ol['toko'])) ?>.</li>
			<li>Pembeli dikenali dari ID pembeli marketplace; nomor HP & alamat lengkap tidak disimpan (tersamar oleh marketplace).</li>
			<li>Nilai belanja = nilai barang setelah diskon, tanpa ongkos kirim.</li>
			<li>Riwayat lama ditarik bertahap (paling banyak <?= angka(Jubelio_online_sync_model::MAX_DETAILS) ?> pesanan per jam) sampai
				<?= $day_year($ol['mulai']) ?>.</li>
			<?php if ($can_sync): ?>
				<li>Tombol <b class="font-semibold">Sinkron sekarang</b> (juga di Pembeli Online) membaca paling banyak
					<?= angka(Jubelio_online_sync_model::NOW_DETAILS) ?> pesanan baru (±1 menit) setelah memastikan Jubelio di perusahaan yang benar;
					sisanya berlanjut otomatis setiap jam.</li>
			<?php endif; ?>
		</ul>
	</details>
</section>
