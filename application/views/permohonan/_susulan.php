<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Tautan dua arah surat asal ↔ surat susulan otomatis (migrasi 054) di halaman surat.
 * Surat susulan yang kirimannya kurang lagi bisa punya keduanya (asal & susulan berikutnya).
 * Variabel: $r (Stock_request_model::find — asal / susulan: id, nomor, label | NULL)
 */
if ( ! $r['asal'] && ! $r['susulan']) return;
$links = array_filter(array('asal' => $r['asal'], 'susulan' => $r['susulan']));
?>
<section class="<?= UI_CARD ?> border-l-4 <?= $r['asal'] ? 'border-l-brand-peach-500' : 'border-l-brand-mint-500' ?> p-5" aria-labelledby="susulan-title" data-susulan-card="<?= implode(' ', array_keys($links)) ?>">
	<h2 id="susulan-title" class="flex items-center gap-2 text-base font-semibold text-ink-900"><?= icon('refresh', 'h-5 w-5 text-ink-500') ?> <?= $r['asal'] ? 'Surat susulan otomatis' : 'Kekurangan diajukan ulang' ?></h2>
	<p class="mt-1 text-sm text-ink-700">
		<?= $r['asal'] ? 'Berisi produk yang kurang / rusak saat kiriman surat asal diterima. Disetujui seperti surat biasa.' : 'Ada produk kurang / rusak saat diterima — kekurangannya otomatis diajukan lewat surat susulan.' ?>
	</p>
	<?php foreach ($links as $kind => $x): ?>
		<a href="<?= site_url('permohonan/lihat/'.$x['id']) ?>" class="mt-3 flex min-h-11 items-center justify-between gap-3 rounded-lg border border-line-200 bg-paper px-3 py-2 transition-colors hover:border-accent" data-susulan-link="<?= $kind ?>">
			<span class="min-w-0">
				<span class="block text-xs text-ink-600"><?= $kind === 'asal' ? 'Surat asal' : 'Surat susulan' ?></span>
				<span class="block truncate font-mono text-sm font-medium text-ink-900"><?= html_escape($x['nomor']) ?></span>
			</span>
			<span class="flex shrink-0 items-center gap-2"><?= status_badge($x['label']) ?><?= icon('chevron-right', 'h-4 w-4 text-ink-500') ?></span>
		</a>
	<?php endforeach; ?>
</section>
