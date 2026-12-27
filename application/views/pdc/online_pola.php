<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Pola produk Pembeli Online (Pdc_online_pola::index, seri v2 PR 3; tampilan revisi UI PR C). Variabel: $cycles
 * (Online_pattern_model::cycles), $urut (kunci SORTS), $semua (tabel siklus tanpa batas 15), $openers, $pairs, $bundles, $items
 * (kode => nama ringkas), $reseller (pesanan reseller diikutkan), $can_settings, variabel _online_sinkron.php.
 */
$name    = function ($k) use ($items) { return html_escape(isset($items[$k]) ? $items[$k] : $k); };
$rq      = $reseller ? '&reseller=1' : '';
$url     = function (array $q) use ($reseller, $urut) {
	return site_url('pdc/online/pola').'?'.http_build_query(array_filter($q + array('urut' => $urut === 'ingatkan' ? '' : $urut,
		'reseller' => $reseller ? '1' : ''), 'strlen'));
};
$known   = Online_pattern_model::rank($cycles, $urut);
$shown   = $semua ? $known : array_slice($known, 0, 15, TRUE);
$due     = array_sum(array_map(function ($c) { return count($c['ingatkan']); }, $known));
$longest = $known ? max(array_column($known, 'siklus')) : 1;
$sure    = array('sendiri' => array('Angka sendiri', 'bg-accent-soft text-accent-strong'), 'tinggi' => array('Tinggi', 'bg-brand-mint-100 text-brand-mint-800'),
	'sedang' => array('Sedang', 'bg-amber-100 text-amber-900'), 'rendah' => array('Rendah', 'bg-line-100 text-ink-700'));
$most    = $openers ? max(array_column($openers, 'pembeli')) : 1;
$pct     = function ($a, $b) { return $b > 0 ? round($a * 100 / $b).'%' : '<span class="text-xs font-normal text-ink-600">Belum bisa dinilai</span>'; };
$bundled = array();
foreach ($bundles as $p) $bundled[$p['kode_a'].'|'.$p['kode_b']] = TRUE;
$bar     = function ($w, $tone = 'bg-viz-series') {
	return '<span class="block h-1.5 overflow-hidden rounded-full bg-line-100" aria-hidden="true"><span class="block h-full rounded-full '.$tone
		.'" style="width: '.max(2, min(100, round($w))).'%"></span></span>';
};
?>

<?php $this->load->view('pdc/_online_head', array('current' => 'pola')); ?>

<form method="get" action="<?= site_url('pdc/online/pola') ?>" class="mb-5 flex flex-wrap items-center gap-x-3" data-online-pola-reseller>
	<?php if ($urut !== 'ingatkan'): ?><input type="hidden" name="urut" value="<?= $urut ?>"><?php endif; ?>
	<label class="inline-flex min-h-11 cursor-pointer items-center gap-2 text-sm text-ink-700 mouse:lg:min-h-8">
		<input type="checkbox" name="reseller" value="1" <?= $reseller ? 'checked' : '' ?> data-autosubmit class="h-4 w-4 rounded border-line-500 text-accent focus:ring-accent">
		Ikutkan pesanan reseller</label>
	<p class="text-xs text-ink-600">Bawaan: pesanan reseller & kemungkinan reseller tidak dihitung — borongan mereka bukan pola pemakaian.</p>
</form>

<section class="mb-6 grid grid-cols-2 gap-4 xl:grid-cols-4" aria-label="Ringkasan pola produk">
	<?= stat_tile('Barang punya siklus', angka(count($known)), array('attr' => 'data-online-pola-kpi="siklus"',
		'sub' => array(angka(count($cycles) - count($known)).' barang lain belum cukup data'))) ?>
	<?= stat_tile('Perlu diingatkan sekarang', angka($due), array('attr' => 'data-online-pola-kpi="ingatkan"', 'unit' => 'pembeli',
		'tone' => $due ? 'text-accent-strong' : 'text-ink-900', 'sub' => array('dari semua barang bersiklus'))) ?>
	<?= stat_tile('Pasangan terkuat', $pairs ? $name($pairs[0]['kode_a']).' + '.$name($pairs[0]['kode_b']) : '—', array('size' => 'text-base leading-snug',
		'attr' => 'data-online-pola-kpi="pasangan"', 'sub' => $pairs ? array(angka($pairs[0]['n']).' pesanan bersama') : array('belum ada pasangan'))) ?>
	<?= stat_tile('Pembelian pertama terbanyak', $openers ? $name($openers[0]['kode_barang']) : '—', array('size' => 'text-base leading-snug',
		'attr' => 'data-online-pola-kpi="pembuka"', 'sub' => $openers ? array(angka($openers[0]['pembeli']).' pembeli baru') : array('belum ada data'))) ?>
