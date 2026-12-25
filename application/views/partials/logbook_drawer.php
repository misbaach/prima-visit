<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Detail LogBook (hanya baca — LogBook langsung valid, tanpa validasi Team Leader). Layar ≥ xl: panel menempel di kanan daftar
 * (kolom kedua [data-lb-layout], tampil setelah baris dipilih); di bawah xl: laci (data-modal). Diisi assets/js/logbook-drawer.js dari data-lb-open='<?= json_attr($lb) ?>'
 * (hasil Logbook_model::hydrate).
 * Variabel opsional: $can_edit (izin logbook.edit — tombol Edit LogBook, migrasi 105)
 */
$h3 = 'text-xs font-semibold uppercase tracking-wider text-ink-600';
?>
<aside id="lb-drawer" data-modal role="dialog" aria-modal="true" aria-labelledby="lb-title" data-lb-panel
	class="fixed inset-0 z-50 hidden justify-end bg-ink-900/40 xl:sticky xl:inset-auto xl:top-20 xl:z-auto xl:bg-transparent">
	<div class="flex h-full w-full max-w-lg translate-x-full flex-col bg-white shadow-xl transition-transform duration-200 xl:h-auto xl:max-h-[calc(100vh-6rem)] xl:max-w-none xl:translate-x-0 xl:rounded-lg xl:border xl:border-line-200 xl:shadow-none" data-drawer-panel>
		<div class="flex items-start justify-between gap-3 border-b border-line-200 px-5 py-4">
			<div class="min-w-0">
				<p class="text-xs text-ink-600 tabular">LogBook <span data-lb="id_label"></span> · <span data-lb="waktu"></span></p>
				<h2 id="lb-title" class="mt-1 truncate text-xl font-semibold text-ink-900" data-lb="nama_customer"></h2>
				<p class="mt-0.5 break-words text-sm text-ink-600"><span data-lb="ba_nama"></span> · <span data-lb="toko_nama"></span></p>
			</div>
			<div class="flex shrink-0 items-center gap-1">
				<?php if ( ! empty($can_edit)): ?>
					<a href="#" class="<?= UI_BTN ?> py-1.5" data-lb-edit data-base="<?= site_url('logbook/ubah/') ?>"><?= icon('pencil', 'h-4 w-4') ?> Edit</a>
				<?php endif; ?>
				<button type="button" class="<?= UI_ICON_BTN ?>" data-modal-close aria-label="Tutup detail"><?= icon('x', 'h-5 w-5') ?></button>
			</div>
		</div>

		<div class="scrollbar-thin flex-1 divide-y divide-line-200 overflow-y-auto px-5 text-sm [&>*]:py-5">
			<div data-lb-section="followup">
				<div class="flex gap-3 rounded-lg bg-brand-peach-50 px-4 py-3 text-brand-peach-900">
					<?= icon('calendar', 'mt-0.5 h-5 w-5 shrink-0') ?>
					<div class="min-w-0">
						<p class="font-semibold" data-lb="followup_tanggal"></p>
						<p class="mt-0.5 break-words text-brand-peach-800" data-lb="followup"></p>
					</div>
				</div>
			</div>

			<section aria-labelledby="lb-h-customer">
				<h3 id="lb-h-customer" class="<?= $h3 ?>">Customer</h3>
				<dl class="mt-3 grid grid-cols-2 gap-x-4 gap-y-4">
					<div><dt class="text-xs text-ink-600">No. HP</dt><dd class="mt-0.5 text-base font-semibold text-ink-900 tabular" data-lb="no_hp"></dd></div>
					<div><dt class="text-xs text-ink-600">Gender · umur</dt><dd class="mt-0.5 text-base text-ink-900" data-lb="gender"></dd></div>
					<div data-lb-opt="tipe_kulit"><dt class="text-xs text-ink-600">Tipe kulit</dt><dd class="mt-0.5 text-ink-900" data-lb="tipe_kulit"></dd></div>
					<div data-lb-opt="skincare"><dt class="text-xs text-ink-600">Skincare sebelumnya</dt><dd class="mt-0.5 break-words text-ink-900" data-lb="skincare"></dd></div>
					<div class="col-span-2"><dt class="text-xs text-ink-600">Kebutuhan kulit</dt><dd class="mt-1.5 flex flex-wrap gap-1.5" data-lb="kebutuhan"></dd></div>
					<div class="col-span-2"><dt class="text-xs text-ink-600">Wilayah</dt><dd class="mt-0.5 break-words text-ink-900" data-lb="alamat"></dd></div>
				</dl>
			</section>

			<section aria-labelledby="lb-h-topik">
				<h3 id="lb-h-topik" class="<?= $h3 ?>">Topik edukasi</h3>
				<p class="mt-2 break-words text-base text-ink-900" data-lb="topik_edukasi"></p>
			</section>

			<div class="space-y-5" data-lb="items"></div>

			<section data-lb-section="foto" aria-labelledby="lb-h-foto">
				<h3 id="lb-h-foto" class="<?= $h3 ?>">Foto bersama customer</h3>
				<a href="#" target="_blank" rel="noopener" class="mt-2 block overflow-hidden rounded-lg border border-line-200 bg-line-100" data-lb-foto-link>
					<img alt="" class="max-h-80 w-full object-contain" data-lb-foto>
				</a>
			</section>

			<div class="space-y-1 text-xs text-ink-600">
				<p>Dicatat <span data-lb="dibuat_pada"></span> ·
					<a href="#" class="font-medium text-accent-strong underline underline-offset-2 hover:text-brand-pink-800" data-lb-customer><span></span></a></p>
				<p class="hidden" data-lb-section="diubah">Diubah Admin <span data-lb="diubah"></span></p>
			</div>
		</div>
	</div>
</aside>

<?= page_script('logbook-drawer') ?>
