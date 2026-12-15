<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Data demo & uji (`php index.php migrate demo`, tools/tests/run.sh). Tanggal relatif terhadap hari ini, tetapi pilihan
 * acaknya TETAP (benih tidak bergantung tanggal): isi data uji sama setiap hari, jadi hasil uji bisa diulang. Env
 * PF_DEMO_SEED mengganti benih untuk sengaja mencoba data lain (uji ketahanan — tools/tests/README.md).
 */
class Dummy_data {

	const SEED = 'prima-field';

	protected $built = FALSE;
	public $users = array();
	public $user_permissions = array();
	public $cities = array();
	public $retailers = array();
	public $stores = array();
	public $products = array();
	public $holidays = array();  // jadwal & libur hanya dipakai di sini untuk menentukan hari kerja BA (tidak disimpan — migrasi 030)
	public $schedules = array();
	public $visits = array();
	public $customers = array();
	public $logbooks = array();
	public $stock_movements = array();
	public $topics = array();

	public function __construct()
	{
		$this->_static();
	}

	/** Mulai urutan acak bagian data $part (mt_rand); sama setiap hari kecuali PF_DEMO_SEED diisi */
	public static function seed($part)
	{
		mt_srand(crc32((getenv('PF_DEMO_SEED') ?: self::SEED).'|'.$part));
	}

