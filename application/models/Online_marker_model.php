<?php

defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH.'libraries/Online_buyer_filter.php';
require_once APPPATH.'libraries/Sales_period.php';
require_once APPPATH.'libraries/Sales_channel.php';

/**
 * Penanda Laporan (migrasi 115, seri v2 PR 5; berlaku untuk semua kanal / Offline / Online sejak migrasi 118): perubahan harga, promo,
 * kampanye. compare() = pesanan harian kanal yang terkena penanda, N hari (DAYS) sebelum vs N hari mulai tanggal penanda; hari promo
 * lain boleh diabaikan agar lonjakan promo tidak mengaburkan dampak perubahan harga. Online = pesanan Selesai + masih berjalan
 * (Online_running_model), Retail & Primaderma Center = Sales_channel_model::daily; hari yang belum lewat & hari ini tidak dihitung.
 */
class Online_marker_model extends MY_Model {

	const KINDS = array('harga' => 'Perubahan harga', 'promo' => 'Promo', 'kampanye' => 'Kampanye', 'lain' => 'Lainnya');
	const DAYS  = array(7, 10, 14);
	const DAY   = 10;
	// Hari ini belum selesai. Hari sebelumnya lengkap karena pesanan yang masih berjalan ikut dihitung (migrasi 116); tanpa itu
	// ±95% pesanan Shopee baru Selesai ≤ 7 hari (diukur 27 Des 2026) dan hari-hari terakhir tampak sepi.
	const FRESH = 1;
	/** Banner "pesanan hampir kosong" (revisi UI PR G): GAP_DAYS hari terakhir vs GAP_BASE hari sebelumnya */
	const GAP_DAYS  = 3;
	const GAP_BASE  = 14;
	const GAP_SHARE = 0.25;
	/** Pembanding < 4 pesanan per hari: volume kecil, hari sepi wajar */
	const GAP_MIN   = 4;
	/** Panel kesimpulan (revisi UI PR H): minimal hari lengkap di tiap sisi */
	const MIN_DAYS  = 7;
	/** Judul & penjelasan panel bila belum bisa disimpulkan, per alasan pertama (urutan VERDICT_ORDER) */
	const VERDICT   = array(
		'data'    => array('Tunggu data lengkap',
			'Sebagian hari datanya belum masuk dari Jubelio. Angka yang tampil sekarang berasal dari data yang belum lengkap.'),
		'sesudah' => array('Tunggu data lengkap', 'Hari sesudah penanda belum cukup. Angka yang tampil sekarang masih bisa berubah.'),
		'sebelum' => array('Pembanding terlalu pendek',
			'Hari sebelum penanda terlalu sedikit, biasanya karena ada perubahan harga lain tepat sebelumnya.'),
		'lain'    => array('Dampaknya bercampur',
			'Ada promo atau kampanye lain di hari yang dibandingkan. Centang Abaikan bila itu promo.'),
		'kosong'  => array('Belum bisa dibandingkan', 'Tidak ada pesanan di hari sebelum penanda.'),
	);
	const VERDICT_ORDER = array('data', 'sesudah', 'sebelum', 'lain');
	/** Angka per hari: pesanan, omzet, qty (barang penanda), lalu pesanan per grup kanal */
	const FIELDS = array('pesanan', 'omzet', 'qty', 'offline', 'online');

	/**
	 * @param string[] $groups grup kanal yang terlihat (Sales_channel::groups); penanda lain grup tidak ikut
	 * @return array[] penanda yang menyentuh periode (+ pembuat), terbaru dulu
	 */
	public function in_period($dari, $sampai, array $groups)
	{
		return $this->db->select('m.*, u.nama_lengkap pembuat')->from('online_markers m')->join('users u', 'u.id = m.dibuat_oleh', 'left')
			->where('m.mulai <=', $sampai)->where('COALESCE(m.sampai, m.mulai) >=', $dari)
			->where_in('m.berlaku', array_merge(array(Sales_channel::ALL), $groups))
			->order_by('m.mulai DESC, m.id DESC')->get()->result_array();
	}

