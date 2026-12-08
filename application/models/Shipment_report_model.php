<?php

defined('BASEPATH') OR exit('No direct script access allowed');

require_once __DIR__.'/Request_receipt_model.php';   // konstanta kondisi terima

/**
 * Laporan Kiriman (Manager Retail & Admin): seberapa cepat surat permohonan diproses & dikirim, dan seberapa baik kirimannya diterima.
 * - Lama proses per tahap: diajukan → disetujui TL → disetujui MR → diterima di toko (dari stock_request_approvals & stock_requests)
 * - Kiriman belum diterima (semua periode; ≥ 7 hari = terlambat, sama dengan notifikasi)
 * - Kualitas penerimaan per pengirim: distributor (Produk Jual), ekspedisi per nama, diantar TL / MR / driver
 * Periode = bulan surat dibuat; semua kueri dibatasi wilayah pemakai (where_kota).
 */
class Shipment_report_model extends MY_Model {

	const MONTHS = 12;
	const LATE_DAYS = 7;
	const OUTSTANDING_LIMIT = 50;
	const STAGES = array('ke_tl' => 'Diajukan → disetujui Team Leader', 'ke_mr' => 'Sampai Manager Retail → disetujui', 'kirim' => 'Disetujui → diterima di toko');

	public function __construct()
	{
		parent::__construct();
		$this->load->model(array('stock_request_model', 'request_shipping_model'));   // status surat; PENGANTAR (label pengirim)
	}

	/**
	 * @param array $f bulan (Y-m), jalur ('' | jual | standar), kota (0 = semua)
	 * @return array rows (per surat + durasi jam), summary, senders, outstanding
	 */
	public function report(array $f)
	{
		$rows = array_map(array($this, '_with_durations'), $this->_letters($f));
		return array('rows' => $rows, 'summary' => $this->_summary($rows), 'senders' => $this->_senders($rows), 'outstanding' => $this->outstanding($f));
	}

	/** Surat disetujui yang kirimannya belum dicatat diterima (tanpa batas periode), terlama dulu */
	public function outstanding(array $f)
	{
		$this->_base($f)->where('r.status', Stock_request_model::APPROVED)->where('r.diterima_pada IS NULL', NULL, FALSE);
		$rows = $this->db->order_by('r.diputuskan_pada ASC, r.id ASC')->limit(self::OUTSTANDING_LIMIT)->get()->result_array();
		return array_map(function ($r) { return $r + array('hari' => (int) floor((time() - strtotime($r['diputuskan_pada'])) / 86400), 'pengirim' => self::sender($r)); }, $rows);
	}

	/** Nama pengirim untuk pengelompokan: distributor, ekspedisi <nama>, diantar <siapa>, atau tidak tercatat (surat lama) */
	public static function sender(array $r)
	{
		if ($r['jalur'] === 'jual') return 'Distributor (Produk Jual)';
		if ($r['cara_kirim'] === 'Ekspedisi') return 'Ekspedisi '.($r['ekspedisi'] ? mb_strtoupper(trim($r['ekspedisi'])) : '(tanpa nama)');
		if ($r['cara_kirim'] === 'Antar') return 'Diantar '.(isset(Request_shipping_model::PENGANTAR[$r['pengantar']]) ? Request_shipping_model::PENGANTAR[$r['pengantar']] : 'sendiri');
		return 'Cara kirim tidak tercatat';
	}

	/** @return string[] Y-m, bulan ini dulu */
	public static function months()
	{
		$out = array();
		for ($i = 0; $i < self::MONTHS; $i++) $out[] = date('Y-m', strtotime('first day of -'.$i.' months'));
		return $out;
	}

