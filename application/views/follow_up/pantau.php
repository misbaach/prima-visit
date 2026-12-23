<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Menu "Follow up" (Follow_up_pantau, migrasi 098) — rekap per toko & BA. Variabel: $bulan, $months, $toko (0 = semua),
 * $store_options, $stores (Retail_followup_report_model::stores), $totals, $can_handover + $waiting (Admin), $can_template.
 * Dasar persen: follow up yang sudah jatuh tempo di bulan ini; terkirim ÷ jatuh tempo, dibalas & membeli ÷ terkirim.
 */
$pct  = function ($part, $whole) { $p = Retail_followup_report_model::pct($part, $whole); return $p === NULL ? '—' : $p.'%'; };
$list = function (array $q) { return site_url('follow-up').'?'.http_build_query(array_filter($q)); };
$t    = $totals;
$period = tanggal_indo($bulan.'-01', 'bulan');
$action = '<a href="'.site_url('follow-up').'" class="'.UI_BTN.'" data-fu-open-list>'.icon('book', 'h-4 w-4').' Daftar follow up</a>'
	.($can_template ? '<a href="'.site_url('follow-up/template').'" class="'.UI_BTN.'" data-fu-templates>'.icon('document', 'h-4 w-4').' Template WA</a>' : '')
	.($can_handover ? '<a href="'.site_url('follow-up/pindah').'" class="'.UI_BTN_PRIMARY.'" data-fu-handover-open>'.icon('users', 'h-4 w-4')
		.' Pindahkan follow up</a>' : '');
$cols = array('jatuh_tempo' => 'Jatuh tempo', 'terkirim' => 'Terkirim', 'belum' => 'Belum dikirim', 'dibalas' => 'Dibalas',
	'membeli' => 'Membeli', 'batal' => 'Batal', 'terjadwal' => 'Terjadwal');
$cell = function (array $r, $k) use ($pct) {
	$sub = array('terkirim' => array($r['terkirim'], $r['jatuh_tempo']), 'dibalas' => array($r['dibalas'], $r['terkirim']),
		'membeli' => array($r['membeli'], $r['terkirim']));
	$tone = $k === 'belum' && $r['belum'] ? 'font-medium text-amber-800' : 'text-ink-700';
	return '<span class="'.$tone.'">'.angka($r[$k]).'</span>'
		.(isset($sub[$k]) && $r[$k] ? ' <span class="text-xs text-ink-600">('.$pct($sub[$k][0], $sub[$k][1]).')</span>' : '');
};
?>

<?= page_header('Follow up', 'Follow up WhatsApp BA Retail per toko. BA yang mengirim pesan dan menandai hasilnya; halaman ini untuk memantau.', $action) ?>

<?php if ($can_handover && $waiting): ?>
	<p class="mb-6 flex flex-wrap items-start gap-2 rounded-lg bg-amber-100/70 px-4 py-3 text-sm text-amber-900" data-fu-handover-waiting>
		<?= icon('warning', 'mt-0.5 h-4 w-4 shrink-0') ?>
		<span class="min-w-0 flex-1"><?= angka($waiting) ?> BA nonaktif masih punya follow up terbuka. Pindahkan ke BA pengganti di tiap toko agar customer tetap dihubungi.</span>
		<a href="<?= site_url('follow-up/pindah') ?>" class="font-medium underline underline-offset-2">Pindahkan</a>
	</p>
<?php endif; ?>

<form method="get" action="<?= site_url('follow-up/pantau') ?>" class="mb-6 flex flex-wrap items-center gap-2" data-fu-report-filter>
	<label for="fu-bulan" class="sr-only">Bulan</label>
	<select id="fu-bulan" name="bulan" class="<?= UI_FILTER ?> !w-auto" data-autosubmit>
		<?php foreach ($months as $m): ?><option value="<?= $m ?>" <?= $m === $bulan ? 'selected' : '' ?>><?= tanggal_indo($m.'-01', 'bulan') ?></option><?php endforeach; ?>
	</select>
	<label for="fu-toko" class="sr-only">Toko</label>
	<select id="fu-toko" name="toko" class="<?= UI_FILTER ?> sm:!w-72" data-autosubmit data-fu-store-filter>
		<option value="">Semua toko</option>
		<?php foreach ($store_options as $s): ?>
			<option value="<?= $s['id'] ?>" <?= (int) $s['id'] === $toko ? 'selected' : '' ?>><?= html_escape($s['nama_toko']) ?></option>
		<?php endforeach; ?>
	</select>
</form>

