<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Kunjungan BA ke toko sesuai jadwal: check-in → (LogBook) → check-out. Kunjungan yang lupa di-check-out
 * ditutup otomatis keesokan harinya (status "Ditutup Otomatis").
 *
 * @property Holiday_model $holiday_model
 */
class Visit_model extends MY_Model {

	/** Format jam absen eksternal (mesin absen toko), JJ:MM */
	const TIME_PATTERN = '/^([01]\d|2[0-3]):[0-5]\d$/';

	/**
	 * Tutup kunjungan yang masih berjalan dari hari sebelumnya, dan tandai jadwalnya selesai.
	 *
	 * @return int jumlah kunjungan yang ditutup
	 */
	public function auto_close_stale()
	{
		$today = date('Y-m-d');
		$this->db->set('status', 'Ditutup Otomatis')->set('waktu_check_out', "CONCAT(tanggal, ' 23:59:59')", FALSE)
			->where('status', 'Berjalan')->where('tanggal <', $today)->update('visits');
		$closed = $this->db->affected_rows();
		$this->db->set('status', 'Selesai')->where('status', 'Terjadwal')->where('tanggal <', $today)
			->where('id IN (SELECT schedule_id FROM visits)', NULL, FALSE)->update('schedules');
		return $closed;
	}

	/* ------------------------------------------------------------------
	 * Kunjungan hari ini (BA)
	 * ------------------------------------------------------------------ */

