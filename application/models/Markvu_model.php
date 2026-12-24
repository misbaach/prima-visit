<?php

defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH.'libraries/Markvu_full_report.php';

/**
 * Hasil Analisis Kulit Mark-Vu Retail (migrasi 102, docs/keputusan/2026-12-24-markvu-retail.md).
 * Satu baris per QR (cfxh unik). Customer dicari/dibuat lewat nomor HP (Customer_model::save_from_analysis, identitas lama
 * tidak ditimpa); tanpa nomor HP → customer_id NULL ("Belum terhubung").
 * Cakupan ($scope dari controller): NULL = sesuai wilayah akun (MY_Model::$wilayah — TL kotanya, MR/Admin semua);
 * array('ba' => user_id) = BA: toko penugasannya + yang ia simpan sendiri.
 * Tahap 2B (migrasi 104): status 'menunggu' = tablet tidak bisa mengambil laporan → tautan saja disimpan (create_pending);
 * "Ambil ulang" melengkapi baris yang sama (complete) dengan toko & BA asalnya.
 * Tahap 3A (migrasi 106): laporan lengkap 3 sisi wajah (Markvu_full_report) disimpan di data['lengkap'] + cfxh tiap sisi di
 * markvu_check_sides (QR sisi lain dari sesi yang sama = "sudah disimpan"); hasil lama dilengkapi lewat attach_full.
 * Kolom tautan berisi laporan asli yang bisa dibuka siapa pun pemegangnya — jangan ditulis ke log, ekspor, atau pesan.
 *
 * @property Customer_model     $customer_model
 * @property Markvu_photo_model $markvu_photo_model
 * @property Skin_photo         $skin_photo
 */
class Markvu_model extends MY_Model {

	const PER_PAGE = 20;
	const VIA      = 'Analisis Kulit';
	const STATUSES = array('terhubung' => 'Terhubung', 'belum' => 'Belum terhubung', 'menunggu' => 'Menunggu data');
	const PENDING  = 'menunggu';
	const DONE     = 'lengkap';

	/**
	 * @param array $entry link (Markvu_report::parse_link), report (Markvu_report::normalize), store (id, kota_id), user_id,
	 *                     nama, customer (NULL = belum terhubung; selain itu no_hp, nama_customer, gender, tanggal_lahir), lihat_url
	 * @return int id
	 */
	public function create(array $entry)
	{
		$this->load->model(array('customer_model', 'markvu_photo_model'));
		$failed = 'Hasil analisis gagal disimpan. Silakan coba lagi.';
		return $this->_transaction(function () use ($entry) { return $this->_insert($entry); }, $failed);
	}

	protected function _insert(array $entry)
	{
		$this->_reject_duplicate(self::cfxh_of($entry), $entry['lihat_url']);
		$this->db->insert('markvu_checks', $this->_link_fields($entry) + $this->_report_fields($entry));
		$id = (int) $this->db->insert_id();
		$this->_save_full($id, $entry['report']);
		return $id;
	}

	/** Sisi wajah (laporan lengkap) + antrean foto — diunduh server setelah tersimpan (Tahap 2A) */
	protected function _save_full($id, array $report)
	{
		$full = isset($report['lengkap']) ? $report['lengkap'] : NULL;
		foreach ($full ? $full['sisi'] : array() as $sisi => $side){
			$this->db->insert('markvu_check_sides', array('check_id' => (int) $id, 'sisi' => $sisi, 'cfxh' => $side['cfxh']));
		}
		$this->markvu_photo_model->queue($id, $full ? $full['foto'] : $report['foto']);   // lengkap: foto 3 sisi menggantikan ringkasan
	}

	/** @return string[] kode QR + kode semua sisi laporan lengkap (bila ada) */
	public static function cfxh_of(array $entry)
	{
		$full = isset($entry['report']['lengkap']) ? Markvu_full_report::cfxh_list($entry['report']['lengkap']) : array();
		return array_values(array_unique(array_merge(array($entry['link']['cfxh']), $full)));
	}

	/** Kolom tautan, toko, pembuat & persetujuan — sama untuk hasil lengkap & "Menunggu data" */
	protected function _link_fields(array $entry)
	{
		$link = $entry['link'];
		return array('cfxh' => $link['cfxh'], 'jgbm' => $link['jgbm'], 'tautan' => $link['tautan'],
			'store_id' => (int) $entry['store']['id'], 'kota_id' => (int) $entry['store']['kota_id'], 'nama' => nama_besar($entry['nama']),
			'dibuat_oleh' => (int) $entry['user_id'], 'persetujuan_pada' => date('Y-m-d H:i:s'), 'dibuat_pada' => date('Y-m-d H:i:s'));
	}

