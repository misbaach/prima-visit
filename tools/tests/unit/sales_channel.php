<?php
/**
 * Unit test Sales_channel (kanal Laporan Analitik gabungan, migrasi 117; penanda berkanal, migrasi 118) + metode murni
 * Sales_channel_model (pelanggan lama, Yang perlu diperhatikan — PR 2B), tanpa database:
 *   php tools/tests/unit/sales_channel.php      (atau: bash tools/tests/run.sh unit)
 */

define('BASEPATH', dirname(__DIR__, 3).'/system/');
define('APPPATH', dirname(__DIR__, 3).'/application/');
class MY_Model {}   // cukup untuk memuat method statis model
require_once APPPATH.'libraries/Sales_channel.php';
require_once APPPATH.'models/Sales_channel_model.php';
require_once APPPATH.'helpers/format_helper.php';

$failures = 0;
function check($label, $ok)
{
	global $failures;
	echo ($ok ? 'PASS ' : 'FAIL ').$label.PHP_EOL;
	if ( ! $ok) $failures++;
}

$all    = array('analitik.retail', 'analitik.pdc', 'analitik.online', 'performa.view');
$tl     = array('analitik.retail', 'performa.view');
$pdc    = array('analitik.pdc', 'analitik.online', 'pdc.sales');
$admin  = Sales_channel::allowed($all);
$tlc    = Sales_channel::allowed($tl);
$pdcc   = Sales_channel::allowed($pdc);

check('Admin/MR: empat kanal urut Retail, PDC, Shopee, Tokopedia', $admin === array('retail', 'pdc', 'shopee', 'tokopedia'));
check('TL: hanya Retail', $tlc === array('retail'));
check('Admin & Supervisor PDC: PDC + Shopee + Tokopedia', $pdcc === array('pdc', 'shopee', 'tokopedia'));
check('Tanpa izin analitik: tidak ada kanal', Sales_channel::allowed(array('performa.view')) === array());

$r = Sales_channel::resolve('online', $admin);
check('Pilih Online → Shopee + Tokopedia', $r['pick'] === 'online' && $r['channels'] === array('shopee', 'tokopedia'));
$r = Sales_channel::resolve('pdc', $admin);
check('Pilih satu kanal → hanya kanal itu', $r['channels'] === array('pdc'));
$r = Sales_channel::resolve('retail', $pdcc);
check('Kanal yang tidak diizinkan (Admin PDC minta Retail) → Semua yang boleh', $r['pick'] === 'semua' && $r['channels'] === $pdcc);
$r = Sales_channel::resolve('offline', $pdcc);
check('Admin PDC pilih Offline → hanya PDC', $r['channels'] === array('pdc'));
$r = Sales_channel::resolve('<script>', $admin);
check('Pilihan tidak dikenal → Semua', $r['pick'] === 'semua' && $r['channels'] === $admin);

$o = Sales_channel::options('semua', $admin);
check('Admin: tab Semua | Offline | Online, tanpa sub-kanal', $o['tabs'] === array('semua' => 'Semua', 'offline' => 'Offline', 'online' => 'Online')
	&& $o['subs'] === array());
$o = Sales_channel::options('offline', $admin);
check('Admin buka Offline: sub-kanal Retail · PDC', $o['subs'] === array('retail', 'pdc') && $o['group'] === 'offline');
$o = Sales_channel::options('shopee', $admin);
check('Admin pilih Shopee: grup Online tetap terbuka', $o['group'] === 'online' && $o['subs'] === array('shopee', 'tokopedia'));
$o = Sales_channel::options('semua', $pdcc);
check('Admin PDC: grup satu kanal memakai nama kanal (Semua | Primaderma Center | Online)',
	$o['tabs'] === array('semua' => 'Semua', 'offline' => 'Primaderma Center', 'online' => 'Online'));
