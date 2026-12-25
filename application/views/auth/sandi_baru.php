<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Buat kata sandi baru — wajib saat masuk pertama / setelah reset Admin (di dalam auth/_kerangka, tanpa sidebar).
 * Variabel: $user, $perlu_lama (TRUE bila sesi ini tidak baru saja masuk dengan kata sandi sementara, mis. lewat "Ingat saya").
 * Syarat "berbeda dari sementara" hanya tampil bila ada isian sandi lama (bisa dicek langsung); tanpa itu server yang menolak.
 */
$rules = array(
	'len'   => 'Minimal 8 karakter',
	'mix'   => 'Ada huruf besar, huruf kecil &amp; angka',
	'diff'  => 'Berbeda dari kata sandi sementara',
	'match' => 'Kedua isian sama',
);
if ( ! $perlu_lama) unset($rules['diff']);
?>
<div data-wajib-ganti>
	<p class="inline-flex max-w-full items-center gap-1.5 rounded-full bg-brand-mint-100 px-3 py-1 text-xs font-semibold text-brand-mint-800">
		<?= icon('check', 'h-3.5 w-3.5 shrink-0') ?><span class="truncate">Berhasil masuk sebagai <?= html_escape($user['nama_lengkap']) ?></span>
	</p>
	<h1 class="mt-4 text-2xl font-bold tracking-tight text-ink-900 lg:text-3xl">Buat kata sandi baru</h1>
	<p class="mt-1.5 text-sm text-ink-600 lg:text-base">Kata sandi dari Admin hanya sementara. Ganti dulu sebelum lanjut.</p>

	<div class="mt-6 hidden gap-3 rounded-lg border border-brand-pink-300 bg-brand-pink-50 p-4 text-sm font-semibold text-ink-900" role="alert" data-sandi-error>
		<span class="grid h-6 w-6 shrink-0 place-items-center rounded-full bg-accent text-sm font-bold text-white" aria-hidden="true">!</span>
		<p data-sandi-error-text></p>
	</div>

	<?= form_open('akun/simpan_password', array('class' => 'mt-6 space-y-5', 'novalidate' => '', 'data-sandi-form' => '', 'data-next' => site_url('dashboard'))) ?>
		<?php if ($perlu_lama): ?>
			<div>
				<label for="pw-old" class="<?= UI_LABEL ?>">Kata sandi sementara</label>
				<input id="pw-old" name="old" type="password" required autocomplete="current-password" class="<?= UI_INPUT ?>" aria-describedby="err-old">
				<p id="err-old" class="mt-1 hidden text-xs font-medium text-red-700" data-error="old"></p>
			</div>
		<?php endif; ?>
		<div>
			<label for="pw-new" class="<?= UI_LABEL ?>">Kata sandi baru</label>
			<div class="mt-1.5 flex">
				<input id="pw-new" name="new" type="password" required autocomplete="new-password" aria-describedby="sandi-syarat err-new"
					class="<?= UI_INPUT ?> !mt-0 min-w-0 flex-1 rounded-r-none">
				<?php $this->load->view('auth/_lihat_sandi', array('target' => 'pw-new')); ?>
			</div>
			<p id="err-new" class="mt-1 hidden text-xs font-medium text-red-700" data-error="new"></p>
		</div>
		<div>
			<label for="pw-confirm" class="<?= UI_LABEL ?>">Ulangi kata sandi baru</label>
			<input id="pw-confirm" name="confirm" type="password" required autocomplete="new-password" class="<?= UI_INPUT ?>" aria-describedby="err-confirm">
			<p id="err-confirm" class="mt-1 hidden text-xs font-medium text-red-700" data-error="confirm"></p>
		</div>
		<ul id="sandi-syarat" class="space-y-2.5 rounded-lg bg-paper p-4 text-sm" aria-label="Syarat kata sandi">
			<?php foreach ($rules as $key => $label): ?>
				<li class="group flex items-center gap-2.5 text-ink-600 data-[ok]:text-ink-900" data-rule="<?= $key ?>">
					<span class="grid h-5 w-5 shrink-0 place-items-center rounded-full border-2 border-line-300 bg-white text-transparent transition-colors group-data-[ok]:border-brand-mint-600 group-data-[ok]:bg-brand-mint-600 group-data-[ok]:text-white"><?= icon('check', 'h-3 w-3') ?></span>
					<span class="leading-snug"><?= $label ?></span>
					<span class="sr-only" data-rule-status>: belum</span>
				</li>
			<?php endforeach; ?>
		</ul>
		<button type="submit" class="<?= UI_BTN_PRIMARY ?> w-full !min-h-12 text-base" data-submit>Simpan &amp; masuk</button>
	<?= form_close() ?>
	<p class="mt-3 text-center text-sm text-ink-600">Bukan akun Anda? <a href="<?= site_url('logout') ?>" class="inline-flex min-h-11 items-center font-semibold text-accent-strong underline-offset-2 hover:underline" data-sandi-keluar>Keluar</a></p>
</div>
<?= page_script('sandi-baru') ?>