	/**
	 * Kartu dampak penanda di Laporan. @param string[] $channels kanal terpilih @param array $q GET: penanda (id; bawaan penanda
	 * terbaru yang sudah mulai), hari (DAYS), abaikan ('1')
	 * @return array markers (di periode), marker (| NULL), hari, abaikan, cmp (compare | NULL), gap (banner bila periode sampai ke
	 *         hari sepi)
	 */
	public function impact($dari, $sampai, array $channels, array $q, $today)
	{
		$list  = $this->in_period($dari, $sampai, Sales_channel::groups($channels));
		$begun = array_filter($list, function ($x) use ($today) { return $x['mulai'] <= $today; });
		$mark  = $this->find(isset($q['penanda']) ? $q['penanda'] : 0);
		$mark  = $mark && Sales_channel::scope($mark['berlaku'], $channels) ? $mark : (reset($begun) ?: NULL);
		$days  = isset($q['hari']) && in_array((int) $q['hari'], self::DAYS, TRUE) ? (int) $q['hari'] : self::DAY;
		$skip  = isset($q['abaikan']) && $q['abaikan'] === '1';
		$gap   = Sales_channel::scope('online', $channels) ? $this->gap($today) : NULL;
		return array('markers' => $list, 'marker' => $mark, 'hari' => $days, 'abaikan' => $skip,
			'cmp' => $mark ? $this->compare($mark, $channels, $days, $skip, $today, $gap) : NULL,
			'gap' => $gap && $sampai >= $gap['dari'] ? $gap : NULL);
	}

	public function find($id)
	{
		return $this->db->get_where('online_markers', array('id' => (int) $id))->row_array();
	}

	/**
	 * @param array $in jenis, judul, mulai, sampai, kode_barang (teks; '' = kosong), berlaku @param array $items kode => nama barang online
	 * @param string[] $groups grup kanal yang boleh dilihat (Sales_channel::groups) — penanda hanya untuk Semua atau grup itu
	 * @return string[] kolom => pesan galat (kosong = sah)
	 */
	public static function invalid(array $in, array $items, array $groups)
	{
		$len = mb_strlen($in['judul']);
		return array_filter(array(
			'jenis' => isset(self::KINDS[$in['jenis']]) ? '' : 'Pilih jenis penanda.',
			'judul' => $len >= 3 && $len <= 120 ? '' : 'Isi judul 3–120 karakter.',
			'mulai' => Sales_period::valid_range($in['mulai'], $in['mulai']) ? '' : 'Isi tanggal mulai yang valid.',
			'sampai' => $in['sampai'] === '' || Sales_period::valid_range($in['mulai'], $in['sampai']) ? ''
				: 'Tanggal selesai harus sesudah mulai.',
			'kode_barang' => $in['kode_barang'] === '' || isset($items[$in['kode_barang']]) ? ''
				: 'Pilih barang yang pernah terjual online.',
			'berlaku' => $in['berlaku'] === Sales_channel::ALL || in_array($in['berlaku'], $groups, TRUE) ? '' : 'Pilih kanal.',
		), 'strlen');
	}

	/** @param array $m jenis, judul, mulai, sampai (NULL), kode_barang (NULL), berlaku */
	public function add(array $m, $user_id)
	{
		$this->db->insert('online_markers', $m + array('dibuat_oleh' => (int) $user_id, 'dibuat_pada' => date('Y-m-d H:i:s')));
	}

	public function drop($id)
	{
		$this->db->delete('online_markers', array('id' => (int) $id));
	}

	/**
	 * @param string[] $channels kanal terpilih; yang dihitung hanya yang terkena penanda (Sales_channel::scope)
	 * @param int $n hari sebelum & sesudah (DAYS) @param bool $skip_promo hari yang tercakup promo lain diabaikan
	 * @param array|NULL $gap gap() — hari sepi ditandai data belum lengkap
	 * @return array days (frame + FIELDS), sum (summarize; ubah omzet NULL bila Retail ikut), marks (penanda di rentang grafik,
	 *         terlama dulu), channels (kanal yang dihitung)
	 */
	public function compare(array $marker, array $channels, $n, $skip_promo, $today, $gap = NULL)
	{
		$from  = date('Y-m-d', strtotime($marker['mulai'].' -'.$n.' days'));
		$to    = date('Y-m-d', strtotime($marker['mulai'].' +'.($n - 1).' days'));
		$chs   = Sales_channel::scope($marker['berlaku'], $channels);
		$marks = array_reverse($this->in_period($from, $to, Sales_channel::groups($channels)));
		$days  = self::frame($marker, $marks, $n, $skip_promo, $today, $gap);
		foreach ($this->_daily($from, $to, $chs, $marker['kode_barang']) as $r) $days[$r['d']] = self::tally($days[$r['d']], $r);
		$sum = self::summarize($days);
		// pesanan Retail tidak punya omzet langsung (nilai LogBook = harga jual di toko), jadi omzet per pesanan tidak bermakna
		if (in_array('retail', $chs, TRUE)) $sum['ubah']['omzet'] = NULL;
		return array('days' => $days, 'sum' => $sum, 'marks' => $marks, 'channels' => $chs);
	}

