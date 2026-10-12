<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Indeks untuk data besar (ratusan ribu LogBook):
 * - logbooks (visit_id, jam_kunjungan): daftar LogBook diurutkan tanggal kunjungan + jam tanpa membaca baris penuh
 *   (menggantikan idx_lb_visit — kolom pertamanya sama, jadi foreign key tetap terlayani).
 * - logbooks (dibuat_pada): "LogBook terbaru" di dashboard tidak lagi mengurutkan seluruh tabel.
 * - visits / schedules (status, tanggal): penutupan otomatis kunjungan & jadwal kemarin.
 */
class Migration_Indeks_performa extends CI_Migration {

	public function up()
	{
		$this->db->query('ALTER TABLE logbooks ADD INDEX idx_lb_visit_jam (visit_id, jam_kunjungan), ADD INDEX idx_lb_dibuat (dibuat_pada), DROP INDEX idx_lb_visit');
		$this->db->query('ALTER TABLE visits ADD INDEX idx_visits_status_tanggal (status, tanggal)');
		$this->db->query('ALTER TABLE schedules ADD INDEX idx_sched_status_tanggal (status, tanggal)');
	}

	public function down()
	{
		$this->db->query('ALTER TABLE schedules DROP INDEX idx_sched_status_tanggal');
		$this->db->query('ALTER TABLE visits DROP INDEX idx_visits_status_tanggal');
		$this->db->query('ALTER TABLE logbooks ADD INDEX idx_lb_visit (visit_id), DROP INDEX idx_lb_dibuat, DROP INDEX idx_lb_visit_jam');
	}
}
