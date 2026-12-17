<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Hasil analisis kulit (mesin LineVu). Angka dibaca dari PDF di browser BA lalu ditinjau sebelum disimpan.
 * $scope: NULL = semua hasil (permission analisis_kulit.view_all); array(user_id, kota_id) = hasil di kota tsb + yang diinput user itu;
 *         array(unit) = hasil yang dicatat di toko unit tsb (daftar Analisis Kulit Primaderma Center, migrasi 082).
 * Penilaian membaik/memburuk hanya dari perubahan STATUS yang diberikan LineVu — aplikasi tidak menilai arah angka sendiri.
 *
 * @property Customer_model $customer_model
 */
class Skin_analysis_model extends MY_Model {

	/** Urutan = halaman 4–14 laporan */
	const METRICS = array(
		'pores'           => array('label' => 'Pori-pori',               'skala' => 'status'),
		'wrinkles'        => array('label' => 'Kerutan',                 'skala' => 'status'),
		'hidden_wrinkles' => array('label' => 'Kerutan tersembunyi',     'skala' => 'status'),
		'pigmentation'    => array('label' => 'Pigmentasi',              'skala' => 'status'),
		'melanin'         => array('label' => 'Melanin',                 'skala' => 'status'),
		'red'             => array('label' => 'Kemerahan',               'skala' => 'status'),
		'brown'           => array('label' => 'Flek coklat',             'skala' => 'status'),
		'sebum'           => array('label' => 'Sebum (minyak)',          'skala' => 'sebum'),
		'porphyrin'       => array('label' => 'Porfirin (bakteri)',      'skala' => 'status'),
		'skin_tone'       => array('label' => 'Skin tone (warna kulit)', 'skala' => 'status'),
		'radiance'        => array('label' => 'Kilau kulit',             'skala' => 'status'),
	);
	/** Urutan skala 'status' = dari terbaik; skala 'sebum' bukan baik/buruk (kering ↔ berminyak) */
	const SCALES = array(
		'status' => array('Baik', 'Normal', 'Buruk'),
		'sebum'  => array('Kering', 'Level 2', 'Level 3', 'Level 4', 'Berminyak'),
	);
	const SKIN_TYPES = array('Normal', 'Kering', 'Berminyak', 'Kombinasi');
	/** Kolom skin_analyses (halaman 2–3 & 13) => array(label, min, maks); kolom TONE tampil di kartu Skin tone, sisanya di Ringkasan */
	const SUMMARY = array(
		'usia_kulit'       => array('Usia kulit', 1, 120),
		'kemerahan'        => array('Kemerahan (1–5)', 1, 5),
		'jerawat'          => array('Jerawat (1–5)', 1, 5),
		'kelembapan_total' => array('Kelembapan total (%)', 0, 100),
		'kelembapan_t'     => array('Kelembapan zona T (%)', 0, 100),
		'kelembapan_u'     => array('Kelembapan zona U (%)', 0, 100),
		'fitzpatrick'      => array('Skin tone (Fitzpatrick)', 1, 6),
		'lingkar_hitam'    => array('Dark circle', 1, 4),
	);
	const TONE = array('fitzpatrick', 'lingkar_hitam');
	/** Skala skin tone halaman 3 berjalan gelap → terang; Fitzpatrick Tipe I = paling terang (mudah terbakar), VI = paling gelap */
	const FITZPATRICK = array(1 => 'Tipe I', 2 => 'Tipe II', 3 => 'Tipe III', 4 => 'Tipe IV', 5 => 'Tipe V', 6 => 'Tipe VI');
	/** Dark circle halaman 13: 4 tingkat berwarna, tanpa label teks di laporan */
	const DARK_CIRCLE = array(1 => 'Level 1 · hijau (paling ringan)', 2 => 'Level 2 · kuning', 3 => 'Level 3 · oranye', 4 => 'Level 4 · merah (paling berat)');
	const PER_PAGE = 20;
	const MAX_PRODUCTS = 20;   // produk yang dipakai per pemeriksaan (migrasi 035)
	const SUGGESTIONS  = 6;
	/** Kelompok usia 10 tahunan (usia customer saat cek); rata-rata kelompok baru ditampilkan bila ada ≥ AGE_GROUP_MIN hasil */
	const AGE_GROUP_YEARS = 10;
	const AGE_GROUP_MIN   = 3;

