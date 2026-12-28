<?php
/**
 * Unit test Analitik Retail tanpa database — tahap A: Retail_product_analytics_model (repeat_row, slowing, age_group, profile_of) &
 * Retail_area_filter (parse, options, query); tahap B: Retail_sample_analytics_model (rate_row, wasteful, compare_rows, pct, flag,
 * summarize, group_gifts, after_of);
 * tahap C: Retail_store_analytics_model (store_row, totals_of, group_rows, ranked — juga produk, origin_of, opportunities):
 *   php tools/tests/unit/analitik_retail.php      (atau: bash tools/tests/run.sh unit)
 */

define('BASEPATH', dirname(__DIR__, 3).'/system/');
define('APPPATH', dirname(__DIR__, 3).'/application/');
date_default_timezone_set('Asia/Jakarta');
class MY_Model {}   // cukup untuk memuat method statis model
require_once APPPATH.'models/Retail_product_analytics_model.php';
require_once APPPATH.'libraries/Retail_area_filter.php';
require_once APPPATH.'models/Retail_sample_analytics_model.php';
require_once APPPATH.'models/Retail_store_analytics_model.php';
class Role { const BA = 'ba'; }

$failures = 0;
function check($label, $ok)
{
	global $failures;
	echo ($ok ? 'PASS ' : 'FAIL ').$label.PHP_EOL;
	if ( ! $ok) $failures++;
}

$M = 'Retail_product_analytics_model';

// beli ulang: 3 pembeli, 2 membeli di ≥ 2 hari; rentang 61 + 20 hari dari (3 − 1) + (2 − 1) jarak → jeda 27
$r = $M::repeat_row(array('k' => '7', 'pembeli' => '3', 'ulang' => '2', 'rentang' => '81', 'jarak' => '3'));
check('Beli ulang 2 dari 3 = 67%, jeda Σ rentang ÷ Σ jarak = 27 hari, basis 3', $r === array('k' => 7, 'basis' => 3, 'ulang' => 67, 'jeda' => 27));
check('Tanpa pembelian ulang: 0%, jeda kosong',
	$M::repeat_row(array('k' => 1, 'pembeli' => 4, 'ulang' => 0, 'rentang' => 0, 'jarak' => 0))['jeda'] === NULL);

$item = function ($qty) { return array('kode' => 'K', 'nama' => 'N', 'qty' => (float) $qty); };
$slow = $M::slowing(array(1 => $item(2), 2 => $item(3), 4 => $item(0)), array(1 => $item(5), 2 => $item(6), 3 => $item(8), 4 => $item(4)));
check('Melambat: turun ≥ 50% dari ≥ 5 pcs (3: 8→0, 1: 5→2); 2: 6→3 tepat 50% ikut; 4 (4 pcs) tidak',
	array_column($slow, 'k') === array(3, 1, 2) && $slow[0]['turun'] === 100 && $slow[1]['turun'] === 60 && $slow[2]['turun'] === 50);

check('Usia: 24 → di bawah 25, 25 → 25–34, 45 → 45 ke atas, kosong → NULL',
	$M::age_group('2002-12-25', '2026-12-24') === 'Di bawah 25 tahun' && $M::age_group('2001-12-24', '2026-12-24') === '25–34 tahun'
	&& $M::age_group('1981-01-01', '2026-12-24') === '45 tahun ke atas' && $M::age_group(NULL, '2026-12-24') === NULL);

