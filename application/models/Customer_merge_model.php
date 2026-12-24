<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Gabung customer ganda (migrasi 079, keputusan 16 Des 2026 — docs/keputusan/2026-12-16-gabung-pelanggan-pdc.md).
 * Customer "ganda" digabung ke customer "utama" dalam satu transaksi: semua barisnya (belanja POS, kontak Jubelio, LogBook,
 * analisis kulit, catatan, follow up, isian data, nomor lain) pindah ke utama; ringkasan per toko & total dijumlahkan; kolom
 * identitas utama yang kosong diisi dari ganda; status kontak WhatsApp digabung; nomor HP ganda menjadi nomor lain utama
 * (customer_phones); baris customer ganda dihapus. Keadaan sebelumnya disimpan di customer_merges → batal mengembalikannya
 * persis, selama ringkasan belanja utama belum berubah sejak digabung (sesudah_hash). Tugas yang dilewati milik ganda dibuang.
 */
class Customer_merge_model extends MY_Model {

	/** tabel => kolom kunci baris yang pindah ke customer utama */
	const MOVE = array('jubelio_orders' => 'salesorder_id', 'jubelio_contacts' => 'contact_id', 'logbooks' => 'id', 'skin_analyses' => 'id',
		'markvu_checks' => 'id', 'pdc_customer_notes' => 'id', 'pdc_followups' => 'id', 'pdc_customer_fills' => 'id',
		'customer_phones' => 'no_hp');
	/** kolom identitas utama yang diisi dari ganda bila masih kosong */
	const FILL = array('gender', 'tanggal_lahir', 'tipe_kulit', 'kebutuhan_kulit', 'kebutuhan_lain', 'skincare_sebelumnya',
		'kecamatan_kode', 'alamat', 'kota_id');
	const TOTALS = array('kunjungan', 'total_belanja', 'terakhir_datang', 'terakhir_store_id', 'terakhir_kota_id', 'bergabung_pada');
	const RETAIL = array('logbooks', 'skin_analyses', 'markvu_checks');
	const GONE   = 'Pelanggan tidak ditemukan — mungkin sudah digabung. Muat ulang halaman.';
	const PER_PAGE = 20;
	const MAX_GROUPS = 60;

	/** Customer punya riwayat retail (LogBook / analisis kulit) → hanya Admin yang boleh menggabungkannya */
	public function has_retail($id)
	{
		foreach (self::RETAIL as $table){
			if ($this->db->where('customer_id', (int) $id)->count_all_results($table)) return TRUE;
		}
		return FALSE;
	}

	/** @return int id penggabungan (customer_merges) */
	public function merge($utama_id, $ganda_id, $user_id)
	{
		return $this->_transaction(function () use ($utama_id, $ganda_id, $user_id) {
			list($u, $g) = $this->_lock_pair($utama_id, $ganda_id);
			$ids    = array($u['id'], $g['id']);
			$before = array('utama' => $u, 'ganda' => $g, 'toko' => $this->_rows('customer_toko', $ids),
				'kontak' => $this->_rows('pdc_customer_contact', $ids), 'isi' => self::_filled($u, $g));
			$moved = $this->_move($g['id'], $u['id']);
			$this->_merge_stores($g['id'], $u['id']);
			$this->_merge_contact($before['kontak'], (int) $u['id'], (int) $g['id']);
			$this->_merge_totals($u, $g, $before['isi']);
			$id = $this->_log($before, $moved, $user_id);
			$this->db->where('id', $g['id'])->delete('customers');
			return $id;
		}, 'Gagal menggabungkan pelanggan.');
	}

