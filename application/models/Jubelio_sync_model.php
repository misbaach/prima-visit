<?php

defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH.'libraries/Jubelio_map.php';

/**
 * Sinkron penjualan POS Primaderma Center dari Jubelio (migrasi 069, docs/RANCANGAN-PDC.md §4) — Cron per jam
 * (`php index.php cron jubelio`) dan tombol "Sinkron Jubelio sekarang" (izin pdc.sync). Hanya-baca ke Jubelio.
 * Tiap sinkron: (1) order baru & yang berubah sejak sinkron sukses terakhir, paling sedikit 3 hari ke belakang — sinkron yang
 * lama terhenti (server mati, akun salah) disusul per 31 hari sehingga tidak ada order yang terlewat; (2) satu potong riwayat
 * lama (31 hari) mundur dari sinkron pertama sampai config jubelio.mulai — riwayat sejak awal memakai Jubelio tertarik
 * bertahap tanpa melewati batas waktu PHP hosting. Hanya order kanal config jubelio.kanal (JUBELIO-POS); marketplace tidak
 * ditarik (keputusan 11 Des 2026).
 * Kunci MySQL GET_LOCK mencegah dua sinkron berjalan bersamaan; setiap sinkron tercatat di jubelio_sync_runs.
 *
 * @property Jubelio_api         $jubelio_api
 * @property Jubelio_order_model $jubelio_order_model
 */
class Jubelio_sync_model extends MY_Model {

	const LIST_PATH     = 'sales/orders/completed/';
	const RECENT_DAYS   = 3;
	const BACKFILL_DAYS = 31;
	const CONTACT_RETRY_DAYS = 30;   // kontak tanpa nomor valid dibaca ulang setelah sekian hari
	const LOCK   = 'prima_field_jubelio';
	const CURSOR = 'riwayat_sampai';  // riwayat lama sudah ditarik sampai waktu ini (mundur)
	const LATEST = 'terbaru_sampai';  // order terbaru sudah ditarik sampai waktu ini (maju)

	/** @var array angka ringkasan sinkron yang sedang berjalan */
	protected $sum = array();
	/** @var array toko Primaderma Center (id, kota_id) */
	protected $store;

	/** @return string ringkasan untuk log Cron & pesan tombol; galat dilempar ulang setelah tercatat */
	public function run()
	{
		if ( ! $this->_lock()) return 'Sinkron Jubelio lain sedang berjalan — dilewati.';
		$mulai = date('Y-m-d H:i:s');
		try{
			$text = $this->_sync();
			$this->_record($mulai, 'berhasil', $text);
			return $text;
		}
		catch (Throwable $e){
			$this->_record($mulai, 'gagal', $e->getMessage());
			throw $e;
		}
		finally{
			$this->db->query('SELECT RELEASE_LOCK(?)', array(self::LOCK));
		}
	}

	/** @return array runs (5 terakhir), order, customer (bergabung lewat Jubelio), terakhir (tanggal order), riwayat, mulai, kanal, akun */
	public function status()
	{
		$cfg = $this->settings();
		return array(
			'runs'     => $this->db->order_by('id', 'DESC')->limit(5)->get('jubelio_sync_runs')->result_array(),
			'order'    => $this->db->count_all('jubelio_orders'),
			'customer' => $this->db->where('bergabung_via', 'Jubelio')->count_all_results('customers'),
			'terakhir' => $this->db->select_max('tanggal')->get('jubelio_orders')->row('tanggal'),
			'riwayat'  => $this->_cursor(),
			'mulai'    => $cfg['mulai'],
			'kanal'    => $cfg['kanal'],
			'akun'     => ($cfg['email'] !== '' && $cfg['password'] !== '') || strpos($cfg['base_url'], 'file://') === 0,
		);
	}

	/** @return array config/jubelio.php (base_url, email, password, mulai, kanal) */
	public function settings()
	{
		$this->config->load('jubelio', TRUE);
		return $this->config->item('jubelio', 'jubelio');
	}

	protected function _sync()
	{
		$this->load->model('jubelio_order_model');
		$this->store = $this->jubelio_order_model->pdc_store();
		if ( ! $this->store) throw new RuntimeException('Toko Primaderma Center belum dibuat (menu Primaderma Center).');
		$this->sum = array('baru' => 0, 'diubah' => 0, 'customer_baru' => 0, 'tanpa_customer' => 0, 'kontak_gagal' => 0);
		$behind = $this->_recent();
		$until  = $this->_backfill();
		$this->jubelio_order_model->link_products();
		return $this->_summary($until, $behind);
	}

	/** @return string|NULL batas order terbaru yang sudah disusul bila masih tertinggal (> 31 hari), NULL bila sudah sampai sekarang */
	protected function _recent()
	{
		$now  = date('Y-m-d H:i:s');
		$from = min(date('Y-m-d H:i:s', strtotime('-'.self::RECENT_DAYS.' days')), $this->_cursor(self::LATEST) ?: $now);
		$to   = min($now, date('Y-m-d H:i:s', strtotime($from.' +'.self::BACKFILL_DAYS.' days')));
		$this->_window($from, $to);
		$this->_save_cursor(self::LATEST, $to);
		return $to < $now ? $to : NULL;
	}

	/** @return string|NULL batas riwayat yang sudah ditarik, NULL bila riwayat sudah lengkap sejak tanggal mulai */
	protected function _backfill()
	{
		$start = $this->settings()['mulai'].' 00:00:00';
		$until = $this->_cursor() ?: date('Y-m-d H:i:s', strtotime('-'.self::RECENT_DAYS.' days'));
		if ($until <= $start) return NULL;
		$from = max($start, date('Y-m-d H:i:s', strtotime($until.' -'.self::BACKFILL_DAYS.' days')));
		$this->_window($from, $until);
		$this->_save_cursor(self::CURSOR, $from);
		return $from > $start ? $from : NULL;
	}

