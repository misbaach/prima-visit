<?php

defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH.'models/Retail_store_analytics_model.php';

/**
 * Analitik waktu & produktivitas BA Retail (/analitik/produktivitas, tahap E — keputusan 25 Des 2026 §5,
 * docs/keputusan/2026-12-25-analitik-retail-lanjutan.md). Wilayah & saringan sama dengan tahap A–C (_scope_sql).
 * - Peta panas: LogBook per hari (Senin–Minggu) × jam kunjungan (logbooks.jam_kunjungan) + konversi per sel.
 * - Hadir × LogBook: hari hadir = absensi pabrik valid yang sudah tertaut ke akun & toko (ufi_absensi.user_id, store_id) di toko
 *   dalam saringan; "tanpa LogBook" = BA itu tidak mencatat LogBook apa pun di hari itu. Absensi yang belum tertaut hanya dihitung.
 * - Topik edukasi: isian bebas dipecah per koma / titik koma / baris, disamakan huruf besar-kecil & spasinya.
 */
class Retail_ba_analytics_model extends Retail_store_analytics_model {

	/** DAYOFWEEK MySQL => nama hari (Senin dulu) */
	const DAYS       = array(2 => 'Senin', 3 => 'Selasa', 4 => 'Rabu', 5 => 'Kamis', 6 => 'Jumat', 7 => 'Sabtu', 1 => 'Minggu');
	const HOURS      = array(10, 21);   // jam yang selalu tampil (jam buka toko)
	const RECENT     = 5;
	const TOPICS_MAX = 15;
	const VALID      = 'valid';

	/** @return array peta (heat_grid), hadir (attendance_rows), belum_tertaut, topik (topic_rows) */
	public function report(array $p, array $f)
	{
		list($dari, $sampai) = array($p['dari'], $p['sampai']);
		return array('peta' => self::heat_grid($this->heatmap($dari, $sampai, $f)), 'hadir' => $this->attendance($dari, $sampai, $f),
			'belum_tertaut' => $this->unlinked($dari, $sampai), 'topik' => self::topic_rows($this->topic_counts($dari, $sampai, $f)));
	}

	/** @return array d (DAYOFWEEK), h (jam kunjungan — wajib diisi di LogBook), n (LogBook), beli */
	public function heatmap($dari, $sampai, array $f)
	{
		return $this->_logbooks($dari, $sampai, $f)
			->select('DAYOFWEEK(v.tanggal) d, HOUR(l.jam_kunjungan) h, COUNT(*) n, SUM(l.membeli) beli', FALSE)
			->group_by('d, h')->get()->result_array();
	}

