<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Stok TL (Stok_tl::index, migrasi 124): sample & tester di tangan Team Leader — On Hand (fisik di TL), On Reserve (dipesan surat
 * BA yang belum dialokasikan), On Delivery (kiriman PE belum diterima, migrasi 125), On Available (yang bisa diminta BA). Status dari
 * tersedia vs batas stok TL (Data Master, bawaan 20).
 * TL melihat stoknya sendiri; MR, PE & Admin memilih TL. Variabel: $leaders, $leader (NULL = belum ada TL), $items, $moves, $jenis,
 * $can_manage, $waiting (kiriman menunggu dikonfirmasi).
 */
if ( ! $leader): ?>
	<?= page_header('Stok TL') ?>
	<div class="<?= UI_CARD ?>"><?= empty_state('Belum ada Team Leader', 'Stok TL tampil setelah ada akun Team Leader aktif.', 'users') ?></div>
<?php return; endif;

$link    = function ($j) use ($leader) { return site_url('stok-tl').'?'.http_build_query(array('tl' => $leader['id'], 'jenis' => $j)); };
$shown   = array_values(array_filter($items, function ($p) use ($jenis) { return $p['jenis'] === $jenis; }));
$count   = array_count_values(array_column($items, 'jenis')) + array('Sample' => 0, 'Tester' => 0);
$status  = array_count_values(array_column($shown, 'status')) + array('Menipis' => 0, 'Habis' => 0);
$actions = '<a href="'.site_url('stok-tl/kiriman').(count($leaders) > 1 ? '?tl='.$leader['id'] : '').'" class="'.UI_BTN.'" data-tl-kiriman>'
	.icon('truck', 'h-4 w-4').' Kiriman</a>'.($can_manage ? '<a href="'.site_url('stok-tl/koreksi').'?tl='.$leader['id'].'" class="'.UI_BTN_PRIMARY.'" data-tl-koreksi>'
	.icon('adjust', 'h-4 w-4').' Koreksi stok</a>' : '');
$tab     = '-mb-px flex min-h-12 flex-1 items-center justify-center gap-1.5 whitespace-nowrap border-b-2 px-3 transition-colors sm:flex-none sm:px-6';
$num     = UI_TD.' whitespace-nowrap text-right tabular';
?>

<?= page_header('Stok TL', 'Sample & tester yang dipegang Team Leader. BA meminta dari stok yang tersedia.', $actions) ?>

<div class="mb-6 flex flex-col gap-2 sm:flex-row sm:items-center sm:gap-3">
	<?php if (count($leaders) > 1): ?>
		<form method="get" action="<?= site_url('stok-tl') ?>" class="flex flex-col gap-2 sm:flex-row sm:items-center sm:gap-3">
			<label for="pilih-tl" class="text-sm font-medium text-ink-700">Team Leader</label>
			<select id="pilih-tl" name="tl" class="<?= UI_FILTER ?> sm:!w-80" data-autosubmit>
				<?php foreach ($leaders as $l): ?><option value="<?= $l['id'] ?>" <?= $l['id'] === $leader['id'] ? 'selected' : '' ?>><?= html_escape($l['nama_lengkap']) ?></option><?php endforeach; ?>
			</select>
			<input type="hidden" name="jenis" value="<?= $jenis ?>">
		</form>
	<?php else: ?>
		<p class="font-medium text-ink-900" data-tl-name><?= html_escape($leader['nama_lengkap']) ?></p>
	<?php endif; ?>
	<?php if ($leader['kota']): ?><span class="text-sm text-ink-600">· <?= html_escape($leader['kota']) ?></span><?php endif; ?>
</div>

<?php if ($waiting): ?>
	<a href="<?= site_url('stok-tl/kiriman').'?'.http_build_query(array('tl' => $leader['id'], 'status' => Tl_shipment_model::SENT)) ?>"
		class="mb-6 flex items-center justify-between gap-3 rounded-lg border border-brand-cream-300 bg-brand-cream-50 px-4 py-3 text-sm text-brand-cream-800 hover:bg-brand-cream-100" data-tl-waiting>
		<span><?= icon('truck', 'mr-1.5 inline h-4 w-4 align-[-3px]') ?><b class="font-semibold"><?= $waiting ?> kiriman</b> dalam perjalanan — konfirmasi saat barang sampai.</span>
		<?= icon('chevron-right', 'h-4 w-4 shrink-0') ?>
	</a>
<?php endif; ?>

