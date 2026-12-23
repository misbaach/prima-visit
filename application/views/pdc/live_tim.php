<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Ringkasan live selling semua BA PDC per bulan (Pdc_live::index tanpa ?ba, izin pdc.live_verify — migrasi 084).
 * Variabel: $bulan (Y-m), $months, $rows & $tanpa_ba (Pdc_live_model::recap — baris team + final, status), $can_settings.
 * Bulan yang sudah lewat menampilkan omzet final (ekspor, migrasi 085), insentif (final bila disetujui, selain itu perkiraan —
 * migrasi 097) & status verifikasi (migrasi 086).
 */
$period  = tanggal_indo($bulan.'-01', 'bulan');
$past    = $bulan < date('Y-m');
$actions = $can_settings ? '<a href="'.site_url('pdc/live/pengaturan').'" class="'.UI_BTN.'" data-live-settings>'.icon('adjust', 'h-4 w-4').' Pengaturan</a>' : '';
$actions .= '<a href="'.site_url('pdc/live/rekap').'?bulan='.$bulan.'" class="'.UI_BTN.'" data-live-recap>'.icon('download', 'h-4 w-4').' Unduh Excel</a>';
?>

<?= page_header('Live selling', 'Pantau laporan live semua BA PDC. Durasi harian dibandingkan dengan target masing-masing BA.', $actions) ?>

<form method="get" action="<?= site_url('pdc/live') ?>" class="mb-6 flex flex-wrap items-center gap-2" data-live-filter>
	<label for="live-bulan" class="sr-only">Bulan</label>
	<select id="live-bulan" name="bulan" class="<?= UI_FILTER ?> !w-auto" data-autosubmit>
		<?php foreach ($months as $m): ?><option value="<?= $m ?>" <?= $m === $bulan ? 'selected' : '' ?>><?= tanggal_indo($m.'-01', 'bulan') ?></option><?php endforeach; ?>
	</select>
</form>

