<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Pengaturan live selling PDC (migrasi 084, docs/keputusan/2026-12-18-live-selling-pdc.md §4.1–4.2): akun live per platform,
 * BA penanggung jawab akun & target durasi harian per BA — keduanya berlaku sejak tanggal tertentu, sehingga perubahan tidak
 * mengubah penilaian hari-hari sebelumnya.
 */
class Pdc_live_setting_model extends MY_Model {

	const PLATFORMS = array('shopee' => 'Shopee', 'tiktok' => 'TikTok');
	const OWNERS    = array('primaderma' => 'Primaderma Official', 'mitra' => 'Mitra');
	const ACCOUNT_FIELDS = array('platform', 'nama_toko', 'pemilik', 'nama_mitra', 'shopee_user_id', 'aktif');

	/** @return array[] akun live + BA penanggung jawab hari ini (ba_id, ba_nama, ba_sejak); aktif dulu, lalu platform & nama */
	public function accounts()
	{
		return $this->db->select('a.*, h.user_id ba_id, u.nama_lengkap ba_nama, h.berlaku_sejak ba_sejak')->from('pdc_live_accounts a')
			->join('pdc_live_hosts h', 'h.id = ('.$this->_host_sql('a.id', 'CURDATE()').')', 'left', FALSE)
			->join('users u', 'u.id = h.user_id', 'left')->order_by('a.aktif DESC, a.platform, a.nama_toko')->get()->result_array();
	}

	public function find_account($id)
	{
		return $this->db->get_where('pdc_live_accounts', array('id' => (int) $id))->row_array() ?: NULL;
	}

	/** Tambah ($id 0) atau ubah akun; nama toko unik per platform */
	public function save_account($id, array $d, $by)
	{
		$d = array_intersect_key($d, array_flip(self::ACCOUNT_FIELDS));
		$dup = $this->db->where(array('platform' => $d['platform'], 'nama_toko' => $d['nama_toko'], 'id !=' => (int) $id))
			->count_all_results('pdc_live_accounts');
		if ($dup) throw new Domain_exception('Akun ini sudah ada.', array('nama_toko' => 'Nama toko sudah dipakai di platform ini.'));
		if ($id) return $this->db->where('id', (int) $id)->update('pdc_live_accounts', $d);
		$this->db->insert('pdc_live_accounts', $d + array('dibuat_oleh' => $by, 'dibuat_pada' => date('Y-m-d H:i:s')));
		return (int) $this->db->insert_id();
	}

	/** BA penanggung jawab: $d user_id (NULL = tanpa BA), berlaku_sejak, dibuat_oleh; tanggal yang sama ditimpa */
	public function set_host($akun_id, array $d)
	{
		$this->db->replace('pdc_live_hosts', array('akun_id' => (int) $akun_id) + $d + array('dibuat_pada' => date('Y-m-d H:i:s')));
	}

	/** @return array[] riwayat penanggung jawab akun, terbaru dulu */
	public function hosts($akun_id)
	{
		return $this->db->select('h.berlaku_sejak, h.user_id, u.nama_lengkap')->from('pdc_live_hosts h')
			->join('users u', 'u.id = h.user_id', 'left')->where('h.akun_id', (int) $akun_id)
			->order_by('h.berlaku_sejak', 'DESC')->get()->result_array();
	}

	/** @return int|NULL id BA penanggung jawab akun pada $date */
	public function host_on($akun_id, $date)
	{
		$row = $this->db->query('SELECT user_id FROM pdc_live_hosts WHERE akun_id = ? AND berlaku_sejak <= ?'
			.' ORDER BY berlaku_sejak DESC LIMIT 1',
			array((int) $akun_id, $date))->row_array();
		return $row && $row['user_id'] ? (int) $row['user_id'] : NULL;
	}

	/** @return array[] akun aktif yang dipegang $user_id hari ini (pilihan form laporan) */
	public function accounts_of($user_id)
	{
		return array_values(array_filter($this->accounts(), function ($a) use ($user_id) {
			return $a['aktif'] && (int) $a['ba_id'] === (int) $user_id;
		}));
	}

	/** @return array[] akun yang dipegang $user_id pada minimal satu hari di bulan $month (Y-m) — ekspor bulanan BA */
	public function accounts_in_month($user_id, $month)
	{
		$ids = array();
		foreach ($this->_month_periods($month) as $p) if ($p['user_id'] === (int) $user_id) $ids[] = $p['akun_id'];
		if ( ! $ids) return array();
		return $this->db->where_in('id', array_unique($ids))->order_by('platform, nama_toko')->get('pdc_live_accounts')->result_array();
	}

	/** @return int[] BA yang memegang akun $akun_id pada minimal satu hari di bulan $month — kunci bulan saat unggah ekspor */
	public function holders_in_month($akun_id, $month)
	{
		$ids = array();
		foreach ($this->_month_periods($month) as $p) if ($p['akun_id'] === (int) $akun_id && $p['user_id']) $ids[] = $p['user_id'];
		return array_values(array_unique($ids));
	}

