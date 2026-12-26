<?php

defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH.'libraries/Wa_message.php';

/**
 * Follow up WhatsApp Retail tahap 1 (migrasi 094, keputusan 23 Des 2026 — docs/keputusan/2026-12-23-follow-up-retail.md);
 * tahap 2A pemicu otomatis (migrasi 096 — Retail_followup_auto_model; sumber, otomatis_kunci, dibuat_oleh NULL = otomatis).
 * Follow up milik BA yang melayani (ba_id), tetap miliknya walau pindah toko; BA nonaktif → ditandai, lalu Admin memindahkannya
 * per toko ke BA pengganti (tahap 2B, migrasi 098 — dipindah_dari). TL & MR memantau follow up toko di wilayahnya (baca saja).
 * Status sama dengan PDC: direncanakan → terkirim → dibalas → membeli | batal, setiap status dicatat di retail_followup_log.
 * Pesan NULL = dirangkai dari template saat ditampilkan ({nama}, {produk}, {toko}, {tanggal_kunjungan}; {nama_ba} = akun yang
 * login) dan dikunci ke kolom pesan saat ditandai terkirim. "Jangan dihubungi" (pdc_customer_contact) berlaku juga di Retail.
 */
class Retail_followup_model extends MY_Model {

	const PER_PAGE    = 20;
	const RECENT_DAYS = 7;
	const OPEN   = array('direncanakan', 'terkirim', 'dibalas');
	const LABELS = array('direncanakan' => 'Direncanakan', 'terkirim' => 'Terkirim', 'dibalas' => 'Dibalas', 'membeli' => 'Membeli',
		'batal' => 'Batal');
	const NEXT   = array('direncanakan' => array('terkirim', 'batal'), 'terkirim' => array('dibalas', 'membeli', 'batal'),
		'dibalas' => array('membeli', 'batal'), 'membeli' => array(), 'batal' => array());
	/** sumber follow up otomatis (migrasi 096) => label di kartu */
	const AUTO = array('sample' => 'Setelah sample', 'pembelian' => 'Setelah membeli', 'lama' => 'Lama tidak datang',
		'ultah' => 'Ulang tahun');
	/** kode tab => [label, keterangan] */
	const TABS = array(
		'jatuh_tempo' => array('Jatuh tempo', 'Direncanakan hari ini atau sebelumnya'),
		'terjadwal'   => array('Terjadwal', 'Direncanakan setelah hari ini'),
		'menunggu'    => array('Menunggu hasil', 'Sudah terkirim / dibalas'),
		'selesai'     => array('Selesai', 'Membeli atau batal'),
	);

	/** @param array $d customer_id, ba_id, store_id, logbook_id, template_id, produk, catatan, pesan, tanggal_rencana */
	public function create(array $d, $user_id)
	{
		return $this->_transaction(function () use ($d, $user_id) { return $this->_insert($d, $user_id); }, 'Gagal menyimpan follow up.');
	}

	/** Follow up dari pemicu otomatis (Retail_followup_auto_model); otomatis_kunci ganda diabaikan @return int 1 bila dibuat */
	public function create_auto(array $d)
	{
		return $this->_transaction(function () use ($d) {
			$now = date('Y-m-d H:i:s');
			$row = $d + array('status' => 'direncanakan', 'dibuat_oleh' => NULL, 'dibuat_pada' => $now, 'diubah_pada' => $now);
			$this->db->query(str_replace('INSERT', 'INSERT IGNORE', $this->db->insert_string('retail_followups', $row)));
			if ( ! $this->db->affected_rows()) return 0;
			$this->_log((int) $this->db->insert_id(), 'direncanakan', NULL, $now);
			return 1;
		}, 'Gagal membuat follow up otomatis.');
	}

	/**
	 * Setiap LogBook disimpan (di dalam transaksinya): follow up "lama tidak datang" customer itu yang belum terkirim dibatalkan;
	 * tanggal follow-up diisi → follow up milik BA kunjungannya (tidak dibuat bila customer meminta tidak dihubungi).
	 * Template dipilih sesuai isi LogBook (beli / sample / umum).
	 */
	public function from_logbook(array $visit, $customer_id, $logbook_id, array $entry)
	{
		if ($customer_id) $this->_cancel_idle($customer_id);
		return $this->plan_from_logbook($visit, $customer_id, $logbook_id, $entry);
	}

