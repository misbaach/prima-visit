<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Drawer detail LogBook (hanya baca — LogBook langsung valid, tanpa validasi Team Leader).
 * Pemakaian: tombol dengan data-lb-open='<?= json_attr($lb) ?>' (hasil Logbook_model::hydrate).
 * Variabel opsional: $can_edit (izin logbook.edit — tombol Edit LogBook, migrasi 105)
 */
?>
<div id="lb-drawer" class="fixed inset-0 z-50 hidden justify-end bg-ink-900/40" data-modal role="dialog" aria-modal="true" aria-labelledby="lb-title">
	<div class="flex h-full w-full max-w-lg translate-x-full flex-col bg-white shadow-xl transition-transform duration-200" data-drawer-panel>
		<div class="flex items-start justify-between gap-3 border-b border-line-200 px-5 py-4">
			<div class="min-w-0">
				<p class="text-xs text-ink-600">LogBook <span data-lb="id_label"></span></p>
				<h2 id="lb-title" class="truncate text-lg font-semibold text-ink-900" data-lb="nama_customer"></h2>
				<a href="#" class="mt-0.5 inline-flex min-h-11 mouse:lg:min-h-9 items-center gap-1 font-mono text-xs font-semibold text-accent-strong hover:text-brand-pink-800" data-lb-customer><?= icon('user', 'h-3.5 w-3.5') ?><span></span></a>
			</div>
			<div class="flex shrink-0 items-center gap-1">
				<?php if ( ! empty($can_edit)): ?>
					<a href="#" class="<?= UI_BTN ?> py-1.5" data-lb-edit data-base="<?= site_url('logbook/ubah/') ?>"><?= icon('pencil', 'h-4 w-4') ?> Edit</a>
				<?php endif; ?>
				<button type="button" class="<?= UI_ICON_BTN ?>" data-modal-close aria-label="Tutup"><?= icon('x', 'h-5 w-5') ?></button>
			</div>
		</div>

		<div class="scrollbar-thin flex-1 space-y-6 overflow-y-auto px-5 py-5 text-sm">
			<dl class="grid grid-cols-2 gap-x-4 gap-y-3">
				<div><dt class="text-xs text-ink-600">Tanggal & jam</dt><dd class="font-medium text-ink-900" data-lb="waktu"></dd></div>
				<div><dt class="text-xs text-ink-600">Dibuat</dt><dd class="font-medium text-ink-900" data-lb="dibuat_pada"></dd></div>
				<div><dt class="text-xs text-ink-600">Beauty Advisor</dt><dd class="font-medium text-ink-900" data-lb="ba_nama"></dd></div>
				<div><dt class="text-xs text-ink-600">Toko</dt><dd class="font-medium text-ink-900" data-lb="toko_nama"></dd></div>
				<div class="col-span-2 hidden" data-lb-section="diubah"><dt class="text-xs text-ink-600">Diubah Admin</dt><dd class="font-medium text-ink-900" data-lb="diubah"></dd></div>
			</dl>

			<div>
				<h3 class="text-sm font-semibold text-ink-900">Data customer</h3>
				<dl class="mt-1.5 grid grid-cols-2 gap-x-4 gap-y-3 rounded-lg border border-line-200 p-3">
					<div><dt class="text-xs text-ink-600">No. HP</dt><dd class="font-medium text-ink-900" data-lb="no_hp"></dd></div>
					<div><dt class="text-xs text-ink-600">Gender · umur</dt><dd class="font-medium text-ink-900" data-lb="gender"></dd></div>
					<div><dt class="text-xs text-ink-600">Tipe kulit</dt><dd class="font-medium text-ink-900" data-lb="tipe_kulit"></dd></div>
					<div><dt class="text-xs text-ink-600">Skincare sebelumnya</dt><dd class="font-medium text-ink-900 break-words" data-lb="skincare"></dd></div>
					<div class="col-span-2"><dt class="text-xs text-ink-600">Kebutuhan kulit</dt><dd class="mt-0.5 flex flex-wrap gap-1" data-lb="kebutuhan"></dd></div>
					<div class="col-span-2"><dt class="text-xs text-ink-600">Alamat</dt><dd class="font-medium text-ink-900 break-words" data-lb="alamat"></dd></div>
				</dl>
			</div>

			<div>
				<h3 class="text-sm font-semibold text-ink-900">Topik edukasi</h3>
				<p class="mt-1.5 rounded-lg bg-paper p-3 text-ink-700" data-lb="topik_edukasi"></p>
			</div>

			<div>
				<h3 class="text-sm font-semibold text-ink-900">Produk</h3>
				<ul class="mt-1.5 divide-y divide-line-100 rounded-lg border border-line-200" data-lb="items"></ul>
			</div>

			<div data-lb-section="foto">
				<h3 class="text-sm font-semibold text-ink-900">Foto bersama customer</h3>
				<a href="#" target="_blank" rel="noopener" class="mt-1.5 block overflow-hidden rounded-lg border border-line-200 bg-line-100" data-lb-foto-link>
					<img alt="" class="max-h-80 w-full object-contain" data-lb-foto>
				</a>
			</div>

			<div data-lb-section="followup">
				<h3 class="text-sm font-semibold text-ink-900">Follow-up</h3>
				<p class="mt-1.5 text-ink-700" data-lb="followup"></p>
			</div>
		</div>
	</div>
</div>

<?= page_data('lb-type-badges', array('Tester' => type_badge('Tester'), 'Sample' => type_badge('Sample'), 'Purchase' => type_badge('Purchase'))) ?>
<?= page_script('logbook-drawer') ?>
