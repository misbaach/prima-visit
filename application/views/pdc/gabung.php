<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Pelanggan ganda Primaderma Center (Pdc_gabung::index, migrasi 079; revisi UI 17 Des 2026). Variabel: $tab (kandidat | riwayat),
 * $q (cari kandidat), $groups (Customer_merge_model::candidates — nama sama & nomor HP mirip, paling mungkin dulu), $rows (history),
 * $can_undo (Admin / Admin PDC); tombol Tambah pasangan (keputusan 20 Des 2026) → Pdc_gabung::tambah,
 * $page_no, $pages, $per_page, $total
 */
$day  = function ($date) { return $date ? tanggal_indo($date, 'short').' '.date('Y', strtotime($date)) : ''; };
$chip = function ($gap) {
	$pink = 'border-brand-pink-300 bg-brand-pink-100 text-brand-pink-800';
	if ($gap === 0) return array('Nomor HP sama', $pink);
	if ($gap !== NULL && $gap <= 2) return array('Nomor mirip, beda '.$gap.' digit', $pink);
	return array('Hanya nama sama', 'border-line-300 bg-line-100 text-ink-700');
};
?>

<?= page_header('Pelanggan ganda', 'Gabungkan data milik orang yang sama. Kandidat paling mungkin ada di atas.',
	'<a href="'.site_url('pdc/gabung/tambah').'" class="'.UI_BTN_PRIMARY.'" data-merge-add>'.icon('plus', 'h-4 w-4').' Tambah pasangan</a>') ?>

<nav class="mb-6 flex gap-6 overflow-x-auto border-b border-line-200 px-1 text-sm font-medium" aria-label="Pelanggan ganda" data-merge-tabs>
	<?php foreach (Pdc_gabung::TABS as $kode => $label): $on = $tab === $kode; ?>
		<a href="<?= site_url('pdc/gabung').($kode === 'kandidat' ? '' : '?tab='.$kode) ?>" <?= $on ? 'aria-current="page"' : '' ?> data-merge-tab="<?= $kode ?>"
			class="-mb-px flex min-h-11 items-center whitespace-nowrap border-b-2 transition-colors <?= $on ? 'border-accent font-semibold text-accent-strong' : 'border-transparent text-ink-600 hover:border-line-300 hover:text-ink-900' ?>"><?= $label ?></a>
	<?php endforeach; ?>
</nav>