	protected function _static()
	{
		$this->cities = $this->_index(array(
			array('id' => 1, 'nama_kota' => 'Kediri',   'kode_kota' => 'KDR', 'provinsi_kode' => '35', 'email_distributor' => 'distributor.kediri@example.com'),
			array('id' => 2, 'nama_kota' => 'Jombang',  'kode_kota' => 'JBG', 'provinsi_kode' => '35', 'email_distributor' => 'distributor.jombang@example.com'),
			array('id' => 3, 'nama_kota' => 'Bandung',  'kode_kota' => 'BDG', 'provinsi_kode' => '32', 'email_distributor' => 'distributor.bandung@example.com'),
			array('id' => 4, 'nama_kota' => 'Surabaya', 'kode_kota' => 'SBY', 'provinsi_kode' => '35', 'email_distributor' => NULL),
		));

		$this->retailers = $this->_index(array(
			array('id' => 1, 'nama_retailer' => 'Independent', 'status_aktif' => TRUE),
			array('id' => 2, 'nama_retailer' => 'Guardian',    'status_aktif' => TRUE),
			array('id' => 3, 'nama_retailer' => 'Watsons',     'status_aktif' => TRUE),
			array('id' => 4, 'nama_retailer' => 'Century',     'status_aktif' => TRUE),
			array('id' => 5, 'nama_retailer' => 'Boots',       'status_aktif' => TRUE),
		));

		$this->stores = $this->_index(array(
			array('id' => 1,  'kode' => 'Anggun',    'nama_toko' => 'Cantik Anggun',             'kota_id' => 1, 'retailer_id' => 1, 'alamat' => 'Kediri, Jawa Timur', 'status_aktif' => TRUE),
			array('id' => 2,  'kode' => 'Galuh',     'nama_toko' => 'Galuh Kosmetik',            'kota_id' => 1, 'retailer_id' => 1, 'alamat' => 'Kediri, Jawa Timur', 'status_aktif' => TRUE),
			array('id' => 3,  'kode' => 'Anita',     'nama_toko' => 'Anita Grosir',              'kota_id' => 1, 'retailer_id' => 1, 'alamat' => 'Kediri, Jawa Timur', 'status_aktif' => TRUE),
			array('id' => 4,  'kode' => 'PutroJoyo', 'nama_toko' => 'Putro Joyo',               'kota_id' => 2, 'retailer_id' => 1, 'alamat' => 'Jombang, Jawa Timur', 'status_aktif' => TRUE),
			array('id' => 5,  'kode' => 'PVJ',       'nama_toko' => 'Guardian Paris van Java',   'kota_id' => 3, 'retailer_id' => 2, 'alamat' => 'Paris Van Java Mall Lt. GF, Jl. Sukajadi No.131-139', 'status_aktif' => TRUE),
			array('id' => 6,  'kode' => 'Ciwalk',    'nama_toko' => 'Century Cihampelas Walk',   'kota_id' => 3, 'retailer_id' => 4, 'alamat' => 'Cihampelas Walk Lt. 1, Jl. Cihampelas No.160', 'status_aktif' => TRUE),
			array('id' => 7,  'kode' => 'TSM',       'nama_toko' => 'Watsons Trans Studio Mall', 'kota_id' => 3, 'retailer_id' => 3, 'alamat' => 'Trans Studio Mall Lt. 1, Jl. Gatot Subroto No.289', 'status_aktif' => TRUE),
			array('id' => 8,  'kode' => 'Galaxy',    'nama_toko' => 'Guardian Galaxy Mall',      'kota_id' => 4, 'retailer_id' => 2, 'alamat' => 'Galaxy Mall 2 Lt. 1, Jl. Dharmahusada Indah Timur', 'status_aktif' => TRUE),
			array('id' => 9,  'kode' => 'TP',        'nama_toko' => 'Watsons Tunjungan Plaza',   'kota_id' => 4, 'retailer_id' => 3, 'alamat' => 'Tunjungan Plaza 3 Lt. 1, Jl. Basuki Rahmat No.8-12', 'status_aktif' => TRUE),
			array('id' => 10, 'kode' => 'Pakuwon',   'nama_toko' => 'Boots Pakuwon Mall',        'kota_id' => 4, 'retailer_id' => 5, 'alamat' => 'Pakuwon Mall Lt. GF, Jl. Puncak Indah Lontar No.2', 'status_aktif' => TRUE),
		));

		$this->products = $this->_catalog();

		$this->users = $this->_index(array(
			array('id' => 1,  'nama_lengkap' => 'Rina Kartika',    'email' => 'rina.admin@primaderma.id', 'role' => 'admin', 'kota_id' => NULL, 'no_hp' => '0811-1000-2001', 'status_aktif' => TRUE, 'dibuat_pada' => '2026-01-05 09:00:00'),
			array('id' => 2,  'nama_lengkap' => 'Bayu Santoso',    'email' => 'bayu.tl@primaderma.id',    'role' => 'tl',    'kota_id' => 1, 'no_hp' => '0811-1000-2002', 'status_aktif' => TRUE, 'dibuat_pada' => '2026-01-05 09:10:00'),
			array('id' => 3,  'nama_lengkap' => 'Dewi Lestari',    'email' => 'dewi.tl@primaderma.id',    'role' => 'tl',    'kota_id' => 2, 'no_hp' => '0811-1000-2003', 'status_aktif' => TRUE, 'dibuat_pada' => '2026-01-06 10:00:00'),
			array('id' => 4,  'nama_lengkap' => 'Hendra Wijaya',   'email' => 'hendra.tl@primaderma.id',  'role' => 'tl',    'kota_id' => 3, 'no_hp' => '0811-1000-2004', 'status_aktif' => TRUE, 'dibuat_pada' => '2026-01-06 10:30:00'),
			array('id' => 5,  'nama_lengkap' => 'Kanya Mega',      'email' => 'kanya.tl@primaderma.id',   'role' => 'tl',    'kota_id' => 4, 'no_hp' => '0811-1000-2005', 'status_aktif' => TRUE, 'dibuat_pada' => '2026-03-10 09:00:00'),
			array('id' => 7,  'nama_lengkap' => 'Sinta Maharani',  'email' => 'sinta.mr@primaderma.id',   'role' => 'manager_retail', 'kota_id' => NULL, 'no_hp' => '0811-1000-2007', 'status_aktif' => TRUE, 'dibuat_pada' => '2026-10-05 09:00:00'),
			array('id' => 10, 'nama_lengkap' => 'Ayu Pratiwi',     'email' => 'ayu.ba@primaderma.id',     'role' => 'ba',    'kota_id' => 1, 'no_hp' => '0812-2000-3010', 'status_aktif' => TRUE, 'dibuat_pada' => '2026-01-10 08:30:00'),
			array('id' => 11, 'nama_lengkap' => 'Putri Ramadhani', 'email' => 'putri.ba@primaderma.id',   'role' => 'ba',    'kota_id' => 1, 'no_hp' => '0812-2000-3011', 'status_aktif' => TRUE, 'dibuat_pada' => '2026-01-10 08:35:00'),
			array('id' => 12, 'nama_lengkap' => 'Siti Nurhaliza',  'email' => 'siti.ba@primaderma.id',    'role' => 'ba',    'kota_id' => 1, 'no_hp' => '0812-2000-3012', 'status_aktif' => TRUE, 'dibuat_pada' => '2026-02-01 08:00:00'),
			array('id' => 13, 'nama_lengkap' => 'Silvy Kinara',    'email' => 'silvy.ba@primaderma.id',   'role' => 'ba',    'kota_id' => 2, 'no_hp' => '0812-2000-3013', 'status_aktif' => TRUE, 'dibuat_pada' => '2026-02-01 08:05:00'),
			array('id' => 14, 'nama_lengkap' => 'Maya Anggraini',  'email' => 'maya.ba@primaderma.id',    'role' => 'ba',    'kota_id' => 3, 'no_hp' => '0812-2000-3014', 'status_aktif' => TRUE, 'dibuat_pada' => '2026-02-01 08:10:00'),
			array('id' => 15, 'nama_lengkap' => 'Rahma Aulia',     'email' => 'rahma.ba@primaderma.id',   'role' => 'ba',    'kota_id' => 3, 'no_hp' => '0812-2000-3015', 'status_aktif' => TRUE, 'dibuat_pada' => '2026-03-15 09:00:00'),
			array('id' => 16, 'nama_lengkap' => 'Keisha Bella',    'email' => 'keisha.ba@primaderma.id',  'role' => 'ba',    'kota_id' => 4, 'no_hp' => '0812-2000-3016', 'status_aktif' => TRUE, 'dibuat_pada' => '2026-03-15 09:10:00'),
			array('id' => 17, 'nama_lengkap' => 'Aurora Wulan',    'email' => 'aurora.ba@primaderma.id',  'role' => 'ba',    'kota_id' => 4, 'no_hp' => '0812-2000-3017', 'status_aktif' => TRUE, 'dibuat_pada' => '2026-04-02 08:00:00'),
		));

		$this->user_permissions = array(
			4 => array('master.toko' => TRUE),
		);

		$this->topics = array(
			'Rutinitas skincare kulit berminyak',
			'Penggunaan sunscreen harian',
			'Perawatan kulit kering & sensitif',
			'Cara double cleansing yang benar',
			'Mengatasi jerawat ringan',
			'Mencerahkan kulit kusam',
			'Memudarkan bekas jerawat',
			'Urutan pemakaian skincare pagi & malam',
			'Sunscreen',
		);

		$names = array('Indah Permata', 'Ratna Sari', 'Fitri Handayani', 'Yuni Astuti', 'Dian Puspita', 'Melati Ayu', 'Sri Wahyuni',
			'Anisa Rahma', 'Lia Kurnia', 'Kartika Dewi', 'Novi Andriani', 'Tika Maharani', 'Rani Oktaviani', 'Citra Lestari',
			'Wening Ayu', 'Bella Safira', 'Nurul Hidayah', 'Eka Putri', 'Vina Agustina', 'Hana Pertiwi', 'Mega Saraswati',
			'Laras Setyawati', 'Sinta Amelia', 'Gita Permatasari', 'Ika Wulandari', 'Rosa Damayanti', 'Tari Kusuma', 'Oktavia Ningsih',
			'Salsa Nabila', 'Zahra Azzahra');
		$streets = array(
			array('Jl. Dhoho No. 45', '35.71.02'), array('Perum Wilis Indah Blok C-12', '35.71.01'), array('Jl. Hayam Wuruk No. 8', '35.71.02'),
			array('Jl. KH. Wahid Hasyim No. 21', '35.17.09'), array('Jl. Setiabudi No. 112', '32.73.01'), array('Komp. Sukajadi Permai No. 7', '32.73.07'),
			array('Jl. Raya Darmo No. 30', '35.78.04'), array('Perum Pakuwon City Blok F-3', '35.78.26'),
		);
		$skin  = array('Berminyak', 'Kombinasi', 'Kering', 'Normal', 'Sensitif');
		$needs = array('Jerawat', 'Mencerahkan', 'Melembapkan', 'Bekas jerawat', 'Kulit kusam', 'Pori-pori besar', 'Anti-aging', 'Perlindungan UV');
		$prev  = array('Belum pakai skincare', 'Sabun muka biasa', 'Wardah', 'Skintific', 'Somethinc', 'Emina', 'Garnier');
		foreach ($names as $i => $n)
		{
			$this->customers[$i + 1] = array(
				'id'            => $i + 1,
				'nama_customer' => $n,
				'no_hp'         => sprintf('08%d%d-%04d-%04d', 1 + ($i % 7), 2 + ($i % 8), 1100 + $i * 37, 2200 + $i * 91),
				'alamat'        => $streets[$i % count($streets)][0],
				'kecamatan_kode' => $streets[$i % count($streets)][1],
				'gender'        => $i % 9 === 4 ? 'Laki-laki' : 'Perempuan',
				'tanggal_lahir' => $i % 5 === 3 ? NULL : sprintf('%04d-%02d-%02d', 1986 + ($i * 7) % 20, 1 + ($i * 5) % 12, 1 + ($i * 11) % 28),
				'tipe_kulit'    => $i % 6 === 5 ? NULL : $skin[$i % count($skin)],
				'kebutuhan_kulit' => $i % 4 === 3 ? NULL : implode(',', array_unique(array($needs[$i % count($needs)], $needs[($i * 3 + 2) % count($needs)]))),
				'skincare_sebelumnya' => $i % 3 === 0 ? NULL : $prev[$i % count($prev)],
				'dibuat_pada'   => date('Y-m-d', strtotime('-'.(10 + $i * 4).' days')),
			);
		}
		$this->customers[8]['no_hp']  = '0838-1234-0';
		$this->customers[20]['no_hp'] = '0857-2211';
	}

