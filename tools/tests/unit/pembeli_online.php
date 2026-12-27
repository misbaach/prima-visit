<?php
/**
 * Unit test menu Pembeli Online PDC tanpa database (migrasi 110): Online_buyer_filter (parse, query, chips, level, region) dan
 * Online_profile_model::name, Online_analytics_model::grid, peak & months (tab Online Analitik PDC), Online_pattern_model::walk, histogram,
 * due & cycle_row (Pola produk), Online_marker_model::frame, summarize, story, invalid, gap_of & verdict, Online_running_model::running,
 * Online_analytics_model::advice & loyal (penanda, rekomendasi & pelanggan lama Laporan) — data fiktif:
 *   php tools/tests/unit/pembeli_online.php      (atau: bash tools/tests/run.sh unit)
 */

define('BASEPATH', dirname(__DIR__, 3).'/system/');
define('APPPATH', dirname(__DIR__, 3).'/application/');
date_default_timezone_set('Asia/Jakarta');
class MY_Model {}   // cukup untuk memuat method statis model
require_once APPPATH.'models/Online_profile_model.php';
require_once APPPATH.'models/Online_analytics_model.php';
require_once APPPATH.'models/Online_pattern_model.php';
require_once APPPATH.'models/Online_marker_model.php';
require_once APPPATH.'models/Online_running_model.php';
require_once APPPATH.'helpers/format_helper.php';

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
check('Pola: diingatkan bila sejak beli ∈ [85% siklus × qty, 2×] (hari ke-17 / ke-34 untuk 2 pcs), jatuh tempo terlama dulu',
	array_keys($due) === array(2, 3) && $due[2]['jatuh_tempo'] === '2026-02-27' && $due[3]['jatuh_tempo'] === '2026-03-05'
	&& array_keys(Online_pattern_model::due($p, 20, '2026-02-27')) === array(2) && Online_pattern_model::remind_day(30) === 26);
$c = function ($n, $own = NULL, $cycle = 30) { return array('sampel' => $n, 'hari' => $own, 'siklus' => $cycle); };
check('Pola: keyakinan Tinggi ≥ 10 jarak, Sedang 6–9, Rendah < 6, angka sendiri tersendiri; urut siklus terpendek & paling yakin',
	array_map(array('Online_pattern_model', 'confidence'), array($c(10), $c(9), $c(6), $c(5), $c(3, 20))) === array('tinggi', 'sedang', 'sedang', 'rendah', 'rendah')
	&& array_keys(Online_pattern_model::rank(array('A' => $c(3, NULL, 40), 'B' => $c(12, NULL, 20), 'C' => $c(1, NULL, NULL)), 'siklus')) === array('B', 'A')
	&& array_keys(Online_pattern_model::rank(array('A' => $c(3, NULL, 10), 'B' => $c(12, NULL, 20)), 'yakin')) === array('B', 'A'));
$row = Online_pattern_model::cycle_row($p, array(10, 30, 40), NULL, '2026-03-12');
check('Pola: siklus = median bila ≥ 3 jarak; angka sendiri menggantikan; < 3 jarak tanpa siklus & tanpa pengingat',
	$row['median'] === 30 && $row['siklus'] === 30 && Online_pattern_model::cycle_row($p, array(30, 40), 15, '2026-03-12')['siklus'] === 15
	&& Online_pattern_model::cycle_row($p, array(30, 40), NULL, '2026-03-12')['ingatkan'] === array());

$mk   = function ($id, $jenis, $mulai, $sampai = NULL) { return compact('id', 'jenis', 'mulai', 'sampai'); };
$mark = $mk(1, 'harga', '2026-03-15');
$days = Online_marker_model::frame($mark, array($mark, $mk(2, 'promo', '2026-03-10')), 14, TRUE, '2026-03-24');
check('Penanda: 14 hari sebelum + 14 hari mulai tanggal penanda; hari promo lain, hari ini (belum lengkap) & belum lewat ditandai',
	count($days) === 28 && array_keys($days)[0] === '2026-03-01' && array_keys($days)[27] === '2026-03-28' && ! $days['2026-03-14']['sesudah']
	&& $days['2026-03-15']['sesudah'] && $days['2026-03-10']['abaikan'] === 'promo' && $days['2026-03-25']['abaikan'] === 'nanti'
	&& $days['2026-03-24']['abaikan'] === 'belum' && $days['2026-03-23']['abaikan'] === '');
