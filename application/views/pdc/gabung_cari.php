<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Cari pelanggan lain untuk digabung (Pdc_gabung::cari, migrasi 079). Variabel: $c (Customer_merge_model::profile), $q, $found
 * (Pdc_buyer_model::candidates tanpa $c)
 */
?>

<?= page_header('Gabung '.$c['nama_customer'], 'Cari data lain milik orang yang sama — nama, nomor HP lama, atau kode customer.') ?>

<section class="<?= UI_CARD ?>">
	<form method="get" action="<?= site_url('pdc/gabung/cari/'.$c['id']) ?>" class="flex flex-wrap items-end gap-3 border-b border-line-200 px-5 py-4" role="search" data-merge-search>
		<label class="min-w-0 flex-1 basis-64 text-sm"><span class="<?= UI_LABEL ?>">Cari nama, kode, atau nomor HP</span>
			<input type="search" name="q" value="<?= html_escape($q) ?>" minlength="3" required placeholder="Nama, 0812…, atau kode" class="<?= UI_FILTER ?> mt-1.5"></label>
		<button type="submit" class="<?= UI_BTN ?>"><?= icon('search', 'h-4 w-4') ?> Cari</button>
	</form>
	<?php if ($q !== '' && ! $found): ?>
		<p class="px-5 py-4 text-sm text-ink-600" data-merge-none>Tidak ada pelanggan lain yang cocok dengan "<?= html_escape($q) ?>".</p>
	<?php endif; ?>
	<ul class="divide-y divide-line-100">
		<?php foreach ($found as $r): ?>
			<li class="flex flex-wrap items-center justify-between gap-3 px-5 py-3 text-sm" data-merge-found="<?= (int) $r['id'] ?>">
				<div class="min-w-0">
					<p class="font-medium text-ink-900"><?= html_escape($r['nama_customer']) ?></p>
					<p class="text-xs text-ink-600"><span class="tabular font-semibold text-ink-800"><?= html_escape((string) $r['kode']) ?></span> · <span class="tabular"><?= format_hp($r['no_hp']) ?></span></p>
				</div>
				<a href="<?= site_url('pdc/gabung/banding/'.$c['id'].'/'.$r['id']) ?>" class="<?= UI_BTN_ACCENT_OUTLINE ?> shrink-0" data-merge-compare>Bandingkan</a>
			</li>
		<?php endforeach; ?>
	</ul>
</section>