	/** @return array[] riwayat penanggung jawab semua akun yang berlaku sejak ≤ $until, urut akun lalu tanggal */
	public function host_rows($until)
	{
		return $this->db->select('akun_id, user_id, berlaku_sejak')->where('berlaku_sejak <=', $until)
			->order_by('akun_id, berlaku_sejak')->get('pdc_live_hosts')->result_array();
	}

	/** @return int|NULL BA penanggung jawab akun $akun_id pada $date menurut $rows (host_rows) */
	public static function holder_on(array $rows, $akun_id, $date)
	{
		$user = NULL;
		foreach ($rows as $r) if ((int) $r['akun_id'] === (int) $akun_id && $r['berlaku_sejak'] <= $date)
			$user = $r['user_id'] === NULL ? NULL : (int) $r['user_id'];
		return $user;
	}

	/**
	 * @param array[] $rows riwayat penanggung jawab (akun_id, user_id, berlaku_sejak) urut akun lalu tanggal
	 * @return array[] akun_id, user_id (int|NULL), sampai (sehari sebelum pergantian berikutnya; 9999-12-31 = masih berlaku)
	 */
	public static function host_periods(array $rows)
	{
		$out = array();
		foreach (array_values($rows) as $i => $r){
			$next = isset($rows[$i + 1]) && $rows[$i + 1]['akun_id'] === $r['akun_id'] ? $rows[$i + 1]['berlaku_sejak'] : NULL;
			$out[] = array('akun_id' => (int) $r['akun_id'], 'user_id' => $r['user_id'] === NULL ? NULL : (int) $r['user_id'],
				'sampai' => $next ? date('Y-m-d', strtotime($next.' -1 day')) : '9999-12-31');
		}
		return $out;
	}

	/** @return array[] akun BA PDC aktif + target hari ini (menit, sejak) — tabel target & pilihan penanggung jawab */
	public function bas()
	{
		return $this->db->select('u.id, u.nama_lengkap, t.menit_per_hari menit, t.berlaku_sejak sejak')->from('users u')
			->join('roles r', 'r.id = u.role_id')
			->join('pdc_live_targets t', 't.id = ('.$this->_target_sql('u.id', 'CURDATE()').')', 'left', FALSE)
			->where(array('r.kode' => Role::BA_PDC, 'u.status_aktif' => 1))->order_by('u.nama_lengkap')->get()->result_array();
	}

	public function is_ba($user_id)
	{
		return (bool) $this->db->from('users u')->join('roles r', 'r.id = u.role_id')
			->where(array('u.id' => (int) $user_id, 'r.kode' => Role::BA_PDC, 'u.status_aktif' => 1))->count_all_results();
	}

	/** Target: $d menit_per_hari (0 = tanpa target), berlaku_sejak, dibuat_oleh; tanggal yang sama ditimpa */
	public function set_target($user_id, array $d)
	{
		$this->db->replace('pdc_live_targets', array('user_id' => (int) $user_id) + $d + array('dibuat_pada' => date('Y-m-d H:i:s')));
	}

	/** @return array [user_id => [[berlaku_sejak, menit], ...] terlama dulu] untuk $user_ids sampai $until */
	public function targets(array $user_ids, $until)
	{
		if ( ! $user_ids) return array();
		$rows = $this->db->select('user_id, berlaku_sejak, menit_per_hari')->where_in('user_id', array_map('intval', $user_ids))
			->where('berlaku_sejak <=', $until)->order_by('berlaku_sejak')->get('pdc_live_targets')->result_array();
		$out = array();
		foreach ($rows as $r) $out[$r['user_id']][] = array($r['berlaku_sejak'], (int) $r['menit_per_hari']);
		return $out;
	}

	/** @return int|NULL target menit per hari $user_id yang berlaku hari ini */
	public function target_now($user_id)
	{
		$list = $this->targets(array($user_id), date('Y-m-d'));
		return self::target_on(isset($list[$user_id]) ? $list[$user_id] : array(), date('Y-m-d'));
	}

	/** Target (menit) yang berlaku pada $date dari daftar targets(); NULL bila belum pernah diatur */
	public static function target_on(array $list, $date)
	{
		$minutes = NULL;
		foreach ($list as $t) if ($t[0] <= $date) $minutes = $t[1];
		return $minutes;
	}

	/** @return array[] periode penanggung jawab (host_periods) yang menyentuh bulan $month (Y-m) */
	protected function _month_periods($month)
	{
		$from = $month.'-01';
		$periods = self::host_periods($this->host_rows(date('Y-m-t', strtotime($from))));
		return array_filter($periods, function ($p) use ($from) { return $p['sampai'] >= $from; });
	}

	protected function _host_sql($akun, $date)
	{
		return 'SELECT h2.id FROM pdc_live_hosts h2 WHERE h2.akun_id = '.$akun.' AND h2.berlaku_sejak <= '.$date
			.' ORDER BY h2.berlaku_sejak DESC LIMIT 1';
	}

	protected function _target_sql($user, $date)
	{
		return 'SELECT t2.id FROM pdc_live_targets t2 WHERE t2.user_id = '.$user.' AND t2.berlaku_sejak <= '.$date
			.' ORDER BY t2.berlaku_sejak DESC LIMIT 1';
	}
}
