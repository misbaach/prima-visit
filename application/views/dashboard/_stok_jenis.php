<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Dashboard BA → Stok Toko: ringkasan stok Produk Jual atau Sample di toko aktif (informasi; menipis = stok ≤ batas minimum).
 * Variabel: $jenis ('Jual' | 'Sample'), $c (Stock_model::attention counts[jenis]), $g (groups[jenis]: items, total), $pill (kelas label), $store_id (toko aktif)
 */
$info = $jenis === 'Sample'
	? array('title' => 'Stok sample', 'empty' => 'Tidak ada sample yang menipis atau habis.',
		'note' => 'Sample bertambah dari penerimaan surat. Sample yang habis tidak bisa dibagikan di LogBook', 'ask' => 'Ajukan permohonan sample')
	: array('title' => 'Stok produk jual', 'empty' => 'Tidak ada produk jual yang menipis atau habis.',
		'note' => 'Stok diisi Admin. Produk yang habis tidak bisa dicatat sebagai pembelian di LogBook', 'ask' => 'Ajukan permohonan');
?>
<div class="px-5 py-4" data-stok-group="<?= $jenis ?>">
	<div class="flex items-center justify-between gap-3">
		<h3 class="flex items-center gap-2 text-sm font-semibold text-ink-900"><?= type_badge($jenis) ?> <?= $info['title'] ?></h3>
		<span class="text-xs text-ink-600">info</span>
	</div>
	<p class="mt-2 flex flex-wrap gap-1.5" data-<?= strtolower($jenis) ?>-counts>
		<span class="<?= $pill ?> bg-brand-mint-50 text-brand-mint-800">Aman <?= $c['Aman'] ?></span>
		<span class="<?= $pill ?> <?= $c['Menipis'] ? 'bg-brand-peach-100 text-brand-peach-800' : 'bg-line-100 text-ink-600' ?>">Menipis <?= $c['Menipis'] ?></span>
		<span class="<?= $pill ?> <?= $c['Habis'] ? 'bg-red-50 text-red-700' : 'bg-line-100 text-ink-600' ?>">Habis <?= $c['Habis'] ?></span>
		<?php if ($c['Belum diisi']): ?><span class="<?= $pill ?> bg-line-100 text-ink-600">Belum diisi <?= $c['Belum diisi'] ?></span><?php endif; ?>
	</p>
	<?php if ( ! $g['total']): ?>
		<p class="mt-3 flex items-center gap-1.5 text-sm text-ink-700"><?= icon('check-circle', 'h-4 w-4 shrink-0 text-brand-mint-700') ?> <?= $info['empty'] ?></p>
	<?php else: ?>
		<ul class="mt-3 space-y-2">
			<?php foreach ($g['items'] as $s): ?>
				<li class="flex items-center justify-between gap-3" data-stok-item>
					<p class="min-w-0 truncate text-sm text-ink-900" title="<?= html_escape($s['nama_produk']) ?>"><?= html_escape(nama_ringkas($s['nama_produk'])) ?></p>
					<span class="flex shrink-0 items-center gap-2"><?= status_badge($s['status']) ?><span class="w-8 text-right text-sm font-semibold tabular text-ink-900"><?= max(0, $s['stok']) ?></span></span>
				</li>
			<?php endforeach; ?>
		</ul>
		<?php if ($g['total'] > count($g['items'])): ?>
			<a href="<?= site_url('stok').'?jenis='.$jenis.'&status=perhatian' ?>" class="mt-1 inline-flex min-h-11 mouse:lg:min-h-10 items-center gap-1 text-sm font-medium text-accent-strong hover:text-brand-pink-800">Lihat semua (<?= $g['total'] ?>) <?= icon('chevron-right', 'h-4 w-4') ?></a>
		<?php endif; ?>
	<?php endif; ?>
	<p class="mt-3 rounded-md bg-paper px-3 py-2 text-xs text-ink-600"><?= $info['note'] ?><?= $g['total'] ? ' — butuh tambahan? <a href="'.site_url('permohonan/buat').'?toko='.(int) $store_id.'&amp;isi='.$jenis.'" class="font-medium text-accent-strong underline-offset-2 hover:underline">'.$info['ask'].'</a>' : '' ?>.</p>
</div>
