<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Tab Ringkasan profil Data Customer (Satu Data Customer 16 Des 2026; angka gabungan 17 Des 2026; tata letak revisi UI 17 Des 2026 —
 * docs/keputusan/2026-12-17-revisi-ui-data-customer.md). Deret angka: Total belanja, Transaksi, Rata-rata, Terakhir datang (retail +
 * PDC jadi satu). Kolom kiri: Catatan (pdc.serve), Produk yang sering dibeli, Toko yang dikunjungi. Kolom kanan: Boleh dihubungi?
 * (pdc.serve), Profil, Asal bergabung.
 * Variabel: $c, $produk, $toko, $riwayat, $pdc (Customer_model::overview), $can_pdc, $can_logbook; PDC: $contact, $notes, $fills,
 * $user_id, $moderator. $fact, $day, $ago: pembantu dari lihat.php.
 */
$total = (int) $c['total_belanja'] + (int) $c['pdc_belanja'];
$trx   = (int) $c['kunjungan'] + (int) $c['pdc_kunjungan'];
$since = $c['terakhir_datang'] ? (int) floor((strtotime(date('Y-m-d')) - strtotime($c['terakhir_datang'])) / 86400) : NULL;
$profile = array('c' => $c, 'can_pdc' => $can_pdc, 'contact' => $can_pdc ? $contact : NULL, 'fills' => $can_pdc ? $fills : array(), 'fact' => $fact, 'day' => $day);
$this->load->view('customer/_stat_strip', array('attr' => 'data-customer-total', 'stats' => array(
	array('Total belanja', rupiah($total), 'data-customer-total-value', ''),
	array('Transaksi', angka($trx).' kali', '', ''),
	array('Rata-rata', $trx ? rupiah((int) round($total / $trx)) : '—', '', ''),
	array('Terakhir datang', $c['terakhir_datang'] ? $day($c['terakhir_datang']) : '—', '', $c['terakhir_datang'] ? $ago($since) : ''),
)));
?>
<div class="grid grid-cols-1 gap-6 lg:grid-cols-3 lg:items-start">
	<div class="space-y-6 lg:col-span-2">
		<?php if ($can_pdc): ?>
		<section class="<?= UI_CARD ?>" data-pdc-profile-notes>
			<?php $this->load->view('pdc/_pelanggan_catatan', array('c' => $c, 'notes' => $notes, 'user_id' => $user_id, 'moderator' => $moderator)); ?>
		</section>
		<?php endif; ?>

		<?php $this->load->view('customer/_favorit', array('produk' => $produk)); ?>

		<?php $this->load->view('customer/_toko', array('c' => $c, 'toko' => $toko, 'riwayat' => $riwayat, 'pdc' => $pdc, 'can_pdc' => $can_pdc,
			'can_logbook' => $can_logbook, 'day' => $day)); ?>
	</div>

	<div class="space-y-6">
		<?php if ($can_pdc): ?>
		<section class="<?= UI_CARD ?> p-5" data-pdc-profile-contact>
			<h2 class="text-base font-semibold text-ink-900">Boleh dihubungi?</h2>
			<?php $this->load->view('pdc/_pelanggan_kontak', array('c' => $c, 'contact' => $contact, 'day' => $day)); ?>
		</section>
		<?php endif; ?>

		<?php $this->load->view('customer/_profil', $profile); ?>

		<section class="<?= UI_CARD ?> p-5" data-customer-join>
			<h2 class="text-base font-semibold text-ink-900">Asal bergabung</h2>
			<dl class="mt-3 divide-y divide-line-100 border-t border-line-100">
				<?= $fact('Tanggal', $day($c['bergabung_pada'])) ?>
				<?= $fact('Toko', html_escape((string) $c['toko_bergabung'])) ?>
				<?= $fact('Kota', html_escape((string) $c['kota_bergabung'])) ?>
				<?= $fact('Dicatat oleh', html_escape((string) $c['ba_bergabung'])) ?>
				<?= $fact('Lewat', html_escape((string) $c['bergabung_via'])) ?>
			</dl>
		</section>
	</div>
</div>
