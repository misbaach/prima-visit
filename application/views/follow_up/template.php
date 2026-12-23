<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Template WhatsApp follow up Retail (Follow_up_template, migrasi 094; follow up otomatis 096 — $auto, partial _otomatis).
 * Variabel: $shared (template bersama, aktif & nonaktif),
 * $can_shared (Admin: kelola template bersama), $mine (template pribadi BA; NULL = akun tanpa followup.manage).
 * BA melihat template bersama yang aktif dan bisa menyalinnya jadi template pribadi. Dua modal: #template-mine & #template-shared.
 */
$vars = implode(', ', array_map(function ($v) { return '{'.$v.'}'; }, array_keys(Wa_message::RETAIL_VARIABLES)));
$fill = function (array $t, $id = TRUE) {
	return json_attr(array('id' => $id ? (int) $t['id'] : '', 'nama' => $t['nama'], 'jenis' => $t['jenis'], 'isi' => $t['isi'],
		'aktif' => (bool) $t['aktif']));
};
$list = function (array $rows, $actions) {
	foreach ($rows as $t): ?>
		<li class="px-5 py-4" data-tpl-item="<?= $t['id'] ?>">
			<div class="flex flex-wrap items-start justify-between gap-x-3 gap-y-1">
				<p class="min-w-0 font-medium text-ink-900"><?= html_escape($t['nama']) ?>
					<span class="ml-1 text-xs font-normal text-ink-600"><?= Retail_wa_template_model::KINDS[$t['jenis']] ?></span></p>
				<?= (int) $t['aktif'] ? '' : status_badge('Nonaktif') ?>
			</div>
			<p class="mt-1 whitespace-pre-line break-words rounded-md bg-paper px-3 py-2 text-sm text-ink-800"><?= html_escape($t['isi']) ?></p>
			<div class="mt-2 flex flex-wrap gap-2"><?= $actions($t) ?></div>
		</li>
	<?php endforeach;
};
$modal = function ($id, $shared) use ($vars) { ?>
	<div id="<?= $id ?>" class="fixed inset-0 z-50 hidden items-end justify-center bg-ink-900/40 p-0 sm:items-center sm:p-4" data-modal role="dialog" aria-modal="true" aria-labelledby="<?= $id ?>-title">
		<form class="flex max-h-full w-full max-w-xl flex-col rounded-t-lg bg-white shadow-xl sm:rounded-lg" action="<?= site_url('follow-up/template/simpan') ?>" data-ajax-form novalidate>
			<div class="flex items-center justify-between border-b border-line-200 px-5 py-4">
				<h3 id="<?= $id ?>-title" class="text-base font-semibold text-ink-900" data-modal-title>Tambah template</h3>
				<button type="button" class="<?= UI_ICON_BTN ?>" data-modal-close aria-label="Tutup"><?= icon('x', 'h-5 w-5') ?></button>
			</div>
			<div class="scrollbar-thin grid grid-cols-1 gap-4 overflow-y-auto px-5 py-4 sm:grid-cols-2">
				<input type="hidden" name="id"><input type="hidden" name="bersama" value="<?= $shared ? '1' : '0' ?>" data-keep>
				<div data-field>
					<label for="<?= $id ?>-nama" class="<?= UI_LABEL ?>">Nama template <span class="text-red-600">*</span></label>
					<input id="<?= $id ?>-nama" name="nama" type="text" maxlength="80" required autocomplete="off" class="<?= UI_INPUT ?>">
				</div>
				<div data-field>
					<label for="<?= $id ?>-jenis" class="<?= UI_LABEL ?>">Dipakai untuk <span class="text-red-600">*</span></label>
					<select id="<?= $id ?>-jenis" name="jenis" class="<?= UI_INPUT ?>">
						<?php foreach (Retail_wa_template_model::KINDS as $k => $label): ?><option value="<?= $k ?>"><?= $label ?></option><?php endforeach; ?>
					</select>
					<p class="<?= UI_HELP ?>">Follow up dari LogBook & follow up otomatis memakai template yang jenisnya cocok, bila tidak ada: umum.</p>
				</div>
				<div class="sm:col-span-2" data-field>
					<label for="<?= $id ?>-isi" class="<?= UI_LABEL ?>">Isi pesan <span class="text-red-600">*</span></label>
					<textarea id="<?= $id ?>-isi" name="isi" rows="6" maxlength="<?= Wa_message::MAX_LENGTH ?>" required class="<?= UI_INPUT ?>"></textarea>
					<p class="<?= UI_HELP ?>">Variabel: <?= $vars ?>. {nama_ba} otomatis menjadi nama BA yang mengirim.</p>
				</div>
				<?php if ($shared): ?>
					<label class="flex min-h-11 items-center gap-2 text-sm text-ink-900 sm:col-span-2">
						<input type="checkbox" name="aktif" value="1" class="h-4 w-4 rounded border-line-500 text-accent focus:ring-accent"> Aktif — bisa dipilih semua BA
					</label>
				<?php endif; ?>
			</div>
			<div class="flex justify-end gap-2 border-t border-line-200 px-5 py-4">
				<button type="button" class="<?= UI_BTN ?>" data-modal-close>Batal</button>
				<button type="submit" class="<?= UI_BTN_PRIMARY ?>"><?= icon('check', 'h-4 w-4') ?> Simpan template</button>
			</div>
		</form>
	</div>
<?php };
$shown = $can_shared ? $shared : array_values(array_filter($shared, function ($t) { return (int) $t['aktif']; }));
?>