	public function build()
	{
		if ($this->built){
			return $this;
		}
		$this->built = TRUE;

		self::seed('kunjungan');
		$today = date('Y-m-d');

		for ($d = -35; $d <= 35; $d++){
			$date = date('Y-m-d', strtotime($d.' days'));
			if (date('w', strtotime($date)) == 0 && $date !== $today){
				$this->holidays[$date] = array('tanggal' => $date, 'keterangan' => 'Libur mingguan tim');
			}
		}
		$cb = date('Y-m-d', strtotime('+11 days'));
		$this->holidays[$cb] = array('tanggal' => $cb, 'keterangan' => 'Cuti bersama');
		ksort($this->holidays);

		$bas   = $this->bas(TRUE);
		$sid   = 1;
		$vid   = 1;
		$today_status = array(
			10 => array('Berjalan', '09:58', NULL), 
			11 => array('Selesai', '09:45', '15:10'),
			12 => array('Berjalan', '10:12', NULL), 
			13 => array('Selesai', '09:30', '14:55'),
			14 => array('Berjalan', '10:02', NULL), 
			15 => array('Belum Mulai', NULL, NULL), 
			16 => array('Berjalan', '10:05', NULL), 
			17 => array('Belum Mulai', NULL, NULL), 
		);

		for ($d = -30; $d <= 14; $d++){
			$date = date('Y-m-d', strtotime($d.' days'));
			if (isset($this->holidays[$date])){
				continue;
			}
			$doy = (int) date('z', strtotime($date));

			foreach ($bas as $ba){
				$city_stores = $this->stores_in_city($ba['kota_id'], TRUE);
				if ( ! $city_stores){
					continue;
				}
				$city_stores = array_values($city_stores);
				$store = $city_stores[($doy + $ba['id']) % count($city_stores)];

				$this->schedules[$sid] = array(
					'id'           => $sid,
					'ba_id'        => $ba['id'],
					'store_id'     => $store['id'],
					'tanggal'      => $date,
					'jenis_jadwal' => ($doy % 3 === 0) ? 'Manual' : 'Rotasi Otomatis',
					'dibuat_oleh'  => $this->tl_for_kota($ba['kota_id']),
					'status'       => $d < 0 ? 'Selesai' : 'Terjadwal',
				);

				if ($d <= 0){
					if ($d === 0){
						list($status, $in, $out) = isset($today_status[$ba['id']]) ? $today_status[$ba['id']] : array('Belum Mulai', NULL, NULL);
					}
					else{
						$in     = sprintf('%02d:%02d', 9 + mt_rand(0, 1), mt_rand(0, 59));
						$out    = sprintf('%02d:%02d', 14 + mt_rand(0, 2), mt_rand(0, 59));
						$status = 'Selesai';
						if ($d === -1 && $ba['id'] === 15){
							$status = 'Ditutup Otomatis';
							$out    = '23:59';
						}
					}

					$this->visits[$vid] = array(
						'id'                  => $vid,
						'schedule_id'         => $sid,
						'ba_id'               => $ba['id'],
						'store_id'            => $store['id'],
						'tanggal'             => $date,
						'waktu_check_in'      => $in,
						'waktu_check_out'     => $out,
						'jam_absen_eksternal' => ($in && mt_rand(0, 2)) ? date('H:i', strtotime($in) - mt_rand(2, 15) * 60) : NULL,
						'status'              => $status,
						'logbook_count'       => 0,
					);
					$vid++;
				}
				$sid++;
			}
		}

		$this->_build_logbooks();
		$this->_build_stock_movements();

		return $this;
	}

