<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Tab Ringkasan profil Data Customer (Satu Data Customer 16 Des 2026; angka gabungan 17 Des 2026; tata letak revisi UI 17 Des 2026 —
 * docs/keputusan/2026-12-17-revisi-ui-data-customer.md). Deret angka: Total belanja, Transaksi, Rata-rata, Terakhir datang (retail +
 * PDC jadi satu). Kolom kiri: Catatan (pdc.serve), Produk yang sering dibeli, Toko yang dikunjungi. Kolom kanan: Boleh dihubungi?
 * (pdc.serve), Saran dari cek kulit (pdc.serve, bila pernah cek kulit di PDC — migrasi 092), Profil, Asal bergabung.
 * Variabel: $c, $produk, $toko (Customer_model::overview), $can_pdc, $can_logbook; PDC: $contact, $notes, $fills,
 * $user_id, $moderator, $kulit (lihat.php). $fact, $day, $ago: pembantu dari lihat.php.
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

		<?php $this->load->view('customer/_toko', array('c' => $c, 'toko' => $toko, 'can_pdc' => $can_pdc, 'can_logbook' => $can_logbook)); ?>
	</div>

	<div class="space-y-6">
		<?php if ($can_pdc): ?>
		<section class="<?= UI_CARD ?> p-5" data-pdc-profile-contact>
			<h2 class="text-base font-semibold text-ink-900">Boleh dihubungi?</h2>
			<?php $this->load->view('pdc/_pelanggan_kontak', array('c' => $c, 'contact' => $contact, 'day' => $day)); ?>
		</section>
		<?php endif; ?>

		<?php if ($can_pdc && ! empty($kulit)): ?>
		<section class="<?= UI_CARD ?> p-5" data-pdc-profile-skin>
			<h2 class="text-base font-semibold text-ink-900">Saran dari cek kulit</h2>
			<p class="mt-1 text-sm text-ink-600">Cek kulit LineVu terakhir di Primaderma Center: <span class="font-medium text-ink-800"><?= $day($kulit['tanggal']) ?></span></p>
			<?php if ($kulit['hasil']): ?>
			<ul class="mt-3 divide-y divide-line-100 border-t border-line-100 text-sm">
				<?php foreach ($kulit['hasil'] as $h): ?>
					<li class="py-3" data-pdc-profile-skin-item="<?= html_escape($h['metrik']) ?>">
						<p class="font-medium text-ink-900"><?= html_escape($h['label']) ?> <span class="font-normal text-ink-600">· <?= html_escape($h['status']) ?></span></p>
						<p class="text-ink-700"><?= html_escape(implode(', ', $h['produk'])) ?></p>
					</li>
				<?php endforeach; ?>
			</ul>
			<?php else: ?>
			<p class="mt-3 text-sm text-ink-600" data-pdc-profile-skin-empty>Belum ada saran produk untuk hasil ini. Admin mengaturnya di Pengaturan → Aturan.</p>
			<?php endif; ?>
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
