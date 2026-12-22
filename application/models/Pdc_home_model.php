<?php

defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH.'libraries/Sales_period.php';

/**
 * Beranda Primaderma Center (revisi 22 Des 2026 — docs/keputusan/2026-12-22-beranda-pdc.md): ringkasan dari modul lain menurut
 * izin akun — angka utama (omzet hari ini & bulan ini, follow up jatuh tempo, cek kulit bulan ini), "Perlu tindakan hari ini",
 * grafik omzet toko per bulan, dan kartu ringkas Follow up, Penjualan, Pelanggan, Live selling.
 * Semua angka dihitung dari model modulnya masing-masing.
 *
 * @property Pdc_sales_model         $pdc_sales_model
 * @property Pdc_followup_model      $pdc_followup_model
 * @property Pdc_followup_auto_model $pdc_followup_auto_model
 * @property Pdc_task_model          $pdc_task_model
 * @property Pdc_buyer_model         $pdc_buyer_model
 * @property Pdc_customer_model      $pdc_customer_model
 * @property Pdc_tester_model        $pdc_tester_model
 * @property Pdc_live_model          $pdc_live_model
 */
class Pdc_home_model extends MY_Model {

	/** Izin yang menentukan isi Beranda (dibaca controller lewat can()) */
	const PERMS = array('pdc.sales', 'pdc.serve', 'pdc.linevu', 'pdc.tester', 'pdc.live', 'pdc.live_verify', 'pdc.settings');
	const TOP_ITEMS = 3;
	const MONTHS = 6;   // grafik "Omzet toko per bulan": bulan ini + 5 bulan sebelumnya

	/**
	 * @param array $can izin (PERMS) => bool; $user_id akun yang membuka (live selling miliknya bila tanpa pdc.live_verify)
	 * @return array sales, service, skin, testers, live — NULL bila tanpa izin modulnya
	 */
	public function build(array $can, $user_id)
	{
		return array(
			'sales'   => $can['pdc.sales'] ? $this->sales(date('Y-m-d')) : NULL,
			'service' => $can['pdc.serve'] ? $this->service() : NULL,
			'skin'    => $can['pdc.linevu'] ? $this->skin(date('Y-m-01')) : NULL,
			'testers' => $can['pdc.tester'] ? $this->_model('pdc_tester_model')->due_count() : NULL,
			'live'    => $can['pdc.live'] ? $this->live(date('Y-m'), $can['pdc.live_verify'] ? 0 : (int) $user_id) : NULL,
		);
	}

	/**
	 * Omzet hari ini, bulan ini vs periode yang sama bulan lalu (1 s.d. tanggal yang sama), barang terlaris bulan ini.
	 * @return array hari, bulan, bulan_lalu (Pdc_sales_model::totals), sampai_lalu (Y-m-d), top (Pdc_sales_model::top_items),
	 *               bulanan (Pdc_sales_model::monthly, MONTHS bulan terakhir)
	 */
	public function sales($today)
	{
		$s     = $this->_model('pdc_sales_model');
		$first = substr($today, 0, 8).'01';
		$prev  = Sales_period::shift_months($today, 1);
		return array('hari' => $s->totals($today, $today),
			'bulan' => $s->totals($first, $today), 'bulan_lalu' => $s->totals(substr($prev, 0, 8).'01', $prev), 'sampai_lalu' => $prev,
			'top' => array_slice($s->top_items($first, $today), 0, self::TOP_ITEMS),
			'bulanan' => $s->monthly(Sales_period::shift_months($first, self::MONTHS - 1), $today));
	}

	/**
	 * Follow up & tugas (izin pdc.serve). Follow up otomatis dari penjualan dibuat dulu (sama dengan Tugas Hari Ini) supaya
	 * angkanya sama dengan halaman tujuan.
	 * @return array due, tasks (jenis => [judul, keterangan, jumlah]), unlinked, recap (terkirim, membeli, nilai), segments
	 */
	public function service()
	{
		$this->_model('pdc_followup_auto_model')->generate();
		$tasks = array();
		foreach ($this->_model('pdc_task_model')->groups() as $type => $g)
			$tasks[$type] = array($g[0], $g[1], $this->pdc_task_model->count_type($type));
		$recap = $this->_model('pdc_followup_model')->recap();
		return array('due' => $this->pdc_followup_model->due_count(), 'tasks' => $tasks,
			'unlinked' => $this->_model('pdc_buyer_model')->queue_count(), 'recap' => $recap['total'],
			'segments' => $this->_model('pdc_customer_model')->segment_counts(''));
	}

	/** @return array pemeriksaan & pelanggan — cek kulit LineVu di toko PDC sejak $from (Y-m-d) */
	public function skin($from)
	{
		$r = $this->db->select('COUNT(*) pemeriksaan, COUNT(DISTINCT a.customer_id) pelanggan', FALSE)->from('skin_analyses a')
			->join('stores st', 'st.id = a.store_id')->where('st.unit', self::UNIT_PDC)->where('a.tanggal_pemeriksaan >=', $from)
			->get()->row_array();
		return array('pemeriksaan' => (int) $r['pemeriksaan'], 'pelanggan' => (int) $r['pelanggan']);
	}

	/**
	 * Live selling bulan $month (Y-m): seluruh tim ($user_id 0, izin pdc.live_verify) atau akun sendiri.
	 * @return array sesi, detik, omzet (sementara), kurang (hari di bawah target), ba (yang melapor), sendiri (bool)
	 */
	public function live($month, $user_id)
	{
		$sum = array('sesi' => 0, 'detik' => 0, 'omzet' => 0, 'kurang' => 0, 'ba' => 0, 'sendiri' => $user_id > 0);
		foreach ($this->_model('pdc_live_model')->team($month) as $r){
			if ($user_id && (int) $r['id'] !== $user_id) continue;
			foreach (array('sesi', 'detik', 'omzet', 'kurang') as $k) $sum[$k] += (int) $r[$k];
			$sum['ba'] += $r['sesi'] > 0 ? 1 : 0;
		}
		return $sum;
	}

	/** Muat model modul lain sekali, lalu kembalikan instansinya */
	protected function _model($name)
	{
		$this->load->model($name);
		return $this->$name;
	}
}