<?= page_header('Template WhatsApp', 'Pesan siap pakai untuk follow up customer. Variabel seperti {nama} dan {produk} terisi otomatis saat pesan disiapkan.') ?>

<?php $this->load->view('follow_up/_otomatis', array('auto' => $auto, 'can_shared' => $can_shared)); ?>

<?php if ($mine !== NULL): ?>
<section class="<?= UI_CARD ?> mb-6" aria-labelledby="tpl-mine-title" data-tpl-mine>
	<div class="flex flex-wrap items-center justify-between gap-3 border-b border-line-200 px-5 py-4">
		<div>
			<h2 id="tpl-mine-title" class="text-base font-semibold text-ink-900">Template saya</h2>
			<p class="text-sm text-ink-600">Hanya terlihat oleh Anda, dan dipilih lebih dulu daripada template bersama.</p>
		</div>
		<button type="button" class="<?= UI_BTN_PRIMARY ?>" data-modal-open="#template-mine" data-title="Tambah template" data-fill="<?= json_attr(array('jenis' => 'umum')) ?>"
			data-tpl-add><?= icon('plus', 'h-4 w-4') ?> Tambah template</button>
	</div>
	<?php if ( ! $mine): ?>
		<?= empty_state('Belum ada template pribadi', 'Tulis gaya sapaan Anda sendiri, atau salin salah satu template bersama di bawah.', 'document') ?>
	<?php else: ?>
		<ul class="divide-y divide-line-100"><?php $list($mine, function ($t) use ($fill) { ob_start(); ?>
			<button type="button" class="<?= UI_BTN ?>" data-modal-open="#template-mine" data-title="Ubah template" data-fill="<?= $fill($t) ?>" data-tpl-edit><?= icon('pencil', 'h-4 w-4') ?> Ubah</button>
			<button type="button" class="<?= UI_BTN_TEXT ?> text-ink-600 hover:text-red-700" data-confirm="Template &quot;<?= html_escape($t['nama']) ?>&quot; dihapus. Follow up yang memakainya perlu disiapkan ulang pesannya."
				data-confirm-title="Hapus template?" data-confirm-ok="Hapus" data-confirm-url="follow-up/template/hapus/<?= $t['id'] ?>" data-tpl-delete>Hapus</button>
		<?php return ob_get_clean(); }); ?></ul>
	<?php endif; ?>
</section>
<?php endif; ?>

<section class="<?= UI_CARD ?>" aria-labelledby="tpl-shared-title" data-tpl-shared>
	<div class="flex flex-wrap items-center justify-between gap-3 border-b border-line-200 px-5 py-4">
		<div>
			<h2 id="tpl-shared-title" class="text-base font-semibold text-ink-900">Template bersama</h2>
			<p class="text-sm text-ink-600"><?= $can_shared ? 'Dipakai semua BA Retail. Nonaktifkan bila tidak dipakai lagi.' : 'Disiapkan Admin untuk semua BA.' ?></p>
		</div>
		<?php if ($can_shared): ?>
			<button type="button" class="<?= UI_BTN_PRIMARY ?>" data-modal-open="#template-shared" data-title="Tambah template bersama"
				data-fill="<?= json_attr(array('jenis' => 'umum', 'aktif' => TRUE)) ?>" data-tpl-add-shared><?= icon('plus', 'h-4 w-4') ?> Tambah template bersama</button>
		<?php endif; ?>
	</div>
	<?php if ( ! $shown): ?>
		<?= empty_state('Belum ada template bersama', $can_shared ? 'Tambahkan pesan siap pakai untuk semua BA.' : 'Admin belum menyiapkan template.', 'document') ?>
	<?php else: ?>
		<ul class="divide-y divide-line-100"><?php $list($shown, function ($t) use ($fill, $can_shared, $mine) { ob_start(); ?>
			<?php if ($can_shared): ?>
				<button type="button" class="<?= UI_BTN ?>" data-modal-open="#template-shared" data-title="Ubah template bersama" data-fill="<?= $fill($t) ?>" data-tpl-edit-shared><?= icon('pencil', 'h-4 w-4') ?> Ubah</button>
			<?php endif; ?>
			<?php if ($mine !== NULL): ?>
				<button type="button" class="<?= UI_BTN_TEXT ?>" data-modal-open="#template-mine" data-title="Salin jadi template saya" data-fill="<?= $fill($t, FALSE) ?>" data-tpl-copy><?= icon('plus', 'h-4 w-4') ?> Salin jadi milik saya</button>
			<?php endif; ?>
		<?php return ob_get_clean(); }); ?></ul>
	<?php endif; ?>
</section>

<?php if ($mine !== NULL) $modal('template-mine', FALSE); ?>
<?php if ($can_shared) $modal('template-shared', TRUE); ?>
