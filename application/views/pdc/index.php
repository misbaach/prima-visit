<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Beranda Primaderma Center (migrasi 068, docs/RANCANGAN-PDC.md). Variabel: $store (Pdc_model::store | NULL), $team (Pdc_model::team),
 * $can_manage (Admin, pdc.toko) + $cities, $retailers untuk form toko. Akun berperan PDC melihat halaman ini sebagai Dashboard.
 * $jubelio (Jubelio_sync_model::status, migrasi 069) + $can_sync (izin pdc.sync: tombol Sinkron sekarang).
 * Tata letak (revisi UI 17 Des 2026): kartu sinkron Jubelio di atas, lalu Informasi toko | Tim berdampingan.
 */
$val = function ($key) use ($store) { return $store ? html_escape((string) $store[$key]) : ''; };
$sel = function ($key, $id) use ($store) { return $store && (int) $store[$key] === (int) $id ? ' selected' : ''; };
$jb  = $jubelio; $last = $jb['runs'] ? $jb['runs'][0] : NULL;
$day_year = function ($d) { return tanggal_indo($d, 'short').' '.date('Y', strtotime($d)); };
/* Riwayat ditarik mundur dari hari ini sampai tanggal mulai — selama belum sampai, tampilkan sasarannya agar tidak terbaca "data berhenti di …" */
$history = $jb['riwayat'] === NULL ? 'Belum mulai' : ($jb['riwayat'] <= $jb['mulai'].' 00:00:00' ? $day_year($jb['mulai'])
	: $day_year(substr($jb['riwayat'], 0, 10)).'<span class="mt-0.5 block text-xs font-normal text-ink-600">sedang ditarik sampai '
	.$day_year($jb['mulai']).'</span>');
/* Kesehatan sinkron (Jubelio_sync_model::health): merah bila sukses terakhir > 3 jam lalu atau 3 kali gagal berturut-turut */
$h = $jb['sehat']; $sick = $h['pantau'] && ! $h['ok'];
$stats = array(
	array('Order POS tersimpan', angka($jb['order']), 'data-pdc-jubelio-orders'),
	array('Customer dari Jubelio', angka($jb['customer']), 'data-pdc-jubelio-customers'),
	array('Transaksi terakhir', $jb['terakhir'] ? tanggal_indo($jb['terakhir'], 'short').', '.date('H.i', strtotime($jb['terakhir'])) : '—', ''),
	array('Data tersedia sejak', $history, 'data-pdc-jubelio-history'),
);
$card_head = 'flex flex-wrap items-center justify-between gap-x-4 gap-y-2 border-b border-line-200 px-5 py-4';
$card_title = 'flex items-center gap-2 text-base font-semibold text-ink-900';
$summary = 'flex min-h-11 cursor-pointer list-none items-center gap-2 px-5 text-sm font-medium mouse:lg:min-h-10 [&::-webkit-details-marker]:hidden';
$chevron = icon('chevron-right', 'h-4 w-4 shrink-0 transition-transform group-open:rotate-90');
?>

<?= page_header('Primaderma Center', 'Kelola toko, tim, dan sinkronisasi penjualan dari Jubelio.') ?>

