<?php
/**
 * Unit test Analitik Retail tahap D–G tanpa database (keputusan 25 Des 2026): kohort & tren pelanggan, profil × produk, saringan
 * Ajak kembali, peta panas & hadir × LogBook & topik edukasi, hasil follow up ≤ 14 hari, sisa hari stok & pola selisih & lama
 * permohonan, alasan dilewati follow up dari Analitik:
 *   php tools/tests/unit/analitik_retail_lanjutan.php      (atau: bash tools/tests/run.sh unit)
 */

define('BASEPATH', dirname(__DIR__, 3).'/system/');
define('APPPATH', dirname(__DIR__, 3).'/application/');
date_default_timezone_set('Asia/Jakarta');
class MY_Model { const UNIT_FIELD = 'lapangan'; }   // cukup untuk memuat method statis model
class Role { const BA = 'ba'; }
require_once APPPATH.'helpers/format_helper.php';
require_once APPPATH.'models/Retail_customer_analytics_model.php';
require_once APPPATH.'models/Retail_ba_analytics_model.php';
require_once APPPATH.'models/Retail_followup_analytics_model.php';
require_once APPPATH.'models/Retail_stock_analytics_model.php';
require_once APPPATH.'models/Retail_followup_campaign_model.php';

$failures = 0;
function check($label, $ok)
{
	global $failures;
	echo ($ok ? 'PASS ' : 'FAIL ').$label.PHP_EOL;
	if ( ! $ok) $failures++;
}

// ---- Pelanggan
$C = 'Retail_customer_analytics_model';
$k = array('bulan' => '2026-10', 'baru' => 10, 'layak_30' => 10, 'kembali_30' => 4, 'beli_30' => 2, 'layak_60' => 8, 'kembali_60' => 6,
	'beli_60' => 3, 'layak_90' => 0, 'kembali_90' => 0, 'beli_90' => 0);
$r = $C::with_rates($k);
check('Kohort: datang lagi ≤ 30 hari = 4 dari 10 = 40%', $r['rate_30'] === 40 && $r['beli_rate_30'] === 20);
check('Kohort: ≤ 60 hari dihitung dari yang layak saja (6 dari 8 = 75%)', $r['rate_60'] === 75 && $r['beli_rate_60'] === 38);
check('Kohort: jendela 90 hari belum lewat → NULL', $r['rate_90'] === NULL && $r['beli_rate_90'] === NULL);
$t = $C::cohort_total(array($r, array('baru' => 5, 'layak_30' => 5, 'kembali_30' => 1, 'beli_30' => 1, 'layak_60' => 0, 'kembali_60' => 0,
	'beli_60' => 0, 'layak_90' => 0, 'kembali_90' => 0, 'beli_90' => 0)));
check('Total kohort: 15 baru, ≤ 30 hari 5 dari 15 = 33%', $t['baru'] === 15 && $t['rate_30'] === 33 && $t['rate_60'] === 75);
check('Jendela 12 bulan s.d. Des 2026 = 1 Jan – 31 Des 2026', $C::months_window('2026-12-25') === array('2026-01-01', '2026-12-31'));

$tr = $C::trend_rows(array('2026-11' => array('datang' => 10, 'baru' => 4, 'loyal' => 2)), array('2026-10', '2026-11'));
check('Tren: bulan kosong tetap tampil dengan nol', $tr[0] === array('bulan' => '2026-10', 'datang' => 0, 'baru' => 0, 'kembali' => 0, 'loyal' => 0));
check('Tren: kembali = datang − baru − loyal', $tr[1]['kembali'] === 4 && $tr[1]['loyal'] === 2);

$d = function ($date) use ($C) { return $C::day_of($date); };
check('Nomor hari = TO_DAYS (1 Jan 1970 = 719528) & balik ke bulan', $d('1970-01-01') === 719528 && $C::month_of($d('2026-03-31')) === '2026-03');
// hari 1 (di toko saringan, tanpa beli), hari 2 hanya datang, hari 3 membeli; hari 1 tercatat dua kali → tetap satu hari
$ms = $C::milestones(array($d('2026-03-20') => 1, $d('2026-03-01') => 2, $d('2026-03-05') => 0) + array($d('2026-03-01') => 3));
check('Tonggak: pertama, kedua, ketiga terurut walau masukan acak', $ms[0] === $d('2026-03-01') && $ms[1] === $d('2026-03-05')
	&& $ms[2] === $d('2026-03-20'));