<?php if ($tab === 'kandidat'): ?>
	<form method="get" action="<?= site_url('pdc/gabung') ?>" role="search" class="mb-5 max-w-xl" data-merge-filter>
		<label for="merge-q" class="<?= UI_LABEL ?>">Cari nama, kode, atau nomor HP</label>
		<div class="mt-1.5 flex items-center gap-3">
			<div class="relative min-w-0 flex-1">
				<?= icon('search', 'pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-ink-500') ?>
				<input type="search" id="merge-q" name="q" value="<?= html_escape($q) ?>" class="<?= UI_FILTER ?> pl-9" autocomplete="off">
			</div>
			<?php if ($q !== ''): ?><a href="<?= site_url('pdc/gabung') ?>" class="<?= UI_LINK ?> shrink-0">Hapus</a><?php endif; ?>
		</div>
	</form>
	<?php if ( ! $groups): ?>
		<section class="<?= UI_CARD ?>"><?= $q !== ''
			? empty_state('Tidak ada kandidat yang cocok', 'Tidak ada kandidat yang memuat "'.$q.'". Pasangan lain bisa ditambahkan lewat tombol Tambah pasangan.', 'search')
			: empty_state('Tidak ada kandidat', 'Tidak ada nama sama atau nomor HP mirip. Pasangan lain bisa ditambahkan lewat tombol Tambah pasangan.', 'check-circle') ?></section>
	<?php endif; ?>
	<div class="space-y-4">
		<?php foreach ($groups as $g): $first = $g['anggota'][0]; list($chip_text, $chip_class) = $chip($g['gap']); ?>
			<section class="<?= UI_CARD ?>" data-merge-group="<?= $g['kunci'] ?>">
				<div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-1 border-b border-line-200 px-5 py-3">
					<div class="flex min-w-0 flex-wrap items-center gap-x-3 gap-y-1">
						<h2 class="min-w-0 break-words text-base font-semibold text-ink-900"><?= html_escape($g['nama']) ?></h2>
						<span class="inline-flex items-center whitespace-nowrap rounded-full border px-2 py-0.5 text-xs font-medium <?= $chip_class ?>" data-merge-chip><?= $chip_text ?></span>
						<?php if ($g['jenis'] === 'hp'): ?><span class="inline-flex items-center whitespace-nowrap rounded-full border border-line-300 bg-line-100 px-2 py-0.5 text-xs font-medium text-ink-700" data-merge-kind="hp">Nama berbeda</span><?php endif; ?>
					</div>
					<button type="button" class="inline-flex min-h-11 items-center text-sm text-ink-700 underline underline-offset-4 transition-colors hover:text-ink-900 mouse:lg:min-h-9"
						data-confirm-title="Bukan orang yang sama?" data-confirm="Kelompok ini disembunyikan dari kandidat. Muncul lagi bila anggotanya bertambah."
						data-confirm-ok="Sembunyikan" data-confirm-tone="primary" data-confirm-url="pdc/gabung/lewati"
						data-confirm-data="<?= json_attr(array('kunci' => $g['kunci'], 'nama' => $g['nama'])) ?>" data-merge-skip>Bukan orang yang sama</button>
				</div>
				<ul class="divide-y divide-line-100">
					<?php foreach ($g['anggota'] as $i => $m): $last = $m['terakhir'] ?: $m['terakhir_datang']; ?>
						<li class="flex items-center justify-between gap-4 px-5 py-3 text-sm" data-merge-member="<?= (int) $m['id'] ?>">
							<div class="grid min-w-0 flex-1 gap-x-6 gap-y-0.5 sm:grid-cols-[12rem_9rem_minmax(0,1fr)] sm:items-center">
								<a href="<?= site_url('customer/lihat/'.$m['id']) ?>" class="break-words tabular font-semibold text-ink-900 hover:text-accent-strong"><?= html_escape((string) $m['kode']) ?></a>
								<span class="tabular text-ink-700"><?= format_hp($m['no_hp']) ?: '—' ?></span>
								<span class="text-ink-600"><?= angka($m['transaksi']) ?> transaksi<?= $last ? ', terakhir '.$day($last) : '' ?><?= $m['retail'] ? ' · <span class="font-medium text-ink-800">ada riwayat retail</span>' : '' ?></span>
							</div>
							<?php if ($i === 0): ?>
								<span class="shrink-0 text-xs text-ink-600" data-merge-ref>Data acuan</span>
							<?php else: ?>
								<a href="<?= site_url('pdc/gabung/banding/'.$first['id'].'/'.$m['id']) ?>" class="<?= UI_BTN_ACCENT_OUTLINE ?> shrink-0" data-merge-compare>Bandingkan</a>
							<?php endif; ?>
						</li>
					<?php endforeach; ?>
				</ul>
			</section>
		<?php endforeach; ?>
	</div>
	<?php if ($groups): ?>
		<p class="mt-4 text-xs text-ink-600">Kandidat = nama sama persis, atau nomor HP yang hanya beda satu digit (salah ketik, kurang/lebih satu angka). Belum tentu orang yang sama: bandingkan nomor, riwayat belanja, dan tanyakan langsung bila ragu.</p>
	<?php endif; ?>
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
									<a href="<?= site_url('customer/lihat/'.$r['utama_id']) ?>" class="font-medium text-ink-900 hover:text-accent-strong"><?= html_escape($r['utama_nama']) ?></a>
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
