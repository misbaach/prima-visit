<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Customer yang dilayani BA (kunci: nomor HP). Profil diperbarui setiap LogBook baru.
 * Wajib: nama, nomor HP, gender, kecamatan (→ kab/kota & provinsi). Opsional: tanggal lahir, tipe kulit,
 * kebutuhan kulit (boleh lebih dari satu) + kebutuhan lain (teks bebas), skincare sebelumnya, detail alamat.
 *
 * @property Logbook_model $logbook_model
 * @property Area_model    $area_model
 */
class Customer_model extends MY_Model {

	const GENDERS    = array('Perempuan', 'Laki-laki');
	const SKIN_TYPES = array('Normal', 'Kering', 'Berminyak', 'Kombinasi', 'Sensitif');
	const SKIN_NEEDS = array('Jerawat', 'Bekas jerawat', 'Mencerahkan', 'Kulit kusam', 'Flek hitam', 'Melembapkan',
		'Minyak berlebih', 'Pori-pori besar', 'Anti-aging', 'Kemerahan / sensitif', 'Perlindungan UV');

	/** Banyaknya kunjungan terakhir di panel riwayat */
	const HISTORY_SIZE = 5;

	/* ------------------------------------------------------------------
	 * Profil dari form
	 * ------------------------------------------------------------------ */

	/**
	 * Normalisasi isian profil dari form (nilai di luar daftar dibuang).
	 *
	 * @return array kolom tabel customers
	 */
	public static function profile(array $input)
	{
		return array(
			'gender'        => in_array($input['gender'], self::GENDERS, TRUE) ? $input['gender'] : NULL,
			'tanggal_lahir' => self::_text($input, 'tanggal_lahir'),
		) + self::_skin_profile($input) + array(
			'kecamatan_kode' => (string) $input['kecamatan_kode'],
			'alamat'         => self::_text($input, 'alamat'),
		);
	}

	protected static function _skin_profile(array $input)
	{
		$needs = isset($input['kebutuhan']) ? array_values(array_intersect(self::SKIN_NEEDS, (array) $input['kebutuhan'])) : array();
		$other = self::_text($input, 'kebutuhan_lain');
		return array(
			'tipe_kulit'          => isset($input['tipe_kulit']) && in_array($input['tipe_kulit'], self::SKIN_TYPES, TRUE) ? $input['tipe_kulit'] : NULL,
			'kebutuhan_kulit'     => $needs ? implode(',', $needs) : NULL,
			'kebutuhan_lain'      => $other !== NULL ? mb_substr($other, 0, 255) : NULL,
			'skincare_sebelumnya' => self::_text($input, 'skincare_sebelumnya'),
		);
	}

	/** Teks isian yang sudah di-trim; kosong → NULL */
	protected static function _text(array $input, $key)
	{
		return isset($input[$key]) && trim((string) $input[$key]) !== '' ? trim((string) $input[$key]) : NULL;
	}

	/** Umur (tahun penuh) dari tanggal lahir, atau NULL */
	public static function age($tanggal_lahir)
	{
		if ( ! $tanggal_lahir) return NULL;
		return (int) date_diff(date_create($tanggal_lahir), date_create('today'))->y;
	}

	/**
	 * Simpan customer dari LogBook (dipanggil di dalam transaksi): diperbarui bila nomor HP sudah ada, dibuat bila belum.
	 * Kebutuhan kulit ditanyakan ulang tiap kunjungan; bila kali ini kosong, profil customer tetap memakai yang terakhir.
	 *
	 * @param array $entry no_hp, nama_customer, profile (lihat profile())
	 * @return int id customer
	 */
	public function save_from_logbook(array $entry)
	{
		$hp  = normalize_hp($entry['no_hp']);
		$row = array('nama_customer' => trim($entry['nama_customer'])) + $entry['profile'];
		$this->db->select('id')->where('no_hp', $hp);
		$existing = $this->_get_for_update('customers');
		if ( ! $existing)
		{
			$this->db->insert('customers', $row + array('no_hp' => $hp, 'dibuat_pada' => date('Y-m-d H:i:s')));
			return (int) $this->db->insert_id();
		}
		if ($row['kebutuhan_kulit'] === NULL && $row['kebutuhan_lain'] === NULL) unset($row['kebutuhan_kulit'], $row['kebutuhan_lain']);
		$this->db->where('id', $existing['id'])->update('customers', $row);
		return (int) $existing['id'];
	}

	/* ------------------------------------------------------------------
	 * Customer lama di form LogBook
	 * ------------------------------------------------------------------ */

	/**
	 * Data untuk mengisi otomatis form LogBook (nama, gender, tanggal lahir, alamat, tipe kulit) + panel "Riwayat customer":
	 * statistik, produk yang sering dibeli, dan kunjungan terakhir. NULL bila nomor HP belum pernah tercatat.
	 */
	public function lookup($hp)
	{
		$customer = $this->db->get_where('customers', array('no_hp' => normalize_hp($hp)))->row_array();
		if ( ! $customer) return NULL;
		$this->load->model('logbook_model');
		$history = $this->logbook_model->for_customer((int) $customer['id'], self::HISTORY_SIZE);
		$values  = $this->_purchase_values((int) $customer['id']);
		return array_merge($this->_autofill($customer, $history), array(
			'statistik' => $this->_statistics((int) $customer['id'], $history, $values),
			'favorit'   => $this->_favorites((int) $customer['id']),
			'riwayat'   => array_map(function ($lb) use ($values) { return $this->_history_entry($lb, $values); }, $history),
		));
	}

