<?php
/**
 * Unit test menu Pembeli Online PDC tanpa database (migrasi 110): Online_buyer_filter (parse, query, chips, level, region) dan
 * Online_profile_model::name, Online_analytics_model::grid, peak & months (tab Online Analitik PDC), Online_pattern_model::walk, histogram,
 * due & cycle_row (Pola produk) — data fiktif:
 *   php tools/tests/unit/pembeli_online.php      (atau: bash tools/tests/run.sh unit)
 */

define('BASEPATH', dirname(__DIR__, 3).'/system/');
define('APPPATH', dirname(__DIR__, 3).'/application/');
date_default_timezone_set('Asia/Jakarta');
class MY_Model {}   // cukup untuk memuat method statis model
require_once APPPATH.'models/Online_profile_model.php';
require_once APPPATH.'models/Online_analytics_model.php';
require_once APPPATH.'models/Online_pattern_model.php';

$failures = 0;
function check($label, $ok)
{
	global $failures;
	echo ($ok ? 'PASS ' : 'FAIL ').$label.PHP_EOL;
	if ( ! $ok) $failures++;
}

$stores = array('SHOPEE - Toko Uji', 'Shop | Tokopedia - Toko Uji');
$empty  = Online_buyer_filter::parse(array(), $stores);
check('Tanpa query: semua saringan kosong', $empty === array_fill_keys(Online_buyer_filter::FIELDS, '') && Online_buyer_filter::query($empty) === array());
$f = Online_buyer_filter::parse(array('q' => '  pembeli   uji ', 'kanal' => 'shopee', 'toko' => 'SHOPEE - Toko Uji', 'barang' => 'K-1',
	'pesanan' => '2-4', 'min' => 'Rp900.000', 'max' => '100.000', 'diam' => '60', 'pembeli' => 'menghilang', 'tautan' => 'belum',
	'wil' => array('32.73.02', '31', '32.73.02', ' 32.04 ')), $stores);
check('Nilai sah dirapikan: spasi cari, rupiah → angka, min > max ditukar', $f['q'] === 'pembeli uji' && $f['kanal'] === 'shopee'
	&& $f['toko'] === 'SHOPEE - Toko Uji' && $f['min'] === '100000' && $f['max'] === '900000' && $f['pesanan'] === '2-4'
	&& $f['diam'] === '60' && $f['pembeli'] === 'menghilang' && $f['tautan'] === 'belum');
check('Daerah dari kotak centang: unik, urut, dipisah koma; dari tautan dibaca lagi sama',
	$f['wil'] === '31,32.04,32.73.02' && Online_buyer_filter::parse(array('wil' => $f['wil']))['wil'] === $f['wil']);
$bad = Online_buyer_filter::parse(array('q' => 'a', 'kanal' => 'lazada', 'toko' => 'TOKO LAIN', 'pesanan' => '2-3', 'min' => '0',
	'diam' => '45', 'pembeli' => 'x', 'tautan' => 'mungkin', 'barang' => str_repeat('x', 61), 'wil' => array(array('32'), '3', '32.7', 'x')), $stores);
check('Nilai tidak sah / toko di luar config / larik → dibuang', Online_buyer_filter::query($bad) === array());
check('Daerah dibatasi 50 kode', count(explode(',', Online_buyer_filter::parse(array('wil' => array_map(function ($i) {
	return sprintf('32.%02d', $i); }, range(1, 60))))['wil'])) === Online_buyer_filter::WIL_MAX);
$r = Online_buyer_filter::region(array('provinsi' => '32', 'kota' => '32.73', 'kecamatan' => '32.73.02'));
check('Peta area Analitik: wilayah berjenjang sah', $r === array('provinsi' => '32', 'kota' => '32.73', 'kecamatan' => '32.73.02'));
$r = Online_buyer_filter::region(array('provinsi' => '31', 'kota' => '32.73', 'kecamatan' => '32.73.02'));
check('Kota di luar provinsi terpilih → kota & kecamatan dibuang', $r === array('provinsi' => '31', 'kota' => '', 'kecamatan' => ''));
check('Tanpa provinsi: kota & kecamatan dibuang', Online_buyer_filter::region(array('kota' => '32.73')) === array('provinsi' => '',
	'kota' => '', 'kecamatan' => ''));
$chips = Online_buyer_filter::chips($f, array('barang' => 'Serum Uji', 'wil' => 'Jakarta, Bogor +1 lainnya'));
$labels = array_column($chips, 'label');
check('Label saringan: urut FIELDS, nama tampilan, rentang belanja; segmen tidak ikut', $labels === array('Cari: pembeli uji', 'Shopee',
	'Toko: SHOPEE - Toko Uji', 'Barang: Serum Uji', 'Daerah: Jakarta, Bogor +1 lainnya', 'Belanja 2–4×', 'Total belanja Rp100.000–Rp900.000',
	'Tidak belanja lagi ≥ 60 hari', 'Belum tertaut'));
