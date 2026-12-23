<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Data Customer — daftar Pembeli Primaderma Center (Customer::_pdc_index; dulu /pdc/pelanggan, migrasi 074; digabung 16 Des 2026).
 * Variabel: $f (q, segmen, kurang — migrasi 077), $counts (Pdc_customer_model::segment_counts), $rows (Pdc_customer_model::search),
 * $total, $page_no, $pages, $per_page, $lists (pilihan daftar), $can_create (tombol Tambah customer, izin customer.create).
 * Customer PDC yang belum belanja di kasir (Analisis Kulit PDC, Tambah customer) tampil dengan segmen "Belum belanja" (23 Des 2026).
 */
$link = function ($segmen, array $over = array()) use ($f) {
	$q = array_filter($over + array('q' => $f['q'], 'segmen' => $segmen, 'kurang' => $f['kurang']), 'strlen');
	return site_url('customer').'?'.http_build_query(array('daftar' => 'pdc') + $q);
};
$tabs = array('' => array('Semua', 'Pembeli kasir bernomor HP + customer yang pernah tercatat di PDC')) + Pdc_customer_model::SEGMENTS;
$label = function ($kode) { return isset(Pdc_customer_model::SEGMENTS[$kode]) ? Pdc_customer_model::SEGMENTS[$kode][0] : ''; };
$ago  = function ($date) {
	$d = (int) ((strtotime(date('Y-m-d')) - strtotime(substr($date, 0, 10))) / 86400);
	return $d === 0 ? 'hari ini' : ($d === 1 ? 'kemarin' : angka($d).' hari lalu');
};
?>

<?= page_header('Data Customer', 'Pelanggan Primaderma Center: pembeli kasir (Jubelio) dikelompokkan menurut kebiasaan belanjanya, ditambah customer yang baru analisis kulit atau ditambahkan.',
	$can_create ? '<a href="'.site_url('customer/tambah').'" class="'.UI_BTN_PRIMARY.'" data-customer-add>'.icon('plus', 'h-4 w-4').' Tambah customer</a>' : '') ?>
<?php $this->load->view('customer/_daftar', array('lists' => $lists, 'on' => 'pdc')); ?>

<!-- Segmen (sekaligus filter) -->
<nav class="<?= UI_TABS ?> mb-4" aria-label="Segmen pelanggan" data-pdc-segments>
	<?php foreach ($tabs as $kode => $t): $on = $f['segmen'] === $kode; ?>
		<a href="<?= $link($kode) ?>" class="<?= $on ? UI_TAB_ACTIVE : UI_TAB ?>" title="<?= html_escape($t[1]) ?>" <?= $on ? 'aria-current="true"' : '' ?>
			data-pdc-segment="<?= $kode ?: 'semua' ?>"><?= $t[0] ?>
			<span class="rounded bg-line-100 px-1.5 text-xs font-medium tabular text-ink-700" data-pdc-segment-count><?= angka($counts[$kode]) ?></span></a>
	<?php endforeach; ?>
</nav>

