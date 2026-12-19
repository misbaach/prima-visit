<?php
/**
 * Unit test ekspor bulanan live selling PDC (migrasi 085), tanpa database — data rekaan, bukan file toko asli:
 * pembaca CSV (Live_export_parser), pencocokan dengan laporan harian (Live_export_match), periode penanggung jawab
 * (Pdc_live_setting_model::host_periods / holder_on), tanggal kunci (Pdc_live_export_model::unlock_date), omzet final per BA
 * (Pdc_live_export_model::_credit) & alur status verifikasi (Pdc_live_review_model, migrasi 086):
 * php tools/tests/unit/live_ekspor.php   (atau: bash tools/tests/run.sh unit)
 */

define('BASEPATH', dirname(__DIR__, 3).'/system/');
define('APPPATH', dirname(__DIR__, 3).'/application/');
class MY_Model {}   // model hanya dipakai lewat metode statis
require_once APPPATH.'core/Domain_exception.php';
require_once APPPATH.'helpers/format_helper.php';
require_once APPPATH.'libraries/Live_export_parser.php';
require_once APPPATH.'models/Pdc_live_export_model.php';
require_once APPPATH.'models/Pdc_live_review_model.php';

class Credit_probe extends Pdc_live_export_model {
	public static function credit(array &$out, $user_id, array $c) { self::_credit($out, $user_id, $c); }
}

$failures = 0;
function check($label, $ok)
{
	global $failures;
	echo ($ok ? 'PASS ' : 'FAIL ').$label.PHP_EOL;
	if ( ! $ok) $failures++;
}

/** Tulis $text ke file sementara lalu parse(); @return array|string hasil, atau pesan galat */
function parse_text($text, $month = NULL)
{
	$file = tempnam(sys_get_temp_dir(), 'lve');
	file_put_contents($file, $text);
	try{
		$x = Live_export_parser::parse($file);
		return $month ? Live_export_parser::fit($x, $month) : $x;
	}
	catch (Domain_exception $e){
		return $e->getMessage();
	}
	finally{
		unlink($file);
	}
}

$tt_head = "Room ID,Room Title,Start Time,End Time,Duration,Attributed GMV,Attributed items sold,Attributed orders,Attributed SKU orders,"
	."Customers,AOV,Views,Impressions,New followers,Comments,Shares\n";
$tiktok = "2030-03-01 ~ 2030-03-31,,,,\n,,,\n".$tt_head
	."1000000000000000001,Sesi pagi,2030-03-02 10:00:00,2030-03-02 11:00:30,1h00m,\"Rp75,400.00\",3,2,2,2,\"Rp37,700.00\",120,900,1,4,0\n"
	."1000000000000000002,\"Judul, pakai koma\",2030-03-05 20:00:00,2030-03-05 21:30:00,1h30m,\"Rp1,234,567.50\",10,8,8,7,Rp0.00,\"1,500\",9,2,3,1\n"
	."1.00E+18,Rusak Excel,2030-03-06 10:00:00,2030-03-06 11:00:00,1h00m,Rp0.00,0,0,0,0,Rp0.00,0,0,0,0,0\n"
	."1000000000000000001,Ganda,2030-03-07 10:00:00,2030-03-07 11:00:00,1h00m,Rp0.00,0,0,0,0,Rp0.00,0,0,0,0,0\n"
	.",,,,\n"
	."1000000000000000003,Lewat bulan,2030-04-01 09:00:00,2030-04-01 10:00:00,1h00m,Rp100.00,1,1,1,1,Rp100.00,5,5,0,0,0\n";

$x = parse_text($tiktok);
check('TikTok: platform & periode baris 1', is_array($x) && $x['platform'] === 'tiktok' && $x['periode'] === array('2030-03-01', '2030-03-31'));
check('TikTok: 3 sesi terbaca (baris kosong dilewati)', is_array($x) && count($x['sesi']) === 3);
check('TikTok: Room ID rusak Excel & Room ID ganda ditolak', is_array($x) && count($x['ditolak']) === 2
	&& strpos($x['ditolak'][0][1], 'Excel') !== FALSE && strpos($x['ditolak'][1][1], 'ganda') !== FALSE);
