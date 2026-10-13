<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Dashboard Manager Retail — sementara tugasnya hanya memvalidasi surat permohonan produk.
 * Variabel: $user, $antrean (surat menunggu validasi MR), $counts (status + aksi), $recent (surat selesai terbaru)
 */
$first = explode(' ', $user['nama_lengkap'])[0];
?>

<div>
	<p class="text-sm text-ink-600"><?= tanggal_indo(date('Y-m-d')) ?></p>
	<h1 class="mt-1 text-2xl text-ink-900 sm:text-3xl">Halo, <?= html_escape($first) ?></h1>
	<p class="mt-1 text-sm text-ink-600">Validasi surat permohonan produk setelah disetujui Team Leader — atau langsung, bila kota toko belum punya Team Leader<?= $wilayah && $wilayah['nama'] ? ' (wilayah '.html_escape($wilayah['nama']).')' : '' ?>.</p>
</div>

<section class="mt-6 grid grid-cols-1 divide-y divide-line-200 rounded-lg border border-line-200 bg-white sm:grid-cols-3 sm:divide-x sm:divide-y-0" aria-label="Ringkasan">
	<a href="<?= site_url('permohonan?status=aksi') ?>" class="group block p-5 hover:bg-paper">
		<p class="flex items-center justify-between text-sm font-medium text-ink-600">Menunggu validasi Anda <?= icon('chevron-right', 'h-4 w-4 text-ink-500 group-hover:text-ink-900') ?></p>
		<p class="mt-2 text-3xl font-semibold text-ink-900 tabular" data-mr-pending><?= $counts['aksi'] ?></p>
	</a>
	<div class="p-5">
		<p class="text-sm font-medium text-ink-600">Masih diproses</p>
		<p class="mt-2 text-3xl font-semibold text-ink-900 tabular"><?= $counts['Menunggu'] ?></p>
		<p class="mt-1 text-sm text-ink-600">di semua tahap</p>
	</div>
	<div class="p-5">
		<p class="text-sm font-medium text-ink-600">Disetujui / ditolak</p>
		<p class="mt-2 text-3xl font-semibold text-ink-900 tabular"><?= $counts['Disetujui'] ?> <span class="text-lg font-normal text-ink-600">/ <?= $counts['Ditolak'] ?></span></p>
	</div>
</section>

<?php if ( ! $user['ttd_file']): ?>
	<div class="mt-6 flex flex-wrap items-center gap-2 rounded-lg bg-brand-peach-50 px-4 py-3 text-sm text-brand-peach-800">
		<?= icon('warning', 'h-4 w-4 shrink-0') ?> Unggah tanda tangan Anda dulu agar bisa menyetujui surat.
		<a href="<?= site_url('akun/tanda_tangan') ?>" class="font-medium underline">Unggah tanda tangan</a>
	</div>
<?php endif; ?>

<div class="mt-6 grid grid-cols-1 gap-6 lg:grid-cols-3">
	<?php $this->load->view('dashboard/_antrean_surat', array('antrean' => $antrean, 'class' => 'lg:col-span-2')); ?>

	<section class="<?= UI_CARD ?>">
		<div class="border-b border-line-200 px-5 py-4">
			<h2 class="text-base font-semibold text-ink-900">Baru Selesai</h2>
		</div>
		<?php if ( ! $recent): ?>
			<p class="px-5 py-6 text-center text-sm text-ink-600">Belum ada surat yang selesai.</p>
		<?php else: ?>
			<ul class="divide-y divide-line-100">
				<?php foreach ($recent as $r): ?>
					<li><a href="<?= site_url('permohonan/lihat/'.$r['id']) ?>" class="block px-5 py-3 text-sm hover:bg-paper">
						<span class="block font-medium text-ink-900"><?= html_escape($r['nomor']) ?></span>
						<span class="block truncate text-xs text-ink-600"><?= html_escape($r['nama_toko']) ?> · <?= tanggal_indo(substr($r['diputuskan_pada'], 0, 10), 'short') ?></span>
					</a></li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>
	</section>
</div>
