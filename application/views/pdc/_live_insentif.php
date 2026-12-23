<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Kartu "Insentif" di halaman live BA untuk bulan yang sudah lewat (Pdc_live::_review, migrasi 097 — Tahap 3).
 * Variabel: $x (Pdc_live_incentive_model::of — status final | perkiraan | tanpa, aturan, angka), $bulan (Y-m), $can_settings.
 */
$label = tanggal_indo($bulan.'-01', 'bulan');
$rule  = $x['aturan'];
$since = $rule ? tanggal_indo($rule['berlaku_sejak'].'-01', 'bulan') : '';
$pct   = array('Pdc_live_incentive_model', 'pct');
$texts = array(
	'final'     => 'Final — dibekukan saat bulan ini disetujui. Rumus berlaku sejak '.$since.'.',
	'perkiraan' => 'Perkiraan dari omzet final saat ini dan rumus berlaku sejak '.$since.'. Angka dikunci saat bulan ini disetujui.',
	'tanpa'     => isset($x['beku']) ? 'Bulan ini disetujui sebelum ada rumus insentif. Buka kunci lalu setujui lagi untuk menghitungnya.'
		: 'Belum ada rumus insentif yang berlaku untuk bulan ini.'.($can_settings ? ' Atur di Pengaturan → Rumus insentif.' : ''),
);
$tier = $rule ? Pdc_live_incentive_model::tier_of($rule['tingkat'], $x['shopee'] + $x['tiktok']) : NULL;
?>
<section class="<?= UI_CARD ?> mb-6" aria-labelledby="live-incentive-title" data-live-incentive="<?= $x['status'] ?>">
	<div class="px-5 py-4">
		<div class="flex flex-wrap items-center gap-2">
			<h2 id="live-incentive-title" class="text-base font-semibold text-ink-900">Insentif <?= $label ?></h2>
			<span class="inline-flex whitespace-nowrap rounded px-2 py-0.5 text-xs font-medium <?= Pdc_live_incentive_model::TONES[$x['status']] ?>" data-live-incentive-status><?= Pdc_live_incentive_model::LABELS[$x['status']] ?></span>
		</div>
		<p class="mt-1 text-sm text-ink-600"><?= html_escape($texts[$x['status']]) ?></p>
	</div>
	<?php if ($rule): ?>
	<dl class="divide-y divide-line-100 border-t border-line-200 text-sm" data-live-incentive-lines>
		<div class="flex items-start justify-between gap-4 px-5 py-3">
			<dt class="min-w-0 text-ink-700">Persen omzet final
				<span class="block text-xs tabular text-ink-600">Shopee <?= rupiah($x['shopee']) ?> × <?= $pct($rule['persen_shopee']) ?> · TikTok <?= rupiah($x['tiktok']) ?> × <?= $pct($rule['persen_tiktok']) ?></span></dt>
			<dd class="whitespace-nowrap font-medium tabular text-ink-900" data-incentive="omzet"><?= rupiah($x['omzet']) ?></dd>
		</div>
		<?php if ($rule['tingkat']): ?>
		<div class="flex items-start justify-between gap-4 px-5 py-3">
			<dt class="min-w-0 text-ink-700">Bonus tingkat
				<span class="block text-xs tabular text-ink-600"><?= $tier ? 'Omzet final '.rupiah($x['shopee'] + $x['tiktok']).' ≥ '.rupiah($tier['min']).' → tambahan '.$pct($tier['persen'])
					: 'Belum mencapai tingkat pertama ('.rupiah($rule['tingkat'][0]['min']).')' ?></span></dt>
			<dd class="whitespace-nowrap font-medium tabular text-ink-900" data-incentive="tingkat"><?= rupiah($x['tingkat']) ?></dd>
		</div>
		<?php endif; ?>
		<?php if ($rule['rp_per_jam']): ?>
		<div class="flex items-start justify-between gap-4 px-5 py-3">
			<dt class="min-w-0 text-ink-700">Jam live
				<span class="block text-xs tabular text-ink-600"><?= jam_menit($x['detik']) ?> × <?= rupiah($rule['rp_per_jam']) ?> per jam</span></dt>
			<dd class="whitespace-nowrap font-medium tabular text-ink-900" data-incentive="jam"><?= rupiah($x['jam']) ?></dd>
		</div>
		<?php endif; ?>
		<div class="flex items-center justify-between gap-4 bg-paper px-5 py-3">
			<dt class="font-semibold text-ink-900">Total insentif</dt>
			<dd class="whitespace-nowrap text-base font-semibold tabular text-ink-900" data-incentive="total"><?= rupiah($x['total']) ?></dd>
		</div>
	</dl>
	<p class="border-t border-line-200 px-5 py-3 text-xs text-ink-600">Hari kurang target hanya peringatan dan tidak memotong insentif.</p>
	<?php endif; ?>
</section>