	/**
	 * @param array $entry customer (lihat Customer_model::save_from_analysis), store_id, kota_id, dibuat_oleh, summary, metrics, photos (metrik => path),
	 *                     products (produk_id => tanggal beli; produk Jual aktif yang dipakai customer),
	 *                     lihat_url (awal URL halaman detail, untuk tautan pesan "PDF sudah pernah disimpan")
	 * @return int id analisis
	 */
	public function create(array $entry)
	{
		$this->load->model('customer_model');
		return $this->_transaction(function () use ($entry) { return $this->_insert($entry); }, 'Hasil analisis gagal disimpan. Silakan coba lagi.');
	}

	protected function _insert(array $entry)
	{
		$this->_reject_duplicate($entry['summary']['pdf_sha256'], $entry['lihat_url']);
		$customer_id = $this->customer_model->save_from_analysis($entry['customer']);
		$this->db->insert('skin_analyses', $entry['summary'] + array('customer_id' => $customer_id, 'store_id' => $entry['store_id'], 'kota_id' => $entry['kota_id'],
			'dibuat_oleh' => $entry['dibuat_oleh'], 'persetujuan_pada' => date('Y-m-d H:i:s'), 'dibuat_pada' => date('Y-m-d H:i:s')));
		$id = (int) $this->db->insert_id();
		$this->_insert_details($id, $entry);
		$this->customer_model->record_activity($customer_id, array('via' => 'Analisis Kulit', 'tanggal' => $entry['summary']['tanggal_pemeriksaan'], 'store_id' => $entry['store_id'],
			'kota_id' => $entry['kota_id'], 'ba_id' => $entry['dibuat_oleh'], 'nilai' => 0));
		return $id;
	}

	/** Hasil per metrik (+ foto) dan produk yang dipakai */
	protected function _insert_details($id, array $entry)
	{
		foreach ($entry['metrics'] as $key => $m) $this->db->insert('skin_analysis_results', $m + array('analysis_id' => $id, 'metrik' => $key, 'foto' => $entry['photos'][$key]));
		$rows = array();
		foreach ($entry['products'] as $produk_id => $date) $rows[] = array('analysis_id' => $id, 'produk_id' => (int) $produk_id, 'tanggal_beli' => $date);
		if ($rows) $this->db->insert_batch('skin_analysis_products', $rows);
	}

	protected function _reject_duplicate($sha, $lihat_url)
	{
		$found = $sha ? $this->db->select('id')->get_where('skin_analyses', array('pdf_sha256' => $sha))->row('id') : NULL;
		if ($found) throw new Domain_exception('Laporan PDF ini sudah pernah disimpan.', array(), array('url' => $lihat_url.$found), 409);
	}

	protected function _where_scope($scope)
	{
		if ($scope === NULL) return $this->db;
		if (isset($scope['unit'])) return $this->db->where($this->_unit_sql('a', $scope['unit']), NULL, FALSE);
		return $this->db->group_start()->where('a.dibuat_oleh', (int) $scope['user_id'])->or_where('a.kota_id', (int) $scope['kota_id'])->group_end();
	}

	/**
	 * Hapus satu pemeriksaan (hasil per metrik ikut terhapus lewat FK CASCADE); customer tetap ada.
	 * @return array customer_id, foto (path untuk dihapus pemanggil SETELAH transaksi berhasil)
	 */
	public function delete($id)
	{
		return $this->_transaction(function () use ($id) {
			$a = $this->db->select('id, customer_id')->get_where('skin_analyses', array('id' => (int) $id))->row_array();
			if ( ! $a) throw new Domain_exception('Hasil analisis tidak ditemukan.', array(), array(), 404);
			$photos = array_column($this->db->select('foto')->get_where('skin_analysis_results', array('analysis_id' => (int) $id))->result_array(), 'foto');
			$this->db->where('id', (int) $id)->delete('skin_analyses');
			return array('customer_id' => (int) $a['customer_id'], 'foto' => array_values(array_filter($photos)));
		}, 'Hasil analisis gagal dihapus. Silakan coba lagi.');
	}

