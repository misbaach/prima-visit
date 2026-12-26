<?php

defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH.'libraries/Wa_message.php';

/**
 * Follow up WhatsApp Primaderma Center (migrasi 075): satu daftar bersama tim PDC (keputusan 15 Des 2026), setiap status
 * dicatat di pdc_followup_log (siapa & kapan). Status: direncanakan → terkirim → dibalas → membeli | batal.
 * Pelanggan "jangan dihubungi" tidak bisa dibuatkan follow up dan tidak bisa ditandai terkirim.
 * Bagian 2 (migrasi 076): atribusi — belanja PDC pertama ≤ 14 hari setelah ditandai terkirim dicatat (salesorder_id) dan follow up
 * yang masih terbuka otomatis menjadi "membeli" (jejak tanpa akun); rekap 30 hari per template & per pengirim.
 * Migrasi 080: sumber 'habis' (tugas Hampir habis per barang; kunci "<id lama pakai>:<tanggal beli>").
 * Migrasi 088: follow up otomatis dari penjualan (Pdc_followup_auto_model) — otomatis_kunci & salesorder_asal (nomor order asal
 * ditampilkan); dibuat_oleh = pemilik untuk filter "Milik saya", NULL bila penjualnya belum ditautkan ke akun.
 * Migrasi 099: sumber 'analitik' — dibuat massal dari pelanggan hasil filter Analitik (Pdc_followup_campaign_model).
 * Migrasi 100: kampanye_id — follow up analitik tergabung dalam kampanye bernama (hasil di Pdc_campaign_report_model).
 */
class Pdc_followup_model extends MY_Model {

	const PER_PAGE = 20;
	const ATTRIBUTION_DAYS = 14;
	const RECAP_DAYS = 30;
	const OPEN     = array('direncanakan', 'terkirim', 'dibalas');
	const LABELS   = array('direncanakan' => 'Direncanakan', 'terkirim' => 'Terkirim', 'dibalas' => 'Dibalas', 'membeli' => 'Membeli',
		'batal' => 'Batal');
	const NEXT     = array('direncanakan' => array('terkirim', 'batal'), 'terkirim' => array('dibalas', 'membeli', 'batal'),
		'dibalas' => array('membeli', 'batal'), 'membeli' => array(), 'batal' => array());
	const SOURCES  = array('manual' => 'Manual', 'ulang_tahun' => 'Ulang tahun', 'baru' => 'Pelanggan baru',
		'perhatian' => 'Perlu diajak kembali', 'aturan' => 'Aturan otomatis', 'habis' => 'Hampir habis', 'cek_kulit' => 'Ajakan cek kulit',
		'analitik' => 'Dari analitik', 'siklus' => 'Siklus belanja');
	/** kode tab => [label, keterangan] halaman Follow up */
	const TABS = array(
		'jatuh_tempo' => array('Jatuh tempo', 'Direncanakan hari ini atau sebelumnya'),
		'terjadwal'   => array('Terjadwal', 'Direncanakan setelah hari ini'),
		'menunggu'    => array('Menunggu hasil', 'Sudah terkirim / dibalas'),
		'selesai'     => array('Selesai', 'Membeli atau batal'),
	);

	/** @param array $d customer_id, sumber, kunci, template_id, produk, pesan, tanggal_rencana */
	public function create(array $d, $user_id)
	{
		return $this->_transaction(function () use ($d, $user_id) {
			$now = date('Y-m-d H:i:s');
			$this->db->insert('pdc_followups', $d + array('status' => 'direncanakan', 'dibuat_oleh' => (int) $user_id,
				'dibuat_pada' => $now, 'diubah_pada' => $now));
			$id = (int) $this->db->insert_id();
			$this->_log($id, 'direncanakan', $user_id, $now);
			return $id;
		}, 'Gagal menyimpan follow up.');
	}

	/** @return array|NULL follow up + no_hp & jangan_hubungi_pada pelanggannya */
	public function find($id)
	{
		return $this->db->select('f.*, c.no_hp, k.jangan_hubungi_pada')->from('pdc_followups f')
			->join('customers c', 'c.id = f.customer_id')->join('pdc_customer_contact k', 'k.customer_id = f.customer_id', 'left')
			->where('f.id', (int) $id)->get()->row_array() ?: NULL;
	}

	public function set_status($id, $status, $user_id)
	{
		$this->_transaction(function () use ($id, $status, $user_id) {
			$now = date('Y-m-d H:i:s');
			$set = array('status' => $status, 'diubah_pada' => $now)
				+ ($status === 'terkirim' ? array('terkirim_oleh' => (int) $user_id, 'terkirim_pada' => $now) : array());
			$signed = $status === 'terkirim' ? $this->_signed_sql($user_id) : NULL;   // dihitung sebelum menyusun UPDATE
			if ($signed) $this->db->set('pesan', $signed, FALSE);
			$this->db->where('id', (int) $id)->update('pdc_followups', $set);
			$this->_log($id, $status, $user_id, $now);
		}, 'Gagal mengubah status follow up.');
	}