	/** Seperti from_logbook tanpa membatalkan follow up "lama tidak datang" — dipakai Edit LogBook Admin (Logbook_edit_model) */
	public function plan_from_logbook(array $visit, $customer_id, $logbook_id, array $entry)
	{
		if (empty($entry['tanggal_follow_up']) || $this->do_not_contact($customer_id)) return NULL;
		$this->load->model('retail_wa_template_model');
		$items = $this->logbook_items($logbook_id);
		$t     = $this->retail_wa_template_model->pick($visit['ba_id'], $items['jenis']);
		return $this->_insert(array('customer_id' => (int) $customer_id, 'ba_id' => (int) $visit['ba_id'], 'sumber' => 'logbook',
			'store_id' => (int) $visit['store_id'], 'logbook_id' => (int) $logbook_id, 'asal_logbook_id' => (int) $logbook_id,
			'template_id' => $t ? $t['id'] : NULL, 'produk' => $items['produk'], 'tanggal_rencana' => $entry['tanggal_follow_up'],
			'catatan' => trim((string) $entry['catatan_follow_up']) ?: NULL), $visit['ba_id']);
	}

	/** @return array jenis (pembelian | sample | umum) & produk (barang dibeli, atau sample bila tidak membeli) */
	public function logbook_items($logbook_id)
	{
		$rows  = $this->db->select('i.jenis_item, p.nama_produk')->from('logbook_items i')->join('products p', 'p.id = i.produk_id')
			->where('i.logbook_id', (int) $logbook_id)->where_in('i.jenis_item', array('Purchase', 'Sample'))->order_by('i.id')
			->get()->result_array();
		$bought = array_filter($rows, function ($r) { return $r['jenis_item'] === 'Purchase'; });
		$names  = array_unique(array_column($bought ?: $rows, 'nama_produk'));
		return array('jenis' => $bought ? 'pembelian' : ($rows ? 'sample' : 'umum'),
			'produk' => mb_substr(implode(', ', $names), 0, 150) ?: NULL);
	}

	protected function _insert(array $d, $user_id)
	{
		$now = date('Y-m-d H:i:s');
		$this->db->insert('retail_followups', $d + array('status' => 'direncanakan', 'dibuat_oleh' => (int) $user_id,
			'dibuat_pada' => $now, 'diubah_pada' => $now));
		$id = (int) $this->db->insert_id();
		$this->_log($id, 'direncanakan', $user_id, $now);
		return $id;
	}

	/** Ubah follow up yang masih direncanakan. @param array $d template_id, produk, catatan, pesan, tanggal_rencana */
	public function update($id, array $d)
	{
		$this->db->where(array('id' => (int) $id, 'status' => 'direncanakan'))
			->update('retail_followups', $d + array('diubah_pada' => date('Y-m-d H:i:s')));
	}

	/** @param string|NULL $pesan pesan final saat ditandai terkirim (dikunci, {nama_ba} sudah terisi) */
	public function set_status($id, $status, $user_id, $pesan = NULL)
	{
		$this->_transaction(function () use ($id, $status, $user_id, $pesan) {
			$now = date('Y-m-d H:i:s');
			$set = array('status' => $status, 'diubah_pada' => $now) + ($pesan !== NULL ? array('pesan' => $pesan) : array())
				+ ($status === 'terkirim' ? array('terkirim_oleh' => (int) $user_id, 'terkirim_pada' => $now) : array());
			$this->db->where('id', (int) $id)->update('retail_followups', $set);
			$this->_log($id, $status, $user_id, $now);
		}, 'Gagal mengubah status follow up.');
	}

	/** Customer meminta tidak dihubungi: dicatat di status kontak bersama PDC, follow up terbuka BA ini untuk customer itu dibatalkan */
	public function do_not_contact_from($fu, $user_id)
	{
		$this->load->model('pdc_customer_model');
		$this->_transaction(function () use ($fu, $user_id) {
			$this->pdc_customer_model->set_contact($fu['customer_id'], 'tidak', $user_id);
			$open = $this->db->select('id')->where(array('customer_id' => (int) $fu['customer_id'], 'ba_id' => (int) $fu['ba_id']))
				->where_in('status', self::OPEN)->get('retail_followups')->result_array();
			foreach (array_column($open, 'id') as $id) $this->_cancel($id, $user_id);
		}, 'Gagal mencatat permintaan customer.');
	}

	/** Customer datang lagi: follow up "lama tidak datang" yang masih direncanakan dibatalkan (oleh sistem) */
	protected function _cancel_idle($customer_id)
	{
		$ids = $this->db->select('id')->where(array('customer_id' => (int) $customer_id, 'sumber' => 'lama', 'status' => 'direncanakan'))
			->get('retail_followups')->result_array();
		foreach (array_column($ids, 'id') as $id) $this->_cancel($id, NULL);
	}

