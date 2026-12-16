<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Pelanggan ganda Primaderma Center (Pdc_gabung::index, migrasi 079). Variabel: $tab (kandidat | riwayat), $groups
 * (Customer_merge_model::candidates), $rows (history), $can_undo (Admin / Admin PDC), $page_no, $pages, $per_page, $total
 */
$day = function ($date) { return $date ? tanggal_indo($date, 'short').' '.date('Y', strtotime($date)) : '—'; };
?>

<?= page_header('Pelanggan ganda', 'Gabungkan dua data pelanggan yang sebenarnya orang yang sama, mis. karena ganti nomor HP.') ?>

<nav class="<?= UI_TABS ?> mb-4" aria-label="Pelanggan ganda" data-merge-tabs>
	<?php foreach (Pdc_gabung::TABS as $kode => $label): $on = $tab === $kode; ?>
		<a href="<?= site_url('pdc/gabung').($kode === 'kandidat' ? '' : '?tab='.$kode) ?>" class="<?= $on ? UI_TAB_ACTIVE : UI_TAB ?>"
			<?= $on ? 'aria-current="page"' : '' ?> data-merge-tab="<?= $kode ?>"><?= $label ?></a>
	<?php endforeach; ?>
</nav>

<?php if ($tab === 'kandidat'): ?>
	<?php if ( ! $groups): ?>
		<section class="<?= UI_CARD ?>"><?= empty_state('Tidak ada kandidat', 'Tidak ada nama pelanggan yang dipakai lebih dari satu data. Pelanggan lain bisa digabung dari profilnya.', 'check-circle') ?></section>
	<?php endif; ?>
	<div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
		<?php foreach ($groups as $g): $first = $g['anggota'][0]; ?>
			<section class="<?= UI_CARD ?>" data-merge-group="<?= $g['kunci'] ?>">
				<div class="flex flex-wrap items-start justify-between gap-2 border-b border-line-200 px-5 py-3">
					<div class="min-w-0">
						<h2 class="truncate text-base font-semibold text-ink-900"><?= html_escape($g['nama']) ?></h2>
						<p class="text-xs text-ink-600"><?= count($g['anggota']) ?> data dengan nama sama</p>
					</div>
					<button type="button" class="<?= UI_BTN_TEXT ?> text-ink-600 hover:text-ink-900" data-confirm-title="Bukan orang yang sama?"
						data-confirm="Kelompok ini disembunyikan dari kandidat. Muncul lagi bila ada data baru dengan nama yang sama." data-confirm-ok="Sembunyikan"
						data-confirm-tone="primary" data-confirm-url="pdc/gabung/lewati" data-confirm-data="<?= json_attr(array('kunci' => $g['kunci'], 'nama' => $g['nama'])) ?>"
						data-merge-skip>Bukan orang yang sama</button>
				</div>
				<ul class="divide-y divide-line-100">
					<?php foreach ($g['anggota'] as $i => $m): ?>
						<li class="flex flex-wrap items-center justify-between gap-3 px-5 py-3 text-sm" data-merge-member="<?= (int) $m['id'] ?>">
							<div class="min-w-0">
								<a href="<?= site_url('pdc/pelanggan/lihat/'.$m['id']) ?>" class="font-mono text-ink-900 hover:text-accent-strong"><?= html_escape((string) $m['kode']) ?></a>
								<p class="text-xs text-ink-600"><?= format_hp($m['no_hp']) ?> · <?= angka($m['transaksi']) ?> transaksi PDC · terakhir <?= $day($m['terakhir'] ?: $m['terakhir_datang']) ?><?= $m['retail'] ? ' · <span class="font-medium text-ink-800">ada riwayat retail</span>' : '' ?></p>
							</div>
							<?php if ($i > 0): ?>
								<a href="<?= site_url('pdc/gabung/banding/'.$first['id'].'/'.$m['id']) ?>" class="<?= UI_BTN ?>" data-merge-compare><?= icon('users', 'h-4 w-4') ?> Bandingkan</a>
							<?php endif; ?>
						</li>
					<?php endforeach; ?>
				</ul>
			</section>
		<?php endforeach; ?>
	</div>
	<p class="mt-4 text-xs text-ink-600">Kandidat = nama sama persis. Nama sama belum tentu orang yang sama: bandingkan nomor, riwayat belanja, dan tanyakan langsung bila ragu.</p>
