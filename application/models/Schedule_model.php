<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Jadwal kunjungan BA ke toko: satu jadwal per BA per tanggal (Manual atau Rotasi Otomatis).
 * Jadwal yang sudah lewat atau sudah dikunjungi (check-in) tidak bisa diubah / dibatalkan.
 *
 * @property Holiday_model $holiday_model
 * @property User_model    $user_model
 * @property Master_model  $master_model
 */
class Schedule_model extends MY_Model {

	/** Rentang rotasi otomatis maksimal (±3 bulan) */
	const MAX_ROTATION_DAYS = 92;

	public function __construct()
	{
		parent::__construct();
		$this->load->model(array('holiday_model', 'user_model', 'master_model'));
	}

	public function find($id)
	{
		$this->where_store('store_id');
		return $this->db->get_where('schedules', array('id' => (int) $id))->row_array();
	}

	/** Jadwal aktif (tidak dibatalkan) dalam rentang tanggal, dibatasi wilayah pengguna; opsional satu BA */
	public function in_range($from, $to, $ba_id = NULL)
	{
		$this->db->select('sc.*, s.kode, s.nama_toko, v.id AS visit_id, v.status AS visit_status, uc.nama_lengkap AS dibuat_nama, ue.nama_lengkap AS diubah_nama')
			->from('schedules sc')->join('stores s', 's.id = sc.store_id')->join('visits v', 'v.schedule_id = sc.id', 'left')
			->join('users uc', 'uc.id = sc.dibuat_oleh', 'left')->join('users ue', 'ue.id = sc.diubah_oleh', 'left')
			->where('sc.tanggal >=', $from)->where('sc.tanggal <=', $to)->where('sc.status !=', 'Dibatalkan');
		if ($ba_id) $this->db->where('sc.ba_id', (int) $ba_id);
		$this->where_kota('s.kota_id');
		return $this->db->order_by('sc.tanggal')->get()->result_array();
	}

	/* ------------------------------------------------------------------
	 * Grid mingguan
	 * ------------------------------------------------------------------ */

	/**
	 * @param int      $offset minggu relatif terhadap minggu ini (0 = minggu ini)
	 * @param int|NULL $kota   batasi ke satu kota
	 * @return array(days, grid => list baris BA (ba, kota, cells[tanggal], libur[tanggal]), holidays => libur kepala kolom)
	 */
	public function week_grid($offset, $kota = NULL)
	{
		$days = $this->_week_days($offset);
		$grid = $this->_fill_cells($this->_empty_grid($days, $kota), $this->in_range($days[0], $days[6]));
		return array('days' => $days, 'grid' => array_values($grid), 'holidays' => $this->holiday_model->for_range($days[0], $days[6], $kota));
	}

	/** Senin–Minggu pada minggu ke-$offset */
	protected function _week_days($offset)
	{
		$monday = date('Y-m-d', strtotime('monday this week') + (int) $offset * 7 * 86400);
		return date_range($monday, date('Y-m-d', strtotime($monday.' +6 days')));
	}

	/** Baris per BA aktif: sel kosong per hari + keterangan libur kotanya */
	protected function _empty_grid(array $days, $kota)
	{
		$holidays = array();
		$grid     = array();
		foreach ($this->user_model->bas(TRUE, $kota) as $ba)
		{
			$city = (int) $ba['kota_id'];
			if ( ! isset($holidays[$city])) $holidays[$city] = array_column($this->holiday_model->for_range($days[0], $days[6], $city ?: NULL), 'keterangan', 'tanggal');
			$grid[$ba['id']] = array('ba' => $ba, 'kota' => $ba['kota'] ?: '-', 'cells' => array_fill_keys($days, NULL), 'libur' => $holidays[$city]);
		}
		return $grid;
	}

	protected function _fill_cells(array $grid, array $schedules)
	{
		foreach ($schedules as $schedule)
		{
			if (isset($grid[$schedule['ba_id']])) $grid[$schedule['ba_id']]['cells'][$schedule['tanggal']] = $this->_cell($schedule);
		}
		return $grid;
	}

