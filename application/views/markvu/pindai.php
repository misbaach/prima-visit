<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Pindai QR Mark-Vu → pratinjau → simpan (migrasi 102). Laporan diambil TABLET dari API Mark-Vu (assets/js/markvu.js), lalu dibaca
 * & diperiksa server (Markvu::pratinjau). Variabel: $stores (id => toko aktif yang boleh dipilih), $store (toko hari ini BA; NULL
 * selain BA), $gender, $vendor (URL assets/vendor/), $ulang (hasil Menunggu data yang diambil ulang — Tahap 2B; NULL = pindai baru).
 * Laporan gagal diambil (bukan saat Ambil ulang) → form "Simpan tautan dulu" (data-markvu-pending-form, status Menunggu data).
 * Tahap 3A: tablet juga mengambil laporan lengkap 3 sisi wajah (field lengkap); $lengkapi = hasil lama yang dilengkapi
 * (Lengkapi laporan: dibaca otomatis lalu langsung disimpan, tanpa form customer).
 */
$is_ba    = $user['role'] === Role::BA;
$no_store = $is_ba && ! $store && ! $ulang && ! $lengkapi;
$step  = function ($n, $title) {
	return '<h2 class="flex items-center gap-2 text-base font-semibold text-ink-900"><span class="grid h-6 w-6 place-items-center rounded-full bg-accent'
		.' text-xs text-white">'.$n.'</span> '.$title.'</h2>';
};
$choice = 'flex min-h-11 cursor-pointer items-center gap-2 rounded-md border border-line-300 px-3 text-sm text-ink-900 hover:border-line-500'
	.' has-[:checked]:border-accent has-[:checked]:bg-brand-pink-50 has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-accent';
?>

<?= page_header('Pindai QR Mark-Vu', 'Setelah cek kulit selesai, pindai QR yang muncul di layar alat. Hasilnya diperiksa dulu sebelum disimpan.') ?>

<?php if ($ulang): ?>
	<section class="mb-6 flex flex-col gap-3 rounded-lg border border-sky-200 bg-sky-50 p-4 text-sm text-sky-900 sm:flex-row sm:items-center sm:justify-between" data-markvu-ulang>
		<p><b class="font-semibold">Ambil ulang: <?= html_escape($ulang['nama']) ?></b> · <?= html_escape($ulang['nama_toko'].' · '.$ulang['nama_kota']) ?>
			· tautan disimpan <?= tanggal_indo($ulang['dibuat_pada'], 'short') ?>. Laporan dibaca otomatis; hasilnya tetap tercatat untuk toko &amp; BA ini.</p>
		<button type="button" class="<?= UI_BTN ?> shrink-0" data-markvu-ulang-retry><?= icon('refresh', 'h-4 w-4') ?> Coba lagi</button>
	</section>
<?php elseif ($lengkapi): ?>
	<section class="mb-6 flex flex-col gap-3 rounded-lg border border-sky-200 bg-sky-50 p-4 text-sm text-sky-900 sm:flex-row sm:items-center sm:justify-between" data-markvu-lengkapi>
		<p><b class="font-semibold">Lengkapi laporan: <?= html_escape($lengkapi['customer_id'] ? $lengkapi['nama_customer'] : $lengkapi['nama']) ?></b>
			· cek <?= tanggal_indo($lengkapi['tanggal_pemeriksaan'], 'short') ?> · <?= html_escape($lengkapi['nama_toko']) ?>. Data 3 sisi wajah, indikator &amp; foto
			dibaca otomatis dari Mark-Vu lalu disimpan ke hasil ini.</p>
		<button type="button" class="<?= UI_BTN ?> shrink-0" data-markvu-ulang-retry><?= icon('refresh', 'h-4 w-4') ?> Coba lagi</button>
	</section>
<?php elseif ($is_ba && $store): ?>
	<?php $this->load->view('partials/store_picker', array('url' => 'analisis-kulit/pindai', 'note' => 'Hasil cek kulit dicatat untuk toko ini')); ?>
<?php elseif ($is_ba): ?>
	<div class="mb-6 flex items-start gap-2 rounded-lg border border-brand-peach-300 bg-brand-peach-50 p-4 text-sm text-brand-peach-900" role="alert" data-markvu-no-store>
		<?= icon('warning', 'mt-0.5 h-4 w-4 shrink-0') ?><span>Kamu belum punya toko aktif, jadi hasil belum bisa disimpan. Minta TL atau Admin mengatur penugasan tokomu.</span>
	</div>