</section>

<section class="<?= UI_CARD ?> mb-6" aria-labelledby="pola-siklus-title" data-online-cycles>
	<div class="flex flex-wrap items-start justify-between gap-3 border-b border-line-200 px-5 py-4">
		<div class="min-w-0">
			<h2 id="pola-siklus-title" class="text-base font-semibold text-ink-900">Siklus beli ulang</h2>
			<p class="mt-1 text-sm text-ink-600" data-online-due-total><?= angka(count($known)) ?> barang punya siklus · <?= angka($due) ?> pembeli perlu diingatkan sekarang</p>
		</div>
		<?php if ($known): ?>
			<nav class="<?= UI_TABS ?> max-w-full" aria-label="Urutkan siklus">
				<?php foreach (Online_pattern_model::SORTS as $k => $text): $on = $urut === $k; ?>
					<a href="<?= $url(array('urut' => $k === 'ingatkan' ? '' : $k)) ?>" class="<?= $on ? UI_TAB_ACTIVE : UI_TAB ?>" <?= $on ? 'aria-current="true"' : '' ?>
						data-online-cycle-sort="<?= $k ?>"><?= $text ?></a>
				<?php endforeach; ?>
			</nav>
		<?php endif; ?>
	</div>
	<?php if ( ! $known): ?>
		<?= empty_state('Belum ada siklus', 'Siklus muncul setelah barang dibeli ulang minimal 3 kali (jarak ≥ 7 hari) oleh pembeli yang sama.', 'refresh') ?>
	<?php else: ?>
		<?php // tanpa batas tinggi UI_TABLE_WRAP: tabel sudah dibatasi 15 baris, sisanya lewat Tampilkan ?>
		<div class="scrollbar-thin overflow-x-auto">
			<table data-cards class="min-w-full divide-y divide-line-100 text-sm">
				<thead class="bg-paper">
					<tr>
						<th scope="col" data-card="title" class="<?= UI_TH ?>">Barang</th>
						<th scope="col" class="<?= UI_TH ?> text-right">Pembeli</th>
						<th scope="col" class="<?= UI_TH ?>">Siklus per pcs</th>
						<th scope="col" class="<?= UI_TH ?>">Keyakinan</th>
						<th scope="col" class="<?= UI_TH ?> text-right">Diingatkan hari ke-</th>
						<th scope="col" class="<?= UI_TH ?> text-right">Perlu diingatkan</th>
						<th scope="col" data-card="actions" class="<?= UI_TH ?>"><span class="sr-only">Tautan</span></th>
					</tr>
				</thead>
				<tbody class="divide-y divide-line-100">
					<?php foreach ($shown as $k => $c): $go = site_url('pdc/online/pola/produk').'?kode='.rawurlencode($k).$rq;
						list($label, $tone) = $sure[Online_pattern_model::confidence($c)]; ?>
						<tr class="hover:bg-paper" data-online-cycle="<?= html_escape($k) ?>">
							<td class="<?= UI_TD ?> min-w-[12rem]"><a href="<?= $go ?>" class="font-medium text-ink-900 hover:text-accent-strong"><?= $name($k) ?></a></td>
							<td class="<?= UI_TD ?> whitespace-nowrap text-right tabular text-ink-700"><?= angka($c['pembeli']) ?></td>
							<td class="<?= UI_TD ?> min-w-[9rem]" data-online-cycle-days>
								<span class="flex items-center gap-3"><span class="flex-1"><?= $bar($c['siklus'] * 100 / $longest) ?></span>
									<span class="whitespace-nowrap tabular text-ink-900"><?= angka($c['siklus']) ?> hari</span></span></td>
							<td class="<?= UI_TD ?> whitespace-nowrap" data-online-cycle-sure="<?= Online_pattern_model::confidence($c) ?>">
								<span class="rounded px-1.5 py-0.5 text-xs font-semibold <?= $tone ?>"><?= $label ?></span>
								<span class="ml-1 text-xs text-ink-600"><?= angka($c['sampel']) ?> jarak</span></td>
							<td class="<?= UI_TD ?> whitespace-nowrap text-right tabular text-ink-900" data-online-cycle-remind>hari ke-<?= angka(Online_pattern_model::remind_day($c['siklus'])) ?></td>
							<td class="<?= UI_TD ?> whitespace-nowrap text-right font-semibold tabular <?= $c['ingatkan'] ? 'text-accent-strong' : 'text-ink-500' ?>" data-online-cycle-due><?= angka(count($c['ingatkan'])) ?></td>
							<td class="<?= UI_TD ?> text-right"><a href="<?= $go ?>" class="<?= UI_LINK ?> whitespace-nowrap">Lihat <?= icon('chevron-right', 'h-4 w-4') ?></a></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<?php if (count($known) > count($shown)): ?>
			<a href="<?= $url(array('semua' => '1')) ?>" class="flex min-h-11 items-center justify-center border-t border-line-200 text-sm font-semibold text-accent-strong hover:bg-paper"
				data-online-cycle-more>Tampilkan <?= angka(count($known) - count($shown)) ?> barang lainnya</a>
		<?php endif; ?>
	<?php endif; ?>
	<p class="border-t border-line-200 px-5 py-3 text-xs text-ink-600">
		Siklus = median jarak hari antar-pembelian barang yang sama oleh pembeli yang sama, dibagi jumlah pcs sebelumnya (beli 2 pcs = habis 2× lebih
		lama); butuh ≥ 3 jarak, jarak &lt; 7 hari diabaikan. Lama pakai yang diisi di Pengaturan → Produk menggantikan angka data. Keyakinan: Tinggi
		≥ 10 jarak, Sedang 6–9, Rendah &lt; 6. Diingatkan hari ke- = 85% siklus × pcs terakhir (sebelum habis); perlu diingatkan sampai 2× siklus.
		<?= angka(count($cycles) - count($known)) ?> barang lain belum cukup data.
	</p>
