<?php

defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH.'libraries/Jubelio_map.php';

/**
 * Cek hanya-baca API Jubelio sebelum sinkron dipakai (`php index.php cron jubelio_cek`, migrasi 069): login, filter tanggal,
 * urutan, nama kanal POS, dan kolom yang dibaca Jubelio_map pada order & kontak. Keluaran hanya nama kolom, jumlah, nama kanal,
 * dan jenis nomor (valid / tersamar / kosong) — tidak pernah nama atau nomor pelanggan. Tidak menyimpan apa pun.
 *
 * @property Jubelio_api        $jubelio_api
 * @property Jubelio_sync_model $jubelio_sync_model
 */
class Jubelio_probe_model extends MY_Model {

	const DAYS = 14;
	const MAX_PAGES = 20;   // halaman rentang 14 hari yang dibaca untuk menghitung kanal & mencari order POS

	/** @var array config/jubelio.php */
	protected $cfg;

	/** @return string[] baris laporan */
	public function run()
	{
		$this->load->model('jubelio_sync_model');
		$this->cfg = $this->jubelio_sync_model->settings();
		$this->load->library('jubelio_api', $this->cfg);
		$all  = $this->jubelio_api->get(Jubelio_sync_model::LIST_PATH, array('page' => 1, 'pageSize' => 10));
		$out  = array('Login berhasil. Order selesai di Jubelio (tanpa filter): '.$this->_total($all).'.',
			'Kolom daftar order: '.$this->_keys($this->_rows($all)));
		$rows = $this->_window_rows($out);
		return array_merge($out, $this->_pos_detail($rows));
	}

	/** Filter tanggal & urutan (halaman 1): berapa baris di luar rentang, sudah urut naik atau belum; kanal dari semua halaman */
	protected function _window_rows(array &$out)
	{
		$from  = date('Y-m-d H:i:s', strtotime('-'.self::DAYS.' days'));
		$to    = date('Y-m-d H:i:s');
		$query = array('transactionDateFrom' => Jubelio_map::iso($from), 'transactionDateTo' => Jubelio_map::iso($to),
			'sortBy' => 'transaction_date', 'sortDirection' => 'ASC');
		$res   = $this->jubelio_api->get(Jubelio_sync_model::LIST_PATH, array('page' => 1, 'pageSize' => Jubelio_api::PAGE_SIZE) + $query);
		$out[] = $this->_filter_line($res, $from, $to);
		$all   = array();
		$this->jubelio_api->each_row(Jubelio_sync_model::LIST_PATH, $query, function ($r) use (&$all) { $all[] = $r; }, self::MAX_PAGES);
		$out[] = 'Kanal '.self::DAYS.' hari terakhir ('.count($all).' order): '.$this->_channels($all).'. Kanal yang disinkronkan: '
			.$this->cfg['kanal'].'.';
		return $all;
	}

	protected function _filter_line(array $res, $from, $to)
	{
		$rows  = $this->_rows($res);
		$dates = array_map(function ($r) { return Jubelio_map::time(isset($r['transaction_date']) ? $r['transaction_date'] : ''); }, $rows);
		$outside = count(array_filter($dates, function ($d) use ($from, $to) { return $d === NULL || $d < $from || $d > $to; }));
		$sorted  = $dates;
		sort($sorted);
		return 'Filter '.self::DAYS.' hari terakhir: total '.$this->_total($res).', halaman 1 berisi '.count($rows).' baris, di luar '
			.'rentang '.$outside.' (0 = filter tanggal dipakai API), urut tanggal naik: '.($sorted === $dates ? 'ya' : 'tidak').'.';
	}

	/** Detail satu order POS + kontaknya: nama kolom & jenis nomor saja */
	protected function _pos_detail(array $rows)
	{
		$pos = current(array_filter($rows, function ($r) { return Jubelio_map::is_channel($r, $this->cfg['kanal']); }));
		if ( ! $pos) return array('Tidak ada order '.$this->cfg['kanal'].' dalam '.self::DAYS.' hari terakhir — detail order tidak dicek.');
		$d     = $this->jubelio_api->get('sales/orders/'.(int) $pos['salesorder_id']);
		$items = isset($d['items']) && is_array($d['items']) ? $d['items'] : array();
		$out   = array('Kolom detail order POS: '.$this->_keys(array($d)),
			'Nomor di order: customer_phone '.$this->_kind($d, 'customer_phone').', shipping_phone '.$this->_kind($d, 'shipping_phone')
				.'; contact_id '.(empty($d['contact_id']) ? 'kosong' : 'ada').'.',
			'Barang: '.count($items).' baris; kolom: '.$this->_keys($items).'.');
		return empty($d['contact_id']) ? $out : array_merge($out, $this->_contact((int) $d['contact_id']));
	}

	protected function _contact($contact_id)
	{
		try{
			$c = $this->jubelio_api->get('contacts/'.$contact_id);
		}
		catch (RuntimeException $e){
			return array('Kontak contacts/{id} gagal dibaca: '.$e->getMessage());
		}
		return array('Kolom kontak: '.$this->_keys(array($c)),
			'Nomor kontak: mobile '.$this->_kind($c, 'mobile').', phone '.$this->_kind($c, 'phone').'.');
	}

	/** Jenis nomor tanpa menampilkan nomornya */
	protected function _kind(array $a, $key)
	{
		$raw = isset($a[$key]) ? trim((string) $a[$key]) : '';
		if ($raw === '' || $raw === '-1') return 'kosong';
		if (strpos($raw, '*') !== FALSE) return 'tersamar';
		return Jubelio_map::phone($raw) ? 'valid' : 'tidak valid';
	}

	protected function _channels(array $rows)
	{
		$names = array_map(function ($r) {
			return isset($r['channel_name']) ? (string) $r['channel_name'] : '(tanpa channel_name)';
		}, $rows);
		$count = array_count_values($names);
		arsort($count);
		return $count ? implode(', ', array_map(function ($n, $k) { return $k.' '.$n; }, $count, array_keys($count))) : '-';
	}

	protected function _keys(array $rows)
	{
		$keys = array();
		foreach ($rows as $r) $keys += array_flip(array_keys((array) $r));
		return $keys ? implode(', ', array_keys($keys)) : '-';
	}

	protected function _rows(array $res)
	{
		return isset($res['data']) && is_array($res['data']) ? $res['data'] : array();
	}

	protected function _total(array $res)
	{
		return isset($res['totalCount']) ? (int) $res['totalCount'] : 0;
	}
}