	/** @param array $r baris _daily (d, ch, n, omzet, qty) @return array $day + pesanan kanal itu; nilai Retail tidak masuk omzet */
	public static function tally(array $day, array $r)
	{
		$day['pesanan'] += (int) $r['n'];
		$day[Sales_channel::group_of($r['ch'])] += (int) $r['n'];
		$day['omzet'] += $r['ch'] === 'retail' ? 0.0 : (float) $r['omzet'];
		$day['qty'] += (float) $r['qty'];
		return $day;
	}

	/**
	 * @param array[] $marks penanda di rentang grafik
	 * @return array 2×$n hari: sesudah (bool), abaikan ('' | harga | promo | sepi: hari sepi $gap, data belum lengkap |
	 *               belum: FRESH hari terakhir | nanti: belum lewat)
	 */
	public static function frame(array $marker, array $marks, $n, $skip_promo, $today, $gap = NULL)
	{
		list($lo, $hi, $promo) = self::limits($marker, $marks, $skip_promo);
		list($out, $fresh) = array(array(), date('Y-m-d', strtotime($today.' -'.self::FRESH.' days')));
		for ($i = -$n; $i < $n; $i++) {
			$d    = date('Y-m-d', strtotime($marker['mulai'].' '.($i < 0 ? $i : '+'.$i).' days'));
			$hit  = array_filter($promo, function ($p) use ($d) { return $d >= $p[0] && $d <= $p[1]; });
			$sepi = $gap && $d >= $gap['dari'] && $d <= $gap['sampai'];
			$rest = $d < $lo || $d >= $hi ? 'harga' : ($hit ? 'promo' : '');
			$skip = $d > $today ? 'nanti' : ($d > $fresh ? 'belum' : ($sepi ? 'sepi' : $rest));
			$out[$d] = array('sesudah' => $i >= 0, 'abaikan' => $skip) + array_fill_keys(self::FIELDS, 0);
		}
		return $out;
	}

	/**
	 * Hanya hari dengan harga yang sama di tiap sisi yang dibandingkan: mulai perubahan harga lain terakhir sebelum penanda, sampai
	 * sehari sebelum perubahan harga berikutnya — tanpa itu dampak diskon 24 Des ikut terhitung sebagai dampak kenaikan 17 Des.
	 * @return array lo (hari pertama), hi (hari pertama yang tidak lagi dihitung), promo (array mulai, akhir per promo lain)
	 */
	public static function limits(array $marker, array $marks, $skip_promo)
	{
		list($lo, $hi, $promo) = array('0000-00-00', '9999-12-31', array());
		foreach ($marks as $m) {
			if ($m['id'] == $marker['id']) continue;
			if ($m['jenis'] === 'harga' && $m['mulai'] < $marker['mulai']) $lo = max($lo, $m['mulai']);
			if ($m['jenis'] === 'harga' && $m['mulai'] > $marker['mulai']) $hi = min($hi, $m['mulai']);
			if ($skip_promo && $m['jenis'] === 'promo') $promo[] = array($m['mulai'], $m['sampai'] ?: $m['mulai']);
		}
		return array($lo, $hi, $promo);
	}

	/** @return array sebelum & sesudah: hari (dihitung) + FIELDS (rata-rata per hari); ubah: FIELDS => % (NULL tanpa pembanding) */
	public static function summarize(array $days)
	{
		$side = array();
		foreach (array('sebelum' => FALSE, 'sesudah' => TRUE) as $k => $after) {
			$rows = array_filter($days, function ($d) use ($after) { return $d['sesudah'] === $after && $d['abaikan'] === ''; });
			$n    = count($rows);
			$avg  = function ($f) use ($rows, $n) { return $n ? array_sum(array_column($rows, $f)) / $n : 0.0; };
			$side[$k] = array('hari' => $n) + array_combine(self::FIELDS, array_map($avg, self::FIELDS));
		}
		$change = function ($f) use ($side) {
			$a = $side['sebelum'];
			return $a['hari'] && $side['sesudah']['hari'] && $a[$f] > 0 ? round(($side['sesudah'][$f] - $a[$f]) * 100 / $a[$f]) : NULL;
		};
		return $side + array('ubah' => array_combine(self::FIELDS, array_map($change, self::FIELDS)));
	}

