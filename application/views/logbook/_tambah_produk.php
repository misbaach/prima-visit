<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Langkah 3 Input LogBook: produk dibeli, tester dicobakan, sample dibawa pulang. Baris diisi assets/js/logbook-tambah.js
 * lewat lembar #lb-picker (hanya produk berstok di toko ini; tester tanpa jumlah). Minimal satu produk dari ketiganya.
 */
$groups = array(
	'Purchase' => array('label' => 'Dibeli', 'src' => 'Jual', 'add' => 'Tambah produk dibeli',
		'hint' => 'Hanya produk yang ada stoknya di toko ini; stok dikurangi otomatis saat disimpan.',
		'empty' => 'Semua produk jual di toko ini stoknya habis, jadi belum bisa dicatat penjualannya. Minta Admin menambah stok.'),
	'Tester'   => array('label' => 'Tester dicobakan', 'src' => 'Tester', 'add' => 'Tambah tester',
		'hint' => 'Tester yang dicobakan ke customer, tanpa jumlah. Tester yang tercatat habis tidak ditampilkan.', 'empty' => ''),
	'Sample'   => array('label' => 'Sample dibawa pulang', 'src' => 'Sample', 'add' => 'Tambah sample',
		'hint' => 'Sachet yang dibawa pulang customer; stok sample toko dikurangi otomatis.',
		'empty' => 'Stok semua sample di toko ini habis, jadi belum bisa dibagikan. Ajukan surat permohonan sample.'),
);
?>
<section class="hidden space-y-4" data-step="3">
	<p class="text-base text-ink-700">Isi minimal satu: produk yang dibeli, tester yang dicobakan, atau sample.</p>
	<p class="hidden rounded-xl bg-red-50 px-4 py-3 text-sm text-red-700" data-error="items" role="alert">Tambahkan minimal satu produk.</p>

	<?php foreach ($groups as $key => $g): ?>
		<div class="<?= UI_CARD ?> rounded-xl p-5 sm:p-6" data-group="<?= $key ?>" data-source="<?= $g['src'] ?>">
			<div class="flex items-baseline justify-between gap-3">
				<h2 class="text-lg font-semibold text-ink-900"><?= $g['label'] ?></h2>
				<?php if ($key === 'Purchase'): ?>
					<span class="text-lg font-semibold tabular text-ink-900" data-group-total>Rp 0</span>
				<?php else: ?>
					<span class="text-sm tabular text-ink-600" data-group-count></span>
				<?php endif; ?>
			</div>
			<p class="mt-0.5 text-sm text-ink-600"><?= $g['hint'] ?></p>
			<?php if ($g['empty']): ?>
				<p class="mt-3 hidden rounded-md bg-brand-peach-50 px-3 py-2 text-sm text-brand-peach-800" data-stock-empty <?= $key === 'Purchase' ? 'data-purchase-empty' : 'data-sample-empty' ?>><?= $g['empty'] ?></p>
			<?php endif; ?>
			<ul class="mt-2 divide-y divide-line-100" data-rows></ul>
			<button type="button" class="mt-3 flex min-h-12 w-full items-center justify-center gap-2 rounded-xl border-2 border-dashed border-line-300 text-base font-semibold text-accent-strong hover:border-accent hover:bg-brand-pink-50 disabled:cursor-not-allowed disabled:text-ink-600 disabled:hover:border-line-300 disabled:hover:bg-transparent mouse:lg:min-h-10 mouse:lg:text-sm"
				data-add-item="<?= $key ?>"><?= icon('plus', 'h-5 w-5') ?> <?= $g['add'] ?></button>
		</div>
	<?php endforeach; ?>
	<template data-no-photo><?= product_thumb(NULL, 'h-11 w-11') ?></template>
	<template data-icon-trash><?= icon('trash', 'h-5 w-5') ?></template>
</section>
