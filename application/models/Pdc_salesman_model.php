<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Kinerja per penjual Primaderma Center (migrasi 078, keputusan 16 Des 2026 — docs/keputusan/2026-12-16-kinerja-penjual-pdc.md).
 * Penjual = salesmen Jubelio di detail order. Penjual yang ditautkan ke akun Prima Field digabung per akun (satu orang bisa
 * punya beberapa penjual Jubelio) dan mendapat angka follow up akun itu (terkirim & membeli). Kunci baris (pk): 'u<id akun>'
 * bila ditautkan, 's<salesmen_id>' bila belum, '-' untuk transaksi tanpa penjual.
 */
class Pdc_salesman_model extends MY_Model {

	const PERSON = "COALESCE(CONCAT('u', s.user_id), CONCAT('s', o.salesmen_id), '-')";
	const EMPTY_ROW = array('transaksi' => 0, 'omzet' => 0.0, 'customer' => 0, 'baru' => 0, 'prev' => 0.0, 'terkirim' => 0, 'membeli' => 0);

	/**
	 * @param array $p periode Sales_period::resolve (dari, sampai, prev_dari, prev_sampai)
	 * @return array rows (pk, nama, jubelio[], tertaut, + EMPTY_ROW) urut omzet; tanpa_penjual (baris '-' atau NULL); belum_dibaca
	 */
	public function performance(array $p)
	{
		$data = array('now' => $this->_sales($p['dari'], $p['sampai']), 'prev' => $this->_sales($p['prev_dari'], $p['prev_sampai']),
			'baru' => $this->_new_customers($p['dari'], $p['sampai']), 'fu' => $this->_followups($p['dari'], $p['sampai']));
		$rows = $this->_merge($data);
		$none = isset($rows['-']) ? $rows['-'] : NULL;
		unset($rows['-']);
		uasort($rows, function ($a, $b) {
			return array($b['omzet'], $b['transaksi'], $b['terkirim'], $a['nama'])
				<=> array($a['omzet'], $a['transaksi'], $a['terkirim'], $b['nama']);
		});
		return array('rows' => array_values($rows), 'tanpa_penjual' => $none, 'belum_dibaca' => $this->_unread($p['dari'], $p['sampai']));
	}

	/** @return array<string, array> baris per pk dari angka-angka per pk + nama */
	protected function _merge(array $data)
	{
		$keys  = array_unique(array_merge(array_keys($data['now']), array_keys($data['prev']), array_keys($data['fu'])));
		$names = $this->_names($keys);
		$rows  = array();
		foreach ($keys as $k){
			$now = isset($data['now'][$k]) ? $data['now'][$k] : array();
			$rows[$k] = array('pk' => $k) + $names[$k] + array_intersect_key($now, self::EMPTY_ROW)
				+ array('prev' => isset($data['prev'][$k]) ? (float) $data['prev'][$k]['omzet'] : 0.0,
					'baru' => isset($data['baru'][$k]) ? (int) $data['baru'][$k] : 0)
				+ (isset($data['fu'][$k]) ? $data['fu'][$k] : array()) + self::EMPTY_ROW;
		}
		return $rows;
	}

