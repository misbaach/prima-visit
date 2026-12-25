<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Kartu sinkron Jubelio (Pengaturan → Sinkronisasi; sejak 22 Des 2026 tidak lagi di Beranda PDC). Variabel: $jubelio (Jubelio_sync_model::status, migrasi 069),
 * $can_sync (izin pdc.sync: tombol Sinkron sekarang). Kesehatan sinkron: merah bila sukses terakhir > 3 jam lalu atau 3 kali gagal
 * berturut-turut (Jubelio_sync_model::health).
 */
$jb  = $jubelio; $last = $jb['runs'] ? $jb['runs'][0] : NULL;
$day_year = function ($d) { return tanggal_indo($d, 'short').' '.date('Y', strtotime($d)); };
/* Riwayat ditarik mundur dari hari ini sampai tanggal mulai — selama belum sampai, tampilkan sasarannya agar tidak terbaca "data berhenti di …" */
$history = $jb['riwayat'] === NULL ? 'Belum mulai' : ($jb['riwayat'] <= $jb['mulai'].' 00:00:00' ? $day_year($jb['mulai'])
	: $day_year(substr($jb['riwayat'], 0, 10)).'<span class="mt-0.5 block text-xs font-normal text-ink-600">sedang ditarik sampai '
	.$day_year($jb['mulai']).'</span>');