<div class="space-y-6">
<section class="<?= UI_CARD ?><?= $sick ? ' border-red-300' : '' ?>" aria-labelledby="pdc-jubelio-title" data-pdc-jubelio
	data-pdc-jubelio-health="<?= ! $h['pantau'] ? 'belum' : ($sick ? 'bermasalah' : 'sehat') ?>">
	<div class="<?= $card_head ?>">
		<h2 id="pdc-jubelio-title" class="<?= $card_title ?>"><?= icon('refresh', 'h-5 w-5 text-ink-500') ?> Penjualan POS dari Jubelio</h2>
		<?php if ($can_sync): ?>
			<form action="<?= site_url('pdc/sinkron') ?>" data-ajax-form data-reset="false" novalidate data-pdc-sync-form>
				<button type="submit" class="<?= UI_BTN_PRIMARY ?>"><?= icon('refresh', 'h-4 w-4') ?> Sinkron sekarang</button>
			</form>
		<?php endif; ?>
	</div>

	<div class="space-y-4 p-5">
		<?php if ($sick): ?>
			<div class="flex gap-2 rounded-md border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert" data-pdc-jubelio-alert>
				<?= icon('warning', 'mt-0.5 h-4 w-4 shrink-0') ?>
				<p><b class="font-semibold">Sinkron Jubelio bermasalah:</b>
					<?= $h['gagal'] >= Jubelio_sync_model::FAIL_STREAK ? 'gagal '.$h['gagal'].' kali berturut-turut'
						: ($h['sejak'] ? 'terakhir berhasil '.waktu_lalu($h['sejak']) : 'belum pernah berhasil') ?>
					— order POS baru belum masuk. Baca pesan di bawah; bila sinkron tidak berjalan sama sekali, cek Cron per jam di
					server<?= $can_sync ? ', lalu coba <b class="font-semibold">Sinkron sekarang</b>' : ' atau hubungi Admin' ?>.</p>
			</div>
		<?php endif; ?>
		<?php if ( ! $jb['akun']): ?>
			<p class="rounded-md border border-brand-peach-300 bg-brand-peach-100 px-4 py-3 text-sm text-brand-peach-800" data-pdc-jubelio-noaccount>
				Akun Jubelio belum diisi di server (<code>application/config/jubelio.local.php</code>) — sinkron belum bisa berjalan.</p>
		<?php endif; ?>

		<div data-pdc-jubelio-last>
			<?php if ($last): $failed = $last['status'] === 'gagal'; ?>
				<div class="flex gap-2 rounded-md border px-4 py-3 text-sm <?= $failed ? 'border-red-200 bg-red-50 text-red-800' : 'border-brand-mint-200 bg-brand-mint-50 text-brand-mint-900' ?>"
					data-pdc-jubelio-status="<?= $last['status'] ?>">
					<?= icon($failed ? 'x-circle' : 'check-circle', 'mt-0.5 h-4 w-4 shrink-0') ?>
					<p><b class="font-semibold">Sinkron <?= $failed ? 'gagal' : 'berhasil' ?></b>
						<?= waktu_lalu($last['selesai']).' ('.$day_year($last['selesai']).', '.date('H.i', strtotime($last['selesai'])).').' ?>
						<span data-pdc-jubelio-summary><?= html_escape(Jubelio_map::readable_summary($last['ringkasan'])) ?></span></p>
				</div>
			<?php else: ?>
				<p class="rounded-md border border-line-200 bg-paper px-4 py-3 text-sm text-ink-600">Belum pernah sinkron.</p>
			<?php endif; ?>
		</div>

		<dl class="grid grid-cols-2 gap-3 lg:grid-cols-4">
			<?php foreach ($stats as $s): ?>
				<div class="rounded-md border border-line-200 px-4 py-3">
					<dt class="text-xs text-ink-600"><?= $s[0] ?></dt>
					<dd class="mt-1 text-lg font-semibold tabular text-ink-900"<?= $s[2] ? ' '.$s[2] : '' ?>><?= $s[1] ?></dd>
				</div>
			<?php endforeach; ?>
		</dl>
	</div>

	<details class="group border-t border-line-200" data-pdc-jubelio-help>
		<summary class="<?= $summary ?> text-ink-700 hover:text-ink-900"><?= $chevron ?> Cara kerja sinkronisasi</summary>
		<ul class="list-disc space-y-1 px-5 pb-4 pl-11 text-sm text-ink-700">
			<li>Hanya transaksi kasir <?= html_escape($jb['kanal']) ?>; order marketplace tidak ditarik.</li>
			<li>Customer baru dibuat dari nomor HP pembeli yang valid (kode SDA-PDC-…); customer yang sudah ada hanya dilengkapi kolom yang kosong.</li>
			<li>Berjalan otomatis setiap jam lewat Cron cPanel<?= $can_sync ? '; tombol Sinkron sekarang menjalankannya tanpa menunggu' : '' ?>.</li>
			<?php if ($last): ?><li>Catatan sinkron terakhir: <?= html_escape($last['ringkasan']) ?></li><?php endif; ?>
		</ul>
	</details>