	/** Batalkan penggabungan: customer ganda kembali dengan semua barisnya; ringkasan kedua customer seperti sebelum digabung */
	public function undo($merge_id, $user_id)
	{
		return $this->_transaction(function () use ($merge_id, $user_id) {
			$this->db->where('id', (int) $merge_id);
			$m = $this->_get_for_update('customer_merges');
			$this->_assert_undoable($m);
			$b = json_decode($m['sebelum'], TRUE);
			$this->db->where('merge_id', $m['id'])->delete('customer_phones');
			$this->db->insert('customers', $b['ganda']);
			$this->_move_back(json_decode($m['dipindah'], TRUE), (int) $m['utama_id'], (int) $m['ganda_id']);
			$this->_restore($b, (int) $m['utama_id']);
			$this->db->where('id', $m['id'])->update('customer_merges', array('dibatalkan_oleh' => (int) $user_id,
				'dibatalkan_pada' => date('Y-m-d H:i:s')));
			return $b['ganda'];
		}, 'Gagal membatalkan penggabungan.');
	}

	/** @return array [utama, ganda] baris customers terkunci */
	protected function _lock_pair($utama_id, $ganda_id)
	{
		if ((int) $utama_id === (int) $ganda_id) throw new Domain_exception('Pilih dua pelanggan yang berbeda.');
		$ids  = array((int) $utama_id, (int) $ganda_id);
		$rows = $this->db->query('SELECT * FROM customers WHERE id IN ? ORDER BY id FOR UPDATE', array($ids))->result_array();
		$by = array_column($rows, NULL, 'id');
		if (count($by) !== 2) throw new Domain_exception(self::GONE, array(), array(), 409);
		return array($by[(int) $utama_id], $by[(int) $ganda_id]);
	}

	protected function _rows($table, array $ids)
	{
		return $this->db->where_in('customer_id', $ids)->get($table)->result_array();
	}

	/** @return array kolom FILL yang kosong di utama tetapi terisi di ganda => nilai ganda */
	protected static function _filled(array $u, array $g)
	{
		$fill = array();
		foreach (self::FILL as $k){
			if ((string) $u[$k] === '' && (string) $g[$k] !== '') $fill[$k] = $g[$k];
		}
		return $fill;
	}

	/** @return array tabel => kunci baris yang dipindah dari $from ke $to */
	protected function _move($from, $to)
	{
		$moved = array();
		foreach (self::MOVE as $table => $pk){
			$ids = array_column($this->db->select($pk)->get_where($table, array('customer_id' => (int) $from))->result_array(), $pk);
			if ($ids) $this->db->where_in($pk, $ids)->update($table, array('customer_id' => (int) $to));
			$moved[$table] = $ids;
		}
		return $moved;
	}

	/** Ringkasan per toko ganda dijumlahkan ke utama (toko yang sama) atau dipindah (toko yang belum pernah didatangi utama) */
	protected function _merge_stores($from, $to)
	{
		$mine = array_column($this->_rows('customer_toko', array($to)), 'store_id', 'store_id');
		foreach ($this->_rows('customer_toko', array($from)) as $r){
			$where = array('customer_id' => isset($mine[$r['store_id']]) ? (int) $to : (int) $from, 'store_id' => (int) $r['store_id']);
			if ( ! isset($mine[$r['store_id']])){
				$this->db->where($where)->update('customer_toko', array('customer_id' => (int) $to));
				continue;
			}
			$this->db->set('kunjungan', 'kunjungan + '.(int) $r['kunjungan'], FALSE)
				->set('total_belanja', 'total_belanja + '.(int) $r['total_belanja'], FALSE)
				->set('pertama_datang', 'LEAST(pertama_datang, '.$this->db->escape($r['pertama_datang']).')', FALSE)
				->set('terakhir_datang', 'GREATEST(terakhir_datang, '.$this->db->escape($r['terakhir_datang']).')', FALSE)
				->where($where)->update('customer_toko');
		}
		$this->db->where('customer_id', (int) $from)->delete('customer_toko');
	}

	/** Persetujuan WhatsApp & "jangan dihubungi": yang belum dicatat di utama diambil dari ganda */
	protected function _merge_contact(array $rows, $u, $g)
	{
		$by = array();
		foreach ($rows as $r) $by[(int) $r['customer_id']] = $r;
		if ( ! isset($by[$g])) return;
		$empty = array('customer_id' => $u) + array_fill_keys(array_keys($by[$g]), NULL);
		$row   = isset($by[$u]) ? $by[$u] : $empty;
		foreach (array('wa_setuju', 'jangan_hubungi') as $k){
			if ($row[$k.'_pada'] || ! $by[$g][$k.'_pada']) continue;
			$row = array($k.'_pada' => $by[$g][$k.'_pada'], $k.'_oleh' => $by[$g][$k.'_oleh']) + $row;
		}
		$this->db->where('customer_id', $g)->delete('pdc_customer_contact');
		$this->db->replace('pdc_customer_contact', $row);
	}

