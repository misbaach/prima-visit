<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Sinkron penjualan POS Primaderma Center dari Jubelio (11 Des 2026, Tahap 2 docs/RANCANGAN-PDC.md §4).
 * Keputusan pengguna: hanya kanal JUBELIO-POS (marketplace tidak ditarik), customer hanya pembeli POS bernomor valid.
 * - jubelio_orders / jubelio_order_items: order POS berstatus selesai + barangnya (jumlah dari qty_in_base)
 * - jubelio_contacts: kontak pembeli POS (no_hp NULL = tersamar/tidak valid → bukan customer)
 * - jubelio_sync_runs: catatan setiap sinkron; jubelio_cursors: posisi penarikan riwayat bertahap
 * - customers.bergabung_via + 'Jubelio' (customer baru dari POS, kode SDA-PDC-…)
 * - izin pdc.sync (Admin & Admin PDC): tombol Sinkron Jubelio sekarang
 */
class Migration_Jubelio_pos extends CI_Migration {

	const PERM  = 'pdc.sync';
	const ROLES = array('admin', 'admin_pdc');

	public function up()
	{
		foreach ($this->_tables() as $sql) $this->db->query($sql.' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
		$this->db->query("ALTER TABLE customers MODIFY bergabung_via ENUM('LogBook','Analisis Kulit','Jubelio') NULL");
		if ($this->db->count_all('roles') === 0) return;   // instalasi baru: permission diisi seeder (config/access.php)
		$this->config->load('access', TRUE);
		$this->_add_permission($this->config->item('access')['permissions']);
	}

	/** Customer yang bergabung lewat Jubelio tetap ada (asal bergabung dikosongkan); data order Jubelio dihapus */
	public function down()
	{
		$this->db->query('DELETE FROM permissions WHERE kode_fitur = ?', array(self::PERM));   // role_permissions ikut (FK CASCADE)
		$this->db->query("UPDATE customers SET bergabung_via = NULL WHERE bergabung_via = 'Jubelio'");
		$this->db->query("ALTER TABLE customers MODIFY bergabung_via ENUM('LogBook','Analisis Kulit') NULL");
		foreach (array('jubelio_order_items', 'jubelio_orders', 'jubelio_contacts', 'jubelio_sync_runs', 'jubelio_cursors') as $t){
			$this->db->query('DROP TABLE IF EXISTS '.$t);
		}
	}

	/** @return string[] CREATE TABLE tanpa opsi mesin */
	protected function _tables()
	{
		return array(
			"CREATE TABLE jubelio_contacts (
				contact_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
				nama VARCHAR(150) NULL,
				no_hp VARCHAR(25) NULL COMMENT 'NULL = tersamar / tidak valid, bukan customer',
				customer_id BIGINT UNSIGNED NULL,
				diambil_pada DATETIME NOT NULL,
				CONSTRAINT fk_jc_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE SET NULL
			)",
			"CREATE TABLE jubelio_orders (
				salesorder_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
				salesorder_no VARCHAR(50) NOT NULL DEFAULT '',
				contact_id BIGINT UNSIGNED NULL,
				nama_pembeli VARCHAR(150) NULL,
				customer_id BIGINT UNSIGNED NULL,
				store_id BIGINT UNSIGNED NULL,
				tanggal DATETIME NOT NULL,
				grand_total DECIMAL(14,0) NOT NULL DEFAULT 0,
				dihitung DECIMAL(14,0) NOT NULL DEFAULT 0 COMMENT 'nilai yang sudah ditambahkan ke belanja customer',
				diubah_jubelio DATETIME NULL,
				disinkron_pada DATETIME NOT NULL,
				KEY idx_jo_tanggal (tanggal),
				KEY idx_jo_customer (customer_id, tanggal),
				CONSTRAINT fk_jo_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE SET NULL,
				CONSTRAINT fk_jo_store FOREIGN KEY (store_id) REFERENCES stores(id) ON DELETE SET NULL
			)",
			"CREATE TABLE jubelio_order_items (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
				salesorder_id BIGINT UNSIGNED NOT NULL,
				kode_barang VARCHAR(60) NOT NULL DEFAULT '',
				nama_barang VARCHAR(255) NOT NULL DEFAULT '',
				product_id BIGINT UNSIGNED NULL COMMENT 'produk Prima Field dengan kode barang yang sama',
				qty DECIMAL(12,2) NOT NULL DEFAULT 0,
				harga DECIMAL(14,0) NOT NULL DEFAULT 0,
				diskon DECIMAL(14,0) NOT NULL DEFAULT 0,
				jumlah DECIMAL(14,0) NOT NULL DEFAULT 0,
				KEY idx_joi_order (salesorder_id),
				KEY idx_joi_product (product_id),
				CONSTRAINT fk_joi_order FOREIGN KEY (salesorder_id) REFERENCES jubelio_orders(salesorder_id) ON DELETE CASCADE,
				CONSTRAINT fk_joi_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE SET NULL
			)",
			"CREATE TABLE jubelio_sync_runs (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
				jenis VARCHAR(20) NOT NULL,
				mulai DATETIME NOT NULL,
				selesai DATETIME NOT NULL,
				status ENUM('berhasil','gagal') NOT NULL,
				ringkasan VARCHAR(500) NOT NULL DEFAULT '',
				KEY idx_jsr_jenis (jenis, id)
			)",
			"CREATE TABLE jubelio_cursors (
				nama VARCHAR(40) NOT NULL PRIMARY KEY,
				nilai DATETIME NOT NULL,
				diperbarui_pada DATETIME NOT NULL
			)",
		);
	}

	protected function _add_permission(array $permissions)
	{
		$perm = current(array_filter($permissions, function ($p) { return $p['kode_fitur'] === self::PERM; }));
		if ( ! $this->db->where('kode_fitur', self::PERM)->count_all_results('permissions')){
			$order = (int) $this->db->select_max('urutan')->get('permissions')->row('urutan');
			$this->db->insert('permissions', $perm + array('urutan' => $order + 1));
		}
		$this->db->query('INSERT IGNORE INTO role_permissions (role_id, permission_id)
			SELECT r.id, p.id FROM roles r JOIN permissions p ON p.kode_fitur = ? WHERE r.kode IN ?', array(self::PERM, self::ROLES));
	}
}
