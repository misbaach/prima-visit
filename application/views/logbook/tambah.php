<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Input LogBook (BA, mobile-first; revisi UI 25 Des 2026 — docs/keputusan/2026-12-25-revisi-ui-input-logbook.md): wizard 4 langkah
 * Customer · Kulit & edukasi · Produk · Selesai, bilah bawah (status + Lanjut / Simpan), lembar pilih produk, layar tersimpan.
 * Isian & data yang dikirim ke logbook/simpan sama dengan form lama (assets/js/logbook-tambah.js).
 * Variabel: $store (Visit_model::store_choice), $products (Tester/Sample/Jual), $area (kabupaten bawaan | NULL), $districts,
 * $topics, $provinsi (kode => nama), $opsi (gender, tipe_kulit, kebutuhan)
 */
$steps = array(1 => 'Customer', 2 => 'Kulit & edukasi', 3 => 'Produk', 4 => 'Selesai');
?>

<?php if ( ! $store): ?>
	<?= page_header('Input LogBook') ?>
	<div class="<?= UI_CARD ?>"><?= empty_state('Belum ada toko di kotamu', 'LogBook dicatat per toko. Minta Admin menambahkan toko aktif di kota kamu.', 'store') ?></div>
<?php return; endif; ?>

<div class="mx-auto max-w-3xl pb-32" data-logbook-page>
	<!-- Kepala: judul + toko hari ini (Ganti → toko-hari-ini, kembali ke sini) -->
	<div class="mb-4 flex items-start justify-between gap-3" data-store-box data-store-id="<?= (int) $store['id'] ?>">
		<div class="min-w-0">
			<h1 class="text-2xl text-ink-900 sm:leading-tight">Input LogBook</h1>
			<p class="mt-0.5 truncate text-sm text-ink-600"><b class="font-medium text-ink-800" data-store-name><?= html_escape($store['nama_toko']) ?></b>
				· <?= html_escape($store['nama_kota']) ?> · stok toko ini dipakai</p>
		</div>
		<a href="<?= site_url('toko-hari-ini').'?'.http_build_query(array('kembali' => 'logbook/tambah')) ?>" class="<?= UI_LINK ?> shrink-0 text-sm" data-store-change>Ganti toko</a>
		<input type="hidden" value="<?= (int) $store['id'] ?>" data-store-picker>
	</div>

	<!-- Langkah -->
	<nav class="mb-5 grid grid-cols-4 gap-2 border-b border-line-200 pb-3" aria-label="Langkah Input LogBook" data-steps>
		<?php foreach ($steps as $n => $label): ?>
			<button type="button" class="group flex min-w-0 flex-col text-left disabled:cursor-default" data-step-tab="<?= $n ?>" <?= $n > 1 ? 'disabled' : 'aria-current="step"' ?>>
				<span class="block h-1 rounded-full bg-line-200 group-data-[on]:bg-accent" aria-hidden="true"></span>
				<span class="mt-2 block text-xs leading-tight text-ink-600 group-aria-[current=step]:font-semibold group-aria-[current=step]:text-ink-900 group-data-[done]:text-accent-strong sm:text-sm">
					<span data-step-mark><?= $n ?></span> <?= $label ?>
				</span>
			</button>
		<?php endforeach; ?>
	</nav>

	<form data-logbook-form data-guard-unsaved novalidate>
		<input type="hidden" name="store_id" value="<?= $store['id'] ?>">
		<?php $this->load->view('logbook/_tambah_customer'); ?>
		<?php $this->load->view('logbook/_tambah_kulit'); ?>
		<?php $this->load->view('logbook/_tambah_produk'); ?>
		<?php $this->load->view('logbook/_tambah_selesai'); ?>

		<!-- Bilah bawah: status langkah + Kembali / Lanjut / Simpan (satu-satunya tombol submit) -->
		<div class="fixed inset-x-0 bottom-0 z-30 border-t border-line-200 bg-white/95 backdrop-blur md:left-24 xl:left-64 print:hidden" data-lb-bar>
			<div class="mx-auto flex max-w-3xl items-center gap-3 px-4 py-3 pb-[calc(0.75rem+env(safe-area-inset-bottom,0px))] sm:px-6">
				<button type="button" class="<?= UI_BTN ?> hidden !px-3" data-step-back aria-label="Langkah sebelumnya"><?= icon('chevron-left', 'h-5 w-5') ?></button>
				<p class="min-w-0 flex-1" aria-live="polite">
					<span class="block text-xs text-ink-600" data-step-label>Langkah 1 dari 4</span>
					<span class="line-clamp-2 text-sm font-semibold leading-snug text-ink-900" data-step-status></span>
				</p>
				<button type="button" class="<?= UI_BTN_PRIMARY ?> min-w-[8rem] text-base aria-disabled:border-line-200 aria-disabled:bg-line-200 aria-disabled:text-ink-600" data-step-next>Lanjut</button>
				<button type="submit" class="<?= UI_BTN_PRIMARY ?> hidden text-base" data-step-save><?= icon('check', 'h-5 w-5') ?> Simpan LogBook</button>
			</div>
		</div>
	</form>

	<!-- Tersimpan -->
	<div class="hidden" data-success>
		<div class="py-6 text-center">
			<span class="mx-auto grid h-20 w-20 place-items-center rounded-full bg-brand-mint-50 text-brand-mint-700"><?= icon('check', 'h-10 w-10') ?></span>
			<h2 class="mt-5 text-2xl font-bold text-ink-900">LogBook tersimpan</h2>
			<p class="mt-1 text-ink-600" data-success-text></p>
		</div>
		<section class="<?= UI_CARD ?> p-5">
			<h3 class="border-b border-line-200 pb-3 text-sm font-semibold text-ink-900">Yang terjadi otomatis</h3>
			<ul class="divide-y divide-line-100 text-sm text-ink-800" data-success-auto></ul>
		</section>
		<div class="fixed inset-x-0 bottom-0 z-30 border-t border-line-200 bg-white md:left-24 xl:left-64" data-lb-bar>
			<div class="mx-auto flex max-w-3xl gap-3 px-4 py-3 pb-[calc(0.75rem+env(safe-area-inset-bottom,0px))] sm:px-6">
				<a href="<?= site_url('logbook') ?>" class="<?= UI_BTN ?> text-base">Riwayat</a>
				<button type="button" class="<?= UI_BTN_PRIMARY ?> flex-1 text-base" data-next><?= icon('plus', 'h-5 w-5') ?> Catat customer berikutnya</button>
			</div>
		</div>
	</div>

	<!-- Lembar pilih produk (Dibeli / Tester / Sample) -->
	<div id="lb-picker" class="fixed inset-0 z-50 hidden items-end bg-ink-900/40 sm:items-center sm:justify-center sm:p-6" data-modal role="dialog" aria-modal="true" aria-labelledby="lb-picker-title">
		<div class="flex max-h-[85vh] w-full flex-col rounded-t-2xl bg-white shadow-xl sm:max-w-lg sm:rounded-xl">
			<div class="px-5 pt-3">
				<span class="mx-auto block h-1 w-10 rounded-full bg-line-300 sm:hidden" aria-hidden="true"></span>
				<div class="mt-3 flex items-baseline justify-between gap-3 sm:mt-1">
					<h2 id="lb-picker-title" class="text-lg font-semibold text-ink-900" data-picker-title>Produk dibeli</h2>
					<span class="truncate text-sm text-ink-600" data-picker-sub></span>
				</div>
				<div class="relative mt-3">
					<span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-ink-500"><?= icon('search', 'h-5 w-5') ?></span>
					<input type="search" class="<?= UI_INPUT ?> pl-11" placeholder="Cari nama atau kode produk" aria-label="Cari produk" autocomplete="off" data-picker-search>
				</div>
			</div>
			<ul class="scrollbar-thin mt-3 flex-1 divide-y divide-line-100 overflow-y-auto overscroll-contain border-t border-line-200 px-5" data-picker-list></ul>
			<p class="px-5 py-3 text-sm text-ink-600" data-picker-note></p>
			<div class="border-t border-line-200 p-4 pb-[calc(1rem+env(safe-area-inset-bottom,0px))]">
				<button type="button" class="<?= UI_BTN_PRIMARY ?> w-full text-base" data-picker-done>Selesai</button>
			</div>
		</div>
	</div>

	<!-- Lembar riwayat customer lama: kunjungan terakhir, sering dibeli (+ Beli lagi) -->
	<div id="lb-history" class="fixed inset-0 z-50 hidden items-end bg-ink-900/40 sm:items-center sm:justify-center sm:p-6" data-modal role="dialog" aria-modal="true" aria-labelledby="cust-history-title">
		<section class="flex max-h-[85vh] w-full flex-col rounded-t-2xl bg-white shadow-xl sm:max-w-lg sm:rounded-xl" tabindex="-1" data-cust-history>
			<div class="flex items-start justify-between gap-3 border-b border-line-200 px-5 py-4">
				<div class="min-w-0">
					<h2 id="cust-history-title" class="text-lg font-semibold text-ink-900">Riwayat customer</h2>
					<p class="mt-0.5 text-sm text-ink-600" data-h-sub></p>
				</div>
				<button type="button" class="<?= UI_ICON_BTN ?> -mr-2" data-modal-close aria-label="Tutup"><?= icon('x', 'h-5 w-5') ?></button>
			</div>
			<div class="scrollbar-thin space-y-4 overflow-y-auto overscroll-contain px-5 py-4 pb-[calc(1rem+env(safe-area-inset-bottom,0px))]">
				<dl class="grid grid-cols-3 divide-x divide-line-200 rounded-md border border-line-200 text-center">
					<div class="flex flex-col-reverse px-1 py-2"><dt class="text-xs text-ink-600">kunjungan</dt><dd class="font-semibold tabular text-ink-900" data-h-kunjungan></dd></div>
					<div class="flex flex-col-reverse px-1 py-2"><dt class="text-xs text-ink-600">total belanja</dt><dd class="font-semibold tabular text-ink-900" data-h-belanja></dd></div>
					<div class="flex flex-col-reverse px-1 py-2"><dt class="text-xs text-ink-600">terakhir datang</dt><dd class="font-semibold tabular text-ink-900" data-h-terakhir></dd></div>
				</dl>
				<div class="rounded-md bg-paper px-3 py-2 text-xs text-ink-700" data-h-profil></div>
				<div data-h-fav-wrap>
					<h3 class="text-sm font-semibold text-ink-900">Sering dibeli</h3>
					<ul class="mt-1.5 space-y-1.5" data-h-fav></ul>
				</div>
				<div>
					<h3 class="text-sm font-semibold text-ink-900">Kunjungan terakhir</h3>
					<ol class="mt-1 divide-y divide-line-100" data-h-list></ol>
					<button type="button" class="mt-1 hidden min-h-11 items-center gap-1 rounded-md px-1.5 text-sm font-medium text-accent-strong hover:bg-brand-pink-50 mouse:lg:min-h-9" data-h-toggle aria-expanded="false"></button>
					<p class="mt-1 text-xs text-ink-600" data-h-more></p>
				</div>
			</div>
		</section>
	</div>
</div>

<?= page_data('logbook-products', $products) ?>
<?= page_data('logbook-form', array('toko' => $store['nama_toko'], 'today' => date('Y-m-d'), 'riwayat' => site_url('logbook'))) ?>
<?= page_script('photo-input') ?>
<?= page_script('logbook-tambah') ?>
