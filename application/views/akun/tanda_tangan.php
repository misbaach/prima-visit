<?php defined('BASEPATH') OR exit('No direct script access allowed');
/** Variabel: $ttd (data URI | NULL), $diperbarui, $pemohon (BA — tanda tangan untuk surat yang diajukan) */
// Latar kotak-kotak: memperlihatkan bagian transparan tanda tangan (fungsional, bukan dekorasi)
$checker = 'bg-[linear-gradient(45deg,#F1EFF0_25%,transparent_25%,transparent_75%,#F1EFF0_75%),linear-gradient(45deg,#F1EFF0_25%,transparent_25%,transparent_75%,#F1EFF0_75%)] bg-[length:18px_18px] bg-[position:0_0,9px_9px]';
$guna    = $pemohon ? 'mengirim' : 'menyetujui';
$tab     = 'flex min-h-11 mouse:lg:min-h-10 flex-1 items-center justify-center gap-1.5 rounded px-3 text-ink-600 hover:text-ink-900 aria-selected:bg-white aria-selected:font-semibold aria-selected:text-ink-900 aria-selected:ring-1 aria-selected:ring-line-300 sm:flex-none';
?>

<?= page_header('Tanda Tangan', $pemohon
	? 'Dibubuhkan otomatis sebagai tanda tangan pemohon pada surat permohonan produk yang Anda kirim.'
	: 'Dibubuhkan otomatis pada surat permohonan produk yang Anda setujui.') ?>