check('Tonggak: beli = hari membeli pertama SESUDAH hari pertama; mine dari hari pertama', $ms[3] === $d('2026-03-20') && $ms[4] === TRUE);
$one = $C::milestones(array($d('2026-04-10') => 1));
check('Tonggak: sekali datang (membeli di hari pertama) → kedua/ketiga/beli NULL', $one[1] === NULL && $one[2] === NULL && $one[3] === NULL
	&& $one[4] === FALSE);
$hist = array(1 => $ms, 2 => $one, 3 => array($d('2025-03-01'), $d('2026-03-10'), $d('2026-04-02'), NULL, TRUE));
$co = $C::cohorts_of($hist, '2026-04-30', '2026-04-30');
check('Kohort PHP: hanya hari pertama di jendela & di toko saringan (C1 Mar; C2 di luar saringan, C3 pertama 2025)',
	count($co) === 1 && $co[0]['bulan'] === '2026-03' && $co[0]['baru'] === 1);
check('Kohort PHP: layak 30 & 60 hari (1 Mar + 60 = 30 Apr), belum 90, kembali ≤ 30 hari (hari ke-5) & membeli hari ke-20', $co[0]['layak_30'] === 1
	&& $co[0]['kembali_30'] === 1 && $co[0]['beli_30'] === 1 && $co[0]['layak_60'] === 1 && $co[0]['layak_90'] === 0 && $co[0]['rate_30'] === 100);
$tc = $C::trend_counts(array(array('c' => 1, 'bulan' => '2026-03'), array('c' => 3, 'bulan' => '2026-03'), array('c' => 3, 'bulan' => '2026-04')),
	$hist);
check('Tren PHP: C1 baru di Mar; C3 kembali di Mar (2 hari kumulatif), loyal di Apr (hari ke-3)', $tc['2026-03'] === array('datang' => 2,
	'baru' => 1, 'loyal' => 0) && $tc['2026-04'] === array('datang' => 1, 'baru' => 0, 'loyal' => 1));
$su = $C::summary_of(array(array('c' => 1, 'hari' => 3, 'lhari' => 0), array('c' => 3, 'hari' => 1, 'lhari' => 2)), $hist, 'hari', '2026-03-01');
check('Ringkasan PHP: 2 dilayani, 1 baru (pertama ≥ awal periode), rata 2 hari', $su === array('dilayani' => 2, 'baru' => 1, 'kembali' => 1,
	'rata_hari' => 2.0));
check('Ringkasan PHP: periode lalu hanya customer yang datang (lhari > 0)', $C::summary_of(array(array('c' => 3, 'hari' => 1, 'lhari' => 2)),
	$hist, 'lhari', '2026-01-01')['dilayani'] === 1);
$pairs = $C::store_pairs(array(7 => array(2, 1), 8 => array(1, 2, 3), 9 => array(3, 1)), array(1 => 'TOKO A', 2 => 'TOKO B', 3 => 'TOKO C'));
check('Pasangan toko: A–B 2, A–C 2 (urut nama saat seri), B–C 1', $pairs === array(array('a' => 'TOKO A', 'b' => 'TOKO B', 'n' => 2),
	array('a' => 'TOKO A', 'b' => 'TOKO C', 'n' => 2), array('a' => 'TOKO B', 'b' => 'TOKO C', 'n' => 1)));

$g = $C::groups_of(array('gender' => NULL, 'tanggal_lahir' => '1995-06-01', 'tipe_kulit' => 'Berminyak',
	'kebutuhan_kulit' => 'Jerawat, Kusam , Jerawat'), '2026-12-25');
