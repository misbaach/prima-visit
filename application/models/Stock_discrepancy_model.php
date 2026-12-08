<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Selisih kurang stok opname BA (migrasi 067): alasan wajib + foto untuk Rusak / Kedaluwarsa, lalu diverifikasi fisik oleh
 * Team Leader wilayah itu (kota tanpa TL: Manager Retail; Admin boleh juga) → Sesuai / Tidak sesuai.
 * Baris dibuat Stock_ledger_model::_apply_change di transaksi yang sama dengan pergerakan stoknya. Daftar dibatasi wilayah (where_kota).
 */
class Stock_discrepancy_model extends MY_Model {

	const ALASAN     = array('hilang' => 'Hilang', 'rusak' => 'Rusak', 'kedaluwarsa' => 'Kedaluwarsa',
		'salah_catat' => 'Salah catat sebelumnya');
	const NEED_PHOTO = array('rusak', 'kedaluwarsa');
	/** Label ringkas untuk kolom rekap (selebihnya sama dengan ALASAN) */
	const ALASAN_RINGKAS = array('salah_catat' => 'Salah catat');
	const PENDING    = 'Menunggu';
	const OK         = 'Sesuai';
	const NOT_OK     = 'Tidak sesuai';
	const VERDICTS   = array('sesuai' => self::OK, 'tidak_sesuai' => self::NOT_OK);
	const PER_PAGE   = 50;
	/** Rekap bulanan: dikelompokkan per toko atau per BA */
	const RECAP_GROUPS = array('toko' => 'Per toko', 'ba' => 'Per BA');

	/** @return string[] kunci alasan => label, urutan ALASAN; $short: label ringkas untuk kolom rekap */
	public static function reason_labels($short = FALSE)
	{
		return $short ? array_replace(self::ALASAN, self::ALASAN_RINGKAS) : self::ALASAN;
	}