	/** Ditandai terkirim: {nama_ba} di pesan dikunci menjadi nama panggilan akun pengirim (migrasi 093) */
	protected function _signed_sql($user_id)
	{
		$user = $this->db->select('nama_lengkap, username')->get_where('users', array('id' => (int) $user_id))->row_array();
		$name = $user ? Wa_message::sender($user) : '';
		if ($name === '') return NULL;
		return 'REPLACE(pesan, '.$this->db->escape('{'.Wa_message::SENDER.'}').', '.$this->db->escape($name).')';
	}

	/** $user_id NULL = otomatis (atribusi belanja) */
	protected function _log($id, $status, $user_id, $now)
	{
		$this->db->insert('pdc_followup_log', array('followup_id' => (int) $id, 'status' => $status,
			'oleh' => $user_id === NULL ? NULL : (int) $user_id, 'pada' => $now));
	}

	/**
	 * Atribusi pembelian: follow up terkirim/dibalas/membeli tanpa order tertaut + belanja PDC pertama setelah waktu terkirim
	 * (≤ ATTRIBUTION_DAYS hari) → salesorder_id; yang masih terbuka menjadi "membeli". Dipanggil setelah sinkron Jubelio & saat
	 * halaman Follow up dibuka. @return int jumlah follow up yang berubah menjadi membeli
	 */
	public function attribute()
	{
		$rows = $this->db->query("SELECT f.id, f.status, (SELECT o.salesorder_id FROM jubelio_orders o WHERE o.customer_id = f.customer_id
			AND o.tanggal > f.terkirim_pada AND o.tanggal <= f.terkirim_pada + INTERVAL ".self::ATTRIBUTION_DAYS." DAY
			ORDER BY o.tanggal, o.salesorder_id LIMIT 1) so FROM pdc_followups f WHERE f.terkirim_pada IS NOT NULL
			AND f.salesorder_id IS NULL AND f.status IN ('terkirim', 'dibalas', 'membeli') HAVING so IS NOT NULL")->result_array();
		return array_sum(array_map(array($this, '_attribute_one'), $rows));
	}

	/** @return int 1 bila status berubah menjadi membeli (guard: status & order belum berubah sejak dibaca) */
	protected function _attribute_one(array $r)
	{
		return $this->_transaction(function () use ($r) {
			$now = date('Y-m-d H:i:s');
			$buy = $r['status'] !== 'membeli';
			$set = array('salesorder_id' => $r['so']) + ($buy ? array('status' => 'membeli', 'diubah_pada' => $now) : array());
			$this->db->where(array('id' => (int) $r['id'], 'status' => $r['status']))->where('salesorder_id IS NULL', NULL, FALSE)
				->update('pdc_followups', $set);
			if ( ! $buy || ! $this->db->affected_rows()) return 0;
			$this->_log($r['id'], 'membeli', NULL, $now);
			return 1;
		}, 'Gagal mencatat atribusi follow up.');
	}

	/** @return array total (terkirim, membeli, nilai) + per template & per pengirim — follow up terkirim RECAP_DAYS hari terakhir */
	public function recap()
	{
		$by = function ($group, $label) {
			return $this->_recap()->select($label.' nama', FALSE)->group_by($group)->order_by('terkirim DESC, nama')->get()->result_array();
		};
		return array('total' => $this->_recap()->get()->row_array(),
			'template' => $by('t.id, t.nama', "COALESCE(t.nama, 'Tanpa template')"),
			'ba' => $by('u.id, u.nama_lengkap', "COALESCE(u.nama_lengkap, 'Akun terhapus')"));
	}

	protected function _recap()
	{
		return $this->db->select("COUNT(*) terkirim, SUM(f.status = 'membeli') membeli, COALESCE(SUM(o.grand_total), 0) nilai", FALSE)
			->from('pdc_followups f')->join('jubelio_orders o', 'o.salesorder_id = f.salesorder_id', 'left')
			->join('pdc_wa_templates t', 't.id = f.template_id', 'left')->join('users u', 'u.id = f.terkirim_oleh', 'left')
			->where('f.terkirim_pada >=', date('Y-m-d', strtotime('-'.(self::RECAP_DAYS - 1).' days')));
	}

	/** @param array $f tab (TABS), saya (user id atau 0), offset */
	public function search(array $f)
	{
		$order = $f['tab'] === 'selesai' || $f['tab'] === 'menunggu' ? 'f.diubah_pada DESC' : 'f.tanggal_rencana, f.id';
		$rows  = $this->_list($f)->order_by($order, '', FALSE)->limit(self::PER_PAGE, (int) $f['offset'])->get()->result_array();
		return $this->_with_log($rows);
	}

