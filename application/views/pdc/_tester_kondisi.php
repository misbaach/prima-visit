<?php defined('BASEPATH') OR exit('No direct script access allowed');
/** Pilihan kondisi tester (isi / wadah / kualitas — sama dengan tester retail, Tester_condition_model::OPTIONS) + catatan. */
$groups = array(
	'isi'      => array('Isi tester', 'Perkiraan sisa isi tester yang dipajang.'),
	'wadah'    => array('Wadah / kemasan', 'Botol, tube, tutup, pump, dan label.'),
	'kualitas' => array('Kualitas isi', 'Warna, aroma, dan tekstur.'),
);
?>
<?php foreach ($groups as $name => $g): ?>
	<fieldset data-field>
		<legend class="<?= UI_LABEL ?>"><?= $g[0] ?> <span class="text-red-600">*</span></legend>
		<p class="-mt-0.5 mb-2 text-xs text-ink-600"><?= $g[1] ?></p>
		<div class="grid grid-cols-2 gap-2">
			<?php foreach (array_keys(Tester_condition_model::OPTIONS[$name]) as $opt): ?>
				<label class="flex min-h-11 mouse:lg:min-h-10 cursor-pointer items-center gap-2 rounded-md border border-line-300 px-3 py-2 text-sm text-ink-900 hover:border-line-500 has-[:checked]:border-accent has-[:checked]:bg-brand-pink-50 has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-accent">
					<input type="radio" name="<?= $name ?>" value="<?= html_escape($opt) ?>" required class="h-4 w-4 shrink-0">
					<span><?= html_escape($opt) ?></span>
				</label>
			<?php endforeach; ?>
		</div>
	</fieldset>
<?php endforeach; ?>
<div data-field>
	<label class="<?= UI_LABEL ?>" for="<?= $prefix ?>-catatan">Catatan</label>
	<textarea id="<?= $prefix ?>-catatan" name="catatan" rows="2" maxlength="255" class="<?= UI_INPUT ?>" placeholder="Mis. pump macet, label pudar"></textarea>
</div>
