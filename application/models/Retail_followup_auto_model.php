<?php

defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH.'libraries/Wa_message.php';

/**
 * Follow up WhatsApp Retail otomatis (migrasi 096, keputusan 23 Des 2026 — docs/keputusan/2026-12-23-follow-up-retail-otomatis.md).
 * Pemicu langsung menjadi follow up "direncanakan" milik BA (bukan saran):
 * - sample: LogBook berisi sample tanpa pembelian — rencana = tanggal kunjungan + N hari (bawaan 3); pemilik = BA kunjungan
 * - pembelian: LogBook berisi pembelian — rencana = tanggal kunjungan + N hari (bawaan 14); pemilik = BA kunjungan
 * - lama: kunjungan LogBook terakhir customer N hari lalu (bawaan 60) — pemilik = BA LogBook terakhir
 * - ultah: hari ulang tahun customer (tanggal_lahir) — pemilik = BA LogBook terakhir
 * Hanya pemicu yang jatuh dalam WINDOW hari terakhir (data lama tidak dibuatkan sekaligus). BA pemilik nonaktif → BA
 * penggantinya di toko itu (Retail_followup_handover_model, migrasi 098). Tidak dibuat bila: tidak ada BA aktif (BA nonaktif yang
 * belum dipindahkan Admin), customer "jangan dihubungi", nomor bukan nomor WhatsApp, LogBook itu sudah punya follow up dari isian tanggal,
 * atau (selain ulang tahun) customer masih punya follow up direncanakan milik BA yang sama. Kunjungan baru membatalkan follow up
 * "lama" yang belum terkirim (Retail_followup_model::from_logbook). Dijalankan sekali sehari: Cron harian, atau halaman pertama
 * yang dibuka BA (lencana menu Follow up), dan setiap Admin menyimpan pengaturan; otomatis_kunci unik mencegah ganda.
 *
 * @property Retail_followup_model          $retail_followup_model
 * @property Retail_wa_template_model       $retail_wa_template_model
 * @property Retail_followup_handover_model $retail_followup_handover_model
 */
class Retail_followup_auto_model extends MY_Model {