<?php endif; ?>

<section class="<?= UI_CARD ?> p-5" data-markvu-source>
	<?= $step(1, 'QR laporan Mark-Vu') ?>
	<div class="mt-4 grid grid-cols-1 gap-2 sm:grid-cols-3">
		<button type="button" class="<?= UI_BTN_PRIMARY ?>" data-markvu-camera><?= icon('camera', 'h-4 w-4') ?> Pindai dengan kamera</button>
		<label class="<?= UI_BTN ?> cursor-pointer has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-accent">
			<?= icon('upload', 'h-4 w-4') ?> Unggah foto QR
			<input type="file" accept="image/*" class="sr-only" data-markvu-photo>
		</label>
		<button type="button" class="<?= UI_BTN ?>" data-markvu-paste-toggle aria-expanded="false" aria-controls="markvu-paste"><?= icon('link', 'h-4 w-4') ?> Tempel tautan</button>
	</div>

	<div class="mt-4 hidden" data-markvu-scanner>
		<div class="relative mx-auto aspect-square w-full max-w-sm overflow-hidden rounded-lg bg-ink-900">
			<video class="h-full w-full object-cover" playsinline muted data-markvu-video></video>
			<div class="pointer-events-none absolute inset-[15%] rounded-lg border-2 border-white/80" aria-hidden="true"></div>
		</div>
		<div class="mt-2 flex justify-center"><button type="button" class="<?= UI_BTN ?>" data-markvu-stop><?= icon('stop', 'h-4 w-4') ?> Berhenti</button></div>
	</div>

	<form id="markvu-paste" class="mt-4 hidden" data-markvu-paste>
		<label for="markvu-link" class="<?= UI_LABEL ?>">Tautan laporan</label>
		<div class="mt-1.5 flex flex-col gap-2 sm:flex-row">
			<input id="markvu-link" type="url" inputmode="url" autocomplete="off" placeholder="https://aisiausa.umersoft.com:8861/index.html?…" class="<?= UI_FILTER ?>" data-markvu-link>
			<button type="submit" class="<?= UI_BTN_PRIMARY ?> shrink-0"><?= icon('search', 'h-4 w-4') ?> Baca laporan</button>
		</div>
		<p class="<?= UI_HELP ?>">Bila QR tidak terbaca: buka QR di HP customer, salin tautannya, lalu tempel di sini.</p>
	</form>

	<p class="mt-4 text-sm font-medium text-ink-700" role="status" aria-live="polite" data-markvu-status>Pilih cara membaca QR untuk memulai.</p>
	<p class="mt-2 hidden items-start gap-2 rounded-lg border border-brand-peach-300 bg-brand-peach-50 p-3 text-sm text-brand-peach-900 [&:not(.hidden)]:flex" role="alert" data-markvu-sudah>
		<?= icon('warning', 'mt-0.5 h-4 w-4 shrink-0') ?><span>QR ini <b class="font-semibold">sudah pernah disimpan</b>. <a href="#" class="font-semibold underline underline-offset-2" data-markvu-sudah-link>Buka hasilnya</a></span>
	</p>
	<p class="mt-2 hidden items-start gap-2 rounded-lg border border-sky-200 bg-sky-50 p-3 text-sm text-sky-900 [&:not(.hidden)]:flex" role="alert" data-markvu-menunggu>
		<?= icon('warning', 'mt-0.5 h-4 w-4 shrink-0') ?><span>QR ini sudah tersimpan sebagai <b class="font-semibold">Menunggu data</b>. <a href="#" class="font-semibold underline underline-offset-2" data-markvu-menunggu-link>Lengkapi lewat Ambil ulang</a></span>
	</p>
</section>

