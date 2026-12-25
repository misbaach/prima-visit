<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Tab "Template WA" halaman Follow up — Admin (Follow_up_template::index, migrasi 094; revisi UI 25 Des 2026): template bersama
 * untuk semua BA dalam kartu dua kolom, tambah / ubah / nonaktifkan lewat modal #template-shared (tidak dihapus).
 * Variabel: $shared (aktif & nonaktif), $sample (contoh isi), $due, $can_template.
 */
$fill = function (array $t) {
	return json_attr(array('id' => (int) $t['id'], 'nama' => $t['nama'], 'jenis' => $t['jenis'], 'isi' => $t['isi'], 'aktif' => (bool) $t['aktif']));
};
?>

<?php $this->load->view('follow_up/_tabs', array('active' => 'template')); ?>

<section class="group/tpl" aria-labelledby="tpl-shared-title" data-tpl-shared data-tpl-page>
	<div class="mb-4 flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
		<div class="min-w-0">
			<h2 id="tpl-shared-title" class="text-lg font-semibold text-ink-900">Template bersama</h2>
			<p class="text-sm text-ink-600">Dipakai semua BA Retail. Template pribadi BA dipakai lebih dulu bila ada.</p>
		</div>
		<div class="flex flex-wrap items-center gap-x-4 gap-y-2">
			<label class="flex min-h-11 cursor-pointer items-center gap-2 text-sm text-ink-900">
				<input type="checkbox" class="h-5 w-5 rounded border-line-500 text-accent focus:ring-accent" data-fu-sample-toggle> Tampilkan contoh isi</label>
			<button type="button" class="<?= UI_BTN_PRIMARY ?>" data-modal-open="#template-shared" data-title="Tambah template bersama"
				data-fill="<?= json_attr(array('jenis' => 'umum', 'aktif' => TRUE)) ?>" data-tpl-add-shared><?= icon('plus', 'h-4 w-4') ?> Tambah template</button>
		</div>
	</div>
	<?php if ( ! $shared): ?>
		<div class="<?= UI_CARD ?>"><?= empty_state('Belum ada template bersama', 'Tambahkan pesan siap pakai untuk semua BA.', 'document') ?></div>
	<?php else: ?>
		<div class="grid gap-4 lg:grid-cols-2">
			<?php foreach ($shared as $t): ?>
				<?php $this->load->view('follow_up/_template_card', array('t' => $t, 'actions' => '',
					'tools' => '<button type="button" class="'.UI_BTN.' w-11 !px-0" data-modal-open="#template-shared" data-title="Ubah template bersama" data-fill="'.$fill($t)
						.'" aria-label="Ubah template '.html_escape($t['nama']).'" data-tpl-edit-shared>'.icon('pencil', 'h-4 w-4').'</button>')); ?>
			<?php endforeach; ?>
		</div>
	<?php endif; ?>
</section>

<div id="template-shared" class="fixed inset-0 z-50 hidden items-end justify-center bg-ink-900/40 p-0 sm:items-center sm:p-4" data-modal role="dialog" aria-modal="true" aria-labelledby="template-shared-title">
	<form class="flex max-h-full w-full max-w-xl flex-col rounded-t-lg bg-white shadow-xl sm:rounded-lg" action="<?= site_url('follow-up/template/simpan') ?>" data-ajax-form novalidate
		data-tpl-form data-fu-sample-vars="<?= json_attr($sample) ?>">
		<div class="flex items-center justify-between border-b border-line-200 px-5 py-4">
			<h3 id="template-shared-title" class="text-base font-semibold text-ink-900" data-modal-title>Tambah template</h3>
			<button type="button" class="<?= UI_ICON_BTN ?>" data-modal-close aria-label="Tutup"><?= icon('x', 'h-5 w-5') ?></button>
		</div>
		<div class="scrollbar-thin grid grid-cols-1 gap-4 overflow-y-auto px-5 py-4">
			<?php $this->load->view('follow_up/_template_form', array('fid' => 'template-shared', 'shared' => TRUE)); ?>
		</div>
		<div class="flex justify-end gap-2 border-t border-line-200 px-5 py-4">
			<button type="button" class="<?= UI_BTN ?>" data-modal-close>Batal</button>
			<button type="submit" class="<?= UI_BTN_PRIMARY ?>"><?= icon('check', 'h-4 w-4') ?> Simpan template</button>
		</div>
	</form>
</div>
<?= page_script('follow-up') ?>