	/** kode => [label, hari bawaan] (kode = sumber follow up = jenis template) */
	const RULES = array(
		'sample'    => array('Setelah sample', 3),
		'pembelian' => array('Setelah membeli', 14),
		'lama'      => array('Lama tidak datang', 60),
		'ultah'     => array('Ulang tahun', 0),
	);
	const KEY      = 'retail_fu_';
	const LAST_RUN = 'retail_fu_terakhir';
	const WINDOW   = 7;
	const MAX_DAYS = 365;
	/** LogBook terakhir customer (alias l = logbooks) */
	const LAST_SQL = '(SELECT l2.id FROM logbooks l2 JOIN visits v2 ON v2.id = l2.visit_id WHERE l2.customer_id = l.customer_id
		ORDER BY v2.tanggal DESC, l2.id DESC LIMIT 1)';

	/** @return array<string, int|NULL> kode => hari (NULL = nonaktif) */
	public function settings()
	{
		$rows = array_column($this->db->like('kunci', self::KEY, 'after')->get('app_settings')->result_array(), 'nilai', 'kunci');
		$out  = array();
		foreach (self::RULES as $code => $rule) {
			$value = isset($rows[self::KEY.$code]) ? $rows[self::KEY.$code] : (string) $rule[1];
			$out[$code] = $value === '' ? NULL : (int) $value;
		}
		return $out;
	}

	/** @param array<string, int|NULL> $days kode => hari (NULL = nonaktif); lalu langsung dijalankan ulang @return int dibuat */
	public function save_settings(array $days, $user_id)
	{
		foreach (array_keys(self::RULES) as $code) {
			$value = isset($days[$code]) ? (string) (int) $days[$code] : '';
			$this->db->replace('app_settings', array('kunci' => self::KEY.$code, 'nilai' => $value, 'diperbarui_oleh' => (int) $user_id,
				'diperbarui_pada' => date('Y-m-d H:i:s')));
		}
		return $this->generate();
	}

	/** Sekali sehari (dari halaman BA): jalankan bila hari ini belum @return int dibuat */
	public function daily()
	{
		$last = $this->db->select('nilai')->where('kunci', self::LAST_RUN)->get('app_settings')->row('nilai');
		return $last === date('Y-m-d') ? 0 : $this->generate();
	}

	/** @return int jumlah follow up otomatis yang baru dibuat */
	public function generate()
	{
		$this->db->replace('app_settings', array('kunci' => self::LAST_RUN, 'nilai' => date('Y-m-d'),
			'diperbarui_pada' => date('Y-m-d H:i:s')));
		$this->load->model(array('retail_followup_model', 'retail_wa_template_model', 'retail_followup_handover_model'));
		$made = 0;
		foreach ($this->settings() as $code => $days) {
			if ($days === NULL) continue;
			foreach ($this->_candidates($code, $days) as $c) $made += $this->_create($c);
		}
		return $made;
	}

	/**
	 * @return array[] customer_id, ba_id (BA kunjungan; pemilik akhirnya ditentukan _create), store_id, logbook_id, sumber,
	 * otomatis_kunci, rencana, no_hp — belum dibuat & boleh dihubungi
	 */
	protected function _candidates($code, $days)
	{
		$sql = 'SELECT a.*, c.no_hp FROM ('.$this->_source($code, (int) $days).') a JOIN customers c ON c.id = a.customer_id
			LEFT JOIN pdc_customer_contact k ON k.customer_id = a.customer_id
			LEFT JOIN retail_followups f ON f.otomatis_kunci = a.otomatis_kunci
			WHERE f.id IS NULL AND k.jangan_hubungi_pada IS NULL ORDER BY a.rencana, a.customer_id';
		return $this->db->query($sql)->result_array();
	}

	/** SELECT kandidat per pemicu; tanggal pemicu (rencana) dalam WINDOW hari terakhir */
	protected function _source($code, $days)
	{
		if ($code === 'ultah') return $this->_birthday_sql();
		$from  = 'CURDATE() - INTERVAL '.($days + self::WINDOW - 1).' DAY';
		$cols  = "l.customer_id, v.ba_id, v.store_id, l.id logbook_id, '$code' sumber, v.tanggal + INTERVAL $days DAY rencana";
		$where = "l.customer_id IS NOT NULL AND v.tanggal BETWEEN $from AND CURDATE() - INTERVAL $days DAY";
		if ($code === 'lama') return "SELECT $cols, CONCAT('lama:', l.customer_id, ':', v.tanggal) otomatis_kunci
			FROM logbooks l JOIN visits v ON v.id = l.visit_id WHERE $where AND l.id = ".self::LAST_SQL;
		$item = "EXISTS (SELECT 1 FROM logbook_items i WHERE i.logbook_id = l.id AND i.jenis_item = '%s')";
		$kind = $code === 'pembelian' ? sprintf($item, 'Purchase') : sprintf($item, 'Sample').' AND NOT '.sprintf($item, 'Purchase');
		return "SELECT $cols, CONCAT('$code:', l.id) otomatis_kunci FROM logbooks l JOIN visits v ON v.id = l.visit_id
			WHERE $where AND $kind AND NOT EXISTS (SELECT 1 FROM retail_followups x WHERE x.asal_logbook_id = l.id)";
	}

	/** Ulang tahun (hari H) dalam WINDOW hari terakhir; 29 Feb → 28 Feb di tahun biasa; pemilik = BA LogBook terakhir */
	protected function _birthday_sql()
	{
		$year = 'DATE_ADD(c.tanggal_lahir, INTERVAL YEAR(CURDATE()) - YEAR(c.tanggal_lahir) - %d YEAR)';
		$day  = 'IF('.sprintf($year, 0).' > CURDATE(), '.sprintf($year, 1).', '.sprintf($year, 0).')';
		return "SELECT l.customer_id, v.ba_id, v.store_id, l.id logbook_id, 'ultah' sumber, b.hari rencana,
			CONCAT('ultah:', l.customer_id, ':', YEAR(b.hari)) otomatis_kunci
			FROM (SELECT c.id, $day hari FROM customers c WHERE c.tanggal_lahir IS NOT NULL) b
			JOIN logbooks l ON l.customer_id = b.id AND l.id = ".self::LAST_SQL.' JOIN visits v ON v.id = l.visit_id
			WHERE b.hari >= CURDATE() - INTERVAL '.(self::WINDOW - 1).' DAY';
	}

	/** Pemilik = BA aktif (atau penggantinya); selain ulang tahun, tidak dibuat bila customer masih punya follow up direncanakan
	 * milik BA yang sama. @return int 1 bila follow up dibuat */
	protected function _create(array $c)
	{
		if ( ! Wa_message::number($c['no_hp'])) return 0;
		$c['ba_id'] = $this->retail_followup_handover_model->successor($c['ba_id'], $c['store_id']);
		$busy = $c['ba_id'] && $c['sumber'] !== 'ultah' && $this->retail_followup_model->has_planned($c['customer_id'], $c['ba_id']);
		if ( ! $c['ba_id'] || $busy) return 0;
		$t    = $this->retail_wa_template_model->pick($c['ba_id'], $c['sumber']);
		$item = in_array($c['sumber'], array('sample', 'pembelian'), TRUE) ? $this->retail_followup_model->logbook_items($c['logbook_id'])
			: array('produk' => NULL);
		return $this->retail_followup_model->create_auto(array('customer_id' => (int) $c['customer_id'], 'ba_id' => (int) $c['ba_id'],
			'sumber' => $c['sumber'], 'otomatis_kunci' => $c['otomatis_kunci'], 'store_id' => (int) $c['store_id'] ?: NULL,
			'logbook_id' => (int) $c['logbook_id'], 'template_id' => $t ? (int) $t['id'] : NULL, 'produk' => $item['produk'],
			'tanggal_rencana' => $c['rencana']));
	}
}
