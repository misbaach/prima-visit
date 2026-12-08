<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * @property Master_model       $master_model
 * @property Tl_checklist_model $tl_checklist_model
 */
class Tl_visit_model extends MY_Model {

	const RUNNING     = 'Berjalan';
	const DONE        = 'Selesai';
	const AUTO_CLOSED = 'Ditutup Otomatis';
	const STATUSES    = array(self::RUNNING, self::DONE, self::AUTO_CLOSED);
	/** Jam check-out untuk kunjungan yang ditutup otomatis (akhir hari kunjungan) */
	const AUTO_CLOSE_TIME = '23:59:59';

	/** @return int */
	/**
	 * Kunjungan hari-hari sebelumnya yang belum check-out → "Ditutup Otomatis" dengan jam tutup = akhir hari kunjungan.
	 * Dijalankan Cron::harian saja (bukan lagi saat halaman dibuka). Titik integrasi API absen & jadwal toko (rencana):
	 * bila jam pulang TL dari sistem absen tersedia, pakai jam itu di sini sebagai pengganti AUTO_CLOSE_TIME.
	 * @return int jumlah kunjungan yang ditutup
	 */
	public function auto_close_stale()
	{
		$this->db->set('status', self::AUTO_CLOSED)->set('waktu_check_out', "CONCAT(tanggal, ' ".self::AUTO_CLOSE_TIME."')", FALSE)
			->where('status', self::RUNNING)->where('tanggal <', date('Y-m-d'))->update('tl_visits');
		return $this->db->affected_rows();
	}

	/** @return array|NULL */
	public function active($tl_id)
	{
		$this->_list_query()->where('v.tl_id', (int) $tl_id)->where('v.status', self::RUNNING);
		$row = $this->db->order_by('v.id', 'DESC')->limit(1)->get()->row_array();
		return $row ? $this->_row($row) : NULL;
	}

	/** @return int */
	public function today_store_id($tl_id)
	{
		$where = array('tl_id' => (int) $tl_id, 'tanggal' => date('Y-m-d'));
		return (int) $this->db->select('store_id')->where($where)->order_by('id', 'DESC')->limit(1)->get('tl_visits')->row('store_id');
	}

	/** @return array */
	public function check_in($tl_id, $store_id)
	{
		$active = $this->active($tl_id);
		if ($active) throw new Domain_exception('Selesaikan dulu kunjungan di '.$active['toko'].' (check-out).');
		$this->load->model('master_model');
		if ( ! $this->master_model->visitable_store($store_id)){
			$msg = 'Toko tidak ditemukan atau di luar wilayah Anda.';
			throw new Domain_exception($msg, array('store_id' => 'Pilih toko di wilayah Anda.'));
		}
		$now = date('Y-m-d H:i:s');
		$this->db->insert('tl_visits', array('tl_id' => (int) $tl_id, 'store_id' => (int) $store_id, 'tanggal' => substr($now, 0, 10), 'waktu_check_in' => $now, 'status' => 'Berjalan'));
		return $this->active($tl_id);
	}

	/** @return array */
	public function check_out($tl_id)
	{
		$active = $this->active($tl_id);
		if ( ! $active) throw new Domain_exception('Tidak ada kunjungan yang sedang berjalan.');
		$this->load->model('tl_checklist_model');
		$sections = $this->tl_checklist_model->sections_of($active['id']);
		$missing  = Tl_checklist_model::missing($sections);
		if ($missing) throw new Domain_exception('Lengkapi dulu bagian: '.implode(', ', $missing).'.', array(), array('missing' => $missing), 409);
		$this->db->where('id', $active['id'])->update('tl_visits', $this->_closing_fields($sections));
		return $this->find($active['id']);
	}

	protected function _closing_fields(array $sections)
	{
		$k = $sections['kesimpulan']['jawaban'];
		return array('status' => self::DONE, 'waktu_check_out' => date('Y-m-d H:i:s'), 'catatan' => $k['catatan_ba'],
			'skor' => Tl_checklist_model::score($sections),
			'nilai' => $k['nilai'], 'catatan_ba' => $k['catatan_ba'], 'tindak_lanjut' => $k['tindak_lanjut'] !== '' ? $k['tindak_lanjut'] : NULL, 'tenggat' => $k['tenggat'] !== '' ? $k['tenggat'] : NULL);
	}

