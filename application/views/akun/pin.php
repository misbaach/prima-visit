<?php defined('BASEPATH') OR exit('No direct script access allowed');
/** PIN TTD Manager Retail (Akun::pin). Variabel: $diatur (waktu PIN dibuat | NULL), $punya_ttd (sudah punya tanda tangan) */
?>

<?= page_header('PIN TTD', 'Dipakai saat menyetujui atau menolak surat permohonan lewat link WhatsApp — tanpa perlu login.') ?>

<div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
	<form class="<?= UI_CARD ?> lg:col-span-2" action="<?= site_url('akun/simpan_pin') ?>" data-ajax-form novalidate data-pin-form>
		<div class="space-y-5 p-5">
			<p class="flex items-center gap-2 rounded-lg p-3 text-sm <?= $diatur ? 'bg-brand-mint-50 text-brand-mint-900' : 'bg-brand-peach-50 text-brand-peach-900' ?>" data-pin-status>
				<?= icon($diatur ? 'check-circle' : 'warning', 'h-5 w-5 shrink-0') ?>
				<?= $diatur ? 'PIN sudah dibuat '.tanggal_indo(substr($diatur, 0, 10), 'short').'. Isi form ini untuk menggantinya.' : 'Belum ada PIN — link persetujuan WhatsApp belum bisa dikirim ke Anda.' ?>
			</p>
			<div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
				<div data-field>
					<label for="pin-new" class="<?= UI_LABEL ?>">PIN baru <span class="text-red-600">*</span></label>
					<input id="pin-new" name="pin" type="password" inputmode="numeric" pattern="\d{4,6}" minlength="4" maxlength="6" required autocomplete="new-password" class="<?= UI_INPUT ?> tracking-[0.4em]">
					<p class="<?= UI_HELP ?>">4–6 angka. Bukan angka sama semua atau berurutan.</p>
				</div>
				<div data-field>
					<label for="pin-again" class="<?= UI_LABEL ?>">Ulangi PIN <span class="text-red-600">*</span></label>
					<input id="pin-again" name="pin2" type="password" inputmode="numeric" pattern="\d{4,6}" minlength="4" maxlength="6" required autocomplete="new-password" class="<?= UI_INPUT ?> tracking-[0.4em]">
				</div>
			</div>
			<div data-field>
				<label for="pin-pass" class="<?= UI_LABEL ?>">Kata sandi akun <span class="text-red-600">*</span></label>
				<input id="pin-pass" name="password" type="password" required autocomplete="current-password" class="<?= UI_INPUT ?> sm:max-w-sm">
				<p class="<?= UI_HELP ?>">Untuk memastikan yang membuat PIN adalah Anda.</p>
			</div>
		</div>
		<div class="flex justify-end border-t border-line-200 px-5 py-4">
			<button type="submit" class="<?= UI_BTN_PRIMARY ?>"><?= icon('lock', 'h-4 w-4') ?> Simpan PIN</button>
		</div>
	</form>

	<aside class="<?= UI_CARD ?> space-y-3 p-5 text-sm text-ink-700">
		<h2 class="text-base font-semibold text-ink-900">Cara kerja</h2>
		<ol class="list-decimal space-y-2 pl-5">
			<li>Team Leader / BA mengirim link surat ke WhatsApp Anda.</li>
			<li>Buka link, periksa surat, lalu masukkan PIN ini dan pilih <b class="font-medium">Setujui</b> atau <b class="font-medium">Tolak</b>.</li>
			<li>Tanda tangan Anda dibubuhkan otomatis<?= $punya_ttd ? '' : ' — <a href="'.site_url('akun/tanda_tangan').'" class="font-medium text-accent-strong underline">buat tanda tangan dulu</a>' ?>.</li>
		</ol>
		<p class="text-xs text-ink-600">Link berlaku 48 jam dan hanya sekali pakai. PIN salah 5 kali membuat link hangus. Lupa PIN? Minta Admin meresetnya, lalu buat PIN baru di sini.</p>
	</aside>
</div>