<div class="mb-6 grid grid-cols-2 gap-3 lg:grid-cols-4" data-fu-kpi>
	<?= stat_tile('Jatuh tempo', angka($t['jatuh_tempo']), array('attr' => 'data-fu-kpi-item="jatuh_tempo"',
		'sub' => array(angka($t['terjadwal']).' lagi terjadwal di '.$period))) ?>
	<?= stat_tile('Terkirim', $pct($t['terkirim'], $t['jatuh_tempo']), array('attr' => 'data-fu-kpi-item="terkirim"',
		'sub' => array(angka($t['terkirim']).' follow up · tepat waktu '.$pct($t['tepat'], $t['terkirim'])))) ?>
	<?= stat_tile('Dibalas', $pct($t['dibalas'], $t['terkirim']), array('attr' => 'data-fu-kpi-item="dibalas"',
		'sub' => array(angka($t['dibalas']).' customer membalas'))) ?>
	<?= stat_tile('Membeli', $pct($t['membeli'], $t['terkirim']), array('attr' => 'data-fu-kpi-item="membeli"',
		'sub' => array(angka($t['membeli']).' customer membeli lagi'))) ?>
</div>
<p class="-mt-3 mb-6 text-xs text-ink-600">Dihitung dari follow up bertanggal rencana di <?= $period ?> yang sudah jatuh tempo.
	Terkirim dibanding jatuh tempo; dibalas &amp; membeli dibanding terkirim. Tepat waktu = dikirim paling lambat sehari setelah tanggal rencana.</p>

<?php if ( ! $stores): ?>
	<section class="<?= UI_CARD ?>"><?= empty_state('Belum ada follow up di '.$period, 'Follow up muncul dari tanggal follow-up di LogBook, profil customer, dan pemicu otomatis.', 'send') ?></section>
<?php endif; ?>

<?php foreach ($stores as $s): $sid = (int) $s['store_id']; ?>
	<section class="<?= UI_CARD ?> mb-4" aria-labelledby="fu-store-<?= $sid ?>" data-fu-store="<?= $sid ?>">
		<div class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1 border-b border-line-200 px-5 py-4">
			<h2 id="fu-store-<?= $sid ?>" class="text-base font-semibold text-ink-900">
				<?= $sid ? html_escape($s['nama_toko']) : 'Tanpa toko' ?>
				<?php if ($s['nama_kota']): ?><span class="text-sm font-normal text-ink-600">· <?= html_escape($s['nama_kota']) ?></span><?php endif; ?>
			</h2>
			<p class="text-sm text-ink-600" data-fu-store-summary><?= angka($s['jatuh_tempo']) ?> jatuh tempo · terkirim <?= $pct($s['terkirim'], $s['jatuh_tempo']) ?>
				· dibalas <?= $pct($s['dibalas'], $s['terkirim']) ?> · membeli <?= $pct($s['membeli'], $s['terkirim']) ?></p>
		</div>
		<div class="<?= UI_TABLE_WRAP ?>" tabindex="0" role="region" aria-label="Follow up per BA — <?= $sid ? html_escape($s['nama_toko']) : 'Tanpa toko' ?>">
			<table data-cards class="min-w-full divide-y divide-line-100 text-sm">
				<thead class="bg-paper">
					<tr>
						<th scope="col" data-card="title" class="<?= UI_TH ?>">BA</th>
						<?php foreach ($cols as $label): ?><th scope="col" class="<?= UI_TH ?> text-right"><?= $label ?></th><?php endforeach; ?>
						<th scope="col" data-card="actions" class="<?= UI_TH ?>"><span class="sr-only">Aksi</span></th>
					</tr>
				</thead>
				<tbody class="divide-y divide-line-100">
					<?php foreach ($s['bas'] as $b): $url = $list(array('ba' => $b['ba_id'], 'toko' => $sid)); ?>
						<tr class="hover:bg-paper" data-fu-store-ba="<?= (int) $b['ba_id'] ?>">
							<td class="<?= UI_TD ?> whitespace-nowrap">
								<a href="<?= $url ?>" class="font-medium text-ink-900 underline-offset-2 hover:text-accent-strong hover:underline"><?= html_escape($b['ba_nama']) ?></a>
								<?php if ( ! (int) $b['ba_aktif']): ?><span class="ml-1 rounded bg-line-100 px-1.5 py-0.5 text-xs font-medium text-ink-700" data-fu-ba-inactive>BA nonaktif</span><?php endif; ?>
							</td>
							<?php foreach (array_keys($cols) as $k): ?>
								<td class="<?= UI_TD ?> whitespace-nowrap text-right tabular" data-fu-cell="<?= $k ?>"><?= $cell($b, $k) ?></td>
							<?php endforeach; ?>
							<td class="<?= UI_TD ?> whitespace-nowrap text-right"><a href="<?= $url ?>" class="<?= UI_BTN ?>"><?= icon('eye', 'h-4 w-4') ?> Lihat</a></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
	</section>
<?php endforeach; ?>