	/**
	 * @return array visit_id, foto_lama
	 */
	public function save_section($tl_id, $bagian, array $input)
	{
		$active = $this->active($tl_id);
		if ( ! $active) throw new Domain_exception('Tidak ada kunjungan yang sedang berjalan — check-in dulu.', array(), array(), 409);
		$this->load->model('tl_checklist_model');
		return array('visit_id' => $active['id'], 'foto_lama' => $this->tl_checklist_model->save_section($active['id'], $bagian, $input));
	}

	public function find_visible($id, $tl_id)
	{
		$this->_list_query()->where('v.id', (int) $id);
		if ($tl_id) $this->db->where('v.tl_id', (int) $tl_id);
		else $this->where_kota('s.kota_id');
		$row = $this->db->get()->row_array();
		return $row ? $this->_row($row) : NULL;
	}

	public function latest_for_store($store_id)
	{
		$row = $this->_list_query()->where('v.store_id', (int) $store_id)->where('v.status', self::DONE)
			->where('v.nilai IS NOT NULL', NULL, FALSE)
			->where('v.tanggal >=', date('Y-m-d', strtotime('-30 days')))->order_by('v.waktu_check_out DESC, v.id DESC')->limit(1)->get()->row_array();
		return $row ? $this->_row($row) : NULL;
	}

	public function find($id)
	{
		$row = $this->_list_query()->where('v.id', (int) $id)->get()->row_array();
		return $row ? $this->_row($row) : NULL;
	}

	/**
	 * @param array $f dari, sampai, tl, toko, status
	 */
	public function history(array $f, $limit = NULL, $offset = 0)
	{
		$this->_history_query($f);
		$this->db->order_by('v.tanggal DESC, v.waktu_check_in DESC');
		if ($limit) $this->db->limit($limit, $offset);
		return array_map(array($this, '_row'), $this->db->get()->result_array());
	}

	public function history_stats(array $f)
	{
		$this->_history_query($f, FALSE);
		$row = $this->db->select("COUNT(*) AS total, COUNT(DISTINCT v.store_id) AS toko, COUNT(DISTINCT v.tl_id) AS tl,
				SUM(v.status = '".self::AUTO_CLOSED."') AS auto,
				AVG(CASE WHEN v.status = '".self::DONE."'
					THEN TIMESTAMPDIFF(MINUTE, v.waktu_check_in, v.waktu_check_out) END) AS avg_menit",
				FALSE)->get()->row_array();
		return array('total' => (int) $row['total'], 'toko' => (int) $row['toko'], 'tl' => (int) $row['tl'], 'auto' => (int) $row['auto'], 'avg' => (int) round((float) $row['avg_menit']));
	}

	public function summary_per_tl(array $f)
	{
		$this->_history_query($f, FALSE);
		$rows = $this->db->select("v.tl_id, u.nama_lengkap AS tl, MAX(c.nama_kota) AS kota, COUNT(*) AS kunjungan, COUNT(DISTINCT v.store_id) AS toko,
				SUM(v.status = '".self::AUTO_CLOSED."') AS auto, MAX(v.waktu_check_in) AS terakhir,
				AVG(CASE WHEN v.status = '".self::DONE."'
					THEN TIMESTAMPDIFF(MINUTE, v.waktu_check_in, v.waktu_check_out) END) AS avg_menit",
				FALSE)
			->group_by('v.tl_id, u.nama_lengkap')->order_by('kunjungan DESC, u.nama_lengkap')->get()->result_array();
		return array_map(function ($r) {
			return array('tl_id' => (int) $r['tl_id'], 'tl' => $r['tl'], 'kota' => $r['kota'], 'kunjungan' => (int) $r['kunjungan'], 'toko' => (int) $r['toko'],
				'auto' => (int) $r['auto'], 'terakhir' => $r['terakhir'], 'avg' => (int) round((float) $r['avg_menit']));
		}, $rows);
	}

