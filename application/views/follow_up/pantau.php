<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Tab "Ringkasan" halaman Follow up (Follow_up_pantau, migrasi 098; revisi UI 25 Des 2026): kartu angka bulan terpilih + tabel Per BA
 * (BA · toko, yang paling tertinggal di atas — klik → tab Daftar BA itu di toko itu). Variabel: $bulan, $months, $toko (0 = semua),
 * $store_options, $rows (Retail_followup_report_model::ba_rows), $totals, $can_handover + $waiting (Admin), $due, $can_template.
 * Dasar: follow up bertanggal rencana di bulan itu yang sudah jatuh tempo; dibalas & membeli dibanding terkirim.
 */
$pct    = function ($part, $whole) { $p = Retail_followup_report_model::pct($part, $whole); return $p === NULL ? '—' : $p.'%'; };
$list   = function (array $q) { return site_url('follow-up').'?'.http_build_query(array_filter($q)); };
$t      = $totals;
$period = tanggal_indo($bulan.'-01', 'bulan');
$scope  = $bulan === date('Y-m') ? 'bulan ini' : 'di '.$period;
$today  = strtotime(date('Y-m-d'));
$late   = function (array $r) use ($today) {
	if ( ! $r['tertua']) return '';
	$days = (int) (($today - strtotime($r['tertua'])) / 86400);
	return $days > 0 ? 'terlambat '.angka($days).' hari' : 'jatuh tempo hari ini';
};
$kpi = function ($key, $label, $value, $sub, $tone = 'text-ink-600') {
	return '<div class="min-w-0 py-4 sm:px-5" data-fu-kpi-item="'.$key.'">'."\n".'<p class="text-sm text-ink-600">'.$label."</p>\n"
		.'<p class="mt-1 text-3xl font-semibold tabular text-ink-900">'.$value."</p>\n".'<p class="mt-1 text-sm '.$tone.'">'.$sub."</p>\n</div>";
};
$none = 'Belum ada pesan terkirim';
$sent = $t['jatuh_tempo'] ? '<span class="'.($t['belum'] ? 'text-accent' : '').'">'.angka($t['terkirim']).'</span> <span class="text-base font-medium text-ink-600">dari '
	.angka($t['jatuh_tempo']).'</span>' : '—';
$onTime  = $t['terkirim'] ? 'tepat waktu '.$pct($t['tepat'], $t['terkirim']) : '';
$sentSub = $t['belum'] ? angka($t['belum']).' belum dikirim'.($t['terlambat'] ? ', '.angka($t['terlambat']).' terlambat' : '')
		.($onTime ? ' <span class="block font-normal text-ink-600">'.$onTime.'</span>' : '')
	: ($onTime ? ucfirst($onTime) : 'Belum ada yang jatuh tempo');
$action = $can_handover ? '<a href="'.site_url('follow-up/pindah').'" class="'.UI_BTN.'" data-fu-handover-open>'.icon('users', 'h-4 w-4').' Pindahkan follow up</a>' : '';
?>

<?php $this->load->view('follow_up/_tabs', array('active' => 'ringkasan', 'actions' => $action)); ?>

<?php if ($can_handover && $waiting): ?>
	<p class="mb-5 flex flex-wrap items-start gap-2 rounded-lg bg-amber-100/70 px-4 py-3 text-sm text-amber-900" data-fu-handover-waiting>
		<?= icon('warning', 'mt-0.5 h-4 w-4 shrink-0') ?>
		<span class="min-w-0 flex-1"><?= angka($waiting) ?> BA nonaktif masih punya follow up terbuka. Pindahkan ke BA pengganti di tiap toko agar customer tetap dihubungi.</span>
		<a href="<?= site_url('follow-up/pindah') ?>" class="font-medium underline underline-offset-2">Pindahkan</a>
	</p>
<?php endif; ?>

<form method="get" action="<?= site_url('follow-up/pantau') ?>" class="mb-5 flex flex-wrap items-center gap-2" data-fu-report-filter>
	<label for="fu-bulan" class="sr-only">Bulan</label>
	<select id="fu-bulan" name="bulan" class="<?= UI_FILTER ?> !w-auto" data-autosubmit>
		<?php foreach ($months as $m): ?><option value="<?= $m ?>" <?= $m === $bulan ? 'selected' : '' ?>><?= tanggal_indo($m.'-01', 'bulan') ?></option><?php endforeach; ?>
	</select>
	<label for="fu-toko" class="sr-only">Toko</label>
	<select id="fu-toko" name="toko" class="<?= UI_FILTER ?> min-w-0 flex-1 sm:!w-64 sm:flex-none" data-autosubmit data-fu-store-filter>
		<option value="">Semua toko</option>
		<?php foreach ($store_options as $s): ?>
			<option value="<?= $s['id'] ?>" <?= (int) $s['id'] === $toko ? 'selected' : '' ?>><?= html_escape($s['nama_toko']) ?></option>
		<?php endforeach; ?>
	</select>
