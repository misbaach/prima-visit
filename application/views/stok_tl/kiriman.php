<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Kiriman TL (Kiriman_tl::index, migrasi 125): kiriman sample & tester PE → Team Leader, terbaru di atas, tab status + Selisih (kurang /
 * rusak menunggu keputusan Admin). Variabel: $rows, $counts, $leaders, $tl (0 = semua, -1 = TL nonaktif), $status, $can_send.
 */
$tabs    = array('' => 'Semua', Tl_shipment_model::SENT => 'Dalam perjalanan', 'selisih' => 'Selisih', Tl_shipment_model::RECEIVED => 'Diterima',
	Tl_shipment_model::CANCELLED => 'Dibatalkan');
$counts += array('' => $counts[Tl_shipment_model::SENT] + $counts[Tl_shipment_model::RECEIVED] + $counts[Tl_shipment_model::CANCELLED]);
$link    = function ($s) use ($tl) { return site_url('stok-tl/kiriman').'?'.http_build_query(array_filter(array('tl' => max(0, $tl), 'status' => $s))); };
$actions = $can_send ? '<a href="'.site_url('stok-tl/kiriman/baru').($tl > 0 ? '?tl='.$tl : '').'" class="'.UI_BTN_PRIMARY.'" data-kiriman-baru>'
	.icon('plus', 'h-4 w-4').' Catat kiriman</a>' : '';
$tab     = '-mb-px flex min-h-12 shrink-0 items-center gap-1.5 whitespace-nowrap border-b-2 px-3 transition-colors sm:px-5';
?>

<?= page_header('Kiriman TL', 'Sample & tester yang dikirim PE ke Team Leader. Stok TL bertambah setelah TL mengonfirmasi barang sampai.', $actions) ?>

<?php if (count($leaders) > 1): ?>
	<form method="get" action="<?= site_url('stok-tl/kiriman') ?>" class="mb-6 flex flex-col gap-2 sm:flex-row sm:items-center sm:gap-3">
		<label for="kiriman-tl" class="text-sm font-medium text-ink-700">Team Leader</label>
		<select id="kiriman-tl" name="tl" class="<?= UI_FILTER ?> sm:!w-80" data-autosubmit>
			<option value="">Semua Team Leader</option>
			<?php foreach ($leaders as $l): ?><option value="<?= $l['id'] ?>" <?= $l['id'] === $tl ? 'selected' : '' ?>><?= html_escape($l['nama_lengkap']) ?></option><?php endforeach; ?>
		</select>
		<?php if ($status !== ''): ?><input type="hidden" name="status" value="<?= html_escape($status) ?>"><?php endif; ?>
	</form>
<?php endif; ?>

<section class="<?= UI_CARD ?>" aria-label="Daftar kiriman">
	<nav class="scrollbar-thin flex overflow-x-auto border-b border-line-200 px-2" aria-label="Status kiriman">
		<?php foreach ($tabs as $s => $label): $on = $s === $status; ?>
			<a href="<?= $link($s) ?>" class="<?= $tab ?> <?= $on ? 'border-accent font-semibold text-accent-strong' : 'border-transparent text-ink-600 hover:border-line-300 hover:text-ink-900' ?>"
				<?= $on ? 'aria-current="page"' : '' ?> data-kiriman-tab="<?= $s ?: 'semua' ?>"><?= $label ?> <span class="font-normal tabular text-ink-600"><?= $counts[$s] ?></span></a>
		<?php endforeach; ?>
	</nav>
	<?php if ( ! $rows): ?>
		<?= empty_state('Belum ada kiriman', $can_send ? 'Catat kiriman sample & tester ke Team Leader lewat tombol Catat kiriman.' : 'Kiriman dari PE akan tampil di sini.', 'truck') ?>
	<?php else: ?>
		<div class="<?= UI_TABLE_WRAP ?>" tabindex="0" role="region" aria-label="Tabel kiriman">
			<table data-cards class="min-w-full text-sm" data-kiriman-list>
				<thead class="bg-paper">
					<tr class="border-b border-line-200">
						<th scope="col" data-card="title" class="<?= UI_TH ?>">Kiriman</th>
						<th scope="col" class="<?= UI_TH ?>">Team Leader</th>
						<th scope="col" class="<?= UI_TH ?> text-right">Isi</th>
						<th scope="col" class="<?= UI_TH ?>">Dikirim oleh</th>
						<th scope="col" class="<?= UI_TH ?>">Status</th>
					</tr>
				</thead>
				<tbody class="divide-y divide-line-100">
					<?php foreach ($rows as $r): ?>
						<tr data-kiriman="<?= $r['id'] ?>">
							<td class="<?= UI_TD ?>">
								<a href="<?= site_url('stok-tl/kiriman/lihat/'.$r['id']) ?>" class="font-medium text-accent-strong hover:underline"><?= Tl_shipment_model::number($r['id']) ?></a>
								<span class="block text-xs text-ink-600"><?= tanggal_indo($r['dikirim_pada'], 'short').', '.jam($r['dikirim_pada']) ?></span>
							</td>
							<td class="<?= UI_TD ?> text-ink-800"><?= html_escape($r['nama_tl']) ?></td>
							<td class="<?= UI_TD ?> whitespace-nowrap text-right tabular text-ink-800"><?= $r['produk'] ?> produk · <?= angka($r['pcs']) ?> pcs</td>
							<td class="<?= UI_TD ?> text-ink-700"><?= html_escape($r['nama_pengirim'] ?: '—') ?></td>
							<td class="<?= UI_TD ?>">
								<span class="inline-flex flex-wrap items-center gap-1.5"><?= status_badge($r['status']) ?>
								<?php if ((int) $r['selisih']): ?><?= status_badge('Menunggu') ?><span class="text-xs text-ink-600"><?= (int) $r['selisih'] ?> selisih</span><?php endif; ?></span>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<?php if (count($rows) >= Tl_shipment_model::LIMIT): ?>
			<p class="border-t border-line-200 px-5 py-3 text-xs text-ink-600"><?= Tl_shipment_model::LIMIT ?> kiriman terbaru — pilih Team Leader atau status untuk melihat yang lebih lama.</p>
		<?php endif; ?>
	<?php endif; ?>
</section>
