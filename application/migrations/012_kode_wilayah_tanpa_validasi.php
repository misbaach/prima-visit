<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * 1. Kode barang wajib & unik per produk (produk lama diberi kode sementara JL-/TS-/SM-nnn).
 * 2. Wilayah administrasi (provinsi, kab/kota, kecamatan — Kepmendagri 2025) dari application/data/wilayah.tsv.
 * 3. Profil customer: gender, tanggal lahir, tipe kulit, kebutuhan kulit, skincare sebelumnya, kecamatan.
 * 4. Validasi LogBook ditiadakan: semua LogBook = Valid, tabel logbook_validations dihapus.
 * 5. Tester tanpa stok: stok & riwayat pergerakan tester dihapus (yang dicatat hanya kondisinya).
 * 6. Role baru Admin Wilayah; stok Sample/Jual & kondisi tester hanya Admin / Admin Wilayah (BA & TL lihat saja).
 */
class Migration_Kode_wilayah_tanpa_validasi extends CI_Migration {

	protected $opt = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';

	public function up()
	{
		/* ---- 1. Kode barang ---- */
		$this->db->query('ALTER TABLE products ADD COLUMN kode_barang VARCHAR(30) NULL AFTER id');
		$prefix = array('Jual' => 'JL', 'Tester' => 'TS', 'Sample' => 'SM');
		$n = array();
		foreach ($this->db->order_by('id')->get('products')->result_array() as $p)
		{
			$n[$p['jenis']] = isset($n[$p['jenis']]) ? $n[$p['jenis']] + 1 : 1;
			$this->db->where('id', $p['id'])->update('products', array('kode_barang' => sprintf('%s-%03d', $prefix[$p['jenis']], $n[$p['jenis']])));
		}
		$this->db->query('ALTER TABLE products MODIFY kode_barang VARCHAR(30) NOT NULL, ADD UNIQUE KEY uq_products_kode (kode_barang)');

		/* ---- 2. Wilayah ---- */
		$this->db->query("CREATE TABLE wil_provinsi (kode CHAR(2) NOT NULL PRIMARY KEY, nama VARCHAR(100) NOT NULL) {$this->opt}");
		$this->db->query("CREATE TABLE wil_kabupaten (kode CHAR(5) NOT NULL PRIMARY KEY, provinsi_kode CHAR(2) NOT NULL, nama VARCHAR(100) NOT NULL,
			KEY idx_wk_prov (provinsi_kode), CONSTRAINT fk_wk_prov FOREIGN KEY (provinsi_kode) REFERENCES wil_provinsi(kode)) {$this->opt}");
		$this->db->query("CREATE TABLE wil_kecamatan (kode CHAR(8) NOT NULL PRIMARY KEY, kabupaten_kode CHAR(5) NOT NULL, nama VARCHAR(100) NOT NULL,
			KEY idx_wc_kab (kabupaten_kode), CONSTRAINT fk_wc_kab FOREIGN KEY (kabupaten_kode) REFERENCES wil_kabupaten(kode)) {$this->opt}");
		$this->_load_wilayah();

		/* ---- 3. Profil customer ---- */
		$this->db->query("ALTER TABLE customers
			ADD COLUMN gender ENUM('Perempuan','Laki-laki') NULL AFTER no_hp,
			ADD COLUMN tanggal_lahir DATE NULL AFTER gender,
			ADD COLUMN tipe_kulit VARCHAR(30) NULL AFTER tanggal_lahir,
			ADD COLUMN kebutuhan_kulit VARCHAR(255) NULL AFTER tipe_kulit,
			ADD COLUMN skincare_sebelumnya VARCHAR(255) NULL AFTER kebutuhan_kulit,
			ADD COLUMN kecamatan_kode CHAR(8) NULL AFTER skincare_sebelumnya,
			ADD CONSTRAINT fk_cust_kec FOREIGN KEY (kecamatan_kode) REFERENCES wil_kecamatan(kode) ON DELETE SET NULL");
		$this->db->query('ALTER TABLE logbooks
			ADD COLUMN kecamatan_kode CHAR(8) NULL AFTER alamat,
			ADD CONSTRAINT fk_lb_kec FOREIGN KEY (kecamatan_kode) REFERENCES wil_kecamatan(kode) ON DELETE SET NULL');

		/* ---- 4. Tanpa validasi LogBook ---- */
		$this->db->query("UPDATE logbooks SET status_validasi = 'Valid'");
		$this->db->query("ALTER TABLE logbooks MODIFY status_validasi ENUM('Pending','Valid','Ditolak') NOT NULL DEFAULT 'Valid'");
		$this->db->query('DROP TABLE IF EXISTS logbook_validations');

		/* ---- 5. Tester tanpa stok ---- */
		$this->db->query("DELETE m FROM stock_movements m JOIN products p ON p.id = m.produk_id WHERE p.jenis = 'Tester'");
		$this->db->query("DELETE s FROM store_stocks s JOIN products p ON p.id = s.produk_id WHERE p.jenis = 'Tester'");

		/* ---- 6. Role & permission (instalasi baru diisi seeder) ---- */
		if ($this->db->count_all('permissions') === 0)
		{
			return;
		}
		if ( ! $this->db->where('kode', 'admin_wilayah')->count_all_results('roles'))
		{
			$this->db->insert('roles', array('kode' => 'admin_wilayah', 'nama_role' => 'Admin Wilayah',
				'deskripsi' => 'Mengelola stok Sample & Produk Jual serta kondisi tester di toko wilayahnya'));
		}
		$this->db->where('kode', 'tl')->update('roles', array('deskripsi' => 'Mengatur jadwal tim dan memantau kinerja BA di wilayahnya'));

		$this->db->where_in('kode_fitur', array('validasi.process', 'validasi.history', 'stok.adjust_own'))->delete('permissions');
		$this->db->where('kode_fitur', 'stok.view')->update('permissions', array('nama_fitur' => 'Lihat stok toko & kondisi tester'));
		$this->db->where('kode_fitur', 'stok.manage')->update('permissions', array('nama_fitur' => 'Tambah & sesuaikan stok Sample / Produk Jual'));
		$this->db->where('kode_fitur', 'laporan.export')->update('permissions', array('nama_fitur' => 'Ekspor laporan (Excel)'));
		if ( ! $this->db->where('kode_fitur', 'stok.kondisi_tester')->count_all_results('permissions'))
		{
			$urutan = (int) $this->db->select('urutan')->where('kode_fitur', 'stok.manage')->get('permissions')->row()->urutan;
			$this->db->insert('permissions', array('kode_fitur' => 'stok.kondisi_tester', 'nama_fitur' => 'Catat kondisi tester', 'modul' => 'Stok', 'urutan' => $urutan));
		}

		$role = array_column($this->db->get('roles')->result_array(), 'id', 'kode');
		$perm = array_column($this->db->get('permissions')->result_array(), 'id', 'kode_fitur');
		// TL tidak lagi mengubah stok
		$this->db->where(array('role_id' => $role['tl'], 'permission_id' => $perm['stok.manage']))->delete('role_permissions');
		$grant = array(
			'admin'         => array('stok.view', 'stok.manage', 'stok.kondisi_tester'),
			'admin_wilayah' => array('stok.view', 'stok.manage', 'stok.kondisi_tester'),
		);
		foreach ($grant as $r => $codes)
		{
			foreach ($codes as $c)
			{
				$row = array('role_id' => $role[$r], 'permission_id' => $perm[$c]);
				if ( ! $this->db->where($row)->count_all_results('role_permissions')) $this->db->insert('role_permissions', $row);
			}
		}
	}

	protected function _load_wilayah()
	{
		$rows = array(1 => array(), 2 => array(), 3 => array());
		foreach (file(APPPATH.'data/wilayah.tsv', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line)
		{
			if ($line[0] === '#') continue;
			list($kode, $nama) = explode("\t", $line, 2);
			switch (strlen($kode))
			{
				case 2: $rows[1][] = array('kode' => $kode, 'nama' => $nama); break;
				case 5: $rows[2][] = array('kode' => $kode, 'provinsi_kode' => substr($kode, 0, 2), 'nama' => $nama); break;
				case 8: $rows[3][] = array('kode' => $kode, 'kabupaten_kode' => substr($kode, 0, 5), 'nama' => $nama); break;
			}
		}
		foreach (array(1 => 'wil_provinsi', 2 => 'wil_kabupaten', 3 => 'wil_kecamatan') as $lvl => $table)
		{
			foreach (array_chunk($rows[$lvl], 500) as $chunk) $this->db->insert_batch($table, $chunk);
		}
	}

	public function down()
	{
		// Data yang dihapus (status validasi lama, stok tester) tidak bisa dikembalikan; struktur dikembalikan.
		if ($this->db->count_all('permissions') > 0)
		{
			$this->db->where('kode_fitur', 'stok.kondisi_tester')->delete('permissions');
			$role = array_column($this->db->get('roles')->result_array(), 'id', 'kode');
			if (isset($role['admin_wilayah']))
			{
				$this->db->where('role_id', $role['admin_wilayah'])->update('users', array('role_id' => $role['tl']));
				$this->db->where('id', $role['admin_wilayah'])->delete('roles');
			}
			$urutan = (int) $this->db->select_max('urutan', 'm')->get('permissions')->row()->m;
			$back = array(
				'stok.adjust_own'   => array('Tambah & sesuaikan stok toko jadwal hari ini', 'Stok', array('ba')),
				'validasi.process'  => array('Setujui / tolak LogBook', 'Validasi', array('tl', 'admin')),
				'validasi.history'  => array('Lihat riwayat validasi', 'Validasi', array('tl', 'admin')),
			);
			foreach ($back as $kode => $b)
			{
				$this->db->insert('permissions', array('kode_fitur' => $kode, 'nama_fitur' => $b[0], 'modul' => $b[1], 'urutan' => ++$urutan));
				$pid = $this->db->insert_id();
				foreach ($b[2] as $r) $this->db->insert('role_permissions', array('role_id' => $role[$r], 'permission_id' => $pid));
			}
			$sm = $this->db->get_where('permissions', array('kode_fitur' => 'stok.manage'))->row();
			if ($sm) $this->db->insert('role_permissions', array('role_id' => $role['tl'], 'permission_id' => $sm->id));
		}

		$this->db->query("CREATE TABLE logbook_validations (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
				logbook_id BIGINT UNSIGNED NOT NULL,
				validator_id BIGINT UNSIGNED NOT NULL,
				keputusan ENUM('Valid','Ditolak') NOT NULL,
				alasan_penolakan TEXT NULL,
				waktu_validasi DATETIME NOT NULL,
				KEY idx_lv_logbook (logbook_id),
				KEY idx_lv_waktu (waktu_validasi),
				CONSTRAINT fk_lv_logbook FOREIGN KEY (logbook_id) REFERENCES logbooks(id) ON DELETE CASCADE,
				CONSTRAINT fk_lv_validator FOREIGN KEY (validator_id) REFERENCES users(id)
			) {$this->opt}");
		$this->db->query("ALTER TABLE logbooks MODIFY status_validasi ENUM('Pending','Valid','Ditolak') NOT NULL DEFAULT 'Pending'");

		$this->db->query('ALTER TABLE logbooks DROP FOREIGN KEY fk_lb_kec, DROP COLUMN kecamatan_kode');
		$this->db->query('ALTER TABLE customers DROP FOREIGN KEY fk_cust_kec, DROP COLUMN kecamatan_kode, DROP COLUMN skincare_sebelumnya,
			DROP COLUMN kebutuhan_kulit, DROP COLUMN tipe_kulit, DROP COLUMN tanggal_lahir, DROP COLUMN gender');
		$this->db->query('DROP TABLE IF EXISTS wil_kecamatan');
		$this->db->query('DROP TABLE IF EXISTS wil_kabupaten');
		$this->db->query('DROP TABLE IF EXISTS wil_provinsi');
		$this->db->query('ALTER TABLE products DROP INDEX uq_products_kode, DROP COLUMN kode_barang');
	}
}
