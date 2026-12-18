<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Pembeli tanpa nomor Primaderma Center (Pdc_tanpa_nomor::index, migrasi 077; revisi UI 17 Des 2026). Variabel: $tab (antrean |
 * diproses), $f (q, urut), $counts, $rows (Pdc_buyer_model::search), $can_unlink (Admin / Admin PDC), $total, $page_no, $pages, $per_page
 */
$day   = function ($date) { return tanggal_indo($date, 'short').' '.date('Y', strtotime($date)); };
$queue = $tab === 'antrean';
$sort  = isset(Pdc_buyer_model::SORTS[$f['urut']]) ? $f['urut'] : 'belanja';
// Tandai umum langsung dari daftar: pembeli tanpa kontak Jubelio (satu order) atau bernama "umum" di kasir
$general = function (array $r) { return $r['kunci'][0] === 'o' || stripos((string) $r['nama'], 'umum') !== FALSE; };
?>

<?= page_header('Pembeli tanpa nomor', 'Transaksi dengan nomor HP tersamar atau tidak valid. Kaitkan agar masuk ke riwayat pelanggan.') ?>

<nav class="mb-6 flex gap-6 overflow-x-auto border-b border-line-200 px-1 text-sm font-medium" aria-label="Status pembeli" data-buyer-tabs>
	<?php foreach (Pdc_buyer_model::TABS as $kode => $label): $on = $tab === $kode; ?>
		<a href="<?= site_url('pdc/tanpa-nomor').($kode === 'antrean' ? '' : '?tab='.$kode) ?>" <?= $on ? 'aria-current="page"' : '' ?> data-buyer-tab="<?= $kode ?>"
			class="-mb-px flex min-h-11 items-center gap-1 whitespace-nowrap border-b-2 transition-colors <?= $on ? 'border-accent font-semibold text-accent-strong' : 'border-transparent text-ink-600 hover:border-line-300 hover:text-ink-900' ?>"><?= $label ?>
			<span class="tabular">(<span data-buyer-tab-count><?= angka($counts[$kode]) ?></span>)</span></a>
	<?php endforeach; ?>
</nav>

<form method="get" action="<?= site_url('pdc/tanpa-nomor') ?>" class="mb-5 grid grid-cols-1 gap-4 sm:grid-cols-[minmax(0,1fr)_16rem]" data-buyer-filter>
	<?php if ( ! $queue): ?><input type="hidden" name="tab" value="diproses"><?php endif; ?>
	<div class="<?= $queue ? '' : 'sm:col-span-2' ?>">
		<label for="buyer-q" class="<?= UI_LABEL ?>">Cari nama</label>
		<input type="search" id="buyer-q" name="q" value="<?= html_escape($f['q']) ?>" placeholder="Nama di kasir" class="<?= UI_FILTER ?> mt-1.5">
	</div>
	<?php if ($queue): ?>
		<div>
			<label for="buyer-sort" class="<?= UI_LABEL ?>">Urutkan</label>
			<select id="buyer-sort" name="urut" class="<?= UI_FILTER ?> mt-1.5" data-autosubmit>
				<?php foreach (Pdc_buyer_model::SORTS as $kode => $s): ?>
					<option value="<?= $kode ?>" <?= $sort === $kode ? 'selected' : '' ?>><?= $s[0] ?></option>
				<?php endforeach; ?>
			</select>
		</div>
	<?php endif; ?>
</form>