</section>

<div class="grid gap-6 2xl:grid-cols-2">
	<section class="<?= UI_CARD ?> min-w-0" aria-labelledby="pola-pembuka-title" data-online-openers>
		<div class="border-b border-line-200 px-5 py-4">
			<h2 id="pola-pembuka-title" class="text-base font-semibold text-ink-900">Produk pembuka</h2>
			<p class="mt-1 text-sm text-ink-600">Barang di belanja pertama pembeli, dan berapa yang kemudian kembali.</p>
		</div>
		<?php if ( ! $openers): ?>
			<?= empty_state('Belum ada data', '', 'bag') ?>
		<?php else: ?>
			<div class="<?= UI_TABLE_WRAP ?>">
				<table data-cards class="min-w-full divide-y divide-line-100 text-sm">
					<thead class="bg-paper">
						<tr>
							<th scope="col" data-card="title" class="<?= UI_TH ?>">Barang</th>
							<th scope="col" class="<?= UI_TH ?> text-right">Pembeli baru</th>
							<th scope="col" class="<?= UI_TH ?> text-right">Kembali ≤ 90 hari</th>
							<th scope="col" class="<?= UI_TH ?> text-right">Jadi pelanggan tetap</th>
						</tr>
					</thead>
					<tbody class="divide-y divide-line-100">
						<?php foreach ($openers as $o): ?>
							<tr data-online-opener="<?= html_escape($o['kode_barang']) ?>">
								<td class="<?= UI_TD ?> min-w-[12rem]"><span class="font-medium text-ink-900"><?= $name($o['kode_barang']) ?></span>
									<span class="mt-1 block"><?= $bar($o['pembeli'] * 100 / $most) ?></span></td>
								<td class="<?= UI_TD ?> whitespace-nowrap text-right tabular text-ink-700"><?= angka($o['pembeli']) ?></td>
								<td class="<?= UI_TD ?> whitespace-nowrap text-right tabular text-ink-900" data-online-opener-return><?= $pct($o['kembali'], $o['matang']) ?></td>
								<td class="<?= UI_TD ?> whitespace-nowrap text-right tabular text-ink-900" data-online-opener-regular><?= $pct($o['tetap'], $o['matang']) ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
		<?php endif; ?>
		<p class="border-t border-line-200 px-5 py-3 text-xs text-ink-600">Persen dari pembeli yang belanja pertamanya ≥ 90 hari lalu; yang lebih baru
			belum sempat kembali (<em>Belum bisa dinilai</em> bila belum ada). Pelanggan tetap = sudah belanja 5× atau lebih.</p>
	</section>

	<section class="<?= UI_CARD ?> min-w-0" aria-labelledby="pola-bersama-title" data-online-pairs>
		<div class="flex flex-wrap items-start justify-between gap-3 border-b border-line-200 px-5 py-4">
			<div class="min-w-0">
				<h2 id="pola-bersama-title" class="text-base font-semibold text-ink-900">Sering dibeli bersama</h2>
				<p class="mt-1 text-sm text-ink-600">Pasangan barang dalam satu pesanan — calon paket.</p>
			</div>
			<span class="whitespace-nowrap text-sm text-ink-600" data-online-bundle-count>Usulan paket: <strong class="tabular text-ink-900"><?= angka(count($bundles)) ?></strong></span>
		</div>
		<?php if ( ! $pairs): ?>
			<?= empty_state('Belum ada pasangan', 'Pasangan muncul bila dua barang ada di satu pesanan minimal 2 kali.', 'bag') ?>
		<?php else: ?>
			<ul class="grid gap-3 p-4 sm:grid-cols-2">
				<?php foreach ($pairs as $p): $done = isset($bundled[$p['kode_a'].'|'.$p['kode_b']]); ?>
					<li class="flex flex-col gap-3 rounded-md border border-line-200 p-4" data-online-pair="<?= html_escape($p['kode_a'].'|'.$p['kode_b']) ?>">
						<div class="min-w-0">
							<p class="font-medium text-ink-900"><?= $name($p['kode_a']) ?> + <?= $name($p['kode_b']) ?></p>
							<p class="text-xs text-ink-600"><?= angka($p['n']) ?> pesanan bersama</p>
						</div>
						<dl class="space-y-1.5 text-xs text-ink-700">
							<?php foreach (array('pa' => $p['kode_a'], 'pb' => $p['kode_b']) as $k => $kode): ?>
								<div class="grid grid-cols-[1fr_auto] items-center gap-x-3 gap-y-1">
									<dt class="truncate">dari pesanan <?= $name($kode) ?></dt><dd class="font-semibold tabular text-ink-900"><?= $p[$k] ?>%</dd>
									<dd class="col-span-2"><?= $bar($p[$k]) ?></dd>
								</div>
							<?php endforeach; ?>
						</dl>
						<?php if ($done): ?>
							<span class="mt-auto w-fit rounded bg-brand-mint-100 px-1.5 py-0.5 text-xs font-semibold text-brand-mint-800" data-online-pair-done>Sudah diusulkan</span>
						<?php else: ?>
							<form action="<?= site_url('pdc/online/pola/paket') ?>" data-ajax-form data-reset="false" novalidate class="mt-auto">
								<input type="hidden" name="kode_a" value="<?= html_escape($p['kode_a']) ?>"><input type="hidden" name="kode_b" value="<?= html_escape($p['kode_b']) ?>">
								<button type="submit" class="<?= UI_BTN ?>" data-online-pair-add><?= icon('plus', 'h-4 w-4') ?> Usulkan</button>
							</form>
						<?php endif; ?>
					</li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>
		<?php if ($bundles): ?>
			<div class="border-t border-line-200 px-5 py-4" data-online-bundles>
				<h3 class="text-sm font-semibold text-ink-900">Usulan paket</h3>
				<ul class="mt-2 space-y-2 text-sm">
					<?php foreach ($bundles as $p): ?>
						<li class="flex flex-wrap items-center justify-between gap-2" data-online-bundle="<?= $p['id'] ?>">
							<span class="min-w-0"><span class="font-medium text-ink-900"><?= $name($p['kode_a']) ?> + <?= $name($p['kode_b']) ?></span>
								<span class="block text-xs text-ink-600"><?= html_escape($p['pengusul'] ?: 'akun terhapus') ?>, <?= tanggal_indo($p['diusulkan_pada'], 'short') ?></span></span>
							<button type="button" class="<?= UI_BTN_TEXT ?> text-red-700" data-confirm="Hapus usulan paket ini?" data-confirm-title="Hapus usulan paket"
								data-confirm-ok="Hapus" data-confirm-url="pdc/online/pola/hapus_paket" data-confirm-data='<?= json_attr(array('id' => (int) $p['id'])) ?>'
								data-online-bundle-drop><?= icon('trash', 'h-4 w-4') ?> Hapus</button>
						</li>
					<?php endforeach; ?>
				</ul>
				<p class="<?= UI_HELP ?>">Catatan untuk tim; paket di Shopee & Tokopedia tetap dibuat di marketplace.</p>
			</div>
		<?php endif; ?>
	</section>
</div>