check('TikTok: durasi dari jam mulai–selesai (sampai detik)', is_array($x) && $x['sesi'][0]['durasi_detik'] === 3630);
check('TikTok: GMV gaya Inggris "Rp1,234,567.50" → 1.234.568', is_array($x) && $x['sesi'][1]['gmv'] === 1234568);
check('TikTok: judul berkoma dalam tanda kutip utuh', is_array($x) && $x['sesi'][1]['judul'] === 'Judul, pakai koma');
check('TikTok: angka "1,500" → 1500', is_array($x) && $x['sesi'][1]['penonton'] === 1500);
check('TikTok: ringkasan omzet = jumlah GMV', is_array($x) && $x['ringkasan']['omzet'] === 75400 + 1234568 + 100);

$f = parse_text($tiktok, '2030-03');
check('fit TikTok: sesi April ditolak, ringkasan dihitung ulang', is_array($f) && count($f['sesi']) === 2 && count($f['ditolak']) === 3
	&& $f['ringkasan']['omzet'] === 75400 + 1234568 && $f['ringkasan']['sesi'] === 2 && ! $f['peringatan']);
$partial = parse_text(str_replace('2030-03-01 ~ 2030-03-31', '2030-03-01 ~ 2030-03-20', $tiktok), '2030-03');
check('fit TikTok: periode file tidak sebulan penuh → peringatan', is_array($partial) && count($partial['peringatan']) === 1);
check('fit TikTok: tidak ada sesi di bulan dipilih → galat', is_string(parse_text($tiktok, '2030-05')));
$empty = parse_text("2030-03-01 ~ 2030-03-31\n\n".$tt_head, '2030-03');
check('fit TikTok: ekspor tanpa sesi tetap sah (tidak live)', is_array($empty) && $empty['ringkasan']['omzet'] === 0 && ! $empty['sesi']);
$semi = parse_text("\xEF\xBB\xBF".str_replace(',', ';', "2030-03-01 ~ 2030-03-31\n".$tt_head
	."1000000000000000009;Tes;2030-03-02 10:00:00;2030-03-02 10:30:00;0h30m;Rp500;1;1;1;1;Rp500;1;1;0;0;0\n"));
check('CSV ber-BOM & berpemisah titik koma terbaca', is_array($semi) && count($semi['sesi']) === 1 && $semi['sesi'][0]['durasi_detik'] === 1800);

$sp_head = "Periode Data,User Id,Penjualan(Pesanan Dibuat),Penjualan(Pesanan Siap Dikirim),Pesanan(Pesanan Dibuat),Pesanan(Pesanan Siap Dikirim),"
	."Produk Terjual(Pesanan Dibuat),Produk Terjual(Pesanan Siap Dikirim),,Jumlah Livestream,Jumlah Durasi Livestream,Penonton,Komentar,"
	."Tambah ke Keranjang,Persentase Klik,Persentase Klik\n";
$shopee = ",,Transaksi – Tinjauan,,,,,,,Kunjungan,,,\n".$sp_head
	."01-03-2030 - 31-03-2030,9900000001,Rp2.500.000,Rp2.100.000,20,18,25,22,,12,37j56m59d,1.250,-,300,\"12,5%\",\"1,0%\"\n"
	.",,,,,,,\n,,,,,,,,,,Kunjungan - Sumber Penonton - Toko Saya\n";
$s = parse_text($shopee);
check('Shopee: platform, User Id & periode dd-mm-yyyy', is_array($s) && $s['platform'] === 'shopee' && $s['user_id'] === '9900000001'
	&& $s['periode'] === array('2030-03-01', '2030-03-31'));
check('Shopee: omzet final = Pesanan Siap Dikirim, Pesanan Dibuat tetap dicatat', is_array($s) && $s['ringkasan']['omzet'] === 2100000
	&& $s['ringkasan']['omzet_dibuat'] === 2500000);
check('Shopee: durasi "37j56m59d" → detik, "-" → 0, "1.250" → 1250', is_array($s) && $s['ringkasan']['durasi_detik'] === 37 * 3600 + 56 * 60 + 59
	&& $s['ringkasan']['komentar'] === 0 && $s['ringkasan']['penonton'] === 1250 && $s['ringkasan']['sesi'] === 12);