<?php if ( ! $ulang && ! $lengkapi): ?>
<form action="<?= site_url('analisis-kulit/simpan_tautan') ?>" class="<?= UI_CARD ?> mt-6 space-y-4 p-5" data-ajax-form data-reset="false" data-markvu-pending-form hidden>
	<input type="hidden" name="tautan" data-markvu-pending-tautan>
	<div>
		<h2 class="text-base font-semibold text-ink-900">Simpan tautannya dulu?</h2>
		<p class="mt-1 text-sm text-ink-600">Bila internet tetap tidak bisa membuka Mark-Vu, simpan tautan ini sebagai <b class="font-semibold">Menunggu data</b>.
			Hasil, foto &amp; data customer dilengkapi nanti lewat <b class="font-semibold">Ambil ulang</b> — customer tidak perlu dicek ulang.</p>
	</div>
	<div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
		<?php if ($is_ba): ?>
			<input type="hidden" name="store_id" value="<?= $store ? (int) $store['id'] : '' ?>">
		<?php else: ?>
			<div data-field>
				<label for="pending_store_id" class="<?= UI_LABEL ?>">Toko tempat cek <span class="text-red-600">*</span></label>
				<select id="pending_store_id" name="store_id" required class="<?= UI_INPUT ?>" data-combobox data-placeholder="Cari nama toko atau kota…">
					<option value="">Pilih toko</option>
					<?php foreach ($stores as $s): ?><option value="<?= (int) $s['id'] ?>"><?= html_escape($s['nama_toko'].' · '.$s['nama_kota']) ?></option><?php endforeach; ?>
				</select>
			</div>
		<?php endif; ?>
		<div data-field>
			<label for="pending_nama" class="<?= UI_LABEL ?>">Nama customer <span class="text-red-600">*</span></label>
			<input id="pending_nama" name="nama" type="text" required maxlength="150" class="<?= UI_INPUT ?> uppercase" autocapitalize="characters">
		</div>
	</div>
	<div data-field>
		<label class="flex cursor-pointer items-start gap-3 rounded-lg border border-line-300 p-3 text-sm text-ink-800 has-[:checked]:border-accent has-[:checked]:bg-brand-pink-50">
			<input type="checkbox" name="persetujuan" value="1" required class="mt-0.5 h-5 w-5 shrink-0">
			<span>Customer sudah diberi tahu dan <b class="font-semibold">setuju</b> hasil cek kulit serta foto wajahnya disimpan oleh Primaderma untuk keperluan konsultasi &amp; rekomendasi produk.</span>
		</label>
	</div>
	<div class="flex flex-col gap-2 sm:flex-row sm:justify-end">
		<button type="submit" class="<?= UI_BTN_PRIMARY ?>" <?= $no_store ? 'disabled' : '' ?>><?= icon('link', 'h-4 w-4') ?> Simpan tautan (Menunggu data)</button>
	</div>
</form>
<?php endif; ?>

<section class="mt-6" hidden data-markvu-preview>
	<h2 class="mb-3 flex items-center gap-2 text-base font-semibold text-ink-900"><span class="grid h-6 w-6 place-items-center rounded-full bg-accent text-xs text-white">2</span> Hasil cek kulit</h2>
	<div data-markvu-preview-body></div>
</section>