$cut = Online_marker_model::frame($mark, array($mk(3, 'harga', '2026-03-08'), $mark, $mk(4, 'harga', '2026-03-19'), $mk(5, 'promo', '2026-03-16',
	'2026-03-17')), 10, FALSE, '2026-03-30');
check('Penanda: 10 hari; hanya hari dengan harga yang sama dibandingkan (sebelum 8 Mar & mulai 19 Mar = harga); promo tanpa centang dihitung',
	count($cut) === 20 && array_keys($cut)[0] === '2026-03-05' && $cut['2026-03-07']['abaikan'] === 'harga' && $cut['2026-03-08']['abaikan'] === ''
	&& $cut['2026-03-18']['abaikan'] === '' && $cut['2026-03-19']['abaikan'] === 'harga' && $cut['2026-03-16']['abaikan'] === '');
foreach ($days as $d => $r) $days[$d]['pesanan'] = $r['sesudah'] ? 1 : ($r['abaikan'] === 'promo' ? 10 : 2);
$s = Online_marker_model::summarize($days);
check('Penanda: rata-rata per hari tanpa hari yang diabaikan (13 hari sebelum × 2, 9 hari sesudah × 1 → −50%)',
	$s['sebelum']['hari'] === 13 && $s['sebelum']['pesanan'] == 2 && $s['sesudah']['hari'] === 9 && $s['sesudah']['pesanan'] == 1
	&& $s['ubah']['pesanan'] == -50 && $s['ubah']['omzet'] === NULL);
$day = Online_marker_model::tally(Online_marker_model::tally($days['2026-03-02'], array('d' => '2026-03-02', 'ch' => 'retail', 'n' => '2',
	'omzet' => '500000', 'qty' => '1')), array('d' => '2026-03-02', 'ch' => 'shopee', 'n' => '3', 'omzet' => '90000', 'qty' => '0'));
$grp = $days;
foreach ($grp as $d => $r) $grp[$d] = array('offline' => $r['sesudah'] ? 3 : 4, 'online' => $r['sesudah'] ? 1 : 2) + $r;
$g = Online_marker_model::summarize($grp)['ubah'];
check('Penanda berkanal: pesanan per grup (Offline / Online) ikut dijumlah, nilai Retail tidak masuk omzet; perubahan per grup',
	$day['pesanan'] === 7 && $day['offline'] === 2 && $day['online'] === 3 && $day['omzet'] == 90000 && $day['qty'] == 1
	&& $g['offline'] == -25 && $g['online'] == -50);
$q = Online_marker_model::frame($mark, array($mark), 10, FALSE, '2026-03-24', array('dari' => '2026-03-20', 'sampai' => '2026-03-22'));
check('Penanda: hari sepi (banner data belum lengkap) ditandai sepi, hari ini tetap belum',
	$q['2026-03-19']['abaikan'] === '' && $q['2026-03-20']['abaikan'] === 'sepi' && $q['2026-03-22']['abaikan'] === 'sepi'
	&& $q['2026-03-23']['abaikan'] === '' && $q['2026-03-24']['abaikan'] === 'belum');
$judge = function (array $marks, $skip, $gap, $before = 2) use ($mark) {
	$d = Online_marker_model::frame($mark, $marks, 7, $skip, '2026-03-30', $gap);
	foreach ($d as $k => $r) $d[$k]['pesanan'] = $r['sesudah'] ? 1 : $before;
	return Online_marker_model::verdict($mark, array('days' => $d, 'sum' => Online_marker_model::summarize($d), 'marks' => $marks));
};
$promo = $mk(6, 'promo', '2026-03-17') + array('judul' => 'Promo kembar');
list($yes, $gapv, $mix, $none) = array($judge(array($mark), FALSE, NULL), $judge(array($mark), FALSE, array('dari' => '2026-03-18', 'sampai' => '2026-03-19')),
	$judge(array($mark, $promo), FALSE, NULL), $judge(array($mark), FALSE, NULL, 0));