<section class="<?= UI_CARD ?>" aria-labelledby="live-team-title">
	<div class="border-b border-line-200 px-5 py-4">
		<h2 id="live-team-title" class="text-base font-semibold text-ink-900">BA PDC · <?= $period ?></h2>
		<p class="text-sm text-ink-600">Hari tanpa laporan tidak dinilai. <?= $past ? 'Omzet final dari ekspor Seller Center; omzet sementara dari layar live. Insentif final setelah bulan disetujui.' : 'Omzet masih angka sementara dari layar live.' ?></p>
	</div>
	<?php if ($tanpa_ba): ?>
		<p class="mx-5 mt-4 flex items-start gap-2 rounded-lg bg-amber-100/70 px-4 py-3 text-sm text-amber-900" data-live-no-ba>
			<?= icon('warning', 'mt-0.5 h-4 w-4 shrink-0') ?> Omzet final <?= rupiah($tanpa_ba['total']) ?> (<?= html_escape(implode(', ', $tanpa_ba['akun'])) ?>) jatuh pada hari tanpa BA penanggung jawab. Atur penanggung jawab akun di Pengaturan.</p>
	<?php endif; ?>
	<?php if ( ! $rows): ?>
		<?= empty_state('Belum ada BA PDC', $can_settings ? 'Buat akun BA PDC di menu Pengguna, lalu atur akun live di Pengaturan.' : '', 'users') ?>
	<?php else: ?>
	<div class="<?= UI_TABLE_WRAP ?>" tabindex="0" role="region" aria-label="Ringkasan live per BA">
		<table data-cards class="min-w-full divide-y divide-line-100 text-sm" data-live-team>
			<thead class="bg-paper">
				<tr>
					<th scope="col" data-card="title" class="<?= UI_TH ?>">BA</th>
					<?php if ( ! $past): ?><th scope="col" class="<?= UI_TH ?> text-right">Target harian</th><?php endif; ?>
					<th scope="col" class="<?= UI_TH ?> text-right">Hari live</th>
					<th scope="col" class="<?= UI_TH ?> text-right">Total durasi</th>
					<th scope="col" class="<?= UI_TH ?> text-right">Hari kurang target</th>
					<th scope="col" class="<?= UI_TH ?> text-right">Omzet sementara</th>
					<?php if ($past): ?>
						<th scope="col" class="<?= UI_TH ?> text-right">Omzet final</th>
						<th scope="col" class="<?= UI_TH ?> text-right">Insentif</th>
						<th scope="col" class="<?= UI_TH ?>">Verifikasi</th>
					<?php endif; ?>
					<th scope="col" data-card="actions" class="<?= UI_TH ?>"><span class="sr-only">Aksi</span></th>
				</tr>
			</thead>
			<tbody class="divide-y divide-line-100">
				<?php foreach ($rows as $r): $url = site_url('pdc/live').'?'.http_build_query(array('ba' => $r['id'], 'bulan' => $bulan)); ?>
					<tr class="hover:bg-paper" data-live-ba="<?= (int) $r['id'] ?>">
						<td class="<?= UI_TD ?> whitespace-nowrap"><a href="<?= $url ?>" class="font-medium text-ink-900 underline-offset-2 hover:text-accent-strong hover:underline"><?= html_escape($r['nama_lengkap']) ?></a></td>
						<?php if ( ! $past): ?><td class="<?= UI_TD ?> whitespace-nowrap text-right tabular text-ink-600"><?= $r['menit'] === NULL ? 'Belum diatur' : ($r['menit'] ? jam_menit($r['menit'] * 60) : 'Tanpa target') ?></td><?php endif; ?>
						<td class="<?= UI_TD ?> whitespace-nowrap text-right tabular text-ink-700"><?= angka($r['hari']) ?> <span class="text-xs text-ink-600">(<?= angka($r['sesi']) ?> sesi)</span></td>
						<td class="<?= UI_TD ?> whitespace-nowrap text-right font-medium tabular text-ink-900"><?= jam_menit($r['detik']) ?></td>
						<td class="<?= UI_TD ?> text-right tabular <?= $r['kurang'] ? 'font-medium text-amber-800' : 'text-ink-700' ?>" data-live-ba-short><?= angka($r['kurang']) ?></td>
						<td class="<?= UI_TD ?> whitespace-nowrap text-right tabular text-ink-700"><?= rupiah($r['omzet']) ?></td>
						<?php if ($past): ?>
							<td class="<?= UI_TD ?> whitespace-nowrap text-right font-medium tabular text-ink-900" data-live-ba-final><?= $r['final'] ? rupiah($r['final']['total']) : '—' ?></td>
							<td class="<?= UI_TD ?> whitespace-nowrap text-right" data-live-ba-incentive="<?= $r['insentif']['status'] ?>">
								<?php if ($r['insentif']['status'] === 'tanpa'): ?><span class="text-xs text-ink-600">Belum ada rumus</span>
								<?php else: ?><span class="font-medium tabular text-ink-900"><?= rupiah($r['insentif']['total']) ?></span>
									<?php if ($r['insentif']['status'] === 'perkiraan'): ?><span class="block text-xs text-amber-800">Perkiraan</span><?php endif; ?>
								<?php endif; ?>
							</td>
							<td class="<?= UI_TD ?>"><span class="inline-flex whitespace-nowrap rounded px-2 py-0.5 text-xs font-medium <?= Pdc_live_review_model::TONES[$r['status']] ?>" data-live-ba-status="<?= $r['status'] ?>"><?= Pdc_live_review_model::LABELS[$r['status']] ?></span></td>
						<?php endif; ?>
						<td class="<?= UI_TD ?> whitespace-nowrap text-right"><a href="<?= $url ?>" class="<?= UI_BTN ?>"><?= icon('eye', 'h-4 w-4') ?> Lihat</a></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	</div>
	<?php endif; ?>
</section>
