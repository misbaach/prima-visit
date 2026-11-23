<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Satu bagian checklist kunjungan TL (form tersendiri → Kunjungan_tl::simpan_bagian; skrip assets/js/kunjungan-tl.js).
 * Variabel: $key, $def (Tl_checklist_model::SECTIONS[$key]), $saved (baris tersimpan | NULL), $no (nomor urut), $visit_id
 */
$ans   = $saved ? $saved['jawaban'] : array();
$val   = function ($k) use ($ans) { return isset($ans[$k]) ? (string) $ans[$k] : ''; };
$pill  = 'flex min-h-11 mouse:lg:min-h-10 cursor-pointer items-center justify-center rounded-md border border-line-300 px-2 text-center text-sm text-ink-800 hover:border-line-500 has-[:checked]:border-accent has-[:checked]:bg-brand-pink-50 has-[:checked]:font-medium has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-accent';
$radio = function ($name, $value, $current) { return '<input type="radio" name="'.$name.'" value="'.html_escape($value).'" class="sr-only" '.($current === $value ? 'checked' : '').'>'; };
$tag   = $def['wajib'] ? '<span class="text-xs font-normal text-ink-600">wajib</span>' : '<span class="text-xs font-normal text-ink-600">opsional</span>';
?>
<details class="<?= UI_CARD ?> group" data-section="<?= $key ?>" <?= $saved ? '' : 'open' ?>>
	<summary class="flex min-h-12 cursor-pointer list-none items-center justify-between gap-3 px-5 py-4 [&::-webkit-details-marker]:hidden">
		<span class="flex min-w-0 items-center gap-2">
			<span class="grid h-6 w-6 shrink-0 place-items-center rounded-full text-xs <?= $saved ? 'bg-brand-mint-600 text-white' : 'bg-line-200 text-ink-600' ?>" data-section-dot><?= $saved ? icon('check', 'h-3.5 w-3.5') : $no ?></span>
			<span class="min-w-0"><span class="block font-semibold text-ink-900"><?= html_escape($def['judul']) ?> <?= $tag ?></span>
				<span class="block text-xs text-ink-600" data-section-status><?= $saved ? 'Tersimpan '.substr($saved['disimpan_pada'], 11, 5) : 'Belum diisi' ?></span></span>
		</span>
		<?= icon('chevron-down', 'h-5 w-5 shrink-0 text-ink-500 transition-transform group-open:rotate-180') ?>
	</summary>
	<form action="<?= site_url('kunjungan-tl/simpan_bagian') ?>" data-ajax-form data-reset="false" data-reload="false" data-section-form novalidate class="space-y-4 border-t border-line-200 px-5 py-4">
		<input type="hidden" name="bagian" value="<?= $key ?>" data-keep>

		<?php if ($def['tipe'] === 'rating'): ?>
			<?php foreach ($def['butir'] as $k => $label): ?>
				<fieldset data-field>
					<legend class="text-sm font-medium text-ink-900"><?= html_escape($label) ?></legend>
					<div class="mt-1.5 grid grid-cols-3 gap-2">
						<?php foreach (Tl_checklist_model::RATING as $opt): ?><label class="<?= $pill ?>"><?= $radio('jawaban['.$k.']', $opt, $val($k)) ?><?= $opt ?></label><?php endforeach; ?>
					</div>
				</fieldset>
			<?php endforeach; ?>
		<?php elseif ($def['tipe'] === 'kompetitor'): ?>
			<?php foreach ($def['butir'] as $k => $label): ?>
				<fieldset data-field>
					<legend class="text-sm font-medium text-ink-900"><?= html_escape($label) ?></legend>
					<div class="mt-1.5 grid max-w-xs grid-cols-2 gap-2">
						<?php foreach (Tl_checklist_model::YESNO as $opt): ?><label class="<?= $pill ?>"><?= $radio('jawaban['.$k.']', $opt, $val($k)) ?><?= $opt ?></label><?php endforeach; ?>
					</div>
					<div data-field class="mt-2">
						<label for="<?= $key.'-'.$k ?>-ket" class="sr-only">Keterangan <?= html_escape($label) ?></label>
						<input id="<?= $key.'-'.$k ?>-ket" name="jawaban[<?= $k ?>_ket]" type="text" maxlength="255" value="<?= html_escape($val($k.'_ket')) ?>" class="<?= UI_INPUT ?> !mt-0" placeholder="Bila ya: merek / produk / bentuk promonya">
					</div>
				</fieldset>
			<?php endforeach; ?>
			<div data-field>
				<label for="<?= $key ?>-harga" class="<?= UI_LABEL ?>">Harga kompetitor <span class="text-xs font-normal text-ink-600">(bila dicatat)</span></label>
				<input id="<?= $key ?>-harga" name="jawaban[harga]" type="text" maxlength="255" value="<?= html_escape($val('harga')) ?>" class="<?= UI_INPUT ?>" placeholder="Mis. Sunscreen merek X 50 ml Rp 65.000">
			</div>
		<?php else: ?>
			<fieldset data-field>
				<legend class="text-sm font-medium text-ink-900">Nilai keseluruhan kunjungan <span class="text-red-600">*</span></legend>
				<div class="mt-1.5 grid max-w-sm grid-cols-3 gap-2">
					<?php foreach (Tl_checklist_model::NILAI as $opt): ?><label class="<?= $pill ?>"><?= $radio('jawaban[nilai]', $opt, $val('nilai')) ?><?= $opt ?></label><?php endforeach; ?>
				</div>
			</fieldset>
			<div data-field>
				<label for="kes-catatan" class="<?= UI_LABEL ?>">Catatan untuk BA <span class="text-red-600">*</span></label>
				<textarea id="kes-catatan" name="jawaban[catatan_ba]" rows="3" maxlength="500" class="<?= UI_INPUT ?>" placeholder="Hal yang sudah baik & yang perlu diperbaiki — tampil di dashboard BA."><?= html_escape($val('catatan_ba')) ?></textarea>
			</div>
			<div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
				<div data-field class="sm:col-span-2">
					<label for="kes-tindak" class="<?= UI_LABEL ?>">Tindak lanjut <span class="text-xs font-normal text-ink-600">(opsional)</span></label>
					<input id="kes-tindak" name="jawaban[tindak_lanjut]" type="text" maxlength="255" value="<?= html_escape($val('tindak_lanjut')) ?>" class="<?= UI_INPUT ?>" placeholder="Mis. ajukan tester pengganti, rapikan display rak 2">
				</div>
				<div data-field>
					<label for="kes-tenggat" class="<?= UI_LABEL ?>">Tenggat</label>
					<input id="kes-tenggat" name="jawaban[tenggat]" type="date" min="<?= date('Y-m-d') ?>" value="<?= html_escape($val('tenggat')) ?>" class="<?= UI_INPUT ?>">
				</div>
			</div>
		<?php endif; ?>

		<?php if ($def['tipe'] !== 'kesimpulan'): ?>
			<div data-field>
				<label for="<?= $key ?>-catatan" class="<?= UI_LABEL ?>">Catatan <span class="text-xs font-normal text-ink-600">(opsional)</span></label>
				<textarea id="<?= $key ?>-catatan" name="catatan" rows="2" maxlength="500" class="<?= UI_INPUT ?>"><?= html_escape($saved ? (string) $saved['catatan'] : '') ?></textarea>
			</div>
			<div class="space-y-2">
				<?php if ($saved && $saved['foto']): $src = site_url('kunjungan-tl/foto/'.$visit_id.'/'.$key).'?v='.strtotime($saved['disimpan_pada']); ?>
					<a href="<?= $src ?>" target="_blank" rel="noopener" class="inline-flex items-center gap-3 rounded-lg border border-line-200 p-2 text-sm text-ink-700 hover:bg-paper" data-saved-photo>
						<img src="<?= $src ?>" alt="Foto <?= html_escape(strtolower($def['judul'])) ?> tersimpan" class="h-14 w-14 rounded-md object-cover"><span>Foto tersimpan — pilih foto baru di bawah untuk mengganti</span>
					</a>
				<?php endif; ?>
				<?php $this->load->view('partials/photo_input', array('name' => 'foto', 'id' => 'ph-'.$key, 'label' => 'Foto '.strtolower($def['judul']), 'optional' => ! $def['foto_wajib'] || ($saved && $saved['foto']),
					'hint' => $def['foto_wajib'] ? 'Wajib: foto display yang memperlihatkan penataan produk di rak / counter.' : 'Opsional, sebagai bukti kondisi di toko.',
					'attrs' => 'data-max-side="1600"'.($def['foto_wajib'] && ! ($saved && $saved['foto']) ? ' data-photo-required' : ''))); ?>
			</div>
		<?php endif; ?>

		<div class="flex justify-end">
			<button type="submit" class="<?= UI_BTN_PRIMARY ?>"><?= icon('check', 'h-4 w-4') ?> Simpan bagian</button>
		</div>
	</form>
</details>