$p = $M::profile_of(array(
	array('gender' => 'Perempuan', 'tanggal_lahir' => '1998-06-15', 'tipe_kulit' => 'Berminyak', 'kebutuhan_kulit' => 'Jerawat,Kusam'),
	array('gender' => 'Perempuan', 'tanggal_lahir' => '1986-06-15', 'tipe_kulit' => 'Berminyak', 'kebutuhan_kulit' => 'Jerawat'),
	array('gender' => 'Laki-laki', 'tanggal_lahir' => NULL, 'tipe_kulit' => NULL, 'kebutuhan_kulit' => NULL),
), '2026-12-24');
check('Profil: total 3, gender terbanyak dulu', $p['total'] === 3 && $p['gender'] === array('Perempuan' => 2, 'Laki-laki' => 1));
check('Profil: "Belum diisi" selalu terakhir', array_keys($p['usia']) === array('25–34 tahun', '35–44 tahun', 'Belum diisi')
	&& $p['kulit'] === array('Berminyak' => 2, 'Belum diisi' => 1));
check('Profil: kebutuhan dipisah koma, tanpa "Belum diisi"', $p['kebutuhan'] === array('Jerawat' => 2, 'Kusam' => 1));

$stores = array(
	array('id' => 10, 'kota_id' => 1, 'nama_kota' => 'Kota B', 'retailer_id' => 5, 'nama_retailer' => 'Ritel Z', 'nama_toko' => 'T1', 'status_aktif' => 1),
	array('id' => 11, 'kota_id' => 1, 'nama_kota' => 'Kota B', 'retailer_id' => 6, 'nama_retailer' => 'Ritel A', 'nama_toko' => 'T2', 'status_aktif' => 1),
	array('id' => 12, 'kota_id' => 2, 'nama_kota' => 'Kota A', 'retailer_id' => 5, 'nama_retailer' => 'Ritel Z', 'nama_toko' => 'T3', 'status_aktif' => 0),
);
$F = 'Retail_area_filter';
check('Saringan sah dipakai', $F::parse(array('kota' => '1', 'retailer' => '6', 'toko' => '11'), $stores) === array('kota' => 1, 'retailer' => 6, 'toko' => 11));
check('Id di luar wilayah / tidak cocok diabaikan', $F::parse(array('kota' => '9', 'retailer' => 'x', 'toko' => '99'), $stores)
	=== array('kota' => 0, 'retailer' => 0, 'toko' => 0));
check('Toko di luar kota terpilih diabaikan', $F::parse(array('kota' => '1', 'toko' => '12'), $stores)['toko'] === 0);
check('Nilai bukan teks (array) diabaikan', $F::parse(array('kota' => array(1)), $stores)['kota'] === 0);
$o = $F::options($stores, array('kota' => 1, 'retailer' => 0, 'toko' => 0));
check('Pilihan: kota & retailer urut abjad, toko sesuai kota', $o['cities'] === array(2 => 'Kota A', 1 => 'Kota B')
	&& array_values($o['retailers']) === array('Ritel A', 'Ritel Z') && array_column($o['stores'], 'id') === array(10, 11));
check('Query hanya saringan terpakai', $F::query(array('kota' => 1, 'retailer' => 0, 'toko' => 0)) === array('kota' => 1));

// ---------------------------------------------------------------- tahap B: sample & tester
$S = 'Retail_sample_analytics_model';
$r = $S::rate_row(array('pcs' => '7', 'pemberian' => '4', 'langsung' => '1', 'matang' => '3', 'beli' => '3', 'pcs_matang' => '5',
	'asli' => '2', 'asli_basis' => '3'));
check('Sample: langsung 25%, ≤ 30 hari 100%, 1,7 pcs per pembeli, produk aslinya 67%', $r['langsung_pct'] === 25 && $r['beli_pct'] === 100
	&& $r['per_pembeli'] === 1.7 && $r['asli_pct'] === 67 && $r['pcs'] === 7);
$r = $S::rate_row(array('pcs' => 2, 'pemberian' => 1, 'langsung' => 0, 'matang' => 0, 'beli' => 0, 'pcs_matang' => 0));
check('Semua masih berjalan: ≤ 30 hari & pcs per pembeli kosong; tanpa tautan → produk aslinya kosong',
	$r['beli_pct'] === NULL && $r['per_pembeli'] === NULL && $r['asli_pct'] === NULL && $r['langsung_pct'] === 0);