	/**
	 * Kartu kunjungan hari ini: ada = punya jadwal; tanpa jadwal berisi keterangan libur bila hari libur.
	 *
	 * @return array ada, schedule_id, store_id, id (kunjungan), ba_id, toko, retailer, kota, alamat, status, check_in, check_out, absen
	 */
	public function today_card($ba_id)
	{
		$row = $this->db->select('sc.id AS schedule_id, sc.store_id, s.nama_toko, s.alamat, c.nama_kota, r.nama_retailer,
				v.id AS visit_id, v.status, v.waktu_check_in, v.waktu_check_out, v.jam_absen_eksternal')
			->from('schedules sc')->join('stores s', 's.id = sc.store_id')->join('cities c', 'c.id = s.kota_id')
			->join('retailers r', 'r.id = s.retailer_id')->join('visits v', 'v.schedule_id = sc.id', 'left')
			->where('sc.ba_id', (int) $ba_id)->where('sc.tanggal', date('Y-m-d'))->where('sc.status !=', 'Dibatalkan')
			->get()->row_array();
		return $row ? $this->_card($row, $ba_id) : $this->_no_schedule_card($ba_id);
	}

	protected function _no_schedule_card($ba_id)
	{
		$this->load->model('holiday_model');
		$today   = date('Y-m-d');
		$kota_id = $this->db->select('kota_id')->get_where('users', array('id' => (int) $ba_id))->row('kota_id');
		$holiday = current($this->holiday_model->for_range($today, $today, $kota_id));
		return array('ada' => FALSE, 'libur' => $holiday ? $holiday['keterangan'] : NULL);
	}

	protected function _card(array $row, $ba_id)
	{
		return array(
			'ada'         => TRUE,
			'schedule_id' => (int) $row['schedule_id'],
			'store_id'    => (int) $row['store_id'],
			'id'          => $row['visit_id'] ? (int) $row['visit_id'] : NULL,
			'ba_id'       => (int) $ba_id,
		) + $this->_card_place($row) + $this->_card_times($row);
	}

	protected function _card_place(array $row)
	{
		return array('toko' => $row['nama_toko'], 'retailer' => $row['nama_retailer'], 'kota' => $row['nama_kota'], 'alamat' => $row['alamat']);
	}

	protected function _card_times(array $row)
	{
		return array(
			'status'    => $row['status'] ?: 'Belum Mulai',
			'check_in'  => $row['waktu_check_in'] ? substr($row['waktu_check_in'], 11, 5) : NULL,
			'check_out' => $row['waktu_check_out'] ? substr($row['waktu_check_out'], 11, 5) : NULL,
			'absen'     => $row['jam_absen_eksternal'] ? substr($row['jam_absen_eksternal'], 0, 5) : NULL,
		);
	}

	public function active_visit($ba_id)
	{
		return $this->db->get_where('visits', array('ba_id' => (int) $ba_id, 'tanggal' => date('Y-m-d'), 'status' => 'Berjalan'))->row_array();
	}

	/** @return array kartu kunjungan terbaru (lihat today_card) */
	public function check_in($ba_id, $absen = NULL)
	{
		$card = $this->today_card($ba_id);
		if ( ! $card['ada']) throw new Domain_exception('Tidak ada jadwal kunjungan hari ini.');
		if ($card['id']) throw new Domain_exception('Kunjungan hari ini sudah dimulai.');
		$schedule = $this->db->get_where('schedules', array('id' => $card['schedule_id']))->row_array();
		$this->db->insert('visits', array('schedule_id' => $schedule['id'], 'ba_id' => (int) $ba_id, 'store_id' => $schedule['store_id'], 'tanggal' => $schedule['tanggal'],
			'waktu_check_in' => date('Y-m-d H:i:s'), 'jam_absen_eksternal' => $absen ?: NULL, 'status' => 'Berjalan'));
		return $this->today_card($ba_id);
	}

	/** @return array kartu kunjungan terbaru (lihat today_card) */
	public function check_out($ba_id)
	{
		$card = $this->today_card($ba_id);
		if ( ! $card['ada'] || $card['status'] !== 'Berjalan') throw new Domain_exception('Tidak ada kunjungan yang sedang berjalan.');
		$this->_transaction(function () use ($card) {
			$this->db->where('id', $card['id'])->update('visits', array('status' => 'Selesai', 'waktu_check_out' => date('Y-m-d H:i:s')));
			$this->db->where('id', $card['schedule_id'])->update('schedules', array('status' => 'Selesai'));
		});
		return $this->today_card($ba_id);
	}

	/** Jam absen mesin toko (opsional, NULL = hapus) — hanya saat kunjungan berjalan */
	public function set_attendance_time($ba_id, $absen)
	{
		$card = $this->today_card($ba_id);
		if ( ! $card['id'] || $card['status'] !== 'Berjalan') throw new Domain_exception('Jam absen hanya bisa diisi saat kunjungan berjalan.');
		$this->db->where('id', $card['id'])->update('visits', array('jam_absen_eksternal' => $absen ?: NULL));
	}

	/* ------------------------------------------------------------------
	 * Pemantauan (TL / Admin)
	 * ------------------------------------------------------------------ */

	/** Semua jadwal hari ini di wilayah pengguna beserta status kunjungan & jumlah LogBook-nya */
	public function today_overview()
	{
		$rows = $this->db->select("u.nama_lengkap AS ba, s.nama_toko AS toko, c.nama_kota AS kota, v.waktu_check_in, v.waktu_check_out,
				COALESCE(v.status, 'Belum Mulai') AS status, (SELECT COUNT(*) FROM logbooks l WHERE l.visit_id = v.id) AS logbook", FALSE)
			->from('schedules sc')->join('users u', 'u.id = sc.ba_id')->join('stores s', 's.id = sc.store_id')->join('cities c', 'c.id = s.kota_id')
			->join('visits v', 'v.schedule_id = sc.id', 'left')->where('sc.tanggal', date('Y-m-d'))->where('sc.status !=', 'Dibatalkan');
		$rows = $this->where_kota('s.kota_id')->order_by('c.nama_kota, u.nama_lengkap')->get()->result_array();
		return array_map(function ($r) {
			return array_merge($r, array('in' => $r['waktu_check_in'] ? substr($r['waktu_check_in'], 11, 5) : NULL,
				'out' => $r['waktu_check_out'] ? substr($r['waktu_check_out'], 11, 5) : NULL, 'logbook' => (int) $r['logbook']));
		}, $rows);
	}

	public function count_auto_closed($date)
	{
		$this->where_store('store_id');
		return $this->db->where('tanggal', $date)->where('status', 'Ditutup Otomatis')->count_all_results('visits');
	}

	/**
	 * Riwayat kunjungan terbaru.
	 *
	 * @param array $f dari, sampai, ba, toko, status
	 */
	public function history(array $f, $limit = NULL, $offset = 0)
	{
		$this->_history_query($f);
		$this->db->select('v.*, u.nama_lengkap AS ba, s.nama_toko AS toko, c.nama_kota AS kota,
				(SELECT COUNT(*) FROM logbooks l WHERE l.visit_id = v.id) AS logbook_count', FALSE)
			->order_by('v.tanggal DESC, u.nama_lengkap');
		if ($limit) $this->db->limit($limit, $offset);
		return array_map(array($this, '_history_row'), $this->db->get()->result_array());
	}

	protected function _history_row(array $r)
	{
		$time = function ($value, $from) { return $value ? substr($value, $from, 5) : NULL; };
		return array_merge($r, array(
			'ba_id' => (int) $r['ba_id'], 'store_id' => (int) $r['store_id'],
			'durasi' => $r['status'] === 'Selesai' ? durasi($r['waktu_check_in'], $r['waktu_check_out']) : NULL,
			'waktu_check_in' => $time($r['waktu_check_in'], 11), 'waktu_check_out' => $time($r['waktu_check_out'], 11),
			'jam_absen_eksternal' => $time($r['jam_absen_eksternal'], 0),
		));
	}

	/** Ringkasan riwayat untuk filter yang sama: total, ditutup otomatis, rata-rata durasi (menit), jumlah LogBook */
	public function history_stats(array $f)
	{
		$this->_history_query($f);
		$row = $this->db->select("COUNT(*) AS total, SUM(v.status = 'Ditutup Otomatis') AS auto,
				AVG(CASE WHEN v.status = 'Selesai' THEN TIMESTAMPDIFF(MINUTE, v.waktu_check_in, v.waktu_check_out) END) AS avg_menit,
				SUM((SELECT COUNT(*) FROM logbooks l WHERE l.visit_id = v.id)) AS logbook", FALSE)->get()->row_array();
		return array('total' => (int) $row['total'], 'auto' => (int) $row['auto'], 'avg' => (int) round((float) $row['avg_menit']), 'logbook' => (int) $row['logbook']);
	}

	protected function _history_query(array $f)
	{
		$this->db->from('visits v')->join('users u', 'u.id = v.ba_id')->join('stores s', 's.id = v.store_id')->join('cities c', 'c.id = s.kota_id')
			->where('v.tanggal >=', $f['dari'])->where('v.tanggal <=', $f['sampai']);
		if ( ! empty($f['ba'])) $this->db->where('v.ba_id', (int) $f['ba']);
		if ( ! empty($f['toko'])) $this->db->where('v.store_id', (int) $f['toko']);
		if ( ! empty($f['status'])) $this->db->where('v.status', $f['status']);
		$this->where_kota('s.kota_id');
	}
}