	/** Kolom isi laporan + customer (lewat nomor HP) — dipakai saat simpan & saat melengkapi "Menunggu data" */
	protected function _report_fields(array $entry)
	{
		$r = $entry['report'];
		return array('customer_id' => $entry['customer'] ? $this->_customer($entry) : NULL, 'status' => self::DONE,
			'tanggal_pemeriksaan' => $r['tanggal'], 'nomor_cek' => $r['nomor_cek'], 'nama' => nama_besar($entry['nama']),
			'data' => self::_json($r), 'lengkap_pada' => isset($r['lengkap']) ? date('Y-m-d H:i:s') : NULL) + self::_main($r);
	}

	/** Kolom ringkasan (daftar, grafik profil): sisi depan bila laporan lengkap memuatnya (Tahap 3B) */
	protected static function _main(array $report)
	{
		$main = Markvu_full_report::main($report);
		return array('masalah_utama' => $main['masalah_utama'] !== '' ? $main['masalah_utama'] : NULL) + $main;
	}

	protected static function _json(array $data)
	{
		return json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
	}

	/**
	 * Tautan saja (Tahap 2B): laporan belum bisa diambil tablet. @param array $entry link, store, user_id, nama, lihat_url
	 * @return int id
	 */
	public function create_pending(array $entry)
	{
		$this->_reject_duplicate(array($entry['link']['cfxh']), $entry['lihat_url']);
		$this->db->insert('markvu_checks', $this->_link_fields($entry) + array('status' => self::PENDING));
		return (int) $this->db->insert_id();
	}

	/**
	 * Lengkapi hasil "Menunggu data" (Ambil ulang) — toko, kota & BA tetap dari saat tautan disimpan.
	 * @param array $entry seperti create (store & user_id diabaikan) @return int id
	 */
	public function complete($id, array $entry)
	{
		$this->load->model(array('customer_model', 'markvu_photo_model'));
		$failed = 'Hasil analisis gagal disimpan. Silakan coba lagi.';
		return $this->_transaction(function () use ($id, $entry) { return $this->_complete($id, $entry); }, $failed);
	}

	protected function _complete($id, array $entry)
	{
		$row = $this->db->query('SELECT * FROM markvu_checks WHERE id = ? FOR UPDATE', array((int) $id))->row_array();
		if ( ! $row || $row['status'] !== self::PENDING) throw new Domain_exception('QR ini sudah pernah disimpan.', array(), array(), 409);
		$this->_reject_duplicate(self::cfxh_of($entry), $entry['lihat_url'], $id);
		$entry = array('store' => array('id' => $row['store_id'], 'kota_id' => $row['kota_id']), 'user_id' => $row['dibuat_oleh']) + $entry;
		$this->db->where('id', (int) $id)->update('markvu_checks', $this->_report_fields($entry));
		$this->_save_full($id, $entry['report']);
		return (int) $id;
	}

	/**
	 * Lengkapi laporan hasil lama (Tahap 3A): data 3 sisi (Markvu_full_report::read) ditambahkan ke hasil yang sama; ringkasan,
	 * customer & foto lama tetap, foto baru diantrekan (yang sudah ada dilewati). @return int id
	 */
	public function attach_full($id, array $full, $lihat_url)
	{
		$this->load->model('markvu_photo_model');
		$failed = 'Laporan lengkap gagal disimpan. Silakan coba lagi.';
		return $this->_transaction(function () use ($id, $full, $lihat_url) {
			return $this->_attach_full($id, $full, $lihat_url);
		}, $failed);
	}

	protected function _attach_full($id, array $full, $lihat_url)
	{
		$row = $this->db->query('SELECT * FROM markvu_checks WHERE id = ? FOR UPDATE', array((int) $id))->row_array();
		$open = $row && $row['status'] === self::DONE && ! $row['lengkap_pada'];
		if ( ! $open) throw new Domain_exception('Laporan lengkap hasil ini sudah tersimpan.', array(), array(), 409);
		$this->_reject_duplicate(Markvu_full_report::cfxh_list($full), $lihat_url, $id);
		$data = array('lengkap' => $full) + (json_decode((string) $row['data'], TRUE) ?: array());
		$this->db->where('id', (int) $id)->update('markvu_checks', array('data' => self::_json($data),
			'lengkap_pada' => date('Y-m-d H:i:s')) + self::_main($data));
		$this->_save_full($id, array('lengkap' => $full));
		return (int) $id;
	}

