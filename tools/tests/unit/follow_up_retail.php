<?php
/**
 * Unit test pesan follow up WhatsApp Retail (migrasi 094) tanpa database — Retail_followup_model::message / vars,
 * Wa_message::leftover dengan RETAIL_VARIABLES, retail_followup_recent, rekap menu Follow up (098 — pct, totals):
 *   php tools/tests/unit/follow_up_retail.php      (atau: bash tools/tests/run.sh unit)
 */

define('BASEPATH', dirname(__DIR__, 3).'/system/');
define('APPPATH', dirname(__DIR__, 3).'/application/');
date_default_timezone_set('Asia/Jakarta');
class MY_Model {}   // cukup untuk memuat method statis model
require_once APPPATH.'helpers/format_helper.php';
require_once APPPATH.'models/Retail_followup_model.php';
require_once APPPATH.'models/Retail_followup_report_model.php';
require_once APPPATH.'helpers/follow_up_helper.php';

$failures = 0;
function check($label, $ok)
{
	global $failures;
	echo ($ok ? 'PASS ' : 'FAIL ').$label.PHP_EOL;
	if ( ! $ok) $failures++;
}

$fu = array('nama_customer' => 'IBU SALSA NABILA', 'produk' => 'Acne Serum', 'toko' => 'MATAHARI MAL KOTA', 'tanggal_kunjungan' => '2026-12-20',
	'pesan' => NULL, 'template_isi' => 'Halo Kak {nama}, {produk} dari {toko} ({tanggal_kunjungan}). Salam, {nama_ba}.');
check('Vars: panggilan tanpa sapaan, toko huruf judul, tanggal kunjungan + tahun',
	Retail_followup_model::vars($fu) === array('nama' => 'Salsa', 'produk' => 'Acne Serum', 'toko' => 'Matahari Mal Kota', 'tanggal_kunjungan' => '20 Des 2026'));
check('Message: dirangkai dari template, {nama_ba} = pengirim',
	Retail_followup_model::message($fu, 'Ayu') === 'Halo Kak Salsa, Acne Serum dari Matahari Mal Kota (20 Des 2026). Salam, Ayu.');
check('Message: produk / toko / kunjungan kosong → variabel dibiarkan supaya BA melihatnya',
	Retail_followup_model::message(array('produk' => NULL, 'toko' => NULL, 'tanggal_kunjungan' => NULL) + $fu, 'Ayu')
	=== 'Halo Kak Salsa, {produk} dari {toko} ({tanggal_kunjungan}). Salam, Ayu.');
check('Message: pesan tersimpan menang atas template', Retail_followup_model::message(array('pesan' => 'Hai {nama_ba}') + $fu, 'Ayu') === 'Hai Ayu');
check('Message: tanpa pesan & template → NULL (BA perlu menyiapkan pesan)',
	Retail_followup_model::message(array('template_isi' => NULL) + $fu, 'Ayu') === NULL);

check('Leftover Retail: {toko} & {tanggal_kunjungan} dikenal, {tanggal_belanja} (PDC) tidak',
	Wa_message::leftover('{nama} {toko} {tanggal_kunjungan} {tanggal_belanja} {nama_ba}', Wa_message::RETAIL_VARIABLES)
	=== array('nama', 'toko', 'tanggal_kunjungan'));
check('Leftover PDC tetap: {toko} bukan variabel PDC', Wa_message::leftover('{toko} {tanggal_belanja}') === array('tanggal_belanja'));

check('Peringatan disapa: tidak ada → kosong', retail_followup_recent(NULL, NULL) === '');
check('Peringatan disapa: tim Primaderma Center lebih baru', strpos(retail_followup_recent('2026-12-22 10:00:00', '2026-12-21 09:00:00'),
	'sudah disapa tim Primaderma Center') !== FALSE);
check('Peringatan disapa: BA lain', strpos(retail_followup_recent(NULL, '2026-12-21 09:00:00'), 'sudah disapa BA lain') !== FALSE);

$R = 'Retail_followup_report_model';
check('Rekap: persen dibulatkan, penyebut 0 → NULL (tampil —)', $R::pct(2, 3) === 67 && $R::pct(1, 3) === 33 && $R::pct(0, 0) === NULL);
$one = array_fill_keys($R::NUMBERS, 1);
$t   = $R::totals(array($one, array('jatuh_tempo' => 4) + $one));
check('Rekap: total per toko dijumlah untuk semua angka', $t['jatuh_tempo'] === 5 && $t['terjadwal'] === 2 && count($t) === count($R::NUMBERS));

echo $failures ? PHP_EOL.$failures.' GAGAL'.PHP_EOL : PHP_EOL.'SEMUA LULUS'.PHP_EOL;
exit($failures ? 1 : 0);
