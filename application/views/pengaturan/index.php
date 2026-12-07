<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Variabel: $nilai (Setting_model::all), $perubahan (Setting_model::changes — waktu & pengubah per kunci)
 */
$fields = array(
	Setting_model::DISTRIBUTOR_EMAIL => array('label' => 'Email distributor bawaan', 'placeholder' => 'order@distributor.com',
		'help' => 'Menerima surat Produk Jual yang sudah disetujui Manager Retail — dikirim otomatis. Kota yang punya email distributor sendiri (Data Master → Kota) memakai email kotanya.'),
	Setting_model::WAREHOUSE_EMAIL   => array('label' => 'Email pabrik / gudang', 'placeholder' => 'gudang@primaderma.com',
		'help' => 'Menerima surat Tester & Sample yang sudah disetujui Manager Retail.'),
);
?>

<?= page_header('Pengaturan', 'Email tujuan surat permohonan, pengiriman email, sinkron data pabrik & tugas harian.') ?>

<!-- Dua kolom di layar lebar (audit UI 7 Des 2026): kiri = email, kanan = proses otomatis; bertumpuk di bawah xl -->
<div class="grid grid-cols-1 items-start gap-6 xl:grid-cols-2" data-settings-grid>
<div class="space-y-6">
<form class="<?= UI_CARD ?>" action="<?= site_url('pengaturan/simpan') ?>" data-ajax-form novalidate data-settings-form>
	<div class="border-b border-line-200 px-5 py-4">
		<h2 class="flex items-center gap-2 text-base font-semibold text-ink-900"><?= icon('document', 'h-5 w-5 text-ink-500') ?> Email tujuan surat</h2>
		<p class="mt-0.5 text-xs text-ink-600">Ke mana surat permohonan dikirim setelah disetujui Manager Retail.</p>
	</div>
	<div class="space-y-5 p-5">
		<?php foreach ($fields as $key => $f): $id = 'set-'.str_replace('_', '-', $key); $c = isset($perubahan[$key]) ? $perubahan[$key] : NULL; ?>
			<div data-field>
				<label for="<?= $id ?>" class="<?= UI_LABEL ?>"><?= $f['label'] ?></label>
				<input id="<?= $id ?>" name="<?= $key ?>" type="text" inputmode="email" autocomplete="off" maxlength="500" class="<?= UI_INPUT ?>"
					value="<?= html_escape($nilai[$key]) ?>" placeholder="<?= $f['placeholder'] ?>" aria-describedby="<?= $id ?>-help">
				<p id="<?= $id ?>-help" class="mt-1 text-xs text-ink-600"><?= $f['help'] ?> Lebih dari satu: pisahkan dengan koma.</p>
				<?php if ($c && $c['diperbarui_pada']): ?>
					<p class="mt-1 text-xs text-ink-500">Diubah <?= html_escape($c['nama_lengkap'] ?: 'Admin') ?> · <?= tanggal_indo(substr($c['diperbarui_pada'], 0, 10), 'short') ?> <?= substr($c['diperbarui_pada'], 11, 5) ?></p>
				<?php endif; ?>
				<?php if ($nilai[$key] === ''): ?>
					<p class="mt-2 flex items-start gap-1.5 rounded-md bg-brand-peach-50 px-3 py-2 text-xs text-brand-peach-800" data-empty-warning><?= icon('warning', 'mt-px h-4 w-4 shrink-0') ?> Belum diisi — surat yang selesai tidak terkirim ke mana pun sampai alamat ini diisi.</p>
				<?php endif; ?>
			</div>
		<?php endforeach; ?>
	</div>
	<div class="flex justify-end border-t border-line-200 px-5 py-4">
		<button type="submit" class="<?= UI_BTN_PRIMARY ?>"><?= icon('check', 'h-4 w-4') ?> Simpan</button>
	</div>
</form>

