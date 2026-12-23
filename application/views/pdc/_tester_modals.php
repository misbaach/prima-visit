<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Modal halaman Tester PDC: pajang (2 langkah — pilih barang, lalu exp per barang + kondisi awal bersama), Edit (exp & kondisi),
 * Ganti tester, Tarik (satu / banyak). Variabel: $catalog (Pdc_tester_model::catalog). Perilaku: assets/js/pdc-tester.js.
 */
$shell = 'fixed inset-0 z-50 hidden items-end justify-center bg-ink-900/40 p-0 sm:items-center sm:p-4';
$panel = 'flex max-h-full w-full flex-col rounded-t-lg bg-white shadow-xl sm:max-h-[90vh] sm:rounded-lg';
$head  = function ($id, $title) {
	return '<div class="flex items-center justify-between gap-3 border-b border-line-200 px-5 py-4">'
		.'<h3 id="'.$id.'" class="min-w-0 text-base font-semibold text-ink-900" data-modal-title>'.$title.'</h3>'
		.'<button type="button" class="'.UI_ICON_BTN.'" data-modal-close aria-label="Tutup">'.icon('x', 'h-5 w-5').'</button></div>';
};
$foot  = 'flex flex-wrap items-center justify-end gap-2 border-t border-line-200 px-5 py-4';
$today = date('Y-m-d');
?>
<div id="tester-add-modal" class="<?= $shell ?>" data-modal role="dialog" aria-modal="true" aria-labelledby="tester-add-title">
	<form class="<?= $panel ?> max-w-xl" action="<?= site_url('pdc/tester/simpan') ?>" data-ajax-form novalidate data-tester-add-form
		data-tester-new="<?= json_attr(Tester_condition_model::NEW_TESTER) ?>">
		<?= $head('tester-add-title', 'Pajang tester baru') ?>

		<div class="flex min-h-0 flex-1 flex-col" data-tester-step="1">
			<div class="px-5 pt-4">
				<label for="ta-cari" class="sr-only">Cari nama atau kode produk</label>
				<div class="relative">
					<span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-ink-500"><?= icon('search', 'h-5 w-5') ?></span>
					<input id="ta-cari" type="search" autocomplete="off" placeholder="Cari nama atau kode produk…" class="<?= UI_INPUT ?> pl-10" data-tester-catalog-q>
				</div>
			</div>
			<ul class="scrollbar-thin mt-3 min-h-0 flex-1 divide-y divide-line-100 overflow-y-auto border-y border-line-200 sm:max-h-80" aria-label="Produk" data-tester-catalog>
				<?php foreach ($catalog as $c): $has = (bool) $c['ada']; $key = $c['kode_barang']; ?>
					<li data-tester-catalog-row data-search="<?= html_escape(mb_strtolower($c['nama_barang'].' '.$key)) ?>">
						<label class="flex min-h-14 items-center gap-3 px-5 py-2.5 <?= $has ? 'cursor-not-allowed bg-paper' : 'cursor-pointer hover:bg-paper has-[:checked]:bg-brand-pink-50/60' ?>">
							<input type="checkbox" value="<?= html_escape($key) ?>" data-nama="<?= html_escape($c['nama_barang']) ?>" <?= $has ? 'disabled' : '' ?>
								class="h-5 w-5 shrink-0 rounded border-line-500 text-accent focus:ring-accent disabled:opacity-40" data-tester-catalog-item>
							<span class="min-w-0 flex-1">
								<span class="block text-sm font-medium <?= $has ? 'text-ink-600' : 'text-ink-900' ?>"><?= html_escape($c['nama_barang']) ?></span>
								<span class="block font-mono text-xs text-ink-600"><?= html_escape($key) ?></span>
							</span>
							<?php if ($has): ?><span class="shrink-0 rounded-full bg-line-100 px-2.5 py-0.5 text-xs font-medium text-ink-700">Sudah ada tester</span><?php endif; ?>
						</label>
					</li>
				<?php endforeach; ?>
				<li class="hidden px-5 py-6 text-center text-sm text-ink-600" data-tester-catalog-empty>Tidak ada produk yang cocok.</li>
			</ul>
			<div class="<?= $foot ?> border-t-0 sm:justify-between">
				<p class="w-full text-sm text-ink-600 sm:w-auto" aria-live="polite">Daftar dari produk yang pernah terjual di Jubelio. <span data-tester-picked>0 produk dipilih.</span></p>
				<div class="flex gap-2">
					<button type="button" class="<?= UI_BTN ?>" data-modal-close>Batal</button>
					<button type="button" class="<?= UI_BTN_PRIMARY ?>" disabled data-tester-next>Lanjut dengan <span class="tabular" data-tester-next-count>0</span> produk</button>
				</div>
			</div>
		</div>

		<div class="hidden min-h-0 flex-1 flex-col" data-tester-step="2">
			<div class="scrollbar-thin min-h-0 flex-1 space-y-6 overflow-y-auto px-5 py-4">
				<div>
					<p class="text-sm font-semibold text-ink-900">Tanggal exp per produk <span class="font-normal text-ink-600">(wajib)</span></p>
					<p class="<?= UI_HELP ?> mt-0.5">Lihat tanggal di kemasan tester.</p>
					<ul class="mt-3 divide-y divide-line-100 rounded-lg border border-line-200" data-tester-exp-rows></ul>
				</div>
				<?php $this->load->view('pdc/_tester_kondisi', array('prefix' => 'ta', 'hint' => 'Kondisi awal (berlaku untuk semuanya)')); ?>
			</div>
			<template data-tester-exp-template>
				<li class="flex flex-col gap-2 px-4 py-3 sm:flex-row sm:items-center sm:justify-between sm:gap-4" data-field>
					<input type="hidden" data-tester-exp-kode>
					<span class="min-w-0">
						<span class="block text-sm font-medium text-ink-900" data-tester-exp-nama></span>
						<span class="block font-mono text-xs text-ink-600" data-tester-exp-code></span>
					</span>
					<input type="date" min="<?= $today ?>" required class="<?= UI_INPUT ?> sm:w-44" data-tester-exp-date>
				</li>
			</template>
			<div class="<?= $foot ?>">
				<button type="button" class="<?= UI_BTN ?> mr-auto" data-tester-back><?= icon('arrow-left', 'h-4 w-4') ?> Kembali</button>
				<button type="submit" class="<?= UI_BTN_PRIMARY ?>">Pajang <span class="tabular" data-tester-submit-count>0</span> tester</button>
			</div>
		</div>
	</form>