	protected function _letters(array $f)
	{
		$this->_base($f)->select("(SELECT MAX(a.waktu) FROM stock_request_approvals a WHERE a.request_id = r.id AND a.tahap = 'TL' AND a.keputusan = '".Stock_request_model::APPROVED."') AS tl_at,
				(SELECT MAX(a.waktu) FROM stock_request_approvals a WHERE a.request_id = r.id AND a.tahap = 'MR' AND a.keputusan = '".Stock_request_model::APPROVED."') AS mr_at,
				(SELECT COUNT(*) FROM stock_request_items i WHERE i.request_id = r.id) AS item, (SELECT COALESCE(SUM(i.jumlah), 0) FROM stock_request_items i WHERE i.request_id = r.id) AS unit,
				(SELECT COUNT(*) FROM stock_request_items i WHERE i.request_id = r.id
					AND i.kondisi_terima = '".Request_receipt_model::OK."') AS sesuai,
				(SELECT COUNT(*) FROM stock_request_items i WHERE i.request_id = r.id
					AND i.kondisi_terima = '".Request_receipt_model::SHORT."') AS kurang,
				(SELECT COUNT(*) FROM stock_request_items i WHERE i.request_id = r.id
					AND i.kondisi_terima = '".Request_receipt_model::DAMAGED."') AS rusak,
				(SELECT b.nomor FROM stock_requests b WHERE b.surat_asal_id = r.id) AS susulan", FALSE)
			->where('r.dibuat_pada >=', $f['bulan'].'-01 00:00:00')->where('r.dibuat_pada <=', date('Y-m-t', strtotime($f['bulan'].'-01')).' 23:59:59');
		return $this->db->order_by('r.dibuat_pada DESC, r.id DESC')->get()->result_array();
	}

	/** Kolom dasar surat + toko, kota, BA; filter jalur & kota; cakupan wilayah */
	protected function _base(array $f)
	{
		$this->db->select('r.id, r.nomor, r.jalur, r.status, r.tahap, r.tanpa_tl, r.dibuat_pada, r.diputuskan_pada, r.diterima_pada, r.cara_kirim, r.pengantar, r.ekspedisi, r.no_resi,
				s.nama_toko, c.nama_kota, u.nama_lengkap AS ba')
			->from('stock_requests r')->join('stores s', 's.id = r.store_id')->join('cities c', 'c.id = s.kota_id')->join('users u', 'u.id = r.ba_id');
		if ($f['jalur']) $this->db->where('r.jalur', $f['jalur']);
		if ($f['kota']) $this->db->where('s.kota_id', (int) $f['kota']);
		return $this->where_kota('s.kota_id');
	}

	/** Lama tiap tahap dalam jam (NULL bila tahap itu belum / tidak dilalui) */
	protected function _with_durations(array $r)
	{
		$hours = function ($from, $to) { return $from && $to ? max(0, (strtotime($to) - strtotime($from)) / 3600) : NULL; };
		$received = $r['status'] === Stock_request_model::APPROVED ? $hours($r['diputuskan_pada'], $r['diterima_pada']) : NULL;
		return $r + array('pengirim' => self::sender($r), 'ke_tl' => $hours($r['dibuat_pada'], $r['tl_at']),
			'ke_mr' => $hours($r['tl_at'] ?: $r['dibuat_pada'], $r['mr_at']), 'kirim' => $received);
	}

	protected function _summary(array $rows)
	{
		$count = function ($test) use ($rows) { return count(array_filter($rows, $test)); };
		$avg = array();
		foreach (array_keys(self::STAGES) as $stage) $avg[$stage] = self::average(array_column($rows, $stage));
		return array('dibuat' => count($rows), 'menunggu' => $count(function ($r) { return $r['status'] === Stock_request_model::PENDING; }), 'ditolak' => $count(function ($r) { return $r['status'] === Stock_request_model::REJECTED; }),
			'disetujui' => $count(function ($r) { return $r['status'] === Stock_request_model::APPROVED; }), 'diterima' => $count(function ($r) { return (bool) $r['diterima_pada']; }), 'rata' => $avg);
	}

	/** @return array|NULL rata-rata jam & jumlah surat yang dihitung (NULL = belum ada) */
	public static function average(array $values)
	{
		$values = array_filter($values, function ($v) { return $v !== NULL; });
		return $values ? array('jam' => array_sum($values) / count($values), 'n' => count($values)) : NULL;
	}

	/** Kualitas penerimaan per pengirim (surat yang sudah diterima di periode ini), paling bermasalah dulu */
	protected function _senders(array $rows)
	{
		$out = array();
		foreach (array_filter($rows, function ($r) { return (bool) $r['diterima_pada']; }) as $r){
			$s = isset($out[$r['pengirim']]) ? $out[$r['pengirim']] : array('pengirim' => $r['pengirim'], 'surat' => 0, 'item' => 0, 'sesuai' => 0, 'kurang' => 0, 'rusak' => 0, 'kirim' => array());
			foreach (array('item', 'sesuai', 'kurang', 'rusak') as $k) $s[$k] += (int) $r[$k];
			$s['surat']++;
			$s['kirim'][] = $r['kirim'];
			$out[$r['pengirim']] = $s;
		}
		return $this->_rank_senders($out);
	}

	protected function _rank_senders(array $senders)
	{
		$rows = array_map(function ($s) {
			$bad = $s['kurang'] + $s['rusak'];
			return array_merge($s, array('bermasalah' => $s['item'] ? round($bad / $s['item'] * 100) : 0, 'kirim' => self::average($s['kirim'])));
		}, array_values($senders));
		usort($rows, function ($a, $b) { return array($b['bermasalah'], $b['surat']) <=> array($a['bermasalah'], $a['surat']); });
		return $rows;
	}
}