	/** Total retail dijumlahkan, kunjungan terakhir & tanggal bergabung terawal, identitas kosong diisi; kode utama tetap */
	protected function _merge_totals(array $u, array $g, array $fill)
	{
		$joined = array_filter(array($u['bergabung_pada'], $g['bergabung_pada']));
		$set = $fill + array('kunjungan' => (int) $u['kunjungan'] + (int) $g['kunjungan'],
			'total_belanja' => (int) $u['total_belanja'] + (int) $g['total_belanja'], 'bergabung_pada' => $joined ? min($joined) : NULL);
		if ((string) $g['terakhir_datang'] > (string) $u['terakhir_datang']){
			$set += array_intersect_key($g, array_flip(array('terakhir_datang', 'terakhir_store_id', 'terakhir_kota_id')));
		}
		$this->db->where('id', (int) $u['id'])->update('customers', $set);
	}

	/** Catat penggabungan + nomor ganda sebagai nomor lain utama; @return int id penggabungan */
	protected function _log(array $before, array $moved, $user_id)
	{
		list($u, $g) = array($before['utama'], $before['ganda']);
		$this->db->insert('customer_merges', array('utama_id' => (int) $u['id'], 'ganda_id' => (int) $g['id'], 'ganda_kode' => $g['kode'],
			'ganda_nama' => $g['nama_customer'], 'ganda_hp' => $g['no_hp'], 'sebelum' => json_encode($before),
			'dipindah' => json_encode($moved), 'sesudah_hash' => $this->_state($u['id']), 'oleh' => (int) $user_id ?: NULL,
			'pada' => date('Y-m-d H:i:s')));
		$id = (int) $this->db->insert_id();
		if ( ! $g['no_hp']) return $id;
		$this->db->insert('customer_phones', array('no_hp' => $g['no_hp'], 'customer_id' => (int) $u['id'], 'merge_id' => $id));
		return $id;
	}

	/** Sidik ringkasan belanja & kunjungan customer (customers + customer_toko) — berubah bila ada aktivitas baru */
	protected function _state($id)
	{
		$c = $this->db->select('kunjungan, total_belanja, terakhir_datang')->get_where('customers', array('id' => (int) $id))->row_array();
		$t = $this->db->select('store_id, kunjungan, total_belanja, pertama_datang, terakhir_datang')->order_by('store_id')
			->get_where('customer_toko', array('customer_id' => (int) $id))->result_array();
		return md5(json_encode(array($c, $t)));
	}

	protected function _assert_undoable($m)
	{
		if ( ! $m) throw new Domain_exception('Penggabungan tidak ditemukan.', array(), array(), 404);
		if ($m['dibatalkan_pada']) throw new Domain_exception('Penggabungan ini sudah dibatalkan.', array(), array(), 409);
		if ( ! $this->db->where('id', (int) $m['utama_id'])->count_all_results('customers')) throw new Domain_exception('Pelanggan '
			.'utama sudah digabung lagi atau dihapus — batalkan penggabungan yang lebih baru dulu.', array(), array(), 409);
		if ($this->_state($m['utama_id']) !== $m['sesudah_hash']) throw new Domain_exception('Sudah ada belanja atau kunjungan baru '
			.'setelah digabung, jadi pembatalan tidak bisa dilakukan otomatis.', array(), array(), 409);
	}

	protected function _move_back(array $moved, $u, $g)
	{
		foreach ($moved as $table => $ids){
			if ( ! $ids || ! isset(self::MOVE[$table])) continue;
			$this->db->where_in(self::MOVE[$table], $ids)->where('customer_id', $u)->update($table, array('customer_id' => $g));
		}
	}