check('Hapus daerah menghapus wil; belanja menghapus min & max', $chips[4]['drop'] === array('wil') && $chips[6]['drop'] === array('min', 'max'));
check('Lencana: 1× Baru, 2–4× Mulai kembali, 5–19× Sering belanja, 20×+ Loyal', array_map('Online_buyer_filter::level',
	array(1, 2, 4, 5, 19, 20, 300, 0)) === array('Baru', 'Mulai kembali', 'Mulai kembali', 'Sering belanja', 'Sering belanja', 'Loyal', 'Loyal', ''));

check('Nama tampilan: username, lalu nama, lalu "Pembeli #ID"', Online_profile_model::name(array('username' => 'akun.uji', 'nama' => 'Uji',
	'buyer_id' => '1')) === 'akun.uji' && Online_profile_model::name(array('username' => NULL, 'nama' => 'U***i', 'buyer_id' => '2')) === 'U***i'
	&& Online_profile_model::name(array('username' => '', 'nama' => '', 'buyer_id' => '3')) === 'Pembeli #3');

$g = Online_analytics_model::grid(array(array('d' => '4', 'h' => '20', 'n' => '3'), array('d' => '2', 'h' => '21', 'n' => '3'),
	array('d' => '2', 'h' => '9', 'n' => '1')));
check('Peta jam online: 7 hari × 24 jam, nilai terbesar', count($g['cells']) === 7 && $g['hours'] === range(0, 23) && $g['max'] === 3
	&& $g['cells'][2][9] === 1);
check('Sel teramai: hari paling awal bila seri; peta kosong → NULL', Online_analytics_model::peak($g) === array('d' => 2, 'h' => 21, 'n' => 3)
	&& Online_analytics_model::peak(Online_analytics_model::grid(array())) === NULL);
$m = Online_analytics_model::months('2026-02-01');
check('Tren: 12 bulan berurutan dengan nol per platform', count($m) === 12 && array_keys($m)[0] === '2026-02' && array_keys($m)[11] === '2027-01'
	&& $m['2026-02']['shopee'] === array('pesanan' => 0, 'omzet' => 0.0) && $m['2026-02']['tokopedia']['pesanan'] === 0);

$buy = function ($k, $b, $d, $q = 1) { return array('k' => $k, 'b' => $b, 'd' => $d, 'q' => $q); };
list($gaps, $last) = Online_pattern_model::walk(array($buy('A', '1', '2026-01-01', 2), $buy('A', '1', '2026-03-02'), $buy('A', '1', '2026-03-05'),
	$buy('A', '2', '2026-03-10'), $buy('B', '2', '2026-03-20')));
check('Pola: jarak dibagi qty sebelumnya (60 hari / 2 pcs = 30), jarak < 7 hari diabaikan, pembeli & barang lain tidak tersambung',
	$gaps === array('A' => array(30.0)) && $last['A']['1'] === array('terakhir' => '2026-03-05', 'qty' => 1.0) && isset($last['B']['2']));
check('Pola: sebaran per batas bawah, ≥ 90 di ember terakhir', Online_pattern_model::histogram(array(3, 14, 15, 44.5, 89, 90, 400))
	=== array(0 => 2, 15 => 1, 30 => 1, 45 => 0, 60 => 1, 90 => 2));
$p = array('1' => array('terakhir' => '2026-03-01', 'qty' => 1.0), '2' => array('terakhir' => '2026-02-10', 'qty' => 1.0),
	'3' => array('terakhir' => '2026-01-30', 'qty' => 2.0), '4' => array('terakhir' => '2026-01-01', 'qty' => 1.0));
$due = Online_pattern_model::due($p, 20, '2026-03-12');
check('Pola: diingatkan bila sejak beli ∈ [siklus × qty, 2×], jatuh tempo terlama dulu',
	array_keys($due) === array(2, 3) && $due[2]['jatuh_tempo'] === '2026-03-02' && $due[3]['jatuh_tempo'] === '2026-03-11');
$row = Online_pattern_model::cycle_row($p, array(10, 30, 40), NULL, '2026-03-12');
check('Pola: siklus = median bila ≥ 3 jarak; angka sendiri menggantikan; < 3 jarak tanpa siklus & tanpa pengingat',
	$row['median'] === 30 && $row['siklus'] === 30 && Online_pattern_model::cycle_row($p, array(30, 40), 15, '2026-03-12')['siklus'] === 15
	&& Online_pattern_model::cycle_row($p, array(30, 40), NULL, '2026-03-12')['ingatkan'] === array());

echo $failures ? $failures.' FAILED'.PHP_EOL : 'ALL PASSED'.PHP_EOL;
exit($failures ? 1 : 0);
