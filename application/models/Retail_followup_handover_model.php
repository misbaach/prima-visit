<?php

defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH.'models/Retail_followup_auto_model.php';

/**
 * Pindahkan follow up WhatsApp BA nonaktif — tahap 2B (Admin, izin followup.handover, migrasi 098,
 * docs/keputusan/2026-12-23-follow-up-retail-pantau.md). Dibagi per toko: tiap toko BA lama mendapat BA pengganti sendiri.
 * - Follow up terbuka (direncanakan / terkirim / dibalas) di toko itu pindah ke BA pengganti (dipindah_dari, dipindah_pada).
 * - Baris retail_followup_handovers = riwayat sekaligus pengganti: pemicu otomatis untuk customer yang terakhir dilayani BA lama
 *   di toko itu dibuat untuk BA penggantinya (successor(), rantai pengganti diikuti bila pengganti juga nonaktif).
 */
class Retail_followup_handover_model extends MY_Model {

	const OPEN_SQL = "('direncanakan','terkirim','dibalas')";
	const MAX_HOPS = 5;

	/** @var int[]|NULL pengganti terakhir per BA & toko (selama permintaan) */
	protected $_map = NULL;
	/** @var true[]|NULL BA aktif (selama permintaan) */
	protected $_active = NULL;

	/** @return int BA nonaktif yang masih punya follow up terbuka (lencana menu) */
	public function waiting_count()
	{
		return (int) $this->db->query('SELECT COUNT(DISTINCT f.ba_id) n FROM retail_followups f JOIN users u ON u.id = f.ba_id
			WHERE u.status_aktif = 0 AND f.status IN '.self::OPEN_SQL)->row('n');
	}

	/** @return int[] ba_id => follow up terbuka (peringatan saat menonaktifkan BA di Pengguna & Role) */
	public function open_counts()
	{
		$sql  = 'SELECT ba_id, COUNT(*) n FROM retail_followups WHERE status IN '.self::OPEN_SQL.' GROUP BY ba_id';
		$rows = $this->db->query($sql)->result_array();
		return array_map('intval', array_column($rows, 'n', 'ba_id'));
	}

	/** @return array[] BA nonaktif yang pernah punya follow up / LogBook: id, nama_lengkap, terbuka, toko, dipindah (terakhir) */
	public function inactive_bas()
	{
		return $this->db->query("SELECT u.id, u.nama_lengkap,
			(SELECT COUNT(*) FROM retail_followups f WHERE f.ba_id = u.id AND f.status IN ".self::OPEN_SQL.") terbuka,
			(SELECT COUNT(DISTINCT v.store_id) FROM visits v WHERE v.ba_id = u.id) toko,
			(SELECT MAX(h.pada) FROM retail_followup_handovers h WHERE h.dari_ba_id = u.id) dipindah
			FROM users u JOIN roles r ON r.id = u.role_id AND r.kode = '".Role::BA."' WHERE u.status_aktif = 0
			HAVING terbuka > 0 OR toko > 0 ORDER BY terbuka DESC, u.nama_lengkap")->result_array();
	}

	/**
	 * Rencana per toko untuk satu BA nonaktif. @return array[] store_id (0 = tanpa toko), nama_toko, nama_kota, terbuka,
	 * customer (terakhir dilayani BA ini di toko itu), pengganti (id & nama BA pengganti saat ini | NULL), usul (BA aktif toko itu)
	 */
	public function plan($ba_id)
	{
		$open = array_column($this->db->query('SELECT COALESCE(store_id, 0) k, COUNT(*) n FROM retail_followups WHERE ba_id = ?
			AND status IN '.self::OPEN_SQL.' GROUP BY k', array((int) $ba_id))->result_array(), 'n', 'k');
		$cust = array_column($this->db->query('SELECT v.store_id k, COUNT(*) n FROM logbooks l JOIN visits v ON v.id = l.visit_id
			WHERE v.ba_id = ? AND l.customer_id IS NOT NULL AND l.id = '.Retail_followup_auto_model::LAST_SQL.' GROUP BY v.store_id',
			array((int) $ba_id))->result_array(), 'n', 'k');
		$keys = array_unique(array_merge(array_keys($open), array_keys($cust)));
		return array_map(function ($k) use ($ba_id, $open, $cust) {
			return $this->_store_row((int) $k, (int) $ba_id) + array('terbuka' => isset($open[$k]) ? (int) $open[$k] : 0,
				'customer' => isset($cust[$k]) ? (int) $cust[$k] : 0);
		}, $this->_sort_stores($keys));
	}

	/**
	 * Pindahkan per toko. @param array $targets store_id (0 = tanpa toko) => BA pengganti (aktif); toko tanpa pilihan dilewati
	 * @return int follow up yang dipindahkan
	 */
	public function move($from_id, array $targets, $by)
	{
		return $this->_transaction(function () use ($from_id, $targets, $by) {
			$this->db->where('id', (int) $from_id);
			$this->_get_for_update('users');
			$moved = 0;
			foreach ($targets as $store => $to) $moved += $this->_move_store((int) $from_id, (int) $store, (int) $to, $by);
			return $moved;
		}, 'Follow up gagal dipindahkan.');
	}

	/**
	 * Pemilik follow up otomatis: BA itu sendiri bila aktif; bila nonaktif, BA pengganti terakhirnya di toko itu (rantai diikuti).
	 * @return int|NULL NULL = tidak ada BA aktif (follow up tidak dibuat)
	 */
	public function successor($ba_id, $store_id)
	{
		$active = $this->_active_bas();
		$map    = $this->_successors();
		for ($hop = 0, $ba = (int) $ba_id; $hop <= self::MAX_HOPS; $hop++) {
			if (isset($active[$ba])) return $ba;
			$key = $ba.'|'.(int) $store_id;
			if ( ! isset($map[$key])) return NULL;
			$ba = $map[$key];
		}
		return NULL;
	}

	protected function _move_store($from, $store, $to, $by)
	{
		if ( ! isset($this->_active_bas()[$to])) throw new Domain_exception('Pilih BA aktif sebagai pengganti.',
			array('ke['.$store.']' => 'Pilih BA aktif.'));
		$now = date('Y-m-d H:i:s');
		$this->db->where(array('ba_id' => $from))->where('status IN '.self::OPEN_SQL, NULL, FALSE);
		$store ? $this->db->where('store_id', $store) : $this->db->where('store_id IS NULL', NULL, FALSE);
		$this->db->update('retail_followups', array('ba_id' => $to, 'dipindah_dari' => $from, 'dipindah_pada' => $now,
			'diubah_pada' => $now));
		$n = $this->db->affected_rows();
		$this->_map = NULL;
		$this->db->insert('retail_followup_handovers', array('dari_ba_id' => $from, 'ke_ba_id' => $to, 'store_id' => $store ?: NULL,
			'jumlah' => $n, 'oleh' => (int) $by, 'pada' => $now));
		return $n;
	}

	protected function _store_row($store, $ba_id)
	{
		$s = $store ? $this->db->select('s.nama_toko, k.nama_kota')->from('stores s')->join('cities k', 'k.id = s.kota_id', 'left')
			->where('s.id', $store)->get()->row_array() : NULL;
		$map  = $this->_successors();
		$now  = isset($map[$ba_id.'|'.$store]) ? $map[$ba_id.'|'.$store] : NULL;
		$usul = $store ? $this->db->select('sb.user_id')->from('store_ba sb')->join('users u', 'u.id = sb.user_id AND u.status_aktif = 1')
			->where('sb.store_id', $store)->order_by('u.nama_lengkap')->limit(1)->get()->row('user_id') : NULL;
		return array('store_id' => $store, 'nama_toko' => $s ? $s['nama_toko'] : NULL, 'nama_kota' => $s ? $s['nama_kota'] : NULL,
			'pengganti' => $now, 'usul' => $now ?: ($usul ? (int) $usul : NULL));
	}

	/** Toko bernama dulu (urut nama), "tanpa toko" terakhir */
	protected function _sort_stores(array $keys)
	{
		$ids   = array_filter(array_map('intval', $keys));
		$named = $ids ? $this->db->select('id')->where_in('id', $ids)->order_by('nama_toko')->get('stores')->result_array() : array();
		$named = array_column($named, 'id');
		return array_merge(array_map('intval', $named), in_array(0, array_map('intval', $keys), TRUE) ? array(0) : array());
	}

	/** @return int[] [dari_ba_id|store_id => ke_ba_id] pengganti terakhir per BA & toko (store 0 = tanpa toko) */
	protected function _successors()
	{
		if ($this->_map !== NULL) return $this->_map;
		$rows = $this->db->query('SELECT h.dari_ba_id, COALESCE(h.store_id, 0) store_id, h.ke_ba_id FROM retail_followup_handovers h
			ORDER BY h.id')->result_array();
		$this->_map = array();
		foreach ($rows as $r) $this->_map[$r['dari_ba_id'].'|'.$r['store_id']] = (int) $r['ke_ba_id'];
		return $this->_map;
	}

	/** @return true[] [user_id => TRUE] BA aktif */
	protected function _active_bas()
	{
		if ($this->_active !== NULL) return $this->_active;
		$ids = $this->db->select('u.id')->from('users u')->join('roles r', "r.id = u.role_id AND r.kode = '".Role::BA."'")
			->where('u.status_aktif', 1)->get()->result_array();
		return $this->_active = array_fill_keys(array_map('intval', array_column($ids, 'id')), TRUE);
	}
}