$row = function ($id, $pcs, $matang, $beli, $pcs_matang) { return compact('id', 'pcs', 'matang', 'beli', 'pcs_matang'); };
$w   = $S::wasteful(array($row(1, 10, 2, 2, 10), $row(2, 3, 1, 0, 3), $row(3, 30, 0, 0, 0), $row(4, 12, 3, 1, 12), $row(5, 20, 2, 2, 10)));
check('Paling boros: matang tanpa pembeli, lalu pcs per pembeli terbesar (seri: pcs terbanyak), masih berjalan terakhir',
	array_column($w, 'id') === array(2, 4, 5, 1, 3));
$c = $S::compare_rows(array(array('baru' => '1', 'n' => '2', 'beli' => '1')), array(array('baru' => '0', 'n' => '3', 'beli' => '2')));
check('Pembanding: baru dengan sample 50%, lama tanpa sample 67%, sisi kosong → 0 kunjungan & persen kosong',
	$c[1]['sample'] === array('n' => 2, 'beli' => 1, 'pct' => 50) && $c[0]['tanpa']['pct'] === 67
	&& $c[1]['tanpa'] === array('n' => 0, 'beli' => 0, 'pct' => NULL) && $c[0]['sample']['pct'] === NULL);
check('Persen: 3 dari 8 = 38 (dibulatkan), penyebut 0 = kosong', $S::pct(3, 8) === 38 && $S::pct(1, 0) === NULL);

// pemberian sample (baris kueri gifts) + pembelian customer (urut c, t) → flag, ringkas, kelompok, produk dibeli setelah sample
$gift  = function ($lb, $k, $j, $c, $t, $pcs, $langsung) {
	return array('lb' => $lb, 'k' => $k, 'kode' => 'S-'.$k, 'nama' => 'Sample '.$k, 'j' => $j, 'asli_nama' => $j ? 'Serum' : NULL,
		't' => $t, 'pcs' => $pcs, 'c' => $c, 'baru' => 1, 'langsung' => $langsung, 'toko' => 7, 'toko_nama' => 'Toko 7',
		'kota' => 'Kediri', 'ba' => 5, 'ba_nama' => 'BA X');
};
$buy   = function ($c, $t, $k, $nama) { return compact('c', 't', 'k', 'nama'); };
$gifts = $S::flag(array($gift(1, 10, 20, 100, '2026-11-01', 2, 0), $gift(2, 10, 20, 101, '2026-11-20', 1, 1),
	$gift(3, 11, NULL, 100, '2026-12-20', 3, 0)), array($buy(100, '2026-10-31', 20, 'Serum'), $buy(100, '2026-11-15', 20, 'Serum'),
	$buy(100, '2026-11-15', 21, 'Toner'), $buy(100, '2026-12-05', 21, 'Toner'), $buy(101, '2026-11-25', 21, 'Toner'),
	$buy(101, '2026-12-20', 22, 'Krim'), $buy(101, '2026-12-21', 23, 'Masker')), '2026-11-24');
check('Flag: beli sebelum sample & lewat 30 hari diabaikan, hari ke-30 ikut; produk aslinya dibeli (ya / tidak / tanpa tautan)',
	array_keys($gifts[0]['after']) === array(20, 21) && array_keys($gifts[1]['after']) === array(21, 22) && $gifts[2]['after'] === array()
	&& $gifts[0]['asli'] === TRUE && $gifts[1]['asli'] === FALSE && $gifts[2]['asli'] === NULL);
check('Flag: matang = diberikan ≤ batas 30 hari lalu; langsung beli tetap dihitung membeli',
	$gifts[0]['matang'] && $gifts[1]['matang'] && ! $gifts[2]['matang'] && $gifts[1]['beli'] && ! $gifts[2]['beli']);