	protected function _cell(array $s)
	{
		$edited = $s['diubah_nama'] ? ' · diubah '.$s['diubah_nama'].', '.tanggal_indo($s['diubah_pada'], 'short').' '.substr($s['diubah_pada'], 11, 5) : '';
		return array('id' => (int) $s['id'], 'kode' => $s['kode'], 'toko' => $s['nama_toko'], 'store_id' => (int) $s['store_id'], 'jenis' => $s['jenis_jadwal'],
			'status' => $s['status'], 'started' => (bool) $s['visit_id'], 'info' => 'Dibuat '.($s['dibuat_nama'] ?: '-').' ('.$s['jenis_jadwal'].')'.$edited);
	}

	/* ------------------------------------------------------------------
	 * Jadwal manual
	 * ------------------------------------------------------------------ */

	/**
	 * Buat jadwal manual; bila BA sudah punya jadwal di tanggal itu (termasuk yang dibatalkan), jadwal itu ditimpa.
	 *
	 * @param array $slot ba_id, store_id, tanggal
	 * @return int id jadwal
	 */
	public function save_manual(array $slot, $user_id)
	{
		$this->_validate_slot($slot);
		$existing = $this->db->get_where('schedules', array('ba_id' => (int) $slot['ba_id'], 'tanggal' => $slot['tanggal']))->row_array();
		if ( ! $existing) return $this->_insert_manual($slot, $user_id);
		if ($this->_has_visit($existing['id'])) throw new Domain_exception('BA sudah check-in untuk jadwal tanggal ini, jadwal tidak bisa diubah.');
		$audit = $existing['status'] === 'Dibatalkan'
			? array('dibuat_oleh' => (int) $user_id, 'diubah_oleh' => NULL, 'diubah_pada' => NULL)
			: array('diubah_oleh' => (int) $user_id, 'diubah_pada' => date('Y-m-d H:i:s'));
		$this->db->where('id', $existing['id'])->update('schedules', $audit + array('store_id' => (int) $slot['store_id'], 'jenis_jadwal' => 'Manual', 'status' => 'Terjadwal'));
		return (int) $existing['id'];
	}

	protected function _insert_manual(array $slot, $user_id)
	{
		$this->db->insert('schedules', array('ba_id' => (int) $slot['ba_id'], 'store_id' => (int) $slot['store_id'], 'tanggal' => $slot['tanggal'],
			'jenis_jadwal' => 'Manual', 'dibuat_oleh' => (int) $user_id, 'status' => 'Terjadwal'));
		return (int) $this->db->insert_id();
	}

	/**
	 * Pindahkan jadwal (BA, toko, dan/atau tanggal). Jadwal batal milik BA di tanggal tujuan ditimpa.
	 *
	 * @param array $slot ba_id, store_id, tanggal tujuan
	 * @return int id jadwal
	 */
	public function update($id, array $slot, $user_id)
	{
		$schedule = $this->find($id);
		if ( ! $schedule || $schedule['status'] === 'Dibatalkan') throw new Domain_exception('Jadwal tidak ditemukan atau sudah dibatalkan.');
		$this->_ensure_changeable($schedule, 'diubah');
		$this->_validate_slot($slot);
		if ($this->_same_slot($schedule, $slot)) throw new Domain_exception('Tidak ada perubahan pada jadwal ini.');
		return $this->_transaction(function () use ($id, $slot, $user_id) {
			$this->_free_target_date((int) $id, $slot);
			$this->db->where('id', (int) $id)->update('schedules', $this->_moved_row($slot, $user_id));
			return (int) $id;
		}, 'Gagal menyimpan perubahan jadwal.');
	}

	/** Kolom jadwal yang dipindah (tanpa query — aman dipanggil setelah where()) */
	protected function _moved_row(array $slot, $user_id)
	{
		return array('ba_id' => (int) $slot['ba_id'], 'store_id' => (int) $slot['store_id'], 'tanggal' => $slot['tanggal'],
			'jenis_jadwal' => 'Manual', 'status' => 'Terjadwal', 'diubah_oleh' => (int) $user_id, 'diubah_pada' => date('Y-m-d H:i:s'));
	}

