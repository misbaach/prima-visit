<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Kinerja laporan dengan data besar (±3–15× lebih cepat di Target, Performa, Laporan Penjualan, Riwayat LogBook):
 * - logbooks.terjual/nilai/sample/tester = ringkasan item LogBook (unit Jual, Σ qty × harga, unit Sample, jumlah Tester) dan
 *   logbooks.tanggal = tanggal hari kerja — disalin saat LogBook disimpan (Logbook_model); aman karena LogBook & itemnya tidak
 *   pernah diubah/dihapus. Agregat cukup membaca LogBook tanpa join ratusan ribu item.
 * - Indeks covering idx_lb_visit_ringkas (visit_id, jam_kunjungan, customer_id, pertama, membeli, terjual, nilai, sample, tester)
 *   menggantikan idx_lb_visit_jam (019) & idx_lb_visit_konsumen (029); idx_lb_tanggal (tanggal, jam_kunjungan) untuk urutan
 *   Riwayat LogBook; visits.idx_visits_tanggal (030) menjadi covering (tanggal, ba_id, store_id); skin_analyses.idx_sa_tanggal untuk
 *   daftar Analisis Kulit (pemeriksaan terbaru dulu).
 * Data yang dimasukkan langsung ke database harus diikuti Logbook_model::refresh_summaries().
 */
class Migration_Ringkasan_logbook extends CI_Migration {

	public function up()
	{
		$this->db->query('ALTER TABLE logbooks ADD COLUMN tanggal DATE NULL AFTER visit_id, ADD COLUMN terjual INT NOT NULL DEFAULT 0 AFTER membeli,
			ADD COLUMN nilai DECIMAL(14,0) NOT NULL DEFAULT 0 AFTER terjual, ADD COLUMN sample INT NOT NULL DEFAULT 0 AFTER nilai, ADD COLUMN tester INT NOT NULL DEFAULT 0 AFTER sample');
		$this->db->query('UPDATE logbooks l JOIN visits v ON v.id = l.visit_id SET l.tanggal = v.tanggal');
		$this->db->query("UPDATE logbooks l JOIN (SELECT li.logbook_id, SUM(CASE WHEN li.jenis_item = 'Purchase' THEN li.jumlah ELSE 0 END) AS t,
				SUM(CASE WHEN li.jenis_item = 'Purchase' THEN li.jumlah * COALESCE(li.harga_satuan, p.harga, 0) ELSE 0 END) AS n,
				SUM(CASE WHEN li.jenis_item = 'Sample' THEN li.jumlah ELSE 0 END) AS s, SUM(li.jenis_item = 'Tester') AS te
			FROM logbook_items li LEFT JOIN products p ON p.id = li.produk_id GROUP BY li.logbook_id) x ON x.logbook_id = l.id
			SET l.terjual = x.t, l.nilai = x.n, l.sample = x.s, l.tester = x.te");
		$this->db->query('ALTER TABLE logbooks MODIFY tanggal DATE NOT NULL, DROP INDEX idx_lb_visit_jam, DROP INDEX idx_lb_visit_konsumen,
			ADD INDEX idx_lb_visit_ringkas (visit_id, jam_kunjungan, customer_id, pertama, membeli, terjual, nilai, sample, tester), ADD INDEX idx_lb_tanggal (tanggal, jam_kunjungan)');
		$this->db->query('ALTER TABLE visits DROP INDEX idx_visits_tanggal, ADD INDEX idx_visits_tanggal (tanggal, ba_id, store_id)');
		$this->db->query('ALTER TABLE skin_analyses ADD INDEX idx_sa_tanggal (tanggal_pemeriksaan)');
	}

	public function down()
	{
		$this->db->query('ALTER TABLE skin_analyses DROP INDEX idx_sa_tanggal');
		$this->db->query('ALTER TABLE visits DROP INDEX idx_visits_tanggal, ADD INDEX idx_visits_tanggal (tanggal)');
		$this->db->query('ALTER TABLE logbooks ADD INDEX idx_lb_visit_jam (visit_id, jam_kunjungan), ADD INDEX idx_lb_visit_konsumen (visit_id, customer_id, pertama, membeli)');
		$this->db->query('ALTER TABLE logbooks DROP INDEX idx_lb_visit_ringkas, DROP INDEX idx_lb_tanggal,
			DROP COLUMN tester, DROP COLUMN sample, DROP COLUMN nilai, DROP COLUMN terjual, DROP COLUMN tanggal');
	}
}
