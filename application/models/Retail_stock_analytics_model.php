<?php

defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH.'models/Retail_store_analytics_model.php';
require_once APPPATH.'models/Stock_discrepancy_model.php';

/**
 * Analitik stok Retail (/analitik/stok, tahap G — keputusan 25 Des 2026 §7, docs/keputusan/2026-12-25-analitik-retail-lanjutan.md).
 * Wilayah & saringan sama dengan tahap A–C (_scope_sql).
 * - Kecepatan keluar: barang keluar lewat LogBook (stock_movements Keluar, sumber LogBook) di periode ÷ hari periode (s.d. hari ini);
 *   sisa hari = stok sekarang ÷ rata-rata per hari; hampir habis = sisa ≤ LOW_DAYS hari.
 * - Stok tidak bergerak: stok > 0 (bukan Tester) tanpa barang keluar lewat LogBook dalam IDLE_DAYS hari terakhir, dan sudah tercatat
 *   di buku stok sejak ≥ IDLE_DAYS hari (kiriman baru tidak langsung dianggap diam).
 * - Pola selisih opname per toko (hanya pemegang stok.verifikasi_selisih): kejadian, pcs, nilai, alasan terbanyak, hasil cek.
 * - Lama permohonan: surat dibuat di periode — dibuat → diputuskan, diputuskan → diterima, total; disetujui belum diterima > LATE_DAYS.
 */
class Retail_stock_analytics_model extends Retail_store_analytics_model {

	const LOW_DAYS  = 14;
	const IDLE_DAYS = 60;
	const LATE_DAYS = 7;
	const LIST_MAX  = 20;
	const APPROVED  = 'Disetujui';   // Stock_request_model::APPROVED
	const OUT_SQL   = "jenis_pergerakan = 'Keluar' AND sumber = 'LogBook'";
	const STOCK_FROM = 'store_stocks ss JOIN stores s ON s.id = ss.store_id JOIN cities c ON c.id = s.kota_id
		JOIN products p ON p.id = ss.produk_id';

	/** @param bool $gaps TRUE = sertakan pola selisih opname @return array semua bagian tab Stok */
	public function report(array $p, array $f, $now, $gaps)
	{
		$rows = $this->speed($p, $f, substr($now, 0, 10));
		$req  = $this->requests($p['dari'], $p['sampai'], $f);
		$gap  = $gaps ? self::gap_rows($this->gaps($p['dari'], $p['sampai'], $f), $this->gaps($p['prev_dari'], $p['prev_sampai'], $f))
			: NULL;
		return array('hari' => self::period_days($p, substr($now, 0, 10)), 'hampir_habis' => self::running_low($rows),
			'per_toko' => self::store_summary($rows), 'diam' => $this->idle($f, $now),
			'selisih' => $gap,
			'permohonan' => self::request_summary($req), 'permohonan_kota' => self::request_groups($req, 'kota'),
			'permohonan_toko' => self::request_groups($req, 'toko'), 'terlambat' => $this->late_requests($f, $now));
	}

	/** @return array speed_rows(): stok per toko × produk (stok > 0 atau keluar di periode) */
	public function speed(array $p, array $f, $today)
	{
		$rows = $this->db->query('SELECT ss.store_id, s.nama_toko toko, c.nama_kota kota, p.id produk_id, p.nama_produk nama, p.jenis,
			ss.stok, COALESCE(p.harga, 0) harga, COALESCE(m.keluar, 0) keluar FROM '.self::STOCK_FROM.'
			LEFT JOIN (SELECT store_id, produk_id, SUM(jumlah) keluar FROM stock_movements WHERE '.self::OUT_SQL.' AND waktu >= ?
				AND waktu <= ? GROUP BY store_id, produk_id) m ON m.store_id = ss.store_id AND m.produk_id = ss.produk_id
			WHERE '.$this->_scope_sql($f).' AND (ss.stok > 0 OR m.keluar > 0)',
			array($p['dari'].' 00:00:00', $p['sampai'].' 23:59:59'))->result_array();
		return self::speed_rows($rows, self::period_days($p, $today));
	}

