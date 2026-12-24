<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * @property Logbook_model $logbook_model
 * @property Area_model    $area_model
 * @property Jubelio_order_model $jubelio_order_model
 */
class Customer_model extends MY_Model {

	const GENDERS    = array('Perempuan', 'Laki-laki');
	const SKIN_TYPES = array('Normal', 'Kering', 'Berminyak', 'Kombinasi', 'Sensitif');
	const SKIN_NEEDS = array('Jerawat', 'Bekas jerawat', 'Mencerahkan', 'Kulit kusam', 'Flek hitam', 'Melembapkan',
		'Minyak berlebih', 'Pori-pori besar', 'Anti-aging', 'Kemerahan / sensitif', 'Perlindungan UV');
	const HISTORY_SIZE = 5;
	const TOP_PRODUCTS = 5;
	const INACTIVE_DAYS = 90;   // status "Tidak aktif" bila tidak datang lebih dari sekian hari
	const STATUSES = array('baru' => 'Baru', 'aktif' => 'Aktif', 'tidak_aktif' => 'Tidak aktif');
	const PER_PAGE = 20;
	/** Asal aktivitas yang menambah kunjungan & belanja per toko (customer_toko): LogBook toko lapangan, transaksi POS Jubelio (069) */
	const COUNTED_VIA = array('LogBook', 'Jubelio');
	/** Asal yang menambah angka retail di customers (kunjungan, total_belanja); belanja PDC dari customer_toko (migrasi 070) */
	const RETAIL_COUNTED_VIA = 'LogBook';
	const VIA_MANUAL = 'Input manual';   // Tambah customer (migrasi 087)
	/** Nama customer POS Jubelio yang belum diketahui namanya (migrasi 069) — dianggap kosong saat data dilengkapi */
	const NAMA_SEMENTARA = 'PELANGGAN PDC';
	/** Identitas yang tidak ditimpa impor LineVu Primaderma Center (migrasi 082): hanya diisi bila kosong; ubah lewat Admin */
	const IDENTITY = array('nama_customer', 'gender', 'tanggal_lahir');
	/** Kode customer yang bergabung di Primaderma Center (keputusan 11 Des 2026: SDA-PDC-000001, tidak dari kode kota) */
	const PDC_CODE_PREFIX = 'SDA-PDC';
	/** Angka PDC per customer (alias c) dari customer_toko toko Primaderma Center; %s = ekspresi agregat */
	const PDC_SUM_SQL = "(SELECT %s FROM customer_toko pc JOIN stores ps ON ps.id = pc.store_id AND ps.unit = 'pdc'
		WHERE pc.customer_id = c.id)";

	/**
	 * @return array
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

	protected static function _text(array $input, $key)
	{
		return isset($input[$key]) && trim((string) $input[$key]) !== '' ? trim((string) $input[$key]) : NULL;
	}

	public static function age($tanggal_lahir)
	{
		if ( ! $tanggal_lahir) return NULL;
		return (int) date_diff(date_create($tanggal_lahir), date_create('today'))->y;
	}

	/**
	 * @param array $entry no_hp, nama_customer, profile (lihat profile())
	 * @return int
	 */
	public function save_from_logbook(array $entry)
	{
		$hp  = normalize_hp($entry['no_hp']);
		$row = array('nama_customer' => nama_besar($entry['nama_customer'])) + $entry['profile'];
		$this->_where_hp($hp)->select('id');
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

	/**
	 * Customer dari form analisis kulit: dicari lewat no HP; hanya kolom yang diisi yang diperbarui
	 * (alamat, kebutuhan kulit, dll. dari LogBook tidak tertimpa kosong).
	 * @param array $entry no_hp, nama_customer, gender, tanggal_lahir, tipe_kulit,
	 *                     isi_kosong (TRUE = IDENTITY customer lama hanya diisi bila kosong)
	 * @return int
	 */
	public function save_from_analysis(array $entry)
	{
		$hp  = normalize_hp($entry['no_hp']);
		$row = array_filter(array('nama_customer' => nama_besar($entry['nama_customer']), 'gender' => $entry['gender'],
			'tanggal_lahir' => $entry['tanggal_lahir'], 'tipe_kulit' => $entry['tipe_kulit']), function ($v) { return $v !== NULL && $v !== ''; });
		$this->_where_hp($hp)->select('id, '.implode(', ', self::IDENTITY));
		$existing = $this->_get_for_update('customers');
		if ($existing){
			$set = empty($entry['isi_kosong']) ? $row : $this->_fill_blank_identity($existing, $row);
			if ($set) $this->db->where('id', $existing['id'])->update('customers', $set);
			return (int) $existing['id'];
		}
		$this->db->insert('customers', $row + array('no_hp' => $hp, 'dibuat_pada' => date('Y-m-d H:i:s')));
		return (int) $this->db->insert_id();
	}

	/** Kolom IDENTITY hanya bila masih kosong (nama sementara POS dianggap kosong); kolom lain (tipe kulit) tetap diperbarui */
	protected function _fill_blank_identity(array $existing, array $row)
	{
		return array_filter($row, function ($col) use ($existing) {
			return ! in_array($col, self::IDENTITY, TRUE) || in_array((string) $existing[$col], array('', self::NAMA_SEMENTARA), TRUE);
		}, ARRAY_FILTER_USE_KEY);
	}

	/**
	 * Customer dari pembeli POS Primaderma Center (sinkron Jubelio, migrasi 069): dicari lewat no HP (1 nomor = 1 customer);
	 * customer lama hanya diisi kolom yang masih kosong (C4) — data dari LogBook / Admin tidak pernah tertimpa.
	 * @param array $c no_hp (08…, sudah valid), nama_customer, gender, tanggal_lahir (opsional)
	 * @return array id, baru (bool)
	 */
	public function save_from_jubelio(array $c)
	{
		$data = array_intersect_key($c, array_flip(array('nama_customer', 'gender', 'tanggal_lahir')));
		$this->_where_hp($c['no_hp'])->select('id, nama_customer, gender, tanggal_lahir');
		$existing = $this->_get_for_update('customers');
		if ( ! $existing){
			$row = $data + array('nama_customer' => self::NAMA_SEMENTARA, 'no_hp' => $c['no_hp'], 'dibuat_pada' => date('Y-m-d H:i:s'));
			$this->db->insert('customers', $row);
			return array('id' => (int) $this->db->insert_id(), 'baru' => TRUE);
		}
		$empty = array_filter($data, function ($v, $k) use ($existing) { return (string) $existing[$k] === ''; }, ARRAY_FILTER_USE_BOTH);
		if ($empty) $this->db->where('id', $existing['id'])->update('customers', $empty);
		return array('id' => (int) $existing['id'], 'baru' => FALSE);
	}

	/**
	 * Customer baru dari form Tambah customer (keputusan 20 Des 2026 — mis. cek kulit di Primaderma Center tanpa belanja):
	 * asal bergabung "Input manual" di toko Primaderma Center (kode SDA-PDC-…), BA = penambah. Nomor yang sudah terdaftar
	 * (nomor utama atau nomor lain hasil gabung) ditolak dengan nama & kode pemiliknya.
	 * @param array $p nama_customer, no_hp, gender, tanggal_lahir, tipe_kulit, alamat, kecamatan_kode
	 * @param array $store toko Primaderma Center (id, kota_id)
	 * @return int id customer
	 */
	public function create_manual(array $p, array $store, $user_id)
	{
		$hp = normalize_hp($p['no_hp']);
		return $this->_transaction(function () use ($p, $hp, $store, $user_id) {
			$this->_reject_registered($hp);
			$this->db->insert('customers', $this->_manual_row($p, $hp));
			$id = (int) $this->db->insert_id();
			$this->record_activity($id, array('via' => self::VIA_MANUAL, 'tanggal' => date('Y-m-d'), 'store_id' => (int) $store['id'],
				'kota_id' => (int) $store['kota_id'], 'ba_id' => (int) $user_id, 'nilai' => 0));
			return $id;
		}, 'Customer gagal disimpan. Silakan coba lagi.');
	}

	/** Dalam transaksi: kunci baris nomor ini (bila ada) lalu tolak bila sudah dipakai customer lain */
	protected function _reject_registered($hp)
	{
		$this->_where_hp($hp)->select('nama_customer, kode');
		$owner = $this->_get_for_update('customers');
		if ( ! $owner) return;
		$msg = 'Nomor ini sudah terdaftar atas nama '.$owner['nama_customer'].($owner['kode'] ? ' ('.$owner['kode'].')' : '').'.';
		throw new Domain_exception($msg, array('no_hp' => $msg));
	}

	protected function _manual_row(array $p, $hp)
	{
		$skin = isset($p['tipe_kulit']) && in_array($p['tipe_kulit'], self::SKIN_TYPES, TRUE) ? $p['tipe_kulit'] : NULL;
		return array('nama_customer' => nama_besar($p['nama_customer']), 'no_hp' => $hp, 'gender' => self::_text($p, 'gender'),
			'tanggal_lahir' => self::_text($p, 'tanggal_lahir'), 'tipe_kulit' => $skin, 'alamat' => self::_text($p, 'alamat'),
			'kecamatan_kode' => self::_text($p, 'kecamatan_kode'), 'dibuat_pada' => date('Y-m-d H:i:s'));
	}

	/**
	 * Profil customer lama yang dikunci di form LogBook (fitur 6, migrasi 050): hanya kolom yang sudah terisi — nama, gender,
	 * tanggal lahir, detail alamat, wilayah (provinsi / kabupaten / kecamatan). Customer baru → array kosong.
	 * @return array nama field form => nilai tersimpan
	 */
	public function locked_input($hp)
	{
		$this->_where_hp(normalize_hp($hp))->select('nama_customer, gender, tanggal_lahir, alamat, kecamatan_kode');
		$c = $this->db->get('customers')->row_array();
		if ( ! $c) return array();
		$this->load->model('area_model');
		$area = $c['kecamatan_kode'] ? $this->area_model->district($c['kecamatan_kode']) : NULL;
		$filled = array_filter(array_diff_key($c, array('kecamatan_kode' => 1)), function ($v) { return $v !== NULL && $v !== ''; });
		return $filled + ($area ? array_intersect_key($area, array_flip(array('provinsi_kode', 'kabupaten_kode', 'kecamatan_kode'))) : array());
	}

	/**
	 * Perbaikan data customer oleh Admin (izin customer.edit): nama & no HP ikut diperbarui di LogBook-nya (salinan identitas);
	 * alamat di LogBook lama tetap seperti saat dicatat.
	 * @param array $p nama_customer, no_hp, gender, tanggal_lahir, alamat, kecamatan_kode
	 */
	public function update_profile($id, array $p)
	{
		$hp = normalize_hp($p['no_hp']);
		$taken = 'Nomor HP ini sudah dipakai customer lain.';
		if ($this->_hp_taken($hp, $id)) throw new Domain_exception($taken, array('no_hp' => $taken));
		$row = array('nama_customer' => nama_besar($p['nama_customer']), 'no_hp' => $hp, 'gender' => self::_text($p, 'gender'), 'tanggal_lahir' => self::_text($p, 'tanggal_lahir'),
			'alamat' => self::_text($p, 'alamat'), 'kecamatan_kode' => self::_text($p, 'kecamatan_kode'));
		$this->_transaction(function () use ($id, $row) {
			// nomor lain yang dijadikan nomor utama tidak lagi tercatat sebagai nomor lain
			$this->db->where(array('no_hp' => $row['no_hp'], 'customer_id' => (int) $id))->delete('customer_phones');
			$this->db->where('id', (int) $id)->update('customers', $row);
			$this->db->where('customer_id', (int) $id)->update('logbooks', array('nama_customer' => $row['nama_customer'], 'no_hp' => $row['no_hp']));
		}, 'Gagal menyimpan data customer.');
	}

	/* ---------- asal bergabung & aktivitas (migrasi 032) ---------- */

	/**
	 * Dipanggil dalam transaksi setelah save_from_* (baris customer sudah terkunci): customer yang belum punya kode
	 * mendapat kode & asal bergabung (sekali, tidak berubah), lalu ringkasan aktivitasnya diperbarui.
	 * @param array $event via (LogBook | Analisis Kulit | Jubelio), tanggal, store_id (bisa NULL), kota_id (bila tanpa toko), ba_id,
	 *                     nilai (belanja). Kunjungan & belanja di customers hanya dari LogBook (angka retail); POS PDC per toko.
	 */
	public function record_activity($customer_id, array $event)
	{
		$kode = $this->db->select('kode')->get_where('customers', array('id' => (int) $customer_id))->row('kode');
		if ( ! $kode) $this->_join($customer_id, $event);
		$this->_record_last($customer_id, $event);
		$this->_record_store($customer_id, $event);
	}

	/**
	 * Kebalikan record_activity LogBook (Edit LogBook Admin): kunjungan −1 & belanja −nilai di customers dan customer_toko,
	 * tidak pernah di bawah 0. Tanggal pertama/terakhir datang tidak dihitung mundur.
	 */
	public function undo_logbook_activity($customer_id, $store_id, $nilai)
	{
		$n = (int) round($nilai);
		foreach (array('customers' => array('id' => (int) $customer_id),
			'customer_toko' => array('customer_id' => (int) $customer_id, 'store_id' => (int) $store_id)) as $table => $where){
			$this->db->set('kunjungan', 'IF(kunjungan > 0, kunjungan - 1, 0)', FALSE)
				->set('total_belanja', "IF(total_belanja > $n, total_belanja - $n, 0)", FALSE)->where($where)->update($table);
		}
	}

	/** Terakhir datang & tokonya (unit mana pun, migrasi 071); aktivitas yang lebih lama (riwayat Jubelio mundur) tidak mengganti toko */
	protected function _record_last($customer_id, array $event)
	{
		$date  = $this->db->escape($event['tanggal']);
		$store = (int) $event['store_id'];
		$newer = "COALESCE(terakhir_datang, $date) <= $date";
		if ($store){
			$this->db->set('terakhir_store_id', "IF($newer, $store, terakhir_store_id)", FALSE)
				->set('terakhir_kota_id', "IF($newer, (SELECT kota_id FROM stores WHERE id = $store), terakhir_kota_id)", FALSE);
		}
		$this->db->set('terakhir_datang', "GREATEST(COALESCE(terakhir_datang, $date), $date)", FALSE);
		if ($event['via'] === self::RETAIL_COUNTED_VIA){
			$this->db->set('kunjungan', 'kunjungan + 1', FALSE)
				->set('total_belanja', 'total_belanja + '.(int) round($event['nilai']), FALSE);
		}
		$this->db->where('id', (int) $customer_id)->update('customers');
	}

	/** Ringkasan per toko yang pernah didatangi (migrasi 034): kunjungan & belanja dari LogBook / POS Jubelio; analisis kulit: tanggal */
	protected function _record_store($customer_id, array $event)
	{
		if ( ! $event['store_id']) return;
		$logbook = in_array($event['via'], self::COUNTED_VIA, TRUE);
		$this->db->query('INSERT INTO customer_toko (customer_id, store_id, kota_id, kunjungan, total_belanja, pertama_datang, terakhir_datang)
			SELECT ?, id, kota_id, ?, ?, ?, ? FROM stores WHERE id = ? ON DUPLICATE KEY UPDATE kunjungan = kunjungan + VALUES(kunjungan), total_belanja = total_belanja + VALUES(total_belanja),
			pertama_datang = LEAST(pertama_datang, VALUES(pertama_datang)), terakhir_datang = GREATEST(terakhir_datang, VALUES(terakhir_datang))',
			array((int) $customer_id, (int) $logbook, $logbook ? (int) round($event['nilai']) : 0, $event['tanggal'], $event['tanggal'], (int) $event['store_id']));
	}

	protected function _join($customer_id, array $event)
	{
		$place = $this->_place($event['store_id'], $event['kota_id']);
		$nomor = $this->_next_number($event['store_id'] ? 'toko:'.(int) $event['store_id'] : 'kota:'.(int) $place['kota_id']);
		$this->db->where('id', (int) $customer_id)->update('customers', array(
			'kode' => $place['prefix'].'-'.str_pad($nomor, 6, '0', STR_PAD_LEFT), 'nomor' => $nomor, 'bergabung_pada' => $event['tanggal'], 'bergabung_via' => $event['via'],
			'bergabung_store_id' => $event['store_id'] ?: NULL, 'bergabung_kota_id' => $place['kota_id'] ?: NULL, 'bergabung_ba_id' => $event['ba_id'] ?: NULL,
		));
	}

	/** @return array prefix (KOTA-KODETOKO, KOTA-UMUM, atau SDA-PDC untuk toko Primaderma Center), kota_id */
	protected function _place($store_id, $kota_id)
	{
		$this->db->select('kode, kota_id, unit');
		$store = $store_id ? $this->db->get_where('stores', array('id' => (int) $store_id))->row_array() : NULL;
		$kota  = $store ? (int) $store['kota_id'] : (int) $kota_id;
		if ($store && $store['unit'] === self::UNIT_PDC) return array('prefix' => self::PDC_CODE_PREFIX, 'kota_id' => $kota);
		$city  = $kota ? $this->db->select('kode_kota')->get_where('cities', array('id' => $kota))->row('kode_kota') : NULL;
		return array('prefix' => self::code_part($city, 'PF').'-'.($store ? self::code_part($store['kode'], 'TOKO') : 'UMUM'), 'kota_id' => $kota);
	}

	/** Bagian kode: huruf besar & angka saja, maks. 10 karakter (sama dengan migrasi 032) */
	public static function code_part($text, $fallback)
	{
		$part = substr(strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) $text)), 0, 10);
		return $part !== '' ? $part : $fallback;
	}

	/** Nomor berikutnya per toko/kota; baris customer_urut terkunci sampai transaksi selesai (customer baru di toko yang sama antre) */
	protected function _next_number($key)
	{
		$this->db->query('INSERT INTO customer_urut (kunci, terakhir) VALUES (?, 1) ON DUPLICATE KEY UPDATE terakhir = LAST_INSERT_ID(terakhir + 1)', array($key));
		return $this->db->affected_rows() === 1 ? 1 : (int) $this->db->insert_id();
	}

	/* ---------- menu Data Customer ---------- */

	/**
	 * Semua customer se-Indonesia untuk semua role (customer bisa belanja lintas kota).
	 * @param array $f q (nama / HP / kode), kota & toko (bergabung atau pernah datang), status (baru | aktif | tidak_aktif), dari, sampai (tanggal bergabung), limit, offset
	 */
	public function search(array $f)
	{
		$f  += array('limit' => self::PER_PAGE, 'offset' => 0);
		$ids = array_column($this->_list_query($f)->select('c.id')->order_by('c.terakhir_datang DESC, c.id DESC')->limit($f['limit'], $f['offset'])->get()->result_array(), 'id');
		if ( ! $ids) return array();
		$rows = array_column($this->_display_query()->where_in('c.id', array_map('intval', $ids))->get()->result_array(), NULL, 'id');
		$toko = $this->_store_counts($ids);
		return array_values(array_map(function ($id) use ($rows, $toko) {
			return $rows[$id] + array('status' => self::status_of($rows[$id]), 'n_toko' => isset($toko[$id]) ? (int) $toko[$id] : 0);
		}, $ids));
	}

	/** customer_id => jumlah toko yang pernah didatangi, hanya untuk baris yang tampil */
	protected function _store_counts(array $ids)
	{
		$this->db->select('ct.customer_id, COUNT(*) AS n', FALSE)->from('customer_toko ct');
		$this->db->where_in('ct.customer_id', array_map('intval', $ids))->group_by('ct.customer_id');
		return array_column($this->db->get()->result_array(), 'n', 'customer_id');
	}

	/** customer_id => "Toko A (Kota); Toko B (Kota)" — untuk ekspor, kunjungan terbanyak dulu */
	public function store_names(array $ids)
	{
		if ( ! $ids) return array();
		$order = 'ORDER BY ct.kunjungan DESC, ct.terakhir_datang DESC';
		$this->db->select("ct.customer_id, GROUP_CONCAT(CONCAT(s.nama_toko, ' (', k.nama_kota, ')') $order SEPARATOR '; ') AS toko", FALSE)
			->from('customer_toko ct')->join('stores s', 's.id = ct.store_id')->join('cities k', 'k.id = ct.kota_id');
		$this->db->where_in('ct.customer_id', array_map('intval', $ids))->group_by('ct.customer_id');
		$rows = $this->db->get()->result_array();
		return array_column($rows, 'toko', 'customer_id');
	}

	/** Kolom tampilan + nama toko/kota/BA + angka PDC — hanya untuk baris yang tampil (filter & hitungan cukup membaca customers) */
	protected function _display_query()
	{
		$pdc = sprintf(self::PDC_SUM_SQL, 'COALESCE(SUM(pc.kunjungan), 0)').' AS pdc_kunjungan, '
			.sprintf(self::PDC_SUM_SQL, 'COALESCE(SUM(pc.total_belanja), 0)').' AS pdc_belanja';
		return $this->db->select('c.*, bs.nama_toko AS toko_bergabung, bk.nama_kota AS kota_bergabung, ts.nama_toko AS toko_terakhir, '
			.'ba.nama_lengkap AS ba_bergabung, '.$pdc, FALSE)
			->from('customers c')->join('stores bs', 'bs.id = c.bergabung_store_id', 'left')->join('cities bk', 'bk.id = c.bergabung_kota_id', 'left')
			->join('stores ts', 'ts.id = c.terakhir_store_id', 'left')->join('users ba', 'ba.id = c.bergabung_ba_id', 'left');
	}

	public function search_count(array $f)
	{
		return $this->_list_query($f)->count_all_results();
	}

	/** @return array total, baru, aktif, tidak_aktif — sesuai filter selain status */
	public function status_counts(array $f)
	{
		$month = $this->db->escape(date('Y-m-01'));
		$cut   = $this->db->escape(self::active_since());
		$row   = $this->_list_query(array('status' => '') + $f)->select("COUNT(*) total, SUM(c.bergabung_pada >= $month) baru,
			SUM(c.bergabung_pada < $month AND c.terakhir_datang >= $cut) aktif", FALSE)->get()->row_array();
		return array_map('intval', $row) + array('tidak_aktif' => (int) $row['total'] - (int) $row['baru'] - (int) $row['aktif']);
	}

	/** Baru = bergabung bulan ini; Aktif = datang dalam INACTIVE_DAYS hari terakhir; selain itu Tidak aktif */
	public static function status_of(array $c)
	{
		if ($c['bergabung_pada'] >= date('Y-m-01')) return self::STATUSES['baru'];
		return $c['terakhir_datang'] >= self::active_since() ? self::STATUSES['aktif'] : self::STATUSES['tidak_aktif'];
	}

	public static function active_since()
	{
		return date('Y-m-d', strtotime('-'.self::INACTIVE_DAYS.' days'));
	}

	protected function _list_query(array $f)
	{
		$this->db->from('customers c');
		$this->_filter_place($f);
		if ( ! empty($f['dari'])) $this->db->where('c.bergabung_pada >=', $f['dari']);
		if ( ! empty($f['sampai'])) $this->db->where('c.bergabung_pada <=', $f['sampai']);
		$this->_filter_status(isset($f['status']) ? $f['status'] : '');
		return isset($f['q']) && $f['q'] !== '' ? $this->filter_keyword($f['q']) : $this->db;
	}

	/** Toko / kota: customer yang bergabung di sana ATAU pernah datang ke sana (customer_toko) */
	protected function _filter_place(array $f)
	{
		$toko = empty($f['toko']) ? 0 : (int) $f['toko'];
		$kota = empty($f['kota']) ? 0 : (int) $f['kota'];
		if ($toko) $this->db->where("(c.bergabung_store_id = $toko OR c.id IN (SELECT customer_id FROM customer_toko WHERE store_id = $toko))", NULL, FALSE);
		if ($kota) $this->db->where("(c.bergabung_kota_id = $kota OR c.id IN (SELECT customer_id FROM customer_toko WHERE kota_id = $kota))", NULL, FALSE);
		if (isset($f['kota_in']) && is_array($f['kota_in'])) $this->_filter_region($f['kota_in']);
	}

	/** Batas wilayah ekspor TL: bergabung di salah satu kotanya ATAU pernah datang ke tokonya; tanpa kota = tidak ada data */
	protected function _filter_region(array $kota_ids)
	{
		$in = $kota_ids ? implode(',', array_map('intval', $kota_ids)) : '0';
		$this->db->where("(c.bergabung_kota_id IN ($in) OR c.id IN (SELECT customer_id FROM customer_toko WHERE kota_id IN ($in)))", NULL, FALSE);
	}

	protected function _filter_status($status)
	{
		$month = date('Y-m-01');
		if ($status === 'baru') $this->db->where('c.bergabung_pada >=', $month);
		if ($status === 'aktif') $this->db->where('c.bergabung_pada <', $month)->where('c.terakhir_datang >=', self::active_since());
		if ($status === 'tidak_aktif') $this->db->where('c.bergabung_pada <', $month)->where('c.terakhir_datang <', self::active_since());
	}

	/** Nomor HP dipakai customer lain — sebagai nomor utama atau nomor lain hasil gabung (customer_phones, migrasi 079) */
	protected function _hp_taken($hp, $id)
	{
		if ($this->db->where('no_hp', $hp)->where('id !=', (int) $id)->count_all_results('customers')) return TRUE;
		return (bool) $this->db->where('no_hp', $hp)->where('customer_id !=', (int) $id)->count_all_results('customer_phones');
	}

	/** Query builder: customer dengan nomor utama $hp atau nomor lain $hp (customer yang digabung, migrasi 079) */
	protected function _where_hp($hp)
	{
		$e = $this->db->escape((string) $hp);
		return $this->db->where("(no_hp = $e OR id = (SELECT customer_id FROM customer_phones WHERE no_hp = $e))", NULL, FALSE);
	}

	/**
	 * Kode lengkap → cari pasti; nomor HP lengkap → awalan nomor (keduanya lewat indeks unik); selain itu nama/kode/HP mengandung kata.
	 * Dipakai juga Pdc_customer_model (alias tabel customers = c).
	 */
	public function filter_keyword($q)
	{
		$hp = normalize_hp($q);
		if (preg_match('/^[A-Za-z0-9]+-[A-Za-z0-9]+-\d{6}$/', $q)) return $this->db->where('c.kode', strtoupper($q));
		if (strlen($hp) >= 10 && ! preg_match('/[A-Za-z]/', $q)){
			$alias = 'SELECT customer_id FROM customer_phones WHERE no_hp LIKE '.$this->db->escape($this->db->escape_like_str($hp).'%');
			return $this->db->group_start()->like('c.no_hp', $hp, 'after')->or_where("c.id IN ($alias)", NULL, FALSE)->group_end();
		}
		$this->db->group_start()->like('c.nama_customer', $q)->or_like('c.kode', strtoupper($q));
		if (strlen($hp) >= 4) $this->db->or_like('c.no_hp', $hp);
		return $this->db->group_end();
	}

	/** @return array|NULL customer + asal bergabung + status */
	public function find($id)
	{
		$this->_display_query();
		$c = $this->db->where('c.id', (int) $id)->get()->row_array();
		return $c ? $c + array('status' => self::status_of($c), 'umur' => self::age($c['tanggal_lahir']), 'wilayah' => $this->_area_label($c['kecamatan_kode'])) : NULL;
	}

	protected function _area_label($kecamatan_kode)
	{
		$this->load->model('area_model');
		$area = $kecamatan_kode ? $this->area_model->district($kecamatan_kode) : NULL;
		return $area ? Area_model::label($area['kecamatan'], $area['kabupaten'], $area['provinsi']) : '';
	}

	/** Ringkasan untuk halaman detail: produk yang sering dibeli & semua toko yang pernah didatangi (revisi UI 17 Des 2026) */
	public function overview($customer_id)
	{
		$id = (int) $customer_id;
		return array('produk' => $this->top_products($id), 'toko' => $this->stores_of($id),
			'analisis' => $this->db->where('customer_id', $id)->count_all_results('skin_analyses'));
	}

	/** Toko yang pernah didatangi (LogBook / analisis kulit), kunjungan terbanyak dulu */
	public function stores_of($customer_id)
	{
		$this->db->select('ct.*, s.nama_toko, k.nama_kota')->from('customer_toko ct')->join('stores s', 's.id = ct.store_id')
			->join('cities k', 'k.id = ct.kota_id');
		$this->db->where('ct.customer_id', (int) $customer_id)->order_by('ct.kunjungan DESC, ct.terakhir_datang DESC');
		return $this->db->get()->result_array();
	}

	/** Data dasar untuk mengisi form analisis kulit otomatis (tanpa riwayat belanja) */
	public function basic($hp)
	{
		$this->_where_hp(normalize_hp($hp))->select('id, nama_customer, gender, tanggal_lahir, tipe_kulit');
		$c = $this->db->get('customers')->row_array();
		return $c ? array('id' => (int) $c['id'], 'nama' => $c['nama_customer'], 'gender' => (string) $c['gender'], 'tanggal_lahir' => (string) $c['tanggal_lahir'], 'tipe_kulit' => (string) $c['tipe_kulit']) : NULL;
	}

	public function lookup($hp)
	{
		$customer = $this->_where_hp(normalize_hp($hp))->get('customers')->row_array();
		if ( ! $customer) return NULL;
		$this->load->model('logbook_model');
		$history = $this->logbook_model->for_customer((int) $customer['id'], self::HISTORY_SIZE);
		$values  = $this->_purchase_values((int) $customer['id']);
		return array_merge($this->_autofill($customer, $history), array('identitas' => $this->_identity($customer),
			'statistik' => $this->_statistics((int) $customer['id'], $history, $values),
			'favorit'   => $this->_favorites((int) $customer['id']),
			'riwayat'   => array_map(function ($lb) use ($values) { return $this->_history_entry($lb, $values); }, $history),
		));
	}

	/** Kode, status & asal bergabung untuk pemberitahuan "Customer lama" di form LogBook */
	protected function _identity(array $customer)
	{
		$place = $this->db->select('s.nama_toko, k.nama_kota')->from('customers c')->join('stores s', 's.id = c.bergabung_store_id', 'left')->join('cities k', 'k.id = c.bergabung_kota_id', 'left')
			->where('c.id', (int) $customer['id'])->get()->row_array();
		$where = implode(', ', array_filter(array($place['nama_toko'], $place['nama_kota'])));
		return array('kode' => (string) $customer['kode'], 'status' => $customer['kode'] ? self::status_of($customer) : '', 'url' => site_url('customer/lihat/'.$customer['id']),
			'bergabung' => $customer['bergabung_pada'] ? 'Bergabung '.tanggal_indo($customer['bergabung_pada'], 'short').($where !== '' ? ' di '.$where : '') : '');
	}

	protected function _autofill(array $customer, array $history)
	{
		return array(
			'nama'                => $customer['nama_customer'],
			'hp'                  => format_hp($customer['no_hp']),
			'gender'              => (string) $customer['gender'],
			'tanggal_lahir'       => (string) $customer['tanggal_lahir'],
			'tipe_kulit'          => (string) $customer['tipe_kulit'],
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

	protected function _last_needs(array $customer, array $history)
	{
		foreach ($history as $lb){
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

	protected function _purchase_values($customer_id)
	{
		$rows = $this->_purchases_of($customer_id)->select('li.logbook_id, SUM(li.jumlah * COALESCE(li.harga_satuan, p.harga, 0)) AS nilai', FALSE)
			->group_by('li.logbook_id')->get()->result_array();
		return array_map('intval', array_column($rows, 'nilai', 'logbook_id'));
	}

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

	/**
	 * Produk yang sering dibeli — retail (LogBook) & kasir PDC (Jubelio) jadi satu daftar (keputusan 17 Des 2026). Barang Jubelio yang
	 * sudah ditautkan ke Master Produk (migrasi 083) digabung dengan produknya; yang belum tetap baris sendiri (nama Jubelio).
	 * @return array[] nama, kali (transaksi), terakhir (Y-m-d), sumber (retail | pdc, bisa keduanya) — paling sering dulu, maks. 5
	 */
	public function top_products($customer_id)
	{
		$all = array();
		foreach (array_merge($this->_retail_products($customer_id), $this->_pdc_products($customer_id)) as $r){
			$key = $r['produk_id'] ? 'p'.$r['produk_id'] : 'j'.$r['kode'].'|'.$r['nama'];
			$old = isset($all[$key]) ? $all[$key] : array('nama' => $r['nama'], 'kali' => 0, 'terakhir' => '', 'sumber' => array());
			$all[$key] = array('nama' => $old['nama'], 'kali' => $old['kali'] + (int) $r['kali'],
				'terakhir' => max($old['terakhir'], $r['terakhir']),
				'sumber' => array_unique(array_merge($old['sumber'], array($r['sumber']))));
		}
		usort($all, function ($x, $y) { return array($y['kali'], $y['terakhir']) <=> array($x['kali'], $x['terakhir']); });
		return array_slice($all, 0, self::TOP_PRODUCTS);
	}

	protected function _retail_products($customer_id)
	{
		$rows = $this->_purchases_of($customer_id)->select("p.id produk_id, '' kode, p.nama_produk nama, COUNT(DISTINCT l.id) kali,
			MAX(v.tanggal) terakhir, 'retail' sumber", FALSE)->join('visits v', 'v.id = l.visit_id')->group_by('p.id, p.nama_produk')
			->get()->result_array();
		return array_map(function ($r) { return array('nama' => nama_ringkas($r['nama'])) + $r; }, $rows);
	}

	/** Barang kasir PDC; nama = produk Master bila ditautkan */
	protected function _pdc_products($customer_id)
	{
		$rows = $this->db->select("d.produk_id, i.kode_barang kode, COALESCE(MAX(p.nama_produk), MAX(i.nama_barang)) nama,
			COUNT(DISTINCT o.salesorder_id) kali, DATE(MAX(o.tanggal)) terakhir, 'pdc' sumber", FALSE)
			->from('jubelio_orders o')->join('jubelio_order_items i', 'i.salesorder_id = o.salesorder_id')
			->join('pdc_item_durations d', "d.kode_barang = i.kode_barang AND i.kode_barang <> ''", 'left')
			->join('products p', 'p.id = d.produk_id', 'left')->where('o.customer_id', (int) $customer_id)
			->group_by("d.produk_id, i.kode_barang, IF(i.kode_barang = '', i.nama_barang, '')", FALSE)->get()->result_array();
		return array_map(function ($r) { return array('nama' => $r['produk_id'] ? nama_ringkas($r['nama']) : $r['nama']) + $r; }, $rows);
	}

	protected function _purchases_of($customer_id)
	{
		return $this->db->from('logbook_items li')->join('logbooks l', 'l.id = li.logbook_id')->join('products p', 'p.id = li.produk_id')
			->where('l.customer_id', (int) $customer_id)->where('li.jenis_item', 'Purchase');
	}

	protected function _history_entry(array $lb, array $values)
	{
		$by_type = array('Purchase' => array(), 'Sample' => array(), 'Tester' => array());
		foreach ($lb['items_view'] as $it){
			$by_type[$it['jenis']][] = nama_ringkas($it['produk']).($it['jumlah'] !== NULL ? ' ×'.$it['jumlah'] : '');
		}
		return array('tanggal' => tanggal_indo($lb['tanggal'], 'short'), 'toko' => $lb['toko_nama'], 'ba' => $lb['ba_nama'], 'topik' => $lb['topik_edukasi'],
			'dibeli' => $by_type['Purchase'], 'sample' => $by_type['Sample'], 'tester' => $by_type['Tester'], 'nilai' => isset($values[$lb['id']]) ? $values[$lb['id']] : 0,
			'kebutuhan' => $lb['kebutuhan'], 'kebutuhan_lain' => $lb['kebutuhan_lain']);
	}
}