check('Kesimpulan: 7 hari lengkap tiap sisi → bisa; hari sepi → Tunggu data lengkap; promo di hari dibandingkan → bercampur',
	$yes['ok'] && count(array_filter(array_column($yes['checks'], 0))) === 4
	&& ! $gapv['ok'] && $gapv['title'] === 'Tunggu data lengkap' && $gapv['checks'][0][1] === 'Hari sesudah yang lengkap: 5 dari minimal 7'
	&& $gapv['checks'][2] === array(FALSE, 'Data harian 18–19 Mar 2026 belum lengkap')
	&& ! $mix['ok'] && $mix['title'] === 'Dampaknya bercampur' && $mix['checks'][3] === array(FALSE, 'Tumpang tindih dengan Promo kembar (17 Mar 2026)'));
$skipped = $judge(array($mark, $promo), TRUE, NULL);
check('Kesimpulan: promo diabaikan tidak lagi tumpang tindih (tapi sesudah tinggal 6 hari); tanpa pesanan sebelum → belum bisa dibandingkan',
	$skipped['checks'][3][0] && $skipped['title'] === 'Tunggu data lengkap' && ! $none['ok'] && $none['title'] === 'Belum bisa dibandingkan');
$st = function ($p, $o) { return Online_marker_model::story(array('pesanan' => $p, 'omzet' => $o, 'qty' => NULL)); };
check('Penanda: kalimat judul — omzet turun lebih sedikit = tiap pesanan lebih besar; arah berlawanan = justru; tanpa pembanding NULL',
	$st(-19.0, -14.0) === array('pesanan' => 'turun 19%', 'omzet' => 'Omzet per hari hanya turun 14% karena tiap pesanan bernilai lebih besar.')
	&& $st(-19.0, -25.0)['omzet'] === 'Omzet per hari turun 25% karena tiap pesanan bernilai lebih kecil.'
	&& $st(10.0, -5.0)['omzet'] === 'Omzet per hari justru turun 5% karena tiap pesanan bernilai lebih kecil.'
	&& $st(0.0, 8.0) === array('pesanan' => 'hampir sama', 'omzet' => 'Omzet per hari naik 8% karena tiap pesanan bernilai lebih besar.')
	&& $st(-5.0, -5.0)['omzet'] === 'Omzet per hari ikut turun 5%.' && $st(12.0, NULL)['omzet'] === '' && $st(NULL, NULL) === NULL);
$st = array('internal_status' => 'PROCESSING');
check('Pesanan berjalan: PROCESSING & SHIPPED yang tidak batal (COD belum dibayar tetap); PENDING, COMPLETED, CANCELED, RETURNED tidak',
	Online_running_model::running($st) && Online_running_model::running($st + array('is_paid' => FALSE))
	&& ! Online_running_model::running($st + array('is_canceled' => TRUE)) && ! Online_running_model::running(array('internal_status' => 'PENDING'))
	&& ! Online_running_model::running(array('internal_status' => 'COMPLETED')) && ! Online_running_model::running(array())
	&& Online_running_model::running(array('internal_status' => 'SHIPPED')) && ! Online_running_model::running(array('internal_status' => 'RETURNED')));
$ok  = array('jenis' => 'harga', 'judul' => 'Harga naik', 'mulai' => '2026-03-15', 'sampai' => '', 'kode_barang' => 'K-1',
	'berlaku' => 'semua');
$bad = Online_marker_model::invalid(array('jenis' => 'x', 'judul' => 'ab', 'mulai' => '2026-02-30', 'sampai' => '2026-01-01',
	'kode_barang' => 'TIDAK-ADA', 'berlaku' => 'retail'), array('K-1' => 'Produk'));
check('Penanda: isian sah lolos; jenis, judul pendek, tanggal salah, selesai sebelum mulai, barang asing & kanal bukan grup ditolak',
	Online_marker_model::invalid($ok, array('K-1' => 'Produk')) === array()
	&& array_keys($bad) === array('jenis', 'judul', 'mulai', 'sampai', 'kode_barang', 'berlaku')
	&& array_keys(Online_marker_model::invalid(array('sampai' => '2026-03-01') + $ok, array('K-1' => 'Produk'))) === array('sampai'));