</form>

<section class="<?= UI_CARD ?> mb-5 px-4 sm:px-1" aria-label="Ringkasan <?= $period ?>" data-fu-kpi>
	<div class="grid grid-cols-2 gap-x-4 divide-line-200 lg:grid-cols-4 lg:gap-x-0 lg:divide-x">
		<?= $kpi('jatuh_tempo', 'Jatuh tempo', angka($t['jatuh_tempo']), $t['terjadwal'] ? '+'.angka($t['terjadwal']).' terjadwal '.$scope : 'Tidak ada yang terjadwal lagi') ?>
		<?= $kpi('terkirim', 'Terkirim', $sent, $sentSub, $t['belum'] ? 'font-medium text-brand-pink-800' : 'text-ink-600') ?>
		<?= $kpi('dibalas', 'Dibalas', $t['terkirim'] ? angka($t['dibalas']) : '—', $t['terkirim'] ? $pct($t['dibalas'], $t['terkirim']).' dari pesan terkirim' : $none) ?>
		<?= $kpi('membeli', 'Membeli lagi', $t['terkirim'] ? angka($t['membeli']) : '—', $t['terkirim'] ? $pct($t['membeli'], $t['terkirim']).' dari pesan terkirim' : $none) ?>
	</div>
	<details class="border-t border-line-100 py-3 sm:px-5" data-fu-how>
		<summary class="inline-flex min-h-11 cursor-pointer list-none items-center text-sm font-medium text-ink-800 underline underline-offset-2 hover:text-accent-strong mouse:lg:min-h-8 [&::-webkit-details-marker]:hidden">Cara menghitung</summary>
		<p class="mt-1 max-w-3xl text-sm text-ink-600">Dihitung dari follow up bertanggal rencana di <?= $period ?> yang sudah jatuh tempo (hari ini atau sebelumnya);
			sisanya di bulan itu = terjadwal. Terkirim dibanding jatuh tempo; dibalas &amp; membeli lagi dibanding terkirim. Terlambat = belum dikirim
			lewat tanggal rencana. Tepat waktu = dikirim paling lambat sehari setelah tanggal rencana.</p>
	</details>
</section>

