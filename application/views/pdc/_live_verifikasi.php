<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Kartu "Verifikasi bulan" di halaman live BA untuk bulan yang sudah lewat (Pdc_live::_review, migrasi 086) + modal aksi.
 * Variabel: $review (status, history), $ba (id, nama), $own, $bulan (Y-m), $exports (overview ekspor), $can_verify, $can_settings.
 * BA sendiri: Ajukan (setelah tanggal kunci & semua ekspor terunggah). Supervisor: Setujui / Kembalikan. Admin PDC: Buka kunci.
 */
$status  = $review['status'];
$open    = Pdc_live_export_model::unlock_date($bulan);
$missing = array_column(array_filter($exports ?: array(), function ($a) { return ! $a['ekspor']; }), 'nama_toko');
$label   = tanggal_indo($bulan.'-01', 'bulan');
$button  = function ($aksi, $text, $class, $icon) use ($ba, $bulan, $label) {
	return '<button type="button" class="'.$class.'" data-modal-open="#review-modal" data-title="'.html_escape($text.' · '.$label).'"'
		.' data-fill="'.json_attr(array('aksi' => $aksi, 'ba' => (int) $ba['id'], 'bulan' => $bulan)).'" data-review-action="'.$aksi.'">'
		.icon($icon, 'h-4 w-4').' '.$text.'</button>';
};
$buttons = '';
$hint    = '';
if ($own && in_array($status, array('terbuka', 'dikembalikan'), TRUE)) {
	if (date('Y-m-d') < $open) $hint = 'Bisa diajukan mulai '.tanggal_indo($open, 'short').' '.substr($open, 0, 4).', setelah ekspor bulanan diunggah.';
	elseif ( ! $exports) $hint = 'Tidak ada akun live yang Anda pegang di bulan ini.';
	elseif ($missing) $hint = 'Unggah dulu ekspor bulanan akun: '.implode(', ', $missing).'.';
	else $buttons = $button('ajukan', 'Ajukan ke Supervisor', UI_BTN_PRIMARY, 'check');
}
if ( ! $own && $can_verify && $status === 'diajukan')
	$buttons = $button('setujui', 'Setujui', UI_BTN_PRIMARY, 'check').$button('kembalikan', 'Kembalikan', UI_BTN, 'x');
if ( ! $own && $can_settings && $status === 'disetujui') $buttons = $button('buka', 'Buka kunci', UI_BTN, 'adjust');
$texts = array('terbuka' => $own ? 'Setelah laporan harian dan ekspor bulanan lengkap, ajukan bulan ini ke Supervisor.'
		: 'BA belum mengajukan bulan ini.',
	'diajukan' => 'Laporan harian dan ekspor bulan ini terkunci selama diverifikasi.',
	'disetujui' => 'Angka bulan ini final dan terkunci. Admin PDC bisa membuka kuncinya bila perlu koreksi.',
	'dikembalikan' => $own ? 'Perbaiki sesuai catatan Supervisor, lalu ajukan lagi.' : 'Menunggu BA memperbaiki dan mengajukan lagi.');
?>
<section class="<?= UI_CARD ?> mb-6" aria-labelledby="live-review-title" data-live-review="<?= $status ?>">
	<div class="flex flex-col gap-3 px-5 py-4 sm:flex-row sm:items-center sm:justify-between">
		<div class="min-w-0">
			<div class="flex flex-wrap items-center gap-2">
				<h2 id="live-review-title" class="text-base font-semibold text-ink-900">Verifikasi <?= $label ?></h2>
				<span class="inline-flex items-center whitespace-nowrap rounded px-2 py-0.5 text-xs font-medium <?= Pdc_live_review_model::TONES[$status] ?>" data-live-review-status><?= Pdc_live_review_model::LABELS[$status] ?></span>
			</div>
			<p class="mt-1 text-sm text-ink-600"><?= $texts[$status] ?></p>
			<?php if ($hint): ?><p class="mt-1 text-sm text-amber-900" data-live-review-hint><?= html_escape($hint) ?></p><?php endif; ?>
		</div>
		<?php if ($buttons): ?><div class="flex shrink-0 flex-wrap gap-2"><?= $buttons ?></div><?php endif; ?>
	</div>
	<?php if ($review['history']): ?>
		<ol class="divide-y divide-line-100 border-t border-line-200" aria-label="Riwayat verifikasi" data-live-review-history>
			<?php foreach ($review['history'] as $h): ?>
				<li class="px-5 py-3 text-sm">
					<p class="text-ink-900"><span class="font-medium"><?= Pdc_live_review_model::ACTIONS[$h['aksi']] ?></span>
						<span class="text-ink-600">· <?= html_escape((string) $h['pelaku']) ?> · <?= tanggal_indo(substr($h['pada'], 0, 10), 'short') ?> <span class="tabular"><?= jam($h['pada']) ?></span></span></p>
					<?php if ($h['catatan']): ?><p class="mt-0.5 text-ink-700"><?= html_escape($h['catatan']) ?></p><?php endif; ?>
				</li>
			<?php endforeach; ?>
		</ol>
	<?php endif; ?>
</section>

<?php if ($buttons): ?>
<div id="review-modal" class="fixed inset-0 z-50 hidden items-end justify-center bg-ink-900/40 p-0 sm:items-center sm:p-4" data-modal role="dialog" aria-modal="true" aria-labelledby="review-modal-title">
	<form class="flex max-h-full w-full max-w-lg flex-col rounded-t-lg bg-white shadow-xl sm:rounded-lg" action="<?= site_url('pdc/live/verifikasi/simpan') ?>" data-ajax-form novalidate data-review-form>
		<div class="flex items-center justify-between gap-3 border-b border-line-200 px-5 py-4">
			<h3 id="review-modal-title" class="min-w-0 text-base font-semibold text-ink-900" data-modal-title>Verifikasi</h3>
			<button type="button" class="<?= UI_ICON_BTN ?>" data-modal-close aria-label="Tutup"><?= icon('x', 'h-5 w-5') ?></button>
		</div>
		<div class="space-y-5 px-5 py-4">
			<input type="hidden" name="aksi">
			<input type="hidden" name="ba">
			<input type="hidden" name="bulan">
			<div data-field>
				<label for="rv-catatan" class="<?= UI_LABEL ?>">Catatan</label>
				<textarea id="rv-catatan" name="catatan" rows="3" maxlength="255" class="<?= UI_INPUT ?>" aria-describedby="rv-catatan-help"></textarea>
				<p class="<?= UI_HELP ?>" id="rv-catatan-help">Wajib saat mengembalikan atau membuka kunci — tulis apa yang perlu diperbaiki.</p>
			</div>
		</div>
		<div class="flex justify-end gap-2 border-t border-line-200 px-5 py-4">
			<button type="button" class="<?= UI_BTN ?>" data-modal-close>Batal</button>
			<button type="submit" class="<?= UI_BTN_PRIMARY ?>"><?= icon('check', 'h-4 w-4') ?> Kirim</button>
		</div>
	</form>
</div>
<?php endif; ?>