<section class="<?= UI_CARD ?>">
	<form method="get" action="<?= site_url('customer') ?>" class="flex flex-wrap gap-2 border-b border-line-200 p-4" data-pdc-customer-search>
		<input type="hidden" name="daftar" value="pdc">
		<?php if ($f['segmen']): ?><input type="hidden" name="segmen" value="<?= html_escape($f['segmen']) ?>"><?php endif; ?>
		<?php if ($f['kurang']): ?><input type="hidden" name="kurang" value="1"><?php endif; ?>
		<div class="relative min-w-0 flex-1 basis-64">
			<span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-ink-500"><?= icon('search', 'h-4 w-4') ?></span>
			<input type="search" name="q" value="<?= html_escape($f['q']) ?>" placeholder="Cari nama, no. HP, atau kode customer…" class="<?= UI_FILTER ?> pl-9" aria-label="Cari pelanggan">
		</div>
		<button type="submit" class="<?= UI_BTN_PRIMARY ?>"><?= icon('search', 'h-4 w-4') ?> Cari</button>
		<?php if ($f['q']): ?><a href="<?= $link($f['segmen'], array('q' => '')) ?>" class="<?= UI_BTN ?>">Hapus pencarian</a><?php endif; ?>
		<a href="<?= $link($f['segmen'], array('kurang' => $f['kurang'] ? '' : '1')) ?>" class="<?= UI_BTN ?> <?= $f['kurang'] ? 'border-accent bg-accent-soft text-accent-strong' : '' ?>"
			<?= $f['kurang'] ? 'aria-pressed="true"' : 'aria-pressed="false"' ?> role="button" data-pdc-incomplete-filter
			title="Tanggal lahir, gender, atau persetujuan WhatsApp belum tercatat"><?= icon('filter', 'h-4 w-4') ?> Data belum lengkap</a>
	</form>

	<?php if ( ! $rows): ?>
		<?= empty_state('Tidak ada pelanggan', $f['q'] || $f['segmen'] || $f['kurang'] ? 'Coba ubah pencarian atau pilih segmen lain.' : 'Pelanggan muncul setelah belanja di kasir, analisis kulit di PDC, atau ditambahkan lewat "Tambah customer".', 'users') ?>
	<?php else: ?>
	<div class="<?= UI_TABLE_WRAP ?>">
		<table data-cards class="min-w-full divide-y divide-line-100 text-sm" data-pdc-customer-table>
			<thead class="bg-paper">
				<tr>
					<th scope="col" data-card="title" class="<?= UI_TH ?>">Pelanggan</th>
					<th scope="col" class="<?= UI_TH ?>">Segmen</th>
					<th scope="col" class="<?= UI_TH ?> text-right">Belanja</th>
					<th scope="col" class="<?= UI_TH ?>">Terakhir belanja</th>
					<th scope="col" class="<?= UI_TH ?>">Kontak</th>
					<th scope="col" data-card="actions" class="<?= UI_TH ?>"><span class="sr-only">Aksi</span></th>
				</tr>
			</thead>
			<tbody class="divide-y divide-line-100">
				<?php foreach ($rows as $c): $url = site_url('customer/lihat/'.$c['id']); ?>
					<tr class="hover:bg-paper" data-pdc-customer-row="<?= $c['id'] ?>">
						<td class="<?= UI_TD ?> whitespace-nowrap">
							<a href="<?= $url ?>" class="font-medium text-ink-900 hover:text-accent-strong"><?= html_escape($c['nama_customer']) ?></a>
							<p class="text-xs text-ink-600"><span class="font-mono tabular"><?= html_escape($c['kode']) ?></span> · <?= format_hp($c['no_hp']) ?></p>
						</td>
						<td class="<?= UI_TD ?>" data-pdc-customer-segment="<?= $c['segmen'] ?>"><?= status_badge($label($c['segmen'])) ?></td>
						<?php if ($c['terakhir'] === NULL): ?>
						<td class="<?= UI_TD ?> whitespace-nowrap text-right tabular text-ink-500">—</td>
						<td class="<?= UI_TD ?> min-w-[8rem]" data-pdc-customer-visit>
							<p class="text-ink-900">Datang <?= tanggal_indo($c['datang'], 'short') ?> <?= date('Y', strtotime($c['datang'])) ?></p>
							<p class="text-xs text-ink-600">Belum belanja · <?= $ago($c['datang']) ?></p>
						</td>
						<?php else: ?>
						<td class="<?= UI_TD ?> whitespace-nowrap text-right tabular" title="<?= rupiah($c['belanja']) ?> · <?= angka($c['transaksi']) ?> transaksi">
							<p class="text-ink-900"><?= rupiah_singkat($c['belanja']) ?></p>
							<p class="text-xs text-ink-600" data-pdc-customer-days><?= angka($c['hari']) ?> hari belanja</p>
						</td>
						<td class="<?= UI_TD ?> min-w-[8rem]">
							<p class="text-ink-900"><?= tanggal_indo($c['terakhir'], 'short') ?> <?= date('Y', strtotime($c['terakhir'])) ?></p>
							<p class="text-xs text-ink-600"><?= $ago($c['terakhir']) ?></p>
						</td>
						<?php endif; ?>
						<td class="<?= UI_TD ?> whitespace-nowrap text-xs" data-pdc-customer-contact>
							<?php if ($c['jangan_hubungi_pada']): ?>
								<span class="inline-flex items-center gap-1 font-semibold text-brand-pink-800"><?= icon('x-circle', 'h-4 w-4') ?> Jangan dihubungi</span>
							<?php elseif ($c['wa_setuju_pada']): ?>
								<span class="inline-flex items-center gap-1 font-medium text-brand-mint-800"><?= icon('chat', 'h-4 w-4') ?> Setuju WA</span>
							<?php else: ?>
								<span class="text-ink-500">—</span>
							<?php endif; ?>
						</td>
						<td class="<?= UI_TD ?> text-right"><a href="<?= $url ?>" class="<?= UI_BTN ?> py-1.5"><?= icon('eye', 'h-4 w-4') ?> Profil</a></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	</div>
	<?php endif; ?>

	<?php $this->load->view('partials/pagination', array('page_no' => $page_no, 'pages' => $pages, 'total' => $total, 'per_page' => $per_page, 'base' => 'customer')); ?>
	<p class="border-t border-line-200 px-5 py-3 text-xs text-ink-600" data-pdc-segment-help>
		Segmen dari belanja kasir: <strong class="font-medium text-ink-700">Setia</strong> ≥ 3 hari belanja,
		<strong class="font-medium text-ink-700">Potensial</strong> 2 hari, <strong class="font-medium text-ink-700">Baru</strong> sekali — ketiganya belanja terakhir ≤ <?= Rfm_segment::ACTIVE_DAYS ?> hari.
		Lalu <strong class="font-medium text-ink-700">Perlu perhatian</strong> <?= Rfm_segment::ACTIVE_DAYS + 1 ?>–<?= Rfm_segment::WATCH_DAYS ?> hari,
		<strong class="font-medium text-ink-700">Hampir hilang</strong> <?= Rfm_segment::WATCH_DAYS + 1 ?>–<?= Rfm_segment::LOSING_DAYS ?> hari,
		<strong class="font-medium text-ink-700">Tidak aktif</strong> &gt; <?= Rfm_segment::LOSING_DAYS ?> hari tidak belanja. Beberapa transaksi di hari yang sama dihitung satu hari belanja.
		<strong class="font-medium text-ink-700">Belum belanja</strong>: sudah analisis kulit di PDC atau ditambahkan, tapi belum belanja di kasir.
	</p>
</section>