	/**
	 * @return array total (baris), nilai (Σ stok × harga), rows (LIST_MAX nilai terbesar: toko, kota, nama, jenis, stok, nilai,
	 *               terakhir keluar)
	 */
	public function idle(array $f, $now)
	{
		$cut  = $this->db->escape(date('Y-m-d H:i:s', strtotime($now.' -'.self::IDLE_DAYS.' days')));
		$mine = 'm.store_id = ss.store_id AND m.produk_id = ss.produk_id';
		$rows = $this->db->query('SELECT s.nama_toko toko, c.nama_kota kota, p.nama_produk nama, p.jenis, ss.stok,
			ss.stok * COALESCE(p.harga, 0) nilai,
			(SELECT MAX(m.waktu) FROM stock_movements m WHERE '.$mine.' AND m.'.self::OUT_SQL.') terakhir
			FROM '.self::STOCK_FROM." WHERE ss.stok > 0 AND p.jenis <> 'Tester' AND ".$this->_scope_sql($f).'
			AND NOT EXISTS (SELECT 1 FROM stock_movements m WHERE '.$mine.' AND m.'.self::OUT_SQL.' AND m.waktu > '.$cut.')
			AND COALESCE((SELECT MIN(m.waktu) FROM stock_movements m WHERE '.$mine.'), '.$cut.') <= '.$cut.'
			ORDER BY nilai DESC, ss.stok DESC, toko, nama')->result_array();
		return array('total' => count($rows), 'nilai' => array_sum(array_column($rows, 'nilai')),
			'rows' => array_slice($rows, 0, self::LIST_MAX));
	}

	/** @return array<int, array> id toko => toko, kota, kejadian, pcs, nilai, menunggu, sesuai, tidak_sesuai, pcs per alasan */
	public function gaps($dari, $sampai, array $f)
	{
		$sql = 'SELECT s.id, s.nama_toko toko, c.nama_kota kota, COUNT(*) kejadian, SUM(d.jumlah) pcs,
			SUM(d.jumlah * COALESCE(p.harga, 0)) nilai';
		$statuses = array('menunggu' => Stock_discrepancy_model::PENDING, 'sesuai' => Stock_discrepancy_model::OK,
			'tidak_sesuai' => Stock_discrepancy_model::NOT_OK);
		foreach ($statuses as $k => $status) $sql .= ', SUM(d.status = '.$this->db->escape($status).') '.$k;
		foreach (array_keys(Stock_discrepancy_model::ALASAN) as $a) {
			$sql .= ', SUM(IF(d.alasan = '.$this->db->escape($a).', d.jumlah, 0)) '.$a;
		}
		$rows = $this->db->query($sql.' FROM stock_discrepancies d JOIN stores s ON s.id = d.store_id JOIN cities c ON c.id = s.kota_id
			JOIN products p ON p.id = d.produk_id WHERE d.dibuat_pada >= ? AND d.dibuat_pada <= ? AND '.$this->_scope_sql($f).'
			GROUP BY s.id, s.nama_toko, c.nama_kota', array($dari.' 00:00:00', $sampai.' 23:59:59'))->result_array();
		return array_column($rows, NULL, 'id');
	}

	/** @return array surat dibuat di periode: id, nomor, status, dibuat_pada, diputuskan_pada, diterima_pada, store_id, toko, kota */
	public function requests($dari, $sampai, array $f)
	{
		return $this->db->select('r.id, r.nomor, r.status, r.dibuat_pada, r.diputuskan_pada, r.diterima_pada, s.id store_id,
			s.nama_toko toko, c.nama_kota kota')->from('stock_requests r')->join('stores s', 's.id = r.store_id')
			->join('cities c', 'c.id = s.kota_id')->where('r.dibuat_pada >=', $dari.' 00:00:00')
			->where('r.dibuat_pada <=', $sampai.' 23:59:59')
			->where($this->_scope_sql($f), NULL, FALSE)->get()->result_array();
	}

	/**
	 * Surat disetujui yang belum diterima > LATE_DAYS hari (tidak terbatas periode).
	 * @return array total, rows (LIST_MAX terlama: id, nomor, toko, kota, diputuskan_pada, hari)
	 */
	public function late_requests(array $f, $now)
	{
		$rows = $this->db->select('r.id, r.nomor, s.nama_toko toko, c.nama_kota kota, r.diputuskan_pada')->from('stock_requests r')
			->join('stores s', 's.id = r.store_id')->join('cities c', 'c.id = s.kota_id')->where('r.status', self::APPROVED)
			->where('r.diterima_pada IS NULL', NULL, FALSE)
			->where('r.diputuskan_pada <=', date('Y-m-d H:i:s', strtotime($now.' -'.self::LATE_DAYS.' days')))
			->where($this->_scope_sql($f), NULL, FALSE)->order_by('r.diputuskan_pada')->get()->result_array();
		$days = function ($r) use ($now) {
			return $r + array('hari' => (int) floor((strtotime($now) - strtotime($r['diputuskan_pada'])) / 86400));
		};
		return array('total' => count($rows), 'rows' => array_map($days, array_slice($rows, 0, self::LIST_MAX)));
	}

	/** @return int hari periode yang sudah berjalan (dari s.d. sampai atau hari ini bila lebih awal), minimal 1 */
	public static function period_days(array $p, $today)
	{
		$end = min($p['sampai'], $today);
		return max(1, (int) round((strtotime($end) - strtotime($p['dari'])) / 86400) + 1);
	}

	/** @return array baris + per_hari (2 desimal), sisa (hari, NULL = tidak keluar di periode) */
	public static function speed_rows(array $rows, $days)
	{
		return array_map(function ($r) use ($days) {
			$r = array('stok' => (int) $r['stok'], 'keluar' => (int) $r['keluar'], 'harga' => (float) $r['harga']) + $r;
			$per = $r['keluar'] / $days;
			return $r + array('per_hari' => round($per, 2), 'sisa' => $per > 0 ? (int) floor(max(0, $r['stok']) / $per) : NULL);
		}, $rows);
	}

	/** @return array total, rows (LIST_MAX: sisa ≤ LOW_DAYS, paling cepat habis dulu) */
	public static function running_low(array $rows)
	{
		$low = array_values(array_filter($rows, function ($r) { return $r['sisa'] !== NULL && $r['sisa'] <= self::LOW_DAYS; }));
		usort($low, function ($a, $b) { return $a['sisa'] <=> $b['sisa'] ?: $b['per_hari'] <=> $a['per_hari']; });
		return array('total' => count($low), 'rows' => array_slice($low, 0, self::LIST_MAX));
	}

	/**
	 * @return array per toko: store_id, toko, kota, produk (stok > 0), keluar, hampir (sisa ≤ LOW_DAYS), habis (stok 0 padahal
	 *               keluar), nilai — paling banyak hampir habis + habis dulu
	 */
	public static function store_summary(array $rows)
	{
		$out = array();
		foreach ($rows as $r) {
			$id = (int) $r['store_id'];
			if ( ! isset($out[$id])) $out[$id] = array('store_id' => $id, 'toko' => $r['toko'], 'kota' => $r['kota'], 'produk' => 0,
				'keluar' => 0, 'hampir' => 0, 'habis' => 0, 'nilai' => 0.0);
			$out[$id]['produk'] += (int) ($r['stok'] > 0);
			$out[$id]['keluar'] += $r['keluar'];
			$out[$id]['hampir'] += (int) ($r['stok'] > 0 && $r['sisa'] !== NULL && $r['sisa'] <= self::LOW_DAYS);
			$out[$id]['habis'] += (int) ($r['stok'] <= 0 && $r['keluar'] > 0);
			$out[$id]['nilai'] += max(0, $r['stok']) * $r['harga'];
		}
		usort($out, function ($a, $b) {
			return array($b['habis'] + $b['hampir'], $b['keluar']) <=> array($a['habis'] + $a['hampir'], $a['keluar']);
		});
		return $out;
	}

	/**
	 * @param array $now, $prev gaps() periode ini & lalu
	 * @return array rows (+ alasan: label alasan terbanyak, kejadian_lalu, pcs_lalu — nilai terbesar dulu), total (kejadian, pcs, nilai,
	 *               menunggu, kejadian_lalu)
	 */
	public static function gap_rows(array $now, array $prev)
	{
		$labels = Stock_discrepancy_model::reason_labels(TRUE);
		$rows   = array();
		foreach ($now as $id => $r) {
			$counts = array_intersect_key(array_map('intval', $r), $labels);
			arsort($counts);
			$rows[] = array_map(function ($v) { return is_numeric($v) ? $v + 0 : $v; }, $r)
				+ array('alasan' => reset($counts) ? $labels[key($counts)] : '—', 'kejadian_lalu' => (int) ($prev[$id]['kejadian'] ?? 0),
					'pcs_lalu' => (int) ($prev[$id]['pcs'] ?? 0));
		}
		usort($rows, function ($a, $b) { return $b['nilai'] <=> $a['nilai'] ?: $b['pcs'] <=> $a['pcs']; });
		$sum = function ($k) use ($rows) { return array_sum(array_column($rows, $k)); };
		return array('rows' => $rows, 'total' => array('kejadian' => $sum('kejadian'), 'pcs' => $sum('pcs'), 'nilai' => $sum('nilai'),
			'menunggu' => $sum('menunggu'), 'kejadian_lalu' => array_sum(array_map('intval', array_column($prev, 'kejadian')))));
	}

	/** @return array surat, menunggu, disetujui, ditolak, diterima, putus / kirim / total (rata-rata hari, 1 desimal | NULL) */
	public static function request_summary(array $rows)
	{
		$count = function ($test) use ($rows) { return count(array_filter($rows, $test)); };
		$avg   = function ($from, $to) use ($rows) {
			$d = array_filter(array_map(function ($r) use ($from, $to) { return self::days_between($r[$from], $r[$to]); }, $rows),
				function ($v) { return $v !== NULL; });
			return $d ? round(array_sum($d) / count($d), 1) : NULL;
		};
		return array('surat' => count($rows), 'menunggu' => $count(function ($r) { return $r['status'] === 'Menunggu'; }),
			'disetujui' => $count(function ($r) { return $r['status'] === self::APPROVED; }),
			'ditolak' => $count(function ($r) { return $r['status'] === 'Ditolak'; }),
			'diterima' => $count(function ($r) { return (bool) $r['diterima_pada']; }), 'putus' => $avg('dibuat_pada', 'diputuskan_pada'),
			'kirim' => $avg('diputuskan_pada', 'diterima_pada'), 'total' => $avg('dibuat_pada', 'diterima_pada'));
	}

	/** @param string $by kota | toko @return array per kelompok: nama, kota (toko) + request_summary — surat terbanyak dulu */
	public static function request_groups(array $rows, $by)
	{
		$groups = array();
		foreach ($rows as $r) $groups[$by === 'toko' ? $r['store_id'] : $r['kota']][] = $r;
		$out = array();
		foreach ($groups as $list) $out[] = array('nama' => $list[0][$by], 'kota' => $list[0]['kota']) + self::request_summary($list);
		usort($out, function ($a, $b) { return $b['surat'] <=> $a['surat'] ?: strcmp($a['nama'], $b['nama']); });
		return $out;
	}

	/** @return float|NULL hari (1 desimal) dari $from ke $to; NULL bila salah satunya kosong */
	public static function days_between($from, $to)
	{
		return $from && $to ? round(max(0, strtotime($to) - strtotime($from)) / 86400, 1) : NULL;
	}
}