	public function cancel($id, $user_id)
	{
		$schedule = $this->find($id);
		if ( ! $schedule) throw new Domain_exception('Jadwal tidak ditemukan.');
		$this->_ensure_changeable($schedule, 'dibatalkan');
		$this->db->where('id', (int) $id)->update('schedules', array('status' => 'Dibatalkan', 'diubah_oleh' => (int) $user_id, 'diubah_pada' => date('Y-m-d H:i:s')));
	}

	/** Jadwal lewat atau sudah dikunjungi tidak bisa $verb (diubah / dibatalkan) */
	protected function _ensure_changeable(array $schedule, $verb)
	{
		if ($schedule['tanggal'] < date('Y-m-d')) throw new Domain_exception('Jadwal yang sudah lewat tidak bisa '.$verb.'.');
		if ($this->_has_visit($schedule['id'])) throw new Domain_exception('BA sudah check-in untuk jadwal ini, jadwal tidak bisa '.$verb.'.');
	}

	protected function _same_slot(array $schedule, array $slot)
	{
		return (int) $slot['ba_id'] === (int) $schedule['ba_id'] && (int) $slot['store_id'] === (int) $schedule['store_id'] && $slot['tanggal'] === $schedule['tanggal'];
	}

	/** Jadwal lain BA itu di tanggal tujuan: yang batal dihapus (ditimpa); yang aktif / sudah dikunjungi menolak pemindahan */
	protected function _free_target_date($id, array $slot)
	{
		$clash = $this->db->where(array('ba_id' => (int) $slot['ba_id'], 'tanggal' => $slot['tanggal']))->where('id !=', $id)->get('schedules')->row_array();
		if ( ! $clash) return;
		if ($clash['status'] !== 'Dibatalkan') $this->_reject_clash($clash, $slot['tanggal']);
		if ($this->_has_visit($clash['id'])) throw new Domain_exception('Tanggal tujuan punya riwayat kunjungan, jadwal tidak bisa dipindahkan ke sana.');
		$this->db->where('id', $clash['id'])->delete('schedules');
	}

	protected function _reject_clash(array $clash, $date)
	{
		$store = $this->master_model->store($clash['store_id']);
		throw new Domain_exception('BA tersebut sudah punya jadwal di '.tanggal_indo($date).' ('.($store ? $store['nama_toko'] : 'toko lain').'). Ubah atau batalkan jadwal itu dulu.');
	}

	/** BA aktif & toko aktif di kota yang sama, tanggal belum lewat dan bukan hari libur */
	protected function _validate_slot(array $slot)
	{
		$ba    = $this->user_model->find($slot['ba_id']);
		$store = $this->master_model->store($slot['store_id']);
		if ( ! $ba || $ba['role'] !== 'ba' || ! $ba['status_aktif']) throw new Domain_exception('Beauty Advisor tidak ditemukan atau nonaktif.');
		if ( ! $store || ! $store['status_aktif']) throw new Domain_exception('Toko tidak ditemukan atau nonaktif.');
		if ($store['kota_id'] !== $ba['kota_id']) throw new Domain_exception('Toko harus berada di kota yang sama dengan BA ('.$ba['kota'].').');
		if ($slot['tanggal'] < date('Y-m-d')) throw new Domain_exception('Tidak bisa membuat jadwal untuk tanggal yang sudah lewat.');
		if ($this->holiday_model->is_holiday($slot['tanggal'], $store['kota_id'])) $this->_reject_holiday($slot['tanggal'], $store);
	}

	protected function _reject_holiday($date, array $store)
	{
		$scope = $this->holiday_model->for_range($date, $date, NULL) ? 'nasional' : 'wilayah '.$store['nama_kota'];
		throw new Domain_exception('Tanggal ini hari libur '.$scope.'. Hapus dari daftar hari libur bila tetap ingin dijadwalkan.');
	}

	protected function _has_visit($schedule_id)
	{
		return $this->db->where('schedule_id', (int) $schedule_id)->count_all_results('visits') > 0;
	}

	/* ------------------------------------------------------------------
	 * Rotasi otomatis
	 * ------------------------------------------------------------------ */