<form action="<?= site_url('analisis-kulit/simpan') ?>" class="mt-6 space-y-6 pb-24 lg:pb-0" data-ajax-form data-reset="false" data-markvu-form data-guard-unsaved data-markvu-customer-form hidden>
	<input type="hidden" name="tautan" data-markvu-field="tautan">
	<input type="hidden" name="laporan" data-markvu-field="laporan">
	<input type="hidden" name="pengukuran" data-markvu-field="pengukuran">
	<input type="hidden" name="lengkap" data-markvu-field="lengkap">
	<?php if ($ulang): ?><input type="hidden" name="ulang" value="<?= (int) $ulang['id'] ?>"><?php endif; ?>

	<section class="<?= UI_CARD ?> p-5">
		<?= $step(3, 'Data customer') ?>
		<div class="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-2">
			<?php if ($ulang): ?>
				<p class="text-sm text-ink-700 sm:col-span-2">Toko tempat cek: <b class="font-semibold"><?= html_escape($ulang['nama_toko'].' · '.$ulang['nama_kota']) ?></b></p>
			<?php elseif ($is_ba): ?>
				<input type="hidden" name="store_id" value="<?= $store ? (int) $store['id'] : '' ?>">
			<?php else: ?>
				<div class="sm:col-span-2" data-field>
					<label for="store_id" class="<?= UI_LABEL ?>">Toko tempat cek <span class="text-red-600">*</span></label>
					<select id="store_id" name="store_id" required class="<?= UI_INPUT ?>" data-combobox data-placeholder="Cari nama toko atau kota…">
						<option value="">Pilih toko</option>
						<?php foreach ($stores as $s): ?><option value="<?= (int) $s['id'] ?>"><?= html_escape($s['nama_toko'].' · '.$s['nama_kota']) ?></option><?php endforeach; ?>
					</select>
				</div>
			<?php endif; ?>
			<div class="sm:col-span-2" data-field>
				<label for="no_hp" class="<?= UI_LABEL ?>">Nomor HP <span class="text-xs font-normal text-ink-600">(kosongkan bila customer tidak memberi nomor)</span></label>
				<input id="no_hp" name="no_hp" type="tel" inputmode="numeric" maxlength="25" autocomplete="off" placeholder="08xx-xxxx-xxxx" class="<?= UI_INPUT ?>" data-markvu-phone
					data-markvu-cari="<?= site_url('analisis-kulit/cari_customer') ?>">
				<p class="<?= UI_HELP ?>">Customer lama dikenali dari nomor HP — nama, gender &amp; tanggal lahirnya tidak diubah. Nomor baru = customer baru.</p>
				<p class="mt-2 hidden rounded-lg border border-brand-mint-200 bg-brand-mint-50 p-3 text-sm text-brand-mint-900" role="status" data-markvu-found></p>
				<p class="mt-2 hidden rounded-lg bg-paper p-3 text-sm text-ink-600" role="status" data-markvu-new>Customer baru — dibuat dari data di bawah saat disimpan.</p>
				<p class="mt-2 hidden rounded-lg bg-amber-100 p-3 text-sm text-amber-900" role="status" data-markvu-nophone>Tanpa nomor HP, hasil disimpan sebagai <b class="font-semibold">Belum terhubung</b> dan bisa dihubungkan ke customer nanti.</p>
			</div>
			<div data-field>
				<label for="nama" class="<?= UI_LABEL ?>">Nama customer <span class="text-red-600">*</span></label>
				<input id="nama" name="nama" type="text" required maxlength="150" class="<?= UI_INPUT ?> uppercase" autocapitalize="characters" data-markvu-name>
			</div>
			<div data-field>
				<label for="tanggal_lahir" class="<?= UI_LABEL ?>">Tanggal lahir <span class="text-xs font-normal text-ink-600">(opsional)</span></label>
				<input id="tanggal_lahir" name="tanggal_lahir" type="date" min="1900-01-01" max="<?= date('Y-m-d') ?>" class="<?= UI_INPUT ?>" data-markvu-birth>
			</div>
			<fieldset class="sm:col-span-2" data-field>
				<legend class="<?= UI_LABEL ?>">Gender <span class="text-red-600">*</span></legend>
				<div class="mt-1.5 grid grid-cols-2 gap-2 sm:max-w-md">
					<?php foreach ($gender as $g): ?>
						<label class="<?= $choice ?>"><input type="radio" name="gender" value="<?= $g ?>" required class="h-4 w-4 shrink-0" data-markvu-gender> <?= $g ?></label>
					<?php endforeach; ?>
				</div>
			</fieldset>
		</div>
	</section>

	<section class="<?= UI_CARD ?> p-5">
		<?= $step(4, 'Persetujuan &amp; simpan') ?>
		<div class="mt-4" data-field>
			<label class="flex cursor-pointer items-start gap-3 rounded-lg border border-line-300 p-3 text-sm text-ink-800 has-[:checked]:border-accent has-[:checked]:bg-brand-pink-50">
				<input type="checkbox" name="persetujuan" value="1" required class="mt-0.5 h-5 w-5 shrink-0">
				<span>Customer sudah diberi tahu dan <b class="font-semibold">setuju</b> hasil cek kulit serta foto wajahnya disimpan oleh Primaderma untuk keperluan konsultasi &amp; rekomendasi produk.</span>
			</label>
		</div>
		<div class="mt-5 flex flex-col gap-2 sm:flex-row sm:justify-end">
			<a href="<?= site_url('analisis-kulit') ?>" class="<?= UI_BTN ?>">Batal</a>
			<button type="submit" class="<?= UI_BTN_PRIMARY ?>" <?= $no_store ? 'disabled data-no-store' : '' ?>><?= icon('check', 'h-4 w-4') ?> Simpan hasil cek kulit</button>
		</div>
	</section>
</form>

<?= page_data('markvu-config', array('pratinjau' => 'analisis-kulit/pratinjau', 'api' => Markvu_report::API,
	'host' => Markvu_report::HOST, 'port' => Markvu_report::LINK_PORT, 'indikator' => array_keys(Markvu_full_report::INDICATORS),
	'ulang' => $ulang ? array('id' => (int) $ulang['id'], 'tautan' => $ulang['tautan']) : NULL,
	'lengkapi' => $lengkapi ? array('url' => 'analisis-kulit/lengkapi/'.(int) $lengkapi['id'], 'tautan' => $lengkapi['tautan']) : NULL)) ?>
<script src="<?= $vendor ?>jsqr/jsQR.js"></script>
<?= page_script('markvu') ?>