	protected function _build_logbooks()
	{
		$today  = date('Y-m-d');
		$lid    = 1001;
		$jual   = array_keys(array_filter($this->products, function ($p) { return $p['jenis'] === 'Jual' && $p['status_aktif']; }));
		$tester = array_keys(array_filter($this->products, function ($p) { return $p['jenis'] === 'Tester'; }));
		$sample = array_keys(array_filter($this->products, function ($p) { return $p['jenis'] === 'Sample'; }));

		foreach ($this->visits as &$v){
			if ( ! $v['waktu_check_in']){
				continue;
			}
			$age = (int) ((strtotime($today) - strtotime($v['tanggal'])) / 86400);
			$n   = $age === 0 ? mt_rand(3, 5) : mt_rand(5, 11);
			if ($v['ba_id'] === 10 && $age === 0){
				$n = 4;
			}
			$v['logbook_count'] = $n;

			if ($age > 31){
				continue;
			}

			$start = strtotime($v['tanggal'].' '.$v['waktu_check_in']);
			$end   = ($v['waktu_check_out'] && $v['status'] === 'Selesai') ? strtotime($v['tanggal'].' '.$v['waktu_check_out']) : $start + 4 * 3600;
			if ($age === 0){
				$end = min($end, strtotime($today.' 14:00'));
			}

			for ($i = 0; $i < $n; $i++){
				$cust  = $this->customers[mt_rand(1, count($this->customers))];
				$t     = $start + (int) (($end - $start) * ($i + 0.5) / $n);
				if ($age === 0) $t = min($t, time() - 120 * ($n - $i));   // tak pernah di masa depan: uji pagi = uji sore
				$items = array();

				if (mt_rand(0, 9) < 7){
					$items[] = array('produk_id' => $sample[array_rand($sample)], 'jenis_item' => 'Sample', 'jumlah' => mt_rand(1, 2));
				}
				if (mt_rand(0, 9) < 4){
					$items[] = array('produk_id' => $tester[array_rand($tester)], 'jenis_item' => 'Tester', 'jumlah' => NULL);
				}
				if (mt_rand(0, 9) < 6 || ! $items){
					$items[] = array('produk_id' => $jual[array_rand($jual)], 'jenis_item' => 'Purchase', 'jumlah' => mt_rand(1, 2));
				}

				if ($age >= 2 || ($age === 1 && mt_rand(0, 9) < 7)) mt_rand(0, 99);

				$follow = (mt_rand(0, 9) < 3);
				$lb = array(
					'id'                => $lid,
					'visit_id'          => $v['id'],
					'ba_id'             => $v['ba_id'],
					'store_id'          => $v['store_id'],
					'customer_id'       => $cust['id'],
					'nama_customer'     => $cust['nama_customer'],
					'no_hp'             => $cust['no_hp'],
					'alamat'            => $cust['alamat'],
					'kecamatan_kode'    => $cust['kecamatan_kode'],
					'tanggal'           => $v['tanggal'],
					'jam_kunjungan'     => date('H:i', $t),
					'topik_edukasi'     => $this->topics[mt_rand(0, count($this->topics) - 1)],
					'tanggal_follow_up' => $follow ? date('Y-m-d', strtotime($v['tanggal'].' +'.mt_rand(3, 14).' days')) : NULL,
					'catatan_follow_up' => $follow ? 'Tanyakan hasil pemakaian & tawarkan ukuran besar' : NULL,
					'status_validasi'   => 'Valid',
					'dibuat_pada'       => date('Y-m-d H:i', $t + 120),
					'items'             => $items,
				);


				$this->logbooks[$lid] = $lb;
				$lid++;
			}
		}
		unset($v);

		krsort($this->logbooks);
	}

