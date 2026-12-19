<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Bagian "Ekspor bulanan" di halaman live BA untuk bulan yang sudah lewat (Pdc_live::_exports, migrasi 085) + modal unggah.
 * Variabel: $exports (Pdc_live_export_model::overview), $bulan (Y-m), $can_upload (BA sendiri / pdc.live_settings).
 */
$platform = Pdc_live_setting_model::PLATFORMS;
$open     = Pdc_live_export_model::unlock_date($bulan);
$opened   = date('Y-m-d') >= $open;
$label    = tanggal_indo($bulan.'-01', 'bulan');
$open_txt = tanggal_indo($open, 'short').' '.substr($open, 0, 4);
$final    = array_sum(array_map(function ($a) { return $a['ekspor'] ? (int) $a['ekspor']['omzet'] : 0; }, $exports));
$upload   = $can_upload && $opened;
?>
<section class="<?= UI_CARD ?> mb-6" aria-labelledby="live-export-title" data-live-exports>
	<div class="flex flex-col gap-1 border-b border-line-200 px-5 py-4 sm:flex-row sm:items-end sm:justify-between">
		<div>
			<h2 id="live-export-title" class="text-base font-semibold text-ink-900">Ekspor bulanan Seller Center</h2>
			<p class="text-sm text-ink-600">Angka final <?= $label ?> diambil dari file ekspor tiap akun, diunggah mulai <?= $open_txt ?>.</p>
		</div>
		<?php if ($exports): ?>
			<p class="text-sm text-ink-600">Omzet final: <b class="tabular text-ink-900" data-live-export-total><?= rupiah($final) ?></b></p>
		<?php endif; ?>
	</div>
	<?php if ( ! $opened): ?>
		<p class="mx-5 mt-4 flex items-start gap-2 rounded-lg bg-amber-100/70 px-4 py-3 text-sm text-amber-900" data-live-export-locked>
			<?= icon('clock', 'mt-0.5 h-4 w-4 shrink-0') ?> Ekspor <?= $label ?> baru bisa diunggah mulai <?= $open_txt ?>, agar angka platform (batal & atribusi) sudah stabil.</p>
	<?php endif; ?>
	<?php if ( ! $exports): ?>
		<?= empty_state('Tidak ada akun live di '.$label, 'BA ini tidak memegang akun live pada bulan tersebut.', 'play') ?>
	<?php else: ?>
	<div class="<?= UI_TABLE_WRAP ?>" tabindex="0" role="region" aria-label="Ekspor bulanan per akun">
		<table data-cards class="min-w-full divide-y divide-line-100 text-sm">
			<thead class="bg-paper">
				<tr>
					<th scope="col" data-card="title" class="<?= UI_TH ?>">Akun</th>
					<th scope="col" class="<?= UI_TH ?>">Status</th>
					<th scope="col" class="<?= UI_TH ?> text-right">Omzet final</th>
					<th scope="col" data-card="actions" class="<?= UI_TH ?>"><span class="sr-only">Aksi</span></th>
				</tr>
			</thead>
			<tbody class="divide-y divide-line-100">
				<?php foreach ($exports as $a): $e = $a['ekspor']; ?>
					<tr data-live-export="<?= (int) $a['id'] ?>" data-live-export-status="<?= $e ? ($a['tanda'] ? 'tanda' : 'cocok') : 'belum' ?>">
						<td class="<?= UI_TD ?>">
							<span class="font-medium text-ink-900"><?= html_escape($a['nama_toko']) ?></span>
							<span class="ml-1 rounded bg-line-100 px-1.5 py-0.5 text-xs text-ink-700"><?= $platform[$a['platform']] ?></span>
						</td>
						<td class="<?= UI_TD ?>">
							<?php if ( ! $e): ?>
								<span class="inline-flex items-center gap-1 whitespace-nowrap rounded bg-amber-100 px-2 py-0.5 text-xs font-medium text-amber-900"><?= icon('warning', 'h-3.5 w-3.5') ?> Belum diunggah</span>
							<?php else: ?>
								<?php if ($a['tanda']): ?>
									<span class="inline-flex items-center gap-1 whitespace-nowrap rounded bg-amber-100 px-2 py-0.5 text-xs font-medium text-amber-900"><?= icon('warning', 'h-3.5 w-3.5') ?> <?= $a['tanda'] ?> tanda</span>
								<?php else: ?>
									<span class="inline-flex items-center gap-1 whitespace-nowrap rounded bg-brand-mint-50 px-2 py-0.5 text-xs font-medium text-brand-mint-800"><?= icon('check', 'h-3.5 w-3.5') ?> Cocok</span>
								<?php endif; ?>
								<p class="mt-1 text-xs text-ink-600">Diunggah <?= tanggal_indo(substr($e['diunggah_pada'], 0, 10), 'short') ?> · <?= html_escape((string) $e['pengunggah']) ?></p>
							<?php endif; ?>
						</td>
						<td class="<?= UI_TD ?> whitespace-nowrap text-right font-medium tabular text-ink-900"><?= $e ? rupiah($e['omzet']) : '—' ?></td>
						<td class="<?= UI_TD ?> whitespace-nowrap text-right">
							<div class="flex flex-wrap justify-end gap-2">
								<?php if ($e): ?><a href="<?= site_url('pdc/live/ekspor/lihat/'.$e['id']) ?>" class="<?= UI_BTN ?>" data-live-export-view><?= icon('eye', 'h-4 w-4') ?> Lihat</a><?php endif; ?>
								<?php if ($upload): ?>
									<button type="button" class="<?= $e ? UI_BTN : UI_BTN_PRIMARY ?>" data-modal-open="#export-modal"
										data-title="<?= html_escape('Unggah ekspor '.$a['nama_toko'].' · '.$platform[$a['platform']]) ?>"
										data-fill="<?= json_attr(array('akun_id' => (int) $a['id'], 'bulan' => $bulan)) ?>" data-live-export-upload><?= icon('upload', 'h-4 w-4') ?> <?= $e ? 'Unggah ulang' : 'Unggah' ?></button>
								<?php endif; ?>
							</div>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	</div>
	<?php endif; ?>