</section>

<div class="grid grid-cols-1 items-start gap-6 xl:grid-cols-2">
<section class="<?= UI_CARD ?>" aria-labelledby="pdc-store-title" data-pdc-store>
	<div class="<?= $card_head ?>">
		<h2 id="pdc-store-title" class="<?= $card_title ?>"><?= icon('store', 'h-5 w-5 text-ink-500') ?> Informasi toko</h2>
		<?php if ($store): ?>
			<span class="inline-flex items-center gap-1 text-xs font-medium text-brand-mint-800"><?= icon('check-circle', 'h-4 w-4') ?> Selalu aktif</span>
		<?php endif; ?>
	</div>
	<?php if ($store): ?>
		<dl class="grid grid-cols-1 gap-x-6 gap-y-4 p-5 text-sm sm:grid-cols-2">
			<div><dt class="text-xs text-ink-600">Nama toko</dt><dd class="mt-0.5 font-semibold text-ink-900" data-pdc-store-name><?= $val('nama_toko') ?></dd></div>
			<div><dt class="text-xs text-ink-600">Kode singkat</dt><dd class="mt-0.5 font-semibold text-ink-900"><?= $val('kode') ?></dd></div>
			<div><dt class="text-xs text-ink-600">Kota</dt><dd class="mt-0.5 text-ink-900"><?= $val('nama_kota') ?></dd></div>
			<div><dt class="text-xs text-ink-600">Retailer</dt><dd class="mt-0.5 text-ink-900"><?= $val('nama_retailer') ?></dd></div>
			<div class="sm:col-span-2"><dt class="text-xs text-ink-600">Alamat</dt><dd class="mt-0.5 text-ink-900"><?= $val('alamat') !== '' ? $val('alamat') : '—' ?></dd></div>
		</dl>
	<?php else: ?>
		<div class="p-5" data-pdc-store-empty><?= empty_state('Belum ada toko Primaderma Center', $can_manage ? 'Isi data toko di bawah ini.' : 'Admin belum membuat toko Primaderma Center.', 'store') ?></div>
	<?php endif; ?>

	<?php if ($can_manage): ?>
		<details class="group border-t border-line-200"<?= $store ? '' : ' open' ?> data-pdc-store-edit>
			<summary class="<?= $summary ?> text-accent-strong hover:text-brand-pink-800"><?= $chevron ?> <?= $store ? 'Ubah data toko' : 'Isi data toko' ?></summary>
			<form class="border-t border-line-200" action="<?= site_url('pdc/simpan_toko') ?>" data-ajax-form data-reset="false" novalidate data-pdc-store-form>
				<div class="grid grid-cols-1 gap-4 p-5 sm:grid-cols-2">
					<div class="sm:col-span-2" data-field>
						<label for="pdc-nama" class="<?= UI_LABEL ?>">Nama toko <span class="text-red-600">*</span></label>
						<input id="pdc-nama" name="nama_toko" type="text" maxlength="150" required class="<?= UI_INPUT ?> uppercase" autocapitalize="characters" value="<?= $val('nama_toko') ?>">
					</div>
					<div data-field>
						<label for="pdc-kode" class="<?= UI_LABEL ?>">Kode singkat <span class="text-red-600">*</span></label>
						<input id="pdc-kode" name="kode" type="text" maxlength="20" required class="<?= UI_INPUT ?>" value="<?= $val('kode') ?>" placeholder="Mis. PDC">
					</div>
					<div data-field>
						<label for="pdc-kota" class="<?= UI_LABEL ?>">Kota <span class="text-red-600">*</span></label>
						<select id="pdc-kota" name="kota_id" required class="<?= UI_INPUT ?>">
							<option value="">Pilih…</option>
							<?php foreach ($cities as $c): ?><option value="<?= (int) $c['id'] ?>"<?= $sel('kota_id', $c['id']) ?>><?= html_escape($c['nama_kota']) ?></option><?php endforeach; ?>
						</select>
					</div>
					<div class="sm:col-span-2" data-field>
						<label for="pdc-retailer" class="<?= UI_LABEL ?>">Retailer <span class="text-red-600">*</span></label>
						<select id="pdc-retailer" name="retailer_id" required class="<?= UI_INPUT ?>">
							<option value="">Pilih…</option>
							<?php foreach ($retailers as $r): ?><option value="<?= (int) $r['id'] ?>"<?= $sel('retailer_id', $r['id']) ?>><?= html_escape($r['nama_retailer']) ?></option><?php endforeach; ?>
						</select>
					</div>
					<div class="sm:col-span-2" data-field>
						<label for="pdc-alamat" class="<?= UI_LABEL ?>">Alamat</label>
						<textarea id="pdc-alamat" name="alamat" rows="2" maxlength="500" class="<?= UI_INPUT ?>"><?= $val('alamat') ?></textarea>
					</div>
				</div>
				<div class="flex flex-wrap items-center justify-between gap-3 border-t border-line-200 px-5 py-4">
					<p class="text-xs text-ink-600">Toko ini tidak tampil di daftar toko lapangan dan selalu aktif.</p>
					<button type="submit" class="<?= UI_BTN_PRIMARY ?>"><?= icon('check', 'h-4 w-4') ?> <?= $store ? 'Simpan perubahan' : 'Buat toko' ?></button>
				</div>
			</form>
		</details>
	<?php endif; ?>
