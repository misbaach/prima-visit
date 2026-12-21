<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Cari pelanggan untuk digabung (migrasi 079; Tambah pasangan, keputusan 20 Des 2026). Dua langkah dengan satu tampilan:
 * - $c = NULL (Pdc_gabung::tambah): pilih pelanggan pertama → cari/<id>?dari=tambah
 * - $c = profil (Pdc_gabung::cari): pilih pelanggan kedua → banding/<c>/<id>
 * Variabel: $c (Customer_merge_model::profile | NULL), $q, $found (Pdc_buyer_model::candidates tanpa $c), $from_add (langkah 2 Tambah pasangan)
 */
$first  = $c === NULL;
$action = $first ? 'pdc/gabung/tambah' : 'pdc/gabung/cari/'.$c['id'];
$title  = $first ? 'Tambah pasangan ganda' : 'Gabung '.$c['nama_customer'];
$intro  = $first
	? 'Langkah 1 dari 2: cari salah satu data milik orang tersebut — nama, nomor HP, atau kode customer.'
	: ($from_add ? 'Langkah 2 dari 2: cari data lain milik orang yang sama, lalu bandingkan.' : 'Cari data lain milik orang yang sama — nama, nomor HP lama, atau kode customer.');
?>

<?= page_header($title, $intro) ?>

<?php if ( ! $first && $from_add): ?>
	<p class="mb-4 text-sm text-ink-700" data-merge-picked>Data pertama: <span class="font-semibold text-ink-900"><?= html_escape($c['nama_customer']) ?></span>
		· <span class="tabular whitespace-nowrap"><?= html_escape((string) $c['kode']) ?></span> · <span class="tabular whitespace-nowrap"><?= format_hp($c['no_hp']) ?></span>
		<a href="<?= site_url('pdc/gabung/tambah') ?>" class="<?= UI_LINK ?> ml-2">Ganti</a></p>
<?php endif; ?>

<section class="<?= UI_CARD ?>">
	<form method="get" action="<?= site_url($action) ?>" class="flex flex-wrap items-end gap-3 border-b border-line-200 px-5 py-4" role="search" data-merge-search>
		<?php if ($from_add): ?><input type="hidden" name="dari" value="tambah"><?php endif; ?>
		<label class="min-w-0 flex-1 basis-64 text-sm"><span class="<?= UI_LABEL ?>">Cari nama, kode, atau nomor HP</span>
			<input type="search" name="q" value="<?= html_escape($q) ?>" minlength="3" required placeholder="Nama, 0812…, atau kode" class="<?= UI_FILTER ?> mt-1.5"></label>
		<button type="submit" class="<?= UI_BTN ?>"><?= icon('search', 'h-4 w-4') ?> Cari</button>
	</form>
	<?php if ($q !== '' && ! $found): ?>
		<p class="px-5 py-4 text-sm text-ink-600" data-merge-none>Tidak ada pelanggan<?= $first ? '' : ' lain' ?> yang cocok dengan "<?= html_escape($q) ?>".</p>
	<?php endif; ?>
	<ul class="divide-y divide-line-100">
		<?php foreach ($found as $r): ?>
			<li class="flex flex-wrap items-center justify-between gap-3 px-5 py-3 text-sm" data-merge-found="<?= (int) $r['id'] ?>">
				<div class="min-w-0">
					<p class="font-medium text-ink-900"><?= html_escape($r['nama_customer']) ?></p>
					<p class="text-xs text-ink-600"><span class="tabular font-semibold text-ink-800"><?= html_escape((string) $r['kode']) ?></span> · <span class="tabular"><?= format_hp($r['no_hp']) ?></span></p>
				</div>
				<?php if ($first): ?>
					<a href="<?= site_url('pdc/gabung/cari/'.$r['id']).'?dari=tambah' ?>" class="<?= UI_BTN_ACCENT_OUTLINE ?> shrink-0" data-merge-pick>Pilih</a>
				<?php else: ?>
					<a href="<?= site_url('pdc/gabung/banding/'.$c['id'].'/'.$r['id']) ?>" class="<?= UI_BTN_ACCENT_OUTLINE ?> shrink-0" data-merge-compare>Bandingkan</a>
				<?php endif; ?>
			</li>
		<?php endforeach; ?>
	</ul>
</section>