	public function today_overview()
	{
		$today = $this->db->escape(date('Y-m-d'));
		$last = "FROM tl_visits t JOIN stores s ON s.id = t.store_id WHERE t.tl_id = u.id AND t.tanggal = $today ORDER BY t.id DESC LIMIT 1";
		$this->db->select("u.id, u.nama_lengkap AS tl, (SELECT GROUP_CONCAT(cc.nama_kota ORDER BY cc.nama_kota SEPARATOR ', ') FROM user_cities uc JOIN cities cc ON cc.id = uc.kota_id WHERE uc.user_id = u.id) AS kota,
				(SELECT COUNT(*) FROM tl_visits t WHERE t.tl_id = u.id AND t.tanggal = $today) AS kunjungan,
				(SELECT s.nama_toko FROM tl_visits t JOIN stores s ON s.id = t.store_id WHERE t.tl_id = u.id
					AND t.status = '".self::RUNNING."' ORDER BY t.id DESC LIMIT 1) AS di_toko,
				(SELECT s.nama_toko $last) AS terakhir_di, (SELECT DATE_FORMAT(t.waktu_check_out, '%H:%i') $last) AS jam_keluar", FALSE)
			->from('users u')->join('roles r', 'r.id = u.role_id')->join('cities c', 'c.id = u.kota_id', 'left')
			->where('r.kode', Role::TL)->where('u.status_aktif', 1);
		$rows = $this->where_tl('u.id')->order_by('c.nama_kota, u.nama_lengkap')->get()->result_array();   // TL dengan minimal satu kota di wilayah
		return array_map(function ($r) { return array_merge($r, array('id' => (int) $r['id'], 'kunjungan' => (int) $r['kunjungan'])); }, $rows);
	}

	/** @return array */
	public function team_leaders()
	{
		$this->db->select('u.id, u.nama_lengkap, u.status_aktif')->from('users u')->join('roles r', 'r.id = u.role_id')
			->where('r.kode', Role::TL);
		$rows = $this->where_tl('u.id')->order_by('u.status_aktif DESC, u.nama_lengkap')->get()->result_array();
		return array_map(function ($r) { return array('id' => (int) $r['id'], 'nama_lengkap' => $r['nama_lengkap'], 'aktif' => (bool) $r['status_aktif']); }, $rows);
	}

	protected function _list_query()
	{
		return $this->db->select('v.*, u.nama_lengkap AS tl, s.nama_toko AS toko, s.alamat, c.nama_kota AS kota, r.nama_retailer AS retailer')
			->from('tl_visits v')->join('users u', 'u.id = v.tl_id')->join('stores s', 's.id = v.store_id')
			->join('cities c', 'c.id = s.kota_id')->join('retailers r', 'r.id = s.retailer_id');
	}

	protected function _history_query(array $f, $select = TRUE)
	{
		$select ? $this->_list_query() : $this->db->from('tl_visits v')->join('users u', 'u.id = v.tl_id')->join('stores s', 's.id = v.store_id')->join('cities c', 'c.id = s.kota_id');
		$this->db->where('v.tanggal >=', $f['dari'])->where('v.tanggal <=', $f['sampai']);
		if ( ! empty($f['tl'])) $this->db->where('v.tl_id', (int) $f['tl']);
		if ( ! empty($f['toko'])) $this->db->where('v.store_id', (int) $f['toko']);
		if ( ! empty($f['status'])) $this->db->where('v.status', $f['status']);
		$this->where_kota('s.kota_id');
	}

	protected function _row(array $r)
	{
		$time = function ($value) { return $value ? substr($value, 11, 5) : NULL; };
		return array_merge($r, array(
			'id' => (int) $r['id'], 'tl_id' => (int) $r['tl_id'], 'store_id' => (int) $r['store_id'],
			'durasi' => $r['status'] === self::DONE ? durasi($r['waktu_check_in'], $r['waktu_check_out']) : NULL,
			'check_in' => $time($r['waktu_check_in']), 'check_out' => $time($r['waktu_check_out']),
		));
	}
}