check('fit Shopee: tepat sebulan → lolos', is_array(parse_text($shopee, '2030-03')));
check('fit Shopee: bulan lain → galat periode', is_string(parse_text($shopee, '2030-04')));
check('fit Shopee: periode setengah bulan → galat', is_string(parse_text(str_replace('31-03-2030', '15-03-2030', $shopee), '2030-03')));
check('Shopee: durasi tidak terbaca → galat', is_string(parse_text(str_replace('37j56m59d', '37:56:59', $shopee))));

check('File bukan ekspor → galat format', strpos((string) parse_text("nama,alamat\nA,B\n"), 'Format file tidak dikenali') === 0);
check('Kolom wajib hilang → galat menyebut kolomnya', strpos((string) parse_text(str_replace('Attributed GMV', 'GMV', $tiktok)), 'Attributed GMV') !== FALSE);
check('number_id "1.234,50" → 1234 (desimal dibuang)', Live_export_parser::number_id('1.234,50') === 1234);
check('duration_id "56m59d" → 3419, "abc" → NULL', Live_export_parser::duration_id('56m59d') === 3419 && Live_export_parser::duration_id('abc') === NULL);

// ---------------------------------------------------------------- pencocokan
$sess = function ($mulai, $secs) { return array('mulai' => $mulai, 'durasi_detik' => $secs); };
$m = Live_export_match::tiktok(
	array($sess('2030-03-02 10:00:00', 3600), $sess('2030-03-02 14:00:00', 1800), $sess('2030-03-03 20:00:00', 1200)),
	array($sess('2030-03-02 10:05:00', 3500), $sess('2030-03-02 09:58:00', 3600), $sess('2030-03-02 14:20:00', 1800),
		$sess('2030-03-03 20:10:00', 600 + 1200 + 1)));
$status = array_column($m, 'status');
check('TikTok: laporan terdekat dipasangkan dulu (09.58 bukan 10.05)', $m[0]['laporan']['mulai'] === '2030-03-02 09:58:00' && $m[0]['status'] === 'cocok');
check('TikTok: laporan 10.05 tersisa → "tidak ada di ekspor"', $m[1]['ekspor'] === NULL && $m[1]['status'] === 'tanpa_ekspor');
check('TikTok: selisih jam mulai 20 menit → tidak dipasangkan', in_array('tanpa_laporan', $status, TRUE)
	&& count(array_filter($status, function ($s) { return $s === 'tanpa_ekspor'; })) === 2);
check('TikTok: durasi beda > 10 menit → "durasi"', $m[count($m) - 1]['status'] === 'durasi');
check('TikTok: jumlah tanda = baris yang tidak cocok', Live_export_match::flags('tiktok', $m) === count($m) - 1);

$sum = array('sesi' => 2, 'durasi_detik' => 10000);
check('Shopee: sesi sama & durasi beda ≤ 5% → tanpa tanda', Live_export_match::shopee($sum, array($sess('x', 5000), $sess('y', 5400)))['tanda'] === array());
check('Shopee: durasi beda > 5% → tanda durasi', Live_export_match::shopee($sum, array($sess('x', 5000), $sess('y', 5600)))['tanda'] === array('durasi'));
check('Shopee: jumlah live berbeda → tanda sesi', Live_export_match::shopee($sum, array($sess('x', 10000)))['tanda'] === array('sesi'));
check('Shopee: ekspor 0 detik tapi ada laporan → tanda', Live_export_match::flags('shopee',
	Live_export_match::shopee(array('sesi' => 0, 'durasi_detik' => 0), array($sess('x', 60)))) === 2);

// ---------------------------------------------------------------- penanggung jawab & tanggal kunci
$p = Pdc_live_setting_model::host_periods(array(
	array('akun_id' => '1', 'user_id' => '5', 'berlaku_sejak' => '2030-03-01'),
	array('akun_id' => '1', 'user_id' => '6', 'berlaku_sejak' => '2030-03-16'),
	array('akun_id' => '2', 'user_id' => NULL, 'berlaku_sejak' => '2030-02-01')));