</section>

<?php if ($upload && $exports): ?>
<div id="export-modal" class="fixed inset-0 z-50 hidden items-end justify-center bg-ink-900/40 p-0 sm:items-center sm:p-4" data-modal role="dialog" aria-modal="true" aria-labelledby="export-modal-title">
	<form class="flex max-h-full w-full max-w-lg flex-col rounded-t-lg bg-white shadow-xl sm:rounded-lg" action="<?= site_url('pdc/live/ekspor/unggah') ?>" novalidate data-export-form>
		<div class="flex items-center justify-between gap-3 border-b border-line-200 px-5 py-4">
			<h3 id="export-modal-title" class="min-w-0 text-base font-semibold text-ink-900" data-modal-title>Unggah ekspor</h3>
			<button type="button" class="<?= UI_ICON_BTN ?>" data-modal-close aria-label="Tutup"><?= icon('x', 'h-5 w-5') ?></button>
		</div>
		<div class="scrollbar-thin space-y-5 overflow-y-auto px-5 py-4">
			<input type="hidden" name="akun_id">
			<input type="hidden" name="bulan">
			<input type="hidden" name="simpan">
			<div data-field>
				<label for="ex-berkas" class="<?= UI_LABEL ?>">File ekspor <?= $label ?> (.csv) <span class="text-red-600">*</span></label>
				<input id="ex-berkas" type="file" name="berkas" accept=".csv,text/csv" required class="<?= UI_INPUT ?>" aria-describedby="ex-berkas-help">
				<p class="<?= UI_HELP ?>" id="ex-berkas-help">Unduh dari Seller Center (sub-akun live) dengan periode <?= rentang_tanggal($bulan.'-01', date('Y-m-t', strtotime($bulan.'-01'))) ?>.
					Unggah file aslinya — jangan dibuka lalu disimpan ulang di Excel.</p>
			</div>
			<div class="hidden" tabindex="-1" data-export-preview></div>
		</div>
		<div class="flex justify-end gap-2 border-t border-line-200 px-5 py-4">
			<button type="button" class="<?= UI_BTN ?>" data-modal-close>Batal</button>
			<button type="submit" class="<?= UI_BTN_PRIMARY ?>"><?= icon('upload', 'h-4 w-4') ?> <span data-export-submit>Periksa file</span></button>
		</div>
	</form>
</div>
<?= page_script('pdc-live-ekspor') ?>
<?php endif; ?>
