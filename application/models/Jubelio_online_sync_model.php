<?php

defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH.'models/Jubelio_sync_model.php';

/**
 * Sinkron pesanan online Shopee & Tokopedia dari Jubelio (migrasi 110, docs/keputusan/2026-12-25-pembeli-online-pdc.md §5) —
 * ikut Cron jubelio per jam SETELAH sinkron POS berhasil (cek perusahaan Jubelio sudah dilakukan sinkron POS). Hanya-baca ke Jubelio.
 * Alur sama dengan POS (Jubelio_sync_model): pesanan 31 hari terakhir dulu, lalu riwayat mundur per 31 hari sampai
 * config jubelio.mulai_online. Hanya toko config jubelio.kanal_online; daftar pesanan tidak memuat pembeli & wilayah, jadi detail
 * tiap pesanan baru/berubah dibaca satu per satu — paling banyak config online_batas (bawaan MAX_DETAILS) detail atau TIME_BUDGET
 * detik per jalan agar tidak melewati batas waktu hosting. Bila batas tercapai di tengah rentang, posisi (cursor) tidak maju dan
 * rentang yang sama diulang di jalan berikutnya — pesanan yang sudah tersimpan & tidak berubah dilewati tanpa membaca detail.
 * Tercatat di jubelio_sync_runs jenis 'online' dengan kesehatan sendiri (kartu di Pengaturan → Sinkronisasi). Setelah pesanan
 * terbaru: pesanan yang masih berjalan (migrasi 116, Online_running_model) dari daftar `sales/orders/` untuk grafik penanda Laporan.
 *
 * @property Online_order_model   $online_order_model
 * @property Online_running_model $online_running_model
 * @property Jubelio_order_model $jubelio_order_model   (cek perusahaan pada run_now)
 */
class Jubelio_online_sync_model extends Jubelio_sync_model {

	const JENIS  = 'online';
	const LOCK   = 'prima_field_jubelio_online';
	const CURSOR = 'online_riwayat_sampai';
	const LATEST = 'online_terbaru_sampai';
	const MAX_DETAILS = 300;   // ±2–3 menit per jalan; riwayat ±20 ribu pesanan lengkap dalam ±3 hari
	const TIME_BUDGET = 240;   // detik
	const NOW_DETAILS = 100;   // tombol Sinkron sekarang: ±1 menit agar permintaan dari peramban tidak terputus
	const NOW_BUDGET  = 60;    // detik
	const RUNNING_PATH = 'sales/orders/';   // pesanan belum Selesai (diproses, belum dibayar, batal) — migrasi 116

	/** @var bool dijalankan dari tombol (run_now) — bukan Cron setelah sinkron POS */
	protected $manual = FALSE;

	/** @var int detail pesanan yang masih boleh dibaca pada jalan ini */
	protected $budget = 0;
	/** @var int batas waktu jalan ini (timestamp) */
	protected $deadline = 0;
	/** @var bool batas tercapai — rentang yang sedang dibaca belum habis */
	protected $stopped = FALSE;

	/** @return array sehat, runs (5 terakhir), order, pembeli, per_platform, terakhir, riwayat, mulai, toko */
	public function status()
	{
		$this->load->model('online_order_model');
		$cfg = $this->settings();
		return array('sehat' => $this->health(), 'runs' => $this->_runs(5), 'riwayat' => $this->_cursor(),
			'mulai' => $cfg['mulai_online'], 'toko' => array_keys($cfg['kanal_online'])) + $this->online_order_model->counts();
	}

	/**
	 * Tombol "Sinkron sekarang" (Pembeli Online & Pengaturan → Sinkronisasi; 26 Des 2026). Cron mengandalkan cek perusahaan Jubelio
	 * dari sinkron POS, jadi di sini dicek sendiri dulu; batas detail & waktu lebih kecil (NOW_*) — sisanya berlanjut di Cron.
	 */
	public function run_now()
	{
		$this->manual = TRUE;
		try{
			return $this->run();
		}
		finally{
			$this->manual = FALSE;
		}
	}

	protected function _sync()
	{
		$this->load->model('online_order_model');
		$this->_limits();
		if ($this->manual){
			$this->load->model('jubelio_order_model');
			$this->_check_company();
		}
		$this->sum = array('baru' => 0, 'diubah' => 0, 'hilang' => 0);
		$behind = $this->_recent();
		$this->_running();
		$until  = $this->_backfill();
		$this->sum['wilayah'] = $this->online_order_model->rematch();
		return $this->_summary($until, $behind).$this->_running_text();
	}

	/** Batas detail pesanan & waktu untuk jalan ini (config online_batas berlaku juga untuk tombol, paling banyak NOW_DETAILS) */
	protected function _limits()
	{
		$cfg   = $this->settings();
		$limit = isset($cfg['online_batas']) ? (int) $cfg['online_batas'] : self::MAX_DETAILS;
		$this->budget   = $this->manual ? min($limit, self::NOW_DETAILS) : $limit;
		$this->deadline = time() + ($this->manual ? self::NOW_BUDGET : self::TIME_BUDGET);
		$this->stopped  = FALSE;
	}

	protected function _start()
	{
		return $this->settings()['mulai_online'];
	}

	protected function _done()
	{
		return ! $this->stopped;
	}