<?php else: ?>
	<section class="<?= UI_CARD ?>">
		<?php if ( ! $rows): ?>
			<?= empty_state('Belum ada penggabungan', 'Pelanggan yang digabung tercatat di sini beserta siapa yang menggabungkan.', 'users') ?>
		<?php else: ?>
		<div class="<?= UI_TABLE_WRAP ?>">
			<table data-cards class="min-w-full divide-y divide-line-100 text-sm" data-merge-history>
				<thead class="bg-paper">
					<tr>
						<th scope="col" data-card="title" class="<?= UI_TH ?>">Digabung ke</th>
						<th scope="col" class="<?= UI_TH ?>">Data yang digabungkan</th>
						<th scope="col" class="<?= UI_TH ?>">Oleh</th>
						<th scope="col" data-card="actions" class="<?= UI_TH ?>"><span class="sr-only">Aksi</span></th>
					</tr>
				</thead>
				<tbody class="divide-y divide-line-100">
					<?php foreach ($rows as $r): ?>
						<tr class="align-top" data-merge-row="<?= (int) $r['id'] ?>">
							<td class="<?= UI_TD ?>">
								<?php if ($r['utama_id']): ?>
									<a href="<?= site_url('pdc/pelanggan/lihat/'.$r['utama_id']) ?>" class="font-medium text-ink-900 hover:text-accent-strong"><?= html_escape($r['utama_nama']) ?></a>
									<p class="font-mono text-xs text-ink-600"><?= html_escape((string) $r['utama_kode']) ?></p>
								<?php else: ?><span class="text-ink-600">Sudah digabung lagi</span><?php endif; ?>
							</td>
							<td class="<?= UI_TD ?>">
								<span class="text-ink-900"><?= html_escape($r['ganda_nama']) ?></span>
								<p class="text-xs text-ink-600"><span class="font-mono"><?= html_escape((string) $r['ganda_kode']) ?></span> · <?= format_hp($r['ganda_hp']) ?></p>
							</td>
							<td class="<?= UI_TD ?>">
								<span class="text-ink-900"><?= html_escape($r['oleh'] ?: 'Pengguna terhapus') ?></span>
								<p class="text-xs text-ink-600"><?= waktu_lalu($r['pada']) ?></p>
								<?php if ($r['dibatalkan_pada']): ?>
									<p class="mt-1 text-xs font-medium text-brand-pink-800" data-merge-undone>Dibatalkan <?= html_escape($r['dibatalkan_oleh'] ?: '') ?> · <?= waktu_lalu($r['dibatalkan_pada']) ?></p>
								<?php endif; ?>
							</td>
							<td class="<?= UI_TD ?> text-right">
								<?php if ($can_undo && ! $r['dibatalkan_pada'] && $r['utama_id']): ?>
									<button type="button" class="<?= UI_BTN_TEXT ?> text-ink-600 hover:text-ink-900" data-confirm-title="Batalkan penggabungan?"
										data-confirm="<?= html_escape($r['ganda_nama']) ?> kembali sebagai pelanggan sendiri beserta belanja, catatan, dan follow up-nya. Ditolak bila sudah ada belanja baru setelah digabung."
										data-confirm-ok="Batalkan" data-confirm-url="pdc/gabung/batal" data-confirm-data="<?= json_attr(array('id' => (int) $r['id'])) ?>" data-merge-undo>Batalkan</button>
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<?php $this->load->view('partials/pagination', array('page_no' => $page_no, 'pages' => $pages, 'total' => $total, 'per_page' => $per_page, 'base' => 'pdc/gabung')); ?>
		<?php endif; ?>
	</section>
<?php endif; ?>
