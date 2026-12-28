<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Periode (partials/period) + saringan wilayah Analitik Retail (Retail_area_filter) di ujung kanan baris periode: kota (bila wilayah
 * > 1 kota), retailer (bila > 1), toko. Tanpa JS tambahan — select data-autosubmit (app.js). Variabel: $period, $f, $cities, $retailers, $stores,
 * $base (URL halaman), $keep (opsional: query lain yang dipertahankan, mis. urut).
 */
$keep  = isset($keep) ? array_filter($keep, 'strlen') : array();
$range = $period['kode'] === Sales_period::CUSTOM ? array('dari' => $period['dari'], 'sampai' => $period['sampai']) : array();
ob_start();
?>
<form method="get" action="<?= site_url($base) ?>" class="flex flex-wrap items-center gap-2" data-an-area>
	<?php foreach (array('periode' => $period['kode']) + $range + $keep as $k => $v): ?>
		<input type="hidden" name="<?= html_escape($k) ?>" value="<?= html_escape($v) ?>">
	<?php endforeach; ?>
	<?php if (count($cities) > 1): ?>
		<select name="kota" class="<?= UI_FILTER ?> !w-auto" data-autosubmit aria-label="Kota" data-an-filter="kota">
			<option value="">Semua kota</option>
			<?php foreach ($cities as $id => $nama): ?><option value="<?= (int) $id ?>" <?= $f['kota'] === (int) $id ? 'selected' : '' ?>><?= html_escape($nama) ?></option><?php endforeach; ?>
		</select>
	<?php endif; ?>
	<?php if (count($retailers) > 1): ?>
		<select name="retailer" class="<?= UI_FILTER ?> !w-auto" data-autosubmit aria-label="Retailer" data-an-filter="retailer">
			<option value="">Semua retailer</option>
			<?php foreach ($retailers as $id => $nama): ?><option value="<?= (int) $id ?>" <?= $f['retailer'] === (int) $id ? 'selected' : '' ?>><?= html_escape($nama) ?></option><?php endforeach; ?>
		</select>
	<?php endif; ?>
	<select name="toko" class="<?= UI_FILTER ?> !w-auto" data-autosubmit aria-label="Toko" data-an-filter="toko">
		<option value="">Semua toko</option>
		<?php foreach ($stores as $s): ?>
			<option value="<?= (int) $s['id'] ?>" <?= $f['toko'] === (int) $s['id'] ? 'selected' : '' ?>><?= html_escape($s['nama_toko']) ?><?= (int) $s['status_aktif'] ? '' : ' (nonaktif)' ?></option>
		<?php endforeach; ?>
	</select>
	<noscript><button type="submit" class="<?= UI_BTN ?>">Terapkan</button></noscript>
	<?php if (Retail_area_filter::query($f)): ?>
		<a href="<?= site_url($base).'?'.http_build_query(Sales_period::query($period) + $keep) ?>" class="<?= UI_BTN_TEXT ?>" data-an-clear>Hapus saringan</a>
	<?php endif; ?>
</form>
<?php $this->load->view('partials/period', array('period' => $period, 'base' => $base, 'keep' => Retail_area_filter::query($f) + $keep,
	'side' => ob_get_clean())); ?>