$r = $S::summarize($gifts);
check('Ringkas: 3 pemberian, 2 matang & membeli (100%), langsung 33%, 1,5 pcs per pembeli, produk aslinya 1 dari 2 = 50%',
	$r['pemberian'] === 3 && $r['beli_pct'] === 100 && $r['langsung_pct'] === 33 && $r['per_pembeli'] === 1.5 && $r['asli_pct'] === 50
	&& $r['customer'] === 2 && $r['pcs'] === 6);
check('Ringkas: dua produk sample dalam satu LogBook = 1 pemberian, pcs dijumlah',
	$S::summarize(array($gifts[0], array('k' => 11) + $gifts[0]))['pemberian'] === 1);
$g = $S::group_gifts($gifts, 'produk');
check('Per produk: pcs sama → urut nama, label kode/nama/produk aslinya ikut, masih berjalan → % kosong',
	array_column($g, 'id') === array(10, 11) && $g[0]['asli_nama'] === 'Serum' && $g[0]['pemberian'] === 2 && $g[1]['beli_pct'] === NULL);
$g = $S::group_gifts($gifts, 'ba');
check('Per BA: satu baris berlabel nama BA', count($g) === 1 && $g[0]['id'] === 5 && $g[0]['nama'] === 'BA X' && $g[0]['pemberian'] === 3);
$a = $S::after_of($gifts);
check('Dibeli setelah sample: per produk sample, terbanyak dulu (seri: abjad), sample tanpa pembelian tidak muncul',
	array_keys($a) === array(10) && array_column($a[10], 'j') === array(21, 22, 20) && $a[10][0]['n'] === 2);

// ---------------------------------------------------------------- tahap C: toko & wilayah
$T     = 'Retail_store_analytics_model';
$store = function ($id, $aktif, $kota = 'Kediri', $ret = 'Ritel A') {
	return array('id' => $id, 'nama' => 'Toko '.$id, 'kota' => $kota, 'retailer' => $ret, 'aktif' => $aktif, 'ba' => $aktif);
};
$m     = function ($id, $hari, $kunjungan, $baru, $beli, $nilai, $sample = 0) { return compact('id', 'hari', 'kunjungan', 'baru', 'beli', 'nilai', 'sample'); };
$now   = array(1 => $m(1, 3, 4, 2, 3, 350000.0, 1), 3 => $m(3, 1, 1, 0, 1, 50000.0));
$prev  = array(1 => $m(1, 2, 5, 0, 5, 500000.0), 2 => $m(2, 1, 1, 0, 1, 50000.0), 3 => $m(3, 4, 4, 0, 4, 100000.0));
$r1 = $T::store_row($store(1, 1), $now, $prev);
check('Toko: konversi 75%, 1,3 kunjungan per hari kerja, Rp87.500 per kunjungan, turun tepat 30% dari ≥ 5 kunjungan = Menurun',
	$r1['konversi'] === 75 && $r1['per_hari'] === 1.3 && $r1['per_kunjungan'] == 87500 && $r1['menurun'] === TRUE && $r1['sepi'] === FALSE);
$r2 = $T::store_row($store(2, 1), $now, $prev);
check('Toko aktif tanpa LogBook = Sepi (bukan Menurun: periode lalu < 5 kunjungan); konversi & per hari kosong',
	$r2['sepi'] === TRUE && $r2['menurun'] === FALSE && $r2['konversi'] === NULL && $r2['per_hari'] === NULL && $r2['nilai_lalu'] == 50000);
$r3 = $T::store_row($store(3, 0, 'Jombang', 'Ritel B'), $now, $prev);
check('Toko nonaktif tanpa LogBook bukan Sepi; turun 50% dari 4 kunjungan bukan Menurun (< 5)', $r3['sepi'] === FALSE && $r3['menurun'] === FALSE);
$t = $T::totals_of(array($r1, $r2, $r3));
check('Total: 2 toko aktif, 1 sepi, 1 menurun, 5 kunjungan, konversi 80%, nilai per toko aktif Rp200.000',
	$t['aktif'] === 2 && $t['sepi'] === 1 && $t['menurun'] === 1 && $t['kunjungan'] === 5 && $t['konversi'] === 80 && $t['per_toko'] == 200000);