$now = array('pembeli' => 10, 'baru' => 7, 'kembali' => 3, 'omzet' => 80.0);
$was = array('pembeli' => 10, 'baru' => 4, 'kembali' => 6, 'omzet' => 100.0);
$tip = Online_analytics_model::advice($now, $was, 4, 2, 'Paling ramai Selasa 20.00–20.59 (3 pesanan)');
check('Rekomendasi: urut prioritas, angka dari laporan (kembali 60% → 30%, omzet turun 20%)',
	array_keys($tip) === array('waktunya', 'menghilang', 'kembali', 'omzet', 'jam', 'baru') && $tip['waktunya']['n'] === '4'
	&& $tip['kembali']['n'] === '30%' && strpos($tip['kembali']['teks'], 'Dari 60% ke 30%') === 0 && $tip['omzet']['n'] === '−20%'
	&& $tip['jam']['n'] === NULL && strpos($tip['jam']['judul'], 'Paling ramai Selasa') === 0);
$zero = array('pembeli' => 0, 'baru' => 0, 'kembali' => 0, 'omzet' => 0.0);
check('Rekomendasi: tanpa data → kosong; omzet naik tidak memicu saran omzet',
	Online_analytics_model::advice($zero, $zero, 0, 0, '') === array()
	&& ! isset(Online_analytics_model::advice(array('omzet' => 120.0) + $was, $was, 0, 0, '')['omzet']));
$loyal = function ($n, $lama, $n_prev, $lama_prev) {
	return Online_analytics_model::loyal(array('pembeli' => $n, 'lama' => $lama), array('pembeli' => $n_prev, 'lama' => $lama_prev));
};
list($a, $b) = array($loyal(20, 7, 10, 3), $loyal(10, 2, 0, 0));
check('Pelanggan lama: per 10 pembeli dibulatkan (35% → 4), banding naik/turun/sama, periode lalu kosong',
	$a['ten'] === 4 && $a['ten_prev'] === 3 && $a['ubah'] === 'Naik dari 30% di periode lalu.'
	&& $loyal(10, 1, 10, 3)['ubah'] === 'Turun dari 30% di periode lalu.' && $loyal(20, 6, 10, 3)['ubah'] === 'Sama dengan periode lalu (30%).'
	&& $b['ten'] === 2 && $b['ten_prev'] === NULL && $b['ubah'] === 'Periode lalu belum ada pembeli.' && $loyal(0, 0, 0, 0)['ten'] === NULL);
$days = function (array $recent, $base) {
	$n = array();
	for ($k = 4; $k <= 17; $k++) $n[date('Y-m-d', strtotime('2026-03-24 -'.$k.' days'))] = $base;
	foreach ($recent as $k => $v) $n[date('Y-m-d', strtotime('2026-03-24 -'.($k + 1).' days'))] = $v;
	return $n;
};
$gap = Online_marker_model::gap_of($days(array(3, 0, 2), 40), '2026-03-24');
check('Hari sepi: 3 hari terakhir < 25% dari 14 hari sebelumnya → rentang, min–maks & rata-rata pembanding; normal / volume kecil → NULL',
	$gap === array('dari' => '2026-03-21', 'sampai' => '2026-03-23', 'min' => 0, 'max' => 3, 'base_dari' => '2026-03-07',
		'base_sampai' => '2026-03-20', 'avg' => 40) && Online_marker_model::gap_of($days(array(9, 10, 10), 40), '2026-03-24') !== NULL
	&& Online_marker_model::gap_of($days(array(10, 10, 11), 40), '2026-03-24') === NULL
	&& Online_marker_model::gap_of($days(array(0, 0, 0), 3), '2026-03-24') === NULL && Online_marker_model::gap_of(array(), '2026-03-24') === NULL);

echo $failures ? $failures.' FAILED'.PHP_EOL : 'ALL PASSED'.PHP_EOL;
exit($failures ? 1 : 0);
