<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * @property CI_Migration $migration
 * @property Dummy_data   $dummy_data
 */
class Migrate extends CI_Controller {

	const DEMO_DISTRIBUTOR_EMAIL = 'order@sakajaya.example.com';
	const DEMO_WAREHOUSE_EMAIL   = 'gudang@primaderma.example.com';

	public function __construct()
	{
		parent::__construct();
		if ( ! is_cli())
		{
			show_404();
		}
		$this->load->library('migration');
		$this->load->model('login_model');
	}

	public function index()
	{
		if ($this->migration->latest() === FALSE)
		{
			$this->_out('GAGAL: '.$this->migration->error_string());
			exit(1);
		}
		$this->_out('Migrasi selesai (versi '.$this->db->select('version')->get('migrations')->row()->version.').');
	}

	public function version($v = NULL)
	{
		if ( ! ctype_digit((string) $v)){
			$this->_out('Pemakaian: php index.php migrate version <nomor>');
			exit(1);
		}
		if ($this->migration->version((int) $v) === FALSE){
			$this->_out('GAGAL: '.$this->migration->error_string());
			exit(1);
		}
		$this->_out('Database sekarang di versi '.(int) $v.'.');
	}

	public function fresh()
	{
		$this->_ensure_test_database('migrate fresh');
		$this->migration->version(0);
		$this->index();
		$this->_seed_access();
		$this->demo();
	}

	public function seed()
	{
		$this->_seed_access();
		$admin_role = (int) $this->db->get_where('roles', array('kode' => 'admin'))->row()->id;
		if ($this->db->where('role_id', $admin_role)->count_all_results('users') > 0){
			$this->_out('Akun Admin sudah ada — tidak dibuat lagi.');
			return;
		}
		$this->_create_admin($admin_role, getenv('PF_ADMIN_EMAIL') ?: 'admin@primaderma.id', getenv('PF_ADMIN_NAME') ?: 'Administrator');
	}

	protected function _seed_access()
	{
		if ($this->db->count_all('roles') > 0){
			$this->_out('Hak akses dilewati: tabel roles sudah berisi data.');
			return;
		}
		$this->config->load('access', TRUE);
		$access = $this->config->item('access');
		foreach ($access['roles'] as $kode => $role){
			$this->db->insert('roles', array('id' => $role['id'], 'kode' => $kode, 'nama_role' => $role['nama_role'], 'deskripsi' => $role['deskripsi']));
		}
		foreach ($access['permissions'] as $i => $permission){
			$this->db->insert('permissions', $permission + array('urutan' => $i + 1));
		}
		$permission_ids = $this->_permission_ids();
		foreach ($access['role_permissions'] as $role => $codes){
			foreach ($codes as $code){
				$this->db->insert('role_permissions', array('role_id' => $access['roles'][$role]['id'], 'permission_id' => $permission_ids[$code]));
			}
		}
		$this->_out('Hak akses dibuat: '.count($access['roles']).' role, '.count($access['permissions']).' permission.');
	}

	/** @return array */
	protected function _permission_ids()
	{
		return array_column($this->db->select('id, kode_fitur')->get('permissions')->result_array(), 'id', 'kode_fitur');
	}

	protected function _create_admin($role_id, $email, $name)
	{
		$this->load->model('password_model');
		$password = Password_model::random(12);
		$this->db->insert('users', array('nama_lengkap' => $name, 'email' => strtolower($email), 'kata_sandi' => password_hash($password, PASSWORD_DEFAULT),
			'wajib_ganti_sandi' => 1, 'role_id' => $role_id, 'status_aktif' => 1, 'dibuat_pada' => date('Y-m-d H:i:s')));
		$this->_out('Akun Admin dibuat:');
		$this->_out('  email      : '.strtolower($email));
		$this->_out('  kata sandi : '.$password.'   (hanya ditampilkan sekali — wajib diganti saat login pertama)');
	}