	/**
	 * Isi jadwal beberapa BA secara bergiliran ke semua toko aktif di kotanya.
	 *
	 * @param array $plan dari, sampai, ba_ids, setiap (ganti toko tiap N hari kerja), lewati_libur, timpa (jadwal aktif yang belum dikunjungi)
	 * @return array array(created, updated, skipped)
	 */
	public function rotate(array $plan, $user_id)
	{
		$this->_validate_plan($plan);
		$slots = $this->_rotation_slots($plan);
		return $this->_transaction(function () use ($slots, $plan, $user_id) {
			$result = array('created' => 0, 'updated' => 0, 'skipped' => 0);
			foreach ($slots as $slot) $result[$this->_apply_rotation_slot($slot, $plan, $user_id)]++;
			return $result;
		}, 'Gagal membuat rotasi.');
	}

	protected function _validate_plan(array $plan)
	{
		if ($plan['dari'] < date('Y-m-d')) throw new Domain_exception('Rotasi hanya bisa dibuat mulai hari ini.', array('dari' => 'Tidak boleh tanggal yang sudah lewat.'));
		if ($plan['sampai'] < $plan['dari'] || (strtotime($plan['sampai']) - strtotime($plan['dari'])) / 86400 > self::MAX_ROTATION_DAYS)
		{
			throw new Domain_exception('Rentang tanggal tidak valid (maksimal 3 bulan).', array('sampai' => 'Harus setelah tanggal awal, maksimal 3 bulan.'));
		}
		if ( ! $plan['ba_ids']) throw new Domain_exception('Pilih minimal satu Beauty Advisor.');
	}

	/** Semua slot (ba_id, tanggal, store_id) hasil rotasi untuk BA aktif yang berkota */
	protected function _rotation_slots(array $plan)
	{
		$bas   = $this->user_model->bas(TRUE);
		$slots = array();
		foreach ($plan['ba_ids'] as $ba_id)
		{
			$ba_id = (int) $ba_id;
			if ( ! isset($bas[$ba_id]) || ! $bas[$ba_id]['kota_id']) continue;
			// Urutan BA menjadi titik awal giliran agar BA sekota tidak menumpuk di toko yang sama
			$slots = array_merge($slots, $this->_ba_rotation($bas[$ba_id], array_search($ba_id, array_keys($bas), TRUE), $plan));
		}
		return $slots;
	}

	/** Toko kota BA bergiliran tiap $plan['setiap'] hari kerja, mulai dari toko ke-$position */
	protected function _ba_rotation(array $ba, $position, array $plan)
	{
		$stores = array_values($this->master_model->stores(TRUE, $ba['kota_id']));
		if ( ! $stores) return array();
		$holidays = $plan['lewati_libur'] ? $this->holiday_model->for_range($plan['dari'], $plan['sampai'], $ba['kota_id']) : array();
		$slots    = array();
		foreach (array_values(array_diff(date_range($plan['dari'], $plan['sampai']), array_keys($holidays))) as $workday => $date)
		{
			$store   = $stores[(int) ($position + floor($workday / $plan['setiap'])) % count($stores)];
			$slots[] = array('ba_id' => (int) $ba['id'], 'tanggal' => $date, 'store_id' => $store['id']);
		}
		return $slots;
	}

	/** @return string created | updated | skipped */
	protected function _apply_rotation_slot(array $slot, array $plan, $user_id)
	{
		$existing = $this->db->get_where('schedules', array('ba_id' => $slot['ba_id'], 'tanggal' => $slot['tanggal']))->row_array();
		$active   = $existing && $existing['status'] !== 'Dibatalkan';
		if ($active && ( ! $plan['timpa'] || $this->_has_visit($existing['id']))) return 'skipped';
		$row = array('store_id' => $slot['store_id'], 'jenis_jadwal' => 'Rotasi Otomatis', 'status' => 'Terjadwal');
		if ( ! $existing)
		{
			$this->db->insert('schedules', $row + array('ba_id' => $slot['ba_id'], 'tanggal' => $slot['tanggal'], 'dibuat_oleh' => (int) $user_id));
			return 'created';
		}
		$this->db->where('id', $existing['id'])->update('schedules', $row + array('diubah_oleh' => (int) $user_id, 'diubah_pada' => date('Y-m-d H:i:s')));
		return 'updated';
	}
}