<!-- Pengiriman email (SMTP): status dari config/email.php (+ email.local.php) & email uji -->
<section class="<?= UI_CARD ?>" aria-labelledby="smtp-title" data-smtp>
	<div class="flex flex-wrap items-center justify-between gap-2 border-b border-line-200 px-5 py-4">
		<h2 id="smtp-title" class="flex items-center gap-2 text-base font-semibold text-ink-900"><?= icon('send', 'h-5 w-5 text-ink-500') ?> Pengiriman email (SMTP)</h2>
		<?= $smtp['aktif'] ? '<span class="rounded-full bg-brand-mint-100 px-2 py-0.5 text-xs font-medium text-brand-mint-800" data-smtp-status="aktif">Aktif</span>'
			: '<span class="rounded-full bg-brand-peach-100 px-2 py-0.5 text-xs font-medium text-brand-peach-800" data-smtp-status="belum">Belum diatur</span>' ?>
	</div>
	<div class="space-y-4 p-5">
		<?php if ($smtp['aktif']): ?>
			<dl class="grid grid-cols-1 gap-x-6 gap-y-2 text-sm sm:grid-cols-2">
				<div><dt class="text-xs text-ink-600">Server</dt><dd class="font-mono text-ink-900"><?= html_escape($smtp['host'].':'.$smtp['port']) ?><?= $smtp['crypto'] ? ' · '.html_escape(strtoupper($smtp['crypto'])) : '' ?></dd></div>
				<div><dt class="text-xs text-ink-600">Akun</dt><dd class="text-ink-900"><?= html_escape($smtp['user'] ?: '—') ?><?= $smtp['user'] && ! $smtp['sandi'] ? ' <span class="text-xs text-brand-peach-800">(kata sandi kosong)</span>' : '' ?></dd></div>
				<div class="sm:col-span-2"><dt class="text-xs text-ink-600">Pengirim</dt><dd class="text-ink-900"><?= html_escape($smtp['nama']) ?> &lt;<?= html_escape($smtp['pengirim']) ?>&gt;</dd></div>
			</dl>
		<?php else: ?>
			<p class="flex items-start gap-2 rounded-md bg-brand-peach-50 px-3 py-2 text-sm text-brand-peach-800"><?= icon('warning', 'mt-0.5 h-4 w-4 shrink-0') ?>
				<span>Email surat <b class="font-medium">belum benar-benar terkirim</b> — disimpan sebagai file di server (outbox). Unggah <code class="font-mono text-xs">application/config/email.local.php</code> berisi akun email cPanel (contoh: <code class="font-mono text-xs">email.local.example.php</code>).</span></p>
		<?php endif; ?>
		<form class="flex flex-col gap-2 sm:flex-row sm:items-end" action="<?= site_url('pengaturan/tes_email') ?>" data-ajax-form data-reset="false" novalidate data-smtp-test>
			<div class="min-w-0 flex-1" data-field>
				<label for="email-uji" class="<?= UI_LABEL ?>">Kirim email uji ke</label>
				<input id="email-uji" name="email_uji" type="email" inputmode="email" maxlength="150" value="<?= html_escape($user['email']) ?>" class="<?= UI_INPUT ?>">
			</div>
			<button type="submit" class="<?= UI_BTN ?> shrink-0"><?= icon('send', 'h-4 w-4') ?> Kirim email uji</button>
		</form>
	</div>
</section>
</div>