	public function count_of_customer($customer_id)
	{
		return (int) $this->db->where('customer_id', (int) $customer_id)->count_all_results('skin_analyses');
	}

	/* ---------- daftar ---------- */

	/** @return array satu baris per customer: pemeriksaan TERAKHIR yang terlihat oleh $scope + jumlah pemeriksaannya */
	public function search(array $f, $scope, $offset = 0)
	{
		$this->_list_query($f, $scope)->select('a.id, a.customer_id, a.tanggal_pemeriksaan, a.usia_kulit, a.tipe_kulit, c.nama_customer, c.no_hp, s.nama_toko, u.nama_lengkap AS pembuat');
		$rows   = $this->db->order_by('a.tanggal_pemeriksaan DESC, a.id DESC')->limit(self::PER_PAGE, $offset)->get()->result_array();
		$counts = $this->_counts_per_customer(array_column($rows, 'customer_id'), $scope);
		return array_map(function ($r) use ($counts) { return $r + array('jumlah' => isset($counts[$r['customer_id']]) ? $counts[$r['customer_id']] : 1); }, $rows);
	}

	/** Jumlah customer (bukan pemeriksaan) di daftar */
	public function count(array $f, $scope)
	{
		if ($f['q'] !== '') return (int) $this->_list_query($f, $scope)->count_all_results();
		$this->db->select('COUNT(DISTINCT a.customer_id) AS n', FALSE)->from('skin_analyses a'); // tanpa pencarian: cukup hitung customer unik
		return (int) $this->_where_scope($scope)->get()->row('n');
	}

	/**
	 * Pemeriksaan terakhir (tanggal, lalu id) per customer dalam cakupan = yang tidak punya pemeriksaan lebih baru.
	 * Dibaca dari yang terbaru (idx_sa_tanggal) dan berhenti setelah satu halaman — tidak mengelompokkan semua customer.
	 */
	protected function _list_query(array $f, $scope)
	{
		$this->db->from('skin_analyses a')->join('customers c', 'c.id = a.customer_id')->join('users u', 'u.id = a.dibuat_oleh')->join('stores s', 's.id = a.store_id', 'left')
			->where('NOT EXISTS (SELECT 1 FROM skin_analyses b WHERE b.customer_id = a.customer_id AND (b.tanggal_pemeriksaan > a.tanggal_pemeriksaan '
				.'OR (b.tanggal_pemeriksaan = a.tanggal_pemeriksaan AND b.id > a.id))'.$this->_scope_sql('b', $scope).')', NULL, FALSE);
		$this->_where_scope($scope);
		if ($f['q'] === '') return $this->db;
		$hp = normalize_hp($f['q']);
		return $this->db->group_start()->like('c.nama_customer', $f['q'])->or_like('c.no_hp', strlen($hp) >= 4 ? $hp : $f['q'])->group_end();
	}

	/** @return array customer_id => jumlah pemeriksaan dalam cakupan (hanya untuk baris yang tampil) */
	protected function _counts_per_customer(array $customer_ids, $scope)
	{
		if ( ! $customer_ids) return array();
		$this->db->select('a.customer_id, COUNT(*) AS n', FALSE)->from('skin_analyses a')->where_in('a.customer_id', array_map('intval', $customer_ids))->group_by('a.customer_id');
		return array_map('intval', array_column($this->_where_scope($scope)->get()->result_array(), 'n', 'customer_id'));
	}

	/** Syarat cakupan sebagai SQL mentah untuk subquery (alias tabel $alias) */
	protected function _scope_sql($alias, $scope)
	{
		if ($scope === NULL) return '';
		if (isset($scope['unit'])) return ' AND '.$this->_unit_sql($alias, $scope['unit']);
		return ' AND ('.$alias.'.dibuat_oleh = '.(int) $scope['user_id'].' OR '.$alias.'.kota_id = '.(int) $scope['kota_id'].')';
	}

