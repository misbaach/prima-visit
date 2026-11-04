<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Input satu foto yang dikompres di browser sebelum dikirim (assets/js/photo-input.js; disimpan Photo_upload).
 * Variabel: $name, $label, $hint, $class (opsional, mis. 'hidden'), $attrs (opsional, atribut HTML tambahan pada pembungkus — sudah aman),
 *           $optional (opsional, TRUE = tanpa tanda wajib *; tulis "(opsional)" di judul bagiannya), $id (opsional, awalan id unik)
 */
$id = isset($id) ? $id : 'ph-'.$name;   // $id opsional: beberapa input foto bernama sama di satu halaman
?>
<div data-field data-photo-field class="<?= isset($class) ? $class : '' ?>" <?= isset($attrs) ? $attrs : '' ?>>
	<span class="<?= UI_LABEL ?>" id="<?= $id ?>-label"><?= html_escape($label) ?> <?= empty($optional) ? '<span class="text-red-600" aria-hidden="true">*</span>' : '' ?></span>
	<p class="<?= UI_HELP ?>" id="<?= $id ?>-help"><?= html_escape($hint) ?></p>
	<label class="mt-2 flex min-h-11 cursor-pointer items-center justify-center gap-2 rounded-lg border-2 border-dashed border-line-500 bg-paper px-4 py-5 text-sm font-medium text-ink-700 transition-colors hover:border-accent hover:text-accent-strong focus-within:ring-2 focus-within:ring-accent" data-photo-pick>
		<?= icon('camera', 'h-5 w-5') ?> <span>Ambil atau pilih foto</span>
		<input type="file" name="<?= html_escape($name) ?>" accept="image/*" class="sr-only" aria-labelledby="<?= $id ?>-label" aria-describedby="<?= $id ?>-help" data-photo-input>
	</label>
	<div class="mt-2 hidden items-center gap-3 rounded-lg border border-line-200 p-2" data-photo-preview>
		<img alt="Pratinjau <?= html_escape(lcfirst($label)) ?>" class="h-20 w-20 shrink-0 rounded-md bg-line-100 object-cover" data-photo-img>
		<div class="min-w-0 flex-1 text-sm">
			<p class="font-medium text-ink-900" data-photo-status>Foto siap dikirim</p>
			<p class="text-xs text-ink-600" data-photo-info></p>
		</div>
		<button type="button" class="<?= UI_BTN ?> shrink-0" data-photo-change><?= icon('refresh', 'h-4 w-4') ?> Ganti</button>
	</div>
</div>
