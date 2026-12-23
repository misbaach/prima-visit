<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Verifikasi live selling per BA per bulan (migrasi 086, docs/keputusan/2026-12-18-live-selling-pdc.md §4.7). Riwayat aksi
 * disimpan utuh; status bulan = aksi terakhir (belum ada aksi = terbuka). Bulan diajukan / disetujui terkunci: laporan harian
 * dan ekspor bulan itu tidak bisa diubah. Setujui membekukan insentif bulan itu (Pdc_live_incentive_model, migrasi 097).
 *
 * @property Pdc_live_incentive_model $pdc_live_incentive_model
 */
class Pdc_live_review_model extends MY_Model {

	const STATUS = array('ajukan' => 'diajukan', 'setujui' => 'disetujui', 'kembalikan' => 'dikembalikan', 'buka' => 'terbuka');
	const LABELS = array('terbuka' => 'Belum diajukan', 'diajukan' => 'Menunggu verifikasi', 'disetujui' => 'Disetujui',
		'dikembalikan' => 'Dikembalikan');
	const ACTIONS = array('ajukan' => 'Diajukan', 'setujui' => 'Disetujui', 'kembalikan' => 'Dikembalikan', 'buka' => 'Kunci dibuka');
	const FROM = array('ajukan' => array('terbuka', 'dikembalikan'), 'setujui' => array('diajukan'), 'kembalikan' => array('diajukan'),
		'buka' => array('disetujui'));
	const LOCKED = array('diajukan', 'disetujui');
	const TONES  = array('terbuka' => 'bg-line-100 text-ink-700', 'diajukan' => 'bg-amber-100 text-amber-900',
		'disetujui' => 'bg-brand-mint-50 text-brand-mint-800', 'dikembalikan' => 'bg-red-50 text-red-800');   // warna pil status

	/** @return string status bulan $month (Y-m) milik BA $user_id: terbuka | diajukan | disetujui | dikembalikan */
	public function status($user_id, $month)
	{
		$aksi = $this->db->select('aksi')->where(array('user_id' => (int) $user_id, 'bulan' => $month))->order_by('id', 'DESC')
			->limit(1)->get('pdc_live_reviews')->row('aksi');
		return $aksi ? self::STATUS[$aksi] : 'terbuka';
	}

	public function locked($user_id, $month)
	{
		return in_array($this->status($user_id, $month), self::LOCKED, TRUE);
	}

	/** @return string[] [user_id => status] BA yang punya riwayat di bulan $month (yang lain = terbuka) */
	public function statuses($month)
	{
		$rows = $this->db->query('SELECT r.user_id, r.aksi FROM pdc_live_reviews r JOIN (SELECT user_id, MAX(id) id FROM pdc_live_reviews'
			.' WHERE bulan = ? GROUP BY user_id) m ON m.id = r.id', array($month))->result_array();
		return array_map(function ($aksi) { return self::STATUS[$aksi]; }, array_column($rows, 'aksi', 'user_id'));
	}

	/** @return array[] riwayat aksi BA di bulan itu + nama pelaku, terbaru dulu */
	public function history($user_id, $month)
	{
		return $this->db->select('r.*, u.nama_lengkap pelaku')->from('pdc_live_reviews r')->join('users u', 'u.id = r.oleh', 'left')
			->where(array('r.user_id' => (int) $user_id, 'r.bulan' => $month))->order_by('r.id', 'DESC')->get()->result_array();
	}

	/**
	 * Catat aksi bila status saat ini mengizinkan (FROM); baris akun BA dikunci selama transaksi agar dua pemeriksa tidak
	 * memproses bulan yang sama bersamaan.
	 * @param array $d aksi, catatan, oleh
	 */
	public function act($user_id, $month, array $d)
	{
		return $this->_transaction(function () use ($user_id, $month, $d) {
			$this->db->where('id', (int) $user_id);
			$this->_get_for_update('users');
			$now = $this->status($user_id, $month);
			if ( ! in_array($now, self::FROM[$d['aksi']], TRUE))
				throw new Domain_exception('Bulan ini berstatus "'.self::LABELS[$now].'"; tindakan tidak bisa dilakukan.',
					array(), array(), 409);
			$this->db->insert('pdc_live_reviews', array('user_id' => (int) $user_id, 'bulan' => $month, 'aksi' => $d['aksi'],
				'catatan' => $d['catatan'] ?: NULL, 'oleh' => (int) $d['oleh'], 'pada' => date('Y-m-d H:i:s')));
			$this->_incentive($user_id, $month, $d['aksi']);
			return self::STATUS[$d['aksi']];
		});
	}

	/** Setujui → insentif bulan itu dibekukan bersama salinan rumusnya (migrasi 097); buka kunci → dihapus, kembali perkiraan */
	protected function _incentive($user_id, $month, $aksi)
	{
		if ( ! in_array($aksi, array('setujui', 'buka'), TRUE)) return;
		$this->load->model('pdc_live_incentive_model');
		if ($aksi === 'setujui') $this->pdc_live_incentive_model->snapshot($user_id, $month);
		else $this->pdc_live_incentive_model->drop($user_id, $month);
	}

	/** @return array[] BA yang menunggu verifikasi (status terakhir = diajukan) + nama & waktu ajukan — notifikasi Supervisor */
	public function waiting()
	{
		return $this->db->query("SELECT r.user_id, r.bulan, r.pada, u.nama_lengkap FROM pdc_live_reviews r JOIN users u ON u.id = r.user_id
			JOIN (SELECT user_id, bulan, MAX(id) id FROM pdc_live_reviews GROUP BY user_id, bulan) m ON m.id = r.id
			WHERE r.aksi = 'ajukan' ORDER BY r.pada")->result_array();
	}

	/** @return array[] keputusan (setujui / kembalikan / buka) atas bulan milik $user_id dalam $days hari — notifikasi BA */
	public function decisions($user_id, $days)
	{
		return $this->db->select('r.id, r.bulan, r.aksi, r.catatan, r.pada, u.nama_lengkap pelaku')->from('pdc_live_reviews r')
			->join('users u', 'u.id = r.oleh', 'left')->where(array('r.user_id' => (int) $user_id, 'r.aksi !=' => 'ajukan',
				'r.pada >=' => date('Y-m-d H:i:s', strtotime('-'.(int) $days.' days'))))->order_by('r.id', 'DESC')->get()->result_array();
	}
}
