<?php

defined('BASEPATH') OR exit('No direct script access allowed');

require_once __DIR__.'/Request_receipt_model.php';   // konstanta kondisi terima

/**
 * Kueri sumber notifikasi v2 (lonceng header). Notifikasi tetap dihitung dari data saat halaman dibuka — tidak ada tabel event;
 * yang disimpan hanya kunci yang sudah dibaca (notification_reads). Semua kueri dibatasi wilayah pemakai (where_kota).
 */
class Notification_feed_model extends MY_Model {

	/** Notifikasi informasi (keputusan, resi, susulan, masalah penerimaan, email gagal) tampil selama sekian hari */
	const RECENT_DAYS = 14;
	/** Kiriman yang belum dicatat diterima sekian hari setelah disetujui dianggap terlambat … */
	const STALE_DAYS = 7;
	/** … dan berhenti diingatkan ke TL / MR / Admin setelah sekian hari (surat lama tidak membanjiri lonceng) */
	const STALE_MAX_DAYS = 30;
	/** Paling banyak sekian item per jenis; sisanya diringkas ("+N surat lain") */
	const LIMIT = 8;

	/** Surat yang menunggu di tahap pemakai; waktu = saat sampai di tahap itu */
	public function waiting(array $steps)
	{
		$waktu = 'COALESCE((SELECT MAX(a.waktu) FROM stock_request_approvals a WHERE a.request_id = r.id), r.dibuat_pada) AS waktu';
		$this->db->select('r.id, r.nomor, r.tahap, r.jalur, r.surat_asal_id, s.nama_toko, u.nama_lengkap AS ba, '.$waktu, FALSE)
			->from('stock_requests r')->join('stores s', 's.id = r.store_id')->join('users u', 'u.id = r.ba_id')
			->where('r.status', Stock_request_model::PENDING)->where_in('r.tahap', $steps);
		$this->where_kota('s.kota_id');
		return $this->db->order_by('waktu DESC, r.id DESC')->limit(self::LIMIT)->get()->result_array();
	}

	/** BA: surat miliknya yang sudah disetujui & kirimannya belum dicatat diterima */
	public function unreceived($ba_id)
	{
		$this->_shipping()->where('r.ba_id', (int) $ba_id);
		return $this->db->order_by('r.diputuskan_pada DESC, r.id DESC')->limit(self::LIMIT)->get()->result_array();
	}

	/** TL / MR / Admin: kiriman di wilayahnya yang belum diterima 7–30 hari setelah disetujui */
	public function stale()
	{
		$this->_shipping()->where('r.diputuskan_pada <=', self::since(self::STALE_DAYS))
			->where('r.diputuskan_pada >=', self::since(self::STALE_MAX_DAYS));
		$this->where_kota('s.kota_id');
		return $this->db->order_by('r.diputuskan_pada DESC, r.id DESC')->limit(self::LIMIT)->get()->result_array();
	}

	/** Penerimaan 14 hari terakhir yang mencatat produk Kurang / Rusak, beserta nomor surat susulannya */
	public function receipt_problems()
	{
		$problems = '(SELECT COUNT(*) FROM stock_request_items i WHERE i.request_id = r.id'
			." AND i.kondisi_terima IN ('".Request_receipt_model::SHORT."','".Request_receipt_model::DAMAGED."')) AS masalah";
		$followup = '(SELECT b.nomor FROM stock_requests b WHERE b.surat_asal_id = r.id) AS susulan';
		$this->db->select('r.id, r.nomor, s.nama_toko, r.diterima_pada AS waktu, '.$problems.', '.$followup, FALSE)
			->from('stock_requests r')->join('stores s', 's.id = r.store_id')
			->where('r.diterima_pada >=', self::since(self::RECENT_DAYS))->having('masalah >', 0);
		$this->where_kota('s.kota_id');
		return $this->db->order_by('r.diterima_pada DESC, r.id DESC')->limit(self::LIMIT)->get()->result_array();
	}

	/** BA: surat susulan otomatis (migrasi 054) yang dibuat untuk suratnya 14 hari terakhir */
	public function followups($ba_id)
	{
		return $this->db->select('b.id, b.nomor, b.dibuat_pada AS waktu, a.nomor AS asal')
			->from('stock_requests b')->join('stock_requests a', 'a.id = b.surat_asal_id')
			->where('b.ba_id', (int) $ba_id)->where('b.dibuat_pada >=', self::since(self::RECENT_DAYS))
			->order_by('b.dibuat_pada DESC, b.id DESC')->limit(self::LIMIT)->get()->result_array();
	}

	/** BA: no. resi kiriman ekspedisi yang baru diisi / diubah (migrasi 055) & kirimannya belum diterima */
	public function resi($ba_id)
	{
		$this->_shipping()->where('r.ba_id', (int) $ba_id)->where('r.no_resi IS NOT NULL', NULL, FALSE)
			->where('r.resi_diisi_pada >=', self::since(self::RECENT_DAYS));
		return $this->db->order_by('r.resi_diisi_pada DESC, r.id DESC')->limit(self::LIMIT)->get()->result_array();
	}

	/** Email surat yang gagal terkirim & belum berhasil dikirim ulang (log terakhir surat itu = Gagal) */
	public function email_failures()
	{
		$latest = 'e.id = (SELECT MAX(e2.id) FROM email_log e2 WHERE e2.request_id = e.request_id)';
		$this->db->select('e.id, e.dibuat_pada AS waktu, r.id AS request_id, r.nomor, r.jalur')
			->from('email_log e')->join('stock_requests r', 'r.id = e.request_id')->join('stores s', 's.id = r.store_id')
			->where('e.status', 'Gagal')->where('e.dibuat_pada >=', self::since(self::RECENT_DAYS))->where($latest, NULL, FALSE);
		$this->where_kota('s.kota_id');
		return $this->db->order_by('e.id DESC')->limit(self::LIMIT)->get()->result_array();
	}

	public static function since($days)
	{
		return date('Y-m-d H:i:s', strtotime('-'.(int) $days.' days'));
	}

	/** Surat disetujui yang kirimannya belum dicatat diterima */
	protected function _shipping()
	{
		$columns = 'r.id, r.nomor, r.ekspedisi, r.no_resi, r.resi_diisi_pada, r.diputuskan_pada, s.nama_toko, u.nama_lengkap AS ba';
		return $this->db->select($columns)
			->from('stock_requests r')->join('stores s', 's.id = r.store_id')->join('users u', 'u.id = r.ba_id')
			->where('r.status', Stock_request_model::APPROVED)->where('r.diterima_pada IS NULL', NULL, FALSE)
			->where('r.jalur !=', 'tl');   // jalur tl: menunggu alokasi TL dulu (PR 3B)
	}
}
