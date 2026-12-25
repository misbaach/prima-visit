<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Langkah 1 Input LogBook: nomor HP → kartu customer lama (Ubah data customer · Lihat riwayat · Bukan dia) atau customer baru
 * (nama, gender, kecamatan "sesuai toko"; tanggal lahir & detail alamat dilipat), lalu waktu kunjungan (Ubah = LogBook susulan).
 * Variabel: $opsi, $area, $districts, $provinsi
 */
$choice = 'relative flex min-h-14 cursor-pointer items-center justify-center rounded-xl border-2 border-line-200 bg-white px-4 text-base font-medium text-ink-900 transition-colors hover:border-line-300 has-[:checked]:border-accent has-[:checked]:bg-brand-pink-50 has-[:checked]:text-accent-strong has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-accent has-[:disabled]:cursor-not-allowed has-[:disabled]:opacity-60';
$kab = $area ? preg_replace('/^Kabupaten /', 'Kab. ', $area['kabupaten']) : '';
?>
<section class="space-y-4" data-step="1" data-customer-section>
	<div class="<?= UI_CARD ?> rounded-xl p-5 sm:p-6">
		<label for="no_hp" class="text-base font-semibold text-ink-900">Nomor HP customer</label>
		<div class="relative mt-2">
			<span class="pointer-events-none absolute inset-y-0 left-4 flex items-center text-ink-500"><?= icon('phone', 'h-5 w-5') ?></span>
			<input id="no_hp" name="no_hp" type="tel" inputmode="numeric" required autocomplete="off" placeholder="08xx-xxxx-xxxx"
				class="block min-h-16 w-full rounded-xl border-2 border-line-500 bg-white py-3 pl-12 pr-4 text-2xl font-semibold tracking-wide text-ink-900 tabular placeholder:font-normal placeholder:text-ink-500 focus:border-accent focus:outline-none focus:ring-2 focus:ring-accent data-[found]:border-brand-mint-700"
				data-phone>
		</div>
		<p class="mt-2 text-sm text-ink-600" data-phone-hint>Ketik nomor HP — data customer lama muncul otomatis.</p>
		<p class="mt-1 hidden text-sm text-red-700" data-error="no_hp">Nomor HP minimal 10 digit.</p>

		<!-- Customer lama -->
		<div class="mt-4 hidden flex gap-3 rounded-xl border border-brand-mint-200 bg-brand-mint-50 p-4" data-found>
			<span class="grid h-12 w-12 shrink-0 place-items-center rounded-full bg-brand-mint-700 text-base font-semibold text-white" data-found-avatar aria-hidden="true"></span>
			<div class="min-w-0 flex-1">
				<p class="text-sm font-semibold text-brand-mint-800">✓ Customer lama<span data-found-count></span></p>
				<p class="text-lg font-semibold leading-snug text-ink-900" data-found-name></p>
				<p class="mt-0.5 text-sm text-ink-700" data-found-last></p>
				<p class="mt-0.5 text-xs font-medium text-brand-mint-800">Masuk target Data konsumen bila membeli lagi.</p>
				<p class="mt-0.5 text-xs text-ink-600" data-found-identity><a href="#" class="font-mono font-semibold underline underline-offset-2" data-found-code target="_blank" rel="noopener"></a> <span data-found-join></span></p>
				<div class="mt-2 flex flex-wrap gap-x-4">
					<button type="button" class="min-h-11 text-sm font-semibold text-brand-mint-800 underline underline-offset-2 mouse:lg:min-h-8" data-edit-customer aria-expanded="false">Ubah data customer</button>
					<button type="button" class="min-h-11 text-sm font-semibold text-brand-mint-800 underline underline-offset-2 mouse:lg:min-h-8" data-show-history>Lihat riwayat</button>
					<button type="button" class="min-h-11 text-sm font-medium text-ink-700 underline underline-offset-2 mouse:lg:min-h-8" data-not-them>Bukan dia</button>
				</div>
			</div>
		</div>

		<!-- Customer baru -->
		<p class="mt-4 hidden flex flex-wrap items-center gap-x-3 gap-y-1" data-new>
			<span class="rounded-full bg-sky-50 px-3 py-1 text-sm font-semibold text-sky-900">Customer baru</span>
			<span class="text-sm text-sky-900">Isi 3 data wajib di bawah</span>
			<span class="basis-full text-xs text-ink-600">Otomatis masuk target Data konsumen.</span>
		</p>

		<!-- Profil: wajib untuk customer baru; customer lama lewat "Ubah data customer" (yang sudah terisi terkunci) -->
		<div class="mt-5 hidden space-y-5" data-profile>
			<p class="hidden rounded-lg bg-paper px-3 py-2 text-sm text-ink-700" data-profile-locked><?= icon('lock', 'mr-1 inline h-4 w-4 align-[-3px]') ?>Data yang sudah tercatat
				terkunci — ada yang salah? Minta Admin memperbaikinya di Data Customer. Yang masih kosong boleh kamu lengkapi.</p>
			<div>
				<label for="nama_customer" class="<?= UI_LABEL ?>">Nama customer</label>
				<input id="nama_customer" name="nama_customer" type="text" required maxlength="150" class="<?= UI_INPUT ?> mt-1.5 min-h-12 uppercase" autocapitalize="characters" placeholder="NAMA LENGKAP">
				<p class="mt-1 hidden text-sm text-red-700" data-error="nama_customer">Nama customer wajib diisi.</p>
			</div>
			<fieldset>
				<legend class="<?= UI_LABEL ?>">Gender</legend>
				<div class="mt-1.5 grid grid-cols-2 gap-3">
					<?php foreach ($opsi['gender'] as $g): ?>
						<label class="<?= $choice ?>"><input type="radio" name="gender" value="<?= $g ?>" class="absolute inset-0 h-full w-full cursor-pointer opacity-0"> <?= $g ?></label>
					<?php endforeach; ?>
				</div>
				<p class="mt-1 hidden text-sm text-red-700" data-error="gender">Pilih gender customer.</p>
			</fieldset>

			<!-- Kecamatan: provinsi & kabupaten bawaan = yang paling sering dipakai customer toko ini; "Customer dari kota lain?" membuka keduanya -->
			<div data-wilayah data-area-default="<?= $area ? html_escape(json_encode(array('p' => $area['provinsi_kode'], 'k' => $area['kabupaten_kode']))) : '' ?>">
				<div class="<?= $area ? 'hidden' : '' ?> mb-4 grid grid-cols-1 gap-4 sm:grid-cols-2" data-area-full>
					<div>
						<label for="provinsi_kode" class="<?= UI_LABEL ?>">Provinsi</label>
						<select id="provinsi_kode" name="provinsi_kode" class="<?= UI_INPUT ?> mt-1.5" data-combobox data-placeholder="Cari provinsi…">
							<option value="">Pilih provinsi</option>
							<?php foreach ($provinsi as $kode => $nama): ?><option value="<?= $kode ?>" <?= $area && $area['provinsi_kode'] === (string) $kode ? 'selected' : '' ?>><?= html_escape($nama) ?></option><?php endforeach; ?>
						</select>
					</div>
					<div>
						<label for="kabupaten_kode" class="<?= UI_LABEL ?>">Kota / Kabupaten</label>
						<select id="kabupaten_kode" name="kabupaten_kode" class="<?= UI_INPUT ?> mt-1.5" data-combobox data-placeholder="Cari kota/kabupaten…" data-empty="Pilih provinsi dulu" <?= $area ? '' : 'disabled' ?>>
							<option value="">Pilih kota/kabupaten</option>
							<?php if ($area): ?><option value="<?= $area['kabupaten_kode'] ?>" selected><?= html_escape($area['kabupaten']) ?></option><?php endif; ?>
						</select>
					</div>
				</div>
				<label for="kecamatan_kode" class="<?= UI_LABEL ?>">Kecamatan</label>
				<select id="kecamatan_kode" name="kecamatan_kode" class="<?= UI_INPUT ?> mt-1.5" data-combobox data-placeholder="Cari kecamatan…" data-empty="Pilih kota/kabupaten dulu" <?= $area ? '' : 'disabled' ?>>
					<option value="">Pilih kecamatan</option>
					<?php foreach ($districts as $d): ?><option value="<?= $d['kode'] ?>"><?= html_escape($d['nama']) ?></option><?php endforeach; ?>
				</select>
				<?php if ($area): ?>
					<p class="mt-1.5 text-sm text-ink-600" data-area-note><?= html_escape($area['provinsi'].' · '.$kab) ?> (sesuai toko).
						<button type="button" class="font-medium text-accent-strong underline underline-offset-2" data-area-other>Customer dari kota lain?</button></p>
				<?php endif; ?>
				<p class="mt-1 hidden text-sm text-red-700" data-error="wilayah">Pilih provinsi, kota/kabupaten, dan kecamatan customer.</p>
			</div>

			<button type="button" class="inline-flex min-h-11 items-center gap-1 text-base font-semibold text-accent-strong" aria-expanded="false" aria-controls="lb-more-profile" data-more-profile>+ Tanggal lahir &amp; detail alamat (opsional)</button>
			<div id="lb-more-profile" class="hidden space-y-4" data-more-fields>
				<div>
					<label for="tanggal_lahir" class="<?= UI_LABEL ?>">Tanggal lahir <span class="font-normal text-ink-600">(opsional)</span></label>
					<input id="tanggal_lahir" name="tanggal_lahir" type="date" min="1900-01-01" max="<?= date('Y-m-d') ?>" class="<?= UI_INPUT ?> mt-1.5">
					<p class="mt-1 hidden text-sm text-red-700" data-error="tanggal_lahir">Tanggal lahir tidak boleh setelah hari ini.</p>
				</div>
				<div>
					<label for="alamat" class="<?= UI_LABEL ?>">Detail alamat <span class="font-normal text-ink-600">(opsional)</span></label>
					<textarea id="alamat" name="alamat" rows="2" maxlength="255" autocomplete="street-address" class="<?= UI_INPUT ?> mt-1.5" placeholder="Jalan, perumahan, RT/RW — mis. Jl. Dhoho No. 45"></textarea>
				</div>
			</div>
		</div>
	</div>

	<!-- Waktu kunjungan: bawaan sekarang; LogBook susulan boleh mundur maks. BACKDATE_DAYS hari (waktu input tetap tercatat) -->
	<div class="<?= UI_CARD ?> rounded-xl p-5 sm:px-6" data-visit-card>
		<div class="flex items-center gap-4">
			<?= icon('clock', 'h-6 w-6 shrink-0 text-ink-600') ?>
			<p class="min-w-0 flex-1"><span class="block text-sm text-ink-600">Waktu kunjungan</span>
				<span class="block font-semibold text-ink-900" data-visit-label></span></p>
			<button type="button" class="min-h-11 shrink-0 text-sm font-semibold text-accent-strong underline underline-offset-2" aria-expanded="false" aria-controls="lb-visit-fields" data-visit-edit>Ubah (susulan)</button>
		</div>
		<div id="lb-visit-fields" class="mt-4 hidden grid grid-cols-2 gap-3 border-t border-line-200 pt-4" data-visit-fields>
			<div>
				<label for="tanggal" class="<?= UI_LABEL ?>">Tanggal</label>
				<input id="tanggal" name="tanggal" type="date" required value="<?= date('Y-m-d') ?>" max="<?= date('Y-m-d') ?>"
					min="<?= date('Y-m-d', strtotime('-'.Logbook_model::BACKDATE_DAYS.' days')) ?>" class="<?= UI_INPUT ?> mt-1.5" aria-describedby="tanggal-help" data-visit-date>
			</div>
			<div>
				<label for="jam_kunjungan" class="<?= UI_LABEL ?>">Jam</label>
				<input id="jam_kunjungan" name="jam_kunjungan" type="time" required class="<?= UI_INPUT ?> mt-1.5" data-now>
			</div>
			<p id="tanggal-help" class="col-span-2 text-xs text-ink-600" data-visit-date-help>LogBook susulan boleh mundur paling jauh <?= Logbook_model::BACKDATE_DAYS ?> hari.</p>
			<p class="col-span-2 hidden rounded-md bg-brand-peach-50 px-2 py-1 text-xs text-brand-peach-800" data-backdate role="status">LogBook tanggal mundur — tercatat dibuat hari ini.</p>
			<p class="col-span-2 hidden text-sm text-red-700" data-error="tanggal">Tanggal kunjungan paling jauh <?= Logbook_model::BACKDATE_DAYS ?> hari lalu dan tidak boleh setelah hari ini.</p>
		</div>
	</div>
</section>
