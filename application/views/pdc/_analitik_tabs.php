<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Tab halaman Analitik PDC: Laporan (/pdc/analitik/laporan, gabungan kanal — Analitik_laporan) | Produk & Waktu (gabungan, PR 6;
 * barang PDC lengkap /pdc/analitik dibuka dari tab Produk) | Transaksi (/pdc/analitik/transaksi) | Pelanggan (gabungan, PR 7A; retensi PDC /pdc/analitik/pelanggan dibuka dari tabnya) | Siklus & paket (Pola
 * produk Online, PR 7B; izin pdc.online) | Profil kulit (/pdc/analitik/kulit, progres sebelum–sesudah) | Kampanye (/pdc/analitik/kampanye,
 * migrasi 100) — sama dengan submenu Analitik di sidebar (config/menu.php): tab yang
 * submenunya tersembunyi karena izin ikut tersembunyi. Periode ikut pindah tab (Profil kulit tanpa periode).
 * Variabel: $tab ('laporan' | 'barang' | 'waktu' | 'transaksi' | 'pelanggan' | 'siklus' | 'kulit' | 'kampanye'), $query; $menu dari layout
 */
$tabs = array('laporan' => array('Laporan', 'chart', 'pdc/analitik/laporan'), 'barang' => array('Produk', 'cube', 'pdc/analitik/laporan/produk'),
	'waktu' => array('Waktu', 'clock', 'pdc/analitik/laporan/waktu'),
	'transaksi' => array('Transaksi', 'bag', 'pdc/analitik/transaksi'),
	'pelanggan' => array('Pelanggan', 'users', 'pdc/analitik/laporan/pelanggan'),
	'siklus' => array('Siklus & paket', 'refresh', 'pdc/analitik/laporan/siklus'), 'kulit' => array('Profil kulit', 'sparkles', 'pdc/analitik/kulit'),
	'kampanye' => array('Kampanye', 'send', 'pdc/analitik/kampanye'));
foreach (isset($menu) ? $menu : array() as $section) foreach ($section['items'] as $item){
	if ($item['key'] !== 'pdc_analitik') continue;
	$shown = array_column($item['children'], 'url');
	$tabs  = array_filter($tabs, function ($t) use ($shown) { return in_array($t[2], $shown, TRUE); });
}
?>
<nav class="<?= UI_TABS ?> mb-5 w-fit max-w-full" aria-label="Jenis analitik" data-pdc-an-tabs="<?= $tab ?>">
	<?php foreach ($tabs as $k => $t): $on = $tab === $k; ?>
		<a href="<?= site_url($t[2]).($query ? '?'.http_build_query($query) : '') ?>" class="<?= $on ? UI_TAB_ACTIVE : UI_TAB ?>"
			<?= $on ? 'aria-current="page"' : '' ?> data-pdc-an-tab="<?= $k ?>"><?= icon($t[1], 'h-4 w-4') ?> <?= $t[0] ?></a>
	<?php endforeach; ?>
</nav>
