<?php 

defined('BASEPATH') OR exit('No direct script access allowed');

$chip = 'inline-flex min-h-11 shrink-0 items-center gap-1.5 rounded-md border border-line-300 bg-white px-2.5 text-sm sm:px-3 text-ink-700 transition-colors hover:border-line-500 hover:text-ink-900 mouse:lg:min-h-9'
	.' aria-pressed:border-accent aria-pressed:bg-brand-pink-50 aria-pressed:font-semibold aria-pressed:text-accent-strong';
$last = $movements ? end($movements) : NULL;
?>
<div data-stock-movements>
	<?php if ( ! $movements): ?>
		<?= empty_state('Belum ada pergerakan stok', 'Barang masuk dari surat, penjualan & sample dari LogBook, dan penyesuaian di toko ini akan tercatat di sini.', 'clock') ?>
	<?php else: ?>
		<div class="scrollbar-thin flex gap-2 overflow-x-auto border-b border-line-200 px-5 py-3" role="group" aria-label="Saring jenis pergerakan">
			<button type="button" class="<?= $chip ?>" data-mv-filter="" aria-pressed="true">Semua</button>
			<?php foreach (array('masuk' => 'Masuk', 'terjual' => 'Keluar', 'opname' => 'Penyesuaian') as $type => $label):   // label pendek: satu baris di HP ?>
				<button type="button" class="<?= $chip ?>" data-mv-filter="<?= $type ?>" aria-pressed="false"><?= $label ?></button>
			<?php endforeach; ?>
		</div>
		<ul class="divide-y divide-line-100" data-mv-list>
			<?php $this->load->view('stok/_movement_rows', array('movements' => $movements)); ?>
		</ul>
		<p class="hidden px-5 py-6 text-center text-sm text-ink-600" data-mv-empty>Belum ada pergerakan jenis ini di daftar. Muat lebih banyak untuk melihat yang lebih lama.</p>
		<div class="border-t border-line-200 px-5 py-3 <?= $more ? '' : 'hidden' ?>" data-mv-more-wrap>
			<button type="button" class="<?= UI_BTN ?> w-full sm:w-auto" data-mv-more="<?= site_url('stok/riwayat').'?toko='.(int) $store_id ?>" data-before="<?= (int) $last['id'] ?>">
				<?= icon('chevron-down', 'h-4 w-4') ?> Muat lebih banyak
			</button>
		</div>
	<?php endif; ?>
</div>