	/** Ringkasan per toko, status kontak & total kedua customer seperti sebelum digabung; isian identitas yang belum diubah dikembalikan */
	protected function _restore(array $b, $u)
	{
		$ids = array($u, (int) $b['ganda']['id']);
		foreach (array('customer_toko' => 'toko', 'pdc_customer_contact' => 'kontak') as $table => $key){
			$this->db->where_in('customer_id', $ids)->delete($table);
			if ($b[$key]) $this->db->insert_batch($table, $b[$key]);
		}
		foreach ($b['isi'] as $k => $v){
			$this->db->set($k, 'IF('.$k.' <=> '.$this->db->escape($v).', '.$this->db->escape($b['utama'][$k]).', '.$k.')', FALSE);
		}
		$this->db->where('id', $u)->update('customers', array_intersect_key($b['utama'], array_flip(self::TOTALS)));
	}

	// ---------------------------------------------------------------- kandidat & riwayat

	/**
	 * Kelompok nama sama (≥ 2 customer, minimal satu pembeli PDC) dan kelompok nomor HP mirip (_phone_groups) yang belum ditandai
	 * "bukan orang yang sama", disaring ?q= (nama, kode, nomor HP); paling mungkin dulu: selisih nomor HP terkecil (hp_gap), lalu nama.
	 * @return array[] kunci, nama, jenis (nama | hp), gap (int|NULL), anggota[] (id, kode, nama_customer, no_hp, bergabung_pada,
	 *                 transaksi, belanja, terakhir, retail)
	 */
	public function candidates($q = '')
	{
		$groups = $this->_groups();
		$groups = array_merge($groups, $this->_phone_groups($groups));
		$out  = array_filter($groups, function ($g) use ($q) { return $q === '' || self::_matches($g, $q); });
		$rank = function ($g) { return array($g['gap'] === NULL ? PHP_INT_MAX : $g['gap'], $g['nama']); };
		usort($out, function ($x, $y) use ($rank) { return $rank($x) <=> $rank($y); });
		return array_slice($out, 0, self::MAX_GROUPS);
	}

	/** @param array[] $members anggota kelompok (no_hp) @return int|NULL selisih nomor HP terkecil antaranggota (hp_gap) */
	public static function group_gap(array $members)
	{
		$gaps = array();
		foreach (array_values($members) as $i => $x){
			foreach (array_slice($members, $i + 1) as $y) $gaps[] = hp_gap($x['no_hp'], $y['no_hp']);
		}
		$gaps = array_filter($gaps, 'is_int');
		return $gaps ? min($gaps) : NULL;
	}

	/** @return array[] semua kelompok kandidat yang tidak dilewati (lihat candidates) */
	protected function _groups()
	{
		$names = 'SELECT nama_customer FROM customers GROUP BY nama_customer HAVING COUNT(*) > 1
			AND SUM(id IN (SELECT customer_id FROM jubelio_orders WHERE customer_id IS NOT NULL)) > 0';
		$rows  = $this->_profile_query()->where("c.nama_customer IN ($names)", NULL, FALSE)
			->order_by('c.nama_customer, c.bergabung_pada, c.id')->get()->result_array();
		$groups = array();
		foreach ($rows as $r) $groups[$r['nama_customer']][] = $r;
		$skips = $this->_skipped_keys();
		$out = array();
		foreach ($groups as $nama => $members){
			$key = self::group_key($members);
			if (isset($skips[$key])) continue;
			$out[] = array('kunci' => $key, 'nama' => $nama, 'jenis' => 'nama', 'gap' => self::group_gap($members), 'anggota' => $members);
		}
		return $out;
	}

	/** @return array kunci kelompok yang ditandai "bukan orang yang sama" => indeks */
	protected function _skipped_keys()
	{
		return array_flip(array_column($this->db->select('kunci')->get('customer_merge_skips')->result_array(), 'kunci'));
	}