</div>

<div id="tester-check-modal" class="<?= $shell ?>" data-modal role="dialog" aria-modal="true" aria-labelledby="tester-check-title">
	<form class="<?= $panel ?> max-w-lg" action="<?= site_url('pdc/tester/cek') ?>" data-ajax-form novalidate data-tester-check-form>
		<?= $head('tester-check-title', 'Edit tester') ?>
		<div class="scrollbar-thin space-y-5 overflow-y-auto px-5 py-4">
			<input type="hidden" name="id">
			<div data-field>
				<label for="tc-exp" class="<?= UI_LABEL ?>">Tanggal exp <span class="text-red-600">*</span></label>
				<input id="tc-exp" name="exp" type="date" required class="<?= UI_INPUT ?>">
				<p class="<?= UI_HELP ?>">Ubah bila tanggal di kemasan berbeda dengan yang tercatat.</p>
			</div>
			<?php $this->load->view('pdc/_tester_kondisi', array('prefix' => 'tc', 'hint' => 'Kondisi sekarang')); ?>
		</div>
		<div class="<?= $foot ?>">
			<button type="button" class="<?= UI_BTN ?>" data-modal-close>Batal</button>
			<button type="submit" class="<?= UI_BTN_PRIMARY ?>"><?= icon('check', 'h-4 w-4') ?> Simpan</button>
		</div>
	</form>
</div>

<div id="tester-replace-modal" class="<?= $shell ?>" data-modal role="dialog" aria-modal="true" aria-labelledby="tester-replace-title">
	<form class="<?= $panel ?> max-w-lg" action="<?= site_url('pdc/tester/ganti') ?>" data-ajax-form novalidate data-tester-replace-form>
		<?= $head('tester-replace-title', 'Ganti tester') ?>
		<div class="scrollbar-thin space-y-5 overflow-y-auto px-5 py-4">
			<input type="hidden" name="id">
			<p class="rounded-lg bg-paper px-4 py-3 text-sm text-ink-700">Tester lama ditarik dengan alasan "<?= Pdc_tester_model::REPLACED ?>", lalu tester baru dipajang.</p>
			<div data-field>
				<label for="tr-exp" class="<?= UI_LABEL ?>">Tanggal exp tester baru <span class="text-red-600">*</span></label>
				<input id="tr-exp" name="exp" type="date" min="<?= $today ?>" required class="<?= UI_INPUT ?>">
			</div>
			<?php $this->load->view('pdc/_tester_kondisi', array('prefix' => 'tr', 'hint' => 'Kondisi tester baru')); ?>
		</div>
		<div class="<?= $foot ?>">
			<button type="button" class="<?= UI_BTN ?>" data-modal-close>Batal</button>
			<button type="submit" class="<?= UI_BTN_PRIMARY ?>"><?= icon('refresh', 'h-4 w-4') ?> Ganti tester</button>
		</div>
	</form>
</div>

<div id="tester-pull-modal" class="<?= $shell ?>" data-modal role="dialog" aria-modal="true" aria-labelledby="tester-pull-title">
	<form class="<?= $panel ?> max-w-md" action="<?= site_url('pdc/tester/tarik') ?>" data-ajax-form novalidate data-tester-pull-form>
		<?= $head('tester-pull-title', 'Tarik tester') ?>
		<div class="px-5 py-4">
			<div data-tester-ids></div>
			<div data-field>
				<label for="tp-alasan" class="<?= UI_LABEL ?>">Alasan ditarik <span class="text-red-600">*</span></label>
				<textarea id="tp-alasan" name="alasan" rows="2" required minlength="3" maxlength="255" class="<?= UI_INPUT ?>" placeholder="Mis. sudah lewat exp, isi habis, wadah rusak"></textarea>
				<p class="<?= UI_HELP ?>">Tester yang ditarik pindah ke tab Ditarik beserta riwayatnya.</p>
			</div>
		</div>
		<div class="<?= $foot ?>">
			<button type="button" class="<?= UI_BTN ?>" data-modal-close>Batal</button>
			<button type="submit" class="<?= UI_BTN_DANGER ?>" data-tester-pull-submit>Tarik tester</button>
		</div>
	</form>
</div>