	public function demo()
	{
		$this->_ensure_test_database('migrate demo');
		if ($this->db->count_all('logbooks') > 0){
			$this->_out('Demo dilewati: tabel logbooks sudah berisi data.');
			return;
		}

		$this->load->library('dummy_data');
		$this->_demo_master($this->dummy_data);
		$dd = $this->dummy_data->build();
		$norm = function ($hp) { return preg_replace('/\D/', '', $hp); };

		$this->db->trans_start();

		$used = array_flip(array_column($dd->logbooks, 'visit_id'));
		$rows = array();
		foreach ($dd->visits as $v){
			if (isset($used[$v['id']])) $rows[] = array('id' => $v['id'], 'ba_id' => $v['ba_id'], 'store_id' => $v['store_id'], 'tanggal' => $v['tanggal']);
		}
		foreach (array_chunk($rows, 200) as $chunk){
			$this->db->insert_batch('visits', $chunk);
		}

		$rows = array();
		foreach ($dd->customers as $c){
			$rows[] = array('id' => $c['id'], 'nama_customer' => $c['nama_customer'], 'no_hp' => $norm($c['no_hp']), 'alamat' => $c['alamat'], 'kecamatan_kode' => $c['kecamatan_kode'],
				'gender' => $c['gender'], 'tanggal_lahir' => $c['tanggal_lahir'], 'tipe_kulit' => $c['tipe_kulit'], 'kebutuhan_kulit' => $c['kebutuhan_kulit'],
				'skincare_sebelumnya' => $c['skincare_sebelumnya'], 'dibuat_pada' => $c['dibuat_pada'].' 10:00:00');
		}
		$this->db->insert_batch('customers', $rows);

		$lbs = array();
		$items = array();
		$harga = array_column($dd->products, 'harga', 'id');
		$kebutuhan = array_column($dd->customers, 'kebutuhan_kulit', 'id');
		$lain = array('Kulit gatal setelah pakai sabun mandi', 'Ingin produk tanpa pewangi', 'Mudah berminyak di dahi saat siang', 'Bekas luka kecil di pipi');
		foreach ($dd->logbooks as $lb){
			$lbs[] = array(
				'id'                => $lb['id'],
				'visit_id'          => $lb['visit_id'],
				'tanggal'           => $dd->visits[$lb['visit_id']]['tanggal'],
				'customer_id'       => $lb['customer_id'],
				'nama_customer'     => $lb['nama_customer'],
				'no_hp'             => $norm($lb['no_hp']),
				'alamat'            => $lb['alamat'],
				'kecamatan_kode'    => $lb['kecamatan_kode'],
				'jam_kunjungan'     => $lb['jam_kunjungan'].':00',
				'topik_edukasi'     => $lb['topik_edukasi'],
				'kebutuhan_kulit'   => $lb['id'] % 5 === 0 ? NULL : $kebutuhan[$lb['customer_id']],
				'kebutuhan_lain'    => $lb['id'] % 7 === 0 ? $lain[$lb['id'] % count($lain)] : NULL,
				'tanggal_follow_up' => $lb['tanggal_follow_up'],
				'catatan_follow_up' => $lb['catatan_follow_up'],
				'status_validasi'   => $lb['status_validasi'],
				'dibuat_pada'       => $lb['dibuat_pada'].':00',
			);
			foreach ($lb['items'] as $it){
				$items[] = array('logbook_id' => $lb['id'], 'produk_id' => $it['produk_id'], 'jenis_item' => $it['jenis_item'], 'jumlah' => $it['jumlah'],
					'harga_satuan' => $it['jenis_item'] === 'Purchase' ? $harga[$it['produk_id']] : NULL);
			}
		}
		foreach (array_chunk($lbs, 200) as $chunk) $this->db->insert_batch('logbooks', $chunk);
		foreach (array_chunk($items, 300) as $chunk) $this->db->insert_batch('logbook_items', $chunk);
		$this->load->model('logbook_model');
		$this->logbook_model->refresh_summaries();
		if ( ! class_exists('Migration_Customer_bergabung', FALSE)) require_once APPPATH.'migrations/032_customer_bergabung.php';
		foreach (Migration_Customer_bergabung::backfill() as $sql) $this->db->query($sql); // kode & asal bergabung customer demo
		if ( ! class_exists('Migration_Customer_toko', FALSE)) require_once APPPATH.'migrations/034_customer_toko.php';
		foreach (Migration_Customer_toko::backfill() as $sql) $this->db->query($sql); // toko yang pernah didatangi customer demo


		$rows = array();
		foreach ($dd->stock_movements as $m){
			unset($m['id']);
			$m['waktu'] .= ':00';
			$rows[] = $m;
		}
		$this->db->insert_batch('stock_movements', $rows);

		$targets = array();
		foreach (array(date('Y-m-01', strtotime('first day of last month')), date('Y-m-01')) as $periode){
			$now = $periode === date('Y-m-01');
			foreach ($dd->bas(TRUE) as $b){   // target hanya per BA (migrasi 057)
				if ($b['id'] === 15) continue;
				$targets[] = array('periode' => $periode, 'ba_id' => $b['id'],
					'konsumen' => $now ? 90 : 85, 'terjual' => 130 + ($b['id'] % 3) * 20, 'penjualan' => 11000000 + ($b['id'] % 3) * 1500000, 'konversi' => 60,
					'diperbarui_oleh' => $dd->tl_for_kota($b['kota_id']), 'diperbarui_pada' => $periode.' 08:00:00');
			}
		}
		$this->db->insert_batch('kpi_targets', $targets);

		$this->_demo_settings();
		$this->_demo_permohonan($dd);
		$this->_demo_stok_tl();
		$this->_demo_kondisi_tester($dd);
		$this->_demo_toko_hari_ini();
		if ( ! class_exists('Migration_Tester_kewajaran', FALSE)) require_once APPPATH.'migrations/041_tester_kewajaran.php';
		foreach (Migration_Tester_kewajaran::backfill() as $sql) $this->db->query($sql); // riwayat kondisi tester demo

		$this->db->trans_complete();

		if ( ! $this->db->trans_status()){
			$this->_out('Demo GAGAL.');
			exit(1);
		}
		$this->_out(sprintf('Data demo dibuat: %d hari kerja BA, %d LogBook, %d customer.',
			$this->db->count_all('visits'), $this->db->count_all('logbooks'), $this->db->count_all('customers')));
		$this->_out(sprintf('Surat permohonan demo: %d (tanda tangan contoh untuk %d penyetuju & BA).',
			$this->db->count_all('stock_requests'), $this->db->where('tanda_tangan_url IS NOT NULL', NULL, FALSE)->count_all_results('users')));
		$this->_out(sprintf('Kondisi tester demo: %d catatan.', $this->db->count_all('tester_conditions')));
	}