	public function search_count(array $f)
	{
		return $this->_list($f)->count_all_results();
	}

	/** @return array<string, int> jumlah per tab (filter "milik saya" ikut) */
	public function tab_counts($mine)
	{
		$counts = array();
		foreach (array_keys(self::TABS) as $tab) $counts[$tab] = $this->search_count(array('tab' => $tab, 'saya' => $mine));
		return $counts;
	}

	/** @return array semua follow up satu pelanggan, terbaru dulu (profil) */
	public function for_customer($customer_id)
	{
		$this->_select()->where('f.customer_id', (int) $customer_id)->order_by('f.dibuat_pada DESC, f.id DESC');
		return $this->_with_log($this->db->get()->result_array());
	}

	/** @return array follow up direncanakan sampai hari ini (Tugas Hari Ini), paling lama dulu */
	public function due($limit)
	{
		$rows = $this->_list(array('tab' => 'jatuh_tempo', 'saya' => 0))->order_by('f.tanggal_rencana, f.id')->limit((int) $limit)->get();
		return $this->_with_log($rows->result_array());
	}

	/** Badge menu Tugas Hari Ini */
	public function due_count()
	{
		return $this->db->where('status', 'direncanakan')->where('tanggal_rencana <=', date('Y-m-d'))->count_all_results('pdc_followups');
	}

	protected function _list(array $f)
	{
		$this->_select();
		$today = date('Y-m-d');
		$where = array(
			'jatuh_tempo' => array("f.status = 'direncanakan'", 'f.tanggal_rencana <= '.$this->db->escape($today)),
			'terjadwal'   => array("f.status = 'direncanakan'", 'f.tanggal_rencana > '.$this->db->escape($today)),
			'menunggu'    => array("f.status IN ('terkirim', 'dibalas')"),
			'selesai'     => array("f.status IN ('membeli', 'batal')"),
		);
		foreach ($where[$f['tab']] as $w) $this->db->where($w, NULL, FALSE);
		if ( ! empty($f['saya'])) $this->db->where('f.dibuat_oleh', (int) $f['saya']);
		return $this->db;
	}

	protected function _select()
	{
		return $this->db->select('f.*, c.kode, c.nama_customer, c.no_hp, k.wa_setuju_pada, k.jangan_hubungi_pada, t.nama template,
			r.nama aturan, o.salesorder_no, o.tanggal belanja_pada, o.grand_total belanja_nilai, oa.salesorder_no asal_no,
			pc.nama kampanye')
			->from('pdc_followups f')->join('customers c', 'c.id = f.customer_id')
			->join('pdc_customer_contact k', 'k.customer_id = c.id', 'left')
			->join('pdc_wa_templates t', 't.id = f.template_id', 'left')->join('pdc_followup_rules r', 'r.id = f.aturan_id', 'left')
			->join('jubelio_orders o', 'o.salesorder_id = f.salesorder_id', 'left')
			->join('jubelio_orders oa', 'oa.salesorder_id = f.salesorder_asal', 'left')
			->join('pdc_campaigns pc', 'pc.id = f.kampanye_id', 'left');
	}

	/** Tambah log[] (status, oleh, pada) ke setiap follow up */
	protected function _with_log(array $rows)
	{
		if ( ! $rows) return array();
		$log = $this->db->select("l.followup_id, l.status, l.pada, IF(l.oleh IS NULL, 'otomatis', u.nama_lengkap) oleh", FALSE)
			->from('pdc_followup_log l')->join('users u', 'u.id = l.oleh', 'left')
			->where_in('l.followup_id', array_column($rows, 'id'))->order_by('l.id')
			->get()->result_array();
		$by = array();
		foreach ($log as $l) $by[$l['followup_id']][] = $l;
		return array_map(function ($r) use ($by) { return $r + array('log' => isset($by[$r['id']]) ? $by[$r['id']] : array()); }, $rows);
	}

	/** @return array template (id, nama, jenis, isi, aktif, urutan) — $active_only untuk form follow up */
	public function templates($active_only)
	{
		if ($active_only) $this->db->where('aktif', 1);
		return $this->db->order_by('urutan, id')->get('pdc_wa_templates')->result_array();
	}

	public function template($id)
	{
		return $this->db->get_where('pdc_wa_templates', array('id' => (int) $id))->row_array() ?: NULL;
	}

	/** @param array $t nama, jenis, isi, aktif; $id 0 = baru (urutan terakhir) */
	public function save_template($id, array $t, $user_id)
	{
		$t += array('diubah_oleh' => (int) $user_id, 'diubah_pada' => date('Y-m-d H:i:s'));
		if ($id) return $this->db->where('id', (int) $id)->update('pdc_wa_templates', $t);
		$t['urutan'] = (int) $this->db->select_max('urutan')->get('pdc_wa_templates')->row('urutan') + 1;
		$this->db->insert('pdc_wa_templates', $t);
	}
}