	protected function _autofill(array $customer, array $history)
	{
		return array(
			'nama'                => $customer['nama_customer'],
			'hp'                  => format_hp($customer['no_hp']),
			'gender'              => (string) $customer['gender'],
			'tanggal_lahir'       => (string) $customer['tanggal_lahir'],
			'tipe_kulit'          => (string) $customer['tipe_kulit'],
			// Kebutuhan kulit TIDAK diisi otomatis (bisa berubah tiap kunjungan) — hanya ditampilkan sebagai referensi
			'kebutuhan_terakhir'  => $this->_last_needs($customer, $history),
			'skincare_sebelumnya' => (string) $customer['skincare_sebelumnya'],
		) + $this->_address($customer);
	}

	protected function _address(array $customer)
	{
		$this->load->model('area_model');
		$area = $customer['kecamatan_kode'] ? $this->area_model->district($customer['kecamatan_kode']) : NULL;
		return array(
			'alamat'         => (string) $customer['alamat'],
			'provinsi_kode'  => $area ? $area['provinsi_kode'] : '',
			'kabupaten_kode' => $area ? $area['kabupaten_kode'] : '',
			'kecamatan_kode' => $area ? $area['kecamatan_kode'] : '',
		);
	}

	/** Kebutuhan kulit dari kunjungan terbaru yang mengisinya; data lama tanpa riwayat kebutuhan: profil customer */
	protected function _last_needs(array $customer, array $history)
	{
		foreach ($history as $lb)
		{
			if ($lb['kebutuhan'] || $lb['kebutuhan_lain'] !== '') return array('daftar' => $lb['kebutuhan'], 'lain' => $lb['kebutuhan_lain'], 'tanggal' => tanggal_indo($lb['tanggal'], 'short'));
		}
		return array('daftar' => $customer['kebutuhan_kulit'] ? explode(',', $customer['kebutuhan_kulit']) : array(), 'lain' => (string) $customer['kebutuhan_lain'], 'tanggal' => '');
	}

	protected function _statistics($customer_id, array $history, array $values)
	{
		$visits = $this->db->select('COUNT(*) AS n, MIN(v.tanggal) AS pertama', FALSE)->from('logbooks l')->join('visits v', 'v.id = l.visit_id')
			->where('l.customer_id', $customer_id)->get()->row_array();
		return array(
			'kunjungan' => (int) $visits['n'],
			'belanja'   => array_sum($values),
			'pertama'   => $visits['pertama'] ? tanggal_indo($visits['pertama'], 'bulan') : '',
			'terakhir'  => $history ? tanggal_indo($history[0]['tanggal'], 'short') : '',
			'toko'      => $history ? $history[0]['toko_nama'] : '',
		);
	}

	/** Nilai belanja per LogBook (harga saat transaksi; data lama tanpa salinan harga → harga produk sekarang) */
	protected function _purchase_values($customer_id)
	{
		$rows = $this->_purchases_of($customer_id)->select('li.logbook_id, SUM(li.jumlah * COALESCE(li.harga_satuan, p.harga, 0)) AS nilai', FALSE)
			->group_by('li.logbook_id')->get()->result_array();
		return array_map('intval', array_column($rows, 'nilai', 'logbook_id'));
	}

	/** Produk yang paling sering dibeli (maks. 5) */
	protected function _favorites($customer_id)
	{
		$rows = $this->_purchases_of($customer_id)
			->select('p.id, p.kode_barang, p.nama_produk, p.satuan, SUM(li.jumlah) AS qty, COUNT(DISTINCT l.id) AS kali, MAX(v.tanggal) AS terakhir', FALSE)
			->join('visits v', 'v.id = l.visit_id')->group_by('p.id, p.kode_barang, p.nama_produk, p.satuan')
			->order_by('kali DESC, qty DESC, terakhir DESC')->limit(5)->get()->result_array();
		return array_map(function ($f) {
			return array('id' => (int) $f['id'], 'kode' => $f['kode_barang'], 'nama' => nama_ringkas($f['nama_produk']), 'satuan' => $f['satuan'],
				'qty' => (int) $f['qty'], 'kali' => (int) $f['kali'], 'terakhir' => tanggal_indo($f['terakhir'], 'short'));
		}, $rows);
	}

	/** Query Builder: item pembelian (Produk Jual) milik satu customer */
	protected function _purchases_of($customer_id)
	{
		return $this->db->from('logbook_items li')->join('logbooks l', 'l.id = li.logbook_id')->join('products p', 'p.id = li.produk_id')
			->where('l.customer_id', (int) $customer_id)->where('li.jenis_item', 'Purchase');
	}

	/** Satu kunjungan di panel riwayat: produk per jenis + nilai belanja */
	protected function _history_entry(array $lb, array $values)
	{
		$by_type = array('Purchase' => array(), 'Sample' => array(), 'Tester' => array());
		foreach ($lb['items_view'] as $it)
		{
			$by_type[$it['jenis']][] = nama_ringkas($it['produk']).($it['jumlah'] !== NULL ? ' ×'.$it['jumlah'] : '');
		}
		return array('tanggal' => tanggal_indo($lb['tanggal'], 'short'), 'toko' => $lb['toko_nama'], 'ba' => $lb['ba_nama'], 'topik' => $lb['topik_edukasi'],
			'dibeli' => $by_type['Purchase'], 'sample' => $by_type['Sample'], 'tester' => $by_type['Tester'], 'nilai' => isset($values[$lb['id']]) ? $values[$lb['id']] : 0,
			'kebutuhan' => $lb['kebutuhan'], 'kebutuhan_lain' => $lb['kebutuhan_lain']);
	}
}