	/** Stok awal sample & tester tiap TL demo — surat Sample & Tester baru dipesan dari sini (migrasi 126) */
	protected function _demo_stok_tl()
	{
		$this->db->query("INSERT INTO tl_stocks (user_id, produk_id, on_hand, reserved, diperbarui_pada)
			SELECT u.id, p.id, 200, 0, NOW() FROM users u JOIN roles r ON r.id = u.role_id AND r.kode = 'tl'
			JOIN products p ON p.jenis IN ('Sample', 'Tester') AND p.status_aktif = 1");
		$this->db->query("INSERT INTO tl_stock_moves (user_id, produk_id, jenis, jumlah, saldo, catatan, pada)
			SELECT user_id, produk_id, 'Penyesuaian Admin', on_hand, on_hand, 'Stok awal', diperbarui_pada FROM tl_stocks");
	}

	protected function _demo_master($dd)
	{
		$this->db->trans_start();
		$this->db->insert_batch('cities', array_values($dd->cities));
		$this->db->insert_batch('retailers', array_map(function ($r) { $r['status_aktif'] = (int) $r['status_aktif']; return $r; }, array_values($dd->retailers)));
		$this->db->insert_batch('stores', array_map(function ($s) { $s['status_aktif'] = (int) $s['status_aktif']; return $s; }, array_values($dd->stores)));

		$role_ids = array_column($this->db->select('id, kode')->get('roles')->result_array(), 'id', 'kode');
		$hash = password_hash(Login_model::DEFAULT_PASSWORD, PASSWORD_DEFAULT);
		foreach ($dd->users as $u){
			$this->db->insert('users', array(
				'id'           => $u['id'],
				'nama_lengkap' => $u['nama_lengkap'],
				'email'        => $u['email'],
				'kata_sandi'   => $hash,
				'role_id'      => $role_ids[$u['role']],
				'kota_id'      => $u['kota_id'],
				'provinsi_kode' => isset($u['provinsi_kode']) ? $u['provinsi_kode'] : NULL,
				'no_hp'        => preg_replace('/\D/', '', $u['no_hp']),
				'status_aktif' => (int) $u['status_aktif'],
				'dibuat_pada'  => $u['dibuat_pada'],
			));
		}
		if ( ! class_exists('Migration_Tl_multi_kota', FALSE)) require_once APPPATH.'migrations/042_tl_multi_kota.php';
		$this->db->query(Migration_Tl_multi_kota::backfill());   // kota TL demo → user_cities
		if ( ! class_exists('Migration_Ba_multi_kota', FALSE)) require_once APPPATH.'migrations/065_ba_multi_kota.php';
		$this->db->query(Migration_Ba_multi_kota::backfill());   // kota BA demo → user_cities
		$this->db->query("INSERT IGNORE INTO store_ba (store_id, user_id, ditetapkan_pada) SELECT s.id, uc.user_id, NOW() FROM stores s
			JOIN user_cities uc ON uc.kota_id = s.kota_id JOIN users u ON u.id = uc.user_id
			JOIN roles r ON r.id = u.role_id AND r.kode = 'ba'
			WHERE s.status_aktif = 1");   // demo: BA bertugas di semua toko aktif kotanya (migrasi 066)
		$permission_ids = $this->_permission_ids();
		foreach ($dd->user_permissions as $uid => $map){
			foreach ($map as $code => $allow){
				$this->db->insert('user_permissions', array('user_id' => $uid, 'permission_id' => $permission_ids[$code], 'boleh_akses' => (int) $allow));
			}
		}

		$stocks = $dd->store_stock_seed();
		$waktu  = date('Y-m-d H:i:s', strtotime('-30 days 08:00'));
		$moves  = array();
		foreach ($stocks as $s){
			if ($s['stok'] > 0){
				$moves[] = array('produk_id' => $s['produk_id'], 'store_id' => $s['store_id'], 'jenis_pergerakan' => 'Masuk', 'jumlah' => $s['stok'],
					'sumber' => 'Penambahan Manual', 'referensi_id' => NULL, 'catatan' => 'Stok awal toko', 'dicatat_oleh' => 1, 'waktu' => $waktu);
			}
		}
		$this->db->insert_batch('store_stocks', array_map(function ($s) use ($waktu) { return $s + array('diperbarui_pada' => $waktu); }, $stocks));
		foreach (array_chunk($moves, 200) as $chunk){
			$this->db->insert_batch('stock_movements', $chunk);
		}
		$this->db->trans_complete();
		if ( ! $this->db->trans_status()){
			$this->_out('Data master demo GAGAL.');
			exit(1);
		}
		$this->_out('Akun demo: '.count($dd->users).' akun (kata sandi '.Login_model::DEFAULT_PASSWORD.'), '.count($dd->stores).' toko di '.count($dd->cities).' kota.');
	}

	protected function _ensure_test_database($command)
	{
		if (ENVIRONMENT !== 'production' && preg_match('/_test$/', $this->db->database)) return;
		$this->_out('Ditolak: '.$command.' hanya untuk database uji (nama berakhiran _test). Database sekarang: '.$this->db->database);
		exit(1);
	}

	protected function _demo_toko_hari_ini()
	{
		$fixed = $this->db->escape(date('Y-m-d')).', '.$this->db->escape(date('Y-m-d 07:30:00'));
		$users = "FROM users u JOIN roles r ON r.id = u.role_id WHERE u.status_aktif = 1 AND r.kode = 'ba'";
		$this->db->query("INSERT INTO daily_stores (user_id, store_id, tanggal, dipilih_pada) SELECT u.id, (SELECT v.store_id FROM visits v WHERE v.ba_id = u.id ORDER BY v.tanggal DESC, v.id DESC LIMIT 1) AS s, $fixed $users HAVING s IS NOT NULL");
		$this->db->query("INSERT INTO daily_stores (user_id, store_id, tanggal, dipilih_pada) SELECT u.id, (SELECT MIN(s.id) FROM stores s WHERE s.kota_id = u.kota_id AND s.status_aktif = 1) AS s, $fixed $users
			AND NOT EXISTS (SELECT 1 FROM daily_stores d WHERE d.user_id = u.id) HAVING s IS NOT NULL");
	}

	protected function _demo_kondisi_tester($dd)
	{
		$bad = array(
			array('Hampir habis', 'Baik', 'Baik', NULL),
			array('Setengah', 'Retak/rusak', 'Baik', 'Tutup retak, isi masih bisa dipakai.'),
			array('Habis', 'Kotor/kusam', 'Baik', 'Sudah kosong, perlu tester baru.'),
			array('Masih banyak', 'Tutup/pump hilang', 'Baik', 'Pump hilang, customer sulit mencoba.'),
			array('Setengah', 'Baik', 'Berubah warna/bau', 'Warna menguning, sementara tidak dicobakan.'),
			array('Hampir habis', 'Kotor/kusam', 'Kedaluwarsa', NULL),
		);
		$good = array(array('Masih banyak', 'Baik', 'Baik', NULL), array('Setengah', 'Baik', 'Baik', NULL), array('Masih banyak', 'Kotor/kusam', 'Baik', 'Sudah dilap.'));
		$ba_by_kota = array();
		foreach ($dd->bas(TRUE) as $b) $ba_by_kota[$b['kota_id']][] = $b['id'];

		$testers = $this->db->select('s.id store_id, p.id produk_id, s.kota_id')->from('stores s')
			->join('products p', "p.jenis = 'Tester' AND p.status_aktif = 1")->where('s.status_aktif', 1)
			->order_by('s.id, p.id')->get()->result_array();
		Dummy_data::seed('kondisi-tester');
		$rows = array();
		foreach ($testers as $i => $t){
			$roll = mt_rand(0, 99);
			if ($roll < 15) continue;
			$k   = $roll < 40 ? $bad[$i % count($bad)] : $good[$i % count($good)];
			$bas = isset($ba_by_kota[$t['kota_id']]) ? $ba_by_kota[$t['kota_id']] : array(1);
			$rows[] = array('store_id' => $t['store_id'], 'produk_id' => $t['produk_id'], 'isi' => $k[0], 'wadah' => $k[1], 'kualitas' => $k[2], 'catatan' => $k[3],
				'dicatat_oleh' => $bas[$i % count($bas)], 'dicatat_pada' => date('Y-m-d H:i:s', strtotime('-'.mt_rand(0, 20).' days '.mt_rand(9, 17).':'.sprintf('%02d', mt_rand(0, 59)))));
		}
		if ($rows) $this->db->insert_batch('tester_conditions', $rows);
	}

	protected function _demo_permohonan($dd)
	{
		$this->load->library('signature');
		Dummy_data::seed('permohonan');
		$ttd = array();
		foreach (array(1, 2, 4, 5, 7) as $uid){
			$ttd[$uid] = $this->_demo_ttd($uid);
			$this->db->where('id', $uid)->update('users', array('tanda_tangan_url' => $ttd[$uid], 'ttd_diperbarui' => date('Y-m-d H:i:s', strtotime('-40 days'))));
		}

		foreach ($dd->bas(TRUE) as $ba){
			if ((int) $ba['id'] === 11) continue;
			$ttd[$ba['id']] = $this->_demo_ttd($ba['id']);
			$this->db->where('id', $ba['id'])->update('users', array('tanda_tangan_url' => $ttd[$ba['id']], 'ttd_diperbarui' => date('Y-m-d H:i:s', strtotime('-60 days'))));
		}

		$by_type = array();
		foreach ($dd->products as $p) $by_type[$p['jenis']][] = $p['id'];
		$needs = array(
			'Stok sample untuk dibagikan ke customer baru sudah menipis, sedangkan kunjungan minggu depan padat.',
			'Tester lama sudah habis / rusak, customer sering menanyakan produk untuk dicoba.',
			'Penjualan sunscreen sedang tinggi, stok produk jual di toko perlu ditambah.',
			'Persiapan promo akhir bulan di toko.',
		);
		$reasons = array('TL' => 'Stok gudang tester sedang kosong, ajukan kembali minggu depan.', 'MR' => 'Jumlah produk terlalu banyak untuk satu toko, mohon disesuaikan dengan penjualan bulan lalu.');
		$plan    = array(array(18, 'selesai'), array(9, 'tolak'), array(1, 'tunggu'));
		$waiting = array('TL', 'MR');
		$mr      = 7;

		foreach (array_values($dd->bas(TRUE)) as $n => $ba){
			$stores = array_values($dd->stores_in_city($ba['kota_id'], TRUE));
			$tl     = $dd->tl_for_kota($ba['kota_id']);
			$signer = array('TL' => isset($ttd[$tl]) ? $tl : 1, 'MR' => $mr);
			foreach ($plan as $i => $pl){
				$stop  = $pl[1] === 'tunggu' ? $waiting[($n + $i) % 2] : NULL;
				$jual  = $pl[1] === 'selesai' ? $n % 2 === 0 : mt_rand(0, 1) === 1;
				$at    = date('Y-m-d H:i:s', strtotime('-'.$pl[0].' days '.(8 + $i).':'.sprintf('%02d', mt_rand(0, 59))));
				$store = $stores[($ba['id'] + $i) % count($stores)];
				$this->db->insert('stock_requests', array('ba_id' => $ba['id'], 'store_id' => $store['id'], 'keperluan' => $needs[($ba['id'] + $i) % count($needs)],
						'ttd_pemohon_file' => isset($ttd[$ba['id']]) ? $ttd[$ba['id']] : NULL,
					'jalur' => $jual ? 'jual' : 'standar', 'status' => 'Menunggu', 'tahap' => 'TL', 'dibuat_pada' => $at));
				$id = $this->db->insert_id();
				$this->db->where('id', $id)->update('stock_requests', array('nomor' => sprintf('PMH/%s/%s/%04d', $dd->cities[$ba['kota_id']]['kode_kota'], date('Y/m', strtotime($at)), $id)));

				$qty = array('Tester' => array(1, 3, 1), 'Sample' => array(20, 100, 10), 'Jual' => array(6, 24, 6));
				foreach (array('Tester', 'Sample', 'Jual') as $j){
					if ($j === 'Jual' ? ! $jual : ($j === 'Tester' && mt_rand(0, 9) < 4)) continue;
					foreach ((array) array_rand(array_flip($by_type[$j]), mt_rand(1, 3)) as $pid){
						$q = $qty[$j];
						$this->db->insert('stock_request_items', array('request_id' => $id, 'produk_id' => $pid, 'jumlah' => mt_rand($q[0] / $q[2], $q[1] / $q[2]) * $q[2],
							'catatan' => $j === 'Tester' && mt_rand(0, 1) ? 'Tester lama rusak' : NULL));
					}
				}

				$steps = array('TL', 'MR');
				$reject = $pl[1] === 'tolak' ? ($n % 2 ? 'MR' : 'TL') : NULL;
				$t = strtotime($at);
				foreach ($steps as $k => $step){
					$t += 3 * 3600;
					$when = date('Y-m-d H:i:s', $t);
					if ($step === $stop){
						$this->db->where('id', $id)->update('stock_requests', array('tahap' => $step));
						break;
					}
					$tolak = $step === $reject;
					$this->db->insert('stock_request_approvals', array('request_id' => $id, 'tahap' => $step, 'user_id' => $signer[$step],
						'keputusan' => $tolak ? 'Ditolak' : 'Disetujui', 'alasan' => $tolak ? $reasons[$step] : NULL, 'ttd_file' => $tolak ? NULL : $ttd[$signer[$step]], 'waktu' => $when));
					$last = $k === count($steps) - 1;
					if ($tolak || $last){
						$this->db->where('id', $id)->update('stock_requests', array('status' => $tolak ? 'Ditolak' : 'Disetujui', 'tahap' => NULL,
							'diputuskan_oleh' => $signer[$step], 'diputuskan_pada' => $when, 'alasan_penolakan' => $tolak ? $reasons[$step] : NULL));
						if ( ! $tolak) $this->_demo_email(array('id' => $id, 'kota' => $dd->cities[$ba['kota_id']], 'oleh' => $signer[$step], 'waktu' => $when, 'jual' => $jual, 'n' => $n));   // disetujui MR → distributor / gudang
						break;
					}
					$this->db->where('id', $id)->update('stock_requests', array('tahap' => $steps[$k + 1]));
				}
			}
		}
	}

	/** Pengaturan email demo (halaman Pengaturan, migrasi 045) */
	protected function _demo_settings()
	{
		$this->db->replace('app_settings', array('kunci' => 'email_distributor_bawaan', 'nilai' => self::DEMO_DISTRIBUTOR_EMAIL, 'diperbarui_oleh' => 1, 'diperbarui_pada' => date('Y-m-d H:i:s', strtotime('-30 days'))));
		$this->db->replace('app_settings', array('kunci' => 'email_gudang', 'nilai' => self::DEMO_WAREHOUSE_EMAIL, 'diperbarui_oleh' => 1, 'diperbarui_pada' => date('Y-m-d H:i:s', strtotime('-30 days'))));
	}

	/** Email surat Produk Jual demo: email distributor kota, atau email distributor bawaan di Pengaturan */
	/** Tester & Sample: cara kirim bergantian (jasa ekspedisi ber-resi / diantar Team Leader, migrasi 047 & 053) & email ke gudang */
	protected function _demo_email(array $letter)
	{
		$to = $letter['jual'] ? ($letter['kota']['email_distributor'] ?: self::DEMO_DISTRIBUTOR_EMAIL) : self::DEMO_WAREHOUSE_EMAIL;
		$ship = $letter['n'] % 2 ? array('cara_kirim' => 'Ekspedisi', 'ekspedisi' => $letter['n'] % 4 === 1 ? 'Pandu' : 'JNE', 'no_resi' => 'PND'.(880000 + $letter['id'])) : array('cara_kirim' => 'Antar', 'pengantar' => 'TL');
		if ( ! $letter['jual']) $this->db->where('id', $letter['id'])->update('stock_requests', $ship);
		$this->db->insert('email_log', array('request_id' => $letter['id'], 'penerima' => $to, 'subjek' => 'Surat Permohonan (demo)', 'status' => 'Disimpan',
			'keterangan' => 'Data demo — SMTP belum diatur, email disimpan di outbox.', 'dikirim_oleh' => $letter['oleh'], 'dibuat_pada' => $letter['waktu']));
	}

	protected function _demo_ttd($uid, $toko = FALSE)
	{
		$w = 360; $h = 120;
		$im = imagecreatetruecolor($w, $h);
		imagesavealpha($im, TRUE);
		imagealphablending($im, FALSE);
		imagefill($im, 0, 0, imagecolorallocatealpha($im, 255, 255, 255, 127));
		imagealphablending($im, TRUE);
		imageantialias($im, TRUE);
		$ink = $toko ? imagecolorallocate($im, 25, 25, 28) : imagecolorallocate($im, 30, 41, 120);
		imagesetthickness($im, 3);
		mt_srand($uid * ($toko ? 104729 : 7919));
		$prev = NULL;
		$loops = $toko ? mt_rand(5, 7) : mt_rand(3, 5);
		for ($t = 0; $t <= 1; $t += 0.004){
			$x = 40 + $t * ($w - 80) + 16 * sin($t * $loops * 2 * M_PI);
			$y = $h / 2 - 8 + 34 * sin($t * $loops * 2 * M_PI + $uid) * (1 - 0.5 * $t) + 10 * sin($t * 23);
			if ($prev) imageline($im, (int) $prev[0], (int) $prev[1], (int) $x, (int) $y, $ink);
			$prev = array($x, $y);
		}
		imageline($im, 40, $h - 22, $w - 40, $h - 30, $ink);
		$path = $this->signature->store($im);
		imagedestroy($im);
		return $path;
	}

	protected function _out($msg)
	{
		echo $msg.PHP_EOL;
	}
}
