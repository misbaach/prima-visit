<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Profil Pembeli Online PDC (Pdc_online::lihat, migrasi 110 & 113). Variabel: $b (Online_profile_model::find), $orders (+ items;
 * tersaring $barang bila dipilih), $top (semua barang pembeli, paling sering dulu), $months (Online_profile_model::monthly), $cycle
 * (Online_buyer_model::cycle: jarak, status, borong, tanda_reseller), $q & $candidates (cari customer untuk ditautkan —
 * Pdc_buyer_model::candidates). Tautkan / lepas memakai tombol konfirmasi umum (data-confirm-url, assets/js/app.js).
 */
$name  = Online_profile_model::name($b);
$day   = function ($t) { return tanggal_indo($t, 'short').' '.date('Y', strtotime($t)); };
$self  = site_url('pdc/online/'.$b['id']);
$n     = (int) $b['jumlah_pesanan'];
$gap   = $cycle['jarak'] === NULL ? NULL : (int) $cycle['jarak'];
$month = NULL;
$sub   = Online_buyer_filter::PLATFORMS[$b['platform']].' · ID pembeli '.$b['buyer_id']
	.($b['pesanan_pertama'] ? ' · pembeli sejak '.$day($b['pesanan_pertama']) : '');
?>

<?= page_header($name, $sub) ?>

<?php $this->load->view('pdc/_online_perkiraan', array('b' => $b, 'name' => $name, 'gap' => $gap, 'status' => $cycle['status'],
	'top' => $top, 'day' => $day)); ?>

<?php $this->load->view('customer/_stat_strip', array('attr' => 'data-online-profile-stats', 'stats' => array(
	array('Total belanja', rupiah($b['total_belanja']), 'data-online-profile-total', 'nilai barang, tanpa ongkir'),
	array('Pesanan', angka($n).' kali', '', $b['pesanan_terakhir'] ? 'terakhir '.$day($b['pesanan_terakhir']) : ''),
	array('Rata-rata', $n ? rupiah((int) round($b['total_belanja'] / $n)) : '—', '', 'per pesanan'),
	array('Biasanya belanja', $gap !== NULL ? 'Tiap ±'.angka($gap).' hari' : '—', 'data-online-profile-gap',
		$gap !== NULL ? 'jarak rata-rata antarbelanja' : 'perlu belanja di ≥ 2 hari berbeda'),
))); ?>

