<?php
/**
 * Unit test Jubelio_map (pemetaan sinkron POS Primaderma Center, migrasi 069), tanpa database:
 * php tools/tests/unit/jubelio_map.php   (atau: bash tools/tests/run.sh unit)
 */

define('BASEPATH', dirname(__DIR__, 3).'/system/');
define('APPPATH', dirname(__DIR__, 3).'/application/');
require_once APPPATH.'helpers/format_helper.php';
require_once APPPATH.'libraries/Jubelio_map.php';
date_default_timezone_set('Asia/Jakarta');

$failures = 0;
function check($label, $ok)
{
	global $failures;
	echo ($ok ? 'PASS ' : 'FAIL ').$label.PHP_EOL;
	if ( ! $ok) $failures++;
}

check('HP 62… → 08…', Jubelio_map::phone('6281234567890') === '081234567890');
check('HP +62 dengan spasi/strip → 08…', Jubelio_map::phone('+62 812-3456-7890') === '081234567890');
check('HP 8… tanpa 0 → 08…', Jubelio_map::phone('81234567890') === '081234567890');
check('HP 08… tetap', Jubelio_map::phone('0812 3456 789') === '08123456789');
check('Nomor tersamar marketplace bukan customer', Jubelio_map::phone('62812****7890') === NULL);
check('Kosong / -1 / terlalu pendek / bukan HP → NULL', Jubelio_map::phone('') === NULL && Jubelio_map::phone(-1) === NULL
	&& Jubelio_map::phone('0812345') === NULL && Jubelio_map::phone('0215551234') === NULL);
check('Nomor order: customer_phone dulu, lalu shipping_phone', Jubelio_map::order_phone(array('customer_phone' => '62812****90',
	'shipping_phone' => '085712345678')) === '085712345678' && Jubelio_map::order_phone(array()) === NULL);

check('Waktu UTC Jubelio → WIB', Jubelio_map::time('2026-12-01T03:15:00.000Z') === '2026-12-01 10:15:00' && Jubelio_map::time('') === NULL);
check('Parameter tanggal → ISO UTC', Jubelio_map::iso('2026-12-01 10:15:00') === '2026-12-01T03:15:00Z');
check('Kanal POS dikenali dari channel_name / store_name', Jubelio_map::is_channel(array('channel_name' => 'jubelio-pos '), 'JUBELIO-POS')
	&& Jubelio_map::is_channel(array('store_name' => 'JUBELIO-POS'), 'JUBELIO-POS')
	&& ! Jubelio_map::is_channel(array('channel_name' => 'SHOPEE', 'store_name' => 'SHOPEE - Primaderma'), 'JUBELIO-POS'));

$order = Jubelio_map::order(array('salesorder_id' => '501', 'salesorder_no' => 'SO-1', 'contact_id' => 77, 'customer_name' => ' siti  aminah ',
	'transaction_date' => '2026-12-01T03:15:00Z', 'grand_total' => '150000.40', 'last_modified' => '2026-12-01T04:00:00Z'));
check('Order: id, nama HURUF BESAR, tanggal WIB, total dibulatkan', $order['salesorder_id'] === 501 && $order['nama_pembeli'] === 'SITI AMINAH'
	&& $order['tanggal'] === '2026-12-01 10:15:00' && $order['grand_total'] === 150000 && $order['contact_id'] === 77);
check('Order tanpa kontak/nama → NULL', Jubelio_map::order(array('salesorder_id' => 1))['contact_id'] === NULL
	&& Jubelio_map::order(array('salesorder_id' => 1))['nama_pembeli'] === NULL);

$items = Jubelio_map::items(array('items' => array(array('item_code' => 'PD-01', 'item_name' => 'Serum', 'qty' => 0, 'qty_in_base' => '2',
	'price' => '50000', 'disc_amount' => '5000', 'amount' => '95000'))));
check('Item: jumlah dari qty_in_base (bukan qty = 0)', count($items) === 1 && $items[0]['qty'] === 2.0 && $items[0]['jumlah'] === 95000);
check('Order tanpa items → daftar kosong', Jubelio_map::items(array()) === array());

$c = Jubelio_map::contact(array('contact_name' => 'budi', 'mobile' => '', 'phone' => '6285711112222', 'b_sex' => 'L', 'b_birthday' => '1990-05-06'));
check('Kontak: HP dari phone bila mobile kosong, gender & tanggal lahir', $c === array('no_hp' => '085711112222', 'nama_customer' => 'BUDI',
	'gender' => 'Laki-laki', 'tanggal_lahir' => '1990-05-06'));
check('Kontak tersamar: tanpa no_hp', ! isset(Jubelio_map::contact(array('mobile' => '62812****90', 'contact_name' => 'X'))['no_hp']));

check('Kontak: id positif dipakai; 0 / -1 (pembeli umum) / kosong → tanpa kontak', Jubelio_map::contact_id(array('contact_id' => '77')) === 77
	&& Jubelio_map::contact_id(array('contact_id' => -1)) === NULL && Jubelio_map::contact_id(array('contact_id' => 0)) === NULL
	&& Jubelio_map::contact_id(array()) === NULL && Jubelio_map::order(array('salesorder_id' => 1, 'contact_id' => -1))['contact_id'] === NULL);

$sm = Jubelio_map::salesman(array('salesmen_id' => '12', 'salesmen_name' => ' Rani   Kasir '));
check('Penjual: id & nama dirapikan; order membawa salesmen_id & penjual_dibaca', $sm === array('salesmen_id' => 12, 'nama' => 'Rani Kasir')
	&& Jubelio_map::order(array('salesorder_id' => 1, 'salesmen_id' => 12))['salesmen_id'] === 12
	&& Jubelio_map::order(array('salesorder_id' => 1))['penjual_dibaca'] === 1);