check('Kelompok profil: gender kosong → Belum diisi, usia 31 → 25–34', $g['gender'] === array('Belum diisi') && $g['usia'] === array('25–34 tahun'));
check('Kelompok profil: kebutuhan dipisah koma & tanpa ganda', $g['kebutuhan'] === array('Jerawat', 'Kusam'));
$base = array('gender' => 'Perempuan', 'tanggal_lahir' => NULL, 'tipe_kulit' => 'Kering', 'kebutuhan_kulit' => '');
$rows = array(
	array('id' => 1, 'k' => 7, 'nama' => 'Serum A') + $base, array('id' => 1, 'k' => 8, 'nama' => 'Toner B') + $base,
	array('id' => 2, 'k' => 7, 'nama' => 'Serum A') + $base, array('id' => 3, 'k' => 8, 'nama' => 'Toner B', 'gender' => 'Laki-laki') + $base,
);
$pp = $C::profile_products_of($rows, '2026-12-25');
check('Profil × produk: Perempuan 2 pembeli, produk teratas Serum A 100%', $pp['gender'][0]['label'] === 'Perempuan'
	&& $pp['gender'][0]['pembeli'] === 2 && $pp['gender'][0]['produk'][0] === array('nama' => 'Serum A', 'pembeli' => 2, 'persen' => 100));
check('Profil × produk: Toner B 1 dari 2 pembeli Perempuan = 50%', $pp['gender'][0]['produk'][1]['persen'] === 50);
check('Profil × produk: kelompok lebih kecil di bawah', $pp['gender'][1]['label'] === 'Laki-laki');
check('Profil × produk: usia kosong → Belum diisi', $pp['usia'][0]['label'] === 'Belum diisi' && $pp['usia'][0]['pembeli'] === 3);

$F = 'Retail_customer_filter';
$cf = $F::parse(array('produk' => '12', 'absen' => '60', 'sekali' => '1', 'gender' => 'Perempuan', 'usia' => '25–34 tahun', 'kulit' => 'Kering'));
check('Saringan customer: nilai sah terbaca', $cf === array('produk' => 12, 'absen' => 60, 'sekali' => TRUE, 'gender' => 'Perempuan',
	'usia' => '25–34 tahun', 'kulit' => 'Kering'));
$bad = $F::parse(array('produk' => '-3', 'absen' => '45', 'gender' => 'X', 'usia' => 'tua', 'kulit' => array('a'), 'sekali' => 'ya'));
check('Saringan customer: nilai asing diabaikan', $bad === array('produk' => 0, 'absen' => 0, 'sekali' => FALSE, 'gender' => '', 'usia' => '',
	'kulit' => ''));
check('Saringan customer: query hanya yang terisi', $F::query($bad) === array() && $F::query($cf)['sekali'] === '1');
$chips = array_column($F::chips($cf, 'Serum A'), 'label');
check('Saringan customer: label', $chips === array('Membeli Serum A', 'Tidak datang ≥ 60 hari', 'Baru sekali datang', 'Perempuan',
	'Usia 25–34 tahun', 'Kulit kering'));

// ---- Produktivitas BA
$B = 'Retail_ba_analytics_model';
$grid = $B::heat_grid(array(array('d' => '2', 'h' => '9', 'n' => '3', 'beli' => '1'), array('d' => '2', 'h' => '14', 'n' => '5', 'beli' => '4'),
	array('d' => '7', 'h' => '14', 'n' => '2', 'beli' => '0')));
check('Peta panas: jam 9 di luar jam toko ikut ditampilkan', $grid['jam'][0] === 9 && end($grid['jam']) === 21);
check('Peta panas: sel & maksimum', $grid['sel'][2][14] === array('n' => 5, 'beli' => 4) && $grid['max'] === 5);
check('Peta panas: total per hari & per jam', $grid['hari'][2] === array('n' => 8, 'beli' => 5) && $grid['per_jam'][14]['n'] === 7);

$att = $B::attendance_rows(array(array('id' => '5', 'nama' => 'Dewi', 'aktif' => '1', 'hadir' => '10', 'kosong' => '3', 'kunjungan' => '28',
	'nilai' => '1400000')), array(array('user_id' => '5', 'tanggal' => '2026-12-20'), array('user_id' => '5', 'tanggal' => '2026-12-18'),
	array('user_id' => '5', 'tanggal' => '2026-12-11'), array('user_id' => '9', 'tanggal' => '2026-12-10')));
$a = $att['rows'][0];
check('Hadir × LogBook: kunjungan & nilai per hari hadir', $a['per_hari'] === 2.8 && $a['nilai_per_hari'] == 140000 && $a['persen_kosong'] === 30);
check('Hadir × LogBook: tanggal tanpa LogBook milik BA itu saja', $a['tanggal_kosong'] === array('2026-12-20', '2026-12-18', '2026-12-11'));
check('Hadir × LogBook: total', $att['total']['hadir'] === 10 && $att['total']['ba'] === 1);