<div class="grid grid-cols-1 gap-6 lg:grid-cols-3 lg:items-start">
	<div class="min-w-0 space-y-6 lg:col-span-2">
	<?php $this->load->view('pdc/_online_bulanan', array('months' => $months)); ?>
	<section class="<?= UI_CARD ?> overflow-hidden" aria-labelledby="online-orders-title" data-online-profile-orders>
		<div class="flex flex-wrap items-end justify-between gap-3 px-5 py-4">
			<div>
				<h2 id="online-orders-title" class="text-base font-semibold text-ink-900">Riwayat belanja</h2>
				<p class="text-sm text-ink-600">Pesanan selesai di Shopee &amp; Tokopedia. Ketuk untuk melihat barangnya.</p>
			</div>
			<?php if (count($top) > 1): ?>
				<form method="get" action="<?= $self ?>" class="w-full sm:w-64" data-online-profile-filter>
					<label class="block text-sm"><span class="<?= UI_LABEL ?>">Produk</span>
						<select name="barang" class="<?= UI_FILTER ?> mt-1.5" data-autosubmit>
							<option value="">Semua produk</option>
							<?php foreach ($top as $t): ?><option value="<?= html_escape($t['kode_barang']) ?>" <?= $t['kode_barang'] === $barang ? 'selected' : '' ?>><?= html_escape(nama_ringkas((string) ($t['nama'] ?: $t['kode_barang']))) ?> (<?= angka($t['pesanan']) ?>×)</option><?php endforeach; ?>
						</select></label>
					<noscript><button type="submit" class="<?= UI_BTN ?> mt-2">Saring</button></noscript>
				</form>
			<?php endif; ?>
		</div>
		<?php if ( ! $orders): ?>
			<div class="border-t border-line-200"><?= empty_state('Belum ada pesanan', 'Pesanan pembeli ini belum tersinkron.', 'bag') ?></div>
		<?php endif; ?>
		<?php foreach ($orders as $o): $m = tanggal_indo($o['tanggal'], 'bulan'); ?>
			<?php if ($m !== $month): $month = $m; ?>
				<h3 class="border-t border-line-200 bg-paper px-5 py-2 text-sm font-semibold text-ink-700"><?= $m ?></h3>
			<?php endif; ?>
			<details class="group border-t border-line-100" data-online-profile-order="<?= html_escape($o['salesorder_no']) ?>">
				<summary class="flex min-h-11 cursor-pointer list-none items-center justify-between gap-3 px-5 py-3 text-sm hover:bg-paper [&::-webkit-details-marker]:hidden">
					<span class="flex min-w-0 items-center gap-2">
						<span class="text-ink-500 transition-transform group-open:rotate-90"><?= icon('chevron-right', 'h-4 w-4') ?></span>
						<span class="font-semibold text-ink-900"><?= $day($o['tanggal']) ?></span>
						<span class="truncate text-ink-600"><?= angka(count($o['items'])) ?> produk · <?= html_escape($o['toko']) ?></span>
					</span>
					<span class="shrink-0 font-semibold tabular text-ink-900"><?= rupiah($o['nilai_barang']) ?></span>
				</summary>
				<div class="px-5 pb-4 pl-11 pt-1">
					<p class="text-xs text-ink-600">Pukul <?= date('H.i', strtotime($o['tanggal'])) ?>, pesanan <?= html_escape($o['salesorder_no']) ?>
						<?= $o['kurir'] ? ' · '.html_escape($o['kurir']) : '' ?><?= $o['cod'] ? ' · COD' : '' ?>
						· ongkir <?= rupiah($o['ongkir']) ?><?= $o['kota'] ? ' · dikirim ke '.html_escape(trim($o['kecamatan'].', '.$o['kota'], ', ')) : '' ?></p>
					<?php if ($o['items']): ?>
						<ul class="mt-2 divide-y divide-line-100 rounded-md ring-1 ring-line-200">
							<?php foreach ($o['items'] as $it): ?>
								<li class="flex items-baseline justify-between gap-3 px-4 py-2.5 text-sm" title="<?= html_escape($it['kode_barang']) ?>">
									<span class="min-w-0 text-ink-900"><?= (float) $it['qty'] ? angka((float) $it['qty']).'× ' : '' ?><?= html_escape($it['nama_barang'] ?: $it['kode_barang']) ?></span>
									<span class="shrink-0 tabular text-ink-700"><?= rupiah($it['jumlah']) ?></span>
								</li>
							<?php endforeach; ?>
						</ul>
					<?php endif; ?>
				</div>
			</details>
		<?php endforeach; ?>
	</section>
	</div>

	<div class="space-y-6">
		<?php $this->load->view('pdc/_online_reseller', array('b' => $b, 'borong' => (int) $cycle['borong'], 'day' => $day)); ?>
		<?php $this->load->view('pdc/_online_tautan', array('b' => $b, 'name' => $name, 'q' => $q, 'candidates' => $candidates, 'self' => $self, 'day' => $day)); ?>

		<section class="<?= UI_CARD ?> p-5" aria-labelledby="online-domicile-title" data-online-profile-domicile>
			<h2 id="online-domicile-title" class="text-base font-semibold text-ink-900">Domisili</h2>
			<p class="mb-3 text-sm text-ink-600">Dari alamat kirim pesanan terakhir.</p>
			<?php if ($b['kota'] || $b['provinsi']): ?>
				<dl class="space-y-2 text-sm">
					<?php foreach (array('kecamatan' => 'Kecamatan', 'kota' => 'Kota / kabupaten', 'provinsi' => 'Provinsi') as $k => $text): if ( ! $b[$k]) continue; ?>
						<div class="flex justify-between gap-3"><dt class="text-ink-600"><?= $text ?></dt><dd class="text-right font-medium text-ink-900"><?= html_escape($b[$k]) ?></dd></div>
					<?php endforeach; ?>
				</dl>
				<?php if ( ! $b['kabupaten_kode']): ?><p class="mt-3 <?= UI_HELP ?>">Nama wilayah tidak dikenali di daftar wilayah — tampil sesuai teks marketplace.</p><?php endif; ?>
			<?php else: ?>
				<p class="text-sm text-ink-500">Tidak ada data wilayah.</p>
			<?php endif; ?>
		</section>

		<section class="<?= UI_CARD ?> p-5" aria-labelledby="online-top-title" data-online-profile-top>
			<h2 id="online-top-title" class="mb-3 text-base font-semibold text-ink-900">Paling sering dibeli</h2>
			<?php if ( ! $top): ?><p class="text-sm text-ink-500">Belum ada barang.</p><?php endif; ?>
			<ol class="space-y-2 text-sm">
				<?php foreach (array_slice($top, 0, Online_profile_model::TOP_ITEMS) as $t): ?>
					<li class="flex items-baseline justify-between gap-3" title="<?= html_escape($t['kode_barang']) ?>">
						<span class="min-w-0 text-ink-900"><?= html_escape(nama_ringkas((string) ($t['nama'] ?: $t['kode_barang']))) ?></span>
						<span class="shrink-0 text-xs tabular text-ink-600"><?= angka($t['pesanan']) ?>× pesanan · <?= angka((float) $t['qty']) ?> pcs</span>
					</li>
				<?php endforeach; ?>
			</ol>
		</section>
	</div>
</div>
