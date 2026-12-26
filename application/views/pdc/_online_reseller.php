<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Kartu "Reseller" di profil Pembeli Online (migrasi 113): sistem menandai kemungkinan reseller (borongan ≥ 3 pcs barang yang sama
 * di ≥ 2 pesanan — Online_buyer_model::RESELLER_SQL); tim PDC memutuskan Ya / Bukan (POST pdc/online/reseller). Variabel: $b
 * (+ reseller, penilai, reseller_pada), $borong (pesanan borongan), $day.
 */
$by    = ' oleh '.html_escape($b['penilai'] ?: 'akun terhapus').($b['reseller_pada'] ? ', '.$day($b['reseller_pada']) : '').'.';
$state = $b['reseller'] ?: ($borong >= 2 ? 'mungkin' : 'tidak');
$texts = array(
	'ya' => 'Ditandai <strong>reseller</strong>'.$by,
	'bukan' => 'Ditandai <strong>bukan reseller</strong>'.$by,
	'mungkin' => '<strong>Kemungkinan reseller</strong>: membeli ≥ 3 pcs barang yang sama di '.angka($borong).' pesanan.',
	'tidak' => 'Tidak ada tanda reseller'.($borong ? ' (borongan ≥ 3 pcs baru di 1 pesanan)' : '').'.',
);
$choices = array('ya' => 'Ya, reseller', 'bukan' => 'Bukan reseller');
?>
<section class="<?= UI_CARD ?> p-5" aria-labelledby="online-reseller-title" data-online-reseller="<?= $state ?>">
	<h2 id="online-reseller-title" class="text-base font-semibold text-ink-900">Reseller</h2>
	<p class="mt-1 text-sm text-ink-700" data-online-reseller-text><?= $texts[$state] ?></p>
	<div class="mt-3 flex flex-wrap gap-2">
		<?php foreach ($choices as $v => $text): if ($b['reseller'] === $v) continue; ?>
			<form action="<?= site_url('pdc/online/reseller') ?>" data-ajax-form data-reset="false" novalidate>
				<input type="hidden" name="id" value="<?= $b['id'] ?>"><input type="hidden" name="putusan" value="<?= $v ?>">
				<button type="submit" class="<?= $state === 'mungkin' && $v === 'ya' ? UI_BTN_PRIMARY : UI_BTN ?>" data-online-reseller-pick="<?= $v ?>"><?= $text ?></button>
			</form>
		<?php endforeach; ?>
	</div>
	<p class="mt-3 <?= UI_HELP ?>">Reseller membeli untuk dijual lagi. Putusan ini dipakai lencana &amp; segmen Reseller di daftar.</p>
</section>
