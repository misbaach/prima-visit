<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Langkah 2 Input LogBook: kulit customer (opsional — tipe kulit, keluhan/kebutuhan, skincare, catatan lain) & topik edukasi
 * (wajib minimal satu: pilihan dan/atau materi lain yang diketik). Variabel: $opsi, $topics
 */
$chip = 'relative inline-flex min-h-12 cursor-pointer items-center rounded-full border-2 border-line-200 bg-white px-4 text-base text-ink-900 transition-colors hover:border-line-300 has-[:checked]:border-accent has-[:checked]:bg-brand-pink-50 has-[:checked]:text-accent-strong has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-accent mouse:lg:min-h-10 mouse:lg:text-sm';
$input = 'absolute inset-0 h-full w-full cursor-pointer appearance-none rounded-full opacity-0';
?>
<section class="hidden space-y-4" data-step="2">
	<p class="rounded-xl bg-sky-50 px-4 py-3 text-sm text-sky-900">Kulit customer <b class="font-semibold">opsional</b>, isi yang sempat ditanyakan saja.
		Topik edukasi wajib dipilih minimal satu.</p>

	<div class="<?= UI_CARD ?> rounded-xl p-5 sm:p-6">
		<h2 class="text-lg font-semibold text-ink-900">Kulit customer</h2>
		<fieldset class="mt-4">
			<legend class="<?= UI_LABEL ?>">Tipe kulit</legend>
			<div class="mt-2 flex flex-wrap gap-2">
				<?php foreach (array_merge(array('' => 'Belum tahu'), array_combine($opsi['tipe_kulit'], $opsi['tipe_kulit'])) as $v => $l): ?>
					<label class="<?= $chip ?>"><input type="radio" name="tipe_kulit" value="<?= html_escape($v) ?>" class="<?= $input ?>" <?= $v === '' ? 'checked' : '' ?>><?= html_escape($l) ?></label>
				<?php endforeach; ?>
			</div>
		</fieldset>
		<fieldset class="mt-5">
			<legend class="<?= UI_LABEL ?>">Keluhan / kebutuhan <span class="font-normal text-ink-600">(boleh lebih dari satu)</span></legend>
			<p class="mt-1 hidden text-sm text-ink-600" data-need-last></p>
			<div class="mt-2 flex flex-wrap gap-2">
				<?php foreach ($opsi['kebutuhan'] as $k): ?>
					<label class="<?= $chip ?>"><input type="checkbox" name="kebutuhan[]" value="<?= html_escape($k) ?>" class="<?= $input ?> peer"><span class="hidden peer-checked:inline">✓&nbsp;</span><?= html_escape($k) ?></label>
				<?php endforeach; ?>
			</div>
		</fieldset>
		<div class="mt-5">
			<label for="skincare_sebelumnya" class="<?= UI_LABEL ?>">Skincare yang dipakai sekarang</label>
			<input id="skincare_sebelumnya" name="skincare_sebelumnya" type="text" maxlength="255" class="<?= UI_INPUT ?> mt-1.5 min-h-12" placeholder="Mis. sabun muka biasa">
		</div>
		<button type="button" class="mt-4 inline-flex min-h-11 items-center text-base font-semibold text-accent-strong underline underline-offset-2" aria-expanded="false" aria-controls="lb-need-other" data-reveal="#lb-need-other">+ Catatan kebutuhan lain</button>
		<div id="lb-need-other" class="hidden">
			<label for="kebutuhan_lain" class="<?= UI_LABEL ?>">Kebutuhan lain</label>
			<textarea id="kebutuhan_lain" name="kebutuhan_lain" rows="2" maxlength="255" class="<?= UI_INPUT ?> mt-1.5" aria-describedby="kebutuhan-lain-help" placeholder="Kebutuhan yang tidak ada di pilihan, mis. kulit gatal setelah pakai sabun mandi"></textarea>
			<p id="kebutuhan-lain-help" class="mt-1 flex justify-between gap-2 text-xs text-ink-600"><span>Tulis dengan kata-kata customer bila perlu.</span><span class="tabular" data-need-count>0/255</span></p>
		</div>
	</div>

	<div class="<?= UI_CARD ?> rounded-xl p-5 sm:p-6" data-topics>
		<h2 class="text-lg font-semibold text-ink-900">Topik edukasi yang disampaikan</h2>
		<div class="mt-3 flex flex-wrap gap-2">
			<?php foreach ($topics as $t): ?>
				<button type="button" class="inline-flex min-h-12 items-center rounded-xl border-2 border-line-200 bg-white px-4 text-left text-base text-ink-900 transition-colors hover:border-line-300 aria-pressed:border-accent aria-pressed:bg-brand-pink-50 aria-pressed:text-accent-strong mouse:lg:min-h-10 mouse:lg:text-sm"
					aria-pressed="false" data-topic="<?= html_escape($t) ?>"><span class="hidden" data-topic-check>✓&nbsp;</span><?= html_escape($t) ?></button>
			<?php endforeach; ?>
		</div>
		<button type="button" class="mt-4 inline-flex min-h-11 items-center text-base font-semibold text-accent-strong underline underline-offset-2" aria-expanded="false" aria-controls="lb-topic-other" data-reveal="#lb-topic-other">+ Tulis materi lain</button>
		<div id="lb-topic-other" class="hidden">
			<label for="topik_edukasi" class="<?= UI_LABEL ?>">Materi lain</label>
			<textarea id="topik_edukasi" name="topik_edukasi" rows="2" class="<?= UI_INPUT ?> mt-1.5" placeholder="Mis. cara pakai sunscreen 2 jari, reapply tiap 3 jam"></textarea>
		</div>
		<p class="mt-2 hidden text-sm text-red-700" data-error="topik_edukasi">Pilih atau tulis minimal satu topik edukasi.</p>
	</div>
</section>