	/** Customer lama (identitas tidak ditimpa) atau baru (bergabung lewat Analisis Kulit di toko ini) */
	protected function _customer(array $entry)
	{
		$id = $this->customer_model->save_from_analysis($entry['customer'] + array('tipe_kulit' => NULL, 'isi_kosong' => TRUE));
		$store = $entry['store'];
		$this->customer_model->record_activity($id, array('via' => self::VIA, 'tanggal' => $entry['report']['tanggal'],
			'store_id' => (int) $store['id'], 'kota_id' => (int) $store['kota_id'], 'ba_id' => (int) $entry['user_id'], 'nilai' => 0));
		return $id;
	}

	/** @param string[] $cfxh kode QR (+ sisi lain) @param int $except hasil yang sedang dilengkapi */
	protected function _reject_duplicate(array $cfxh, $lihat_url, $except = 0)
	{
		$found = $this->saved($cfxh, $except);
		if ($found) throw new Domain_exception('QR ini sudah pernah disimpan.', array(), array('url' => $lihat_url.$found['id']), 409);
	}

	/**
	 * Hasil lain yang sudah menyimpan salah satu kode ini — sebagai QR-nya atau sebagai sisi laporan lengkap (pratinjau: peringatan
	 * "sudah disimpan" / Ambil ulang). @param string[] $cfxh @return array|NULL id, status
	 */
	public function saved(array $cfxh, $except = 0)
	{
		$sql = 'SELECT id, status FROM markvu_checks WHERE id <> ? AND (cfxh IN ? OR id IN (SELECT check_id FROM markvu_check_sides'
			.' WHERE cfxh IN ?)) ORDER BY id LIMIT 1';
		$row = $this->db->query($sql, array((int) $except, $cfxh, $cfxh))->row_array();
		return $row ? array('id' => (int) $row['id'], 'status' => $row['status']) : NULL;
	}

	/* ---------- daftar ---------- */

	/** @param array $f q (nama / kode / nomor HP), status ('' | terhubung | belum) */
	public function search(array $f, $scope, $offset = 0)
	{
		$this->_list_query($f, $scope)->select('m.id, m.customer_id, m.status, m.tanggal_pemeriksaan, m.dibuat_pada, m.skor, m.usia_kulit, '
			.'m.masalah_utama, m.nama, c.nama_customer, c.kode, s.nama_toko, ci.nama_kota, u.nama_lengkap AS pembuat');
		// "Menunggu data" belum bertanggal cek → diurutkan menurut tanggal disimpan
		$this->db->order_by('COALESCE(m.tanggal_pemeriksaan, DATE(m.dibuat_pada)) DESC, m.id DESC', '', FALSE);
		return $this->db->limit(self::PER_PAGE, (int) $offset)->get()->result_array();
	}

	public function count(array $f, $scope)
	{
		return (int) $this->_list_query($f, $scope)->count_all_results();
	}

	protected function _list_query(array $f, $scope)
	{
		$this->_base()->where_kota('m.kota_id');
		$this->_where_ba($scope);
		if ($f['status'] === 'menunggu') $this->db->where('m.status', self::PENDING);
		elseif ($f['status'] === 'belum') $this->db->where('m.customer_id IS NULL', NULL, FALSE)->where('m.status', self::DONE);
		elseif ($f['status'] === 'terhubung') $this->db->where('m.customer_id IS NOT NULL', NULL, FALSE);
		if ($f['q'] === '') return $this->db;
		$hp = normalize_hp($f['q']);
		return $this->db->group_start()->like('m.nama', $f['q'])->or_like('c.nama_customer', $f['q'])->or_like('c.kode', $f['q'])
			->or_like('c.no_hp', strlen($hp) >= 4 ? $hp : $f['q'])->group_end();
	}

	protected function _base()
	{
		$this->db->from('markvu_checks m')->join('customers c', 'c.id = m.customer_id', 'left')->join('stores s', 's.id = m.store_id')
			->join('cities ci', 'ci.id = m.kota_id')->join('users u', 'u.id = m.dibuat_oleh');
		return $this;
	}

