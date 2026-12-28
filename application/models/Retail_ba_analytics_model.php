<?php

defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH.'models/Retail_store_analytics_model.php';

/**
 * Analitik waktu & produktivitas BA Retail (tab Toko & tim sejak PR 8A, dulu /analitik/produktivitas; tahap E — keputusan 25 Des 2026 §5,
 * docs/keputusan/2026-12-25-analitik-retail-lanjutan.md). Wilayah & saringan sama dengan tahap A–C (_scope_sql).
 * - Peta panas: LogBook per hari (Senin–Minggu) × jam kunjungan (logbooks.jam_kunjungan) + konversi per sel, selalu jam HOURS
 *   (07.00–22.59); kunjungan di luar rentang itu hanya dihitung (luar).
 * - Topik edukasi: isian bebas dipecah per koma / titik koma / baris, disamakan huruf besar-kecil & spasinya.
 */
class Retail_ba_analytics_model extends Retail_store_analytics_model {

	/** DAYOFWEEK MySQL => nama hari (Senin dulu) */
	const DAYS       = array(2 => 'Senin', 3 => 'Selasa', 4 => 'Rabu', 5 => 'Kamis', 6 => 'Jumat', 7 => 'Sabtu', 1 => 'Minggu');
	const HOURS      = array(7, 22);   // rentang jam peta panas (revisi 26 Des 2026)
	const TOPICS_MAX = 15;

	/** @return array peta (heat_grid), topik (topic_rows) */
	public function report(array $p, array $f)
	{
		list($dari, $sampai) = array($p['dari'], $p['sampai']);
		return array('peta' => self::heat_grid($this->heatmap($dari, $sampai, $f)),
			'topik' => self::topic_rows($this->topic_counts($dari, $sampai, $f)));
	}

	/** @return array d (DAYOFWEEK), h (jam kunjungan — wajib diisi di LogBook), n (LogBook), beli */
	public function heatmap($dari, $sampai, array $f)
	{
		return $this->_logbooks($dari, $sampai, $f)
			->select('DAYOFWEEK(v.tanggal) d, HOUR(l.jam_kunjungan) h, COUNT(*) n, SUM(l.membeli) beli', FALSE)
			->group_by('d, h')->get()->result_array();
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
	 * @return array jam (HOURS[0]..HOURS[1]), sel ([d][h] => n, beli), max (n terbesar), hari ([d] => n, beli), per_jam ([h] => n, beli),
	 *               luar (kunjungan di luar rentang jam — tidak masuk sel, hari, per_jam)
	 */
	public static function heat_grid(array $rows)
	{
		$out = array('sel' => array(), 'max' => 0, 'hari' => array(), 'per_jam' => array(), 'luar' => 0,
			'jam' => range(self::HOURS[0], self::HOURS[1]));
		foreach ($rows as $r) {
			list($d, $h, $cell) = array((int) $r['d'], (int) $r['h'], array('n' => (int) $r['n'], 'beli' => (int) $r['beli']));
			if ($h < self::HOURS[0] || $h > self::HOURS[1]) { $out['luar'] += $cell['n']; continue; }
			$out['sel'][$d][$h] = $cell;
			$out['max'] = max($out['max'], $cell['n']);
			self::_add($out['hari'][$d], $cell);
			self::_add($out['per_jam'][$h], $cell);
		}
		return $out;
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

	protected static function _add(&$sum, array $cell)
	{
		$sum = array('n' => ($sum['n'] ?? 0) + $cell['n'], 'beli' => ($sum['beli'] ?? 0) + $cell['beli']);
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
