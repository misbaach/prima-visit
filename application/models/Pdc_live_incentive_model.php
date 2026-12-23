<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Insentif live selling BA PDC — Tahap 3 (migrasi 097, docs/keputusan/2026-12-18-live-selling-pdc.md §13).
 * Rumus diatur Admin PDC dan berlaku sejak bulan tertentu: persen omzet final Shopee & TikTok, rupiah per jam live (opsional),
 * dan bonus bertingkat (opsional: omzet final total ≥ Rp X → tambahan persen dari seluruh omzet final). Durasi kurang target
 * tidak memotong insentif. Saat bulan disetujui angka & rumusnya dibekukan (snapshot); sebelum itu ditampilkan sebagai perkiraan.
 */
class Pdc_live_incentive_model extends MY_Model {

	const MAX_TIERS = 3;
	const LABELS = array('final' => 'Final', 'perkiraan' => 'Perkiraan', 'tanpa' => 'Belum ada rumus');
	const TONES  = array('final' => 'bg-brand-mint-50 text-brand-mint-800', 'perkiraan' => 'bg-amber-100 text-amber-900',
		'tanpa' => 'bg-line-100 text-ink-700');
	const RULE_KEYS = array('id', 'berlaku_sejak', 'persen_shopee', 'persen_tiktok', 'rp_per_jam', 'tingkat');

	/** @return array[] semua rumus, terbaru dulu, + tingkat (array) & nama pengubah */
	public function rules()
	{
		$rows = $this->db->select('r.*, u.nama_lengkap pengubah')->from('pdc_live_incentive_rules r')
			->join('users u', 'u.id = r.diubah_oleh', 'left')->order_by('r.berlaku_sejak', 'DESC')->get()->result_array();
		return array_map(array($this, '_decode'), $rows);
	}

	public function find_rule($id)
	{
		$row = $this->db->get_where('pdc_live_incentive_rules', array('id' => (int) $id))->row_array();
		return $row ? $this->_decode($row) : NULL;
	}

	/** @return array|NULL rumus yang berlaku di bulan $month (Y-m): berlaku_sejak terbaru yang ≤ $month */
	public function rule_for($month)
	{
		$row = $this->db->where('berlaku_sejak <=', $month)->order_by('berlaku_sejak', 'DESC')->limit(1)
			->get('pdc_live_incentive_rules')->row_array();
		return $row ? $this->_decode($row) : NULL;
	}

	/**
	 * Tambah ($id 0) atau ubah rumus. Satu bulan hanya boleh punya satu rumus.
	 * @param array $d berlaku_sejak, persen_shopee, persen_tiktok, rp_per_jam, tingkat (array [min, persen]), catatan
	 */
	public function save_rule($id, array $d, $by)
	{
		$same = $this->db->where(array('berlaku_sejak' => $d['berlaku_sejak'], 'id !=' => (int) $id))
			->count_all_results('pdc_live_incentive_rules');
		if ($same) throw new Domain_exception('Sudah ada rumus yang berlaku sejak bulan itu; ubah rumus tersebut.',
			array('berlaku_sejak' => 'Bulan ini sudah punya rumus.'));
		$d = array('tingkat' => $d['tingkat'] ? json_encode($d['tingkat']) : NULL, 'catatan' => $d['catatan'] ?: NULL,
			'diubah_oleh' => (int) $by, 'diubah_pada' => date('Y-m-d H:i:s')) + $d;
		if ($id) return $this->db->where('id', (int) $id)->update('pdc_live_incentive_rules', $d);
		$this->db->insert('pdc_live_incentive_rules', $d);
		return (int) $this->db->insert_id();
	}

	/** Bulan yang sudah disetujui tetap memakai salinan rumusnya (aturan_id menjadi NULL) */
	public function delete_rule($id)
	{
		$this->db->where('id', (int) $id)->delete('pdc_live_incentive_rules');
	}

	/**
	 * Tambahkan "insentif" ke tiap baris rekap (id BA, detik, final): angka beku bila bulan sudah disetujui, selain itu perkiraan
	 * dari rumus yang berlaku. @return array[] baris + insentif (lihat compute() + status final | perkiraan | tanpa)
	 */
	public function attach($month, array $rows)
	{
		$rule  = $this->rule_for($month);
		$snaps = $this->_snapshots($month, array_column($rows, 'id'));
		return array_map(function ($r) use ($rule, $snaps) {
			if (isset($snaps[$r['id']])) return $r + array('insentif' => $snaps[$r['id']]);
			return $r + array('insentif' => self::compute($rule, $r) + array('status' => $rule ? 'perkiraan' : 'tanpa'));
		}, $rows);
	}

	/** @return array insentif satu BA di bulan $month (lihat attach) */
	public function of($user_id, $month)
	{
		$rows = $this->attach($month, array($this->_base($user_id, $month)));
		return $rows[0]['insentif'];
	}

