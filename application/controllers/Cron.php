<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Tugas terjadwal (CLI saja): `php index.php cron harian`, dijalankan Cron cPanel / Task Scheduler laptop tiap hari
 * (docs/OPERASIONAL.md §5). Satu-satunya tempat kunjungan TL yang lupa check-out ditutup (keputusan D3 → opsi B, 24 Nov 2026).
 *
 * Menambah tugas (mis. sinkron absen & jadwal toko dari API — rencana): buat method publik di sini lalu daftarkan di TASKS.
 * Tiap tugas berjalan terpisah: bila satu gagal (mis. API tidak bisa dihubungi), tugas lain tetap jalan & kegagalan
 * tercatat di log. Waktu selesai dicatat (Setting_model::mark_daily_run) dan dipantau notifikasi Admin.
 *
 * @property Tl_visit_model $tl_visit_model
 * @property Stock_model    $stock_model
 * @property Setting_model  $setting_model
 * @property Ufi_sync_model $ufi_sync_model
 * @property Jubelio_sync_model  $jubelio_sync_model
 * @property Jubelio_online_sync_model $jubelio_online_sync_model
 * @property Jubelio_probe_model $jubelio_probe_model
 * @property Retail_followup_auto_model $retail_followup_auto_model
 * @property Markvu_probe $markvu_probe
 * @property Markvu_photo_model $markvu_photo_model
 * @property System_health_model $system_health_model
 */
class Cron extends CI_Controller {

	/** Urutan tugas harian; cek_kesehatan selalu terakhir, setelah waktu selesai dicatat */
	const TASKS = array('tutup_kunjungan', 'cek_stok', 'follow_up_retail', 'markvu_foto', 'rapikan_log');

	public function __construct()
	{
		parent::__construct();
		if ( ! is_cli()){
			show_404();
		}
		$this->load->model(array('tl_visit_model', 'stock_model', 'setting_model'));
	}

	public function harian()
	{
		$failed = array_filter(array_map(array($this, '_run'), self::TASKS));
		$this->setting_model->mark_daily_run();
		$failed = array_merge($failed, array_filter(array($this->_run('cek_kesehatan'))));
		$this->_out('Tugas harian selesai'.($failed ? ' — gagal: '.implode(', ', $failed) : '').'.');
	}

	/** Rotasi log (Log_cleaner, config/kesehatan.php): log aplikasi > 30 hari dihapus, keluaran cron > 1 MB dipangkas */
	public function rapikan_log()
	{
		$this->config->load('kesehatan', TRUE);
		$c = $this->config->item('kesehatan');
		$this->load->library('log_cleaner');
		$n = Log_cleaner::clean($c['log_dir'], time(), $c['log_simpan_hari'], $c['log_cron_maks'], $c['log_cron_sisa']);
		$this->_out('Log dirapikan: '.$n['dihapus'].' log lama dihapus, '.$n['dipangkas'].' log cron dipangkas.');
	}

	/** Kesehatan sistem (System_health_model): email ke Admin bila ada yang perlu dicek — `php index.php cron cek_kesehatan` */
	public function cek_kesehatan()
	{
		$this->load->model('system_health_model');
		$this->_out($this->system_health_model->alert());
	}

	/**
	 * Sinkron data pabrik (API United Farmatic) — Cron cPanel SETIAP JAM: `php index.php cron ufi`.
	 * Jenis yang aktif: Ufi_sync_model::active(); tiap jenis terpisah, kegagalan satu jenis tidak menghentikan yang lain.
	 */
	public function ufi()
	{
		$this->load->model('ufi_sync_model');
		foreach (Ufi_sync_model::active() as $jenis) $this->_run_ufi($jenis);
	}

	/**
	 * Sinkron penjualan POS Primaderma Center dari Jubelio (migrasi 069) — Cron cPanel SETIAP JAM: `php index.php cron jubelio`.
	 * Order 31 hari terakhir + satu potong riwayat lama per jalan (Jubelio_sync_model). Setelah POS berhasil: pesanan online
	 * Shopee & Tokopedia (migrasi 110, Jubelio_online_sync_model) — POS gagal (mis. salah perusahaan) = online tidak dijalankan.
	 */
	public function jubelio()
	{
		$this->load->model(array('jubelio_sync_model', 'jubelio_online_sync_model'));
		if ( ! $this->_jubelio('Sinkron Jubelio', $this->jubelio_sync_model)) return;
		$this->_jubelio('Sinkron online', $this->jubelio_online_sync_model);
	}

