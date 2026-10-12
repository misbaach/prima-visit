<?php

defined('BASEPATH') OR exit('No direct script access allowed');

class Dummy_data {

	protected $built = FALSE;
	public $roles = array();
	public $users = array();
	public $permissions = array();
	public $role_permissions = array();
	public $user_permissions = array();
	public $cities = array();
	public $retailers = array();
	public $stores = array();
	public $products = array();
	public $holidays = array();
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

	protected function _static()
	{
		$this->roles = array(
			'ba'    => array('id' => 1, 'key' => 'ba', 'nama_role' => 'Beauty Advisor', 'deskripsi' => 'Menjalankan kunjungan harian dan mengisi LogBook customer'),
			'tl'    => array('id' => 2, 'key' => 'tl', 'nama_role' => 'Team Leader', 'deskripsi' => 'Mengatur jadwal tim dan memantau kinerja BA di wilayahnya'),
			'admin' => array('id' => 3, 'key' => 'admin', 'nama_role' => 'Admin', 'deskripsi' => 'Mengelola data master, akun, dan permission'),
			'admin_wilayah' => array('id' => 4, 'key' => 'admin_wilayah', 'nama_role' => 'Admin Wilayah', 'deskripsi' => 'Barang masuk & stok opname Produk Jual dan validasi surat permohonan produk jual di provinsinya'),
			'manager_retail' => array('id' => 5, 'key' => 'manager_retail', 'nama_role' => 'Manager Retail', 'deskripsi' => 'Memvalidasi surat permohonan produk (tahap setelah Team Leader)'),
		);

		$this->cities = $this->_index(array(
			// Email distributor contoh (domain example.com — ganti dengan alamat asli di Data Master → Kota)
			// provinsi_kode = kode provinsi Kepmendagri (35 Jawa Timur, 32 Jawa Barat) — wilayah Admin Wilayah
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

		// Produk Jual: array(SKU, nama, harga jual / HNA termasuk PPN) — data resmi Oktober 2026
		$jual = array(
			array('K00081', 'PRIMADERMA Normal Skin Face Wash 135 ml', 36500),
			array('K00085', 'PRIMADERMA Oily Skin Face Wash 135 ml', 36500),
			array('K00083', 'PRIMADERMA Acne Skin Face Wash 135 ml', 37000),
			array('K00087', 'PRIMADERMA Pha Skin Face Wash 135 ml', 36500),
			array('K03134', 'PRIMADERMA Cica B3 GEL 20G', 59000),
			array('K02974', 'PRIMADERMA Cica Comfort Barrier Cream 20G', 51500),
			array('K03051', 'PRIMADERMA Cica Comfort Serum 20 ML', 32500),
			array('K00042', 'PRIMADERMA Vitalizing C10 Serum 15 ml', 63400),
			array('K02912', 'PRIMADERMA Nia Plus UV Protection Cream P1 SPF 34 PA++++ 12.5 gr', 38800),
			array('K02969', 'PRIMADERMA Nia Plus UV Protection Cream P1 SPF 34 PA++++ 30G', 63500),
			array('K02911', 'PRIMADERMA Nia Plus UV Protection Cream SPF 34 PA++++ 12.5 gr', 38800),
			array('K02968', 'PRIMADERMA Nia Plus UV Protection Cream SPF 34 PA++++ 30G', 63500),
			array('K02915', 'PRIMADERMA UV Protection Cream P1 SPF 34 PA++++ 12.5 gr', 36600),
			array('K02972', 'PRIMADERMA UV Protection Cream P1 SPF 34 PA++++ 30G', 59500),
			array('K02914', 'PRIMADERMA UV Protection Cream R01 SPF 34 PA++++ 12.5G', 36600),
			array('K02971', 'PRIMADERMA UV Protection Cream R01 SPF 34 PA++++ 30G', 59500),
			array('K02970', 'PRIMADERMA UV Protection Cream SPF 34 PA++++ 30G', 59500),
			array('K02913', 'PRIMADERMA UV Protection Cream SPF 34 PA++++ 12.5 gr', 36600),
			array('K03025', 'PRIMADERMA Mineral Active Micellar Cleansing Water 150 ML', 45000),
			array('K03024', 'PRIMADERMA Mineral Active Micellar Cleansing Water 75 ML', 26000),
			array('K03011', 'PRIMADERMA Maringa White Body Lotion 100 ML', 58000),
			array('K03009', 'PRIMADERMA Maringa White Body Wash 100 ML', 40000),
		);
		$tester = array(
			'PRIMADERMA Acne Skin Face Wash 135 ml',
			'PRIMADERMA Normal Skin Face Wash 135 ml',
			'PRIMADERMA Cica B3 GEL 20G',
			'PRIMADERMA Cica Comfort Barrier Cream 20G',
			'PRIMADERMA Nia Plus UV Protection Cream P1 SPF 34 PA++++ 12.5 gr',
			'PRIMADERMA Nia Plus UV Protection Cream SPF 34 PA++++ 12.5 gr',
			'PRIMADERMA UV Protection Cream P1 SPF 34 PA++++ 12.5 gr',
			'PRIMADERMA UV Protection Cream R01 SPF 34 PA++++ 12.5 gr',
			'PRIMADERMA UV Protection Cream SPF 34 PA++++ 30 gr',
			'PRIMADERMA Mineral Active Micellar Cleansing Water 75 ml',
			'PRIMADERMA Maringa White Body Lotion 100 ml',
			'PRIMADERMA Maringa White Body Wash 100 ml',
		);
		$sample = array(
			'PRIMADERMA Normal Skin Face Wash',
			'PRIMADERMA Oily Skin Face Wash',
			'PRIMADERMA Acne Skin Face Wash',
			'PRIMADERMA Pha Skin Face Wash',
			'PRIMADERMA Cica B3 GEL',
			'PRIMADERMA Cica Comfort Barrier Cream',
			'PRIMADERMA Cica Comfort Serum',
			'PRIMADERMA Vitalizing C10 Serum',
			'PRIMADERMA Nia Plus UV Protection Cream P1 SPF 34 PA++++',
			'PRIMADERMA Nia Plus UV Protection Cream SPF 34 PA++++',
			'PRIMADERMA UV Protection Cream P1 SPF 34 PA++++',
			'PRIMADERMA UV Protection Cream R01 SPF 34 PA++++',
			'PRIMADERMA UV Protection Cream SPF 34 PA++++',
			'PRIMADERMA Mineral Active Micellar Cleansing Water',
			'PRIMADERMA Maringa White Body Lotion',
			'PRIMADERMA Maringa White Body Wash',
		);
		$products = array();
		foreach ($jual as $i => $p)
		{
			$products[] = array('id' => count($products) + 1, 'kode_barang' => $p[0], 'nama_produk' => $p[1], 'jenis' => 'Jual', 'satuan' => 'pcs', 'harga' => $p[2], 'stok_saat_ini' => 0, 'batas_stok_minimum' => 10, 'status_aktif' => TRUE);
		}
		foreach ($tester as $i => $n)
		{
			$products[] = array('id' => count($products) + 1, 'kode_barang' => sprintf('TS-%03d', $i + 1), 'nama_produk' => $n, 'jenis' => 'Tester', 'satuan' => 'pcs', 'harga' => NULL, 'stok_saat_ini' => 0, 'batas_stok_minimum' => 1, 'status_aktif' => TRUE);
		}
		foreach ($sample as $i => $n)
		{
			$products[] = array('id' => count($products) + 1, 'kode_barang' => sprintf('SM-%03d', $i + 1), 'nama_produk' => $n, 'jenis' => 'Sample', 'satuan' => 'sachet', 'harga' => NULL, 'stok_saat_ini' => 0, 'batas_stok_minimum' => 5, 'status_aktif' => TRUE);
		}
		$this->products = $this->_index($products);

		$this->users = $this->_index(array(
			array('id' => 1,  'nama_lengkap' => 'Rina Kartika',    'email' => 'rina.admin@primaderma.id', 'role' => 'admin', 'kota_id' => NULL, 'no_hp' => '0811-1000-2001', 'status_aktif' => TRUE, 'dibuat_pada' => '2026-01-05 09:00:00'),
			array('id' => 2,  'nama_lengkap' => 'Bayu Santoso',    'email' => 'bayu.tl@primaderma.id',    'role' => 'tl',    'kota_id' => 1, 'no_hp' => '0811-1000-2002', 'status_aktif' => TRUE, 'dibuat_pada' => '2026-01-05 09:10:00'),
			array('id' => 3,  'nama_lengkap' => 'Dewi Lestari',    'email' => 'dewi.tl@primaderma.id',    'role' => 'tl',    'kota_id' => 2, 'no_hp' => '0811-1000-2003', 'status_aktif' => TRUE, 'dibuat_pada' => '2026-01-06 10:00:00'),
			array('id' => 4,  'nama_lengkap' => 'Hendra Wijaya',   'email' => 'hendra.tl@primaderma.id',  'role' => 'tl',    'kota_id' => 3, 'no_hp' => '0811-1000-2004', 'status_aktif' => TRUE, 'dibuat_pada' => '2026-01-06 10:30:00'),
			array('id' => 5,  'nama_lengkap' => 'Kanya Mega',      'email' => 'kanya.tl@primaderma.id',   'role' => 'tl',    'kota_id' => 4, 'no_hp' => '0811-1000-2005', 'status_aktif' => TRUE, 'dibuat_pada' => '2026-03-10 09:00:00'),
			array('id' => 6,  'nama_lengkap' => 'Fajar Nugroho',   'email' => 'fajar.aw@primaderma.id',   'role' => 'admin_wilayah', 'kota_id' => NULL, 'provinsi_kode' => '35', 'no_hp' => '0811-1000-2006', 'status_aktif' => TRUE, 'dibuat_pada' => '2026-10-01 09:00:00'),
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

		$this->permissions = array(
			array('kode_fitur' => 'kunjungan.today',     'nama_fitur' => 'Lihat & jalankan kunjungan hari ini', 'modul' => 'Kunjungan'),
			array('kode_fitur' => 'logbook.create',      'nama_fitur' => 'Input LogBook customer',              'modul' => 'LogBook'),
			array('kode_fitur' => 'logbook.view_own',    'nama_fitur' => 'Lihat LogBook milik sendiri',         'modul' => 'LogBook'),
			array('kode_fitur' => 'logbook.view_all',    'nama_fitur' => 'Lihat LogBook seluruh tim',           'modul' => 'LogBook'),
			array('kode_fitur' => 'stok.view',           'nama_fitur' => 'Lihat stok toko & kondisi tester',    'modul' => 'Stok'),
			array('kode_fitur' => 'stok.manage',         'nama_fitur' => 'Tambah stok & stok opname Produk Jual', 'modul' => 'Stok'),
			array('kode_fitur' => 'stok.kondisi_tester', 'nama_fitur' => 'Catat kondisi tester (BA: toko jadwal hari ini)', 'modul' => 'Stok'),
			array('kode_fitur' => 'jadwal.view',         'nama_fitur' => 'Lihat jadwal tim',                    'modul' => 'Jadwal'),
			array('kode_fitur' => 'jadwal.manage',       'nama_fitur' => 'Buat jadwal manual & rotasi',         'modul' => 'Jadwal'),
			array('kode_fitur' => 'jadwal.holiday',      'nama_fitur' => 'Atur hari libur',                     'modul' => 'Jadwal'),
			array('kode_fitur' => 'target.manage',       'nama_fitur' => 'Atur target / KPI toko & BA',         'modul' => 'Target'),
			array('kode_fitur' => 'target.view_own',     'nama_fitur' => 'Lihat target & pencapaian sendiri',   'modul' => 'Target'),
			array('kode_fitur' => 'performa.view',       'nama_fitur' => 'Lihat performa Beauty Advisor',       'modul' => 'Laporan'),
			array('kode_fitur' => 'laporan.kunjungan',   'nama_fitur' => 'Riwayat kunjungan',                   'modul' => 'Laporan'),
			array('kode_fitur' => 'laporan.penjualan',   'nama_fitur' => 'Laporan penjualan & sample',          'modul' => 'Laporan'),
			array('kode_fitur' => 'laporan.export',      'nama_fitur' => 'Ekspor laporan (Excel)',          'modul' => 'Laporan'),
			array('kode_fitur' => 'permohonan.create',   'nama_fitur' => 'Buat surat permohonan produk',        'modul' => 'Permohonan'),
			array('kode_fitur' => 'permohonan.approve',  'nama_fitur' => 'Validasi surat permohonan — tahap Team Leader', 'modul' => 'Permohonan'),
			array('kode_fitur' => 'permohonan.approve_mr', 'nama_fitur' => 'Validasi surat permohonan — tahap Manager Retail', 'modul' => 'Permohonan'),
			array('kode_fitur' => 'permohonan.approve_aw', 'nama_fitur' => 'Validasi surat permohonan produk jual — tahap Admin Wilayah', 'modul' => 'Permohonan'),
			array('kode_fitur' => 'master.kota',         'nama_fitur' => 'Kelola kota & retailer',              'modul' => 'Data Master'),
			array('kode_fitur' => 'master.toko',         'nama_fitur' => 'Kelola toko',                         'modul' => 'Data Master'),
			array('kode_fitur' => 'master.produk',       'nama_fitur' => 'Kelola produk & stok',                'modul' => 'Data Master'),
			array('kode_fitur' => 'master.ba',           'nama_fitur' => 'Kelola Beauty Advisor',               'modul' => 'Data Master'),
			array('kode_fitur' => 'akses.users',         'nama_fitur' => 'Kelola pengguna & role',              'modul' => 'Akun & Akses'),
			array('kode_fitur' => 'akses.permission',    'nama_fitur' => 'Atur permission',                     'modul' => 'Akun & Akses'),
		);

		$all = array_column($this->permissions, 'kode_fitur');
		$this->role_permissions = array(
			'ba'    => array('kunjungan.today', 'logbook.create', 'logbook.view_own', 'stok.view', 'stok.kondisi_tester', 'target.view_own', 'laporan.kunjungan', 'permohonan.create'),
			'tl'    => array('logbook.view_all', 'stok.view', 'jadwal.view', 'jadwal.manage', 'jadwal.holiday', 'target.manage',
			                 'performa.view', 'laporan.kunjungan', 'laporan.penjualan', 'laporan.export', 'master.produk', 'permohonan.approve'),
			// Admin: semua kecuali tugas BA; penyesuaian stok hanya Admin Wilayah (bisa diaktifkan lagi di Permission)
			'admin' => array_values(array_diff($all, array('kunjungan.today', 'logbook.create', 'logbook.view_own', 'target.view_own', 'permohonan.create', 'stok.manage'))),
			// Stok Produk Jual di toko wilayahnya (kondisi tester dicatat BA; Sample tanpa stok)
			'admin_wilayah' => array('stok.view', 'stok.manage', 'permohonan.approve_aw'),
			// Manager Retail: sementara hanya validasi surat permohonan
			'manager_retail' => array('permohonan.approve_mr'),
		);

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
		// Alamat customer diisi manual oleh BA (teks bebas) — contoh per kota toko
		// [detail alamat, kode kecamatan Kepmendagri]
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
		if ($this->built)
		{
			return $this;
		}
		$this->built = TRUE;

		mt_srand(crc32(date('Y-m-d')));
		$today = date('Y-m-d');

		for ($d = -35; $d <= 35; $d++)
		{
			$date = date('Y-m-d', strtotime($d.' days'));
			// Hari ini selalu hari kerja agar demo & uji otomatis tetap punya kunjungan berjalan walau dijalankan hari Minggu
			if (date('w', strtotime($date)) == 0 && $date !== $today)
			{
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

		for ($d = -30; $d <= 14; $d++)
		{
			$date = date('Y-m-d', strtotime($d.' days'));
			if (isset($this->holidays[$date]))
			{
				continue;
			}
			$doy = (int) date('z', strtotime($date));

			foreach ($bas as $ba)
			{
				$city_stores = $this->stores_in_city($ba['kota_id'], TRUE);
				if ( ! $city_stores)
				{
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

				if ($d <= 0)
				{
					if ($d === 0)
					{
						list($status, $in, $out) = isset($today_status[$ba['id']]) ? $today_status[$ba['id']] : array('Belum Mulai', NULL, NULL);
					}
					else
					{
						$in     = sprintf('%02d:%02d', 9 + mt_rand(0, 1), mt_rand(0, 59));
						$out    = sprintf('%02d:%02d', 14 + mt_rand(0, 2), mt_rand(0, 59));
						$status = 'Selesai';
						if ($d === -1 && $ba['id'] === 15)
						{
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

		foreach ($this->visits as &$v)
		{
			if ( ! $v['waktu_check_in'])
			{
				continue;
			}
			$age = (int) ((strtotime($today) - strtotime($v['tanggal'])) / 86400);
			$n   = $age === 0 ? mt_rand(3, 5) : mt_rand(5, 11);
			if ($v['ba_id'] === 10 && $age === 0)
			{
				$n = 4;
			}
			$v['logbook_count'] = $n;

			if ($age > 31)
			{
				continue;
			}

			$start = strtotime($v['tanggal'].' '.$v['waktu_check_in']);
			$end   = ($v['waktu_check_out'] && $v['status'] === 'Selesai') ? strtotime($v['tanggal'].' '.$v['waktu_check_out']) : $start + 4 * 3600;
			if ($age === 0)
			{
				$end = min($end, strtotime($today.' 14:00'));
			}

			for ($i = 0; $i < $n; $i++)
			{
				$cust  = $this->customers[mt_rand(1, count($this->customers))];
				$t     = $start + (int) (($end - $start) * ($i + 0.5) / $n);
				$items = array();

				if (mt_rand(0, 9) < 7)
				{
					$items[] = array('produk_id' => $sample[array_rand($sample)], 'jenis_item' => 'Sample', 'jumlah' => mt_rand(1, 2));
				}
				if (mt_rand(0, 9) < 4)
				{
					$items[] = array('produk_id' => $tester[array_rand($tester)], 'jenis_item' => 'Tester', 'jumlah' => NULL);
				}
				if (mt_rand(0, 9) < 6 || ! $items)
				{
					$items[] = array('produk_id' => $jual[array_rand($jual)], 'jenis_item' => 'Purchase', 'jumlah' => mt_rand(1, 2));
				}

				// LogBook langsung Valid (validasi TL ditiadakan); nilai acak tetap diambil agar data demo lain tidak bergeser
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
		foreach ($this->logbooks as $lb)
		{
			foreach ($lb['items'] as $it)
			{
				if ($it['jenis_item'] !== 'Purchase')
				{
					continue; // hanya Produk Jual yang punya stok
				}
				$this->stock_movements[] = array(
					'id' => $id++, 'produk_id' => $it['produk_id'], 'store_id' => $lb['store_id'], 'jenis_pergerakan' => 'Keluar', 'jumlah' => $it['jumlah'],
					'sumber' => 'LogBook', 'referensi_id' => $lb['id'], 'catatan' => NULL, 'dicatat_oleh' => $lb['ba_id'], 'waktu' => $lb['dibuat_pada'],
				);
			}
		}

		// [produk, toko, arah, jumlah, sumber, pencatat (6 = Admin Wilayah Kediri, 1 = Admin), waktu, catatan] — hanya Produk Jual
		$manual = array(
			array(1, 1, 'Masuk', 24, 'Penambahan Manual', 6, '-2 days 08:15', 'Kiriman gudang'),
			array(5, 2, 'Masuk', 12, 'Penambahan Manual', 6, '-2 days 08:20', 'Kiriman gudang'),
			array(7, 5, 'Masuk', 18, 'Penambahan Manual', 1, '-5 days 08:00', 'Kiriman gudang'),
			array(3, 1, 'Keluar', 2, 'Penyesuaian', 6, '-4 days 16:40', 'Stok opname: fisik 38, sistem 40.'),
			array(12, 4, 'Masuk', 20, 'Penambahan Manual', 1, '-8 days 08:10', 'Kiriman gudang'),
		);
		foreach ($manual as $m)
		{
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
		mt_srand(crc32('stok-toko'));
		$fixed = array(
			'1-35' => 4, '1-36' => 12, '1-37' => 20, '1-38' => 0, '1-39' => 30, '1-40' => 25,
			'1-23' => 2, '1-24' => 1, '1-25' => 0, '1-1' => 50, '1-2' => 18, '1-3' => 40, '1-4' => 30, '1-5' => 25, '1-6' => 22,
		);
		$rows = array();
		foreach ($this->stores as $s)
		{
			if ( ! $s['status_aktif']) continue;
			foreach ($this->products as $p)
			{
				if ( ! $p['status_aktif']) continue;
				$key = $s['id'].'-'.$p['id'];
				if ($p['jenis'] !== 'Jual' && isset($fixed[$key])) continue; // stok hanya Produk Jual
				if (isset($fixed[$key]))
				{
					$stok = $fixed[$key];
				}
				elseif ($p['jenis'] === 'Sample')
				{
					mt_rand(0, 9) < 2 ? mt_rand(0, 5) : mt_rand(10, 45); // sample tanpa stok — hanya menjaga urutan acak
					continue;
				}
				elseif ($p['jenis'] === 'Tester')
				{
					mt_rand(0, 9) < 1 ? 0 : mt_rand(1, 3); // tester tanpa stok — hanya menjaga urutan acak
					continue;
				}
				else
				{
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
		foreach ($this->users as $u)
		{
			if ($u['role'] === 'tl' && $u['status_aktif'] && (int) $u['kota_id'] === (int) $kota_id) return $u['id'];
		}
		return 1;
	}

	protected function _index($rows)
	{
		$out = array();
		foreach ($rows as $r)
		{
			$out[$r['id']] = $r;
		}
		return $out;
	}
}
