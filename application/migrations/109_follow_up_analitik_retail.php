<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Follow up WhatsApp Retail dari hasil filter Analitik (keputusan 25 Des 2026, docs/keputusan/2026-12-25-analitik-retail-lanjutan.md
 * §6): sumber baru 'analitik' di retail_followups, izin followup.analitik (Admin, Manager Retail, Team Leader — wilayahnya).
 */
class Migration_Follow_up_analitik_retail extends CI_Migration {

	const SOURCES = "'logbook','manual','sample','pembelian','lama','ultah'";
	const GRANTS  = array('followup.analitik' => array('admin', 'manager_retail', 'tl'));

	public function up()
	{
		$this->db->query('ALTER TABLE retail_followups MODIFY sumber ENUM('.self::SOURCES.",'analitik') NOT NULL DEFAULT 'manual'");
		$this->_grants();
	}

	public function down()
	{
		$this->db->query("UPDATE retail_followups SET sumber = 'manual' WHERE sumber = 'analitik'");
		$this->db->query('ALTER TABLE retail_followups MODIFY sumber ENUM('.self::SOURCES.") NOT NULL DEFAULT 'manual'");
		$this->db->where_in('kode_fitur', array_keys(self::GRANTS))->delete('permissions');   // role_permissions ikut (FK CASCADE)
	}

	protected function _grants()
	{
		if ($this->db->count_all('roles') === 0) return;   // instalasi baru: permission diisi seeder (config/access.php)
		$this->config->load('access', TRUE);
		$permissions = array_column($this->config->item('access')['permissions'], NULL, 'kode_fitur');
		foreach (self::GRANTS as $kode => $roles){
			if ( ! $this->db->where('kode_fitur', $kode)->count_all_results('permissions')){
				$order = (int) $this->db->select_max('urutan')->get('permissions')->row('urutan');
				$this->db->insert('permissions', $permissions[$kode] + array('urutan' => $order + 1));
			}
			$this->db->query('INSERT IGNORE INTO role_permissions (role_id, permission_id)
				SELECT r.id, p.id FROM roles r JOIN permissions p ON p.kode_fitur = ? WHERE r.kode IN ?', array($kode, $roles));
		}
	}
}
