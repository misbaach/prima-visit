<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Siklus belanja pribadi Primaderma Center (Analitik tahap G, keputusan 24 Des 2026 —
 * docs/keputusan/2026-12-23-progres-siklus-ringkasan-pdc.md): tugas "Siklus belanja" di Tugas Hari Ini saat pelanggan sudah
 * lewat 1,25 × jarak belanja biasanya (Pdc_shopping_cycle_model).
 * - pdc_followups.sumber, pdc_task_skips.jenis & pdc_wa_templates.jenis + 'siklus'
 * - satu template awal "Siklus belanja"
 * Turun: follow up & template 'siklus' kembali ke 'manual' / 'umum', lewati 'siklus' dihapus.
 */
class Migration_Pdc_siklus_belanja extends CI_Migration {

	const SOURCES  = "'manual','ulang_tahun','baru','perhatian','aturan','habis','cek_kulit','analitik'";
	const SKIPS    = "'ulang_tahun','baru','perhatian','aturan','lengkapi','habis','cek_kulit'";
	const TPL      = "'umum','pemakaian','ulang_tahun','baru','perhatian','habis','cek_kulit'";
	const NAME     = 'Siklus belanja';
	const TEMPLATE = 'Halo Kak {nama}, saya {nama_ba} dari Primaderma Center. Terakhir Kakak belanja {produk} pada {tanggal_belanja}, '
		.'biasanya sekarang sudah waktunya stok lagi. Kabari saya ya, Kak, nanti saya siapkan barangnya.';

	public function up()
	{
		$this->_enums(",'siklus'");
		$urutan = (int) $this->db->select_max('urutan')->get('pdc_wa_templates')->row('urutan') + 1;
		$this->db->insert('pdc_wa_templates', array('nama' => self::NAME, 'jenis' => 'siklus', 'isi' => self::TEMPLATE,
			'urutan' => $urutan, 'diubah_pada' => date('Y-m-d H:i:s')));
	}

	public function down()
	{
		$this->db->query("DELETE FROM pdc_task_skips WHERE jenis = 'siklus'");
		$this->db->query("UPDATE pdc_followups SET sumber = 'manual', kunci = '' WHERE sumber = 'siklus'");
		$this->db->query("UPDATE pdc_wa_templates SET jenis = 'umum' WHERE jenis = 'siklus'");
		$this->_enums('');
	}

	/** Daftar ENUM ketiga kolom + $extra */
	protected function _enums($extra)
	{
		$this->db->query('ALTER TABLE pdc_followups MODIFY sumber ENUM('.self::SOURCES.$extra.") NOT NULL DEFAULT 'manual'");
		$this->db->query('ALTER TABLE pdc_task_skips MODIFY jenis ENUM('.self::SKIPS.$extra.') NOT NULL');
		$this->db->query('ALTER TABLE pdc_wa_templates MODIFY jenis ENUM('.self::TPL.$extra.") NOT NULL DEFAULT 'umum'
			COMMENT 'dipilih otomatis untuk tugas sejenis'");
	}
}
