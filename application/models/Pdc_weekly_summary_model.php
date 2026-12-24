<?php

defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH.'libraries/Rfm_segment.php';
require_once APPPATH.'models/Pdc_customer_model.php';
require_once APPPATH.'models/Pdc_campaign_report_model.php';

/**
 * Ringkasan mingguan Primaderma Center (Analitik tahap H, tanpa migrasi — keputusan 23–24 Des 2026,
 * docs/keputusan/2026-12-23-progres-siklus-ringkasan-pdc.md). Minggu = Senin–Minggu; pembanding = minggu sebelumnya.
 * Isi: omzet, transaksi, pelanggan baru & kembali (Pdc_sales_model::totals), barang naik/turun menurut nominal
 * (Pdc_item_analytics_model::items), follow up yang terkirim minggu itu (balas/membeli/omzet tertaut seperti tab Kampanye), pelanggan
 * yang mulai menjauh (hari ke-61 tanpa belanja jatuh di minggu itu dan belum kembali), cek kulit LineVu di toko PDC.
 * Dihitung langsung dari data; notifikasi lonceng tiap Senin untuk minggu yang baru lewat (Notification_model).
 *
 * @property Pdc_sales_model          $pdc_sales_model
 * @property Pdc_item_analytics_model $pdc_item_analytics_model
 */
class Pdc_weekly_summary_model extends MY_Model {

	const MOVERS = 5;
	const DRIFT  = 5;

	/** @return array week, sales, prev, movers, followup, drift, skin */
	public function build($monday)
	{
		$w = self::week($monday);
		$this->load->model(array('pdc_sales_model', 'pdc_item_analytics_model'));
		$items = $this->pdc_item_analytics_model;
		return array('week' => $w, 'sales' => $this->pdc_sales_model->totals($w['dari'], $w['sampai']),
			'prev' => $this->pdc_sales_model->totals($w['prev_dari'], $w['prev_sampai']),
			'movers' => self::movers($items->items($w['dari'], $w['sampai']), $items->items($w['prev_dari'], $w['prev_sampai'])),
			'followup' => $this->followups($w), 'drift' => $this->drifting($w), 'skin' => $this->skin($w));
	}