	/** Pemeriksaan yang dicatat di toko unit $unit (lapangan | pdc) */
	protected function _unit_sql($alias, $unit)
	{
		return $alias.'.store_id IN (SELECT id FROM stores WHERE unit = '.$this->db->escape($unit).')';
	}

	/* ---------- satu pemeriksaan & riwayat customer ---------- */

	/** @return array|NULL analisis + customer + results (metrik => baris) */
	public function find($id, $scope)
	{
		$this->db->select('a.*, c.nama_customer, c.no_hp, c.gender, c.tanggal_lahir, s.nama_toko, u.nama_lengkap AS pembuat')
			->from('skin_analyses a')->join('customers c', 'c.id = a.customer_id')->join('users u', 'u.id = a.dibuat_oleh')->join('stores s', 's.id = a.store_id', 'left')
			->where('a.id', (int) $id);
		$row = $this->_where_scope($scope)->get()->row_array();
		if ( ! $row) return NULL;
		$row['results'] = array_column($this->db->get_where('skin_analysis_results', array('analysis_id' => (int) $id))->result_array(), NULL, 'metrik');
		$row['produk']  = $this->products_of($id);
		return $row;
	}

	/** Produk yang dipakai pada satu pemeriksaan, pembelian terbaru dulu */
	public function products_of($id)
	{
		return $this->db->select('sp.produk_id, sp.tanggal_beli, p.kode_barang, p.nama_produk, p.satuan')->from('skin_analysis_products sp')->join('products p', 'p.id = sp.produk_id')
			->where('sp.analysis_id', (int) $id)->order_by('sp.tanggal_beli DESC, p.nama_produk')->get()->result_array();
	}

	/**
	 * Saran isian "produk yang dipakai" untuk customer lama: produk Jual aktif yang pernah dibelinya (LogBook) atau tercatat
	 * dipakai di analisis sebelumnya, dengan tanggal beli terakhir.
	 * @return array [id, nama, tanggal]
	 */
	public function product_suggestions($customer_id)
	{
		$rows = $this->db->query("SELECT p.id, p.nama_produk, MAX(x.tanggal) AS tanggal FROM (
				SELECT li.produk_id, l.tanggal FROM logbook_items li JOIN logbooks l ON l.id = li.logbook_id WHERE l.customer_id = ? AND li.jenis_item = 'Purchase'
				UNION ALL SELECT sp.produk_id, sp.tanggal_beli FROM skin_analysis_products sp JOIN skin_analyses a ON a.id = sp.analysis_id WHERE a.customer_id = ?
			) x JOIN products p ON p.id = x.produk_id AND p.jenis = 'Jual' AND p.status_aktif = 1
			GROUP BY p.id, p.nama_produk ORDER BY tanggal DESC, p.nama_produk LIMIT ".self::SUGGESTIONS, array((int) $customer_id, (int) $customer_id))->result_array();
		return array_map(function ($r) { return array('id' => (int) $r['id'], 'nama' => nama_ringkas($r['nama_produk']), 'tanggal' => $r['tanggal']); }, $rows);
	}

	/** Path foto satu metrik bila pemeriksaannya terlihat oleh $scope — query ringan untuk endpoint gambar */
	public function photo_of($id, $metrik, $scope)
	{
		$this->db->select('r.foto')->from('skin_analysis_results r')->join('skin_analyses a', 'a.id = r.analysis_id')
			->where('r.analysis_id', (int) $id)->where('r.metrik', (string) $metrik);
		return $this->_where_scope($scope)->get()->row('foto');
	}

	/** Pemeriksaan lain customer yang sama, terbaru dulu (pilihan pembanding) */
	public function others_of($customer_id, $except_id, $scope)
	{
		$this->db->select('a.id, a.tanggal_pemeriksaan, a.usia_kulit, a.tipe_kulit')->from('skin_analyses a')
			->where('a.customer_id', (int) $customer_id)->where('a.id !=', (int) $except_id);
		return $this->_where_scope($scope)->order_by('a.tanggal_pemeriksaan DESC, a.id DESC')->get()->result_array();
	}