	/** @return array attendance_rows() untuk BA yang hadir di toko dalam saringan */
	public function attendance($dari, $sampai, array $f)
	{
		$join = ' a LEFT JOIN (SELECT v.ba_id, v.tanggal, COUNT(*) n, SUM(l.nilai) nilai FROM logbooks l JOIN visits v ON v.id = l.visit_id
			WHERE v.tanggal BETWEEN '.$this->db->escape($dari).' AND '.$this->db->escape($sampai).' GROUP BY v.ba_id, v.tanggal) lb
			ON lb.ba_id = a.user_id AND lb.tanggal = a.tanggal';
		$rows  = $this->db->query('SELECT a.user_id id, u.nama_lengkap nama, u.status_aktif aktif, COUNT(*) hadir, SUM(lb.n IS NULL) kosong,
			COALESCE(SUM(lb.n), 0) kunjungan, COALESCE(SUM(lb.nilai), 0) nilai FROM ('.$this->_present($dari, $sampai, $f).')'.$join.'
			JOIN users u ON u.id = a.user_id GROUP BY a.user_id, u.nama_lengkap, u.status_aktif ORDER BY kosong DESC, hadir DESC, nama')
			->result_array();
		$empty = $this->db->query('SELECT a.user_id, a.tanggal FROM ('.$this->_present($dari, $sampai, $f).')'.$join.'
			WHERE lb.n IS NULL ORDER BY a.tanggal DESC')->result_array();
		return self::attendance_rows($rows, $empty);
	}

	/** @return int absensi valid di periode yang belum tertaut ke akun atau toko (tidak bisa dihitung per BA) */
	public function unlinked($dari, $sampai)
	{
		return $this->db->where('tanggal >=', $dari)->where('tanggal <=', $sampai)->where('validasi', self::VALID)
			->where('(user_id IS NULL OR store_id IS NULL)', NULL, FALSE)->count_all_results('ufi_absensi');
	}

	/** @return array t (isi topik_edukasi apa adanya), n (LogBook), beli, nilai */
	public function topic_counts($dari, $sampai, array $f)
	{
		return $this->_logbooks($dari, $sampai, $f)
			->select('l.topik_edukasi t, COUNT(*) n, SUM(l.membeli) beli, COALESCE(SUM(l.nilai), 0) nilai', FALSE)
			->group_by('l.topik_edukasi')->get()->result_array();
	}

	/**
	 * @param array $rows heatmap()
	 * @return array jam (rentang jam: HOURS + jam berisi), sel ([d][h] => n, beli), max (n terbesar), hari ([d] => n, beli),
	 *               per_jam ([h] => n, beli)
	 */
	public static function heat_grid(array $rows)
	{
		$out   = array('sel' => array(), 'max' => 0, 'hari' => array(), 'per_jam' => array());
		$hours = self::HOURS;
		foreach ($rows as $r) {
			list($d, $h, $cell) = array((int) $r['d'], (int) $r['h'], array('n' => (int) $r['n'], 'beli' => (int) $r['beli']));
			$out['sel'][$d][$h] = $cell;
			$out['max'] = max($out['max'], $cell['n']);
			$hours[] = $h;
			self::_add($out['hari'][$d], $cell);
			self::_add($out['per_jam'][$h], $cell);
		}
		return $out + array('jam' => range(min($hours), max($hours)));
	}

	/**
	 * @param array $rows per BA: id, nama, aktif, hadir, kosong, kunjungan, nilai; $empty user_id, tanggal (hadir tanpa LogBook, baru dulu)
	 * @return array rows (+ per_hari, nilai_per_hari, persen_kosong, tanggal_kosong: RECENT tanggal terbaru), total
	 */
	public static function attendance_rows(array $rows, array $empty)
	{
		$dates = array();
		foreach ($empty as $e) if (count($dates[$e['user_id']] ?? array()) < self::RECENT) $dates[$e['user_id']][] = $e['tanggal'];
		$total = array('hadir' => 0, 'kosong' => 0, 'kunjungan' => 0, 'nilai' => 0.0);
		$out   = array();
		foreach ($rows as $r) {
			$r = self::_ints($r);
			foreach ($total as $k => $v) $total[$k] += $r[$k];
			$out[] = self::_attendance_rates($r) + array('tanggal_kosong' => $dates[$r['id']] ?? array());
		}
		return array('rows' => $out, 'total' => self::_attendance_rates($total) + array('ba' => count($out)));
	}

	/**
	 * @param array $rows topic_counts()
	 * @return array rows (TOPICS_MAX topik terbanyak: label, n, beli, nilai, konversi, per_kunjungan, selisih — poin konversi dibanding
	 *               semua), jumlah (topik berbeda), semua (n, beli, nilai, konversi, per_kunjungan), tanpa (LogBook tanpa topik)
	 */
	public static function topic_rows(array $rows)
	{
		$all = array('n' => 0, 'beli' => 0, 'nilai' => 0.0);
		$topics = array();
		$none = 0;
		foreach ($rows as $r) {
			$labels = self::topics_of($r['t']);
			foreach ($all as $k => $v) $all[$k] += $k === 'nilai' ? (float) $r[$k] : (int) $r[$k];
			if ( ! $labels) $none += (int) $r['n'];
			foreach ($labels as $key => $label) self::_add_topic($topics, $key, $label, $r);
		}
		$all = self::_topic_rates($all, NULL);
		$list = array_map(function ($t) use ($all) { return self::_topic_rates($t, $all['konversi']); }, array_values($topics));
		usort($list, function ($a, $b) { return $b['n'] <=> $a['n'] ?: strcmp($a['label'], $b['label']); });
		return array('rows' => array_slice($list, 0, self::TOPICS_MAX), 'jumlah' => count($list), 'semua' => $all, 'tanpa' => $none);
	}

	/** @return array<string, string> kunci (huruf kecil, spasi tunggal) => label (huruf pertama besar) dari satu isian topik */
	public static function topics_of($text)
	{
		$out = array();
		foreach (preg_split('/[,;\n]+/u', (string) $text) as $part) {
			$label = trim(preg_replace('/\s+/u', ' ', $part));
			if ($label === '') continue;
			$key = mb_strtolower($label);
			if ( ! isset($out[$key])) $out[$key] = mb_strtoupper(mb_substr($label, 0, 1)).mb_substr($label, 1);
		}
		return $out;
	}

	/** @return string SQL hari hadir (user_id, tanggal) dari absensi valid tertaut di toko dalam saringan */
	protected function _present($dari, $sampai, array $f)
	{
		return 'SELECT DISTINCT a.user_id, a.tanggal FROM ufi_absensi a JOIN stores s ON s.id = a.store_id
			WHERE a.validasi = '.$this->db->escape(self::VALID).' AND a.user_id IS NOT NULL
			AND a.tanggal BETWEEN '.$this->db->escape($dari).' AND '.$this->db->escape($sampai).' AND '.$this->_scope_sql($f);
	}

	protected static function _add(&$sum, array $cell)
	{
		$sum = array('n' => ($sum['n'] ?? 0) + $cell['n'], 'beli' => ($sum['beli'] ?? 0) + $cell['beli']);
	}

	protected static function _attendance_rates(array $r)
	{
		return $r + array('per_hari' => $r['hadir'] ? round($r['kunjungan'] / $r['hadir'], 1) : NULL,
			'nilai_per_hari' => $r['hadir'] ? $r['nilai'] / $r['hadir'] : 0, 'persen_kosong' => self::pct_of($r['kosong'], $r['hadir']));
	}

	protected static function _add_topic(array &$topics, $key, $label, array $r)
	{
		if ( ! isset($topics[$key])) $topics[$key] = array('label' => $label, 'n' => 0, 'beli' => 0, 'nilai' => 0.0);
		$topics[$key]['n'] += (int) $r['n'];
		$topics[$key]['beli'] += (int) $r['beli'];
		$topics[$key]['nilai'] += (float) $r['nilai'];
	}

	/** @param int|NULL $base konversi semua kunjungan (NULL = baris "semua" sendiri) */
	protected static function _topic_rates(array $t, $base)
	{
		$conv = self::pct_of($t['beli'], $t['n']);
		return $t + array('konversi' => $conv, 'per_kunjungan' => $t['n'] ? $t['nilai'] / $t['n'] : 0,
			'selisih' => $conv === NULL || $base === NULL ? NULL : $conv - $base);
	}
}
