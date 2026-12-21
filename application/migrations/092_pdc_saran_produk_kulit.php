<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Saran produk dari hasil cek kulit Primaderma Center (Pengaturan PDC tahap 3, keputusan 21 Des 2026 —
 * docs/keputusan/2026-12-21-pengaturan-pdc.md):
 * - pdc_skin_suggestions: "hasil metrik LineVu berstatus X → sarankan produk Master" (Pengaturan → Aturan). Dicocokkan dengan
 *   STATUS dari LineVu, bukan angka — aplikasi tidak menilai angka sendiri (Skin_analysis_model).
 * - satu template awal "Saran produk dari hasil cek kulit" (jenis umum) dengan {ringkasan_kulit}, {tanggal_cek} & {produk}
 */
class Migration_Pdc_saran_produk_kulit extends CI_Migration {

	const TEMPLATE_NAME = 'Saran produk dari hasil cek kulit';
	const TEMPLATE = 'Halo Kak {nama}, saya {nama_ba} dari Primaderma Center. Dari hasil cek kulit Kakak pada {tanggal_cek}, yang '
		.'perlu perhatian: {ringkasan_kulit}. Untuk itu kami sarankan {produk}. Mau saya bantu jelaskan cara pakainya, Kak?';

	public function up()
	{
		$this->db->query("CREATE TABLE pdc_skin_suggestions (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
			metrik VARCHAR(30) NOT NULL COMMENT 'Skin_analysis_model::METRICS',
			status VARCHAR(10) NOT NULL COMMENT 'status LineVu (Skin_analysis_model::SCALES)',
			produk_id BIGINT UNSIGNED NOT NULL,
			dibuat_oleh BIGINT UNSIGNED NULL,
			dibuat_pada DATETIME NOT NULL,
			UNIQUE KEY uq_pss_hasil_produk (metrik, status, produk_id),
			CONSTRAINT fk_pss_produk FOREIGN KEY (produk_id) REFERENCES products(id) ON DELETE CASCADE,
			CONSTRAINT fk_pss_user FOREIGN KEY (dibuat_oleh) REFERENCES users(id) ON DELETE SET NULL
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
		$urutan = (int) $this->db->select_max('urutan')->get('pdc_wa_templates')->row('urutan') + 1;
		$this->db->insert('pdc_wa_templates', array('nama' => self::TEMPLATE_NAME, 'jenis' => 'umum', 'isi' => self::TEMPLATE,
			'urutan' => $urutan, 'diubah_pada' => date('Y-m-d H:i:s')));
	}

	public function down()
	{
		// Template dibiarkan bila sudah dipakai follow up atau aturan (FK); bila belum, dihapus
		$id = $this->db->select('id')->get_where('pdc_wa_templates', array('nama' => self::TEMPLATE_NAME, 'isi' => self::TEMPLATE))->row('id');
		$used = $id && ($this->db->where('template_id', $id)->count_all_results('pdc_followups')
			|| $this->db->where('template_id', $id)->count_all_results('pdc_followup_rules'));
		if ($id && ! $used) $this->db->delete('pdc_wa_templates', array('id' => $id));
		$this->db->query('DROP TABLE IF EXISTS pdc_skin_suggestions');
	}
}
