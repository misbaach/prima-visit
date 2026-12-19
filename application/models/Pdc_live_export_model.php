<?php

defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH.'libraries/Live_export_match.php';
require_once APPPATH.'models/Pdc_live_model.php';

/**
 * Ekspor bulanan live selling (migrasi 085, docs/keputusan/2026-12-18-live-selling-pdc.md §4.4–4.6): satu ekspor aktif per
 * akun per bulan, diunggah mulai tanggal kunci (tgl 15 bulan berikutnya). Unggah ulang menggantikan ekspor aktif; riwayat tetap.
 */
class Pdc_live_export_model extends MY_Model {

	const UNLOCK_DAY = 15;
	const SUM_FIELDS = array('omzet', 'omzet_dibuat', 'pesanan', 'produk', 'sesi', 'durasi_detik', 'penonton', 'komentar', 'keranjang');

	/** @return string Y-m-d tanggal kunci: ekspor bulan $month (Y-m) boleh diunggah mulai tanggal ini */
	public static function unlock_date($month)
	{
		return date('Y-m-', strtotime($month.'-01 +1 month')).self::UNLOCK_DAY;
	}

	/** @return array|NULL ekspor + platform, nama toko, shopee_user_id akun & nama pengunggah */
	public function find($id)
	{
		return $this->_base()->where('e.id', (int) $id)->get()->row_array() ?: NULL;
	}

	/** @return array[] semua unggahan akun di bulan itu (aktif & yang sudah digantikan), terbaru dulu */
	public function history($akun_id, $month)
	{
		return $this->_base()->where(array('e.akun_id' => (int) $akun_id, 'e.bulan' => $month))->order_by('e.id', 'DESC')
			->get()->result_array();
	}

	/** @return array [akun_id => ekspor aktif] di bulan $month */
	public function active(array $akun_ids, $month)
	{
		if ( ! $akun_ids) return array();
		$rows = $this->_base()->where_in('e.akun_id', array_map('intval', $akun_ids))->where(array('e.bulan' => $month, 'e.aktif' => 1))
			->get()->result_array();
		return array_column($rows, NULL, 'akun_id');
	}

	/** @return array[] sesi ekspor TikTok, urut jam mulai */
	public function sessions($ekspor_id)
	{
		return $this->db->order_by('mulai')->get_where('pdc_live_export_sessions', array('ekspor_id' => (int) $ekspor_id))->result_array();
	}

	/** @return array[] laporan harian akun $akun_id di bulan $month (semua BA) + nama BA, urut jam mulai */
	public function reports($akun_id, $month)
	{
		list($from, $to) = Pdc_live_model::month_range($month);
		return $this->db->select('s.id, s.user_id, s.mulai, s.durasi_detik, s.omzet_sementara, u.nama_lengkap')->from('pdc_live_sessions s')
			->join('users u', 'u.id = s.user_id')->where(array('s.akun_id' => (int) $akun_id, 's.mulai >=' => $from, 's.mulai <' => $to))
			->order_by('s.mulai')->get()->result_array();
	}

	/** @return string[] [room_id => nama toko] sesi yang sudah ada di ekspor aktif akun LAIN */
	public function rooms_elsewhere(array $room_ids, $akun_id)
	{
		if ( ! $room_ids) return array();
		$rows = $this->db->select('s.room_id, a.nama_toko')->from('pdc_live_export_sessions s')
			->join('pdc_live_exports e', 'e.id = s.ekspor_id')->join('pdc_live_accounts a', 'a.id = e.akun_id')
			->where(array('e.aktif' => 1, 'e.akun_id !=' => (int) $akun_id))->where_in('s.room_id', $room_ids)->get()->result_array();
		return array_column($rows, 'nama_toko', 'room_id');
	}

	/** Hasil pencocokan ekspor $e (baris find/active) dengan laporan harian — lihat Live_export_match */
	public function match(array $e, array $sessions = NULL)
	{
		$reports = $this->reports($e['akun_id'], $e['bulan']);
		if ($e['platform'] === 'shopee') return Live_export_match::shopee($e, $reports);
		return Live_export_match::tiktok($sessions === NULL ? $this->sessions($e['id']) : $sessions, $reports);
	}

	/**
	 * Simpan ekspor baru & nonaktifkan ekspor aktif sebelumnya (satu transaksi).
	 * @param array $x akun_id, bulan, berkas, nama_berkas, diunggah_oleh + hasil Live_export_parser::fit (periode, ringkasan, sesi)
	 * @return int id ekspor
	 */
	public function save(array $x)
	{
		return $this->_transaction(function () use ($x) {
			$this->db->where(array('akun_id' => (int) $x['akun_id'], 'bulan' => $x['bulan']))
				->update('pdc_live_exports', array('aktif' => 0));
			$this->db->insert('pdc_live_exports', self::_row($x));
			$id = (int) $this->db->insert_id();
			if ($x['sesi']) $this->db->insert_batch('pdc_live_export_sessions',
				array_map(function ($s) use ($id) { return array('ekspor_id' => $id) + $s; }, $x['sesi']));
			return $id;
		}, 'Ekspor gagal disimpan. Silakan coba lagi.');
	}

	/**
	 * Akun yang dipegang BA di bulan itu + ekspor aktifnya & jumlah tanda pencocokan — bagian "Ekspor bulanan" halaman BA.
	 * @return array[] akun + ekspor (array|NULL), tanda (int)
	 */
	public function overview($user_id, $month)
	{
		$this->load->model('pdc_live_setting_model');
		$accounts = $this->pdc_live_setting_model->accounts_in_month($user_id, $month);
		$active   = $this->active(array_column($accounts, 'id'), $month);
		return array_map(function ($a) use ($active) {
			$e = isset($active[$a['id']]) ? $active[$a['id']] : NULL;
			return $a + array('ekspor' => $e, 'tanda' => $e ? Live_export_match::flags($e['platform'], $this->match($e)) : 0);
		}, $accounts);
	}

	protected static function _row(array $x)
	{
		$row = array_intersect_key($x, array_flip(array('akun_id', 'bulan', 'berkas', 'nama_berkas', 'diunggah_oleh')));
		return $row + array_intersect_key($x['ringkasan'], array_flip(self::SUM_FIELDS)) + array('aktif' => 1,
			'periode_awal' => $x['periode'] ? $x['periode'][0] : NULL, 'periode_akhir' => $x['periode'] ? $x['periode'][1] : NULL,
			'diunggah_pada' => date('Y-m-d H:i:s'));
	}

	protected function _base()
	{
		return $this->db->select('e.*, a.platform, a.nama_toko, a.shopee_user_id, u.nama_lengkap pengunggah')->from('pdc_live_exports e')
			->join('pdc_live_accounts a', 'a.id = e.akun_id')->join('users u', 'u.id = e.diunggah_oleh', 'left');
	}
}
