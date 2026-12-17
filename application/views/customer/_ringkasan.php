<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Tab Ringkasan profil Data Customer (keputusan 16 Des 2026 Satu Data Customer; tata letak 17 Des 2026 —
 * docs/keputusan/2026-12-17-perbaikan-ui-data-customer.md). Semua peran: Total Belanja (retail + PDC jadi satu), Profil, Produk
 * yang sering dibeli (retail + PDC, digabung lewat tautan barang Jubelio ↔ Master Produk), Asal bergabung, Toko & kunjungan (satu
 * kartu; kunjungan terakhir dibuka per toko). Pemegang pdc.serve ($can_pdc) juga: Status kontak & Catatan.
 * Variabel: $c, $produk, $toko, $riwayat, $pdc (Customer_model::overview), $can_pdc, $can_logbook; PDC: $contact, $notes, $fills,
 * $user_id, $moderator. $fact, $day, $ago: pembantu dari lihat.php.
 */
$total = (int) $c['total_belanja'] + (int) $c['pdc_belanja'];
$trx   = (int) $c['kunjungan'] + (int) $c['pdc_kunjungan'];
$first = $toko ? min(array_column($toko, 'pertama_datang')) : NULL;
$since = $c['terakhir_datang'] ? (int) floor((strtotime(date('Y-m-d')) - strtotime($c['terakhir_datang'])) / 86400) : NULL;
$profile = array('c' => $c, 'can_pdc' => $can_pdc, 'contact' => $can_pdc ? $contact : NULL, 'fills' => $can_pdc ? $fills : array(), 'fact' => $fact, 'day' => $day);
?>
<div class="grid grid-cols-1 gap-6 lg:grid-cols-3 lg:items-start">
	<!-- Total belanja: retail (LogBook) + kasir Primaderma Center (Jubelio) -->
	<section class="<?= UI_CARD ?> p-5" data-customer-total>
		<h2 class="text-base font-semibold text-ink-900">Total Belanja</h2>
		<p class="mt-1 text-2xl font-semibold tabular text-ink-900" data-customer-total-value><?= rupiah($total) ?></p>
		<dl class="mt-2 divide-y divide-line-100">
			<?= $fact('Transaksi', $trx ? angka($trx).'×' : '') ?>
			<?= $fact('Rata-rata per transaksi', $trx ? rupiah((int) round($total / $trx)) : '') ?>
			<?= $fact('Pertama datang', $day($first)) ?>
			<?= $fact('Terakhir datang', $c['terakhir_datang'] ? $day($c['terakhir_datang']).' <span class="font-normal text-ink-600">· '.$ago($since).'</span>' : '') ?>
		</dl>
	</section>

	<?php if ($can_pdc): ?>
	<section class="<?= UI_CARD ?> p-5" data-pdc-profile-contact>
		<h2 class="text-base font-semibold text-ink-900">Status kontak</h2>
		<?php $this->load->view('pdc/_pelanggan_kontak', array('c' => $c, 'contact' => $contact, 'day' => $day)); ?>
	</section>
	<?php endif; ?>

	<?php $this->load->view('customer/_profil', $profile); ?>

	<?php if ($can_pdc): ?>
	<section class="<?= UI_CARD ?> lg:col-span-2" data-pdc-profile-notes>
		<?php $this->load->view('pdc/_pelanggan_catatan', array('c' => $c, 'notes' => $notes, 'user_id' => $user_id, 'moderator' => $moderator)); ?>
	</section>
	<?php endif; ?>

	<?php $this->load->view('customer/_favorit', array('produk' => $produk)); ?>

	<section class="<?= UI_CARD ?> p-5" data-customer-join>
		<h2 class="text-base font-semibold text-ink-900">Asal bergabung</h2>
		<dl class="mt-2 divide-y divide-line-100">
			<?= $fact('Tanggal', tanggal_indo($c['bergabung_pada'])) ?>
			<?= $fact('Toko', html_escape((string) $c['toko_bergabung'])) ?>
			<?= $fact('Kota', html_escape((string) $c['kota_bergabung'])) ?>
			<?= $fact('Dicatat oleh', html_escape((string) $c['ba_bergabung'])) ?>
			<?= $fact('Lewat', html_escape((string) $c['bergabung_via'])) ?>
		</dl>
	</section>

	<?php $this->load->view('customer/_toko', array('c' => $c, 'toko' => $toko, 'riwayat' => $riwayat, 'pdc' => $pdc, 'can_logbook' => $can_logbook, 'day' => $day)); ?>
</div>