	/** BA: toko penugasannya (store_ba) + hasil yang ia simpan sendiri */
	protected function _where_ba($scope)
	{
		if ( ! isset($scope['ba'])) return;
		$ba = (int) $scope['ba'];
		$this->db->where("(m.store_id IN (SELECT store_id FROM store_ba WHERE user_id = $ba) OR m.dibuat_oleh = $ba)", NULL, FALSE);
	}

	/* ---------- satu hasil ---------- */

	/** @return array|NULL hasil + customer + toko + pembuat; data = ringkasan laporan (array) */
	public function find($id, $scope)
	{
		$this->_base()->where_kota('m.kota_id');
		$this->_where_ba($scope);
		$row = $this->db->select('m.*, c.nama_customer, c.kode, c.no_hp, c.gender, c.tanggal_lahir, s.nama_toko, ci.nama_kota, '
				.'u.nama_lengkap AS pembuat')
			->where('m.id', (int) $id)->get()->row_array();
		if ( ! $row) return NULL;
		$row['data'] = json_decode((string) $row['data'], TRUE) ?: array();   // "Menunggu data": NULL
		return $row;
	}

	/** Hasil yang sudah terhubung ke customer — terbuka bagi semua pemegang customer.view (tanpa batas wilayah/toko) */
	public function find_linked($id)
	{
		return self::within(NULL, function () use ($id) {
			$row = $this->find($id, NULL);
			return $row && $row['customer_id'] ? $row : NULL;
		});
	}

	/** @return array hasil Mark-Vu satu customer, terlama dulu (tab Analisis kulit profil — semua peran) */
	public function for_customer($customer_id)
	{
		return $this->db->select('m.id, m.tanggal_pemeriksaan, m.skor, m.usia_kulit, m.masalah_utama, s.nama_toko, ci.nama_kota')
			->from('markvu_checks m')->join('stores s', 's.id = m.store_id')->join('cities ci', 'ci.id = m.kota_id')
			->where('m.customer_id', (int) $customer_id)->order_by('m.tanggal_pemeriksaan, m.id')->get()->result_array();
	}

	/**
	 * Hubungkan hasil "Belum terhubung" ke customer lama (nomor HP) atau customer baru — seperti saat simpan: identitas lama tidak
	 * ditimpa, customer baru bergabung lewat Analisis Kulit di toko tempat cek. Baris dikunci agar dua orang tidak menghubungkan
	 * bersamaan. @param array $customer no_hp, nama_customer, gender, tanggal_lahir @return int customer_id
	 */
	public function link($id, array $customer)
	{
		$this->load->model('customer_model');
		$failed = 'Hasil gagal dihubungkan. Silakan coba lagi.';
		return $this->_transaction(function () use ($id, $customer) { return $this->_link($id, $customer); }, $failed);
	}

	protected function _link($id, array $customer)
	{
		$row = $this->db->query('SELECT * FROM markvu_checks WHERE id = ? FOR UPDATE', array((int) $id))->row_array();
		if ( ! $row) throw new Domain_exception('Hasil tidak ditemukan — mungkin sudah dihapus.', array(), array(), 404);
		if ($row['customer_id']) throw new Domain_exception('Hasil ini sudah terhubung ke customer.', array(), array(), 409);
		$wait = 'Ambil ulang laporannya dulu, baru hubungkan ke customer.';
		if ($row['status'] === self::PENDING) throw new Domain_exception($wait, array(), array(), 409);
		$customer_id = $this->_customer(array('customer' => $customer, 'report' => array('tanggal' => $row['tanggal_pemeriksaan']),
			'store' => array('id' => $row['store_id'], 'kota_id' => $row['kota_id']), 'user_id' => $row['dibuat_oleh']));
		$this->db->where('id', (int) $id)->update('markvu_checks', array('customer_id' => $customer_id,
			'nama' => nama_besar($customer['nama_customer'])));
		return $customer_id;
	}

	/** Hapus satu hasil (Admin) beserta salinan fotonya (baris foto ikut lewat FK CASCADE); customer tetap. @return bool */
	public function delete($id)
	{
		$this->load->model('markvu_photo_model');
		$this->load->library('skin_photo');
		$paths = $this->markvu_photo_model->paths($id);
		$this->db->where('id', (int) $id)->delete('markvu_checks');
		if ($this->db->affected_rows() === 0) return FALSE;
		array_map(array($this->skin_photo, 'delete'), $paths);   // berkas dihapus SETELAH barisnya terhapus
		return TRUE;
	}
}
