<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Pengaturan → Template WA (Pdc_template::index, migrasi 075 — izin pdc.settings; di dalam views/pdc/pengaturan.php).
 * Variabel: $rows (semua template). Template tidak dihapus, hanya dinonaktifkan (follow up lama tetap menunjuk ke sana).
 */
?>

<div class="mb-4 flex flex-wrap items-start justify-between gap-3">
	<div class="min-w-0">
		<h2 class="text-lg font-semibold text-ink-900">Template WA</h2>
		<p class="max-w-3xl text-sm text-ink-600">Pesan siap pakai untuk follow up WhatsApp. BA memilih template lalu masih bisa mengubah
			pesannya sebelum dikirim.</p>
	</div>
	<button type="button" class="<?= UI_BTN_PRIMARY ?>" data-modal-open="#template-modal" data-title="Tambah template"
		data-fill="<?= json_attr(array('aktif' => 1, 'jenis' => 'umum')) ?>" data-template-add><?= icon('plus', 'h-4 w-4') ?> Tambah template</button>
</div>

<section class="<?= UI_CARD ?>">
	<ul class="divide-y divide-line-100">
		<?php foreach ($rows as $t): ?>
			<li class="flex flex-wrap items-start justify-between gap-3 px-5 py-4" data-template="<?= $t['id'] ?>">
				<div class="min-w-0 flex-1 basis-80">
					<p class="flex flex-wrap items-center gap-2">
						<span class="font-medium text-ink-900"><?= html_escape($t['nama']) ?></span>
						<span class="rounded bg-line-100 px-1.5 py-0.5 text-xs text-ink-700"><?= Pdc_template::JENIS[$t['jenis']] ?></span>
						<?= $t['aktif'] ? '' : status_badge('Nonaktif') ?>
					</p>
					<p class="mt-1 whitespace-pre-line break-words text-sm text-ink-700"><?= html_escape($t['isi']) ?></p>
				</div>
				<button type="button" class="<?= UI_BTN ?>" data-modal-open="#template-modal" data-title="Ubah template" data-template-edit
					data-fill="<?= json_attr(array('id' => $t['id'], 'nama' => $t['nama'], 'jenis' => $t['jenis'], 'isi' => $t['isi'], 'aktif' => (int) $t['aktif'])) ?>"><?= icon('pencil', 'h-4 w-4') ?> Ubah</button>
			</li>
		<?php endforeach; ?>
	</ul>
	<p class="border-t border-line-200 px-5 py-3 text-xs text-ink-600">
		Variabel: <?php foreach (Wa_message::VARIABLES as $k => $v): ?><code class="font-mono text-ink-800">{<?= $k ?>}</code> <?= html_escape($v) ?>; <?php endforeach; ?>
		"Dipakai untuk" menentukan template yang otomatis terpilih di Tugas Hari Ini.
	</p>
</section>

<div id="template-modal" class="fixed inset-0 z-50 hidden items-end justify-center bg-ink-900/40 p-0 sm:items-center sm:p-4" data-modal role="dialog" aria-modal="true" aria-labelledby="template-title">
	<form class="flex max-h-full w-full max-w-xl flex-col rounded-t-lg bg-white shadow-xl sm:rounded-lg" action="<?= site_url('pdc/template/simpan') ?>" data-ajax-form novalidate data-template-form>
		<div class="flex items-center justify-between border-b border-line-200 px-5 py-4">
			<h3 id="template-title" class="text-base font-semibold text-ink-900" data-modal-title>Template</h3>
			<button type="button" class="<?= UI_ICON_BTN ?>" data-modal-close aria-label="Tutup"><?= icon('x', 'h-5 w-5') ?></button>
		</div>
		<div class="scrollbar-thin grid grid-cols-1 gap-4 overflow-y-auto px-5 py-4 sm:grid-cols-2">
			<input type="hidden" name="id">
			<div data-field>
				<label for="tp-nama" class="<?= UI_LABEL ?>">Nama template <span class="text-red-600">*</span></label>
				<input id="tp-nama" name="nama" type="text" maxlength="80" required class="<?= UI_INPUT ?>">
			</div>
			<div data-field>
				<label for="tp-jenis" class="<?= UI_LABEL ?>">Dipakai untuk</label>
				<select id="tp-jenis" name="jenis" class="<?= UI_INPUT ?>">
					<?php foreach (Pdc_template::JENIS as $k => $v): ?><option value="<?= $k ?>"><?= $v ?></option><?php endforeach; ?>
				</select>
			</div>
			<div class="sm:col-span-2" data-field>
				<label for="tp-isi" class="<?= UI_LABEL ?>">Isi pesan <span class="text-red-600">*</span></label>
				<textarea id="tp-isi" name="isi" rows="6" maxlength="<?= Wa_message::MAX_LENGTH ?>" required class="<?= UI_INPUT ?>"></textarea>
				<p class="<?= UI_HELP ?>">Gunakan <?= implode(', ', array_map(function ($v) { return '{'.$v.'}'; }, array_keys(Wa_message::VARIABLES))) ?>.</p>
			</div>
			<label class="flex min-h-11 items-center gap-2 text-sm text-ink-900 sm:col-span-2">
				<input type="checkbox" name="aktif" value="1" class="h-5 w-5 rounded border-line-500 text-accent focus:ring-accent"> Aktif (bisa dipilih saat membuat follow up)
			</label>
		</div>
		<div class="flex justify-end gap-2 border-t border-line-200 px-5 py-4">
			<button type="button" class="<?= UI_BTN ?>" data-modal-close>Batal</button>
			<button type="submit" class="<?= UI_BTN_PRIMARY ?>"><?= icon('check', 'h-4 w-4') ?> Simpan</button>
		</div>
	</form>
</div>