<section class="<?= UI_CARD ?> mb-6" aria-label="Stok <?= $jenis ?>">
	<div class="flex border-b border-line-200 px-2" role="tablist" aria-label="Jenis produk">
		<?php foreach (Tl_stock_model::TYPES as $j): ?>
			<a href="<?= $link($j) ?>" class="<?= $tab ?> <?= $j === $jenis ? 'border-accent font-semibold text-accent-strong' : 'border-transparent text-ink-600 hover:border-line-300 hover:text-ink-900' ?>"
				role="tab" aria-selected="<?= $j === $jenis ? 'true' : 'false' ?>" data-tl-tab="<?= $j ?>"><?= $j ?> <span class="font-normal tabular text-ink-600"><?= $count[$j] ?></span></a>
		<?php endforeach; ?>
	</div>
	<?php if ($status['Menipis'] || $status['Habis']): ?>
		<p class="border-b border-line-200 bg-amber-50 px-5 py-2.5 text-sm text-amber-900" data-tl-low>
			<?= $status['Habis'] ? '<b>'.$status['Habis'].' habis</b>' : '' ?><?= $status['Habis'] && $status['Menipis'] ? ' · ' : '' ?><?= $status['Menipis'] ? '<b>'.$status['Menipis'].' menipis</b>' : '' ?>
			— tersedia di bawah batas minimum.
		</p>
	<?php endif; ?>
	<?php if ( ! $shown): ?>
		<?= empty_state('Belum ada '.$jenis.' aktif', 'Tambahkan produk di Data Master → Produk.', 'cube') ?>
	<?php else: ?>
		<div class="<?= UI_TABLE_WRAP ?>" tabindex="0" role="region" aria-label="Stok <?= $jenis ?> di TL">
			<table data-cards class="min-w-full text-sm" data-tl-stock>
				<thead class="bg-paper">
					<tr class="border-b border-line-200">
						<th scope="col" data-card="title" class="<?= UI_TH ?>">Produk</th>
						<th scope="col" class="<?= UI_TH ?> text-right">On Hand</th>
						<th scope="col" class="<?= UI_TH ?> text-right">On Reserve</th>
						<th scope="col" class="<?= UI_TH ?> text-right">On Delivery</th>
						<th scope="col" class="<?= UI_TH ?> text-right">On Available</th>
						<th scope="col" class="<?= UI_TH ?>">Status</th>
					</tr>
				</thead>
				<tbody class="divide-y divide-line-100">
					<?php foreach ($shown as $p): ?>
						<tr data-tl-item="<?= $p['id'] ?>" data-status="<?= $p['status'] ?>">
							<td class="<?= UI_TD ?>">
								<span class="block font-medium text-ink-900"><?= html_escape(nama_ringkas($p['nama_produk'])) ?></span>
								<span class="block text-xs text-ink-600"><span class="font-mono"><?= html_escape($p['kode_barang']) ?></span> · min. <?= $p['min'] ?></span>
							</td>
							<td class="<?= $num ?> text-ink-700" data-col="on_hand"><?= angka($p['on_hand']) ?></td>
							<td class="<?= $num ?> text-ink-700" data-col="reserved"><?= angka($p['reserved']) ?></td>
							<td class="<?= $num ?> text-ink-700" data-col="delivery"><?= angka($p['delivery']) ?></td>
							<td class="<?= $num ?> font-semibold text-ink-900" data-col="available"><?= angka($p['available']) ?> <span class="text-xs font-normal text-ink-600"><?= html_escape($p['satuan']) ?></span></td>
							<td class="<?= UI_TD ?>"><?= $p['tercatat'] ? status_badge($p['status']) : '<span class="text-xs text-ink-600">Belum diisi</span>' ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
	<?php endif; ?>
	<p class="border-t border-line-200 px-5 py-3 text-xs text-ink-600"><em>On Hand</em> = barang fisik di TL. <em>On Reserve</em> = dipesan surat BA yang
		belum dialokasikan. <em>On Delivery</em> = dikirim PE, belum dikonfirmasi TL. <em>On Available</em> = On Hand − On Reserve, yang bisa diminta BA.</p>
</section>

<section class="<?= UI_CARD ?>" aria-labelledby="tl-riwayat" data-tl-moves>
	<h2 id="tl-riwayat" class="border-b border-line-200 px-5 py-3 text-base font-semibold text-ink-900">Riwayat stok</h2>
	<?php if ( ! $moves): ?>
		<p class="px-5 py-6 text-sm text-ink-600">Belum ada perubahan stok.</p>
	<?php else: ?>
		<ul class="divide-y divide-line-100">
			<?php foreach ($moves as $m): $in = (int) $m['jumlah'] > 0; ?>
				<li class="flex items-start justify-between gap-4 px-5 py-3" data-tl-move>
					<div class="min-w-0">
						<p class="font-medium text-ink-900"><?= html_escape(nama_ringkas($m['nama_produk'])) ?></p>
						<p class="text-sm text-ink-600"><?= html_escape($m['jenis']) ?><?= $m['oleh_nama'] ? ' · '.html_escape($m['oleh_nama']) : '' ?> · <?= tanggal_indo($m['pada'], 'short').', '.jam($m['pada']) ?></p>
						<?php if ($m['catatan']): ?><p class="mt-0.5 text-sm text-ink-700"><?= html_escape($m['catatan']) ?></p><?php endif; ?>
					</div>
					<p class="shrink-0 text-right tabular">
						<span class="block font-semibold <?= $in ? 'text-brand-mint-800' : 'text-accent-strong' ?>"><?= ($in ? '+' : '−').angka(abs((int) $m['jumlah'])) ?></span>
						<span class="block text-xs text-ink-600">saldo <?= angka($m['saldo']) ?></span>
					</p>
				</li>
			<?php endforeach; ?>
		</ul>
	<?php endif; ?>
</section>