	/** Batalkan follow up yang masih direncanakan (Edit LogBook Admin: tanggal follow-up dikosongkan), di transaksi pemanggil */
	public function cancel_planned($id, $user_id)
	{
		$planned = $this->db->where(array('id' => (int) $id, 'status' => 'direncanakan'))->count_all_results('retail_followups');
		if ($planned) $this->_cancel($id, $user_id);
	}

	protected function _cancel($id, $user_id)
	{
		$now = date('Y-m-d H:i:s');
		$this->db->where('id', (int) $id)->update('retail_followups', array('status' => 'batal', 'diubah_pada' => $now));
		$this->_log($id, 'batal', $user_id, $now);
	}

	protected function _log($id, $status, $user_id, $now)
	{
		$this->db->insert('retail_followup_log',
			array('followup_id' => (int) $id, 'status' => $status, 'oleh' => $user_id ? (int) $user_id : NULL, 'pada' => $now));
	}

	/** Customer masih punya follow up direncanakan milik BA ini (pemicu otomatis tidak menambah lagi) */
	public function has_planned($customer_id, $ba_id)
	{
		return (bool) $this->db->where(array('customer_id' => (int) $customer_id, 'ba_id' => (int) $ba_id, 'status' => 'direncanakan'))
			->count_all_results('retail_followups');
	}

	public function do_not_contact($customer_id)
	{
		return (bool) $this->db->select('jangan_hubungi_pada')->where('customer_id', (int) $customer_id)
			->where('jangan_hubungi_pada IS NOT NULL', NULL, FALSE)->get('pdc_customer_contact')->row();
	}

	/** @return array|NULL satu follow up lengkap (untuk aksi): + no_hp, jangan_hubungi_pada, template_isi, toko, tanggal_kunjungan */
	public function find($id)
	{
		$rows = $this->_select()->where('f.id', (int) $id)->get()->result_array();
		return $rows ? $rows[0] : NULL;
	}

	/** @param array $f tab (TABS), ba (0 = semua BA), offset */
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

	/** @return array<string, int> jumlah per tab; $store_id 0 = semua toko */
	public function tab_counts($ba_id, $store_id = 0)
	{
		$counts = array();
		foreach (array_keys(self::TABS) as $tab) {
			$counts[$tab] = $this->search_count(array('tab' => $tab, 'ba' => $ba_id, 'toko' => $store_id));
		}
		return $counts;
	}

	/** @return array follow up jatuh tempo milik BA (Dashboard), paling lama dulu */
	public function due($ba_id, $limit)
	{
		$rows = $this->_list(array('tab' => 'jatuh_tempo', 'ba' => (int) $ba_id))->order_by('f.tanggal_rencana, f.id')->limit((int) $limit);
		return $this->_with_log($rows->get()->result_array());
	}

	/** Lencana menu Follow up: jatuh tempo milik BA */
	public function due_count($ba_id)
	{
		return $this->db->where(array('ba_id' => (int) $ba_id, 'status' => 'direncanakan'))->where('tanggal_rencana <=', date('Y-m-d'))
			->count_all_results('retail_followups');
	}

	/** Lencana tab "Daftar" pemantau (revisi UI 25 Des 2026): jatuh tempo semua BA di wilayah akun ini */
	public function due_all()
	{
		return $this->search_count(array('tab' => 'jatuh_tempo', 'ba' => 0, 'toko' => 0));
	}

	/**
	 * Sapaan lain dalam RECENT_DAYS hari terakhir (peringatan agar customer tidak disapa dua kali, retail_followup_recent()).
	 * @return array [terakhir dikirim tim Primaderma Center, terakhir dikirim BA lain] — NULL bila tidak ada
	 */
	public function recent_contact($customer_id, $ba_id)
	{
		$since = date('Y-m-d H:i:s', strtotime('-'.self::RECENT_DAYS.' days'));
		$pdc   = $this->db->select_max('terkirim_pada', 'pada')->where('customer_id', (int) $customer_id)
			->where('terkirim_pada >=', $since)->get('pdc_followups')->row('pada');
		$other = $this->db->select_max('terkirim_pada', 'pada')->where('customer_id', (int) $customer_id)->where('ba_id <>', (int) $ba_id)
			->where('terkirim_pada >=', $since)->get('retail_followups')->row('pada');
		return array($pdc, $other);
	}

	/** @return array|NULL LogBook terakhir customer (konteks pesan follow up manual): id, store_id, toko, tanggal_kunjungan */
	public function last_logbook($customer_id)
	{
		return $this->db->select('l.id, v.store_id, s.nama_toko toko, v.tanggal tanggal_kunjungan')->from('logbooks l')
			->join('visits v', 'v.id = l.visit_id')->join('stores s', 's.id = v.store_id', 'left')
			->where('l.customer_id', (int) $customer_id)
			->order_by('v.tanggal DESC, l.id DESC')->limit(1)->get()->row_array() ?: NULL;
	}

