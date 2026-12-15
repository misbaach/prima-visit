<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Rekap follow up 30 hari terakhir (migrasi 076) di halaman Follow up: follow up yang ditandai terkirim, yang membeli (ditandai
 * BA atau otomatis bila belanja PDC ≤ 14 hari setelah terkirim), konversi & nilai belanja tertaut; rincian per template & pengirim.
 * Variabel: $recap (Pdc_followup_model::recap)
 */
$pct = function (array $r) { return (int) $r['terkirim'] ? angka($r['membeli'] / $r['terkirim'] * 100, 1).'%' : '—'; };
$t = $recap['total'];
$tiles = array(
	array('Terkirim', angka($t['terkirim']), 'data-recap-sent'),
	array('Membeli', angka($t['membeli']), 'data-recap-bought'),
	array('Konversi', $pct($t), 'data-recap-rate'),
	array('Nilai belanja', rupiah_singkat($t['nilai']), 'data-recap-value'),
);
?>
<section class="<?= UI_CARD ?> mb-6" data-fu-recap>
	<div class="border-b border-line-200 px-5 py-4">
		<h2 class="text-base font-semibold text-ink-900">Hasil <?= Pdc_followup_model::RECAP_DAYS ?> hari terakhir</h2>
		<p class="max-w-2xl text-sm text-ink-600">Follow up yang ditandai terkirim. Belanja di Primaderma Center ≤ <?= Pdc_followup_model::ATTRIBUTION_DAYS ?>
			hari setelahnya tercatat otomatis sebagai <em>membeli</em>.</p>
	</div>
	<dl class="grid grid-cols-2 divide-line-100 sm:grid-cols-4 sm:divide-x">
		<?php foreach ($tiles as $tile): ?>
			<div class="px-5 py-4">
				<dt class="text-sm text-ink-600"><?= $tile[0] ?></dt>
				<dd class="mt-1 text-2xl font-semibold tabular text-ink-900" <?= $tile[2] ?>><?= $tile[1] ?></dd>
			</div>
		<?php endforeach; ?>
	</dl>
	<details class="group border-t border-line-200" data-recap-detail>
		<summary class="flex min-h-11 cursor-pointer items-center gap-1 px-5 text-sm font-medium text-accent-strong hover:text-brand-pink-800">
			<?= icon('chevron-down', 'h-4 w-4 transition-transform group-open:rotate-180') ?> Rincian per template & per pengirim</summary>
		<div class="grid grid-cols-1 gap-6 px-5 pb-5 pt-2 lg:grid-cols-2">
			<?php foreach (array('template' => 'Template', 'ba' => 'Dikirim oleh') as $key => $head): ?>
				<div class="<?= UI_TABLE_WRAP ?> rounded-md border border-line-200">
					<table class="min-w-full text-sm" data-recap-table="<?= $key ?>">
						<thead class="bg-paper"><tr class="border-b border-line-200">
							<th scope="col" class="<?= UI_TH ?>"><?= $head ?></th>
							<th scope="col" class="<?= UI_TH ?> text-right">Terkirim</th>
							<th scope="col" class="<?= UI_TH ?> text-right">Membeli</th>
							<th scope="col" class="<?= UI_TH ?> text-right">Nilai</th>
						</tr></thead>
						<tbody class="divide-y divide-line-100">
							<?php foreach ($recap[$key] as $r): ?>
								<tr>
									<td class="px-4 py-2.5 text-ink-900"><?= html_escape($r['nama']) ?></td>
									<td class="px-4 py-2.5 text-right tabular"><?= angka($r['terkirim']) ?></td>
									<td class="px-4 py-2.5 text-right tabular"><?= angka($r['membeli']) ?> <span class="text-xs text-ink-600">(<?= $pct($r) ?>)</span></td>
									<td class="px-4 py-2.5 text-right tabular"><?= rupiah_singkat($r['nilai']) ?></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			<?php endforeach; ?>
		</div>
	</details>
</section>
