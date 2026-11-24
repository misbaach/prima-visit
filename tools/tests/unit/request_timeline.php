<?php
/**
 * Unit test Request_timeline (REFACTOR_PLAN Langkah 7, F14), tanpa PHPUnit & tanpa database:
 *   php tools/tests/unit/request_timeline.php      (atau: bash tools/tests/run.sh unit)
 * Kelas model hanya dideklarasikan, tidak dibuat objeknya, supaya konstanta status Stock_request_model tersedia.
 */

define('BASEPATH', dirname(__DIR__, 3).'/system/');
define('APPPATH', dirname(__DIR__, 3).'/application/');
date_default_timezone_set('Asia/Jakarta');
foreach (array(BASEPATH.'core/Model.php', APPPATH.'core/MY_Model.php', APPPATH.'models/Stock_request_model.php',
	APPPATH.'helpers/format_helper.php', APPPATH.'libraries/Request_timeline.php') as $file) require_once $file;

const LABELS = array('steps' => array('TL' => 'Team Leader', 'MR' => 'Manager Retail'), 'recipient' => 'pabrik / gudang', 'ship' => NULL);
$failures = 0;

/** Surat Tester & Sample yang baru diajukan Ayu, menunggu Team Leader */
function request(array $over = array())
{
	return $over + array(
		'ba_nama' => 'Ayu Lestari', 'dibuat_pada' => '2026-11-20 09:15:00', 'jalur' => 'standar', 'steps' => array('TL', 'MR'),
		'status' => 'Menunggu', 'tahap' => 'TL', 'approvals' => array(), 'penanggung' => array('TL' => array(array('nama' => 'Bayu Pratama')), 'MR' => array()),
		'emails' => array(), 'diterima_pada' => NULL, 'penerima_barang' => NULL, 'items' => array());
}

function approval($keputusan, $nama, $waktu, $link = 0)
{
	return array('keputusan' => $keputusan, 'nama_lengkap' => $nama, 'waktu' => $waktu, 'lewat_link' => $link);
}

/** Bandingkan [judul, state, ket] per baris */
function check($label, array $request, array $expected, array $labels = LABELS)
{
	global $failures;
	$rows = array_map(function ($t) { return array($t['judul'], $t['state'], $t['ket']); }, (new Request_timeline())->build($request, $labels));
	$ok   = $rows === $expected;
	echo ($ok ? 'PASS ' : 'FAIL ').$label.PHP_EOL;
	if ($ok) return;
	$failures++;
	foreach ($expected as $i => $row) if ( ! isset($rows[$i]) || $rows[$i] !== $row) echo '     baris '.$i.': diharapkan '.json_encode($row, JSON_UNESCAPED_UNICODE).PHP_EOL.'              didapat    '.json_encode(isset($rows[$i]) ? $rows[$i] : NULL, JSON_UNESCAPED_UNICODE).PHP_EOL;
}

$submitted = array('Diajukan', 'done', 'Ayu Lestari (Beauty Advisor) · 20 Nov 09:15');
$tl_ok     = approval('Disetujui', 'Bayu Pratama', '2026-11-21 10:05:00');

check('Menunggu Team Leader', request(), array(
	$submitted,
	array('Validasi Team Leader', 'current', 'Menunggu Bayu Pratama'),
	array('Validasi Manager Retail', 'todo', ''),
	array('Dikirim ke pabrik / gudang', 'todo', 'Otomatis setelah disetujui Manager Retail'),
	array('Tester/sample diterima di toko', 'todo', ''),
));

check('Menunggu Manager Retail (belum ada akun MR → Admin)', request(array('tahap' => 'MR', 'approvals' => array('TL' => $tl_ok))), array(
	$submitted,
	array('Validasi Team Leader', 'done', 'Disetujui oleh Bayu Pratama · 21 Nov 10:05'),
	array('Validasi Manager Retail', 'current', 'Menunggu Admin Primaderma'),
	array('Dikirim ke pabrik / gudang', 'todo', 'Otomatis setelah disetujui Manager Retail'),
	array('Tester/sample diterima di toko', 'todo', ''),
));

