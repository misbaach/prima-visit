<?php
/**
 * Unit test Xlsx_reader (impor penugasan BA, tanpa ekstensi zip) & pembacaan baris jadwal pabrik dengan format asli vendor
 * (cek API 7 Des 2026), tanpa database:  php tools/tests/unit/xlsx_jadwal.php   (atau: bash tools/tests/run.sh unit)
 */

define('BASEPATH', dirname(__DIR__, 3).'/system/');
define('APPPATH', dirname(__DIR__, 3).'/application/');
date_default_timezone_set('Asia/Jakarta');
class CI_Model {}
class MY_Model extends CI_Model {}
require_once APPPATH.'core/Domain_exception.php';
require_once APPPATH.'libraries/Xlsx_stream.php';
require_once APPPATH.'libraries/Xlsx_reader.php';
require_once APPPATH.'models/Ufi_jadwal_model.php';

$failures = 0;
function check($label, $ok)
{
	global $failures;
	echo ($ok ? 'PASS ' : 'FAIL ').$label.PHP_EOL;
	if ( ! $ok) $failures++;
}
function rejects($path)
{
	try{
		(new Xlsx_reader())->rows($path);
		return FALSE;
	}
	catch (Domain_exception $e){
		return TRUE;
	}
}

$tmp = sys_get_temp_dir().'/pf-xlsx-'.getmypid().'/';
@mkdir($tmp);

// ---------------------------------------------------------------- Xlsx_reader membaca berkas buatan Xlsx_stream (deflate, inlineStr)
$header = array('No', 'Kode Toko (pabrik)', 'Nama Toko', 'Kota', 'Email BA 1');
file_put_contents($tmp.'a.xlsx', (new Xlsx_stream())->build($header, array(
	array(1, 'OTL00001', 'Toko Satu', 'KEDIRI', 'ayu.ba@primaderma.id'),
	array(2, '', 'Cantik Kediri', 'KEDIRI', ''),
	array(3, 'OTL00003', 'Toko "Kutip" & <Tanda>', 'BLITAR', ' spasi@contoh.id '),
), 'Penugasan BA'));
$rows = (new Xlsx_reader())->rows($tmp.'a.xlsx');
check('Membaca 4 baris (judul + 3)', count($rows) === 4);
check('Judul kolom terbaca urut', $rows[0] === $header);
check('Angka & teks terbaca', $rows[1][0] === '1' && $rows[1][1] === 'OTL00001' && $rows[1][4] === 'ayu.ba@primaderma.id');
check('Sel kosong tetap kosong / tidak ada', ( ! isset($rows[2][1]) || $rows[2][1] === '') && ( ! isset($rows[2][4]) || $rows[2][4] === ''));
check('Karakter khusus utuh & spasi di-trim', $rows[3][2] === 'Toko "Kutip" & <Tanda>' && $rows[3][4] === 'spasi@contoh.id');
check('Kolom huruf → indeks (A=0, I=8, AA=26)', Xlsx_reader::column('A1') === 0 && Xlsx_reader::column('I9') === 8 && Xlsx_reader::column('AA2') === 26);

// ---------------------------------------------------------------- berkas yang bukan .xlsx ditolak dengan pesan, bukan error PHP
file_put_contents($tmp.'teks.xlsx', 'bukan excel sama sekali');
check('Berkas teks biasa ditolak', rejects($tmp.'teks.xlsx'));
check('Berkas tidak ada ditolak', rejects($tmp.'tidak-ada.xlsx'));
if (class_exists('ZipArchive')){   // hanya untuk membuat arsip uji; Xlsx_reader sendiri tidak butuh ekstensi zip
	$zip = new ZipArchive();
	if ($zip->open($tmp.'bukan.xlsx', ZipArchive::CREATE) === TRUE){
		$zip->addFromString('isi.txt', 'arsip zip biasa');
		$zip->close();
		check('Arsip ZIP tanpa workbook ditolak', rejects($tmp.'bukan.xlsx'));
	}
}

// ---------------------------------------------------------------- jadwal: format asli planning_store (7 Des 2026)
$real = array('Code_Plan' => 'PLN/2026/0001', 'Code (employee)' => '123456', 'planned_date (from)' => '2026-12-05',
	'Code_internal (store)' => 'STR-0042', 'diperbarui_pada' => '2026-12-05T08:00:00+07:00');
$p = Ufi_jadwal_model::parse($real);
check('Jadwal format asli terbaca: kode, karyawan, toko, tanggal "planned_date (from)"', $p && $p['kunci'] === 'P:PLN/2026/0001'
	&& $p['kode_karyawan'] === '123456' && $p['kode_toko'] === 'STR-0042' && $p['tanggal'] === '2026-12-05');
check('Tanpa jam di format asli → jam mulai/selesai kosong', $p && $p['jam_mulai'] === NULL && $p['jam_selesai'] === NULL);
$p = Ufi_jadwal_model::parse(array('Code_Plan' => '') + $real);
check('Kode jadwal kosong → kunci sidik (N:)', $p && strpos($p['kunci'], 'N:') === 0);

array_map('unlink', glob($tmp.'*'));
@rmdir($tmp);
echo $failures ? $failures.' FAILED'.PHP_EOL : 'ALL PASSED'.PHP_EOL;
exit($failures ? 1 : 0);