check('host_periods: BA lama sampai sehari sebelum pergantian', $p[0]['user_id'] === 5 && $p[0]['sampai'] === '2030-03-15');
check('host_periods: penanggung jawab terakhir masih berlaku', $p[1]['sampai'] === '9999-12-31' && $p[2]['sampai'] === '9999-12-31' && $p[2]['user_id'] === NULL);
check('Tanggal kunci November → 15 Desember', Pdc_live_export_model::unlock_date('2030-11') === '2030-12-15');
check('Tanggal kunci Desember → 15 Januari tahun berikutnya', Pdc_live_export_model::unlock_date('2030-12') === '2031-01-15');

// ---------------------------------------------------------------- omzet final per BA & verifikasi (Tahap 2b)
$rows = array(array('akun_id' => '1', 'user_id' => '5', 'berlaku_sejak' => '2030-03-01'),
	array('akun_id' => '1', 'user_id' => '6', 'berlaku_sejak' => '2030-03-16'), array('akun_id' => '1', 'user_id' => NULL, 'berlaku_sejak' => '2030-03-25'));
check('holder_on: sebelum penanggung jawab pertama → NULL', Pdc_live_setting_model::holder_on($rows, 1, '2030-02-28') === NULL);
check('holder_on: hari pergantian milik BA baru', Pdc_live_setting_model::holder_on($rows, 1, '2030-03-15') === 5
	&& Pdc_live_setting_model::holder_on($rows, 1, '2030-03-16') === 6);
check('holder_on: "tanpa BA" setelah dilepas & akun lain → NULL', Pdc_live_setting_model::holder_on($rows, 1, '2030-03-31') === NULL
	&& Pdc_live_setting_model::holder_on($rows, 2, '2030-03-10') === NULL);
$out = array();
foreach (array(array(5, 'tiktok', 'Toko A', 100, 2), array(6, 'tiktok', 'Toko A', 50, 1), array(5, 'shopee', 'Toko B', 300, 4),
	array(5, 'tiktok', 'Toko A', 25, 1), array(0, 'tiktok', 'Toko A', 10, 1)) as $c)
	Credit_probe::credit($out, $c[0], array('platform' => $c[1], 'toko' => $c[2], 'omzet' => $c[3], 'pesanan' => $c[4]));
check('Omzet final: TikTok & Shopee dijumlah per BA', $out[5]['tiktok'] === 125 && $out[5]['shopee'] === 300 && $out[5]['total'] === 425
	&& $out[5]['pesanan'] === 7);
check('Omzet final: akun tidak dobel, BA lain & tanpa BA terpisah', $out[5]['akun'] === array('Toko A', 'Toko B') && $out[6]['total'] === 50
	&& $out[0]['total'] === 10);
$next = function ($status, $aksi) { return in_array($status, Pdc_live_review_model::FROM[$aksi], TRUE) ? Pdc_live_review_model::STATUS[$aksi] : NULL; };
check('Verifikasi: terbuka → ajukan → setujui → buka → ajukan lagi', $next('terbuka', 'ajukan') === 'diajukan'
	&& $next('diajukan', 'setujui') === 'disetujui' && $next('disetujui', 'buka') === 'terbuka' && $next('terbuka', 'ajukan') === 'diajukan');
check('Verifikasi: dikembalikan boleh diajukan lagi; disetujui tidak bisa dikembalikan / diajukan', $next('diajukan', 'kembalikan') === 'dikembalikan'
	&& $next('dikembalikan', 'ajukan') === 'diajukan' && $next('disetujui', 'kembalikan') === NULL && $next('disetujui', 'ajukan') === NULL);
check('Verifikasi: hanya diajukan & disetujui yang mengunci', Pdc_live_review_model::LOCKED === array('diajukan', 'disetujui')
	&& ! array_diff(array_keys(Pdc_live_review_model::LABELS), array_keys(Pdc_live_review_model::TONES)));

echo $failures ? $failures.' FAILED'.PHP_EOL : 'ALL PASSED'.PHP_EOL;
exit($failures ? 1 : 0);