	/** @return float[] omzet minggu ini & minggu sebelumnya [omzet, omzet_lalu] (notifikasi; satu query) */
	public function omzet_pair($monday)
	{
		$w = self::week($monday);
		$r = $this->db->query('SELECT COALESCE(SUM(IF(tanggal >= ?, grand_total, 0)), 0) a,
			COALESCE(SUM(IF(tanggal < ?, grand_total, 0)), 0) b
			FROM jubelio_orders WHERE tanggal >= ? AND tanggal <= ?', array($w['dari'], $w['dari'], $w['prev_dari'],
			$w['sampai'].' 23:59:59'))->row_array();
		return array((float) $r['a'], (float) $r['b']);
	}

	/** @return array terkirim, dibalas, membeli, omzet + balas & beli (%) — follow up yang ditandai terkirim minggu itu */
	public function followups(array $w)
	{
		$r = $this->db->select("COUNT(*) terkirim, COALESCE(SUM(f.status = 'membeli'), 0) membeli, COALESCE(SUM("
			.Pdc_campaign_report_model::REPLIED_SQL.'), 0) dibalas, COALESCE(SUM(o.grand_total), 0) omzet', FALSE)
			->from('pdc_followups f')->join('jubelio_orders o', 'o.salesorder_id = f.salesorder_id', 'left')
			->where('f.terkirim_pada >=', $w['dari'].' 00:00:00')->where('f.terkirim_pada <=', $w['sampai'].' 23:59:59')
			->get()->row_array();
		return Pdc_campaign_report_model::with_rates(array_map('floatval', $r));
	}

	/** @return array total & rows (id, nama_customer, terakhir, belanja — belanja seumur hidup terbesar dulu, maks. DRIFT) */
	public function drifting(array $w)
	{
		$days = Rfm_segment::ACTIVE_DAYS + 1;
		$this->db->from('customers c')->join(Pdc_customer_model::STATS_SQL.' s', 's.customer_id = c.id', 'inner', FALSE)
			->where('DATE(s.terakhir) BETWEEN '.$this->db->escape(self::add_days($w['dari'], -$days)).' AND '
				.$this->db->escape(self::add_days(min($w['sampai'], date('Y-m-d')), -$days)), NULL, FALSE);
		$total = $this->db->count_all_results('', FALSE);
		$rows  = $this->db->select('c.id, c.nama_customer, DATE(s.terakhir) terakhir, s.belanja', FALSE)
			->order_by('s.belanja DESC, c.id')->limit(self::DRIFT)->get()->result_array();
		return array('total' => $total, 'rows' => $rows);
	}

	/** @return array pemeriksaan & pelanggan — cek kulit LineVu di toko PDC minggu itu */
	public function skin(array $w)
	{
		$r = $this->db->select('COUNT(*) pemeriksaan, COUNT(DISTINCT a.customer_id) pelanggan', FALSE)->from('skin_analyses a')
			->join('stores st', 'st.id = a.store_id')->where('st.unit', self::UNIT_PDC)
			->where('a.tanggal_pemeriksaan >=', $w['dari'])->where('a.tanggal_pemeriksaan <=', $w['sampai'])->get()->row_array();
		return array('pemeriksaan' => (int) $r['pemeriksaan'], 'pelanggan' => (int) $r['pelanggan']);
	}

	/**
	 * Barang yang paling naik & turun nominalnya dibanding minggu sebelumnya.
	 * @param array $now $prev Pdc_item_analytics_model::items
	 * @return array naik, turun — k, nama, nilai, nilai_lalu, selisih, qty, qty_lalu
	 */
	public static function movers(array $now, array $prev)
	{
		$rows = array();
		foreach (array_keys($now + $prev) as $k) {
			$a = isset($now[$k]) ? $now[$k] : array('nilai' => 0.0, 'qty' => 0.0);
			$b = isset($prev[$k]) ? $prev[$k] : array('nilai' => 0.0, 'qty' => 0.0);
			$rows[] = array('k' => (string) $k, 'nama' => isset($now[$k]) ? $now[$k]['nama'] : $prev[$k]['nama'], 'nilai' => $a['nilai'],
				'nilai_lalu' => $b['nilai'], 'selisih' => $a['nilai'] - $b['nilai'], 'qty' => $a['qty'], 'qty_lalu' => $b['qty']);
		}
		usort($rows, function ($x, $y) { return $y['selisih'] <=> $x['selisih'] ?: strcmp($x['nama'], $y['nama']); });
		$up   = array_filter($rows, function ($r) { return $r['selisih'] > 0; });
		$down = array_reverse(array_filter($rows, function ($r) { return $r['selisih'] < 0; }));
		return array('naik' => array_slice(array_values($up), 0, self::MOVERS),
			'turun' => array_slice(array_values($down), 0, self::MOVERS));
	}

	/** @return array dari, sampai (Senin–Minggu), prev_dari, prev_sampai */
	public static function week($monday)
	{
		return array('dari' => $monday, 'sampai' => self::add_days($monday, 6), 'prev_dari' => self::add_days($monday, -7),
			'prev_sampai' => self::add_days($monday, -1));
	}

	/** @return string Senin (Y-m-d) dari minggu yang memuat $date */
	public static function monday($date)
	{
		return self::add_days($date, 1 - (int) date('N', strtotime($date)));
	}

	/** Minggu yang dibuka: ?minggu= (tanggal mana pun di minggu itu), bawaan minggu lalu; paling jauh minggu berjalan */
	public static function pick($input, $today)
	{
		$current = self::monday($today);
		$ok = is_string($input) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $input)
			&& checkdate((int) substr($input, 5, 2), (int) substr($input, 8, 2), (int) substr($input, 0, 4));
		return $ok ? min(self::monday($input), $current) : self::add_days($current, -7);
	}

	public static function add_days($date, $days)
	{
		return date('Y-m-d', strtotime($date.' '.($days < 0 ? '-' : '+').abs((int) $days).' days'));
	}
}
