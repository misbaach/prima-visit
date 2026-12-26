<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Pola produk Pembeli Online (Pdc_online_pola::index, seri v2 PR 3). Variabel: $cycles (Online_pattern_model::cycles), $openers,
 * $pairs, $bundles, $items (kode => nama ringkas), $reseller (pesanan reseller diikutkan), $can_settings.
 */
$name    = function ($k) use ($items) { return html_escape(isset($items[$k]) ? $items[$k] : $k); };
$pct     = function ($a, $b) { return $b > 0 ? round($a * 100 / $b).'%' : '—'; };
$rq      = $reseller ? '&reseller=1' : '';
$known   = array_filter($cycles, function ($c) { return $c['siklus']; });
$due     = array_sum(array_map(function ($c) { return count($c['ingatkan']); }, $known));
$bundled = array();
foreach ($bundles as $p) $bundled[$p['kode_a'].'|'.$p['kode_b']] = TRUE;
?>

<?= page_header('Pembeli Online', 'Produk apa yang dibeli ulang dan kapan, produk yang membuat pembeli kembali, dan barang yang sering dibeli bersama.') ?>

<?php $this->load->view('pdc/_online_tabs', array('current' => 'pola')); ?>

<form method="get" action="<?= site_url('pdc/online/pola') ?>" class="mb-6" data-online-pola-reseller>
	<label class="inline-flex min-h-11 cursor-pointer items-center gap-2 text-sm text-ink-700 mouse:lg:min-h-8">
		<input type="checkbox" name="reseller" value="1" <?= $reseller ? 'checked' : '' ?> data-autosubmit class="h-4 w-4 rounded border-line-500 text-accent focus:ring-accent">
		Ikutkan pesanan reseller</label>
	<p class="<?= UI_HELP ?>">Bawaan: pesanan pembeli reseller & kemungkinan reseller tidak dihitung, karena borongan mereka bukan pola pemakaian.</p>
</form>

<section class="<?= UI_CARD ?> mb-6" aria-labelledby="pola-siklus-title" data-online-cycles>
	<div class="border-b border-line-200 px-5 py-4">
		<h2 id="pola-siklus-title" class="text-base font-semibold text-ink-900">Siklus beli ulang</h2>
		<p class="mt-1 text-sm text-ink-600" data-online-due-total><?= angka(count($known)) ?> barang punya siklus · <?= angka($due) ?> pembeli perlu diingatkan sekarang</p>
	</div>
	<?php if ( ! $known): ?>
		<?= empty_state('Belum ada siklus', 'Siklus muncul setelah barang dibeli ulang minimal 3 kali (jarak ≥ 7 hari) oleh pembeli yang sama.', 'refresh') ?>
	<?php else: ?>
		<div class="<?= UI_TABLE_WRAP ?>">
			<table data-cards class="min-w-full divide-y divide-line-100 text-sm">
				<thead class="bg-paper">
					<tr>
						<th scope="col" data-card="title" class="<?= UI_TH ?>">Barang</th>
						<th scope="col" class="<?= UI_TH ?> text-right">Pembeli</th>
						<th scope="col" class="<?= UI_TH ?> text-right">Siklus per pcs</th>
						<th scope="col" class="<?= UI_TH ?> text-right">Perlu diingatkan</th>
					</tr>
				</thead>
				<tbody class="divide-y divide-line-100">
					<?php foreach ($known as $k => $c): ?>
						<tr class="hover:bg-paper" data-online-cycle="<?= html_escape($k) ?>">
							<td class="<?= UI_TD ?>"><a href="<?= site_url('pdc/online/pola/produk').'?kode='.rawurlencode($k).$rq ?>" class="font-medium text-ink-900 hover:text-accent-strong"><?= $name($k) ?></a></td>
							<td class="<?= UI_TD ?> whitespace-nowrap text-right tabular text-ink-700"><?= angka($c['pembeli']) ?></td>
							<td class="<?= UI_TD ?> whitespace-nowrap text-right tabular text-ink-900" data-online-cycle-days><?= angka($c['siklus']) ?> hari
								<p class="text-xs text-ink-600"><?= $c['hari'] ? 'angka sendiri' : 'dari '.angka($c['sampel']).' jarak' ?></p></td>
							<td class="<?= UI_TD ?> whitespace-nowrap text-right font-semibold tabular <?= $c['ingatkan'] ? 'text-accent-strong' : 'text-ink-500' ?>" data-online-cycle-due><?= angka(count($c['ingatkan'])) ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
	<?php endif; ?>
	<p class="border-t border-line-200 px-5 py-3 text-xs text-ink-600">
		Siklus = median jarak hari antar-pembelian barang yang sama oleh pembeli yang sama, dibagi jumlah pcs sebelumnya (beli 2 pcs = habis 2× lebih
		lama); butuh ≥ 3 jarak, jarak &lt; 7 hari diabaikan. Lama pakai yang diisi di Pengaturan → Produk menggantikan angka data.
		Perlu diingatkan = sejak beli terakhir sudah lewat siklus × pcs, belum sampai 2×. <?= angka(count($cycles) - count($known)) ?> barang lain belum cukup data.
	</p>