	/** Semua pemeriksaan customer (terlama dulu) + rata-rata & status tiap metrik: array(id => analisis + results) */
	public function history($customer_id, $scope)
	{
		$this->db->select('a.*, s.nama_toko, c.nama_customer, c.no_hp, c.gender, c.tanggal_lahir')->from('skin_analyses a')
			->join('customers c', 'c.id = a.customer_id')->join('stores s', 's.id = a.store_id', 'left')->where('a.customer_id', (int) $customer_id);
		$rows = array_column($this->_where_scope($scope)->order_by('a.tanggal_pemeriksaan, a.id')->get()->result_array(), NULL, 'id');
		if ( ! $rows) return array();
		foreach ($this->_where_ids('analysis_id', array_keys($rows))->get('skin_analysis_results')->result_array() as $r) $rows[$r['analysis_id']]['results'][$r['metrik']] = $r;
		return $rows;
	}

	/**
	 * Rata-rata tiap metrik per kelompok usia dari semua hasil di aplikasi (customer bertanggal lahir) — pembanding di Data Customer.
	 * @return array kelompok (usia div AGE_GROUP_YEARS) => metrik => [rata, n]
	 */
	public function age_group_averages()
	{
		$rows = $this->db->query('SELECT FLOOR(TIMESTAMPDIFF(YEAR, c.tanggal_lahir, a.tanggal_pemeriksaan) / ?) kelompok, r.metrik,
			AVG(r.rata_rata) rata, COUNT(*) n FROM skin_analysis_results r JOIN skin_analyses a ON a.id = r.analysis_id
			JOIN customers c ON c.id = a.customer_id WHERE c.tanggal_lahir IS NOT NULL AND r.rata_rata IS NOT NULL
			GROUP BY kelompok, r.metrik', array(self::AGE_GROUP_YEARS))->result_array();
		$out = array();
		foreach ($rows as $r) $out[(int) $r['kelompok']][$r['metrik']] = array('rata' => (float) $r['rata'], 'n' => (int) $r['n']);
		return $out;
	}

	/** Tanggal pemeriksaan customer (no HP) yang terlihat oleh $scope — untuk form impor */
	public function dates_for_phone($hp, $scope)
	{
		$this->db->select('a.tanggal_pemeriksaan')->from('skin_analyses a')->join('customers c', 'c.id = a.customer_id')->where('c.no_hp', normalize_hp($hp));
		return array_column($this->_where_scope($scope)->order_by('a.tanggal_pemeriksaan DESC')->get()->result_array(), 'tanggal_pemeriksaan');
	}

	/* ---------- pembanding ---------- */

	/** Dua pemeriksaan diurutkan kronologis (tanggal, lalu id): array(sebelum, sesudah) */
	public static function chronological(array $x, array $y)
	{
		$x_first = $x['tanggal_pemeriksaan'] < $y['tanggal_pemeriksaan'] || ($x['tanggal_pemeriksaan'] === $y['tanggal_pemeriksaan'] && (int) $x['id'] < (int) $y['id']);
		return $x_first ? array($x, $y) : array($y, $x);
	}

	/**
	 * Perubahan status tiap metrik dari $before ke $after menurut LineVu.
	 * @return array('metrik' => metrik => membaik|memburuk|tetap|berubah, 'jumlah' => hitungan per hasil)
	 */
	public static function compare(array $before, array $after)
	{
		$out = array('metrik' => array(), 'jumlah' => array('membaik' => 0, 'memburuk' => 0, 'tetap' => 0, 'berubah' => 0));
		foreach (self::METRICS as $key => $def){
			if ( ! isset($before['results'][$key], $after['results'][$key])) continue;
			$v = self::verdict($before['results'][$key]['status'], $after['results'][$key]['status'], $def['skala']);
			$out['metrik'][$key] = $v;
			$out['jumlah'][$v]++;
		}
		return $out;
	}

	public static function verdict($from, $to, $scale)
	{
		if ($from === $to) return 'tetap';
		$rank = array_flip(self::SCALES['status']);
		if ($scale !== 'status' || ! isset($rank[$from], $rank[$to])) return 'berubah';
		return $rank[$to] < $rank[$from] ? 'membaik' : 'memburuk';
	}
}