</section>

<section class="<?= UI_CARD ?>" aria-labelledby="pdc-team-title" data-pdc-team>
	<div class="<?= $card_head ?>">
		<h2 id="pdc-team-title" class="<?= $card_title ?>"><?= icon('users', 'h-5 w-5 text-ink-500') ?> Tim <span class="font-normal text-ink-600">(<?= count($team) ?> akun)</span></h2>
		<?php if ($can_manage): ?><a class="<?= UI_LINK ?>" href="<?= site_url('pengguna') ?>" data-pdc-team-manage>Kelola pengguna <?= icon('arrow-right', 'h-4 w-4') ?></a><?php endif; ?>
	</div>
	<?php if ( ! $team): ?>
		<div class="p-5"><?= empty_state('Belum ada akun PDC', 'Admin membuat akun di Pengguna & Role dengan peran BA PDC, Supervisor PDC, atau Admin PDC.', 'users') ?></div>
	<?php else: ?>
		<ul class="divide-y divide-line-200">
			<?php foreach ($team as $u): ?>
				<li class="flex flex-wrap items-center justify-between gap-x-4 gap-y-1 px-5 py-3" data-pdc-member="<?= html_escape($u['role']) ?>">
					<span class="min-w-0">
						<span class="block truncate text-sm font-semibold text-ink-900"><?= html_escape($u['nama_lengkap']) ?></span>
						<span class="block truncate text-xs text-ink-600"><?= html_escape($u['email']) ?></span>
					</span>
					<span class="flex items-center gap-2 text-xs font-medium text-ink-700"><?= html_escape($u['nama_role']) ?>
						<?php if ( ! (int) $u['status_aktif']): ?><?= status_badge('Nonaktif') ?><?php endif; ?></span>
				</li>
			<?php endforeach; ?>
		</ul>
	<?php endif; ?>
	<p class="flex gap-2 border-t border-line-200 px-5 py-3 text-xs text-ink-600"><?= icon('lock', 'h-4 w-4 shrink-0') ?>
		Data PDC dan data toko lapangan tidak saling terlihat antarperan.</p>
</section>
</div>
</div>