	/** @return bool sinkron berhasil (galat tercatat di log & dicetak) */
	protected function _jubelio($label, Jubelio_sync_model $model)
	{
		try{
			$this->_out($label.': '.$model->run());
			return TRUE;
		}
		catch (Throwable $e){
			log_message('error', '['.strtolower($label).'] '.$e->getMessage());
			$this->_out('GAGAL '.lcfirst($label).': '.$e->getMessage());
			return FALSE;
		}
	}

	/** Cek hanya-baca API Jubelio (login, filter tanggal, kolom) tanpa menyimpan & tanpa data pribadi: `php index.php cron jubelio_cek` */
	public function jubelio_cek()
	{
		$this->load->model('jubelio_probe_model');
		try{
			foreach ($this->jubelio_probe_model->run() as $line) $this->_out($line);
		}
		catch (Throwable $e){
			$this->_out('GAGAL cek Jubelio: '.$e->getMessage());
		}
	}

	/** Cek koneksi ke situs Mark-Vu tanpa membuka laporan customer (Analisis Kulit Retail Tahap 0): `php index.php cron markvu_cek` */
	public function markvu_cek()
	{
		$this->load->library('markvu_probe');
		foreach ($this->markvu_probe->run() as $line) $this->_out($line);
	}

	/** Foto Mark-Vu yang belum terunduh (Tahap 2A, migrasi 103): dicoba ulang tiap hari, paling banyak MAX_TRIES kali per foto */
	public function markvu_foto()
	{
		$this->load->model('markvu_photo_model');
		$n = $this->markvu_photo_model->download();
		$this->_out('Foto Mark-Vu: '.$n['ok'].' terunduh, '.$n['gagal'].' gagal.');
	}

	public function tutup_kunjungan()
	{
		$n = $this->tl_visit_model->auto_close_stale();
		$this->_out($n.' kunjungan Team Leader ditutup otomatis.');
	}

	/** Follow up WhatsApp Retail otomatis (migrasi 096): setelah sample / membeli, lama tidak datang, ulang tahun */
	public function follow_up_retail()
	{
		$this->load->model('retail_followup_auto_model');
		$this->_out($this->retail_followup_auto_model->generate().' follow up WhatsApp Retail otomatis dibuat.');
	}

	public function cek_stok()
	{
		$low = $this->stock_model->low_stock();
		if ( ! $low){
			return $this->_out('Stok produk jual & sample di semua toko aman.');
		}
		foreach ($low as $s){
			$msg = 'Stok menipis ('.($s['jenis'] === 'Sample' ? 'sample' : 'produk jual').'): '.$s['produk'].' di '.$s['toko'].' tersisa '.$s['stok'].' '.$s['satuan'].' (batas '.$s['min'].').';
			log_message('error', '[cek_stok] '.$msg);
			$this->_out($msg);
		}
	}

	/** @return string|NULL nama tugas bila gagal */
	protected function _run($task)
	{
		try{
			$this->$task();
			return NULL;
		}
		catch (Throwable $e){
			log_message('error', '[cron '.$task.'] '.$e->getMessage());
			$this->_out('GAGAL '.$task.': '.$e->getMessage());
			return $task;
		}
	}

	protected function _run_ufi($jenis)
	{
		try{
			$this->_out('Sinkron '.Ufi_sync_model::JENIS[$jenis].': '.$this->ufi_sync_model->run($jenis));
		}
		catch (Throwable $e){
			log_message('error', '[sinkron pabrik '.$jenis.'] '.$e->getMessage());
			$this->_out('GAGAL sinkron '.Ufi_sync_model::JENIS[$jenis].': '.$e->getMessage());
		}
	}

	protected function _out($msg)
	{
		echo '['.date('Y-m-d H:i:s').'] '.$msg.PHP_EOL;
	}
}
