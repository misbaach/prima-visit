<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Pilih toko hari ini (Toko_hari_ini::index) — wajib sekali per hari untuk BA, dipakai otomatis di halaman berikutnya.
 * Variabel: $stores (id => toko yang ditugaskan, Penugasan BA), $today_row (pilihan hari ini | NULL), $pilihan (id terpilih/saran, 0 = belum), $lanjut (path halaman asal, '' = tidak ada)
 */
$many  = count($stores) > 8;   // banyak toko → kotak pilihan dengan pencarian
$where = function ($s) {   // kartu: nama toko, kota, alamat (tanpa retailer); alamat yang sama dengan nama kota tidak diulang
	$alamat = trim((string) $s['alamat']);
	return strcasecmp($alamat, $s['nama_kota']) === 0 ? '' : $alamat;
};
?>
<div class="mx-auto max-w-2xl">
	<div class="mb-6 text-center">
		<span class="mx-auto mb-3 grid h-14 w-14 place-items-center rounded-full bg-brand-pink-50 text-accent" aria-hidden="true"><?= icon('store', 'h-7 w-7') ?></span>
		<h1 class="text-2xl text-ink-900"><?= $today_row ? 'Ganti toko hari ini' : 'Hari ini kamu di toko mana?' ?></h1>
		<p class="mt-1 text-sm text-ink-600"><?= tanggal_indo($today) ?> · <?= html_escape($user['nama_lengkap']) ?></p>
	</div>

	<?php if ($today_row): ?>
		<p class="mb-4 flex items-center gap-2 rounded-lg bg-brand-mint-50 p-3 text-sm text-brand-mint-900" data-today-current>
			<?= icon('check-circle', 'h-5 w-5 shrink-0') ?>
			<span>Sekarang tercatat di <b class="font-semibold"><?= html_escape($today_row['nama_toko']) ?></b> sejak <?= substr($today_row['dipilih_pada'], 11, 5) ?>.</span>
		</p>
	<?php elseif ($lanjut !== ''): ?>
		<p class="mb-4 flex items-center gap-2 rounded-lg bg-brand-peach-50 p-3 text-sm text-brand-peach-900" role="status">
			<?= icon('info', 'h-5 w-5 shrink-0') ?> Pilih toko dulu — setelah itu halaman yang kamu buka langsung dilanjutkan.
		</p>
	<?php endif; ?>

	<?php if ( ! $stores): ?>
		<div class="<?= UI_CARD ?>">
			<?= empty_state('Belum ada toko yang ditugaskan kepadamu', 'Minta Admin atau Team Leader menugaskanmu ke toko (menu Penugasan BA). Sementara itu kamu tetap bisa membuka aplikasi.', 'store') ?>
			<div class="border-t border-line-200 px-5 py-4 text-center"><a href="<?= site_url('dashboard') ?>" class="<?= UI_BTN ?>">Ke Dashboard</a></div>
		</div>
	<?php else: ?>
	<form class="<?= UI_CARD ?>" action="<?= site_url('toko-hari-ini/pilih') ?>" data-ajax-form novalidate data-today-form>
		<fieldset class="p-5" data-field>
			<legend class="<?= UI_LABEL ?>">Toko tempatmu bertugas <span class="text-red-600">*</span></legend>
			<p class="<?= UI_HELP ?> max-w-xl">Dipakai otomatis di LogBook, Stok, Permohonan, Analisis Kulit &amp; Kunjungan. Berlaku sampai hari ini berakhir — bisa diganti kapan saja.</p>
			<?php if ($many): ?>
				<label for="today-store" class="sr-only">Toko</label>
				<select id="today-store" name="store_id" required class="<?= UI_INPUT ?>" data-combobox data-placeholder="Cari nama toko atau kota…">
					<option value="">Pilih toko…</option>
					<?php foreach ($stores as $s): ?><option value="<?= $s['id'] ?>"<?= $s['id'] === $pilihan ? ' selected' : '' ?>><?= html_escape($s['nama_toko'].' — '.$s['nama_kota']) ?></option><?php endforeach; ?>
				</select>
			<?php else: ?>
			<div class="mt-3 grid grid-cols-1 gap-2 sm:grid-cols-2">
				<?php foreach ($stores as $s): ?>
					<label class="flex min-h-14 cursor-pointer items-start gap-3 rounded-lg border border-line-300 p-3 transition-colors hover:bg-paper has-[:checked]:border-accent has-[:checked]:bg-brand-pink-50" data-today-option>
						<input type="radio" name="store_id" value="<?= $s['id'] ?>" class="mt-1 h-4 w-4 shrink-0 accent-accent" required<?= $s['id'] === $pilihan ? ' checked' : '' ?>>
						<span class="min-w-0 text-sm">
							<span class="block font-medium text-ink-900"><?= html_escape($s['nama_toko']) ?></span>
							<span class="mt-0.5 flex items-center gap-1 font-medium text-accent-strong" data-today-city><?= icon('map-pin', 'h-3.5 w-3.5 shrink-0') ?><?= html_escape($s['nama_kota']) ?></span>
							<?php if ($where($s) !== ''): ?><span class="block text-ink-600" data-today-address><?= html_escape($where($s)) ?></span><?php endif; ?>
						</span>
					</label>
				<?php endforeach; ?>
			</div>
			<?php endif; ?>
		</fieldset>
		<div class="flex flex-col-reverse gap-2 border-t border-line-200 px-5 py-4 sm:flex-row sm:justify-end">
			<?php if ($today_row): ?><a href="<?= site_url($lanjut !== '' ? $lanjut : 'dashboard') ?>" class="<?= UI_BTN ?>">Batal</a><?php endif; ?>
			<button type="submit" class="<?= UI_BTN_PRIMARY ?>"><?= icon('map-pin', 'h-4 w-4') ?> <?= $today_row ? 'Ganti toko' : 'Mulai bertugas' ?></button>
		</div>
	</form>
	<?php endif; ?>
</div>