$g = $T::group_rows(array($r1, $r2, $r3), 'kota');
check('Per kota: Kediri (2 toko, Rp350 rb) lalu Jombang; nilai per toko aktif Jombang kosong (tanpa toko aktif)',
	array_column($g, 'nama') === array('Kediri', 'Jombang') && $g[0]['toko'] === 2 && $g[0]['per_toko'] == 175000 && $g[1]['per_toko'] === NULL);
$rk = function ($id, $nama, $nilai, $kunjungan, $konversi) {
	return array('id' => $id, 'nama' => $nama, 'nilai' => $nilai, 'kunjungan' => $kunjungan, 'konversi' => $konversi);
};
$rk = $T::ranked(array($rk(1, 'B', 500.0, 2, 50), $rk(2, 'A', 100.0, 9, 11), $rk(3, 'C', 500.0, 9, NULL)), 'kunjungan',
	$T::STORE_SORTS);
check('Urut toko: kunjungan (seri → nama), rank nilai, kunjungan & konversi (tanpa konversi di akhir) untuk urut di browser',
	array_column($rk, 'id') === array(2, 3, 1) && $rk[0]['rank'] === array('nilai' => 3, 'kunjungan' => 1, 'konversi' => 2)
	&& $rk[1]['rank'] === array('nilai' => 2, 'kunjungan' => 2, 'konversi' => 3)
	&& $rk[2]['rank'] === array('nilai' => 1, 'kunjungan' => 3, 'konversi' => 1));
$pk = function ($k, $nama, $nilai, $qty) { return array('k' => $k, 'nama' => $nama, 'nilai' => $nilai, 'qty' => $qty); };
$pk = $M::ranked(array($pk(7, 'Serum', 400.0, 2), $pk(8, 'Toner', 150.0, 5)), 'nilai', $M::SORTS);
check('Urut produk: nilai, rank per kunci produk (k) — Unit membalik urutan', array_column($pk, 'k') === array(7, 8)
	&& $pk[0]['rank'] === array('nilai' => 1, 'qty' => 2) && $pk[1]['rank'] === array('nilai' => 2, 'qty' => 1));
$o = $T::origin_of(array(array('kode' => '35.06.01', 'kecamatan' => 'Semen', 'kabupaten' => 'Kabupaten Kediri', 'n' => '2'),
	array('kode' => '35.71.01', 'kecamatan' => 'Mojoroto', 'kabupaten' => 'KOTA KEDIRI', 'n' => '1'),
	array('kode' => '35.17.01', 'kecamatan' => 'Bandar', 'kabupaten' => 'Kabupaten Jombang', 'n' => '1'),
	array('kode' => NULL, 'kecamatan' => NULL, 'kabupaten' => NULL, 'n' => '3')), 'Kediri');
check('Asal customer: kabupaten & kota Kediri = kota sama (huruf besar/kecil diabaikan), kecamatan kosong dipisah',
	$o['total'] === 7 && $o['sama'] === 3 && $o['luar'] === 1 && $o['tanpa'] === 3 && count($o['rows']) === 3 && $o['rows'][2]['sama'] === FALSE);
$item = function ($k, $nilai) { return array('k' => $k, 'nama' => 'P'.$k, 'nilai' => $nilai); };
$city = array(1 => $item(1, 900), 2 => $item(2, 800), 3 => $item(3, 700));
check('Peluang produk: terlaris di kota yang belum terjual di toko, urut nilai',
	array_column($T::opportunities($city, array(2 => $item(2, 10))), 'k') === array(1, 3));

exit($failures ? 1 : 0);