	/**
	 * Kelompok nomor HP mirip (keputusan 20 Des 2026): beda satu digit — salah ketik, kurang atau lebih satu angka — walau namanya
	 * berbeda (mis. 0812-3456-7890 & 0812-3456-78900). Minimal satu anggota orang Primaderma Center (pembeli POS / kode SDA-PDC);
	 * kelompok yang seluruh anggotanya sudah ada di satu kelompok nama sama tidak diulang.
	 * @param array[] $name_groups hasil _groups()
	 */
	protected function _phone_groups(array $name_groups)
	{
		$sets = self::near_phone_sets($this->db->select('id, no_hp')->get('customers')->result_array());
		if ( ! $sets) return array();
		$this->load->model('customer_model');   // Customer_model::PDC_CODE_PREFIX di _phone_group_shown
		$rows = $this->_profile_query()->where_in('c.id', array_merge(...$sets))->order_by('c.bergabung_pada, c.id')->get()->result_array();
		$by_id = array_column($rows, NULL, 'id');
		$in_name = array();
		foreach ($name_groups as $g) foreach ($g['anggota'] as $m) $in_name[(int) $m['id']] = $g['kunci'];
		$skips = $this->_skipped_keys();
		$out = array();
		foreach ($sets as $ids){
			$members = array_values(array_intersect_key($by_id, array_flip($ids)));
			if (self::_phone_group_shown($members, $in_name, $skips)) $out[] = self::_phone_group($members);
		}
		return $out;
	}

	/** Tampilkan bila: ada orang PDC, belum tercakup satu kelompok nama sama, dan tidak ditandai "bukan orang yang sama" */
	protected static function _phone_group_shown(array $members, array $in_name, array $skips)
	{
		$pdc = array_filter($members, function ($m) {
			return $m['transaksi'] > 0 || strpos((string) $m['kode'], Customer_model::PDC_CODE_PREFIX.'-') === 0;
		});
		$names = array_unique(array_map(function ($m) use ($in_name) {
			return isset($in_name[$m['id']]) ? $in_name[$m['id']] : NULL;
		}, $members));
		$covered = count($names) === 1 && reset($names) !== NULL;
		return $pdc && ! $covered && ! isset($skips[self::group_key($members)]);
	}

	protected static function _phone_group(array $members)
	{
		return array('kunci' => self::group_key($members), 'nama' => implode(' / ', array_unique(array_column($members, 'nama_customer'))),
			'jenis' => 'hp', 'gap' => self::group_gap($members), 'anggota' => $members);
	}

	/**
	 * @param array[] $rows id, no_hp
	 * @return int[][] kelompok id customer yang nomornya beda satu digit (ganti / kurang / lebih satu angka), terhubung berantai
	 */
	public static function near_phone_sets(array $rows)
	{
		$buckets = array();
		foreach ($rows as $r){
			$hp = normalize_hp($r['no_hp']);
			if (strlen($hp) < 10) continue;
			foreach (self::_near_keys($hp) as $k) $buckets[$k][(int) $r['id']] = TRUE;
		}
		return self::_connect(array_filter(array_map('array_keys', $buckets), function ($ids) { return count($ids) > 1; }));
	}

	/** Nomor itu sendiri + nomor tanpa satu digit: dua nomor yang beda satu digit selalu punya satu kunci yang sama */
	protected static function _near_keys($hp)
	{
		$keys = array($hp);
		for ($i = 0, $n = strlen($hp); $i < $n; $i++) $keys[] = substr($hp, 0, $i).substr($hp, $i + 1);
		return array_unique($keys);
	}

	/** @param int[][] $links kelompok id yang saling terhubung @return int[][] gabungan berantai (komponen terhubung), id terurut */
	protected static function _connect(array $links)
	{
		$parent = array();
		$find = function ($x) use (&$parent) { while ($parent[$x] !== $x) $x = $parent[$x]; return $x; };
		foreach ($links as $ids) foreach ($ids as $id) $parent += array($id => $id);
		foreach ($links as $ids){
			$root = $find($ids[0]);
			foreach ($ids as $id) $parent[$find($id)] = $root;
		}
		$sets = array();
		foreach (array_keys($parent) as $id) $sets[$find($id)][] = $id;
		return array_values(array_map(function ($set) { sort($set); return $set; }, $sets));
	}