$o = Sales_channel::options('semua', $tlc);
check('TL: tanpa bilah kanal sama sekali', $o['tabs'] === array() && $o['subs'] === array());
check('Penanda berlaku: semua = kanal terpilih; Online/Offline dipotong ke kanal terpilih (TL + penanda Online → kosong)',
	Sales_channel::scope('semua', array('retail', 'shopee')) === array('retail', 'shopee')
	&& Sales_channel::scope('online', array('retail', 'pdc', 'shopee', 'tokopedia')) === array('shopee', 'tokopedia')
	&& Sales_channel::scope('offline', array('pdc', 'tokopedia')) === array('pdc') && Sales_channel::scope('online', array('retail')) === array());
check('Grup dari kanal: urut kemunculan, tanpa ganda', Sales_channel::groups(array('shopee', 'retail', 'pdc')) === array('online', 'offline')
	&& Sales_channel::groups(array()) === array());

// pelanggan lama: c1 belanja 1× di Retail (periode ini) + 1× PDC dulu → lama di total, baru di tiap kanal; c2 2× Retail; o9 sekali online
$L = Sales_channel_model::loyal_of(array('retail' => array('c1' => 1, 'c2' => 1), 'shopee' => array('o9' => 1)),
	array('retail' => array('c1' => 1, 'c2' => 2), 'pdc' => array('c1' => 1), 'shopee' => array('o9' => 1)));
check('Pelanggan lama: per kanal dari pesanan kanal itu (Retail 1 dari 2), total lintas kanal dihitung sekali (2 dari 3)',
	$L['per']['retail'] === array('pembeli' => 2, 'lama' => 1) && $L['per']['shopee'] === array('pembeli' => 1, 'lama' => 0)
	&& $L['pembeli'] === 3 && $L['lama'] === 2);
$tot = function ($r, $s) { return array('per' => array('retail' => array('barang' => $r), 'shopee' => array('barang' => $s))); };
$A = Sales_channel_model::attention($tot(80, 50), $tot(100, 50), array('stores' => array('sepi' => 3, 'menurun' => 2),
	'impact' => array('judul' => 'Harga naik', 'berlaku' => 'semua', 'kalimat' => 'turun 8%', 'ubah' => -8),
	'loyal' => array('per' => array('retail' => 1, 'shopee' => 1), 'pembeli' => 10, 'lama' => 4),
	'loyal_prev' => array('per' => array(), 'pembeli' => 10, 'lama' => 6)));
check('Yang perlu diperhatikan: toko sepi, kanal turun ≥ 10% (Retail −20%, Shopee tetap), dampak penanda, porsi pelanggan lama turun 20 poin',
	array_column($A, 'link') === array('toko', 'kanal:retail', 'dampak', 'kembali') && $A[0]['judul'] === '3 toko sepi'
	&& $A[0]['teks'] === 'Toko aktif dengan BA bertugas, tanpa LogBook di periode ini · 2 toko lain menurun.'
	&& $A[1]['judul'] === 'Barang terjual Retail turun 20%' && $A[1]['teks'] === '80 barang, periode lalu 100. Kanal terbesar, jadi paling terasa di total.'
	&& $A[2]['judul'] === 'Setelah “Harga naik”, pesanan per hari turun 8%' && $A[2]['tag'] === 'semua'
	&& $A[3]['judul'] === 'Porsi pelanggan lama turun dari 60% ke 40%' && $A[3]['tag'] === 'semua');
check('Lencana butir (revisi UI R3): jumlah toko netral, ▼ persen kanal & dampak turun, porsi pelanggan lama kini',
	array_map(function ($a) { return $a['angka'].' '.$a['nada']; }, $A) === array('3 netral', '▼20% turun', '▼8% turun', '40% turun'));
$per = function (array $b) { return array('per' => array_map(function ($n) { return array('barang' => $n); }, $b)); };
$D = Sales_channel_model::attention($per(array('retail' => 70, 'pdc' => 9, 'shopee' => 45, 'tokopedia' => 5)),
	$per(array('retail' => 100, 'pdc' => 10, 'shopee' => 50, 'tokopedia' => 10)), array());