/* Kesehatan sinkron (Jubelio_sync_model::health): merah bila sukses terakhir > 3 jam lalu atau 3 kali gagal berturut-turut */
$h = $jb['sehat']; $sick = $h['pantau'] && ! $h['ok'];
$stats = array(
	array('Order POS tersimpan', angka($jb['order']), 'data-pdc-jubelio-orders'),
	array('Customer dari Jubelio', angka($jb['customer']), 'data-pdc-jubelio-customers'),
	array('Transaksi terakhir', $jb['terakhir'] ? tanggal_indo($jb['terakhir'], 'short').', '.date('H.i', strtotime($jb['terakhir'])) : '—', ''),
	array('Data tersedia sejak', $history, 'data-pdc-jubelio-history'),
);
$card_head = 'flex flex-wrap items-center justify-between gap-x-4 gap-y-2 border-b border-line-200 px-5 py-4';
$card_title = 'flex items-center gap-2 text-base font-semibold text-ink-900';
$summary = 'flex min-h-11 cursor-pointer list-none items-center gap-2 px-5 text-sm font-medium mouse:lg:min-h-10 [&::-webkit-details-marker]:hidden';
$chevron = icon('chevron-right', 'h-4 w-4 shrink-0 transition-transform group-open:rotate-90');
?>
<section class="<?= UI_CARD ?><?= $sick ? ' border-red-300' : '' ?>" aria-labelledby="pdc-jubelio-title" data-pdc-jubelio
	data-pdc-jubelio-health="<?= ! $h['pantau'] ? 'belum' : ($sick ? 'bermasalah' : 'sehat') ?>">
	<div class="<?= $card_head ?>">
		<h2 id="pdc-jubelio-title" class="<?= $card_title ?>"><?= icon('refresh', 'h-5 w-5 text-ink-500') ?> Penjualan POS dari Jubelio</h2>
		<?php if ($can_sync): ?>
			<form action="<?= site_url('pdc/sinkron') ?>" data-ajax-form data-reset="false" novalidate data-pdc-sync-form>
				<button type="submit" class="<?= UI_BTN_PRIMARY ?>"><?= icon('refresh', 'h-4 w-4') ?> Sinkron sekarang</button>
			</form>
		<?php endif; ?>
	</div>

	<div class="space-y-4 p-5">
		<?php if ($sick): ?>
			<div class="flex gap-2 rounded-md border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert" data-pdc-jubelio-alert>
				<?= icon('warning', 'mt-0.5 h-4 w-4 shrink-0') ?>
				<p><b class="font-semibold">Sinkron Jubelio bermasalah:</b>
					<?= $h['gagal'] >= Jubelio_sync_model::FAIL_STREAK ? 'gagal '.$h['gagal'].' kali berturut-turut'
						: ($h['sejak'] ? 'terakhir berhasil '.waktu_lalu($h['sejak']) : 'belum pernah berhasil') ?>
					— order POS baru belum masuk. Baca pesan di bawah; bila sinkron tidak berjalan sama sekali, cek Cron per jam di
					server<?= $can_sync ? ', lalu coba <b class="font-semibold">Sinkron sekarang</b>' : ' atau hubungi Admin' ?>.</p>
			</div>
		<?php endif; ?>
		<?php if ( ! $jb['akun']): ?>
			<p class="rounded-md border border-brand-peach-300 bg-brand-peach-100 px-4 py-3 text-sm text-brand-peach-800" data-pdc-jubelio-noaccount>
				Akun Jubelio belum diisi di server (<code>application/config/jubelio.local.php</code>) — sinkron belum bisa berjalan.</p>
		<?php endif; ?>

		<div data-pdc-jubelio-last>
			<?php if ($last): $failed = $last['status'] === 'gagal'; ?>
				<div class="flex gap-2 rounded-md border px-4 py-3 text-sm <?= $failed ? 'border-red-200 bg-red-50 text-red-800' : 'border-brand-mint-200 bg-brand-mint-50 text-brand-mint-900' ?>"
					data-pdc-jubelio-status="<?= $last['status'] ?>">
					<?= icon($failed ? 'x-circle' : 'check-circle', 'mt-0.5 h-4 w-4 shrink-0') ?>
					<p><b class="font-semibold">Sinkron <?= $failed ? 'gagal' : 'berhasil' ?></b>
						<?= waktu_lalu($last['selesai']).' ('.$day_year($last['selesai']).', '.date('H.i', strtotime($last['selesai'])).').' ?>
						<span data-pdc-jubelio-summary><?= html_escape(Jubelio_map::readable_summary($last['ringkasan'])) ?></span></p>
				</div>
			<?php else: ?>
				<p class="rounded-md border border-line-200 bg-paper px-4 py-3 text-sm text-ink-600">Belum pernah sinkron.</p>
			<?php endif; ?>
		</div>

		<dl class="grid grid-cols-2 gap-3 lg:grid-cols-4">
			<?php foreach ($stats as $s): ?>
				<div class="rounded-md border border-line-200 px-4 py-3">
					<dt class="text-xs text-ink-600"><?= $s[0] ?></dt>
					<dd class="mt-1 text-lg font-semibold tabular text-ink-900"<?= $s[2] ? ' '.$s[2] : '' ?>><?= $s[1] ?></dd>
				</div>
			<?php endforeach; ?>
		</dl>
	</div>

	<details class="group border-t border-line-200" data-pdc-jubelio-help>
		<summary class="<?= $summary ?> text-ink-700 hover:text-ink-900"><?= $chevron ?> Cara kerja sinkronisasi</summary>
		<ul class="list-disc space-y-1 px-5 pb-4 pl-11 text-sm text-ink-700">
			<li>Hanya transaksi kasir <?= html_escape($jb['kanal']) ?>; pesanan Shopee &amp; Tokopedia ditarik terpisah (kartu Pesanan online).</li>
			<li>Customer baru dibuat dari nomor HP pembeli yang valid (kode SDA-PDC-…); customer yang sudah ada hanya dilengkapi kolom yang kosong.</li>
			<li>Berjalan otomatis setiap jam lewat Cron cPanel<?= $can_sync ? '; tombol Sinkron sekarang menjalankannya tanpa menunggu' : '' ?>.</li>
			<?php if ($last): ?><li>Catatan sinkron terakhir: <?= html_escape($last['ringkasan']) ?></li><?php endif; ?>
		</ul>
	</details>
</section>
