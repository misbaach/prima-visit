<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * 1. Admin Wilayah berskala PROVINSI (bukan kota):
 *    - cities.provinsi_kode: provinsi tiap kota (diisi otomatis dari nama kota ↔ data wilayah Kepmendagri bila cocok
 *      dengan tepat satu provinsi, mis. "Kediri" → Kabupaten/Kota Kediri → Jawa Timur; sisanya diisi Admin di Data Master → Kota).
 *    - users.provinsi_kode: provinsi tugas Admin Wilayah (diambil dari kota tugas lamanya); kota_id Admin Wilayah dikosongkan.
 *      Admin Wilayah melihat & mengelola semua kota di provinsinya (stok, surat permohonan tahap Admin Wilayah, email surat).
 * 2. Kebutuhan kulit dicatat per kunjungan (logbooks.kebutuhan_kulit) — tidak diisi otomatis dari kunjungan sebelumnya.
 *    LogBook lama diisi dengan kebutuhan yang tercatat di data customer.
 */
class Migration_Wilayah_provinsi extends CI_Migration {

	public function up()
	{
		$this->db->query('ALTER TABLE cities ADD COLUMN provinsi_kode CHAR(2) NULL AFTER kode_kota, ADD KEY idx_cities_provinsi (provinsi_kode)');
		$this->db->query('ALTER TABLE users ADD COLUMN provinsi_kode CHAR(2) NULL AFTER kota_id');
		$this->db->query('ALTER TABLE logbooks ADD COLUMN kebutuhan_kulit VARCHAR(255) NULL AFTER kecamatan_kode');

		// Provinsi kota: nama kota = "Kabupaten <nama>" / "Kota <nama>" di satu provinsi saja
		$this->db->query("UPDATE cities c
			JOIN (SELECT c2.id, MIN(k.provinsi_kode) AS prov, COUNT(DISTINCT k.provinsi_kode) AS n
			      FROM cities c2 JOIN wil_kabupaten k ON k.nama IN (CONCAT('Kabupaten ', c2.nama_kota), CONCAT('Kota ', c2.nama_kota))
			      GROUP BY c2.id) m ON m.id = c.id AND m.n = 1
			SET c.provinsi_kode = m.prov");

		// Admin Wilayah: provinsi dari kota tugas lama
		$role = $this->db->get_where('roles', array('kode' => 'admin_wilayah'))->row();
		if ($role)
		{
			$this->db->query('UPDATE users u JOIN cities c ON c.id = u.kota_id SET u.provinsi_kode = c.provinsi_kode WHERE u.role_id = ?', array((int) $role->id));
			$this->db->query('UPDATE users SET kota_id = NULL WHERE role_id = ? AND provinsi_kode IS NOT NULL', array((int) $role->id));
			$this->db->where('id', (int) $role->id)->update('roles', array('deskripsi' => 'Barang masuk & stok opname Produk Jual dan validasi surat permohonan produk jual di provinsinya'));
		}

		$this->db->query('UPDATE logbooks l JOIN customers c ON c.id = l.customer_id SET l.kebutuhan_kulit = c.kebutuhan_kulit');
	}

	public function down()
	{
		$role = $this->db->get_where('roles', array('kode' => 'admin_wilayah'))->row();
		if ($role)
		{
			// Kembali ke satu kota: kota pertama di provinsinya
			$this->db->query('UPDATE users u SET u.kota_id = (SELECT MIN(c.id) FROM cities c WHERE c.provinsi_kode = u.provinsi_kode)
				WHERE u.role_id = ? AND u.kota_id IS NULL', array((int) $role->id));
			$this->db->where('id', (int) $role->id)->update('roles', array('deskripsi' => 'Menambah stok & stok opname Produk Jual di toko wilayahnya'));
		}
		$this->db->query('ALTER TABLE logbooks DROP COLUMN kebutuhan_kulit');
		$this->db->query('ALTER TABLE users DROP COLUMN provinsi_kode');
		$this->db->query('ALTER TABLE cities DROP KEY idx_cities_provinsi, DROP COLUMN provinsi_kode');
	}
}