check('Disetujui lewat link WhatsApp + email terkirim (Produk Jual)', request(array(
	'jalur' => 'jual', 'status' => 'Disetujui', 'tahap' => NULL,
	'approvals' => array('TL' => $tl_ok, 'MR' => approval('Disetujui', 'Sinta Dewi', '2026-11-21 16:40:00', 1)),
	'emails' => array(array('status' => 'Terkirim', 'dibuat_pada' => '2026-11-21 16:40:30'), array('status' => 'Gagal', 'dibuat_pada' => '2026-11-21 16:40:10')),
)), array(
	$submitted,
	array('Validasi Team Leader', 'done', 'Disetujui oleh Bayu Pratama · 21 Nov 10:05'),
	array('Validasi Manager Retail', 'done', 'Disetujui oleh Sinta Dewi · 21 Nov 16:40 · lewat link WhatsApp'),
	array('Dikirim ke distributor', 'done', 'Terkirim · 21 Nov 16:40'),
	array('Barang diterima di toko', 'todo', 'Menunggu Ayu Lestari mencatat penerimaan'),
), array('recipient' => 'distributor') + LABELS);

check('Email gagal terkirim + cara kirim ekspedisi', request(array(
	'status' => 'Disetujui', 'tahap' => NULL, 'approvals' => array('TL' => $tl_ok, 'MR' => approval('Disetujui', 'Sinta Dewi', '2026-11-21 16:40:00')),
	'emails' => array(array('status' => 'Gagal', 'dibuat_pada' => '2026-11-21 16:41:00')),
)), array(
	$submitted,
	array('Validasi Team Leader', 'done', 'Disetujui oleh Bayu Pratama · 21 Nov 10:05'),
	array('Validasi Manager Retail', 'done', 'Disetujui oleh Sinta Dewi · 21 Nov 16:40'),
	array('Dikirim ke pabrik / gudang', 'rejected', 'Gagal · 21 Nov 16:41 · Ekspedisi JNE'),
	array('Tester/sample diterima di toko', 'todo', 'Menunggu Ayu Lestari mencatat penerimaan'),
), array('ship' => 'Ekspedisi JNE') + LABELS);

check('Ditolak di Team Leader', request(array(
	'status' => 'Ditolak', 'tahap' => NULL, 'approvals' => array('TL' => approval('Ditolak', 'Bayu Pratama', '2026-11-21 10:05:00')),
)), array(
	$submitted,
	array('Validasi Team Leader', 'rejected', 'Ditolak oleh Bayu Pratama · 21 Nov 10:05'),
	array('Validasi Manager Retail', 'skip', 'Tidak dilanjutkan'),
	array('Dikirim ke pabrik / gudang', 'skip', 'Otomatis setelah disetujui Manager Retail'),
	array('Tester/sample diterima di toko', 'skip', ''),
));

check('Surat lama tanpa catatan persetujuan', request(array('status' => 'Disetujui', 'tahap' => NULL)), array(
	$submitted,
	array('Validasi Team Leader', 'skip', 'Tidak tercatat (surat lama)'),
	array('Validasi Manager Retail', 'skip', 'Tidak tercatat (surat lama)'),
	array('Dikirim ke pabrik / gudang', 'todo', 'Otomatis setelah disetujui Manager Retail'),
	array('Tester/sample diterima di toko', 'todo', 'Menunggu Ayu Lestari mencatat penerimaan'),
));

check('Diterima dengan review per produk (kota tanpa TL: satu tahap)', request(array(
	'steps' => array('MR'), 'status' => 'Disetujui', 'tahap' => NULL, 'approvals' => array('MR' => approval('Disetujui', 'Sinta Dewi', '2026-11-21 16:40:00')),
	'emails' => array(array('status' => 'Terkirim', 'dibuat_pada' => '2026-11-21 16:40:30')),
	'diterima_pada' => '2026-11-23 14:00:00', 'penerima_barang' => 'Ayu Lestari',
	'items' => array(array('kondisi_terima' => 'Sesuai'), array('kondisi_terima' => 'Kurang'), array('kondisi_terima' => 'Sesuai'), array('kondisi_terima' => NULL)),
)), array(
	$submitted,
	array('Validasi Manager Retail', 'done', 'Disetujui oleh Sinta Dewi · 21 Nov 16:40'),
	array('Dikirim ke pabrik / gudang', 'done', 'Terkirim · 21 Nov 16:40'),
	array('Tester/sample diterima di toko', 'done', 'Dicatat Ayu Lestari · 23 Nov 14:00 · 2 sesuai, 1 kurang'),
));

echo ($failures ? $failures.' FAILED' : 'ALL PASSED').PHP_EOL;
exit($failures ? 1 : 0);
