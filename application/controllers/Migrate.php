<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * @property CI_Migration $migration
 * @property Dummy_data   $dummy_data
 */
class Migrate extends CI_Controller {

	public function __construct()
	{
		parent::__construct();
		if ( ! is_cli())
		{
			show_404();
		}
		$this->load->library('migration');
		$this->load->model('login_model'); // Login_model::DEFAULT_PASSWORD untuk akun seed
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
		if ( ! ctype_digit((string) $v))
		{
			$this->_out('Pemakaian: php index.php migrate version <nomor>');
			exit(1);
		}
		if ($this->migration->version((int) $v) === FALSE)
		{
			$this->_out('GAGAL: '.$this->migration->error_string());
			exit(1);
		}
		$this->_out('Database sekarang di versi '.(int) $v.'.');
	}

	public function fresh()
	{
		if (ENVIRONMENT === 'production')
		{
			$this->_out('Ditolak: perintah fresh tidak boleh dijalankan di production.');
			exit(1);
		}
		$this->migration->version(0);
		$this->index();
		$this->seed();
		$this->demo();
	}

	public function seed()
	{
		if ($this->db->count_all('roles') > 0)
		{
			$this->_out('Seed dilewati: tabel roles sudah berisi data.');
			return;
		}

		$this->load->library('dummy_data');
		$dd = $this->dummy_data;

		$this->db->trans_start();

		$role_ids = array();
		foreach ($dd->roles as $key => $r)
		{
			$this->db->insert('roles', array('id' => $r['id'], 'kode' => $key, 'nama_role' => $r['nama_role'], 'deskripsi' => $r['deskripsi']));
			$role_ids[$key] = $r['id'];
		}

		$perm_ids = array();
		foreach ($dd->permissions as $i => $p)
		{
			$this->db->insert('permissions', array('kode_fitur' => $p['kode_fitur'], 'nama_fitur' => $p['nama_fitur'], 'modul' => $p['modul'], 'urutan' => $i + 1));
			$perm_ids[$p['kode_fitur']] = $this->db->insert_id();
		}
		foreach ($dd->role_permissions as $role => $codes)
		{
			foreach ($codes as $code)
			{
				$this->db->insert('role_permissions', array('role_id' => $role_ids[$role], 'permission_id' => $perm_ids[$code]));
			}
		}

		$this->db->insert_batch('cities', array_values($dd->cities));
		$this->db->insert_batch('retailers', array_map(function ($r) { $r['status_aktif'] = (int) $r['status_aktif']; return $r; }, array_values($dd->retailers)));
		$this->db->insert_batch('stores', array_map(function ($s) { $s['status_aktif'] = (int) $s['status_aktif']; return $s; }, array_values($dd->stores)));
		$this->db->insert_batch('products', array_map(function ($p) { unset($p['stok_saat_ini']); $p['status_aktif'] = (int) $p['status_aktif']; return $p; }, array_values($dd->products)));

		$hash = password_hash(Login_model::DEFAULT_PASSWORD, PASSWORD_DEFAULT);
		foreach ($dd->users as $u)
		{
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
		foreach ($dd->user_permissions as $uid => $map)
		{
			foreach ($map as $code => $allow)
			{
				$this->db->insert('user_permissions', array('user_id' => $uid, 'permission_id' => $perm_ids[$code], 'boleh_akses' => (int) $allow));
			}
		}

		$stocks = $dd->store_stock_seed();
		$waktu  = date('Y-m-d H:i:s', strtotime('-30 days 08:00'));
		$moves  = array();
		foreach ($stocks as $s)
		{
			if ($s['stok'] > 0)
			{
				$moves[] = array('produk_id' => $s['produk_id'], 'store_id' => $s['store_id'], 'jenis_pergerakan' => 'Masuk', 'jumlah' => $s['stok'],
					'sumber' => 'Penambahan Manual', 'referensi_id' => NULL, 'catatan' => 'Stok awal toko', 'dicatat_oleh' => 1, 'waktu' => $waktu);
			}
		}
		$this->db->insert_batch('store_stocks', array_map(function ($s) use ($waktu) { return $s + array('diperbarui_pada' => $waktu); }, $stocks));
		foreach (array_chunk($moves, 200) as $chunk)
		{
			$this->db->insert_batch('stock_movements', $chunk);
		}

		$this->db->trans_complete();

		if ( ! $this->db->trans_status())
		{
			$this->_out('Seed GAGAL.');
			exit(1);
		}

		$this->_out('Seed selesai. Akun awal (kata sandi: '.Login_model::DEFAULT_PASSWORD.'):');
		foreach ($dd->users as $u)
		{
			if ($u['status_aktif'])
			{
				$this->_out('  - '.str_pad($dd->roles[$u['role']]['nama_role'], 15).' '.$u['email']);
			}
		}
		$this->_out('Segera ganti kata sandi setelah login pertama.');
	}

	public function demo()
	{
		if ($this->db->count_all('schedules') > 0)
		{
			$this->_out('Demo dilewati: tabel schedules sudah berisi data.');
			return;
		}

		$this->load->library('dummy_data');
		$dd = $this->dummy_data->build();
		$norm = function ($hp) { return preg_replace('/\D/', '', $hp); };

		$this->db->trans_start();

		foreach ($dd->holidays as $h)
		{
			$this->db->insert('holidays', $h);
		}

		$rows = array();
		foreach ($dd->schedules as $s)
		{
			$rows[] = $s;
		}
		foreach (array_chunk($rows, 200) as $chunk)
		{
			$this->db->insert_batch('schedules', $chunk);
		}

		$rows = array();
		foreach ($dd->visits as $v)
		{
			if ( ! $v['waktu_check_in'])
			{
				continue;
			}
			$out = $v['waktu_check_out'] ? $v['tanggal'].' '.$v['waktu_check_out'].($v['status'] === 'Ditutup Otomatis' ? ':59' : ':00') : NULL;
			$rows[] = array(
				'id'                  => $v['id'],
				'schedule_id'         => $v['schedule_id'],
				'ba_id'               => $v['ba_id'],
				'store_id'            => $v['store_id'],
				'tanggal'             => $v['tanggal'],
				'waktu_check_in'      => $v['tanggal'].' '.$v['waktu_check_in'].':00',
				'waktu_check_out'     => $out,
				'jam_absen_eksternal' => $v['jam_absen_eksternal'],
				'status'              => $v['status'],
			);
		}
		foreach (array_chunk($rows, 200) as $chunk)
		{
			$this->db->insert_batch('visits', $chunk);
		}

		$rows = array();
		foreach ($dd->customers as $c)
		{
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
		foreach ($dd->logbooks as $lb)
		{
			$lbs[] = array(
				'id'                => $lb['id'],
				'visit_id'          => $lb['visit_id'],
				'customer_id'       => $lb['customer_id'],
				'nama_customer'     => $lb['nama_customer'],
				'no_hp'             => $norm($lb['no_hp']),
				'alamat'            => $lb['alamat'],
				'kecamatan_kode'    => $lb['kecamatan_kode'],
				'jam_kunjungan'     => $lb['jam_kunjungan'].':00',
				'topik_edukasi'     => $lb['topik_edukasi'],
				// Kebutuhan kulit per kunjungan: umumnya sama dengan profil customer, sesekali tidak ditanyakan
				'kebutuhan_kulit'   => $lb['id'] % 5 === 0 ? NULL : $kebutuhan[$lb['customer_id']],
				// Sesekali BA menulis kebutuhan di luar pilihan
				'kebutuhan_lain'    => $lb['id'] % 7 === 0 ? $lain[$lb['id'] % count($lain)] : NULL,
				'tanggal_follow_up' => $lb['tanggal_follow_up'],
				'catatan_follow_up' => $lb['catatan_follow_up'],
				'status_validasi'   => $lb['status_validasi'],
				'dibuat_pada'       => $lb['dibuat_pada'].':00',
			);
			foreach ($lb['items'] as $it)
			{
				$items[] = array('logbook_id' => $lb['id'], 'produk_id' => $it['produk_id'], 'jenis_item' => $it['jenis_item'], 'jumlah' => $it['jumlah'],
					'harga_satuan' => $it['jenis_item'] === 'Purchase' ? $harga[$it['produk_id']] : NULL);
			}
		}
		foreach (array_chunk($lbs, 200) as $chunk) $this->db->insert_batch('logbooks', $chunk);
		foreach (array_chunk($items, 300) as $chunk) $this->db->insert_batch('logbook_items', $chunk);


		$rows = array();
		foreach ($dd->stock_movements as $m)
		{
			unset($m['id']);
			$m['waktu'] .= ':00';
			$rows[] = $m;
		}
		$this->db->insert_batch('stock_movements', $rows);

		$targets = array();
		foreach (array(date('Y-m-01', strtotime('first day of last month')), date('Y-m-01')) as $periode)
		{
			foreach ($dd->stores as $s)
			{
				if ( ! $s['status_aktif'] || in_array($s['id'], array(9, 10), TRUE)) continue;
				$targets[] = array('periode' => $periode, 'store_id' => $s['id'], 'ba_id' => NULL,
					'kunjungan' => 18, 'logbook' => 120 + ($s['id'] % 3) * 25, 'terjual' => 90 + ($s['id'] % 3) * 20, 'penjualan' => 7500000 + ($s['id'] % 3) * 1500000, 'konversi' => 60,
					'diperbarui_oleh' => $dd->tl_for_kota($s['kota_id']), 'diperbarui_pada' => $periode.' 08:00:00');
			}
			foreach ($dd->bas(TRUE) as $b)
			{
				if ($b['id'] === 15) continue;
				$targets[] = array('periode' => $periode, 'store_id' => NULL, 'ba_id' => $b['id'],
					'kunjungan' => 24, 'logbook' => 180 + ($b['id'] % 3) * 20, 'terjual' => 130 + ($b['id'] % 3) * 20, 'penjualan' => 11000000 + ($b['id'] % 3) * 1500000, 'konversi' => 60,
					'diperbarui_oleh' => $dd->tl_for_kota($b['kota_id']), 'diperbarui_pada' => $periode.' 08:00:00');
			}
		}
		$this->db->insert_batch('kpi_targets', $targets);

		$this->_demo_permohonan($dd);
		$this->_demo_kondisi_tester($dd);

		$this->db->trans_complete();

		if ( ! $this->db->trans_status())
		{
			$this->_out('Demo GAGAL.');
			exit(1);
		}
		$this->_out(sprintf('Data demo dibuat: %d jadwal, %d kunjungan, %d LogBook, %d customer.',
			$this->db->count_all('schedules'), $this->db->count_all('visits'), $this->db->count_all('logbooks'), $this->db->count_all('customers')));
		$this->_out(sprintf('Surat permohonan demo: %d (tanda tangan contoh untuk %d penyetuju & BA).',
			$this->db->count_all('stock_requests'), $this->db->where('ttd_file IS NOT NULL', NULL, FALSE)->count_all_results('users')));
		$this->_out(sprintf('Kondisi tester demo: %d catatan.', $this->db->count_all('tester_conditions')));
	}

	/**
	 * Kondisi tester contoh: sebagian besar baik, ±1/4 bermasalah, sebagian belum pernah dicek.
	 */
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
		// Pencatat: BA di kota toko (kondisi tester diisi BA)
		$ba_by_kota = array();
		foreach ($dd->bas(TRUE) as $b) $ba_by_kota[$b['kota_id']][] = $b['id'];

		// Tester tidak punya stok: semua tester aktif berlaku di semua toko aktif
		$testers = $this->db->select('s.id store_id, p.id produk_id, s.kota_id')->from('stores s')
			->join('products p', "p.jenis = 'Tester' AND p.status_aktif = 1")->where('s.status_aktif', 1)
			->order_by('s.id, p.id')->get()->result_array();
		mt_srand(4242);
		$rows = array();
		foreach ($testers as $i => $t)
		{
			$roll = mt_rand(0, 99);
			if ($roll < 15) continue; // belum pernah dicek
			$k   = $roll < 40 ? $bad[$i % count($bad)] : $good[$i % count($good)];
			$bas = isset($ba_by_kota[$t['kota_id']]) ? $ba_by_kota[$t['kota_id']] : array(1);
			$rows[] = array('store_id' => $t['store_id'], 'produk_id' => $t['produk_id'], 'isi' => $k[0], 'wadah' => $k[1], 'kualitas' => $k[2], 'catatan' => $k[3],
				'dicatat_oleh' => $bas[$i % count($bas)], 'dicatat_pada' => date('Y-m-d H:i:s', strtotime('-'.mt_rand(0, 20).' days '.mt_rand(9, 17).':'.sprintf('%02d', mt_rand(0, 59)))));
		}
		if ($rows) $this->db->insert_batch('tester_conditions', $rows);
	}

	/**
	 * Surat permohonan contoh di semua tahap + tanda tangan contoh.
	 * Penyetuju bertanda tangan: Admin (1), TL Kediri (2), TL Bandung (4), TL Surabaya (5), Admin Wilayah Jawa Timur (6), Manager Retail (7).
	 * Dewi (TL Jombang, 3) sengaja tanpa tanda tangan agar alur "unggah tanda tangan dulu" bisa dicoba;
	 * BA juga bertanda tangan (pemohon), kecuali Putri (11) — untuk mencoba alur "buat tanda tangan dulu" saat membuat surat;
	 * tahap yang tidak punya penyetuju bertanda tangan (TL Jombang, Admin Wilayah di luar Jawa Timur) diwakili Admin.
	 */
	protected function _demo_permohonan($dd)
	{
		$this->load->library('signature');
		mt_srand(crc32('permohonan-'.date('Y-m-d')));
		$ttd = array();
		foreach (array(1, 2, 4, 5, 6, 7) as $uid)
		{
			$ttd[$uid] = $this->_demo_ttd($uid);
			$this->db->where('id', $uid)->update('users', array('ttd_file' => $ttd[$uid], 'ttd_diperbarui' => date('Y-m-d H:i:s', strtotime('-40 days'))));
		}

		foreach ($dd->bas(TRUE) as $ba)
		{
			if ((int) $ba['id'] === 11) continue;
			$ttd[$ba['id']] = $this->_demo_ttd($ba['id']);
			$this->db->where('id', $ba['id'])->update('users', array('ttd_file' => $ttd[$ba['id']], 'ttd_diperbarui' => date('Y-m-d H:i:s', strtotime('-60 days'))));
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
		$pic = array(array('Ibu Lestari', 'Pemilik toko'), array('Bapak Hendro', 'Store manager'), array('Ibu Wulan', 'Kepala toko'));
		// [hari lalu, rencana]: selesai | tolak | tunggu (tahap tunggu berputar per BA)
		$plan    = array(array(18, 'selesai'), array(9, 'tolak'), array(1, 'tunggu'));
		$waiting = array('TL', 'MR', 'AW', 'TOKO');
		$mr      = 7;

		foreach (array_values($dd->bas(TRUE)) as $n => $ba)
		{
			$stores = array_values($dd->stores_in_city($ba['kota_id'], TRUE));
			$tl     = $dd->tl_for_kota($ba['kota_id']);
			$signer = array('TL' => isset($ttd[$tl]) ? $tl : 1, 'MR' => $mr, 'AW' => $dd->cities[$ba['kota_id']]['provinsi_kode'] === '35' ? 6 : 1); // Fajar = Admin Wilayah Jawa Timur
			foreach ($plan as $i => $pl)
			{
				$stop  = $pl[1] === 'tunggu' ? $waiting[($n + $i) % 4] : NULL;
				$jual  = $pl[1] === 'selesai' ? $n % 2 === 0 : ($stop === 'AW' || $stop === 'TOKO' || mt_rand(0, 1) === 1);
				$at    = date('Y-m-d H:i:s', strtotime('-'.$pl[0].' days '.(8 + $i).':'.sprintf('%02d', mt_rand(0, 59))));
				$store = $stores[($ba['id'] + $i) % count($stores)];
				$this->db->insert('stock_requests', array('ba_id' => $ba['id'], 'store_id' => $store['id'], 'keperluan' => $needs[($ba['id'] + $i) % count($needs)],
						'ttd_pemohon_file' => isset($ttd[$ba['id']]) ? $ttd[$ba['id']] : NULL,
					'jalur' => $jual ? 'jual' : 'standar', 'status' => 'Menunggu', 'tahap' => 'TL', 'dibuat_pada' => $at));
				$id = $this->db->insert_id();
				$this->db->where('id', $id)->update('stock_requests', array('nomor' => sprintf('PMH/%s/%s/%04d', $dd->cities[$ba['kota_id']]['kode_kota'], date('Y/m', strtotime($at)), $id)));

				// Isi surat (jalur jual selalu memuat minimal satu produk jual)
				$qty = array('Tester' => array(1, 3, 1), 'Sample' => array(20, 100, 10), 'Jual' => array(6, 24, 6));
				foreach (array('Tester', 'Sample', 'Jual') as $j)
				{
					if ($j === 'Jual' ? ! $jual : ($j === 'Tester' && mt_rand(0, 9) < 4)) continue;
					foreach ((array) array_rand(array_flip($by_type[$j]), mt_rand(1, 3)) as $pid)
					{
						$q = $qty[$j];
						$this->db->insert('stock_request_items', array('request_id' => $id, 'produk_id' => $pid, 'jumlah' => mt_rand($q[0] / $q[2], $q[1] / $q[2]) * $q[2],
							'catatan' => $j === 'Tester' && mt_rand(0, 1) ? 'Tester lama rusak' : NULL));
					}
				}

				// Jalankan tahap: setujui sampai tahap berhenti / ditolak / selesai
				$steps = $jual ? array('TL', 'MR', 'AW', 'TOKO') : array('TL', 'MR');
				$reject = $pl[1] === 'tolak' ? ($n % 2 ? 'MR' : 'TL') : NULL;
				$t = strtotime($at);
				foreach ($steps as $k => $step)
				{
					$t += 3 * 3600;
					$when = date('Y-m-d H:i:s', $t);
					if ($step === $stop)
					{
						$this->db->where('id', $id)->update('stock_requests', array('tahap' => $step));
						break;
					}
					if ($step === 'TOKO')
					{
						$p = $pic[$store['id'] % count($pic)];
						$this->db->where('id', $id)->update('stock_requests', array('status' => 'Disetujui', 'tahap' => NULL, 'ttd_toko_file' => $this->_demo_ttd($store['id'], TRUE),
							'ttd_toko_nama' => $p[0], 'ttd_toko_jabatan' => $p[1], 'ttd_toko_pada' => $when, 'diputuskan_oleh' => $signer['AW'], 'diputuskan_pada' => $when));
						$aw = $dd->cities[$ba['kota_id']]['provinsi_kode'] === '35' ? array('fajar.aw@primaderma.id') : array();
						$to = array_merge($dd->cities[$ba['kota_id']]['email_distributor'] ? array($dd->cities[$ba['kota_id']]['email_distributor']) : array(), $aw);
						$this->db->insert('email_log', array('request_id' => $id, 'penerima' => $to ? implode(', ', $to) : '-',
							'subjek' => 'Surat Permohonan Produk (demo)', 'status' => $to ? 'Disimpan' : 'Gagal',
							'keterangan' => $to ? 'Data demo — SMTP belum diatur, email disimpan di outbox.' : 'Tidak ada penerima: email distributor kota '.$dd->cities[$ba['kota_id']]['nama_kota'].' dan email Admin Wilayah belum diatur.',
							'dikirim_oleh' => $ba['id'], 'dibuat_pada' => $when));
						break;
					}
					$tolak = $step === $reject;
					$this->db->insert('stock_request_approvals', array('request_id' => $id, 'tahap' => $step, 'user_id' => $signer[$step],
						'keputusan' => $tolak ? 'Ditolak' : 'Disetujui', 'alasan' => $tolak ? $reasons[$step] : NULL, 'ttd_file' => $tolak ? NULL : $ttd[$signer[$step]], 'waktu' => $when));
					$last = $k === count($steps) - 1;
					if ($tolak || $last)
					{
						$this->db->where('id', $id)->update('stock_requests', array('status' => $tolak ? 'Ditolak' : 'Disetujui', 'tahap' => NULL,
							'diputuskan_oleh' => $signer[$step], 'diputuskan_pada' => $when, 'alasan_penolakan' => $tolak ? $reasons[$step] : NULL));
						break;
					}
					$this->db->where('id', $id)->update('stock_requests', array('tahap' => $steps[$k + 1]));
				}
			}
		}
	}

	/** Gambar tanda tangan contoh (coretan halus) → nama file di folder tanda tangan. $toko: gaya TTD pihak toko */
	protected function _demo_ttd($uid, $toko = FALSE)
	{
		$w = 360; $h = 120;
		$im = imagecreatetruecolor($w, $h);
		imagesavealpha($im, TRUE);
		imagealphablending($im, FALSE);
		imagefill($im, 0, 0, imagecolorallocatealpha($im, 255, 255, 255, 127));
		imagealphablending($im, TRUE);
		imageantialias($im, TRUE);
		$ink = $toko ? imagecolorallocate($im, 25, 25, 28) : imagecolorallocate($im, 30, 41, 120); // toko: tinta hitam
		imagesetthickness($im, 3);
		mt_srand($uid * ($toko ? 104729 : 7919));
		$prev = NULL;
		$loops = $toko ? mt_rand(5, 7) : mt_rand(3, 5);
		for ($t = 0; $t <= 1; $t += 0.004)
		{
			$x = 40 + $t * ($w - 80) + 16 * sin($t * $loops * 2 * M_PI);
			$y = $h / 2 - 8 + 34 * sin($t * $loops * 2 * M_PI + $uid) * (1 - 0.5 * $t) + 10 * sin($t * 23);
			if ($prev) imageline($im, (int) $prev[0], (int) $prev[1], (int) $x, (int) $y, $ink);
			$prev = array($x, $y);
		}
		imageline($im, 40, $h - 22, $w - 40, $h - 30, $ink); // garis bawah (margin kiri = kanan)
		$name = $uid.'_'.bin2hex(random_bytes(8)).'.png';
		imagepng($im, $this->signature->dir().$name);
		imagedestroy($im);
		return $name;
	}

	protected function _out($msg)
	{
		echo $msg.PHP_EOL;
	}
}
