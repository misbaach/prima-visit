<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Buku customer bersama (keputusan 12 Des 2026, docs/RANCANGAN-PDC.md §2.1): Data Customer dilihat semua peran — lapangan
 * maupun PDC — termasuk customer & toko Primaderma Center; hanya lihat, ubah data tetap Admin (customer.edit).
 * - izin customer.view untuk BA PDC, Supervisor PDC & Admin PDC
 * - customers.terakhir_datang / terakhir_store_id kini aktivitas terakhir di unit mana pun (juga transaksi POS PDC), untuk
 *   status Aktif / Tidak aktif; kunjungan & total_belanja tetap angka retail (070), angka PDC dari customer_toko toko PDC.
 */
class Migration_Buku_customer extends CI_Migration {

	const PERM  = 'customer.view';
	const ROLES = array('ba_pdc', 'supervisor_pdc', 'admin_pdc');

	public function up()
	{
		$this->db->query('INSERT IGNORE INTO role_permissions (role_id, permission_id)
			SELECT r.id, p.id FROM roles r JOIN permissions p ON p.kode_fitur = ? WHERE r.kode IN ?', array(self::PERM, self::ROLES));
		$newer = 'COALESCE(c.terakhir_datang, j.d) <= j.d';
		$this->db->query("UPDATE customers c JOIN (SELECT customer_id, MAX(DATE(tanggal)) d, MAX(store_id) s FROM jubelio_orders
				WHERE customer_id IS NOT NULL AND store_id IS NOT NULL GROUP BY customer_id) j ON j.customer_id = c.id JOIN stores st ON st.id = j.s
			SET c.terakhir_store_id = IF($newer, j.s, c.terakhir_store_id), c.terakhir_kota_id = IF($newer, st.kota_id, c.terakhir_kota_id),
				c.terakhir_datang = GREATEST(COALESCE(c.terakhir_datang, j.d), j.d)");
	}

	/** Izin dicabut; customer yang terakhir datang di toko PDC kembali ke aktivitas retail terakhirnya (seperti 070) */
	public function down()
	{
		$this->db->query('DELETE rp FROM role_permissions rp JOIN roles r ON r.id = rp.role_id JOIN permissions p ON p.id = rp.permission_id
			WHERE p.kode_fitur = ? AND r.kode IN ?', array(self::PERM, self::ROLES));
		$last = '(SELECT %s FROM logbooks l JOIN visits v ON v.id = l.visit_id JOIN stores s ON s.id = v.store_id
			WHERE l.customer_id = c.id ORDER BY l.tanggal DESC, l.id DESC LIMIT 1)';
		$this->db->query("UPDATE customers c SET c.terakhir_store_id = ".sprintf($last, 'v.store_id').', c.terakhir_kota_id = '.sprintf($last, 's.kota_id').",
			c.terakhir_datang = NULLIF(GREATEST(
				COALESCE((SELECT MAX(l.tanggal) FROM logbooks l WHERE l.customer_id = c.id), '1000-01-01'),
				COALESCE((SELECT MAX(a.tanggal_pemeriksaan) FROM skin_analyses a WHERE a.customer_id = c.id), '1000-01-01')), '1000-01-01')
			WHERE c.terakhir_store_id IN (SELECT id FROM stores WHERE unit = 'pdc')");
	}
}
