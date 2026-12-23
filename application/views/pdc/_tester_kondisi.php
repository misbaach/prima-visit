<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Pilihan kondisi tester (isi / wadah / kualitas — sama dengan tester retail, Tester_condition_model::OPTIONS) sebagai pil + catatan.
 * Variabel: $prefix (awalan id), $hint (opsional: keterangan di atas pilihan, mis. "berlaku untuk semua tester").
 */
$groups = array('isi' => 'Isi', 'wadah' => 'Wadah', 'kualitas' => 'Kualitas');
$pill = 'inline-flex min-h-11 cursor-pointer items-center rounded-full border border-line-300 bg-white px-4 text-sm text-ink-800 transition-colors hover:border-line-500'
	.' has-[:checked]:border-accent has-[:checked]:bg-brand-pink-50 has-[:checked]:font-semibold has-[:checked]:text-accent-strong'
	.' has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-accent mouse:lg:min-h-9';
?>
<div class="space-y-4" data-tester-kondisi>
	<?php if ( ! empty($hint)): ?><p class="text-sm font-semibold text-ink-900"><?= html_escape($hint) ?></p><?php endif; ?>
	<?php foreach ($groups as $name => $label): ?>
		<fieldset data-field>
			<legend class="mb-2 text-sm text-ink-700"><?= $label ?> <span class="text-red-600" aria-hidden="true">*</span></legend>
			<div class="flex flex-wrap gap-2">
				<?php foreach (array_keys(Tester_condition_model::OPTIONS[$name]) as $opt): ?>
					<label class="<?= $pill ?>">
						<input type="radio" name="<?= $name ?>" value="<?= html_escape($opt) ?>" required class="sr-only">
						<span><?= html_escape($opt) ?></span>
					</label>
				<?php endforeach; ?>
			</div>
		</fieldset>
	<?php endforeach; ?>
</div>
<div data-field>
	<label class="<?= UI_LABEL ?>" for="<?= $prefix ?>-catatan">Catatan <span class="font-normal text-ink-600">(opsional)</span></label>
	<textarea id="<?= $prefix ?>-catatan" name="catatan" rows="2" maxlength="255" class="<?= UI_INPUT ?>" placeholder="Mis. pump macet, label pudar"></textarea>
</div>
