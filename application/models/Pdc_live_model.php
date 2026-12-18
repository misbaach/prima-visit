<?php

defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH.'models/Pdc_live_setting_model.php';

/**
 * Laporan sesi live BA PDC (migrasi 084, docs/keputusan/2026-12-18-live-selling-pdc.md §4.3): satu laporan per sesi — akun,
 * jam mulai, durasi, foto layar "Live Berakhir", omzet sementara. Durasi semua sesi BA pada satu tanggal (tanggal mulai)
 * dijumlahkan lalu dibandingkan dengan target harian BA → "kurang" hanya peringatan. Hari tanpa laporan tidak dinilai.
 */
class Pdc_live_model extends MY_Model {

	const DUP_SECONDS = 300;   // laporan lain di akun yang sama dengan jam mulai selisih ≤ 5 menit → "mungkin ganda"
	const MAX_SECONDS = 86400;

	/** @return array|NULL laporan + platform & nama toko akun */
	public function find($id)
	{
		return $this->db->select('s.*, a.platform, a.nama_toko')->from('pdc_live_sessions s')
			->join('pdc_live_accounts a', 'a.id = s.akun_id')->where('s.id', (int) $id)->get()->row_array() ?: NULL;
	}

	/** @return array|NULL laporan lain di akun yang sama dengan jam mulai berdekatan */
	public function duplicate($akun_id, $mulai, $except_id = 0)
	{
		return $this->db->where(array('akun_id' => (int) $akun_id, 'id !=' => (int) $except_id))
			->where('ABS(TIMESTAMPDIFF(SECOND, mulai, '.$this->db->escape($mulai).')) <=', self::DUP_SECONDS, FALSE)
			->limit(1)->get('pdc_live_sessions')->row_array() ?: NULL;
	}

	/** Tambah ($id 0) atau ubah laporan; foto NULL saat mengubah = foto lama tetap */
	public function save($id, array $d)
	{
		if ($id) {
			$d = array_filter($d, function ($v, $k) { return $k !== 'foto' || $v; }, ARRAY_FILTER_USE_BOTH);
			return $this->db->where('id', (int) $id)->update('pdc_live_sessions', $d + array('diubah_pada' => date('Y-m-d H:i:s')));
		}
		$this->db->insert('pdc_live_sessions', $d + array('dibuat_pada' => date('Y-m-d H:i:s')));
		return (int) $this->db->insert_id();
	}

	public function delete($id)
	{
		$this->db->where('id', (int) $id)->delete('pdc_live_sessions');
	}

	/** @return array[] laporan $user_id di bulan $month (Y-m) + akun, terbaru dulu */
	public function sessions($user_id, $month)
	{
		list($from, $to) = self::month_range($month);
		return $this->db->select('s.*, a.platform, a.nama_toko')->from('pdc_live_sessions s')
			->join('pdc_live_accounts a', 'a.id = s.akun_id')
			->where(array('s.user_id' => (int) $user_id, 's.mulai >=' => $from, 's.mulai <' => $to))
			->order_by('s.mulai', 'DESC')->get()->result_array();
	}

	/** @return array[] per tanggal (terbaru dulu): tgl, sesi, detik, omzet, target (menit|NULL), kurang (bool) */
	public function days($user_id, $month)
	{
		$rows = $this->_daily($month, (int) $user_id);
		return $this->_judge($rows, $this->_setting()->targets(array($user_id), date('Y-m-t', strtotime($month.'-01'))));
	}

	/**
	 * Ringkasan bulan per BA — BA PDC aktif + siapa pun yang melapor di bulan itu.
	 * @return array[] id, nama_lengkap, hari, sesi, detik, omzet, kurang (jumlah hari), menit (target hari ini)
	 */
	public function team($month)
	{
		$daily = $this->_daily($month);
		$out   = array();
		foreach ($this->_setting()->bas() as $ba) $out[$ba['id']] = self::_blank($ba);
		foreach ($this->_names(array_diff(array_column($daily, 'user_id'), array_keys($out))) as $u) $out[$u['id']] = self::_blank($u);
		$rows = $this->_judge($daily, $this->_setting()->targets(array_keys($out), date('Y-m-t', strtotime($month.'-01'))));
		foreach ($rows as $r) self::_add($out[$r['user_id']], $r);
		return array_values($out);
	}

	/** @return string|NULL path foto laporan */
	public function photo_of($id)
	{
		return $this->db->select('foto')->get_where('pdc_live_sessions', array('id' => (int) $id))->row('foto');
	}

	/** @return string[] [awal, akhir) bulan Y-m sebagai DATETIME */
	public static function month_range($month)
	{
		$from = $month.'-01 00:00:00';
		return array($from, date('Y-m-d H:i:s', strtotime($from.' +1 month')));
	}

	protected function _daily($month, $user_id = 0)
	{
		list($from, $to) = self::month_range($month);
		if ($user_id) $this->db->where('user_id', $user_id);
		return $this->db->select('user_id, DATE(mulai) tgl, COUNT(*) sesi, SUM(durasi_detik) detik, SUM(omzet_sementara) omzet', FALSE)
			->where(array('mulai >=' => $from, 'mulai <' => $to))->group_by('user_id, DATE(mulai)')
			->order_by('tgl', 'DESC')->get('pdc_live_sessions')->result_array();
	}

	/** Tambahkan target & status "kurang" ke tiap baris harian */
	protected function _judge(array $rows, array $targets)
	{
		return array_map(function ($r) use ($targets) {
			$t = Pdc_live_setting_model::target_on(isset($targets[$r['user_id']]) ? $targets[$r['user_id']] : array(), $r['tgl']);
			return $r + array('target' => $t, 'kurang' => $t > 0 && (int) $r['detik'] < $t * 60);
		}, $rows);
	}

	protected function _names(array $ids)
	{
		if ( ! $ids) return array();
		return $this->db->select('id, nama_lengkap, NULL menit', FALSE)->where_in('id', array_map('intval', $ids))
			->get('users')->result_array();
	}

	protected static function _blank(array $u)
	{
		return array('id' => (int) $u['id'], 'nama_lengkap' => $u['nama_lengkap'], 'menit' => $u['menit'],
			'hari' => 0, 'sesi' => 0, 'detik' => 0, 'omzet' => 0, 'kurang' => 0);
	}

	protected static function _add(array &$sum, array $day)
	{
		$sum['hari']++;
		$sum['sesi']   += (int) $day['sesi'];
		$sum['detik']  += (int) $day['detik'];
		$sum['omzet']  += (int) $day['omzet'];
		$sum['kurang'] += $day['kurang'] ? 1 : 0;
	}

	/** @return Pdc_live_setting_model */
	protected function _setting()
	{
		$this->load->model('pdc_live_setting_model');
		return $this->pdc_live_setting_model;
	}
}
