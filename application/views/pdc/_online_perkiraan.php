<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Spanduk "Perkiraan belanja lagi" di profil Pembeli Online: pesanan terakhir + jarak biasanya. Status (waktunya / menghilang) dari
 * Online_buyer_model::cycle agar sama dengan segmen daftar. Sudah waktunya → teks pengingat untuk chat marketplace + tombol Salin
 * (data-copy, assets/js/app.js). Variabel: $b, $name, $gap (hari | NULL), $status, $top (barang paling sering dulu), $day.
 */
if ($gap === NULL || ! $b['pesanan_terakhir']): ?>
	<p class="mb-6 rounded-xl border border-line-300 bg-white px-5 py-3 text-sm text-ink-600" data-online-forecast="kosong">
		Perkiraan belanja lagi belum bisa dihitung — perlu belanja di ≥ 2 hari berbeda.</p>
<?php return; endif;
$today = strtotime(date('Y-m-d'));
$last  = strtotime(substr($b['pesanan_terakhir'], 0, 10));
$next  = strtotime('+'.$gap.' days', $last);
$left  = (int) round(($next - $today) / 86400);
$since = (int) round(($today - $last) / 86400);
$when  = $left > 0 ? angka($left).' hari lagi' : ($left === 0 ? 'hari ini' : 'sudah lewat '.angka(-$left).' hari');
$texts = array(
	'menghilang' => array('Mulai menghilang', 'Belum belanja lagi '.angka($since).' hari, padahal biasanya tiap '.angka($gap).' hari.',
		'border-amber-300 bg-amber-50'),
	'waktunya' => array('Waktunya belanja lagi', 'Perkiraan '.$day(date('Y-m-d', $next)).' — '.$when.'. Biasanya tiap '.angka($gap).' hari.',
		'border-accent/30 bg-accent-soft'),
	'' => array('Perkiraan belanja lagi', 'Sekitar '.$day(date('Y-m-d', $next)).' — '.$when.' (biasanya tiap '.angka($gap).' hari).',
		'border-line-300 bg-white'),
);
list($title, $text, $tone) = $texts[(string) $status];
$fav  = $top ? nama_ringkas((string) ($top[0]['nama'] ?: $top[0]['kode_barang'])) : '';
$call = strpos($name, '*') === FALSE && strpos($name, 'Pembeli #') !== 0 ? 'Kak '.$name : 'Kak';
$note = 'Halo '.$call.', terima kasih sudah belanja di Primaderma. '.($fav !== '' ? $fav.' yang biasa Kakak beli mungkin sudah hampir habis. ' : '')
	.'Yuk cek lagi di toko kami, kami siap membantu.';
?>
<section class="mb-6 rounded-xl border px-5 py-4 <?= $tone ?>" aria-labelledby="online-forecast-title" data-online-forecast="<?= $status ?: ($left < 0 ? 'lewat' : 'nanti') ?>">
	<h2 id="online-forecast-title" class="text-base font-semibold text-ink-900"><?= $title ?></h2>
	<p class="mt-1 text-sm text-ink-700"><?= $text ?></p>
	<?php if ($left <= 0): ?>
		<div class="mt-3 flex flex-col gap-2 sm:flex-row sm:items-start">
			<p id="online-reminder" class="min-w-0 flex-1 rounded-lg bg-white/70 px-3 py-2 text-sm text-ink-900 ring-1 ring-line-200" data-online-reminder><?= html_escape($note) ?></p>
			<button type="button" class="<?= UI_BTN ?> shrink-0" data-copy="#online-reminder"><?= icon('document', 'h-4 w-4') ?> Salin teks pengingat</button>
		</div>
		<p class="mt-2 <?= UI_HELP ?>">Kirim lewat chat Shopee / Tokopedia — nomor HP pembeli online tidak tersedia.</p>
	<?php endif; ?>
</section>