	/**
	 * Pesan yang ditampilkan / dikirim: pesan tersimpan, atau template dirangkai dengan data follow up; {nama_ba} = $sender.
	 * @return string|NULL NULL bila belum ada pesan & template (BA perlu menyiapkan pesan)
	 */
	public static function message(array $fu, $sender)
	{
		$text = $fu['pesan'] !== NULL ? $fu['pesan']
			: ($fu['template_isi'] !== NULL ? Wa_message::render($fu['template_isi'], self::vars($fu)) : NULL);
		return $text === NULL ? NULL : Wa_message::sign($text, (string) $sender);
	}

	/** @return array variabel pesan Retail (Wa_message::RETAIL_VARIABLES) dari satu baris follow up */
	public static function vars(array $fu)
	{
		$on  = $fu['tanggal_kunjungan'];
		$day = $on ? tanggal_indo($on, 'short').' '.date('Y', strtotime($on)) : '';
		return array('nama' => Wa_message::panggilan($fu['nama_customer']), 'produk' => (string) $fu['produk'],
			'toko' => $fu['toko'] !== NULL ? mb_convert_case(mb_strtolower($fu['toko']), MB_CASE_TITLE) : '', 'tanggal_kunjungan' => $day);
	}

	protected function _list(array $f)
	{
		$this->_select();
		$today = $this->db->escape(date('Y-m-d'));
		$where = array(
			'jatuh_tempo' => array("f.status = 'direncanakan'", 'f.tanggal_rencana <= '.$today),
			'terjadwal'   => array("f.status = 'direncanakan'", 'f.tanggal_rencana > '.$today),
			'menunggu'    => array("f.status IN ('terkirim', 'dibalas')"),
			'selesai'     => array("f.status IN ('membeli', 'batal')"),
		);
		foreach ($where[$f['tab']] as $w) $this->db->where($w, NULL, FALSE);
		if ( ! empty($f['ba'])) $this->db->where('f.ba_id', (int) $f['ba']);
		if ( ! empty($f['toko'])) $this->db->where('f.store_id', (int) $f['toko']);
		return $this->where_store('f.store_id');   // TL / MR: toko di wilayahnya (098); BA & Admin: tanpa batas
	}

	protected function _select()
	{
		$since = $this->db->escape(date('Y-m-d H:i:s', strtotime('-'.self::RECENT_DAYS.' days')));
		return $this->db->select("f.*, c.kode, c.nama_customer, c.no_hp, k.jangan_hubungi_pada, t.nama template, t.isi template_isi,
			s.nama_toko toko, v.tanggal tanggal_kunjungan, u.nama_lengkap ba_nama, u.username ba_username, u.status_aktif ba_aktif,
			(SELECT d.nama_lengkap FROM users d WHERE d.id = f.dipindah_dari) dipindah_nama,
			(SELECT MAX(p.terkirim_pada) FROM pdc_followups p WHERE p.customer_id = f.customer_id
				AND p.terkirim_pada >= $since) pdc_terakhir,
			(SELECT MAX(r.terkirim_pada) FROM retail_followups r WHERE r.customer_id = f.customer_id AND r.ba_id <> f.ba_id
				AND r.terkirim_pada >= $since) retail_terakhir", FALSE)
			->from('retail_followups f')->join('customers c', 'c.id = f.customer_id')->join('users u', 'u.id = f.ba_id')
			->join('pdc_customer_contact k', 'k.customer_id = f.customer_id', 'left')
			->join('retail_wa_templates t', 't.id = f.template_id', 'left')->join('logbooks l', 'l.id = f.logbook_id', 'left')
			->join('visits v', 'v.id = l.visit_id', 'left')->join('stores s', 's.id = COALESCE(v.store_id, f.store_id)', 'left');
	}

	/** Tambah log[] (status, oleh, pada) ke setiap follow up */
	protected function _with_log(array $rows)
	{
		if ( ! $rows) return array();
		$log = $this->db->select("l.followup_id, l.status, l.pada, COALESCE(u.nama_lengkap, 'sistem') oleh", FALSE)
			->from('retail_followup_log l')->join('users u', 'u.id = l.oleh', 'left')
			->where_in('l.followup_id', array_column($rows, 'id'))->order_by('l.id')
			->get()->result_array();
		$by = array();
		foreach ($log as $l) $by[$l['followup_id']][] = $l;
		return array_map(function ($r) use ($by) { return $r + array('log' => isset($by[$r['id']]) ? $by[$r['id']] : array()); }, $rows);
	}
}