check('Penjual kosong / 0 → NULL; tanpa nama → "Penjual #id"', Jubelio_map::salesman(array('salesmen_id' => 0, 'salesmen_name' => 'X')) === NULL
	&& Jubelio_map::salesman(array()) === NULL && Jubelio_map::order(array('salesorder_id' => 1))['salesmen_id'] === NULL
	&& Jubelio_map::salesman(array('salesmen_id' => 5))['nama'] === 'Penjual #5');

$sum = function ($baru, $ubah, $cust) { return Jubelio_map::readable_summary("Order POS baru $baru, diperbarui $ubah, customer baru $cust,"
	.' tanpa nomor HP valid 0. Riwayat lengkap sejak 1 Jul 2025.'); };
check('Ringkasan mudah dibaca: hanya diperbarui / semua nol / ada yang baru', $sum(0, 1, 0) === '1 order diperbarui, tidak ada order atau customer baru.'
	&& $sum(0, 0, 0) === 'Tidak ada order atau customer baru.' && $sum(2, 0, 1) === '2 order baru, 1 customer baru.'
	&& $sum(3, 1, 0) === '3 order baru, 1 order diperbarui, tidak ada customer baru.');
check('Ringkasan bukan format sinkron (pesan galat) → apa adanya', Jubelio_map::readable_summary('HTTP 401 dari Jubelio.') === 'HTTP 401 dari Jubelio.');

// ---------------------------------------------------------------- Pembeli Online (migrasi 110) — data fiktif
$map = array('SHOPEE - Toko Uji' => 'shopee', 'Shop | Tokopedia - Toko Uji' => 'tokopedia');
check('Platform online dari store_name (tanpa beda huruf besar-kecil); toko lain / POS → NULL',
	Jubelio_map::online_platform(array('store_name' => ' shopee - toko uji '), $map) === 'shopee'
	&& Jubelio_map::online_platform(array('store_name' => 'Shop | Tokopedia - Toko Uji'), $map) === 'tokopedia'
	&& Jubelio_map::online_platform(array('store_name' => 'JUBELIO-POS'), $map) === NULL
	&& Jubelio_map::online_platform(array('channel_name' => 'SHOPEE'), $map) === NULL);
$online = array('salesorder_id' => '77', 'salesorder_no' => 'SP-77', 'transaction_date' => '2026-03-01T03:30:00.000Z', 'sub_total' => 120000,
	'total_disc' => 10000, 'shipping_cost' => 15000, 'grand_total' => 125000, 'courier' => '  Kurir   Uji ', 'is_cod' => TRUE,
	'shipping_province' => 'Jawa Barat', 'shipping_city' => 'Kota Uji', 'shipping_area' => '', 'last_modified' => '2026-03-03T01:00:00Z',
	'items' => array(
		array('item_code' => 'K-1', 'item_name' => 'Serum', 'qty' => 2, 'qty_in_base' => 0, 'price' => 50000, 'disc_amount' => 5000, 'amount' => 95000),
		array('item_code' => 'K-2', 'item_name' => 'Batal', 'qty' => 1, 'qty_in_base' => 1, 'price' => 30000, 'amount' => 30000, 'is_canceled_item' => TRUE),
		array('item_code' => 'K-3', 'item_name' => 'Toner', 'qty' => 1, 'qty_in_base' => 1, 'price' => 20000, 'amount' => 15000),
	));
$o = Jubelio_map::online_order($online);
check('Pesanan online: nilai barang = jumlah baris (tanpa ongkir & baris batal), uang & waktu lokal',
	$o['salesorder_id'] === 77 && $o['nilai_barang'] === 110000 && $o['ongkir'] === 15000 && $o['diskon'] === 10000
	&& $o['grand_total'] === 125000 && $o['tanggal'] === '2026-03-01 10:30:00' && $o['diubah_jubelio'] === '2026-03-03 08:00:00');
check('Pesanan online: kurir dirapikan, COD 1, wilayah teks asli (kosong → NULL)', $o['kurir'] === 'Kurir Uji' && $o['cod'] === 1
	&& $o['provinsi'] === 'Jawa Barat' && $o['kota'] === 'Kota Uji' && $o['kecamatan'] === NULL);
$items = Jubelio_map::online_items($online);
check('Barang online: baris batal dilewati, qty dari qty bila qty_in_base 0', count($items) === 2 && $items[0]['qty'] === 2.0
	&& $items[0]['kode_barang'] === 'K-1' && $items[0]['diskon'] === 5000 && $items[1]['qty'] === 1.0);
check('Pembeli online: buyer_id teks, username & nama apa adanya; tanpa ID → NULL',
	Jubelio_map::online_buyer(array('buyer_id' => 123456, 'username' => 'pembeli.uji', 'customer_name' => 'P***i')) ===
		array('buyer_id' => '123456', 'username' => 'pembeli.uji', 'nama' => 'P***i')
	&& Jubelio_map::online_buyer(array('buyer_id' => '7494000000000000001'))['username'] === NULL
	&& Jubelio_map::online_buyer(array('buyer_id' => 0)) === NULL && Jubelio_map::online_buyer(array()) === NULL);

echo $failures ? $failures.' FAILED'.PHP_EOL : 'ALL PASSED'.PHP_EOL;
exit($failures ? 1 : 0);