	/** @return array<string, array> pk => transaksi, omzet, customer (unik) */
	protected function _sales($dari, $sampai)
	{
		$rows = $this->_orders_in($dari, $sampai)->select(self::PERSON.' pk, COUNT(*) transaksi, SUM(o.grand_total) omzet,
			COUNT(DISTINCT o.customer_id) customer', FALSE)->group_by('pk')->get()->result_array();
		return array_map(function ($r) {
			return array('transaksi' => (int) $r['transaksi'], 'omzet' => (float) $r['omzet'], 'customer' => (int) $r['customer']);
		}, array_column($rows, NULL, 'pk'));
	}

	/** @return array<string, int> pk => pelanggan yang belanja PDC pertamanya di periode ini dilayani penjual itu */
	protected function _new_customers($dari, $sampai)
	{
		$first = 'SELECT customer_id, MIN(tanggal) pertama FROM jubelio_orders WHERE customer_id IS NOT NULL GROUP BY customer_id';
		$rows  = $this->_orders_in($dari, $sampai)->join("($first) f", 'f.customer_id = o.customer_id AND f.pertama = o.tanggal', '', FALSE)
			->select(self::PERSON.' pk, COUNT(DISTINCT o.customer_id) baru', FALSE)->group_by('pk')->get()->result_array();
		return array_map('intval', array_column($rows, 'baru', 'pk'));
	}

	/** @return array<string, array> 'u<id>' => terkirim, membeli — follow up yang ditandai terkirim akun itu di periode ini */
	protected function _followups($dari, $sampai)
	{
		$rows = $this->db->select("CONCAT('u', f.terkirim_oleh) pk, COUNT(*) terkirim, SUM(f.status = 'membeli') membeli", FALSE)
			->from('pdc_followups f')->where('f.terkirim_oleh IS NOT NULL')->where('f.terkirim_pada >=', $dari.' 00:00:00')
			->where('f.terkirim_pada <=', $sampai.' 23:59:59')->group_by('f.terkirim_oleh')->get()->result_array();
		return array_map(function ($r) {
			return array('terkirim' => (int) $r['terkirim'], 'membeli' => (int) $r['membeli']);
		}, array_column($rows, NULL, 'pk'));
	}

	/** @return array<string, array> pk => nama, jubelio (nama penjual Jubelio yang ditautkan ke akun itu), tertaut */
	protected function _names(array $keys)
	{
		$jub = array();
		foreach ($this->db->select('salesmen_id, nama, user_id')->order_by('nama')->get('jubelio_salesmen')->result_array() as $s){
			$jub[$s['user_id'] ? 'u'.$s['user_id'] : 's'.$s['salesmen_id']][] = $s['nama'];
		}
		$users = $this->_user_names($keys);
		$names = array('-' => array('nama' => 'Tanpa penjual', 'jubelio' => array(), 'tertaut' => FALSE));
		foreach (array_diff($keys, array('-')) as $k){
			$own  = isset($jub[$k]) ? $jub[$k] : array();
			$id   = substr($k, 1);
			$user = $k[0] === 'u';
			$nama = $user ? (isset($users[$id]) ? $users[$id] : 'Akun #'.$id) : ($own ? $own[0] : 'Penjual '.$id);
			$names[$k] = array('nama' => $nama, 'jubelio' => $user ? $own : array(), 'tertaut' => $user);
		}
		return $names;
	}

	/** @return array<int, string> id akun => nama lengkap, untuk kunci 'u<id>' */
	protected function _user_names(array $keys)
	{
		$ids = array_map(function ($k) { return (int) substr($k, 1); }, array_filter($keys, function ($k) { return $k[0] === 'u'; }));
		if ( ! $ids) return array();
		$rows = $this->db->select('id, nama_lengkap')->where_in('id', $ids)->get('users')->result_array();
		return array_column($rows, 'nama_lengkap', 'id');
	}

	/** Transaksi di periode yang penjualnya belum disusul sinkron (tersimpan sebelum migrasi 078) */
	protected function _unread($dari, $sampai)
	{
		return $this->_orders_in($dari, $sampai)->where('o.penjual_dibaca', 0)->count_all_results();
	}

	// ---------------------------------------------------------------- tautan penjual ↔ akun (pdc.settings)

	/** @return array semua penjual Jubelio: salesmen_id, nama, user_id, akun, transaksi, terakhir, ditautkan oleh & pada */
	public function salesmen()
	{
		return $this->db->select('s.salesmen_id, s.nama, s.user_id, u.nama_lengkap akun, s.ditautkan_pada, l.nama_lengkap ditautkan_oleh,
			COUNT(o.salesorder_id) transaksi, MAX(o.tanggal) terakhir', FALSE)
			->from('jubelio_salesmen s')->join('users u', 'u.id = s.user_id', 'left')->join('users l', 'l.id = s.ditautkan_oleh', 'left')
			->join('jubelio_orders o', 'o.salesmen_id = s.salesmen_id', 'left')
			->group_by('s.salesmen_id')->order_by('terakhir DESC, s.nama')->get()->result_array();
	}

	/** @return array<string, string> pk => nama untuk semua penjual yang pernah melayani transaksi (pilihan filter Analitik), urut nama */
	public function people()
	{
		$rows  = $this->db->distinct()->select(self::PERSON.' pk', FALSE)->from('jubelio_orders o')
			->join('jubelio_salesmen s', 's.salesmen_id = o.salesmen_id', 'left')->get()->result_array();
		$names = array_map(function ($n) { return $n['nama']; }, $this->_names(array_column($rows, 'pk')));
		$none  = isset($names['-']) && in_array('-', array_column($rows, 'pk'), TRUE) ? array('-' => $names['-']) : array();
		unset($names['-']);
		natcasesort($names);
		return $names + $none;
	}

	public function find($salesmen_id)
	{
		return $this->db->get_where('jubelio_salesmen', array('salesmen_id' => (int) $salesmen_id))->row_array() ?: NULL;
	}

	/** @return array akun aktif peran PDC yang bisa ditautkan: id, nama_lengkap, peran */
	public function accounts()
	{
		return $this->db->select('u.id, u.nama_lengkap, r.nama_role peran')->from('users u')->join('roles r', 'r.id = u.role_id')
			->where('u.status_aktif', 1)->where_in('r.kode', Role::PDC)->order_by('u.nama_lengkap')->get()->result_array();
	}

	/**
	 * Tautkan penjual ke akun ($user_id NULL = lepas tautan); tercatat siapa & kapan. Follow up otomatis yang masih terbuka dari
	 * order penjual ini ikut pindah pemilik (migrasi 088 — filter "Milik saya").
	 */
	public function link($salesmen_id, $user_id, $by)
	{
		$owner = $user_id ? (int) $user_id : NULL;
		$this->db->where('salesmen_id', (int) $salesmen_id)->update('jubelio_salesmen', array(
			'user_id' => $owner, 'ditautkan_oleh' => (int) $by, 'ditautkan_pada' => date('Y-m-d H:i:s')));
		$this->db->query("UPDATE pdc_followups f JOIN jubelio_orders o ON o.salesorder_id = f.salesorder_asal SET f.dibuat_oleh = ?
			WHERE o.salesmen_id = ? AND f.otomatis_kunci IS NOT NULL AND f.status IN ('direncanakan', 'terkirim', 'dibalas')",
			array($owner, (int) $salesmen_id));
	}

	/** Query builder: order dengan tanggal transaksi di periode, bersama penjualnya (s) */
	protected function _orders_in($dari, $sampai)
	{
		return $this->db->from('jubelio_orders o')->join('jubelio_salesmen s', 's.salesmen_id = o.salesmen_id', 'left')
			->where('o.tanggal >=', $dari.' 00:00:00')->where('o.tanggal <=', $sampai.' 23:59:59');
	}
}
