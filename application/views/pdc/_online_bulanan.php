<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Grafik batang "Belanja per bulan" di profil Pembeli Online: 12 bulan s.d. bulan ini (Online_profile_model::monthly). Batang CSS,
 * angka lengkap per bulan di teks sr-only & title. Variabel: $months (Y-m => belanja, pesanan).
 */
$vals  = array_column($months, 'belanja');
$peak  = max($vals) ?: 1;
$total = array_sum($vals);
$count = array_sum(array_column($months, 'pesanan'));
$keys  = array_keys($months);
$best  = $keys[array_search(max($vals), $vals)];
$cur   = end($keys);
?>
<section class="<?= UI_CARD ?> p-5" aria-labelledby="online-months-title" data-online-profile-months>
	<h2 id="online-months-title" class="text-base font-semibold text-ink-900">Belanja per bulan</h2>
	<p class="text-sm text-ink-600" data-online-profile-months-sum>12 bulan terakhir: <?= rupiah($total) ?> dari <?= angka($count) ?> pesanan<?=
		$total > 0 ? ' · tertinggi '.tanggal_indo($best.'-01', 'bulan').' ('.rupiah($months[$best]['belanja']).')' : '' ?>.</p>
	<ol class="mt-5 flex h-36 items-stretch gap-1 sm:gap-2">
		<?php foreach ($months as $ym => $m): $label = tanggal_indo($ym.'-01', 'bulan').': '.rupiah($m['belanja']).', '.angka($m['pesanan']).' pesanan'; ?>
			<li class="flex min-w-0 flex-1 flex-col" title="<?= $label ?>" data-online-profile-month="<?= $ym ?>">
				<span class="sr-only"><?= $label ?></span>
				<span class="flex flex-1 items-end justify-center border-b border-line-300" aria-hidden="true">
					<span class="w-full max-w-10 rounded-t <?= $ym === $cur ? 'bg-accent' : 'bg-brand-pink-300' ?>" style="height: <?= round($m['belanja'] / $peak * 100, 1) ?>%"></span>
				</span>
				<span class="mt-1 text-center text-[11px] text-ink-600" aria-hidden="true"><?= substr(tanggal_indo($ym.'-01', 'short'), -3) ?></span>
			</li>
		<?php endforeach; ?>
	</ol>
</section>
