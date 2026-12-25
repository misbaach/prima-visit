<?php

defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH.'models/Retail_store_analytics_model.php';

/**
 * Hasil follow up WhatsApp Retail (/analitik/follow-up, tahap F — keputusan 25 Des 2026 §6,
 * docs/keputusan/2026-12-25-analitik-retail-lanjutan.md). Follow up yang TERKIRIM di periode (retail_followups.terkirim_pada), toko
 * follow up dalam wilayah & saringan (_scope_sql).
 * - Kembali membeli ≤ WINDOW hari = ada LogBook membeli dari customer itu di toko Retail mana pun, dicatat (dibuat_pada) setelah pesan
 *   terkirim, dengan tanggal kunjungan dari hari terkirim s.d. WINDOW hari kemudian; nilainya dijumlahkan.
 * - Hanya follow up yang WINDOW harinya sudah lewat yang masuk persentase ("matang"); sisanya "masih berjalan".
 * - Status yang ditandai BA: dibalas (dibalas atau membeli) & membeli.
 */
class Retail_followup_analytics_model extends Retail_store_analytics_model {

	const WINDOW  = 14;
	const SOURCES = array('logbook' => 'Dari LogBook', 'manual' => 'Manual', 'sample' => 'Setelah sample',
		'pembelian' => 'Setelah membeli', 'lama' => 'Lama tidak datang', 'ultah' => 'Ulang tahun', 'analitik' => 'Dari analitik');
	const NUMBERS = array('terkirim', 'matang', 'kembali', 'nilai', 'dibalas', 'membeli');

	/** @return array total (summarize), sumber & ba (group_by) */
	public function report(array $p, array $f, $now)
	{
		$rows = $this->sent($p['dari'], $p['sampai'], $f, $now);
		return array('total' => self::summarize($rows), 'sumber' => self::group_by($rows, 'sumber'), 'ba' => self::group_by($rows, 'ba'));
	}

	/** @return array per follow up terkirim: id, sumber, ba_id, ba, status, matang (0|1), beli (LogBook membeli), nilai */
	public function sent($dari, $sampai, array $f, $now)
	{
		$after = 'FROM logbooks lb JOIN visits vb ON vb.id = lb.visit_id JOIN stores sb ON sb.id = vb.store_id AND sb.unit = '
			.$this->db->escape(self::UNIT_FIELD).' WHERE lb.customer_id = f.customer_id AND lb.membeli = 1
			AND lb.dibuat_pada > f.terkirim_pada AND vb.tanggal >= DATE(f.terkirim_pada)
			AND vb.tanggal <= DATE_ADD(DATE(f.terkirim_pada), INTERVAL '.self::WINDOW.' DAY)';
		$ripe  = $this->db->escape(date('Y-m-d H:i:s', strtotime($now.' -'.self::WINDOW.' days')));
		return $this->db->select("f.id, f.sumber, f.ba_id, u.nama_lengkap ba, f.status, f.terkirim_pada <= $ripe matang,
			(SELECT COUNT(*) $after) beli, (SELECT COALESCE(SUM(lb.nilai), 0) $after) nilai", FALSE)
			->from('retail_followups f')->join('stores s', 's.id = f.store_id')->join('users u', 'u.id = f.ba_id')
			->where('f.terkirim_pada >=', $dari.' 00:00:00')->where('f.terkirim_pada <=', $sampai.' 23:59:59')
			->where($this->_scope_sql($f), NULL, FALSE)->get()->result_array();
	}

	/**
	 * @param array $rows sent()
	 * @return array terkirim, matang, berjalan, kembali (matang & membeli lagi), nilai (dari yang kembali), dibalas, membeli
	 *               (status BA), persen (kembali ÷ matang), persen_balas (dibalas ÷ terkirim)
	 */
	public static function summarize(array $rows)
	{
		$t = array_fill_keys(self::NUMBERS, 0);
		foreach ($rows as $r) {
			$back = (int) $r['matang'] && (int) $r['beli'] > 0;
			$t['terkirim']++;
			$t['matang'] += (int) $r['matang'];
			$t['kembali'] += (int) $back;
			$t['nilai'] += $back ? (float) $r['nilai'] : 0;
			$t['dibalas'] += (int) in_array($r['status'], array('dibalas', 'membeli'), TRUE);
			$t['membeli'] += (int) ($r['status'] === 'membeli');
		}
		return $t + array('berjalan' => $t['terkirim'] - $t['matang'], 'persen' => self::pct_of($t['kembali'], $t['matang']),
			'persen_balas' => self::pct_of($t['dibalas'], $t['terkirim']));
	}

	/**
	 * @param string $by sumber | ba
	 * @return array per kelompok: kunci, label (+ summarize) — sumber urut SOURCES, BA: paling banyak terkirim dulu
	 */
	public static function group_by(array $rows, $by)
	{
		$groups = array();
		foreach ($rows as $r) $groups[$by === 'ba' ? (int) $r['ba_id'] : $r['sumber']][] = $r;
		$out = array();
		foreach ($groups as $k => $list) {
			$label = $by === 'ba' ? $list[0]['ba'] : (self::SOURCES[$k] ?? $k);
			$out[] = array('kunci' => $k, 'label' => $label) + self::summarize($list);
		}
		$order = array_flip(array_keys(self::SOURCES));
		usort($out, function ($a, $b) use ($by, $order) {
			if ($by === 'ba') return $b['terkirim'] <=> $a['terkirim'] ?: strcmp($a['label'], $b['label']);
			return ($order[$a['kunci']] ?? 99) <=> ($order[$b['kunci']] ?? 99);
		});
		return $out;
	}
}
