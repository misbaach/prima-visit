<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Isi halaman Masuk (di dalam auth/_kerangka). Variabel: $email; gagal: $error + $sisa (sisa percobaan, NULL bila bukan salah sandi);
 * dikunci sementara: $kunci (detik tersisa) + $sebab ('email' | 'ip'); $demo + $roles (masuk cepat, hanya development).
 */
$kunci = isset($kunci) ? (int) $kunci : 0;
$error = isset($error) && ! $kunci ? $error : NULL;
$sisa  = isset($sisa) ? $sisa : NULL;
$salah = $error && $sisa !== NULL;
$waktu = sprintf('%d:%02d', intdiv($kunci, 60), $kunci % 60);
?>
<h1 class="text-2xl font-bold tracking-tight text-ink-900 lg:text-3xl">Masuk ke Prima Field</h1>

<?php if ($kunci): ?>
	<div class="mt-6 flex gap-3 rounded-lg bg-ink-900 p-4 text-sm leading-relaxed text-white" role="alert" data-login-kunci data-detik="<?= $kunci ?>">
		<span class="grid h-8 w-8 shrink-0 place-items-center rounded-full bg-white/15"><?= icon('lock', 'h-4 w-4') ?></span>
		<p data-kunci-teks>
			<?php if ($sebab === 'ip'): ?>
				<strong>Masuk dikunci sementara</strong> karena terlalu banyak percobaan dari jaringan ini.
			<?php else: ?>
				<strong>Akun dikunci sementara</strong> karena <?= Login_model::MAX_PER_EMAIL ?> kali salah.
			<?php endif; ?>
			Coba lagi dalam <strong class="tabular-nums"><span aria-hidden="true" data-hitung><?= $waktu ?></span><span class="sr-only"><?= max(1, (int) ceil($kunci / 60)) ?> menit</span></strong>,
			atau minta Admin mereset kata sandi.
		</p>
	</div>
<?php elseif ($error): ?>
	<div id="login-error" class="mt-6 flex gap-3 rounded-lg border border-brand-pink-300 bg-brand-pink-50 p-4 text-sm leading-relaxed text-ink-900" role="alert" data-login-error>
		<span class="grid h-6 w-6 shrink-0 place-items-center rounded-full bg-accent text-sm font-bold text-white" aria-hidden="true">!</span>
		<p>
			<strong><?= html_escape($error) ?></strong>
			<?php if ($salah): ?>
				<span data-sisa><?= (int) $sisa ?> percobaan lagi</span> sebelum akun dikunci <?= Login_model::WINDOW_MIN ?> menit.
				Kalau lupa, minta Admin mereset kata sandi Anda.
			<?php endif; ?>
		</p>
	</div>
<?php endif; ?>

<?= form_open('login', array('class' => 'mt-6 space-y-5', 'data-login-form' => '')) ?>
	<div>
		<label for="email" class="<?= UI_LABEL ?>">Email atau username</label>
		<input id="email" name="email" type="text" required autocomplete="username" autocapitalize="none" spellcheck="false" value="<?= html_escape($email) ?>"
			class="<?= UI_INPUT ?>" placeholder="nama@unitedfarmatic.com">
	</div>
	<div>
		<label for="password" class="<?= UI_LABEL ?>">Kata sandi</label>
		<div class="mt-1.5 flex">
			<input id="password" name="password" type="password" required autocomplete="current-password" placeholder="Kata sandi"
				class="<?= UI_INPUT ?> !mt-0 min-w-0 flex-1 rounded-r-none"<?= $salah ? ' aria-invalid="true" aria-describedby="login-error" autofocus' : '' ?>>
			<?php $this->load->view('auth/_lihat_sandi', array('target' => 'password')); ?>
		</div>
	</div>
	<label class="flex min-h-11 cursor-pointer items-center gap-3">
		<input type="checkbox" name="remember" value="1" class="h-5 w-5 shrink-0 rounded border-line-500 text-accent focus:ring-accent">
		<span class="text-sm font-medium text-ink-900">Ingat saya selama 30 hari</span>
	</label>
	<?php if ($kunci): ?>
		<button type="submit" class="<?= UI_BTN_PRIMARY ?> w-full !min-h-12 text-base disabled:!border-line-200 disabled:!bg-line-200 disabled:!text-ink-600 disabled:!opacity-100"
			disabled data-login-submit><span>Terkunci · coba lagi <span class="tabular-nums" data-hitung><?= $waktu ?></span></span></button>
	<?php else: ?>
		<button type="submit" class="<?= UI_BTN_PRIMARY ?> w-full !min-h-12 text-base" data-login-submit>Masuk</button>
	<?php endif; ?>
	<?php if (is_https()): ?><p class="flex items-center justify-center gap-1.5 text-xs text-ink-600"><?= icon('lock', 'h-3.5 w-3.5') ?> Koneksi aman terenkripsi (HTTPS)</p><?php endif; ?>
<?= form_close() ?>

<?php if ($demo): ?>
	<!-- Masuk cepat (hanya ENVIRONMENT development) -->
	<div class="mt-10">
		<div class="flex items-center gap-3 text-xs font-medium text-ink-600">
			<span class="h-px flex-1 bg-line-300"></span>Masuk cepat (development)<span class="h-px flex-1 bg-line-300"></span>
		</div>
		<div class="mt-4 divide-y divide-line-200 rounded-lg border border-line-300 bg-white">
			<?php foreach ($demo as $key => $u): ?>
				<a href="<?= site_url('auth/as_role/'.$key) ?>" class="flex items-center gap-3 px-3 py-2.5 transition-colors first:rounded-t-lg last:rounded-b-lg hover:bg-paper">
					<?= avatar($u['nama_lengkap'], 'h-9 w-9 text-sm') ?>
					<span class="min-w-0 flex-1 leading-tight">
						<span class="block text-sm font-semibold text-ink-900"><?= html_escape($roles[$key]['nama_role']) ?></span>
						<span class="block truncate text-xs text-ink-600"><?= html_escape($u['nama_lengkap']) ?> · <?= html_escape($u['email']) ?></span>
					</span>
					<?= icon('chevron-right', 'h-4 w-4 text-ink-500') ?>
				</a>
			<?php endforeach; ?>
		</div>
		<p class="mt-3 text-center text-xs text-ink-600">Hanya tersedia di mode development — otomatis hilang di production.</p>
	</div>
<?php endif; ?>