<section class="<?= UI_CARD ?>">
	<?php if ( ! $rows): ?>
		<?= $f['q'] !== '' ? empty_state('Tidak ditemukan', 'Tidak ada pembeli bernama "'.$f['q'].'" di sini.', 'search')
			: ($queue ? empty_state('Antrean kosong', 'Semua transaksi kasir sudah punya pelanggan atau ditandai pembeli umum.', 'check-circle')
				: empty_state('Belum ada yang diproses', 'Pembeli yang dikaitkan atau ditandai umum muncul di sini.', 'users')) ?>
	<?php else: ?>
	<div class="<?= UI_TABLE_WRAP ?>">
		<table data-cards class="min-w-full divide-y divide-line-100 text-sm" data-buyer-table>
			<thead class="bg-paper">
				<tr>
					<th scope="col" data-card="title" class="<?= UI_TH ?>">Nama di kasir</th>
					<th scope="col" class="<?= UI_TH ?> text-right">Total belanja</th>
					<th scope="col" class="<?= UI_TH ?> text-right">Transaksi</th>
					<th scope="col" class="<?= UI_TH ?>">Terakhir belanja</th>
					<?php if ( ! $queue): ?><th scope="col" class="<?= UI_TH ?>">Hasil</th><?php endif; ?>
					<th scope="col" data-card="actions" class="<?= UI_TH ?>"><?= $queue ? 'Aksi' : '<span class="sr-only">Aksi</span>' ?></th>
				</tr>
			</thead>
			<tbody class="divide-y divide-line-100">
				<?php foreach ($rows as $r): $url = site_url('pdc/tanpa-nomor/kaitkan/'.$r['kunci']); ?>
					<tr data-buyer-row="<?= $r['kunci'] ?>">
						<td class="<?= UI_TD ?>">
							<?php if ($queue): ?>
								<a href="<?= $url ?>" class="font-semibold text-ink-900 hover:text-accent-strong"><?= html_escape($r['nama'] ?: 'Tanpa nama') ?></a>
							<?php else: ?>
								<span class="font-semibold text-ink-900"><?= html_escape($r['nama'] ?: 'Tanpa nama') ?></span>
							<?php endif; ?>
							<p class="text-ink-600"><?= $r['kunci'][0] === 'k' ? 'Kontak Jubelio' : 'Tanpa kontak' ?></p>
						</td>
						<td class="<?= UI_TD ?> whitespace-nowrap text-right font-semibold tabular text-ink-900" title="<?= rupiah($r['belanja']) ?>"><?= rupiah_singkat($r['belanja']) ?></td>
						<td class="<?= UI_TD ?> text-right tabular text-ink-900" data-buyer-count><?= angka($r['transaksi']) ?></td>
						<td class="<?= UI_TD ?> whitespace-nowrap text-ink-900"><?= $day($r['terakhir']) ?></td>
						<?php if ( ! $queue): ?>
							<td class="<?= UI_TD ?>" data-buyer-result="<?= html_escape((string) $r['kaitan']) ?>">
								<?php if ($r['kaitan'] === 'pelanggan' && $r['customer_id']): ?>
									<a href="<?= site_url('customer/lihat/'.$r['customer_id']) ?>" class="font-medium text-ink-900 hover:text-accent-strong"><?= html_escape($r['nama_customer']) ?></a>
								<?php else: ?>
									<span class="font-medium text-ink-900">Pembeli umum</span>
								<?php endif; ?>
								<p class="text-xs text-ink-600"><?= html_escape((string) $r['oleh'] ?: 'Pengguna terhapus') ?> · <?= $r['pada'] ? waktu_lalu($r['pada']) : '' ?></p>
							</td>
						<?php endif; ?>
						<td class="<?= UI_TD ?>">
							<div class="flex items-center gap-2">
								<?php if ($queue): ?>
									<a href="<?= $url ?>" class="<?= UI_BTN_ACCENT_OUTLINE ?>" data-buyer-open>Kaitkan</a>
									<?php if ($general($r)): ?>
										<button type="button" class="<?= UI_BTN_TEXT ?> whitespace-nowrap text-ink-600 hover:text-ink-900" data-confirm-title="Tandai pembeli umum?"
											data-confirm="<?= html_escape(($r['nama'] ?: 'Pembeli ini').' keluar dari antrean'.($r['kunci'][0] === 'k' ? ', begitu juga transaksi berikutnya dari kontak yang sama' : '').'.') ?>"
											data-confirm-ok="Tandai umum" data-confirm-tone="primary" data-confirm-url="pdc/tanpa-nomor/umum"
											data-confirm-data="<?= json_attr(array('kunci' => $r['kunci'])) ?>" data-buyer-row-general>Tandai umum</button>
									<?php endif; ?>
								<?php elseif ($can_unlink): ?>
									<button type="button" class="<?= UI_BTN_TEXT ?> text-ink-600 hover:text-ink-900" data-confirm-title="Batalkan kaitan?"
										data-confirm="Transaksi kembali ke antrean dan dikeluarkan dari belanja pelanggan. Tanggal bergabung pelanggan tidak berubah."
										data-confirm-ok="Batalkan kaitan" data-confirm-url="pdc/tanpa-nomor/batal"
										data-confirm-data="<?= json_attr(array('kunci' => $r['kunci'])) ?>" data-buyer-unlink>Batalkan</button>
								<?php endif; ?>
							</div>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	</div>
	<?php endif; ?>
	<?php $this->load->view('partials/pagination', array('page_no' => $page_no, 'pages' => $pages, 'total' => $total, 'per_page' => $per_page, 'base' => 'pdc/tanpa-nomor')); ?>
	<p class="border-t border-line-200 px-5 py-3 text-xs text-ink-600">
		Pembeli dikelompokkan per kontak Jubelio: kaitan berlaku untuk semua transaksinya, termasuk yang masuk berikutnya.
		Membatalkan kaitan hanya Admin atau Admin PDC.
	</p>
</section>