check('Topik: dipecah koma, spasi & huruf besar disamakan', $B::topics_of("  mencerahkan   kulit, Jerawat;\nMencerahkan kulit ")
	=== array('mencerahkan kulit' => 'Mencerahkan kulit', 'jerawat' => 'Jerawat'));
$tp = $B::topic_rows(array(array('t' => 'Jerawat, Kusam', 'n' => '4', 'beli' => '3', 'nilai' => '400000'),
	array('t' => 'jerawat', 'n' => '6', 'beli' => '1', 'nilai' => '100000'), array('t' => '', 'n' => '10', 'beli' => '1', 'nilai' => '0')));
check('Topik: Jerawat 10 kunjungan, 40% membeli', $tp['rows'][0]['label'] === 'Jerawat' && $tp['rows'][0]['n'] === 10 && $tp['rows'][0]['konversi'] === 40);
check('Topik: rata-rata semua kunjungan 25%, selisih +15 poin', $tp['semua']['konversi'] === 25 && $tp['rows'][0]['selisih'] === 15);
check('Topik: jumlah topik & tanpa topik', $tp['jumlah'] === 2 && $tp['tanpa'] === 10);

// ---- Follow up
$U = 'Retail_followup_analytics_model';
$fu = array(
	array('sumber' => 'lama', 'ba_id' => 3, 'ba' => 'Rina', 'status' => 'membeli', 'matang' => '1', 'beli' => '1', 'nilai' => '150000'),
	array('sumber' => 'lama', 'ba_id' => 3, 'ba' => 'Rina', 'status' => 'terkirim', 'matang' => '1', 'beli' => '0', 'nilai' => '0'),
	array('sumber' => 'analitik', 'ba_id' => 4, 'ba' => 'Ayu', 'status' => 'dibalas', 'matang' => '0', 'beli' => '2', 'nilai' => '90000'),
);
$s = $U::summarize($fu);
check('Hasil follow up: yang belum 14 hari tidak ikut persen', $s['terkirim'] === 3 && $s['matang'] === 2 && $s['berjalan'] === 1);
check('Hasil follow up: kembali 1 dari 2 = 50%, nilai hanya yang matang', $s['kembali'] === 1 && $s['persen'] === 50 && $s['nilai'] == 150000);
check('Hasil follow up: status ditandai BA', $s['dibalas'] === 2 && $s['membeli'] === 1 && $s['persen_balas'] === 67);
$bySrc = $U::group_by($fu, 'sumber');
check('Per pemicu: urut SOURCES & berlabel', array_column($bySrc, 'label') === array('Lama tidak datang', 'Dari analitik'));
check('Per BA: paling banyak terkirim dulu', array_column($U::group_by($fu, 'ba'), 'label') === array('Rina', 'Ayu'));

// ---- Stok
$S = 'Retail_stock_analytics_model';
$p = array('dari' => '2026-12-01', 'sampai' => '2026-12-31');
check('Hari periode berjalan: s.d. hari ini', $S::period_days($p, '2026-12-10') === 10 && $S::period_days($p, '2027-01-05') === 31);
$sp = $S::speed_rows(array(
	array('store_id' => 1, 'toko' => 'A', 'kota' => 'K', 'produk_id' => 7, 'nama' => 'Serum', 'jenis' => 'Jual', 'stok' => '6', 'harga' => '50000', 'keluar' => '20'),
	array('store_id' => 1, 'toko' => 'A', 'kota' => 'K', 'produk_id' => 8, 'nama' => 'Toner', 'jenis' => 'Jual', 'stok' => '30', 'harga' => '0', 'keluar' => '0'),
	array('store_id' => 2, 'toko' => 'B', 'kota' => 'K', 'produk_id' => 7, 'nama' => 'Serum', 'jenis' => 'Jual', 'stok' => '0', 'harga' => '50000', 'keluar' => '5'),
), 10);
check('Kecepatan: 20 pcs / 10 hari = 2 per hari, stok 6 → 3 hari', $sp[0]['per_hari'] == 2 && $sp[0]['sisa'] === 3);
check('Kecepatan: tidak keluar → sisa NULL', $sp[1]['sisa'] === NULL);
$low = $S::running_low($sp);
check('Hampir habis: habis dulu, lalu sisa 3 hari', $low['total'] === 2 && $low['rows'][0]['store_id'] === 2 && $low['rows'][1]['sisa'] === 3);
$st = $S::store_summary($sp);
check('Per toko: hampir habis, habis & nilai stok', $st[0]['store_id'] === 1 && $st[0]['hampir'] === 1 && $st[0]['nilai'] == 300000
	&& $st[1]['habis'] === 1);