<section class="<?= UI_CARD ?>" aria-labelledby="fu-per-ba" data-fu-per-ba>
	<div class="flex flex-wrap items-baseline gap-x-3 gap-y-1 border-b border-line-200 px-4 py-4 sm:px-5">
		<h2 id="fu-per-ba" class="text-base font-semibold text-ink-900">Per BA</h2>
		<p class="text-sm text-ink-600">Yang paling tertinggal di atas. Klik untuk melihat daftarnya.</p>
	</div>
	<?php if ( ! $rows): ?>
		<?= empty_state('Belum ada follow up di '.$period, 'Follow up muncul dari tanggal follow-up di LogBook, profil customer, dan pemicu otomatis.', 'send') ?>
	<?php else: ?>
		<!-- HP: daftar ringkas (tabel 6 kolom terlalu panjang bila jadi kartu) -->
		<ul class="divide-y divide-line-100 md:hidden" data-fu-per-ba-hp>
			<?php foreach ($rows as $r): $sid = (int) $r['store_id']; $lag = $late($r); $tone = $r['belum'] ? ($r['terlambat'] ? 'text-brand-pink-800' : 'text-amber-800') : 'text-ink-600'; ?>
				<li><a href="<?= $list(array('ba' => $r['ba_id'], 'toko' => $sid)) ?>" class="flex items-center gap-3 px-4 py-3 transition-colors hover:bg-paper">
					<span class="min-w-0 flex-1">
						<span class="block font-semibold text-ink-900"><?= html_escape($r['ba_nama']) ?><?= (int) $r['ba_aktif'] ? '' : ' <span class="ml-1 rounded bg-line-100 px-1.5 py-0.5 text-xs font-medium text-ink-700">BA nonaktif</span>' ?></span>
						<span class="block text-sm text-ink-600"><?= $sid ? html_escape($r['nama_toko']).($r['nama_kota'] ? ' · '.html_escape($r['nama_kota']) : '') : 'Tanpa toko' ?></span>
						<span class="mt-0.5 block text-xs text-ink-600">Terkirim <?= angka($r['terkirim']) ?> dari <?= angka($r['jatuh_tempo']) ?><?= $r['terkirim'] ? ' · dibalas '.angka($r['dibalas']).' · membeli '.angka($r['membeli']) : '' ?> · terjadwal <?= angka($r['terjadwal']) ?></span>
					</span>
					<span class="shrink-0 text-right tabular <?= $tone ?>"><span class="block text-lg font-semibold"><?= angka($r['belum']) ?></span><span class="block text-xs"><?= $lag ?: 'belum dikirim' ?></span></span>
					<?= icon('chevron-right', 'h-5 w-5 shrink-0 text-ink-500') ?>
				</a></li>
			<?php endforeach; ?>
		</ul>
		<div class="<?= UI_TABLE_WRAP ?> max-md:hidden" tabindex="0" role="region" aria-label="Follow up per BA — <?= $period ?>">
			<table class="min-w-full divide-y divide-line-100 text-sm">
				<thead class="bg-paper">
					<tr>
						<th scope="col" class="<?= UI_TH ?>">BA · toko</th>
						<th scope="col" class="<?= UI_TH ?> text-right">Belum dikirim</th>
						<th scope="col" class="<?= UI_TH ?> text-right">Terkirim</th>
						<th scope="col" class="<?= UI_TH ?> text-right">Dibalas</th>
						<th scope="col" class="<?= UI_TH ?> text-right">Membeli</th>
						<th scope="col" class="<?= UI_TH ?> text-right">Terjadwal</th>
						<th scope="col" class="<?= UI_TH ?> w-12"><span class="sr-only">Daftar</span></th>
					</tr>
				</thead>
				<tbody class="divide-y divide-line-100">
					<?php foreach ($rows as $r): $sid = (int) $r['store_id']; $url = $list(array('ba' => $r['ba_id'], 'toko' => $sid)); $lag = $late($r); ?>
						<tr class="hover:bg-paper" data-fu-row data-fu-store="<?= $sid ?>" data-fu-store-ba="<?= (int) $r['ba_id'] ?>">
							<td class="<?= UI_TD ?> py-3">
								<a href="<?= $url ?>" class="font-semibold text-ink-900 underline-offset-2 hover:text-accent-strong hover:underline"><?= html_escape($r['ba_nama']) ?></a>
								<?php if ( ! (int) $r['ba_aktif']): ?><span class="ml-1 rounded bg-line-100 px-1.5 py-0.5 text-xs font-medium text-ink-700" data-fu-ba-inactive>BA nonaktif</span><?php endif; ?>
								<p class="text-sm text-ink-600"><?= $sid ? html_escape($r['nama_toko']).($r['nama_kota'] ? ' · '.html_escape($r['nama_kota']) : '') : 'Tanpa toko' ?></p>
							</td>
							<td class="<?= UI_TD ?> whitespace-nowrap py-3 text-right tabular" data-fu-cell="belum">
								<span class="font-semibold <?= $r['belum'] ? ($r['terlambat'] ? 'text-brand-pink-800' : 'text-amber-800') : 'text-ink-600' ?>"><?= angka($r['belum']) ?></span>
								<?php if ($lag): ?><span class="block text-xs <?= $r['terlambat'] ? 'text-brand-pink-800' : 'text-amber-800' ?>"><?= $lag ?></span><?php endif; ?>
							</td>
							<td class="<?= UI_TD ?> whitespace-nowrap py-3 text-right tabular" data-fu-cell="terkirim"><?= angka($r['terkirim']) ?><?php if ($r['jatuh_tempo']): ?> <span class="text-xs text-ink-600">dari <?= angka($r['jatuh_tempo']) ?></span><?php endif; ?></td>
							<?php foreach (array('dibalas', 'membeli') as $k): ?>
								<td class="<?= UI_TD ?> whitespace-nowrap py-3 text-right tabular" data-fu-cell="<?= $k ?>">
									<?= $r['terkirim'] ? angka($r[$k]).' <span class="text-xs text-ink-600">('.$pct($r[$k], $r['terkirim']).')</span>' : '<span class="text-ink-500">–</span>' ?></td>
							<?php endforeach; ?>
							<td class="<?= UI_TD ?> whitespace-nowrap py-3 text-right tabular" data-fu-cell="terjadwal"><?= angka($r['terjadwal']) ?></td>
							<td class="<?= UI_TD ?> py-3 text-right">
								<a href="<?= $url ?>" class="<?= UI_ICON_BTN ?>" aria-label="Lihat daftar <?= html_escape($r['ba_nama']) ?>"><?= icon('chevron-right', 'h-5 w-5') ?></a></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
	<?php endif; ?>
</section>
