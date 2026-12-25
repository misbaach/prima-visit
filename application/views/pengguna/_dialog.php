<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Dialog halaman Pengguna & Role (assets/js/pengguna.js): kata sandi sementara (#pass-modal, akun baru & reset), nonaktifkan akun
 * (#deact-modal, peringatan follow up WA terbuka milik BA), dan pilih akun ganda (#twin-N, satu per nama — POST pengguna/pilih_akun).
 * Variabel: $twins (nama => akun aktif bernama sama), $roles.
 */
$box  = 'w-full max-w-md rounded-lg border border-line-300 bg-white shadow-xl';
$wrap = 'fixed inset-0 z-[60] hidden items-end justify-center bg-ink-900/40 p-4 sm:items-center';
$foot = 'flex flex-col-reverse gap-2 border-t border-line-200 px-5 py-4 sm:flex-row sm:justify-end';
$li   = function ($ic, $text, $cls = 'text-ink-600') {
	return '<li class="flex gap-2">'.icon($ic, 'mt-0.5 h-4 w-4 shrink-0 '.$cls).'<span>'.$text.'</span></li>';
};
?>
<div id="pass-modal" class="<?= $wrap ?>" data-modal role="dialog" aria-modal="true" aria-labelledby="pass-title" data-pass-modal>
	<div class="<?= $box ?>">
		<div class="p-5">
			<h3 id="pass-title" class="flex items-center gap-2 text-lg font-semibold text-ink-900"><?= icon('check-circle', 'h-6 w-6 text-brand-mint-700') ?>
				Kata sandi baru siap</h3>
			<p class="mt-2 text-sm text-ink-700">Kata sandi sementara untuk <b class="font-semibold text-ink-900" data-pass-name></b>:</p>
			<div class="mt-3 flex items-center gap-2 rounded-lg bg-line-100 py-1.5 pl-4 pr-1.5">
				<code class="min-w-0 flex-1 select-all break-all font-mono text-lg font-semibold tracking-wider text-ink-900" data-pass-value></code>
				<button type="button" class="<?= UI_BTN ?> shrink-0" data-pass-copy><?= icon('document', 'h-4 w-4') ?><span data-pass-copy-label>Salin</span></button>
			</div>
			<ul class="mt-4 space-y-2 text-sm text-ink-700">
				<?= $li('eye', 'Hanya tampil sekali. Setelah ditutup tidak bisa dilihat lagi.') ?>
				<?= $li('lock', 'Kirim langsung ke <span data-pass-first></span> secara pribadi, jangan di grup.') ?>
				<?= $li('key', 'Wajib diganti saat pertama masuk.') ?>
			</ul>
		</div>
		<div class="<?= $foot ?>">
			<button type="button" class="<?= UI_BTN_PRIMARY ?>" data-modal-close>Sudah saya kirim, tutup</button>
		</div>
	</div>
</div>

<div id="deact-modal" class="<?= $wrap ?>" data-modal role="alertdialog" aria-modal="true" aria-labelledby="deact-title" data-deact-modal>
	<div class="<?= $box ?>">
		<div class="p-5">
			<h3 id="deact-title" class="text-lg font-semibold text-ink-900">Nonaktifkan <span data-deact-name></span>?</h3>
			<ul class="mt-3 space-y-2 text-sm text-ink-700">
				<?= $li('x-circle', 'Tidak bisa login lagi mulai sekarang.', 'text-red-700') ?>
				<?= $li('check-circle', 'Data dan riwayatnya tetap tersimpan.', 'text-brand-mint-700') ?>
				<?= $li('refresh', 'Bisa diaktifkan lagi kapan saja.') ?>
			</ul>
			<p class="mt-4 flex gap-2 rounded-lg border border-brand-peach-300 bg-brand-peach-25 px-3 py-2.5 text-sm text-brand-peach-900" data-deact-followup>
				<?= icon('warning', 'mt-0.5 h-4 w-4 shrink-0 text-brand-peach-800') ?>
				<span><b class="font-semibold tabular" data-deact-count></b> follow up WA yang terjadwal atas nama BA ini perlu dipindahkan ke BA lain di menu
					<a href="<?= site_url('follow-up/pantau') ?>" class="font-semibold underline underline-offset-2">Follow up</a>.</span></p>
		</div>
		<div class="<?= $foot ?>">
			<button type="button" class="<?= UI_BTN ?>" data-modal-close>Batal</button>
			<button type="button" class="<?= UI_BTN_DANGER ?>" data-deact-ok>Nonaktifkan</button>
		</div>
	</div>
</div>

<?php $n = 0; foreach ($twins as $name => $list): $n++; ?>
	<div id="twin-<?= $n ?>" class="<?= $wrap ?>" data-modal role="dialog" aria-modal="true" aria-labelledby="twin-<?= $n ?>-title" data-twin-modal>
		<form action="<?= site_url('pengguna/pilih_akun') ?>" method="post" data-ajax-form class="<?= $box ?>">
			<div class="p-5">
				<h3 id="twin-<?= $n ?>-title" class="text-lg font-semibold text-ink-900"><?= html_escape($name) ?> punya <?= count($list) ?> akun aktif</h3>
				<p class="mt-1 text-sm text-ink-700">Pilih akun yang tetap dipakai. Akun lainnya dinonaktifkan: tidak bisa login, tapi riwayatnya tetap tersimpan.</p>
				<fieldset class="mt-4 space-y-2">
					<legend class="sr-only">Akun yang dipakai</legend>
					<?php foreach ($list as $u): ?>
						<label class="flex cursor-pointer items-start gap-3 rounded-lg border border-line-300 px-4 py-3 transition-colors hover:border-line-500 has-[:checked]:border-accent has-[:checked]:bg-accent-soft/60 has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-accent">
							<input type="radio" name="id" value="<?= $u['id'] ?>" required class="mt-1 h-4 w-4 shrink-0 border-line-500 text-accent focus:ring-accent">
							<span class="min-w-0">
								<span class="block break-all font-semibold text-ink-900"><?= html_escape($u['email']) ?></span>
								<span class="block text-sm text-ink-600">Dibuat <?= tanggal_indo($u['dibuat_pada'], 'short').' '.date('Y', strtotime($u['dibuat_pada'])) ?>
									· <?= html_escape($roles[$u['role']]['nama_role']) ?></span>
							</span>
						</label>
					<?php endforeach; ?>
				</fieldset>
			</div>
			<div class="<?= $foot ?>">
				<button type="button" class="<?= UI_BTN ?>" data-modal-close>Nanti saja</button>
				<button type="submit" class="<?= UI_BTN_PRIMARY ?>" disabled data-twin-submit>Pilih satu akun dulu</button>
			</div>
		</form>
	</div>
<?php endforeach; ?>
