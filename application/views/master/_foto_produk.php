<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Modal foto produk di Data Master → Produk (Admin, izin produk.foto; migrasi 056). Diisi assets/js/foto-produk.js dari
 * tombol kamera tiap baris (data-product-photo: id, url, name). Foto diperkecil browser ke ≤ 800 px lalu dikirim ke foto-produk/simpan/<id>.
 */
?>
<div id="photo-modal" class="fixed inset-0 z-50 hidden items-end justify-center bg-ink-900/40 p-4 sm:items-center" data-modal role="dialog" aria-modal="true" aria-labelledby="photo-title">
	<form class="flex max-h-[90vh] w-full max-w-md flex-col rounded-lg bg-white shadow-xl" action="<?= site_url('foto-produk/simpan/0') ?>" data-ajax-form data-photo-form>
		<div class="flex items-center justify-between border-b border-line-200 px-5 py-4">
			<div class="min-w-0">
				<h3 id="photo-title" class="text-base font-semibold text-ink-900" data-modal-title>Foto produk</h3>
				<p class="truncate text-sm text-ink-600" data-photo-product></p>
			</div>
			<button type="button" class="<?= UI_ICON_BTN ?>" data-modal-close aria-label="Tutup"><?= icon('x', 'h-5 w-5') ?></button>
		</div>
		<div class="scrollbar-thin space-y-4 overflow-y-auto px-5 py-4">
			<div class="flex items-center gap-4 rounded-lg bg-paper p-3">
				<img alt="" class="hidden h-24 w-24 shrink-0 rounded-md bg-line-100 object-cover ring-1 ring-inset ring-line-200" data-photo-current>
				<span class="grid h-24 w-24 shrink-0 place-items-center rounded-md bg-line-100 text-ink-400" data-photo-none><?= icon('cube', 'h-10 w-10') ?></span>
				<div class="min-w-0 text-sm">
					<p class="font-medium text-ink-900" data-photo-state>Belum ada foto</p>
					<p class="mt-0.5 text-xs text-ink-600">Tampil di Data Master Produk, Stok Toko, dan form Input LogBook.</p>
				</div>
			</div>
			<?php $this->load->view('partials/photo_input', array('name' => 'foto', 'label' => 'Foto baru',
				'hint' => 'Foto kemasan dari depan dengan latar polos & terang. Diperkecil otomatis (maks. 800 px).',
				'attrs' => 'data-max-side="'.Product_photo_model::MAX_SIDE.'"')); ?>
		</div>
		<div class="flex flex-wrap items-center justify-between gap-2 border-t border-line-200 px-5 py-4">
			<button type="button" class="<?= UI_BTN_DANGER_OUTLINE ?> hidden" data-photo-delete data-confirm="Foto produk ini akan dihapus. Thumbnail di Stok Toko & LogBook kembali kosong."
				data-confirm-title="Hapus foto produk?" data-confirm-ok="Hapus" data-confirm-url=""><?= icon('trash', 'h-4 w-4') ?> Hapus foto</button>
			<div class="ml-auto flex gap-2">
				<button type="button" class="<?= UI_BTN ?>" data-modal-close>Batal</button>
				<button type="submit" class="<?= UI_BTN_PRIMARY ?>" data-modal-submit>Simpan foto</button>
			</div>
		</div>
	</form>
</div>
<?= page_script('photo-input') ?>
<?= page_script('foto-produk') ?>
