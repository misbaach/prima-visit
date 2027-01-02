<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Isian stok banyak produk sekaligus (skrip: assets/js/stok-massal.js; revisi UI 25 Des 2026). Kiriman dari surat dicatat lewat
 * penerimaan di halaman surat.
 * - $mode 'penyesuaian' ("Hitung ulang stok"): Admin, Produk Jual & Sample (tab), chip Alasan (Stok awal dipilih otomatis bila toko
 *   belum pernah diisi) + catatan opsional — disimpan "Alasan — catatan" (Stok_massal::simpan_massal, migrasi 048)
 * - $mode 'opname': BA, Produk Jual saja, hasil hitung fisik, catatan opsional (simpan_opname, migrasi 049); fisik < sistem →
 *   alasan per produk wajib, Rusak / Kedaluwarsa wajib foto, lalu diverifikasi TL (migrasi 067)
 * - $mode 'tl' ("Koreksi stok TL"): Admin, Sample & Tester di tangan Team Leader, alasan seperti penyesuaian (Stok_tl, migrasi 124)
 * - $mode 'kirim' ("Kirim ke TL"): PE & Admin, jumlah yang dikirim (bukan stok sebenarnya), catatan opsional (Kiriman_tl, migrasi 125)
 * Desktop (≥ 1280 px): daftar kiri, Alasan & "Yang akan berubah" di kanan. HP: Alasan di atas (catatan opname di bawah daftar), bilah bawah "Periksa & simpan"
 * membuka ringkasan (#batch-review) sebagai lembar.
 * Variabel: $mode, $items (produk + stok sekarang), $ready (sudah punya catatan stok), toko: $stores, $store; tl: $leaders, $leader
 */
$is_tl  = $mode === 'tl' || $mode === 'kirim';
$kirim  = $mode === 'kirim';
$opname = $mode === 'opname';
$adjust = ! $opname && ! $kirim;
$m = array(
	'penyesuaian' => array('title' => 'Hitung ulang stok', 'url' => 'stok/penyesuaian', 'save' => 'stok/simpan_massal', 'button' => 'Simpan penyesuaian'),
	'opname'      => array('title' => 'Stok opname', 'url' => 'stok/opname', 'save' => 'stok/simpan_opname', 'button' => 'Simpan stok opname'),
	'tl'          => array('title' => 'Koreksi stok TL', 'url' => 'stok-tl/koreksi', 'save' => 'stok-tl/simpan_koreksi', 'button' => 'Simpan koreksi'),
	'kirim'       => array('title' => 'Kirim ke TL', 'url' => 'stok-tl/kiriman/baru', 'save' => 'stok-tl/kiriman/simpan', 'button' => 'Catat kiriman'),
)[$mode];
$owner = $is_tl ? array('field' => 'user_id', 'id' => $leader['id'], 'name' => $leader['nama_lengkap'], 'at' => 'di TL', 'noun' => 'TL')
	: array('field' => 'store_id', 'id' => $store['id'], 'name' => $store['nama_toko'], 'at' => 'di toko', 'noun' => 'toko');
$sub = $kirim ? 'Isi jumlah yang dikirim. Stok TL bertambah setelah TL mengonfirmasi barang sampai; sampai itu tampil sebagai On Delivery.'
	: ($adjust ? 'Isi jumlah yang benar-benar ada '.$owner['at'].'. Produk yang dikosongkan tidak berubah.'
	: 'Hitung fisik produk jual di rak & gudang, lalu isi jumlahnya. Bila kurang dari sistem, pilih alasannya — Team Leader akan mengecek.');
$qty_head = $kirim ? 'Jumlah dikirim' : ($adjust ? 'Jumlah '.$owner['at'] : 'Jumlah fisik');
$types = array_values(array_unique(array_column($items, 'jenis')));
$label = array('Jual' => 'Produk jual', 'Sample' => 'Sample', 'Tester' => 'Tester');
$count = array_count_values(array_column($items, 'jenis'));
$tab   = '-mb-px flex min-h-12 flex-1 items-center justify-center gap-1.5 whitespace-nowrap border-b-2 px-3 transition-colors sm:flex-none sm:px-6'
	.' aria-pressed:border-accent aria-pressed:font-semibold aria-pressed:text-accent-strong border-transparent text-ink-600 hover:text-ink-900';
$chip  = 'inline-flex min-h-11 cursor-pointer items-center rounded-full border border-line-300 bg-white px-4 text-sm font-medium text-ink-800 transition-colors hover:border-line-500'
	.' has-[:checked]:border-accent has-[:checked]:bg-accent has-[:checked]:text-white has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-accent has-[:focus-visible]:ring-offset-2';
$step  = 'grid h-11 w-11 shrink-0 place-items-center text-xl text-ink-700 transition-colors hover:bg-line-100 mouse:lg:hidden';
?>

<?= page_header($m['title'].' · '.$owner['name'], $sub) ?>

<?php if ($is_tl && count($leaders) > 1): ?>
<form method="get" action="<?= site_url($m['url']) ?>" class="mb-4 flex flex-col gap-2 sm:flex-row sm:items-center sm:gap-3">
	<label for="massal-tl" class="text-sm font-medium text-ink-700">Team Leader</label>
	<select id="massal-tl" name="tl" class="<?= UI_FILTER ?> sm:!w-80" data-autosubmit>
		<?php foreach ($leaders as $l): ?><option value="<?= $l['id'] ?>" <?= $l['id'] === $leader['id'] ? 'selected' : '' ?>><?= html_escape($l['nama_lengkap']) ?></option><?php endforeach; ?>
	</select>
</form>
<?php elseif ( ! $is_tl && count($stores) > 1): ?>
<form method="get" action="<?= site_url($m['url']) ?>" class="mb-4 flex flex-col gap-2 sm:flex-row sm:items-center sm:gap-3">
	<label for="massal-toko" class="text-sm font-medium text-ink-700">Toko</label>
	<select id="massal-toko" name="toko" class="<?= UI_FILTER ?> sm:!w-80" data-autosubmit>
		<?php $kota = NULL; foreach ($stores as $s): ?>
			<?php if ($kota !== $s['nama_kota']): ?><?= $kota !== NULL ? '</optgroup>' : '' ?><optgroup label="<?= html_escape($s['nama_kota']) ?>"><?php $kota = $s['nama_kota']; endif; ?>
			<option value="<?= $s['id'] ?>" <?= $s['id'] === $store['id'] ? 'selected' : '' ?>><?= html_escape($s['nama_toko'].' — '.$s['nama_retailer']) ?></option>
		<?php endforeach; ?></optgroup>
	</select>
</form>
<?php endif; ?>

<form action="<?= site_url($m['save']) ?>" data-ajax-form data-reset="false" data-batch-form data-mode="<?= $adjust ? 'penyesuaian' : $mode ?>" data-guard-unsaved novalidate
	class="grid grid-cols-1 items-start gap-4 pb-32 xl:grid-cols-[minmax(0,1fr)_22rem] xl:grid-rows-[auto_1fr] xl:pb-0">
	<input type="hidden" name="<?= $owner['field'] ?>" value="<?= $owner['id'] ?>">

	<!-- Alasan / catatan: HP di atas daftar, desktop kolom kanan atas -->
	<section class="<?= UI_CARD ?> space-y-4 p-4 sm:p-5 xl:col-start-2 xl:row-start-1 <?= $opname ? 'max-xl:order-last' : '' ?>" aria-label="<?= $adjust ? 'Alasan penyesuaian' : 'Catatan' ?>">
		<?php if ($adjust): ?>
			<fieldset data-field>
				<legend class="text-base font-semibold text-ink-900">Alasan <span class="text-accent">*</span></legend>
				<?php if ( ! $ready): ?><p class="mt-0.5 text-sm text-ink-600" data-reason-auto>Dipilih otomatis karena stok <?= $owner['noun'] ?> ini belum pernah diisi.</p><?php endif; ?>
				<div class="mt-3 flex flex-wrap gap-2">
					<?php foreach (Stock_ledger_model::REASONS as $r): ?>
						<label class="<?= $chip ?>"><input type="radio" name="alasan" value="<?= $r ?>" class="sr-only" <?= ! $ready && $r === 'Stok awal' ? 'checked' : '' ?> data-reason><?= $r ?></label>
					<?php endforeach; ?>
				</div>
			</fieldset>
			<div data-field>
				<label for="massal-catatan" class="<?= UI_LABEL ?>">Catatan <span class="font-normal text-ink-600" data-note-optional>(opsional)</span></label>
				<textarea id="massal-catatan" name="catatan" rows="2" maxlength="170" class="<?= UI_INPUT ?>" placeholder="Mis. hasil hitung bersama TL, 2 botol pecah saat kirim"></textarea>
				<p class="<?= UI_HELP ?>">Tercatat sebagai <b class="font-medium text-ink-900">Penyesuaian Admin</b> di riwayat stok, lengkap dengan stok sebelum &amp; sesudahnya.</p>
			</div>
		<?php else: ?>
			<div data-field>
				<label for="massal-catatan" class="<?= UI_LABEL ?>">Catatan <span class="font-normal text-ink-600">(opsional)</span></label>
				<textarea id="massal-catatan" name="catatan" rows="2" maxlength="200" class="<?= UI_INPUT ?>" placeholder="<?= $kirim ? 'Mis. lewat JNE, resi JN123…' : 'Mis. hitung fisik akhir bulan, 1 botol rusak di rak' ?>"></textarea>
				<p class="<?= UI_HELP ?>"><?= $kirim ? 'Terlihat oleh TL saat mengonfirmasi penerimaan.'
					: 'Tercatat sebagai <b class="font-medium text-ink-900">Stok opname</b> di riwayat stok (fisik &amp; sistem).' ?></p>
			</div>
		<?php endif; ?>
	</section>

	<section class="<?= UI_CARD ?> xl:col-start-1 xl:row-span-2 xl:row-start-1">
		<div class="sticky top-16 z-10 rounded-t-lg border-b border-line-200 bg-white">
			<?php if (count($types) > 1): ?>
				<div class="flex border-b border-line-200 px-2" role="group" aria-label="Jenis produk">
					<?php foreach ($types as $i => $t): ?>
						<button type="button" class="<?= $tab ?>" data-batch-tab="<?= $t ?>" aria-pressed="<?= $i ? 'false' : 'true' ?>"><?= $label[$t] ?> <span class="font-normal tabular text-ink-600"><span data-tab-filled>0</span>/<?= $count[$t] ?></span></button>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>
			<div class="flex flex-col gap-2 px-4 py-3 sm:flex-row sm:items-center sm:gap-4 sm:px-5">
				<div class="relative min-w-0 flex-1">
					<label for="massal-cari" class="sr-only">Cari produk</label>
					<span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-ink-500" aria-hidden="true"><?= icon('search', 'h-4 w-4') ?></span>
					<input id="massal-cari" type="search" autocomplete="off" placeholder="Cari kode atau nama produk" class="<?= UI_INPUT ?> !mt-0 pl-9" data-batch-search>
				</div>
				<label class="inline-flex min-h-11 shrink-0 cursor-pointer items-center gap-2 text-sm text-ink-800"><input type="checkbox" class="h-4 w-4" data-batch-only> Hanya yang diisi</label>
			</div>
			<?php if ($items): ?>
				<div class="hidden grid-cols-[minmax(0,1fr)_6rem_10rem_5rem] gap-x-4 border-t border-line-200 bg-paper px-5 py-2 text-xs font-semibold text-ink-600 md:grid" aria-hidden="true">
					<span>Produk</span><span class="text-right"><?= $kirim ? 'Stok TL' : 'Sekarang' ?></span><span class="text-center"><?= $qty_head ?></span><span class="text-right"><?= $kirim ? 'Menjadi' : 'Selisih' ?></span>
				</div>
			<?php endif; ?>
		</div>
		<?php if ( ! $items): ?>
			<?= empty_state('Belum ada produk aktif', 'Tambahkan produk di Data Master → Produk.', 'cube') ?>
		<?php else: ?>
		<ul class="divide-y divide-line-100" data-batch-rows>
			<?php foreach ($items as $p): $name = nama_ringkas($p['nama_produk']); ?>
				<li class="grid grid-cols-[minmax(0,1fr)_auto] items-center gap-x-3 px-4 py-3 transition-colors data-[on]:bg-brand-pink-50/70 sm:px-5 md:grid-cols-[minmax(0,1fr)_6rem_10rem_5rem] md:gap-x-4"
					data-batch-row data-jenis="<?= $p['jenis'] ?>" data-stok="<?= $p['stok'] ?>" data-name="<?= html_escape($name) ?>" data-q="<?= html_escape(mb_strtolower($p['kode_barang'].' '.$p['nama_produk'])) ?>" data-field>
					<label for="jml-<?= $p['id'] ?>" class="flex min-w-0 cursor-pointer items-center gap-3">
						<span class="shrink-0 max-sm:hidden"><?= product_thumb(product_photo_url($p), 'h-10 w-10') ?></span>
						<span class="min-w-0">
						<span class="block font-medium leading-snug text-ink-900"><?= html_escape($name) ?></span>
						<span class="block text-sm text-ink-600"><span class="font-mono text-xs"><?= html_escape($p['kode_barang']) ?></span><span class="md:hidden"> · sekarang <?= $p['stok'] ?> <?= html_escape($p['satuan']) ?></span><?= $p['status'] === 'Aman' || $p['status'] === 'Belum diisi' ? '' : ' · '.html_escape($p['status']) ?></span>
						<span class="block text-xs font-medium md:hidden" data-diff aria-live="polite"></span>
						</span>
					</label>
					<p class="hidden text-right tabular text-ink-600 md:block"><?= $p['stok'] ?> <?= html_escape($p['satuan']) ?></p>
					<div class="flex items-center overflow-hidden rounded-lg border border-line-300 bg-white md:justify-self-center">
						<button type="button" class="<?= $step ?> border-r border-line-200" data-step="-1" aria-label="Kurangi <?= html_escape($name) ?>">−</button>
						<input id="jml-<?= $p['id'] ?>" name="jumlah[<?= $p['id'] ?>]" type="number" inputmode="numeric" min="0" max="<?= Stock_model::MAX_QTY ?>" step="1"
							class="h-11 w-16 border-0 text-center text-lg font-semibold tabular text-ink-900 placeholder:font-normal placeholder:text-ink-500 focus:ring-2 focus:ring-inset focus:ring-accent mouse:lg:w-28 mouse:lg:text-base" placeholder="–"
							aria-label="<?= $qty_head ?> <?= html_escape($name) ?>" data-batch-qty>
						<button type="button" class="<?= $step ?> border-l border-line-200" data-step="1" aria-label="Tambah <?= html_escape($name) ?>">+</button>
					</div>
					<p class="hidden text-right font-semibold tabular text-ink-500 md:block" data-diff-num>–</p>
					<?php if ($opname): ?>
					<!-- Selisih kurang (fisik < sistem): alasan wajib, foto untuk rusak / kedaluwarsa — ditampilkan stok-massal.js -->
					<div class="col-span-full mt-3 hidden space-y-3 rounded-lg border border-brand-peach-300 bg-brand-peach-50 p-3" data-shortage>
						<div data-field>
							<label for="alasan-<?= $p['id'] ?>" class="<?= UI_LABEL ?>">Alasan barang kurang <span class="text-red-600">*</span></label>
							<select id="alasan-<?= $p['id'] ?>" name="alasan[<?= $p['id'] ?>]" class="<?= UI_INPUT ?>" data-shortage-reason disabled>
								<option value="">Pilih alasan…</option>
								<?php foreach (Stock_discrepancy_model::ALASAN as $key => $lbl): ?><option value="<?= $key ?>"><?= $lbl ?></option><?php endforeach; ?>
							</select>
							<p class="<?= UI_HELP ?>">Team Leader akan mengecek fisik barang ini.</p>
						</div>
						<?php $this->load->view('partials/photo_input', array('name' => 'foto_'.$p['id'], 'id' => 'ph-selisih-'.$p['id'], 'label' => 'Foto barang',
							'hint' => 'Wajib untuk barang rusak / kedaluwarsa — foto barangnya dengan jelas.', 'class' => 'hidden', 'attrs' => 'data-shortage-photo')); ?>
					</div>
					<?php endif; ?>
				</li>
			<?php endforeach; ?>
			<li class="hidden px-5 py-10 text-center text-sm text-ink-600" data-batch-empty>Tidak ada produk yang cocok.</li>
		</ul>
		<?php endif; ?>
	</section>

	<!-- Yang akan berubah: desktop kolom kanan (menempel); HP lembar dari bilah bawah -->
	<aside id="batch-review" class="fixed inset-0 z-50 hidden items-end bg-ink-900/40 xl:sticky xl:inset-auto xl:top-20 xl:z-auto xl:col-start-2 xl:row-start-2 xl:flex xl:bg-transparent"
		data-modal aria-labelledby="batch-review-title">
		<div class="w-full rounded-t-2xl bg-white p-5 pb-[calc(1.25rem+env(safe-area-inset-bottom,0px))] shadow-xl xl:rounded-lg xl:border xl:border-line-200 xl:pb-5 xl:shadow-none">
			<div class="flex items-start justify-between gap-3">
				<h2 id="batch-review-title" class="text-base font-semibold text-ink-900"><?= $kirim ? 'Yang dikirim' : 'Yang akan berubah' ?></h2>
				<button type="button" class="<?= UI_ICON_BTN ?> -mr-2 -mt-2 xl:hidden" data-modal-close aria-label="Tutup"><?= icon('x', 'h-5 w-5') ?></button>
			</div>
			<p class="mt-2 text-ink-600"><b class="text-3xl font-semibold tabular text-ink-900" data-review-count>0</b> produk · <span class="tabular" data-review-delta>0 pcs</span></p>
			<ul class="scrollbar-thin mt-3 max-h-64 space-y-2 overflow-y-auto text-sm" data-review-list></ul>
			<p class="mt-2 text-sm text-ink-600" data-review-empty>Belum ada jumlah yang diisi.</p>
			<button type="submit" class="<?= UI_BTN_PRIMARY ?> mt-4 w-full justify-center"><?= icon('check', 'h-4 w-4') ?> <?= $m['button'] ?></button>
			<p class="mt-2 text-center text-xs text-ink-600">Produk yang dikosongkan tidak <?= $kirim ? 'dikirim' : 'berubah' ?>.</p>
		</div>
	</aside>

	<!-- Bilah bawah HP & tablet: di atas menu bawah (tinggi 4rem) -->
	<div class="fixed inset-x-0 bottom-[calc(4rem+env(safe-area-inset-bottom,0px))] z-20 border-t border-line-300 bg-white px-4 py-3 md:bottom-0 md:left-24 md:pb-[calc(0.75rem+env(safe-area-inset-bottom,0px))] xl:hidden">
		<div class="mx-auto flex max-w-6xl items-center justify-between gap-3">
			<p class="min-w-0 leading-tight"><span class="block font-semibold text-ink-900" data-batch-summary role="status" aria-live="polite">Belum ada stok yang diisi.</span><span class="text-sm tabular text-ink-600" data-batch-delta></span></p>
			<button type="button" class="<?= UI_BTN_PRIMARY ?> shrink-0" data-modal-open="#batch-review" data-batch-review>Periksa &amp; simpan</button>
		</div>
	</div>
</form>

<?php if ($opname): ?><?= page_script('photo-input') ?><?php endif; ?>
<?= page_script('stok-massal') ?>