	/** Semua halaman order selesai pada rentang itu; baris di luar rentang diabaikan (bila filter tanggal API tidak dipakai) */
	protected function _window($from, $to)
	{
		$query = array('transactionDateFrom' => Jubelio_map::iso($from), 'transactionDateTo' => Jubelio_map::iso($to),
			'sortBy' => 'transaction_date', 'sortDirection' => 'ASC');
		$this->_api()->each_row(self::LIST_PATH, $query, function (array $row) use ($from, $to) {
			$tanggal = Jubelio_map::time(isset($row['transaction_date']) ? $row['transaction_date'] : NULL);
			if ($tanggal !== NULL && $tanggal >= $from && $tanggal <= $to) $this->_row($row);
		});
	}

	/** Satu baris daftar: hanya kanal POS; detail dibaca bila order baru atau berubah sejak sinkron lalu */
	protected function _row(array $row)
	{
		if (empty($row['salesorder_id']) || ! Jubelio_map::is_channel($row, $this->settings()['kanal'])) return;
		$modified = isset($row['last_modified']) ? $row['last_modified'] : NULL;
		if ($this->jubelio_order_model->unchanged($row['salesorder_id'], Jubelio_map::time($modified))) return;
		$found  = array_filter($this->_api()->get('sales/orders/'.(int) $row['salesorder_id']), function ($v) { return $v !== NULL; });
		$detail = $found + array('salesorder_id' => $row['salesorder_id'], 'transaction_date' => $row['transaction_date'],
			'last_modified' => $modified);
		$result = $this->jubelio_order_model->save($detail, $this->_buyer($detail), $this->store);
		$this->sum[$result['status']]++;
		if ($result['customer'] === 'baru') $this->sum['customer_baru']++;
		if ($result['customer'] === NULL) $this->sum['tanpa_customer']++;
	}

	/** Pembeli: nomor yang tertulis di order; bila tidak ada, dari kontak Jubelio (diambil sekali lalu disimpan) */
	protected function _buyer(array $detail)
	{
		$base = array_filter(array('nama_customer' => nama_besar(isset($detail['customer_name']) ? $detail['customer_name'] : ''),
			'contact_id' => empty($detail['contact_id']) ? NULL : (int) $detail['contact_id']));
		$hp = Jubelio_map::order_phone($detail);
		if ($hp || empty($base['contact_id'])) return array_filter(array('no_hp' => $hp)) + $base;
		return $this->_contact($base['contact_id']) + $base;
	}

	/** @return array data kontak (no_hp bila valid, nama_customer, gender, tanggal_lahir); kosong bila gagal dibaca */
	protected function _contact($contact_id)
	{
		$known = $this->jubelio_order_model->contact($contact_id);
		$retry = date('Y-m-d H:i:s', strtotime('-'.self::CONTACT_RETRY_DAYS.' days'));
		$fresh = $known && ($known['no_hp'] || $known['diambil_pada'] >= $retry);
		if ($fresh) return array_filter(array('no_hp' => $known['no_hp']));
		try{
			$c = Jubelio_map::contact($this->_api()->get('contacts/'.(int) $contact_id));
		}
		catch (RuntimeException $e){
			$this->sum['kontak_gagal']++;
			return array();
		}
		$this->jubelio_order_model->remember_contact($contact_id, $c);
		return $c;
	}

	protected function _summary($until, $behind)
	{
		$s    = $this->sum;
		$text = 'Order POS baru '.$s['baru'].', diperbarui '.$s['diubah'].', customer baru '.$s['customer_baru']
			.', tanpa nomor HP valid '.$s['tanpa_customer'].($s['kontak_gagal'] ? ', kontak gagal dibaca '.$s['kontak_gagal'] : '').'. ';
		if ($behind !== NULL) $text .= 'Sinkron sempat terhenti: order terbaru disusul sampai '.tanggal_indo(substr($behind, 0, 10))
			.', berlanjut di sinkron berikutnya. ';
		return $text.($until === NULL ? 'Riwayat lengkap sejak '.tanggal_indo($this->settings()['mulai'], 'short').'.'
			: 'Riwayat sudah ditarik sampai '.tanggal_indo(substr($until, 0, 10), 'short').', berlanjut di sinkron berikutnya.');
	}

	/** @return Jubelio_api */
	protected function _api()
	{
		if ( ! isset($this->jubelio_api)) $this->load->library('jubelio_api', $this->settings());
		return $this->jubelio_api;
	}

	protected function _lock()
	{
		return (int) $this->db->query('SELECT GET_LOCK(?, 0) AS ok', array(self::LOCK))->row('ok') === 1;
	}

	protected function _cursor($name = self::CURSOR)
	{
		return $this->db->select('nilai')->get_where('jubelio_cursors', array('nama' => $name))->row('nilai');
	}

	protected function _save_cursor($name, $value)
	{
		$this->db->replace('jubelio_cursors', array('nama' => $name, 'nilai' => $value, 'diperbarui_pada' => date('Y-m-d H:i:s')));
	}

	protected function _record($mulai, $status, $text)
	{
		$row = array('jenis' => 'penjualan', 'mulai' => $mulai, 'selesai' => date('Y-m-d H:i:s'), 'status' => $status);
		$this->db->insert('jubelio_sync_runs', $row + array('ringkasan' => mb_substr((string) $text, 0, 500)));
	}
}