	/**
	 * Kalimat judul grafik: omzet dibanding pesanan menjelaskan nilai per pesanan (omzet turun lebih sedikit = tiap pesanan lebih besar).
	 * @param array $ubah summarize()['ubah']
	 * @return string[] pesanan ('turun 19%' | 'hampir sama'), omzet (kalimat | ''); NULL tanpa pembanding
	 */
	public static function story(array $ubah)
	{
		list($p, $o) = array($ubah['pesanan'], $ubah['omzet']);
		if ($p === NULL) return NULL;
		$move = function ($v) { return $v ? ($v < 0 ? 'turun ' : 'naik ').abs($v).'%' : 'hampir sama'; };
		if ($o === NULL || $o == $p) return array('pesanan' => $move($p),
			'omzet' => $o === NULL ? '' : 'Omzet per hari '.($o ? 'ikut ' : 'juga ').$move($o).'.');
		$word = $o && $p && ($o < 0) !== ($p < 0) ? 'justru ' : ($o && abs($o) < abs($p) ? 'hanya ' : '');
		return array('pesanan' => $move($p), 'omzet' => 'Omzet per hari '.$word.$move($o).' karena tiap pesanan bernilai lebih '
			.($o > $p ? 'besar' : 'kecil').'.');
	}

	/**
	 * Panel kesimpulan: hanya bila ≥ MIN_DAYS hari sebelum & sesudah lengkap, tanpa hari data belum lengkap, dan tanpa promo /
	 * kampanye / lainnya di hari yang dibandingkan (perubahan harga lain sudah dikeluarkan limits()).
	 * @param array $cmp compare() @return array ok (bool), title & text (VERDICT, '' bila ok), checks (array ok, teks — urut tampil)
	 */
	public static function verdict(array $marker, array $cmp)
	{
		$checks = self::_checks($marker, $cmp);
		$fail   = array_filter(self::VERDICT_ORDER, function ($k) use ($checks) { return ! $checks[$k][0]; });
		$why    = $fail ? reset($fail) : (self::story($cmp['sum']['ubah']) ? NULL : 'kosong');
		return array('ok' => $why === NULL, 'title' => $why ? self::VERDICT[$why][0] : '', 'text' => $why ? self::VERDICT[$why][1] : '',
			'checks' => array_values($checks));
	}

	/** @return array sesudah, sebelum, data, lain => array(ok, teks) */
	protected static function _checks(array $marker, array $cmp)
	{
		list($s, $min) = array($cmp['sum'], self::MIN_DAYS);
		$sepi  = array_keys(array_filter($cmp['days'], function ($r) { return $r['abaikan'] === 'sepi'; }));
		$mixed = self::_overlaps($marker, $cmp);
		$side  = function ($k) use ($s, $min) {
			return array($s[$k]['hari'] >= $min, 'Hari '.$k.' yang lengkap: '.$s[$k]['hari'].' dari minimal '.$min);
		};
		return array('sesudah' => $side('sesudah'), 'sebelum' => $side('sebelum'),
			'data' => array( ! $sepi, $sepi ? 'Data harian '.rentang_tanggal(reset($sepi), end($sepi)).' belum lengkap'
				: 'Data harian lengkap'),
			'lain' => array( ! $mixed, $mixed ? 'Tumpang tindih dengan '.implode(', ', $mixed)
				: 'Tidak ada promo atau kampanye lain di hari yang dibandingkan'));
	}

	/** @return string[] "judul (tanggal)" penanda lain selain perubahan harga yang jatuh di hari yang dibandingkan */
	protected static function _overlaps(array $marker, array $cmp)
	{
		$days = array_keys(array_filter($cmp['days'], function ($r) { return $r['abaikan'] === ''; }));
		$out  = array();
		foreach ($cmp['marks'] as $m) {
			$end = $m['sampai'] ?: $m['mulai'];
			$hit = array_filter($days, function ($d) use ($m, $end) { return $d >= $m['mulai'] && $d <= $end; });
			if ( ! $hit || $m['id'] == $marker['id'] || $m['jenis'] === 'harga') continue;
			$out[] = $m['judul'].' ('.rentang_tanggal($m['mulai'], $end).')';
		}
		return $out;
	}