$gap = $S::gap_rows(array(4 => array('id' => '4', 'toko' => 'A', 'kota' => 'K', 'kejadian' => '3', 'pcs' => '5', 'nilai' => '250000',
	'menunggu' => '1', 'sesuai' => '2', 'tidak_sesuai' => '0', 'hilang' => '1', 'rusak' => '4', 'kedaluwarsa' => '0', 'salah_catat' => '0')),
	array(4 => array('kejadian' => '1', 'pcs' => '1')));
check('Pola selisih: alasan terbanyak & periode lalu', $gap['rows'][0]['alasan'] === 'Rusak' && $gap['rows'][0]['kejadian_lalu'] === 1
	&& $gap['total']['kejadian'] === 3 && $gap['total']['kejadian_lalu'] === 1);
$req = array(
	array('status' => 'Disetujui', 'dibuat_pada' => '2026-12-01 08:00:00', 'diputuskan_pada' => '2026-12-02 08:00:00', 'diterima_pada' => '2026-12-05 08:00:00',
		'store_id' => 1, 'toko' => 'A', 'kota' => 'K'),
	array('status' => 'Ditolak', 'dibuat_pada' => '2026-12-03 08:00:00', 'diputuskan_pada' => '2026-12-06 08:00:00', 'diterima_pada' => NULL,
		'store_id' => 2, 'toko' => 'B', 'kota' => 'K'),
);
$rs = $S::request_summary($req);
check('Lama permohonan: putus rata 2 hari, kirim 3, total 4', $rs['putus'] == 2 && $rs['kirim'] == 3 && $rs['total'] == 4);
check('Lama permohonan: status', $rs['surat'] === 2 && $rs['disetujui'] === 1 && $rs['ditolak'] === 1 && $rs['diterima'] === 1);
check('Lama permohonan per toko', count($S::request_groups($req, 'toko')) === 2 && $S::request_groups($req, 'kota')[0]['surat'] === 2);
check('Selisih hari: kosong → NULL', $S::days_between('2026-12-01 00:00:00', NULL) === NULL);

// ---- Follow up dari Analitik
$K = 'Retail_followup_campaign_model';
$cu = array('jangan_hubungi_pada' => NULL, 'no_hp' => '0812-3456-7890');
check('Dilewati: tidak ada alasan → dibuatkan', $K::skip_reason($cu, 5, FALSE) === NULL);
check('Dilewati: jangan dihubungi dulu', $K::skip_reason(array('jangan_hubungi_pada' => '2026-12-01') + $cu, NULL, TRUE) === 'jangan');
check('Dilewati: nomor tidak sah', $K::skip_reason(array('no_hp' => '12') + $cu, 5, FALSE) === 'nomor');
check('Dilewati: tanpa BA aktif', $K::skip_reason($cu, NULL, TRUE) === 'tanpa_ba');
check('Dilewati: masih punya follow up terbuka', $K::skip_reason($cu, 5, TRUE) === 'terbuka');
$texts = $K::product_texts(array(array('logbook_id' => 1, 'jenis_item' => 'Sample', 'nama_produk' => 'Toner'),
	array('logbook_id' => 1, 'jenis_item' => 'Purchase', 'nama_produk' => 'Serum'), array('logbook_id' => 2, 'jenis_item' => 'Sample', 'nama_produk' => 'Toner')));
check('Produk follow up: yang dibeli dulu, selain itu sample', $texts === array(1 => 'Serum', 2 => 'Toner'));

echo PHP_EOL.($failures ? $failures.' GAGAL' : 'Semua lulus').PHP_EOL;
exit($failures ? 1 : 0);