	/** Satu baris daftar: hanya toko online; detail dibaca bila pesanan baru atau berubah; FALSE = batas jalan ini tercapai */
	protected function _row(array $row)
	{
		$platform = Jubelio_map::online_platform($row, $this->settings()['kanal_online']);
		if (empty($row['salesorder_id']) || $platform === NULL) return NULL;
		$modified = isset($row['last_modified']) ? $row['last_modified'] : NULL;
		if ($this->online_order_model->unchanged($row['salesorder_id'], Jubelio_map::time($modified))) return NULL;
		if ( ! $this->_has_budget()) return FALSE;
		$this->budget--;
		$found = $this->_detail($row['salesorder_id']);
		if ($found === NULL) return NULL;
		$detail = $found + array('salesorder_id' => $row['salesorder_id'], 'transaction_date' => $row['transaction_date'],
			'last_modified' => $modified);
		$this->sum[$this->online_order_model->save($detail, $platform, trim((string) $row['store_name']))]++;
		return NULL;
	}

	/**
	 * Pesanan berjalan Online_running_model::DAYS hari terakhir (daftar terbaru dulu) untuk grafik penanda Laporan. Galat hanya
	 * dicatat di ringkasan: data pelengkap, pesanan Selesai tetap tersimpan.
	 */
	protected function _running()
	{
		$this->load->model('online_running_model');
		$from  = date('Y-m-d H:i:s', strtotime('-'.Online_running_model::DAYS.' days'));
		$query = array('transactionDateFrom' => Jubelio_map::iso($from), 'transactionDateTo' => Jubelio_map::iso(date('Y-m-d H:i:s')),
			'sortBy' => 'transaction_date', 'sortDirection' => 'DESC');
		$seen  = array();
		try{
			$this->_api()->each_row(self::RUNNING_PATH, $query, function (array $row) use ($from, &$seen) {
				return $this->_running_row($row, $from, $seen);
			});
			$this->sum['berjalan'] = $this->online_running_model->prune($seen, $from, ! $this->stopped);
		}
		catch (RuntimeException $e){
			$this->sum['berjalan'] = $e->getMessage();
		}
	}

	/** Satu baris daftar berjalan; FALSE = berhenti (sudah lewat $from — daftar terbaru dulu — atau batas jalan ini tercapai) */
	protected function _running_row(array $row, $from, array &$seen)
	{
		$tanggal = Jubelio_map::time(isset($row['transaction_date']) ? $row['transaction_date'] : NULL);
		if ($tanggal !== NULL && $tanggal < $from) return FALSE;
		$platform = Jubelio_map::online_platform($row, $this->settings()['kanal_online']);
		if (empty($row['salesorder_id']) || $platform === NULL || $tanggal === NULL || ! Online_running_model::running($row)) return NULL;
		$seen[] = (int) $row['salesorder_id'];
		$status = isset($row['channel_status']) ? (string) $row['channel_status'] : '';
		if ($this->online_running_model->known($row['salesorder_id'], $status)) return NULL;
		if ( ! $this->_has_budget()) return FALSE;
		$this->budget--;
		$found = $this->_detail($row['salesorder_id']);
		if ($found !== NULL) $this->online_running_model->save($found + array('salesorder_id' => $row['salesorder_id'],
			'transaction_date' => $row['transaction_date']), $platform, $status);
		return NULL;
	}

	/** @return array|NULL detail pesanan (kolom kosong dibuang); NULL bila sudah tidak ada di Jubelio (HTTP 404 → dilewati) */
	protected function _detail($salesorder_id)
	{
		try{
			$found = $this->_api()->get('sales/orders/'.(int) $salesorder_id);
		}
		catch (RuntimeException $e){
			if (strpos($e->getMessage(), 'HTTP 404') === FALSE) throw $e;
			$this->sum['hilang']++;
			return NULL;
		}
		return array_filter($found, function ($v) { return $v !== NULL; });
	}

	/** @return string " Pesanan masih berjalan N.", catatan galat daftar pesanan berjalan, atau '' */
	protected function _running_text()
	{
		$n = isset($this->sum['berjalan']) ? $this->sum['berjalan'] : 0;
		if (is_int($n)) return $n ? ' Pesanan masih berjalan '.$n.'.' : '';
		return ' Pesanan berjalan belum terbaca ('.rtrim($n, '.').').';
	}

	protected function _has_budget()
	{
		$this->stopped = $this->budget <= 0 || time() >= $this->deadline;
		return ! $this->stopped;
	}

	protected function _summary($until, $behind)
	{
		$s    = $this->sum;
		$text = 'Pesanan online baru '.$s['baru'].', diperbarui '.$s['diubah'].($s['hilang'] ? ', tidak ditemukan '.$s['hilang'] : '')
			.($s['wilayah'] ? ', wilayah '.$s['wilayah'].' pembeli kini dikenali' : '').'. ';
		$next = ' Berlanjut di sinkron berikutnya.';
		if ($behind !== NULL) return $text.'Pesanan 31 hari terakhir belum lengkap.'.$next;
		$day   = function ($d) { return tanggal_indo($d, 'short').' '.substr($d, 0, 4); };
		$text .= $until === NULL ? 'Riwayat lengkap sejak '.$day($this->_start()).'.'
			: 'Riwayat sudah ditarik sampai '.$day(substr($until, 0, 10)).'.';
		return $text.($this->stopped ? ' Batas pesanan per sinkron tercapai.'.$next : ($until === NULL ? '' : $next));
	}
}