$E = Sales_channel_model::attention($per(array('retail' => 0, 'pdc' => 0)), $per(array('retail' => 4, 'pdc' => 2)), array());
check('Kanal turun: terdalam dulu (Tokopedia −50%, Retail −30%, Shopee −10%; PDC −10% ikut, urutan seri tetap); terdalam & kanal terbesar diberi keterangan; seri / semua 0 tanpa keterangan',
	array_column($D, 'link') === array('kanal:tokopedia', 'kanal:retail', 'kanal:pdc', 'kanal:shopee')
	&& $D[0]['teks'] === '5 barang, periode lalu 10. Penurunan terbesar di antara kanal.'
	&& $D[1]['teks'] === '70 barang, periode lalu 100. Kanal terbesar, jadi paling terasa di total.' && $D[3]['teks'] === '45 barang, periode lalu 50.'
	&& array_column($E, 'teks') === array('0 barang, periode lalu 4.', '0 barang, periode lalu 2.'));
check('Yang perlu diperhatikan: turun < 10%, pembanding 0, toko normal, porsi turun < 5 poin → kosong; hanya toko menurun → judul menurun',
	Sales_channel_model::attention($tot(91, 5), $tot(100, 0), array('stores' => array('sepi' => 0, 'menurun' => 0),
		'loyal' => array('per' => array('retail' => 1), 'pembeli' => 100, 'lama' => 57), 'loyal_prev' => array('pembeli' => 100, 'lama' => 60))) === array()
	&& Sales_channel_model::attention($tot(1, 1), $tot(1, 1), array('stores' => array('sepi' => 0, 'menurun' => 2)))[0]['judul'] === '2 toko menurun');

$O = Sales_channel_model::attention($tot(1, 1), $tot(1, 1), array('stores' => array('sepi' => 1, 'menurun' => 0),
	'online' => array('tag' => 'shopee', 'gap' => TRUE, 'due' => 4, 'gone' => 2, 'buyers' => TRUE, 'sync' => FALSE),
	'impact' => array('judul' => 'Promo', 'berlaku' => 'online', 'kalimat' => 'naik 5%', 'ubah' => 5)));
check('Yang perlu diperhatikan: butir online sesudah kanal turun, sebelum dampak; tanpa pdc.settings / pdc.online tanpa tombol',
	array_column($O, 'link') === array('toko', '', 'pembeli:waktunya', 'pembeli:menghilang', 'dampak') && $O[1]['tag'] === 'shopee'
	&& $O[2]['judul'] === 'Pembeli online sudah waktunya belanja lagi' && $O[3]['judul'] === 'Pembeli online mulai menghilang'
	&& array_map(function ($a) { return $a['angka'].' '.$a['nada']; }, $O) === array('1 netral', ' peringatan', '4 netral', '2 netral', '▲5% naik')
	&& array_column(Sales_channel_model::attention($tot(1, 1), $tot(1, 1), array('online' => array('tag' => 'online', 'gap' => FALSE,
		'due' => 0, 'gone' => 3, 'buyers' => FALSE, 'sync' => TRUE))), 'link') === array(''));

// produk teratas: kunci sama digabung lintas kanal, urut jumlah (seri → kunci), nama dari kanal pertama, maks. 5
$T = Sales_channel_model::top_of(array('retail' => array(array('k' => 'A1', 'nama' => 'Sunscreen', 'qty' => '3')),
	'pdc' => array(array('k' => 'A1', 'nama' => 'SUNSCREEN SPF 50 30ML', 'qty' => '2.00'), array('k' => 'B2', 'nama' => 'Toner', 'qty' => '5')),
	'shopee' => array_map(function ($i) { return array('k' => 'S'.$i, 'nama' => 'X', 'qty' => '1'); }, range(1, 5))));
