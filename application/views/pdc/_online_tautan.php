<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Kartu "Customer" di profil Pembeli Online (views/pdc/online_profil.php): tertaut → nama customer + siapa & kapan + Lepas tautan;
 * belum → cari customer (nama / nomor / kode, minimal 3 karakter) lalu Tautkan. Variabel: $b, $name, $q, $candidates, $self, $day.
 * Dipakai untuk pembeli yang menghubungi lewat WA & menyebut username / nomor pesanannya; setelah tertaut, riwayat online tampil di
 * tab Riwayat belanja profil Data Customer.
 */
$by = $b['ditautkan_pada'] ? ($b['penaut'] ? html_escape($b['penaut']).', ' : '').$day($b['ditautkan_pada']) : '';
?>
<section class="<?= UI_CARD ?> p-5" aria-labelledby="online-link-title" data-online-link="<?= $b['customer_id'] ? 'tertaut' : 'belum' ?>">
	<h2 id="online-link-title" class="text-base font-semibold text-ink-900">Customer</h2>
	<?php if ($b['customer_id']): ?>
		<p class="mt-2 text-sm text-ink-700">Tertaut ke
			<a href="<?= site_url('customer/lihat/'.$b['customer_id']).'?tab=riwayat' ?>" class="<?= UI_LINK ?> font-semibold" data-online-link-customer><?= html_escape($b['customer_nama']) ?></a>
			<?php if ($b['customer_kode'] !== NULL && $b['customer_kode'] !== ''): ?>
				<span class="tabular text-ink-600">(<?= html_escape($b['customer_kode']) ?>)</span>
			<?php endif; ?></p>
		<?php if ($by): ?><p class="mt-1 text-xs text-ink-600">Ditautkan oleh <?= $by ?></p><?php endif; ?>
		<button type="button" class="<?= UI_BTN ?> mt-4" data-confirm-title="Lepas tautan?"
			data-confirm="Riwayat online <?= html_escape($name) ?> tidak lagi tampil di profil <?= html_escape($b['customer_nama']) ?>."
			data-confirm-ok="Lepas tautan" data-confirm-url="pdc/online/lepas" data-confirm-data="<?= json_attr(array('id' => $b['id'])) ?>"
			data-online-unlink>Lepas tautan</button>
	<?php else: ?>
		<p class="mt-1 text-sm text-ink-600">Pembeli menghubungi lewat WA dan menyebut username atau nomor pesanannya? Tautkan ke data customer-nya.</p>
		<?php if ($by): ?><p class="mt-1 text-xs text-ink-600">Tautan terakhir dilepas oleh <?= $by ?></p><?php endif; ?>
		<form method="get" action="<?= $self ?>" class="mt-4" role="search">
			<label for="online-link-q" class="<?= UI_LABEL ?>">Nama, nomor HP, atau kode customer</label>
			<div class="mt-1.5 flex gap-2">
				<input type="search" id="online-link-q" name="q" value="<?= html_escape($q) ?>" minlength="3" class="<?= UI_FILTER ?> min-w-0 flex-1">
				<button type="submit" class="<?= UI_BTN_PRIMARY ?> shrink-0">Cari</button>
			</div>
		</form>
		<?php if (mb_strlen($q) >= 3 && ! $candidates): ?>
			<p class="mt-3 text-sm text-ink-600" data-online-link-none>Tidak ada customer yang cocok.</p>
		<?php endif; ?>
		<ul class="mt-3 divide-y divide-line-100">
			<?php foreach ($candidates as $c): ?>
				<li class="flex flex-wrap items-center justify-between gap-2 py-3" data-online-link-candidate="<?= $c['id'] ?>">
					<span class="min-w-0 text-sm">
						<span class="block font-semibold text-ink-900"><?= html_escape($c['nama_customer']) ?></span>
						<span class="block text-xs tabular text-ink-600"><?= html_escape(implode(' · ', array_filter(array((string) $c['kode'], format_hp($c['no_hp'])), 'strlen'))) ?></span>
					</span>
					<button type="button" class="<?= UI_BTN ?>" data-confirm-title="Tautkan ke <?= html_escape($c['nama_customer']) ?>?"
						data-confirm="Riwayat online <?= html_escape($name) ?> akan tampil di profil customer ini (tab Riwayat belanja)."
						data-confirm-ok="Tautkan" data-confirm-tone="primary" data-confirm-url="pdc/online/tautkan"
						data-confirm-data="<?= json_attr(array('id' => $b['id'], 'customer_id' => $c['id'])) ?>" data-online-link-pick>Tautkan</button>
				</li>
			<?php endforeach; ?>
		</ul>
	<?php endif; ?>
</section>