	protected function _build_stock_movements()
	{
		$id = 1;
		foreach ($this->logbooks as $lb){
			foreach ($lb['items'] as $it){
				if ( ! in_array($it['jenis_item'], array('Purchase', 'Sample'), TRUE)){   // sample yang dibagikan juga mengurangi stok (fitur 4)
					continue;
				}
				$this->stock_movements[] = array(
					'id' => $id++, 'produk_id' => $it['produk_id'], 'store_id' => $lb['store_id'], 'jenis_pergerakan' => 'Keluar', 'jumlah' => $it['jumlah'],
					'sumber' => 'LogBook', 'referensi_id' => $lb['id'], 'catatan' => NULL, 'dicatat_oleh' => $lb['ba_id'], 'waktu' => $lb['dibuat_pada'],
				);
			}
		}

		$manual = array(
			array(1, 1, 'Masuk', 24, 'Penambahan Manual', 1, '-2 days 08:15', 'Kiriman gudang'),
			array(5, 2, 'Masuk', 12, 'Penambahan Manual', 1, '-2 days 08:20', 'Kiriman gudang'),
			array(7, 5, 'Masuk', 18, 'Penambahan Manual', 1, '-5 days 08:00', 'Kiriman gudang'),
			array(3, 1, 'Keluar', 2, 'Penyesuaian', 1, '-4 days 16:40', 'Stok opname: fisik 38, sistem 40.'),
			array(12, 4, 'Masuk', 20, 'Penambahan Manual', 1, '-8 days 08:10', 'Kiriman gudang'),
		);
		foreach ($manual as $m){
			$this->stock_movements[] = array(
				'id' => $id++, 'produk_id' => $m[0], 'store_id' => $m[1], 'jenis_pergerakan' => $m[2], 'jumlah' => $m[3], 'sumber' => $m[4],
				'referensi_id' => NULL, 'catatan' => $m[7], 'dicatat_oleh' => $m[5], 'waktu' => date('Y-m-d H:i', strtotime($m[6])),
			);
		}

		usort($this->stock_movements, function ($a, $b) { return strcmp($b['waktu'], $a['waktu']); });
	}

