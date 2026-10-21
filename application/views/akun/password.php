<?php defined('BASEPATH') OR exit('No direct script access allowed'); /** Variabel: $wajib (akun wajib mengganti kata sandi sebelum memakai aplikasi) */ ?>

<?= page_header('Ganti Password', 'Gunakan kata sandi yang kuat dan jangan bagikan ke siapa pun.') ?>

<?php if ( ! empty($wajib)): ?>
	<div class="mb-6 flex items-start gap-3 rounded-lg border border-brand-peach-300 bg-brand-peach-50 p-4 text-sm text-brand-peach-800" role="alert" data-wajib-ganti>
		<?= icon('warning', 'mt-0.5 h-5 w-5 shrink-0') ?>
		<div>
			<p class="font-semibold">Ganti kata sandi Anda terlebih dahulu</p>
			<p class="mt-0.5">Akun ini masih memakai kata sandi bawaan atau kata sandi yang dibuat Admin. Demi keamanan data customer &amp; toko, buat kata sandi baru yang hanya Anda ketahui sebelum melanjutkan.</p>
		</div>
	</div>
<?php endif; ?>

<div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
	<form class="<?= UI_CARD ?> lg:col-span-2" data-password-form novalidate action="<?= site_url('akun/simpan_password') ?>">
		<div class="space-y-5 p-5">
			<div>
				<label for="pw-old" class="<?= UI_LABEL ?>">Kata sandi saat ini <span class="text-red-600">*</span></label>
				<input id="pw-old" name="old" type="password" required autocomplete="current-password" class="<?= UI_INPUT ?>">
				<p class="mt-1 hidden text-xs text-red-600" data-error="old">Masukkan kata sandi saat ini.</p>
			</div>
			<div>
				<label for="pw-new" class="<?= UI_LABEL ?>">Kata sandi baru <span class="text-red-600">*</span></label>
				<div class="relative mt-1.5">
					<input id="pw-new" name="new" type="password" required autocomplete="new-password" class="<?= UI_INPUT ?> !mt-0 pr-12">
					<button type="button" class="absolute inset-y-px right-px grid w-11 place-items-center rounded-r-[5px] text-ink-600 transition-colors hover:bg-paper hover:text-ink-900 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-accent"
						aria-controls="pw-new" aria-pressed="false" aria-label="Tampilkan kata sandi baru" title="Tampilkan kata sandi baru" data-show="pw-new"><?= icon('eye', 'h-5 w-5') ?><span class="hidden" data-icon-hide><?= icon('eye-slash', 'h-5 w-5') ?></span></button>
				</div>
				<!-- Kekuatan -->
				<div class="mt-2 flex gap-1" aria-hidden="true">
					<?php for ($i = 0; $i < 4; $i++): ?><span class="h-1.5 flex-1 rounded-full bg-line-200" data-meter></span><?php endfor; ?>
				</div>
				<p class="mt-1 text-xs text-ink-600" data-strength>Kekuatan: —</p>
				<ul class="mt-3 grid grid-cols-1 gap-1 text-xs sm:grid-cols-2">
					<li class="flex items-center gap-1.5 text-ink-600" data-rule="len"><?= icon('check', 'h-3.5 w-3.5') ?> Minimal 8 karakter</li>
					<li class="flex items-center gap-1.5 text-ink-600" data-rule="case"><?= icon('check', 'h-3.5 w-3.5') ?> Huruf besar &amp; kecil</li>
					<li class="flex items-center gap-1.5 text-ink-600" data-rule="num"><?= icon('check', 'h-3.5 w-3.5') ?> Mengandung angka</li>
					<li class="flex items-center gap-1.5 text-ink-600" data-rule="diff"><?= icon('check', 'h-3.5 w-3.5') ?> Berbeda dari kata sandi lama</li>
				</ul>
			</div>
			<div>
				<label for="pw-confirm" class="<?= UI_LABEL ?>">Ulangi kata sandi baru <span class="text-red-600">*</span></label>
				<input id="pw-confirm" name="confirm" type="password" required autocomplete="new-password" class="<?= UI_INPUT ?>">
				<p class="mt-1 hidden text-xs text-red-600" data-error="confirm">Konfirmasi kata sandi tidak sama.</p>
			</div>
		</div>
		<div class="flex justify-end gap-2 border-t border-line-200 px-5 py-4">
			<a href="<?= site_url('dashboard') ?>" class="<?= UI_BTN ?>">Batal</a>
			<button type="submit" class="<?= UI_BTN_PRIMARY ?>" data-submit disabled>Simpan Kata Sandi</button>
		</div>
	</form>

	<aside class="<?= UI_CARD ?> self-start p-5">
		<div class="flex items-center gap-3">
			<?= avatar($user['nama_lengkap'], 'h-11 w-11 text-sm bg-brand-pink-100 text-accent-strong') ?>
			<div>
				<p class="font-medium text-ink-900"><?= html_escape($user['nama_lengkap']) ?></p>
				<p class="text-xs text-ink-600"><?= html_escape($user['email']) ?></p>
			</div>
		</div>
		<div class="mt-4 space-y-3 text-sm text-ink-600">
			<p class="flex gap-2"><?= icon('lock', 'h-4 w-4 shrink-0 text-ink-500') ?> Kata sandi disimpan terenkripsi — Admin pun tidak bisa melihatnya.</p>
			<p class="flex gap-2"><?= icon('info', 'h-4 w-4 shrink-0 text-ink-500') ?> Lupa kata sandi? Minta Admin melakukan reset dari halaman Pengguna.</p>
		</div>
	</aside>
</div>

<?= page_script('akun-password') ?>