	/** Kelompok cocok dengan pencarian: nama / kode salah satu anggota memuat $q, atau nomor HP-nya memuat angka $q (≥ 3 digit) */
	protected static function _matches(array $g, $q)
	{
		$hp = normalize_hp($q);
		foreach ($g['anggota'] as $m){
			if (stripos($m['nama_customer'].' '.$m['kode'], $q) !== FALSE) return TRUE;
			if (strlen($hp) >= 3 && strpos(normalize_hp($m['no_hp']), $hp) !== FALSE) return TRUE;
		}
		return FALSE;
	}

	/** @param array[] $members anggota kelompok (id) @return string kunci kelompok = md5 id terurut */
	public static function group_key(array $members)
	{
		$ids = array_map('intval', array_column($members, 'id'));
		sort($ids);
		return md5(implode(',', $ids));
	}

	/** Tandai kelompok kandidat "bukan orang yang sama" (muncul lagi bila anggotanya bertambah) */
	public function skip($kunci, $nama, $user_id)
	{
		$this->db->replace('customer_merge_skips', array('kunci' => $kunci, 'nama' => mb_substr($nama, 0, 150), 'oleh' => (int) $user_id,
			'pada' => date('Y-m-d H:i:s')));
	}

	/** @return array|NULL satu customer untuk dibandingkan: identitas + belanja PDC + retail + jumlah catatan/follow up + nomor lain */
	public function profile($id)
	{
		$c = $this->_profile_query()->where('c.id', (int) $id)->get()->row_array();
		if ( ! $c) return NULL;
		$count = function ($table) use ($id) { return $this->db->where('customer_id', (int) $id)->count_all_results($table); };
		return $c + array('logbook' => $count('logbooks'), 'analisis' => $count('skin_analyses'), 'catatan' => $count('pdc_customer_notes'),
			'followup' => $count('pdc_followups'), 'nomor_lain' => $this->aliases($id));
	}

	/** @return string[] nomor lain customer (hasil gabung) */
	public function aliases($customer_id)
	{
		$this->db->select('no_hp')->order_by('no_hp');
		return array_column($this->db->get_where('customer_phones', array('customer_id' => (int) $customer_id))->result_array(), 'no_hp');
	}

	public function history_count()
	{
		return $this->db->count_all('customer_merges');
	}

	/** @return array[] penggabungan terbaru: id, pada, oleh, utama (id, nama, kode), ganda_*, dibatalkan_pada/oleh */
	public function history($offset)
	{
		return $this->db->select('m.id, m.pada, c.id utama_id, m.ganda_kode, m.ganda_nama, m.ganda_hp, m.dibatalkan_pada,
			c.nama_customer utama_nama, c.kode utama_kode, u.nama_lengkap oleh, b.nama_lengkap dibatalkan_oleh', FALSE)
			->from('customer_merges m')
			->join('customers c', 'c.id = m.utama_id', 'left')->join('users u', 'u.id = m.oleh', 'left')
			->join('users b', 'b.id = m.dibatalkan_oleh', 'left')->order_by('m.id', 'DESC')->limit(self::PER_PAGE, (int) $offset)
			->get()->result_array();
	}

	/** Query builder customers c + belanja PDC (transaksi, belanja, terakhir) + retail (punya LogBook / analisis kulit) */
	protected function _profile_query()
	{
		$pdc = 'SELECT customer_id, COUNT(*) transaksi, SUM(grand_total) belanja, MAX(tanggal) terakhir FROM jubelio_orders
			WHERE customer_id IS NOT NULL GROUP BY customer_id';
		return $this->db->select('c.id, c.kode, c.nama_customer, c.no_hp, c.gender, c.tanggal_lahir, c.bergabung_pada, c.terakhir_datang,
			COALESCE(s.transaksi, 0) transaksi, COALESCE(s.belanja, 0) belanja, s.terakhir,
			(EXISTS(SELECT 1 FROM logbooks l WHERE l.customer_id = c.id)
				OR EXISTS(SELECT 1 FROM skin_analyses a WHERE a.customer_id = c.id)) retail',
			FALSE)->from('customers c')->join("($pdc) s", 's.customer_id = c.id', 'left', FALSE);
	}
}
