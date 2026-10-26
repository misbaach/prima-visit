<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * KPI "Data konsumen" (permintaan Manager Retail): target BA (mis. 90/bulan) dihitung dari customer unik yang
 * BARU (pertama kali tercatat) atau LOYAL (sudah pernah tercatat, lalu membeli ≥ 1 produk Jual bulan ini) —
 * customer lama yang setia ikut menutup target saat customer baru makin sulit dicari. Rumus: Target_model::consumers().
 * Target "Customer dilayani" bulan berjalan & seterusnya dipindah ke KPI ini (bulan lalu tidak diubah).
 */
class Migration_Kpi_data_konsumen extends CI_Migration {

	public function up()
	{
		$this->db->query('ALTER TABLE kpi_targets ADD COLUMN konsumen INT NULL AFTER kunjungan');
		$this->db->query('UPDATE kpi_targets SET konsumen = logbook, logbook = NULL WHERE periode >= ? AND logbook IS NOT NULL', array(date('Y-m-01')));
	}

	public function down()
	{
		$this->db->query('UPDATE kpi_targets SET logbook = konsumen WHERE logbook IS NULL AND konsumen IS NOT NULL');
		$this->db->query('ALTER TABLE kpi_targets DROP COLUMN konsumen');
	}
}