<div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
	<div class="space-y-6 lg:col-span-2">
		<!-- Tanda tangan aktif -->
		<section class="<?= UI_CARD ?>" aria-labelledby="ttd-aktif">
			<div class="flex flex-wrap items-start justify-between gap-3 border-b border-line-200 px-5 py-4">
				<div>
					<h2 id="ttd-aktif" class="text-base font-semibold text-ink-900">Tanda tangan aktif</h2>
					<p class="text-sm text-ink-600"><?= $ttd ? 'Diperbarui '.tanggal_indo(substr($diperbarui, 0, 10)).', '.substr($diperbarui, 11, 5) : 'Belum ada — Anda belum bisa '.$guna.' surat permohonan.' ?></p>
				</div>
				<?php if ($ttd): ?>
					<button type="button" class="<?= UI_BTN_DANGER_OUTLINE ?>" data-ttd-delete
						data-confirm="Tanda tangan aktif akan dihapus. Surat yang sudah Anda tanda tangani tetap memakai tanda tangan lamanya, tetapi Anda harus membuat tanda tangan baru sebelum <?= $guna ?> surat berikutnya."
						data-confirm-title="Hapus tanda tangan?" data-confirm-ok="Hapus Tanda Tangan" data-confirm-url="akun/hapus_ttd"><?= icon('trash', 'h-4 w-4') ?> Hapus tanda tangan</button>
				<?php endif; ?>
			</div>
			<div class="p-5">
				<div class="grid h-44 place-items-center rounded-md border border-line-300 <?= $checker ?> p-4 sm:h-56" data-current>
					<?php if ($ttd): ?>
						<img src="<?= $ttd ?>" alt="Tanda tangan aktif Anda" class="max-h-36 max-w-full object-contain sm:max-h-48" data-current-img>
					<?php else: ?>
						<p class="text-center text-sm text-ink-600"><span class="block font-semibold text-ink-900">Belum ada tanda tangan</span>Gambar langsung atau unggah foto di bawah.</p>
					<?php endif; ?>
				</div>
			</div>
		</section>

		<!-- Buat / ganti: gambar langsung (default, cocok di HP) atau unggah foto -->
		<section class="<?= UI_CARD ?>" aria-labelledby="ttd-buat">
			<div class="space-y-3 border-b border-line-200 px-5 py-4">
				<h2 id="ttd-buat" class="text-base font-semibold text-ink-900"><?= $ttd ? 'Ganti tanda tangan' : 'Buat tanda tangan' ?></h2>
				<div class="<?= UI_TABS ?> w-full sm:w-fit" data-tabs role="tablist" aria-label="Cara membuat tanda tangan">
					<button type="button" role="tab" id="tab-gambar" data-tab="ttd-gambar" aria-controls="ttd-gambar-panel" aria-selected="true" class="<?= $tab ?>"><?= icon('pencil', 'h-4 w-4') ?> Gambar</button>
					<button type="button" role="tab" id="tab-unggah" data-tab="ttd-unggah" aria-controls="ttd-unggah-panel" aria-selected="false" class="<?= $tab ?>"><?= icon('upload', 'h-4 w-4') ?> Unggah foto</button>
				</div>
			</div>

			<!-- Gambar di layar -->
			<form id="ttd-gambar-panel" role="tabpanel" aria-labelledby="tab-gambar" action="<?= site_url('akun/simpan_ttd') ?>" data-ajax-form data-tab-panel="ttd-gambar" data-ttd-draw class="p-5">
				<div data-field data-sign-root>
					<div class="flex items-center justify-between">
						<span class="<?= UI_LABEL ?> mb-0" id="ttd-canvas-label">Tanda tangan Anda <span class="text-red-700" aria-hidden="true">*</span></span>
						<button type="button" class="inline-flex min-h-11 items-center gap-1 rounded-md px-3 text-sm font-medium text-accent-strong hover:bg-brand-pink-50 mouse:lg:min-h-9" data-sign-clear><?= icon('refresh', 'h-4 w-4') ?> Ulangi</button>
					</div>
					<div class="relative mt-1 rounded-lg border-2 border-dashed border-line-500 bg-white">
						<canvas class="block h-52 w-full touch-none rounded-lg sm:h-56" role="img" aria-labelledby="ttd-canvas-label" aria-describedby="ttd-canvas-help" data-sign-canvas></canvas>
						<span class="pointer-events-none absolute inset-x-6 bottom-10 border-b border-line-300" aria-hidden="true"></span>
						<span class="pointer-events-none absolute inset-0 grid place-items-center text-sm text-ink-500" data-sign-hint>Tanda tangan di sini</span>
					</div>
					<p class="mt-1 text-xs text-ink-600" id="ttd-canvas-help">Gunakan jari, stylus, atau mouse. Buat sebesar mungkin di dalam kotak — tepi kosong dipotong otomatis.</p>
					<input type="hidden" name="ttd_kanvas" data-sign-value>
				</div>
				<div class="mt-5 flex justify-end border-t border-line-200 pt-4">
					<button type="submit" class="<?= UI_BTN_PRIMARY ?> w-full sm:w-auto"><?= icon('check', 'h-4 w-4') ?> Simpan Tanda Tangan</button>
				</div>
			</form>

			<!-- Unggah foto / pindaian -->
			<form id="ttd-unggah-panel" role="tabpanel" aria-labelledby="tab-unggah" action="<?= site_url('akun/simpan_ttd') ?>" data-ajax-form data-tab-panel="ttd-unggah" data-ttd-form class="hidden p-5" enctype="multipart/form-data">
				<div data-field>
					<label for="ttd-file" class="<?= UI_LABEL ?>">File tanda tangan <span class="text-red-700" aria-hidden="true">*</span></label>
					<!-- Input file asli tetap ada (fokus keyboard, validasi, unggah); tampilannya diganti tombol berbahasa Indonesia -->
					<div class="mt-1.5 flex flex-wrap items-center gap-3 rounded-md border border-dashed border-line-500 bg-paper p-3">
						<input id="ttd-file" name="ttd" type="file" required accept="image/png,image/jpeg" aria-describedby="ttd-help ttd-name" class="peer sr-only">
						<label for="ttd-file" class="<?= UI_BTN ?> cursor-pointer peer-focus-visible:ring-2 peer-focus-visible:ring-accent peer-focus-visible:ring-offset-2"><?= icon('upload', 'h-4 w-4') ?> Pilih file…</label>
						<span id="ttd-name" class="min-w-0 truncate text-sm text-ink-600" data-file-name>Belum ada file dipilih</span>
					</div>
					<p id="ttd-help" class="<?= UI_HELP ?>">PNG atau JPG, maksimal 2 MB. Tanda tangani kertas putih polos dengan pulpen gelap, lalu foto atau pindai — latar terang otomatis dibuat transparan.</p>
				</div>

				<div class="mt-5 hidden" data-preview-wrap>
					<div class="flex items-center justify-between">
						<p class="text-sm font-medium text-ink-900">Pratinjau sebelum disimpan</p>
						<button type="button" class="<?= UI_BTN ?>" data-ttd-reset><?= icon('refresh', 'h-4 w-4') ?> Pilih ulang</button>
					</div>
					<div class="mt-2 grid h-48 place-items-center rounded-md border border-line-300 bg-white p-4"><img alt="Pratinjau tanda tangan" class="max-h-40 max-w-full object-contain" data-preview></div>
				</div>

				<div class="mt-5 flex justify-end border-t border-line-200 pt-4">
					<button type="submit" class="<?= UI_BTN_PRIMARY ?> w-full sm:w-auto"><?= icon('upload', 'h-4 w-4') ?> Simpan Tanda Tangan</button>
				</div>
			</form>
		</section>
	</div>

	<aside class="<?= UI_CARD ?> h-fit p-5 text-sm text-ink-700">
		<h2 class="text-base font-semibold text-ink-900">Perlu diketahui</h2>
		<ul class="mt-3 list-disc space-y-2 pl-5">
			<?php if ($pemohon): ?>
				<li>Tanda tangan <strong class="font-semibold text-ink-900">wajib</strong> sebelum mengirim surat permohonan produk, dan dibubuhkan di bagian <em>Pemohon</em>.</li>
			<?php else: ?>
				<li>Tanda tangan hanya dipakai saat Anda <strong class="font-semibold text-ink-900">menyetujui</strong> surat permohonan.</li>
			<?php endif; ?>
			<li>Surat yang sudah ditandatangani tetap memakai tanda tangan saat itu, walaupun Anda mengganti atau menghapusnya nanti.</li>
			<li>Tepi kosong dipotong otomatis dan ukuran disesuaikan untuk surat.</li>
		</ul>
	</aside>
</div>

<?= page_script('akun-tanda-tangan') ?>
