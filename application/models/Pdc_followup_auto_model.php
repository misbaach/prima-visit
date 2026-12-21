<?php

defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH.'libraries/Wa_message.php';

/**
 * Follow up otomatis dari penjualan Primaderma Center (migrasi 088, keputusan 21 Des 2026 —
 * docs/keputusan/2026-12-21-follow-up-dari-penjualan.md). Belanja POS langsung menjadi follow up "direncanakan" dengan pesan
 * terisi, tanpa tombol Follow up / Lewati di Tugas Hari Ini:
 * - aturan: tiap aturan aktif, dari belanja terakhir setiap pelanggan (sejak aturan.mulai) — rencana = tanggal belanja + N hari;
 * - baru: belanja pertama ≤ 7 hari lalu — rencana = hari belanja itu;
 * - habis: barang berlama pakai, perkiraan habis paling lama 30 hari lalu — rencana = 7 hari sebelum perkiraan habis.
 * Hanya belanja sejak app_settings 'pdc_followup_mulai' (migrasi 089: 1 Des 2026) — order lebih lama tidak dibuatkan.
 * Belanja baru membatalkan follow up otomatis lama yang belum terkirim (aturan yang sama / barang yang sama; jejak "otomatis").
 * Tidak dibuat bila: jangan dihubungi, nomor bukan nomor WhatsApp Indonesia, tugas yang sama sudah di-follow up atau dilewati
 * manual, atau tidak ada template aktif. Pemilik (Milik saya) = akun yang ditautkan ke penjual order; {nama_ba} = nama panggilan
 * penjual (akun, lalu nama di Jubelio, lalu "Admin"). Dijalankan setelah sinkron Jubelio & saat Tugas Hari Ini / Follow up dibuka;
 * otomatis_kunci unik menjaga agar tidak ganda bila berjalan bersamaan.
 *
 * @property Pdc_skin_suggestion_model $pdc_skin_suggestion_model
 */
class Pdc_followup_auto_model extends MY_Model {

