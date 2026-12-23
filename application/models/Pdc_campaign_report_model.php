<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Hasil kampanye follow up PDC (tab Analitik › Kampanye, migrasi 100, keputusan 23 Des 2026 —
 * docs/keputusan/2026-12-23-kampanye-retensi-pdc.md). Kampanye = satu kali "Buat follow up" dari hasil filter Analitik
 * (pdc_campaigns); angkanya dihitung langsung dari pdc_followups (status, terkirim_pada, jejak "dibalas") dan belanja yang
 * tertaut atribusi 14 hari (Pdc_followup_model::attribute) — tidak ada angka yang disalin, jadi selalu sama dengan menu Follow up.
 * Tingkat balas & membeli dibagi follow up terkirim (yang belum dikirim belum punya kesempatan).
 */
class Pdc_campaign_report_model extends MY_Model {

	const PER_PAGE = 20;
	/** Sudah pernah dibalas: status sekarang dibalas, atau jejaknya pernah dibalas (lalu membeli / batal) */
	const REPLIED_SQL = "(f.status = 'dibalas' OR EXISTS (SELECT 1 FROM pdc_followup_log l WHERE l.followup_id = f.id
		AND l.status = 'dibalas'))";
	const STATS_SQL = "COUNT(f.id) total, COALESCE(SUM(f.terkirim_pada IS NOT NULL), 0) terkirim,
		COALESCE(SUM(f.status = 'direncanakan'), 0) belum, COALESCE(SUM(f.status = 'batal'), 0) batal,
		COALESCE(SUM(f.status = 'membeli'), 0) membeli, COALESCE(SUM(o.grand_total), 0) omzet";

	/** @return array kampanye yang dibuat dalam periode, terbaru dulu, masing-masing dengan angka STATS_SQL + dibalas */
	public function campaigns($dari, $sampai)
	{
		return array_map('Pdc_campaign_report_model::with_rates', $this->_campaigns()->where('c.dibuat_pada >=', $dari.' 00:00:00')
			->where('c.dibuat_pada <=', $sampai.' 23:59:59')->order_by('c.dibuat_pada DESC, c.id DESC')->get()->result_array());
	}

	/** @return array|NULL satu kampanye dengan angkanya */
	public function campaign($id)
	{
		$row = $this->_campaigns()->where('c.id', (int) $id)->get()->row_array();
		return $row ? self::with_rates($row) : NULL;
	}

	/** @return array total semua kampanye periode ini (jumlah kampanye + angka STATS_SQL + dibalas + tingkat) */
	public static function totals(array $campaigns)
	{
		$keys = array('total', 'terkirim', 'belum', 'batal', 'dibalas', 'membeli', 'omzet');
		$sum  = array_fill_keys($keys, 0);
		foreach ($campaigns as $c) foreach ($keys as $k) $sum[$k] += (int) $c[$k];
		return self::with_rates($sum + array('kampanye' => count($campaigns)));
	}

	/**
	 * Pembanding: follow up BUKAN kampanye yang terkirim dalam periode (manual, otomatis, tugas) — apakah kampanye lebih baik dari
	 * follow up biasa. Dihitung dari tanggal terkirim, bukan tanggal dibuat.
	 */
	public function baseline($dari, $sampai)
	{
		$row = $this->db->select("COUNT(*) terkirim, COALESCE(SUM(f.status = 'membeli'), 0) membeli, COALESCE(SUM(".self::REPLIED_SQL
			."), 0) dibalas", FALSE)->from('pdc_followups f')->where('f.kampanye_id IS NULL', NULL, FALSE)
			->where('f.terkirim_pada >=', $dari.' 00:00:00')->where('f.terkirim_pada <=', $sampai.' 23:59:59')->get()->row_array();
		return self::with_rates($row);
	}

	/** @return array per pengirim (akun yang menandai terkirim): terkirim, dibalas, membeli, omzet + tingkat */
	public function senders($id)
	{
		$rows = $this->db->select("COALESCE(u.nama_lengkap, 'Akun terhapus') nama, COUNT(*) terkirim, COALESCE(SUM(f.status = 'membeli'), 0)
			membeli, COALESCE(SUM(".self::REPLIED_SQL."), 0) dibalas, COALESCE(SUM(o.grand_total), 0) omzet", FALSE)
			->from('pdc_followups f')->join('users u', 'u.id = f.terkirim_oleh', 'left')
			->join('jubelio_orders o', 'o.salesorder_id = f.salesorder_id', 'left')->where('f.kampanye_id', (int) $id)
			->where('f.terkirim_pada IS NOT NULL', NULL, FALSE)->group_by('f.terkirim_oleh, u.nama_lengkap')
			->order_by('membeli DESC, terkirim DESC, nama')->get()->result_array();
		return array_map('Pdc_campaign_report_model::with_rates', $rows);
	}

	/** @param string $status '' = semua, atau status follow up */
	public function followups($id, $status, $offset)
	{
		return $this->_followups($id, $status)->select('f.id, f.status, f.terkirim_pada, f.diubah_pada, c.id customer_id, c.nama_customer,
			u.nama_lengkap pengirim, o.salesorder_no, o.tanggal belanja_pada, o.grand_total belanja_nilai')
			->join('users u', 'u.id = f.terkirim_oleh', 'left')->order_by('o.grand_total IS NULL, f.terkirim_pada IS NULL, c.nama_customer',
			'', FALSE)->limit(self::PER_PAGE, (int) $offset)->get()->result_array();
	}

	public function followups_count($id, $status)
	{
		return $this->_followups($id, $status)->count_all_results();
	}

	/** Tambah balas & beli (persen bulat dari terkirim, NULL bila belum ada yang terkirim) */
	public static function with_rates(array $r)
	{
		$rate = function ($n) use ($r) { return (int) $r['terkirim'] > 0 ? (int) round($n / $r['terkirim'] * 100) : NULL; };
		return $r + array('balas' => $rate((int) $r['dibalas']), 'beli' => $rate((int) $r['membeli']));
	}

	protected function _campaigns()
	{
		return $this->db->select('c.*, t.nama template, u.nama_lengkap pemilik_nama, '.self::STATS_SQL
			.', COALESCE(SUM('.self::REPLIED_SQL.'), 0) dibalas', FALSE)->from('pdc_campaigns c')
			->join('pdc_followups f', 'f.kampanye_id = c.id', 'left')->join('jubelio_orders o', 'o.salesorder_id = f.salesorder_id', 'left')
			->join('pdc_wa_templates t', 't.id = c.template_id', 'left')->join('users u', 'u.id = c.pemilik', 'left')
			->group_by('c.id, t.nama, u.nama_lengkap');
	}

	protected function _followups($id, $status)
	{
		$this->db->from('pdc_followups f')->join('customers c', 'c.id = f.customer_id')
			->join('jubelio_orders o', 'o.salesorder_id = f.salesorder_id', 'left')->where('f.kampanye_id', (int) $id);
		if (isset(Pdc_followup_model::LABELS[$status])) $this->db->where('f.status', $status);
		return $this->db;
	}
}
