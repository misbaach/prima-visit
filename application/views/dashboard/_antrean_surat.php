<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Kartu antrean surat permohonan yang menunggu validasi pengguna (dashboard Manager Retail).
 * Variabel: $antrean (Stock_request_model::search status aksi), $class (kelas tambahan kartu, opsional)
 */
?>
<section class="<?= UI_CARD ?> <?= isset($class) ? $class : '' ?>">
	<div class="flex items-center justify-between border-b border-line-200 px-5 py-4">
		<h2 class="text-base font-semibold text-ink-900">Menunggu Validasi Anda</h2>
		<a href="<?= site_url('permohonan?status=aksi') ?>" class="inline-flex items-center gap-1 text-sm font-medium text-accent-strong hover:text-brand-pink-800">Semua <?= icon('chevron-right', 'h-4 w-4') ?></a>
	</div>
	<?php if ( ! $antrean): ?>
		<?= empty_state('Tidak ada antrean', 'Semua surat di tahap Manager Retail sudah divalidasi.', 'check-circle') ?>
	<?php else: ?>
		<ul class="divide-y divide-line-100" data-mr-queue>
			<?php foreach ($antrean as $r): ?>
				<li>
					<a href="<?= site_url('permohonan/lihat/'.$r['id']) ?>" class="flex items-center justify-between gap-3 px-5 py-3 hover:bg-paper">
						<span class="min-w-0">
							<span class="block font-medium text-ink-900"><?= html_escape($r['nomor']) ?> <span class="text-xs font-normal text-ink-600">· <?= $r['jalur'] === 'jual' ? 'Produk jual' : 'Tester & sample' ?></span></span>
							<span class="block truncate text-xs text-ink-600"><?= html_escape($r['ba_nama']) ?> · <?= html_escape($r['nama_toko']) ?>, <?= html_escape($r['nama_kota']) ?> · <?= (int) $r['n_item'] ?> produk</span>
						</span>
						<span class="shrink-0 text-sm font-medium text-accent-strong">Tinjau</span>
					</a>
				</li>
			<?php endforeach; ?>
		</ul>
	<?php endif; ?>
</section>