	const NEW_DAYS  = 7;
	const DUE_DAYS  = 7;
	const DUE_BACK  = 30;
	const NO_SELLER = 'Admin';
	/** app_settings: belanja paling awal yang dibuatkan follow up otomatis (migrasi 089: 2026-12-01; kosong = semua) */
	const SINCE_KEY = 'pdc_followup_mulai';
	const PRODUCT_MAX = 150;
	const U = ' COLLATE utf8mb4_unicode_ci';
	/** per pelanggan: belanja pertama & terakhir + order-nya (urutan tanggal, lalu id) */
	const LAST_SQL = "(SELECT customer_id, MIN(tanggal) p, MAX(tanggal) t,
		SUBSTRING_INDEX(GROUP_CONCAT(salesorder_id ORDER BY tanggal, salesorder_id), ',', 1) + 0 asal_p,
		SUBSTRING_INDEX(GROUP_CONCAT(salesorder_id ORDER BY tanggal DESC, salesorder_id DESC), ',', 1) + 0 asal_t
		FROM jubelio_orders WHERE customer_id IS NOT NULL GROUP BY customer_id)";
	/** per pelanggan & barang berlama pakai: tanggal beli terakhir & order-nya */
	const DUE_SQL = "(SELECT o.customer_id, d.id durasi_id, d.nama_barang, d.hari, MAX(DATE(o.tanggal)) beli,
		SUBSTRING_INDEX(GROUP_CONCAT(o.salesorder_id ORDER BY o.tanggal DESC, o.salesorder_id DESC), ',', 1) + 0 asal
		FROM jubelio_orders o JOIN jubelio_order_items i ON i.salesorder_id = o.salesorder_id
		JOIN pdc_item_durations d ON d.kode_barang = i.kode_barang
		WHERE o.customer_id IS NOT NULL AND d.hari IS NOT NULL GROUP BY o.customer_id, d.id, d.nama_barang, d.hari)";

	/** @return int jumlah follow up otomatis yang baru dibuat */
	public function generate()
	{
		$templates = $this->db->where('aktif', 1)->order_by('urutan, id')->get('pdc_wa_templates')->result_array();
		$since = $this->db->select('nilai')->where('kunci', self::SINCE_KEY)->get('app_settings')->row('nilai');
		$made  = 0;
		foreach ($this->_candidates($since ?: '1000-01-01') as $c) $made += $this->_create($c, $templates);
		return $made;
	}

	/** Follow up otomatis yang belum ada dari belanja sejak $since, untuk pelanggan yang boleh dihubungi (penjual & akunnya ikut) */
	protected function _candidates($since)
	{
		$sql = 'SELECT a.*, c.nama_customer, c.no_hp, s.user_id pemilik, COALESCE(u.nama_lengkap, s.nama) penjual
			FROM ('.$this->_rules_sql().' UNION ALL '.self::_new_sql().' UNION ALL '.self::_due_sql().') a
			JOIN customers c ON c.id = a.customer_id LEFT JOIN pdc_customer_contact k ON k.customer_id = c.id
			LEFT JOIN jubelio_orders o ON o.salesorder_id = a.asal LEFT JOIN jubelio_salesmen s ON s.salesmen_id = o.salesmen_id
			LEFT JOIN users u ON u.id = s.user_id LEFT JOIN pdc_followups f ON f.otomatis_kunci = a.otomatis_kunci
			WHERE f.id IS NULL AND k.jangan_hubungi_pada IS NULL AND a.beli >= ?
			AND NOT EXISTS (SELECT 1 FROM pdc_followups m WHERE m.customer_id = a.customer_id AND m.sumber = a.sumber
				AND IFNULL(m.aturan_id, 0) = a.aturan_id AND m.kunci = a.kunci)
			AND NOT EXISTS (SELECT 1 FROM pdc_task_skips t WHERE t.customer_id = a.customer_id AND t.jenis = a.sumber
				AND t.aturan_id = a.aturan_id AND t.kunci = a.kunci)
			ORDER BY a.rencana, a.customer_id';
		return $this->db->query($sql, array($since))->result_array();
	}

	/** Aturan aktif × belanja terakhir tiap pelanggan (sejak aturan.mulai) */
	protected function _rules_sql()
	{
		return "SELECT x.customer_id, 'aturan'".self::U." sumber, r.id aturan_id, CONCAT(DATE(x.t))".self::U." kunci,
			CONCAT('aturan:', r.id, ':', x.asal_t)".self::U." otomatis_kunci, DATE(x.t) + INTERVAL r.hari DAY rencana, x.asal_t asal,
			r.template_id, 'pemakaian' jenis, NULL produk, DATE(x.t) beli
			FROM ".self::LAST_SQL.' x JOIN pdc_followup_rules r ON r.aktif = 1 AND (r.mulai IS NULL OR DATE(x.t) >= r.mulai)';
	}

	protected static function _new_sql()
	{
		return "SELECT x.customer_id, 'baru'".self::U.", 0, CONCAT(DATE(x.p))".self::U.", CONCAT('baru:0:', x.asal_p)".self::U.",
			DATE(x.p), x.asal_p, NULL, 'baru', NULL, DATE(x.p)
			FROM ".self::LAST_SQL.' x WHERE DATE(x.p) >= CURDATE() - INTERVAL '.(self::NEW_DAYS - 1).' DAY';
	}

	protected static function _due_sql()
	{
		return "SELECT h.customer_id, 'habis'".self::U.", 0, CONCAT(h.durasi_id, ':', h.beli)".self::U.",
			CONCAT('habis:', h.durasi_id, ':', h.asal)".self::U.", h.beli + INTERVAL h.hari - ".self::DUE_DAYS." DAY, h.asal, NULL,
			'habis', h.nama_barang, h.beli
			FROM ".self::DUE_SQL.' h WHERE h.beli + INTERVAL h.hari DAY >= CURDATE() - INTERVAL '.self::DUE_BACK.' DAY';
	}

	/** @return int 1 bila follow up dibuat */
	protected function _create(array $c, array $templates)
	{
		$tpl = self::_template($templates, $c);
		if ( ! $tpl || ! Wa_message::number($c['no_hp'])) return 0;
		$c['produk'] = $c['produk'] !== NULL ? $c['produk'] : $this->_products($c['asal']);
		$c['cara_pakai'] = self::usage_text($this->_usage($c));
		$c['kulit'] = $this->_skin($c['customer_id']);
		return $this->_transaction(function () use ($c, $tpl) {
			$this->_cancel_older($c);
			$this->db->query(str_replace('INSERT', 'INSERT IGNORE', $this->db->insert_string('pdc_followups', self::_row($c, $tpl))));
			if ( ! $this->db->affected_rows()) return 0;
			$this->_log((int) $this->db->insert_id(), 'direncanakan');
			return 1;
		}, 'Gagal membuat follow up otomatis.');
	}

	/** Template aturan bila masih aktif, lalu template sejenis, lalu template aktif pertama */
	protected static function _template(array $templates, array $c)
	{
		$by_id   = array_column($templates, NULL, 'id');
		$by_kind = array_column(array_reverse($templates), NULL, 'jenis');
		if ($c['template_id'] && isset($by_id[$c['template_id']])) return $by_id[$c['template_id']];
		return isset($by_kind[$c['jenis']]) ? $by_kind[$c['jenis']] : (reset($templates) ?: NULL);
	}

	/** Cek kulit terakhir di PDC: {tanggal_cek} & {ringkasan_kulit} (migrasi 092; kosong bila belum pernah) */
	protected function _skin($customer_id)
	{
		$this->load->model('pdc_skin_suggestion_model');
		return $this->pdc_skin_suggestion_model->for_customer($customer_id) ?: array('tanggal' => NULL, 'ringkasan' => '');
	}

	protected static function _day($date)
	{
		return $date ? tanggal_indo($date, 'short').' '.date('Y', strtotime($date)) : '';
	}

	protected static function _row(array $c, array $tpl)
	{
		$now  = date('Y-m-d H:i:s');
		$vars = array('nama' => Wa_message::panggilan($c['nama_customer']), 'produk' => $c['produk'],
			'tanggal_belanja' => self::_day($c['beli']),
			'nama_ba' => Wa_message::panggilan((string) $c['penjual']) ?: self::NO_SELLER, 'cara_pakai' => $c['cara_pakai'],
			'tanggal_cek' => self::_day($c['kulit']['tanggal']), 'ringkasan_kulit' => $c['kulit']['ringkasan']);
		return array('customer_id' => (int) $c['customer_id'], 'sumber' => $c['sumber'], 'aturan_id' => (int) $c['aturan_id'] ?: NULL,
			'kunci' => $c['kunci'], 'otomatis_kunci' => $c['otomatis_kunci'], 'salesorder_asal' => (int) $c['asal'],
			'template_id' => (int) $tpl['id'], 'produk' => $c['produk'], 'tanggal_rencana' => $c['rencana'],
			'pesan' => mb_substr(Wa_message::render($tpl['isi'], $vars), 0, Wa_message::MAX_LENGTH), 'status' => 'direncanakan',
			'dibuat_oleh' => $c['pemilik'] ? (int) $c['pemilik'] : NULL, 'dibuat_pada' => $now, 'diubah_pada' => $now);
	}

	/** Belanja baru: follow up otomatis lama yang belum terkirim untuk aturan / barang yang sama dibatalkan */
	protected function _cancel_older(array $c)
	{
		if ($c['sumber'] === 'baru') return;
		$prefix = $c['sumber'].':'.($c['sumber'] === 'habis' ? strstr($c['kunci'], ':', TRUE) : (int) $c['aturan_id']).':';
		$ids = array_column($this->db->select('id')->where(array('customer_id' => (int) $c['customer_id'], 'status' => 'direncanakan'))
			->like('otomatis_kunci', $prefix, 'after')->get('pdc_followups')->result_array(), 'id');
		if ( ! $ids) return;
		$this->db->where_in('id', $ids)->update('pdc_followups', array('status' => 'batal', 'diubah_pada' => date('Y-m-d H:i:s')));
		foreach ($ids as $id) $this->_log((int) $id, 'batal');
	}

	protected function _log($id, $status)
	{
		$this->db->insert('pdc_followup_log', array('followup_id' => $id, 'status' => $status, 'oleh' => NULL,
			'pada' => date('Y-m-d H:i:s')));
	}

	/** Nama barang order asal (lihat product_text) */
	protected function _products($salesorder_id)
	{
		return self::product_text(array_column($this->db->distinct()->select('nama_barang')->where('salesorder_id', (int) $salesorder_id)
			->where("nama_barang <> ''", NULL, FALSE)->order_by('nama_barang')->get('jubelio_order_items')->result_array(), 'nama_barang'));
	}

	/** @return array[] nama_barang, cara_pakai — barang order asal yang cara pakainya diisi (Hampir habis: barang itu saja) */
	protected function _usage(array $c)
	{
		$this->db->select('nama_barang, cara_pakai')->from('pdc_item_durations')->where("cara_pakai <> ''", NULL, FALSE);
		if ($c['sumber'] === 'habis') $this->db->where('id', (int) strstr($c['kunci'], ':', TRUE));
		else $this->db->where('kode_barang IN (SELECT kode_barang FROM jubelio_order_items WHERE salesorder_id = '.(int) $c['asal'].')',
			NULL, FALSE);
		return $this->db->order_by('nama_barang')->get()->result_array();
	}

	/** Satu barang → cara pakainya; beberapa → "A: cara; B: cara"; tidak ada → '' ({cara_pakai} dibiarkan agar BA melihatnya) */
	public static function usage_text(array $rows)
	{
		if (count($rows) === 1) return $rows[0]['cara_pakai'];
		return implode('; ', array_map(function ($r) { return $r['nama_barang'].': '.$r['cara_pakai']; }, $rows));
	}

	/** ["A","B","C"] → "A, B dan C"; lebih dari 150 karakter → "A, B dan N produk lain"; kosong → "produk Primaderma" */
	public static function product_text(array $names)
	{
		for ($shown = count($names); $shown > 1; $shown--) {
			$text = self::_join(array_slice($names, 0, $shown), count($names) - $shown);
			if (mb_strlen($text) <= self::PRODUCT_MAX) return $text;
		}
		return $names ? mb_substr(self::_join(array_slice($names, 0, 1), count($names) - 1), 0, self::PRODUCT_MAX) : 'produk Primaderma';
	}

	/** ["A","B","C"] → "A, B dan C"; $rest > 0 → "A, B dan 3 produk lain" */
	protected static function _join(array $names, $rest)
	{
		if ($rest > 0) $names[] = $rest.' produk lain';
		$last = array_pop($names);
		return $names ? implode(', ', $names).' dan '.$last : $last;
	}
}
