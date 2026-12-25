<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Isian template WhatsApp Retail (revisi UI 25 Des 2026) — dipakai modal template bersama (Admin) & panel "Template saya" (BA):
 * nama, jenis, pesan, tombol "Sisipkan data customer" (variabel di posisi kursor) dan pratinjau dengan contoh data
 * (form[data-fu-sample-vars], assets/js/follow-up.js). Variabel: $fid (awalan id), $shared (TRUE = template bersama + centang Aktif).
 */
$chip = 'inline-flex min-h-11 items-center rounded-full border border-brand-pink-200 bg-brand-pink-50 px-3 text-sm font-medium text-accent-strong transition-colors hover:bg-brand-pink-100 mouse:lg:min-h-8';
?>
<input type="hidden" name="id"><input type="hidden" name="bersama" value="<?= $shared ? '1' : '0' ?>" data-keep>
<div data-field>
	<label for="<?= $fid ?>-nama" class="<?= UI_LABEL ?>">Nama template <span class="text-red-600">*</span></label>
	<input id="<?= $fid ?>-nama" name="nama" type="text" maxlength="80" required autocomplete="off" class="<?= UI_INPUT ?>">
</div>
<div data-field>
	<label for="<?= $fid ?>-jenis" class="<?= UI_LABEL ?>">Dipakai untuk <span class="text-red-600">*</span></label>
	<select id="<?= $fid ?>-jenis" name="jenis" class="<?= UI_INPUT ?>">
		<?php foreach (Retail_wa_template_model::KINDS as $k => $label): ?><option value="<?= $k ?>"><?= $label ?></option><?php endforeach; ?>
	</select>
	<p class="<?= UI_HELP ?>">Follow up dari LogBook & follow up otomatis memakai template yang jenisnya cocok, bila tidak ada: umum.</p>
</div>
<div data-field>
	<label for="<?= $fid ?>-isi" class="<?= UI_LABEL ?>">Pesan <span class="text-red-600">*</span></label>
	<textarea id="<?= $fid ?>-isi" name="isi" rows="6" maxlength="<?= Wa_message::MAX_LENGTH ?>" required class="<?= UI_INPUT ?> leading-relaxed" data-tpl-isi></textarea>
</div>
<div>
	<p id="<?= $fid ?>-vars" class="text-sm text-ink-600">Sisipkan data customer</p>
	<div class="mt-1.5 flex flex-wrap gap-2" role="group" aria-labelledby="<?= $fid ?>-vars">
		<?php foreach (array_keys(Wa_message::RETAIL_VARIABLES) as $v): ?>
			<button type="button" class="<?= $chip ?>" data-tpl-var="<?= $v ?>" title="<?= html_escape(Wa_message::RETAIL_VARIABLES[$v]) ?>">{<?= $v ?>}</button>
		<?php endforeach; ?>
	</div>
	<p class="<?= UI_HELP ?>">{nama_ba} otomatis menjadi nama panggilan BA yang mengirim.</p>
</div>
<div>
	<p class="text-sm text-ink-600">Pratinjau</p>
	<p class="mt-1.5 min-h-[4.5rem] whitespace-pre-line break-words rounded-md bg-brand-mint-50 px-3 py-2 text-sm leading-relaxed text-ink-800" aria-live="polite" data-tpl-preview></p>
</div>
<?php if ($shared): ?>
	<label class="flex min-h-11 items-center gap-2 text-sm text-ink-900">
		<input type="checkbox" name="aktif" value="1" class="h-4 w-4 rounded border-line-500 text-accent focus:ring-accent"> Aktif — bisa dipilih semua BA
	</label>
<?php endif; ?>