	/** Bekukan insentif bulan BA saat disetujui (dipanggil di dalam transaksi Pdc_live_review_model::act) */
	public function snapshot($user_id, $month)
	{
		$rule = $this->rule_for($month);
		$x    = self::compute($rule, $this->_base($user_id, $month));
		$copy = $rule ? json_encode(array_intersect_key($rule, array_flip(self::RULE_KEYS))) : NULL;
		$this->db->replace('pdc_live_incentives', array('user_id' => (int) $user_id, 'bulan' => $month,
			'aturan_id' => $rule ? $rule['id'] : NULL, 'aturan' => $copy,
			'omzet_shopee' => $x['shopee'], 'omzet_tiktok' => $x['tiktok'], 'detik' => $x['detik'], 'insentif_omzet' => $x['omzet'],
			'insentif_tingkat' => $x['tingkat'], 'insentif_jam' => $x['jam'], 'insentif_total' => $x['total'],
			'dihitung_pada' => date('Y-m-d H:i:s')));
	}

	/** Kunci dibuka → insentif dihitung ulang (perkiraan) sampai disetujui lagi */
	public function drop($user_id, $month)
	{
		$this->db->where(array('user_id' => (int) $user_id, 'bulan' => $month))->delete('pdc_live_incentives');
	}

	/**
	 * Hitung insentif. $row: detik, final (shopee, tiktok | NULL). Tingkat tertinggi yang tercapai dipakai, dihitung dari seluruh
	 * omzet final (bukan selisih di atas batas). @return array shopee, tiktok, detik, omzet, tingkat, persen_tingkat, jam, total, aturan
	 */
	public static function compute($rule, array $row)
	{
		$f = isset($row['final']) && $row['final'] ? $row['final'] : array('shopee' => 0, 'tiktok' => 0);
		$x = array('shopee' => (int) $f['shopee'], 'tiktok' => (int) $f['tiktok'], 'detik' => (int) $row['detik'], 'aturan' => $rule);
		if ( ! $rule) return $x + array('omzet' => 0, 'tingkat' => 0, 'persen_tingkat' => 0, 'jam' => 0, 'total' => 0);
		$x['omzet'] = (int) round($x['shopee'] * $rule['persen_shopee'] / 100 + $x['tiktok'] * $rule['persen_tiktok'] / 100);
		$x['persen_tingkat'] = self::tier_percent($rule['tingkat'], $x['shopee'] + $x['tiktok']);
		$x['tingkat'] = (int) round(($x['shopee'] + $x['tiktok']) * $x['persen_tingkat'] / 100);
		$x['jam']     = (int) round($x['detik'] * $rule['rp_per_jam'] / 3600);
		return $x + array('total' => $x['omzet'] + $x['tingkat'] + $x['jam']);
	}

	/** @return array|NULL tingkat tercapai (min ≤ $total) dengan persen bonus terbesar */
	public static function tier_of(array $tiers, $total)
	{
		$best = NULL;
		foreach ($tiers as $t) if ($total >= $t['min'] && ( ! $best || $t['persen'] > $best['persen'])) $best = $t;
		return $best;
	}

	public static function tier_percent(array $tiers, $total)
	{
		$t = self::tier_of($tiers, $total);
		return $t ? (float) $t['persen'] : 0;
	}

	/** @return string persen tampilan Indonesia tanpa nol berlebih: 2.50 → "2,5%" */
	public static function pct($v)
	{
		return str_replace('.', ',', rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.')).'%';
	}

	/** @return array[] [user_id => insentif beku (beku = waktu dihitung; tanpa rumus saat disetujui → status tanpa)] */
	protected function _snapshots($month, array $ids)
	{
		if ( ! $ids) return array();
		$rows = $this->db->where('bulan', $month)->where_in('user_id', array_map('intval', $ids))
			->get('pdc_live_incentives')->result_array();
		$out  = array();
		foreach ($rows as $s) $out[$s['user_id']] = self::_frozen($s);
		return $out;
	}

	protected static function _frozen(array $s)
	{
		$rule = $s['aturan'] ? json_decode($s['aturan'], TRUE) : NULL;
		$pct  = $rule ? self::tier_percent($rule['tingkat'], $s['omzet_shopee'] + $s['omzet_tiktok']) : 0;
		return array('shopee' => (int) $s['omzet_shopee'], 'tiktok' => (int) $s['omzet_tiktok'], 'detik' => (int) $s['detik'],
			'aturan' => $rule, 'omzet' => (int) $s['insentif_omzet'], 'tingkat' => (int) $s['insentif_tingkat'], 'persen_tingkat' => $pct,
			'jam' => (int) $s['insentif_jam'], 'total' => (int) $s['insentif_total'], 'status' => $rule ? 'final' : 'tanpa',
			'beku' => $s['dihitung_pada']);
	}

	/** Baris dasar satu BA: omzet final (penanggung jawab akun) & total durasi laporan bulan itu */
	protected function _base($user_id, $month)
	{
		$this->load->model(array('pdc_live_model', 'pdc_live_export_model'));
		$final = $this->pdc_live_export_model->final_by_ba($month);
		return array('id' => (int) $user_id, 'final' => isset($final[$user_id]) ? $final[$user_id] : NULL,
			'detik' => array_sum(array_column($this->pdc_live_model->days($user_id, $month), 'detik')));
	}

	protected function _decode(array $r)
	{
		$r['tingkat'] = $r['tingkat'] ? json_decode($r['tingkat'], TRUE) : array();
		foreach (array('persen_shopee', 'persen_tiktok') as $k) $r[$k] = (float) $r[$k];
		$r['rp_per_jam'] = (int) $r['rp_per_jam'];
		return $r;
	}
}