	/**
	 * @return array(array(store_id, produk_id, stok), ...)
	 */
	public function store_stock_seed()
	{
		self::seed('stok-toko');
		$fixed = array(
			'1-35' => 4, '1-36' => 12, '1-37' => 20, '1-38' => 0, '1-39' => 30, '1-40' => 25,
			'1-23' => 2, '1-24' => 1, '1-25' => 0, '1-1' => 50, '1-2' => 18, '1-3' => 40, '1-4' => 30, '1-5' => 25, '1-6' => 22,
		);
		$rows = array();
		foreach ($this->stores as $s){
			if ( ! $s['status_aktif']) continue;
			foreach ($this->products as $p){
				if ( ! $p['status_aktif']) continue;
				$key = $s['id'].'-'.$p['id'];
				if ($p['jenis'] === 'Sample'){   // stok sample per toko (fitur 4): cukup banyak agar LogBook demo & uji bisa membagikan sample
					$stok = 150 + (isset($fixed[$key]) ? $fixed[$key] : (mt_rand(0, 9) < 2 ? mt_rand(0, 5) : mt_rand(10, 45)));
				}
				elseif ($p['jenis'] !== 'Jual' && isset($fixed[$key])) continue;
				elseif (isset($fixed[$key])){
					$stok = $fixed[$key];
				}
				elseif ($p['jenis'] === 'Tester'){
					mt_rand(0, 9) < 1 ? 0 : mt_rand(1, 3);
					continue;
				}
				else{
					$stok = mt_rand(0, 9) < 1 ? mt_rand(5, 20) : mt_rand(25, 80);
				}
				$rows[] = array('store_id' => $s['id'], 'produk_id' => $p['id'], 'stok' => $stok);
			}
		}
		return $rows;
	}