<div class="space-y-6">
<!-- Sinkron data pabrik (Cron::ufi per jam + tombol): status terakhir tiap jenis -->
<section class="<?= UI_CARD ?>" aria-labelledby="pabrik-title" data-factory-sync>
	<div class="flex flex-wrap items-center justify-between gap-2 border-b border-line-200 px-5 py-4">
		<h2 id="pabrik-title" class="flex items-center gap-2 text-base font-semibold text-ink-900"><?= icon('refresh', 'h-5 w-5 text-ink-500') ?> Sinkron data pabrik</h2>
		<form action="<?= site_url('pengaturan/sinkron_pabrik') ?>" data-ajax-form data-reset="false" novalidate data-factory-sync-form>
			<button type="submit" class="<?= UI_BTN ?>"><?= icon('refresh', 'h-4 w-4') ?> Sinkron sekarang</button>
		</form>
	</div>
	<ul class="divide-y divide-line-200 text-sm" role="list">
		<?php foreach (Ufi_sync_model::JENIS as $jenis => $label): $run = isset($pabrik[$jenis]) ? $pabrik[$jenis] : NULL; $aktif = in_array($jenis, Ufi_sync_model::ACTIVE, TRUE); ?>
			<li class="px-5 py-3" data-factory-run="<?= $jenis ?>">
				<div class="flex flex-wrap items-center justify-between gap-2">
					<span class="font-medium text-ink-900"><?= $label ?></span>
					<?php if ( ! $aktif): ?><span class="rounded-full bg-line-100 px-2 py-0.5 text-xs font-medium text-ink-600" data-factory-status="menyusul">Menyusul</span>
					<?php elseif ( ! $run): ?><span class="rounded-full bg-brand-peach-100 px-2 py-0.5 text-xs font-medium text-brand-peach-800" data-factory-status="belum">Belum pernah</span>
					<?php elseif ($run['status'] === 'gagal'): ?><span class="rounded-full bg-red-50 px-2 py-0.5 text-xs font-medium text-red-700" data-factory-status="gagal">Gagal</span>
					<?php else: ?><span class="rounded-full bg-brand-mint-100 px-2 py-0.5 text-xs font-medium text-brand-mint-800" data-factory-status="berhasil">Berhasil</span><?php endif; ?>
				</div>
				<?php if ($run): ?>
					<p class="mt-1 text-xs text-ink-600"><?= tanggal_indo($run['selesai']).' '.date('H.i', strtotime($run['selesai'])).' ('.waktu_lalu($run['selesai']).')' ?></p>
					<p class="mt-1 text-ink-700" data-factory-summary><?= html_escape($run['ringkasan']) ?></p>
				<?php endif; ?>
			</li>
		<?php endforeach; ?>
	</ul>
	<p class="border-t border-line-200 px-5 py-3 text-xs text-ink-600">Toko & akun karyawan mengikuti sistem pabrik (nama, kota toko, alamat, peran, status aktif); retailer toko serta kota tugas BA/TL tetap diatur di Prima Field. Akun baru dibuat dengan kata sandi acak — bagikan lewat Pengguna → Reset sandi. Berjalan otomatis setiap jam lewat Cron cPanel — lihat panduan operasional.</p>
</section>

<!-- Tugas harian (Cron::harian): tutup kunjungan TL yang lupa check-out & cek stok -->
<section class="<?= UI_CARD ?>" aria-labelledby="harian-title" data-daily-run>
	<div class="flex flex-wrap items-center justify-between gap-2 border-b border-line-200 px-5 py-4">
		<h2 id="harian-title" class="flex items-center gap-2 text-base font-semibold text-ink-900"><?= icon('clock', 'h-5 w-5 text-ink-500') ?> Tugas harian (Cron)</h2>
		<?= $harian['telat'] ? '<span class="rounded-full bg-red-50 px-2 py-0.5 text-xs font-medium text-red-700" data-daily-status="telat">'.($harian['terakhir'] ? 'Terlambat' : 'Belum berjalan').'</span>'
			: '<span class="rounded-full bg-brand-mint-100 px-2 py-0.5 text-xs font-medium text-brand-mint-800" data-daily-status="aktif">Berjalan</span>' ?>
	</div>
	<div class="space-y-2 p-5 text-sm text-ink-700">
		<p>Terakhir berjalan: <b class="font-medium text-ink-900" data-daily-last><?= $harian['terakhir'] ? tanggal_indo($harian['terakhir']).' '.date('H.i', strtotime($harian['terakhir'])).' ('.waktu_lalu($harian['terakhir']).')' : 'belum pernah' ?></b></p>
		<p class="text-ink-600">Menutup kunjungan Team Leader yang lupa check-out (jam tutup 23.59) dan mencatat stok menipis. Dipasang sebagai Cron cPanel setiap hari pukul 00.05 — lihat panduan operasional.</p>
	</div>
</section>
</div>
</div>