	/** @return array|NULL gap_of() dari pesanan harian semua kanal (Selesai + masih berjalan) */
	public function gap($today)
	{
		$from = date('Y-m-d', strtotime($today.' -'.(self::GAP_DAYS + self::GAP_BASE).' days'));
		$rows = $this->_online_daily($from, date('Y-m-d', strtotime($today.' -1 day')), '', NULL);
		return self::gap_of(array_column($rows, 'n', 'd'), $today);
	}

	/**
	 * Rata-rata pesanan per hari GAP_DAYS hari terakhir (tanpa hari ini) < GAP_SHARE × rata-rata GAP_BASE hari sebelumnya →
	 * kemungkinan data Jubelio belum masuk. $n = tanggal => pesanan.
	 * @return array|NULL dari, sampai, min, max (pesanan per hari di hari sepi), base_dari, base_sampai, avg (pembanding)
	 */
	public static function gap_of(array $n, $today)
	{
		$day  = function ($k) use ($today) { return date('Y-m-d', strtotime($today.' -'.$k.' days')); };
		$get  = function ($k) use ($n, $day) { return isset($n[$day($k)]) ? (int) $n[$day($k)] : 0; };
		$low  = array_map($get, range(1, self::GAP_DAYS));
		$base = array_sum(array_map($get, range(self::GAP_DAYS + 1, self::GAP_DAYS + self::GAP_BASE))) / self::GAP_BASE;
		if ($base < self::GAP_MIN || array_sum($low) / self::GAP_DAYS >= self::GAP_SHARE * $base) return NULL;
		return array('dari' => $day(self::GAP_DAYS), 'sampai' => $day(1), 'min' => min($low), 'max' => max($low),
			'base_dari' => $day(self::GAP_DAYS + self::GAP_BASE), 'base_sampai' => $day(self::GAP_DAYS + 1), 'avg' => $base);
	}

	/** @return array[] d, ch, n (pesanan), omzet, qty per kanal per hari */
	protected function _daily($from, $to, array $channels, $kode)
	{
		$this->load->model('sales_channel_model');
		$rows = array();
		foreach ($channels as $ch) {
			$list = isset(Online_buyer_filter::PLATFORMS[$ch]) ? $this->_online_daily($from, $to, $ch, $kode)
				: $this->sales_channel_model->daily($from, $to, $ch, $kode);
			foreach ($list as $r) $rows[] = $r + array('ch' => $ch);
		}
		return $rows;
	}

	/**
	 * @param string $kanal shopee | tokopedia | '' (semua)
	 * @return array[] d, n (pesanan), omzet, qty (barang penanda; 0 tanpa barang) per hari — pesanan Selesai + masih berjalan
	 */
	protected function _online_daily($from, $to, $kanal, $kode)
	{
		$db   = $this->db;
		$part = function ($orders, $items) use ($db, $from, $to, $kanal, $kode) {
			$qty = $kode === NULL ? '0' : '(SELECT COALESCE(SUM(i.qty), 0) FROM '.$items.' i WHERE i.salesorder_id = o.salesorder_id
				AND i.kode_barang = '.$db->escape($kode).')';
			return 'SELECT DATE(o.tanggal) d, o.nilai_barang omzet, '.$qty.' qty FROM '.$orders.' o WHERE o.tanggal BETWEEN '
				.$db->escape($from.' 00:00:00').' AND '.$db->escape($to.' 23:59:59')
				.(isset(Online_buyer_filter::PLATFORMS[$kanal]) ? ' AND o.platform = '.$db->escape($kanal) : '');
		};
		$running = $part('online_orders_berjalan', 'online_berjalan_items')
			.' AND NOT EXISTS (SELECT 1 FROM online_orders s WHERE s.salesorder_id = o.salesorder_id)';
		return $db->query('SELECT d, COUNT(*) n, SUM(omzet) omzet, SUM(qty) qty FROM ('.$part('online_orders', 'online_order_items')
			.' UNION ALL '.$running.') t GROUP BY d')->result_array();
	}
}