	public function bas($active_only = FALSE)
	{
		return array_filter($this->users, function ($u) use ($active_only) {
			return $u['role'] === 'ba' && ( ! $active_only || $u['status_aktif']);
		});
	}

	public function stores_in_city($kota_id, $active_only = FALSE)
	{
		return array_filter($this->stores, function ($s) use ($kota_id, $active_only) {
			return $s['kota_id'] == $kota_id && ( ! $active_only || $s['status_aktif']);
		});
	}

	public function tl_for_kota($kota_id)
	{
		foreach ($this->users as $u){
			if ($u['role'] === 'tl' && $u['status_aktif'] && (int) $u['kota_id'] === (int) $kota_id) return $u['id'];
		}
		return 1;
	}

	protected function _catalog()
	{
		$rows = get_instance()->db->order_by('id')->get('products')->result_array();
		return $this->_index(array_map(function ($p) {
			return array('id' => (int) $p['id'], 'kode_barang' => $p['kode_barang'], 'nama_produk' => $p['nama_produk'], 'jenis' => $p['jenis'],
				'satuan' => $p['satuan'], 'harga' => $p['harga'] === NULL ? NULL : $p['harga'] + 0,
				'batas_stok_minimum' => (int) $p['batas_stok_minimum'], 'status_aktif' => (bool) $p['status_aktif']);
		}, $rows));
	}

	protected function _index($rows)
	{
		$out = array();
		foreach ($rows as $r){
			$out[$r['id']] = $r;
		}
		return $out;
	}
}