check('Produk teratas: A1 Retail 3 + PDC 2 = 5 setara B2 (urut kunci), nama Retail, per kanal tercatat, hanya 5 barang',
	array_column($T, 'k') === array('A1', 'B2', 'S1', 'S2', 'S3') && $T[0]['nama'] === 'Sunscreen'
	&& $T[0]['per'] === array('retail' => 3.0, 'pdc' => 2.0) && $T[0]['qty'] === 5.0);
$T = Sales_channel_model::top_of(array('retail' => array(array('k' => 'A1', 'nama' => 'Sunscreen', 'qty' => '3', 'id' => '7')),
	'shopee' => array_map(function ($i) { return array('k' => 'S'.$i, 'nama' => 'X', 'qty' => '1'); }, range(1, 6))), 0);
check('Tab Produk (PR 6): batas 0 = semua barang (7), id produk Retail ikut, barang tanpa Retail id NULL',
	count($T) === 7 && $T[0]['id'] === 7 && $T[1]['id'] === NULL);
$I = array(array('k' => 'A1', 'nama' => 'Sunscreen', 'qty' => 9.0, 'prev' => 10.0), array('k' => 'B2', 'nama' => 'Toner', 'qty' => 5.0, 'prev' => 1.0),
	array('k' => 'C3', 'nama' => 'Serum', 'qty' => 2.0, 'prev' => 0.0));
$keys = function (array $l) { return implode(',', array_column($l, 'k')); };
check('Tab Produk: urut naik (B2 +4, C3 +2, A1 −1), turun (A1, C3, B2), cari nama / kode tanpa huruf besar-kecil',
	$keys(Sales_channel_model::pick_items($I, '', 'naik')) === 'B2,C3,A1' && $keys(Sales_channel_model::pick_items($I, '', 'turun')) === 'A1,C3,B2'
	&& $keys(Sales_channel_model::pick_items($I, 'toner', '')) === 'B2' && $keys(Sales_channel_model::pick_items($I, 'c3', '')) === 'C3');
check('Tab Produk: urut A–Z menurut nama', $keys(Sales_channel_model::pick_items($I, '', 'az')) === 'C3,A1,B2');

// Gabungkan varian (28 Des 2026): nama sama setelah ukuran di akhir dibuang (135 ml, 12.5 gr, 30G); satu varian tetap barisnya
$V = Sales_channel_model::merge_variants(array(
	array('k' => 'K30', 'nama' => 'Krim Uji 30G', 'qty' => 6.0, 'prev' => 1.0, 'per' => array('shopee' => 6.0), 'id' => NULL),
	array('k' => 'T1', 'nama' => 'Toner Uji 135 ml', 'qty' => 5.0, 'prev' => 5.0, 'per' => array('retail' => 5.0), 'id' => 3),
	array('k' => 'K12', 'nama' => 'KRIM UJI 12.5 gr', 'qty' => 4.0, 'prev' => 2.0, 'per' => array('retail' => 1.0, 'shopee' => 3.0), 'id' => 4)));
check('Gabungkan varian: Krim Uji 30G + 12.5 gr jadi satu baris (10 barang, per kanal & pembanding dijumlah), Toner tetap',
	$keys($V) === '~KRIM UJI,T1' && $V[0]['nama'] === 'Krim Uji' && $V[0]['qty'] === 10.0 && $V[0]['prev'] === 3.0
	&& $V[0]['per'] === array('shopee' => 9.0, 'retail' => 1.0) && $keys($V[0]['items']) === 'K30,K12' && $V[0]['id'] === NULL
	&& ! isset($V[1]['items']) && Sales_channel_model::base_name('Serum 15 ml') === 'Serum'
	&& Sales_channel_model::base_name('SPF 34 PA++++') === 'SPF 34 PA++++');
