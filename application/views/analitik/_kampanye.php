<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Bagian Primaderma Center tab Follow up & kampanye (Analitik_laporan::_follow_up_pdc, migrasi 100; dulu tab Kampanye). Variabel:
 * $period, $query (periode), $kp_rows (kampanye periode ini — Pdc_campaign_report_model::campaigns), $kp_total (totals), $kp_base
 * (baseline: follow up bukan kampanye yang terkirim di periode), $can_create (pdc.serve: tautan ke tab Transaksi untuk membuat kampanye).
 */
$rate = function ($v) { return $v === NULL ? '—' : $v.'%'; };
$vs   = $kp_base['terkirim'] ? 'follow up biasa '.$rate($kp_base['beli']).' dari '.angka($kp_base['terkirim']).' terkirim' : 'belum ada follow up biasa terkirim';
?>

<section class="mb-6 grid grid-cols-2 gap-4 xl:grid-cols-4" aria-label="Ringkasan kampanye periode ini">
	<?= stat_tile('Kampanye', angka($kp_total['kampanye']), array('attr' => 'data-pdc-kp-kpi="kampanye"',
		'sub' => array(angka($kp_total['total']).' follow up dibuat'))) ?>
	<?= stat_tile('Terkirim', angka($kp_total['terkirim']), array('attr' => 'data-pdc-kp-kpi="terkirim"',
		'sub' => array_filter(array($kp_total['belum'] ? angka($kp_total['belum']).' belum dikirim' : 'semua sudah dikirim',
			$kp_total['batal'] ? angka($kp_total['batal']).' batal' : '')))) ?>
	<?= stat_tile('Membeli', angka($kp_total['membeli']), array('attr' => 'data-pdc-kp-kpi="membeli"',
		'sub' => array('<span data-pdc-kp-rate>'.$rate($kp_total['beli']).'</span> dari terkirim · dibalas '.$rate($kp_total['balas']),
			'<span data-pdc-kp-base>'.$vs.'</span>'))) ?>
	<?= stat_tile('Omzet tertaut', rupiah_singkat($kp_total['omzet']), array('attr' => 'data-pdc-kp-kpi="omzet"', 'size' => 'whitespace-nowrap text-2xl',
		'value_attr' => 'title="'.rupiah($kp_total['omzet']).'"', 'sub' => array('belanja ≤ '.Pdc_followup_model::ATTRIBUTION_DAYS.' hari setelah dikirim'))) ?>
</section>

<section class="<?= UI_CARD ?>" aria-labelledby="pdc-kp-list-title" data-pdc-kp-list>
	<div class="flex flex-wrap items-center justify-between gap-3 border-b border-line-200 px-5 py-4">
		<h2 id="pdc-kp-list-title" class="text-base font-semibold text-ink-900">Kampanye dibuat <?= rentang_tanggal($period['dari'], $period['sampai']) ?></h2>
		<?php if ($can_create): ?>
			<a href="<?= site_url('pdc/analitik/transaksi').'?'.http_build_query($query + array('lihat' => 'pelanggan')) ?>" class="<?= UI_BTN_ACCENT_OUTLINE ?>" data-pdc-kp-new>
				<?= icon('plus', 'h-4 w-4') ?> Kampanye baru dari filter</a>
		<?php endif; ?>
	</div>
	<?php if ( ! $kp_rows): ?>
		<?= empty_state('Belum ada kampanye di periode ini', 'Buat dari tab Transaksi: saring pelanggan, lalu pilih "Follow up … pelanggan".', 'send') ?>
	<?php else: ?>
		<div class="<?= UI_TABLE_WRAP ?>">
			<table data-cards class="min-w-full divide-y divide-line-100 text-sm">
				<thead class="bg-paper">
					<tr>
						<th scope="col" data-card="title" class="<?= UI_TH ?>">Kampanye</th>
						<th scope="col" class="<?= UI_TH ?> text-right">Follow up</th>
						<th scope="col" class="<?= UI_TH ?> text-right">Terkirim</th>
						<th scope="col" class="<?= UI_TH ?> text-right">Dibalas</th>
						<th scope="col" class="<?= UI_TH ?> text-right">Membeli</th>
						<th scope="col" class="<?= UI_TH ?> text-right">Omzet tertaut</th>
					</tr>
				</thead>
				<tbody class="divide-y divide-line-100">
					<?php foreach ($kp_rows as $c): ?>
						<tr class="hover:bg-paper" data-pdc-kp-row="<?= (int) $c['id'] ?>">
							<td class="<?= UI_TD ?> min-w-[16rem]">
								<a href="<?= site_url('pdc/analitik/kampanye/'.$c['id']) ?>" class="font-medium text-ink-900 hover:text-accent-strong"><?= html_escape($c['nama']) ?></a>
								<p class="text-xs text-ink-600"><?= tanggal_indo($c['dibuat_pada'], 'short') ?> <?= date('Y', strtotime($c['dibuat_pada'])) ?>
									· <?= html_escape($c['template'] ?: 'Template terhapus') ?><?= $c['pemilik_nama'] ? ' · '.html_escape($c['pemilik_nama']) : '' ?></p>
							</td>
							<td class="<?= UI_TD ?> whitespace-nowrap text-right tabular text-ink-700"><?= angka($c['total']) ?></td>
							<td class="<?= UI_TD ?> whitespace-nowrap text-right tabular text-ink-700" data-pdc-kp-sent><?= angka($c['terkirim']) ?>
								<?php if ($c['belum']): ?><span class="block text-xs text-ink-500"><?= angka($c['belum']) ?> belum</span><?php endif; ?></td>
							<td class="<?= UI_TD ?> whitespace-nowrap text-right tabular text-ink-700"><?= angka($c['dibalas']) ?>
								<span class="block text-xs text-ink-500"><?= $rate($c['balas']) ?></span></td>
							<td class="<?= UI_TD ?> whitespace-nowrap text-right tabular font-semibold text-ink-900" data-pdc-kp-bought><?= angka($c['membeli']) ?>
								<span class="block text-xs font-normal text-ink-500"><?= $rate($c['beli']) ?></span></td>
							<td class="<?= UI_TD ?> whitespace-nowrap text-right font-semibold tabular text-ink-900" title="<?= rupiah($c['omzet']) ?>" data-pdc-kp-omzet><?= rupiah_singkat($c['omzet']) ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
	<?php endif; ?>
	<p class="border-t border-line-200 px-5 py-3 text-xs text-ink-600">
		<em>Membeli</em> = belanja Primaderma Center pertama ≤ <?= Pdc_followup_model::ATTRIBUTION_DAYS ?> hari setelah follow up ditandai terkirim
		(tercatat otomatis), atau ditandai membeli oleh BA. Persentase dihitung dari follow up yang sudah terkirim.
		<em>Follow up biasa</em> = follow up manual & otomatis (bukan kampanye) yang terkirim di periode ini — pembanding apakah kampanye lebih efektif.
	</p>
</section>