	/**
	 * Rekap selisih kurang satu bulan, dibatasi wilayah pemakai. Nilai = jumlah × harga produk (0 bila harga belum diisi).
	 * @param array $f bulan (Y-m), per (toko | ba), kota (0 = semua)
	 * @return array rows (label, sub, kejadian, pcs, nilai, pcs per alasan, menunggu, sesuai, tidak_sesuai, tanpa_harga), total
	 */
	public function recap(array $f)
	{
		$ba  = $f['per'] === 'ba';
		$key = $ba ? 'b.id' : 's.id';
		$sub = $ba ? "COALESCE((SELECT GROUP_CONCAT(cc.nama_kota ORDER BY cc.nama_kota SEPARATOR ', ') FROM user_cities uc
			JOIN cities cc ON cc.id = uc.kota_id WHERE uc.user_id = b.id), '-')" : 'c.nama_kota';
		$label = $ba ? 'b.nama_lengkap' : 's.nama_toko';
		$this->_filtered(array('status' => '', 'toko' => 0))
			->select($key.' AS id, '.$label.' AS label, '.$sub.' AS sub, '.self::_recap_sums(), FALSE)
			->where('d.dibuat_pada >=', $f['bulan'].'-01')->where('d.dibuat_pada <', date('Y-m-01', strtotime($f['bulan'].'-01 +1 month')));
		if ($f['kota']) $this->db->where('s.kota_id', (int) $f['kota']);
		$rows = $this->db->group_by($ba ? 'b.id, b.nama_lengkap' : 's.id, s.nama_toko, c.nama_kota')
			->order_by('nilai DESC, pcs DESC, label')->get()->result_array();
		return array('rows' => $rows, 'total' => self::recap_total($rows));
	}

	protected static function _recap_sums()
	{
		$sql = 'COUNT(*) AS kejadian, SUM(d.jumlah) AS pcs, SUM(d.jumlah * COALESCE(p.harga, 0)) AS nilai, '
			.'SUM(p.harga IS NULL) AS tanpa_harga';
		foreach (array_keys(self::ALASAN) as $a) $sql .= ", SUM(IF(d.alasan = '".$a."', d.jumlah, 0)) AS ".$a;
		return $sql.", SUM(d.status = '".self::PENDING."') AS menunggu, SUM(d.status = '".self::OK."') AS sesuai,"
			." SUM(d.status = '".self::NOT_OK."') AS tidak_sesuai";
	}

	/** @return array jumlah tiap kolom angka rekap */
	public static function recap_total(array $rows)
	{
		$keys  = array('kejadian', 'pcs', 'nilai', 'tanpa_harga', 'menunggu', 'sesuai', 'tidak_sesuai');
		$keys  = array_merge($keys, array_keys(self::ALASAN));
		$total = array_fill_keys($keys, 0);
		foreach ($rows as $r) foreach ($keys as $k) $total[$k] += (int) $r[$k];
		return $total;
	}

	/**
	 * @param string[] $types jenis produk yang boleh di-opname (BA: Jual); produk lain dibiarkan untuk ditolak Stock_model
	 * @return int[] produk_id => stok sistem sekarang, hanya untuk isian yang LEBIH KECIL dari stok sistem (bakal selisih kurang)
	 */
	public function shortages($store_id, array $lines, array $types)
	{
		$filled = array_filter(array_map('trim', array_map('strval', $lines)), 'strlen');
		if ( ! $filled) return array();
		$rows  = $this->db->select('ss.produk_id, ss.stok')->from('store_stocks ss')->join('products p', 'p.id = ss.produk_id')
			->where('ss.store_id', (int) $store_id)->where_in('p.jenis', $types)->where('p.status_aktif', 1)
			->where_in('ss.produk_id', array_map('intval', array_keys($filled)))->get()->result_array();
		$stock = array_map('intval', array_column($rows, 'stok', 'produk_id'));
		$short = array();
		foreach ($filled as $id => $qty){
			if (ctype_digit($qty) && isset($stock[$id]) && (int) $qty < $stock[$id]) $short[(int) $id] = $stock[$id];
		}
		return $short;
	}

	/**
	 * Periksa alasan (& keberadaan foto) tiap produk yang kurang. @param callable $has_photo fn(produk_id) → bool
	 * @return string[] produk_id => kunci alasan; Domain_exception berisi galat per kolom bila ada yang belum lengkap
	 */
	public static function reasons(array $short, array $input, callable $has_photo)
	{
		$out = $errors = array();
		foreach (array_keys($short) as $id){
			$a = isset($input[$id]) ? (string) $input[$id] : '';
			if ( ! isset(self::ALASAN[$a])) $errors['alasan['.$id.']'] = 'Pilih alasan selisih kurang.';
			elseif (in_array($a, self::NEED_PHOTO, TRUE) && ! $has_photo($id)){
				$errors['foto_'.$id] = 'Foto barang '.strtolower(self::ALASAN[$a]).' wajib.';
			}
			$out[$id] = $a;
		}
		if ($errors) throw new Domain_exception('Lengkapi alasan selisih kurang ('.count($errors).' produk).', $errors);
		return $out;
	}

	/** Kota yang selisihnya ditujukan ke pemakai: Manager Retail = kota tanpa TL di wilayahnya; peran lain NULL (= wilayah aktif) */
	public function cities_for(array $user)
	{
		if ($user['role'] !== Role::MANAGER_RETAIL) return NULL;
		$this->load->model('user_model');
		return $this->user_model->cities_without_team_leader(self::$wilayah);
	}

	/** @param array $row store_id, produk_id, ba_id, stok_sistem, stok_fisik, alasan, foto, catatan */
	public function record(array $row)
	{
		$row['jumlah'] = (int) $row['stok_sistem'] - (int) $row['stok_fisik'];
		$this->db->insert('stock_discrepancies', $row + array('dibuat_pada' => date('Y-m-d H:i:s'), 'status' => self::PENDING));
		return (int) $this->db->insert_id();
	}

	/** @param array $f status ('' semua | Menunggu | Sesuai | Tidak sesuai), toko (0 = semua) */
	public function search(array $f, $offset = 0)
	{
		$this->_filtered($f)->select('d.*, s.nama_toko, c.nama_kota, p.kode_barang, p.nama_produk, p.satuan, p.harga, b.nama_lengkap AS ba,
			v.nama_lengkap AS verifikator', FALSE)->join('users v', 'v.id = d.diverifikasi_oleh', 'left');
		return $this->db->order_by("d.status = '".self::PENDING."' DESC, d.dibuat_pada DESC, d.id DESC")
			->limit(self::PER_PAGE, (int) $offset)->get()->result_array();
	}

	public function filtered_total(array $f)
	{
		return $this->_filtered($f)->count_all_results();
	}

	/** @param int[]|NULL $cities batasi ke kota ini (Manager Retail: kota tanpa TL); NULL = wilayah aktif saja */
	public function pending($limit = 8, $cities = NULL)
	{
		$this->_filtered(array('status' => self::PENDING, 'toko' => 0))->select('d.id, d.jumlah, d.alasan, d.dibuat_pada, s.nama_toko,
			p.nama_produk, p.satuan, b.nama_lengkap AS ba', FALSE);
		if ($cities !== NULL) $this->db->where_in('s.kota_id', $cities ?: array(0));
		return $this->db->order_by('d.dibuat_pada DESC, d.id DESC')->limit((int) $limit)->get()->result_array();
	}

	public function count_pending($cities = NULL)
	{
		$this->_filtered(array('status' => self::PENDING, 'toko' => 0));
		if ($cities !== NULL) $this->db->where_in('s.kota_id', $cities ?: array(0));
		return $this->db->count_all_results();
	}

	/** Tandai hasil cek fisik. Tidak sesuai wajib catatan. @return array baris selisih (nama produk & toko) */
	public function verify($id, array $input, $user_id)
	{
		$row = $this->_filtered(array('status' => '', 'toko' => 0))->select('d.*, p.nama_produk, s.nama_toko', FALSE)
			->where('d.id', (int) $id)->get()->row_array();
		if ( ! $row) throw new Domain_exception('Selisih tidak ditemukan atau di luar wilayah Anda.', array(), array(), 404);
		if ($row['status'] !== self::PENDING) throw new Domain_exception('Selisih ini sudah diverifikasi.', array(), array(), 409);
		list($verdict, $note) = self::verdict($input);
		$this->db->where('id', (int) $row['id'])->update('stock_discrepancies', array('status' => $verdict,
			'diverifikasi_oleh' => (int) $user_id, 'diverifikasi_pada' => date('Y-m-d H:i:s'), 'catatan_verifikasi' => $note));
		return array('status' => $verdict) + $row;
	}

	/** @return array (Sesuai | Tidak sesuai, catatan|NULL); Tidak sesuai wajib catatan ≥ 5 karakter */
	public static function verdict(array $input)
	{
		$hasil   = isset($input['hasil']) ? (string) $input['hasil'] : '';
		$verdict = isset(self::VERDICTS[$hasil]) ? self::VERDICTS[$hasil] : NULL;
		$note    = trim((string) (isset($input['catatan']) ? $input['catatan'] : ''));
		if ( ! $verdict) throw new Domain_exception('Pilih hasil cek fisik.', array('hasil' => 'Pilih Sesuai atau Tidak sesuai.'));
		if ($verdict === self::NOT_OK && mb_strlen($note) < 5){
			throw new Domain_exception('Tulis temuan Anda.', array('catatan' => 'Wajib diisi bila tidak sesuai (min. 5 karakter).'));
		}
		return array($verdict, $note !== '' ? mb_substr($note, 0, 200) : NULL);
	}

	/** @return string|NULL path foto (relatif folder unggahan) bila selisih ada di wilayah pemakai */
	public function photo_of($id)
	{
		$row = $this->_filtered(array('status' => '', 'toko' => 0))->select('d.foto')->where('d.id', (int) $id)->get()->row_array();
		return $row ? $row['foto'] : NULL;
	}

	protected function _filtered(array $f)
	{
		$this->db->from('stock_discrepancies d')->join('stores s', 's.id = d.store_id')->join('cities c', 'c.id = s.kota_id')
			->join('products p', 'p.id = d.produk_id')->join('users b', 'b.id = d.ba_id');
		if ($f['status'] !== '') $this->db->where('d.status', $f['status']);
		if ( ! empty($f['toko'])) $this->db->where('d.store_id', (int) $f['toko']);
		return $this->where_kota('s.kota_id');
	}
}