$S = Sales_channel_model::item_summary(array_merge($V, array_map(function ($i) {
	return array('k' => 'X'.$i, 'nama' => 'X', 'qty' => 1.0, 'prev' => 0.0, 'per' => array('shopee' => 1.0)); }, range(1, 10))));
check('Ringkasan tab Produk: 12 produk, 25 barang, 10 teratas = 23 barang (92%), Shopee terbesar di 11 produk',
	$S['produk'] === 12 && $S['barang'] === 25.0 && round($S['top10']) == 92 && $S['kanal'] === 'shopee' && $S['menang'] === 11
	&& Sales_channel_model::item_summary($V)['top10'] === NULL);

// kesimpulan eksekutif: total, lalu per grup (≥ 2 grup) atau per kanal (satu grup)
$K = function (array $n) { return array('per' => array_map(function ($b) { return array('barang' => $b); }, $n), 'barang' => array_sum($n)); };
check('Kesimpulan: total naik, per grup Offline (Retail + PDC) & Online; pembanding 0 → belum ada pembanding; satu grup → per kanal',
	Sales_channel_model::conclusion($K(array('retail' => 6, 'pdc' => 3, 'shopee' => 2)), $K(array('retail' => 1, 'pdc' => 0, 'shopee' => 0)),
		array('retail', 'pdc', 'shopee')) === 'Penjualan naik 1000%. Offline naik 800%, Shopee belum ada pembanding.'
	&& Sales_channel_model::conclusion($K(array('shopee' => 9, 'tokopedia' => 10)), $K(array('shopee' => 10, 'tokopedia' => 10)),
		array('shopee', 'tokopedia')) === 'Penjualan turun 5%. Shopee turun 10%, Tokopedia tetap.'
	&& Sales_channel_model::conclusion($K(array('retail' => 0)), $K(array('retail' => 0)), array('retail')) === 'Penjualan belum ada.');

// tab Pelanggan: c1 di Retail + PDC + Online, c2 & c4 di Retail + PDC, c3 di PDC + Online, o9 hanya Online
$O = Sales_channel_model::overlap_of(array('retail' => array('c1' => 1, 'c2' => 2, 'c4' => 1), 'pdc' => array('c1' => 1, 'c2' => 1, 'c3' => 1, 'c4' => 1),
	'online' => array('c1' => 3, 'c3' => 1, 'o9' => 1)));
check('Tab Pelanggan: per sumber 3 · 4 · 3, unik 5, 4 di > 1 sumber; irisan terbanyak dulu',
	$O['per'] === array('retail' => 3, 'pdc' => 4, 'online' => 3) && $O['pembeli'] === 5 && $O['lintas'] === 4
	&& $O['combos'] === array('retail+pdc' => 2, 'retail+pdc+online' => 1, 'pdc+online' => 1));
check('Tab Pelanggan: satu sumber → tanpa irisan', Sales_channel_model::overlap_of(array('retail' => array('c1' => 1)))['lintas'] === 0);

// tab Waktu: Selasa 03.00 (2) & Sabtu 22.00 (1) ke kolom Luar; skala warna hanya dari jam buka (Selasa 09.00 = 3)
$G = Sales_channel_model::open_grid(array('cells' => array(1 => array(), 2 => array(3 => 2, 9 => 3), 6 => array(21 => 1, 22 => 1)), 'max' => 3));
check('Tab Waktu: sumbu 08–21, di luar jam buka → Luar per hari, maks dari jam buka', $G['hours'] === range(8, 21) && $G['max'] === 3
	&& $G['luar'] === array(1 => 0, 2 => 2, 6 => 1) && $G['cells'] === array(1 => array(), 2 => array(9 => 3), 6 => array(21 => 1)));
check('Tab Waktu: semua di luar jam buka → maks 0', Sales_channel_model::open_grid(array('cells' => array(1 => array(4 => 5)), 'max' => 5))['max'] === 0);

exit($failures ? 1 : 0);
