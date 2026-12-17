<?php defined('BASEPATH') OR exit('No direct script access allowed');
/** Tab Analisis Kulit (Admin & pemegang pdc.linevu). Variabel: $c, $analyses, $can_linevu (tombol Impor LineVu PDC), $can_analysis, $skin_base, $day */
?>
<section class="<?= UI_CARD ?>" data-pdc-profile-analyses>
	<div class="flex flex-col gap-3 border-b border-line-200 px-5 py-4 sm:flex-row sm:items-center sm:justify-between">
		<div>
			<h2 class="text-base font-semibold text-ink-900">Analisis Kulit</h2>
			<p class="text-sm text-ink-600">Hasil cek kulit yang tersimpan untuk customer ini (maks. <?= Pdc_customer_model::ANALYSES ?> terbaru).</p>
		</div>
		<?php if ($can_linevu): ?>
			<a href="<?= site_url('pdc/analisis-kulit/tambah?hp='.rawurlencode($c['no_hp'])) ?>" class="<?= UI_BTN_PRIMARY ?> shrink-0" data-pdc-linevu-import>
				<?= icon('upload', 'h-4 w-4') ?> Impor LineVu</a>
		<?php endif; ?>
	</div>
	<?php if ( ! $analyses): ?>
		<?= empty_state('Belum ada hasil Analisis Kulit', $can_linevu ? 'Impor laporan PDF mesin LineVu lewat tombol di atas.' : 'Hasil cek kulit LineVu akan tampil di sini.', 'sparkles') ?>
	<?php else: ?>
		<div class="<?= UI_TABLE_WRAP ?>">
			<table data-cards class="min-w-full divide-y divide-line-100 text-sm">
				<thead class="bg-paper"><tr>
					<th scope="col" data-card="title" class="<?= UI_TH ?>">Tanggal</th>
					<th scope="col" class="<?= UI_TH ?>">Toko</th>
					<th scope="col" class="<?= UI_TH ?>">Tipe kulit</th>
					<th scope="col" class="<?= UI_TH ?> text-right">Usia kulit</th>
					<th scope="col" class="<?= UI_TH ?> text-right">Kelembapan</th>
				</tr></thead>
				<tbody class="divide-y divide-line-100">
					<?php foreach ($analyses as $a): ?>
						<tr data-pdc-profile-analysis>
							<td class="<?= UI_TD ?> whitespace-nowrap font-medium text-ink-900"><?php if ($can_analysis): ?>
								<a href="<?= site_url($skin_base.'/lihat/'.(int) $a['id']) ?>" class="<?= UI_LINK ?>"><?= $day($a['tanggal_pemeriksaan']) ?></a>
							<?php else: ?><?= $day($a['tanggal_pemeriksaan']) ?><?php endif; ?></td>
							<td class="<?= UI_TD ?>"><?= html_escape((string) $a['toko']) ?: '—' ?></td>
							<td class="<?= UI_TD ?>"><?= html_escape((string) $a['tipe_kulit']) ?: '—' ?></td>
							<td class="<?= UI_TD ?> text-right tabular"><?= $a['usia_kulit'] !== NULL ? $a['usia_kulit'].' th' : '—' ?></td>
							<td class="<?= UI_TD ?> text-right tabular"><?= $a['kelembapan_total'] !== NULL ? $a['kelembapan_total'].'%' : '—' ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
	<?php endif; ?>
</section>