</section>

<div class="grid gap-6 2xl:grid-cols-2">
	<section class="<?= UI_CARD ?>" aria-labelledby="pola-pembuka-title" data-online-openers>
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
								<td class="<?= UI_TD ?> font-medium text-ink-900"><?= $name($o['kode_barang']) ?></td>
								<td class="<?= UI_TD ?> whitespace-nowrap text-right tabular text-ink-700"><?= angka($o['pembeli']) ?></td>
								<td class="<?= UI_TD ?> whitespace-nowrap text-right tabular text-ink-900" data-online-opener-return><?= $pct($o['kembali'], $o['matang']) ?></td>
								<td class="<?= UI_TD ?> whitespace-nowrap text-right tabular text-ink-900" data-online-opener-regular><?= $pct($o['tetap'], $o['matang']) ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
		<?php endif; ?>
		<p class="border-t border-line-200 px-5 py-3 text-xs text-ink-600">Persen dari pembeli yang belanja pertamanya ≥ 90 hari lalu (yang lebih baru
			belum sempat kembali). Pelanggan tetap = sudah belanja 5× atau lebih.</p>
	</section>

	<section class="<?= UI_CARD ?>" aria-labelledby="pola-bersama-title" data-online-pairs>
		<div class="border-b border-line-200 px-5 py-4">
			<h2 id="pola-bersama-title" class="text-base font-semibold text-ink-900">Sering dibeli bersama</h2>
			<p class="mt-1 text-sm text-ink-600">Pasangan barang dalam satu pesanan — calon paket.</p>
		</div>
		<?php if ( ! $pairs): ?>
			<?= empty_state('Belum ada pasangan', 'Pasangan muncul bila dua barang ada di satu pesanan minimal 2 kali.', 'bag') ?>
		<?php else: ?>
			<ul class="divide-y divide-line-100">
				<?php foreach ($pairs as $p): $done = isset($bundled[$p['kode_a'].'|'.$p['kode_b']]); ?>
					<li class="flex flex-wrap items-center justify-between gap-3 px-5 py-3" data-online-pair="<?= html_escape($p['kode_a'].'|'.$p['kode_b']) ?>">
						<div class="min-w-0">
							<p class="font-medium text-ink-900"><?= $name($p['kode_a']) ?> + <?= $name($p['kode_b']) ?></p>
							<p class="text-xs text-ink-600"><?= angka($p['n']) ?> pesanan · <?= $p['pa'] ?>% pesanan barang pertama · <?= $p['pb'] ?>% pesanan barang kedua</p>
						</div>
						<?php if ($done): ?>
							<span class="rounded bg-brand-mint-100 px-1.5 py-0.5 text-xs font-semibold text-brand-mint-800" data-online-pair-done>Sudah diusulkan</span>
						<?php else: ?>
							<form action="<?= site_url('pdc/online/pola/paket') ?>" data-ajax-form data-reset="false" novalidate>
								<input type="hidden" name="kode_a" value="<?= html_escape($p['kode_a']) ?>"><input type="hidden" name="kode_b" value="<?= html_escape($p['kode_b']) ?>">
								<button type="submit" class="<?= UI_BTN ?>" data-online-pair-add><?= icon('plus', 'h-4 w-4') ?> Usulkan paket</button>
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
