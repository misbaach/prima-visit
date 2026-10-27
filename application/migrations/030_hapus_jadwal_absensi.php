<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Jadwal, hari libur & absensi BA (check-in/out) dipindah ke aplikasi lain. BA kini memilih toko di form
 * (LogBook, stok, permohonan, analisis kulit); visits tinggal catatan "BA bertugas di toko X pada tanggal Y"
 * yang dibuat otomatis saat LogBook pertama hari itu (Visit_model::open_day) — LogBook lama tetap terhubung.
 * - tabel schedules & holidays dihapus; kolom jadwal/check-in/check-out/absen/status di visits dihapus;
 *   hari kerja tanpa LogBook dihapus (tidak ada isinya lagi)
 * - target KPI "Kunjungan" dihapus; permission kunjungan.today, jadwal.*, laporan.kunjungan dihapus
 * down() hanya memulihkan struktur (data jadwal/absensi tidak kembali — ambil dari backup bila perlu).
 * Kunjungan Team Leader (tl_visits) tidak berubah.
 */
class Migration_Hapus_jadwal_absensi extends CI_Migration {

	const PERMISSIONS = array(
		'kunjungan.today'   => array('Lihat & jalankan kunjungan hari ini', 'Kunjungan'),
		'jadwal.view'       => array('Lihat jadwal tim', 'Jadwal'),
		'jadwal.manage'     => array('Buat jadwal manual & rotasi', 'Jadwal'),
		'jadwal.holiday'    => array('Atur hari libur', 'Jadwal'),
		'laporan.kunjungan' => array('Riwayat kunjungan', 'Laporan'),
	);

	public function up()
	{
		$this->db->query('DELETE v FROM visits v WHERE NOT EXISTS (SELECT 1 FROM logbooks l WHERE l.visit_id = v.id)');
		$this->db->query('ALTER TABLE visits ADD UNIQUE KEY uq_visit_hari (ba_id, tanggal, store_id), ADD INDEX idx_visits_tanggal (tanggal)');
		$this->db->query('ALTER TABLE visits DROP FOREIGN KEY fk_visit_schedule');
		$this->db->query('ALTER TABLE visits DROP INDEX schedule_id, DROP INDEX idx_visits_ba_tanggal, DROP INDEX idx_visits_tanggal_status, DROP INDEX idx_visits_status_tanggal,
			DROP COLUMN schedule_id, DROP COLUMN waktu_check_in, DROP COLUMN waktu_check_out, DROP COLUMN jam_absen_eksternal, DROP COLUMN status');
		$this->db->query('DROP TABLE schedules, holidays');
		$this->db->query('ALTER TABLE kpi_targets DROP COLUMN kunjungan');
		$this->db->query('DELETE FROM kpi_targets WHERE konsumen IS NULL AND logbook IS NULL AND terjual IS NULL AND penjualan IS NULL AND konversi IS NULL');
		$this->_permissions_up();
	}

	protected function _permissions_up()
	{
		// role_permissions & user_permissions ikut terhapus (FK ON DELETE CASCADE, 001_create_schema)
		$this->db->where_in('kode_fitur', array_keys(self::PERMISSIONS))->delete('permissions');
		$this->db->where('kode_fitur', 'stok.kondisi_tester')->update('permissions', array('nama_fitur' => 'Catat kondisi tester (BA: toko di kotanya)'));
		$this->db->where('kode', 'ba')->update('roles', array('deskripsi' => 'Mengisi LogBook customer di toko tempatnya bertugas'));
		$this->db->where('kode', 'tl')->update('roles', array('deskripsi' => 'Mengunjungi toko dan memantau kinerja BA di wilayahnya'));
	}

	public function down()
	{
		$opt = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
		// struktur persis seperti sebelum migrasi ini (001, 007, 009, 019) agar migrasi turun/naik lain tetap jalan
		$this->db->query("CREATE TABLE schedules (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, ba_id BIGINT UNSIGNED NOT NULL, store_id BIGINT UNSIGNED NOT NULL,
			tanggal DATE NOT NULL, jenis_jadwal ENUM('Manual','Rotasi Otomatis') NOT NULL DEFAULT 'Manual', dibuat_oleh BIGINT UNSIGNED NOT NULL,
			diubah_oleh BIGINT UNSIGNED NULL, diubah_pada DATETIME NULL, status ENUM('Terjadwal','Selesai','Dibatalkan') NOT NULL DEFAULT 'Terjadwal',
			UNIQUE KEY uq_schedule_ba_tanggal (ba_id, tanggal), KEY idx_schedule_tanggal (tanggal), KEY idx_sched_status_tanggal (status, tanggal),
			CONSTRAINT fk_sch_ba FOREIGN KEY (ba_id) REFERENCES users(id), CONSTRAINT fk_sch_store FOREIGN KEY (store_id) REFERENCES stores(id),
			CONSTRAINT fk_sch_creator FOREIGN KEY (dibuat_oleh) REFERENCES users(id), CONSTRAINT fk_sch_editor FOREIGN KEY (diubah_oleh) REFERENCES users(id)) $opt");
		$this->db->query("CREATE TABLE holidays (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, tanggal DATE NOT NULL, keterangan VARCHAR(150) NOT NULL,
			kota_id BIGINT UNSIGNED NULL, KEY idx_holidays_tanggal (tanggal), CONSTRAINT fk_holidays_kota FOREIGN KEY (kota_id) REFERENCES cities(id) ON DELETE CASCADE) $opt");
		$this->db->query("ALTER TABLE visits ADD COLUMN schedule_id BIGINT UNSIGNED NULL AFTER id, ADD COLUMN waktu_check_in DATETIME NULL, ADD COLUMN waktu_check_out DATETIME NULL,
			ADD COLUMN jam_absen_eksternal TIME NULL, ADD COLUMN status ENUM('Belum Mulai','Berjalan','Selesai','Ditutup Otomatis') NOT NULL DEFAULT 'Selesai',
			ADD UNIQUE KEY schedule_id (schedule_id), ADD INDEX idx_visits_ba_tanggal (ba_id, tanggal), ADD INDEX idx_visits_tanggal_status (tanggal, status),
			ADD INDEX idx_visits_status_tanggal (status, tanggal), ADD CONSTRAINT fk_visit_schedule FOREIGN KEY (schedule_id) REFERENCES schedules(id)");
		$this->db->query('ALTER TABLE visits DROP INDEX uq_visit_hari, DROP INDEX idx_visits_tanggal');
		$this->db->query('ALTER TABLE kpi_targets ADD COLUMN kunjungan INT NULL AFTER scope_key');
		$this->_permissions_down();
	}

	protected function _permissions_down()
	{
		if ($this->db->count_all('permissions') === 0) return;
		$order = (int) $this->db->select_max('urutan')->get('permissions')->row('urutan');
		foreach (self::PERMISSIONS as $kode => $p){
			$this->db->insert('permissions', array('kode_fitur' => $kode, 'nama_fitur' => $p[0], 'modul' => $p[1], 'urutan' => ++$order));
		}
	}
}
