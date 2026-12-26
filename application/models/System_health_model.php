<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Kesehatan sistem (26 Des 2026, docs/keputusan/2026-12-26-kesehatan-sistem.md): satu daftar cek untuk halaman
 * Pengaturan → Kesehatan sistem dan email peringatan harian ke Admin (Cron::cek_kesehatan).
 * Cek = array(kunci, judul, ikon, status 'ok' | 'warn' | 'off', teks). 'off' = tidak dipantau di mesin ini (mis. laptop tanpa
 * backup foto / rclone). Pemeriksaan berkas di Health_files; isi backup & pesan log tidak pernah dibaca ke luar.
 * @property Setting_model      $setting_model
 * @property Ufi_sync_model     $ufi_sync_model
 * @property Jubelio_sync_model $jubelio_sync_model
 * @property Request_letter     $request_letter
 */
class System_health_model extends MY_Model {

	/** Tanggal + sidik masalah email terakhir: masalah yang sama tidak dikirim dua kali sehari */
	const EMAIL_KEY = 'kesehatan_email_terakhir';
	/** Sinkron per jam dianggap terlambat setelah sekian jam (sama dengan Jubelio_sync_model::STALE_HOURS) */
	const HOURLY_LATE = 3;

	/** @var array config/kesehatan.php */
	protected $cfg;

	public function __construct()
	{
		parent::__construct();
		$this->config->load('kesehatan', TRUE);
		$this->cfg = $this->config->item('kesehatan');
		$this->load->library('health_files');
		$this->load->model(array('setting_model', 'ufi_sync_model', 'jubelio_sync_model'));
	}

	/** @return array daftar cek, urutan tampil */
	public function checks()
	{
		$dir = Health_files::dir($this->cfg['backup_dirs']);
		return array($this->_daily(), $this->_factory(), $this->_jubelio(),
			$this->_backup(array('backup_db', 'Backup database', 'database'), $dir, $this->cfg['backup_db'], TRUE),
			$this->_backup(array('backup_foto', 'Backup foto & tanda tangan', 'camera'), $dir, $this->cfg['backup_foto'], FALSE),
			$this->_rclone($dir), $this->_errors());
	}

	/** @return array cek yang perlu dicek (status warn) */
	public static function problems(array $checks)
	{
		return array_values(array_filter($checks, function ($c) { return $c['status'] === 'warn'; }));
	}

	/* ------------------------------------------------------------------ cek */

	protected static function _check(array $head, $status, $text)
	{
		return array_combine(array('kunci', 'judul', 'ikon'), $head) + array('status' => $status, 'teks' => $text);
	}

	protected function _daily()
	{
		$head = array('harian', 'Tugas harian (Cron)', 'clock');
		$last = $this->setting_model->last_daily_run();
		if ( ! $this->setting_model->daily_run_late()) return self::_check($head, 'ok', 'Berjalan · terakhir '.waktu_lalu($last));
		return self::_check($head, 'warn', $last ? 'Terlambat · terakhir '.waktu_lalu($last) : 'Belum pernah berjalan');
	}

	/** Sinkron data pabrik (per jam): jenis aktif yang gagal, atau tidak ada yang berjalan > HOURLY_LATE jam */
	protected function _factory()
	{
		$head = array('pabrik', 'Sinkron data pabrik', 'building');
		$runs = array_intersect_key($this->ufi_sync_model->last_runs(), array_flip(Ufi_sync_model::active()));
		if ( ! $runs) return self::_check($head, 'warn', 'Belum pernah berjalan');
		$failed = array_keys(array_filter($runs, function ($r) { return $r['status'] === 'gagal'; }));
		$last   = max(array_column($runs, 'selesai'));
		$labels = array_intersect_key(Ufi_sync_model::JENIS, array_flip($failed));
		if ($failed) return self::_check($head, 'warn', 'Gagal: '.implode(', ', $labels));
		$late = strtotime($last) < strtotime('-'.self::HOURLY_LATE.' hours');
		return self::_check($head, $late ? 'warn' : 'ok', ($late ? 'Terlambat · terakhir ' : 'Berhasil · terakhir ').waktu_lalu($last));
	}

	protected function _jubelio()
	{
		$head = array('jubelio', 'Sinkron Jubelio (Primaderma Center)', 'refresh');
		$h    = $this->jubelio_sync_model->health();
		if ( ! $h['pantau']) return self::_check($head, 'off', 'Belum pernah dijalankan di sini');
		if ($h['ok']) return self::_check($head, 'ok', 'Berhasil · terakhir '.waktu_lalu($h['sejak']));
		$why = $h['gagal'] >= Jubelio_sync_model::FAIL_STREAK ? 'Gagal '.$h['gagal'].' kali berturut-turut'
			: ($h['sejak'] ? 'Terlambat · terakhir berhasil '.waktu_lalu($h['sejak']) : 'Belum pernah berhasil');
		return self::_check($head, 'warn', $why);
	}

	protected function _backup(array $head, $dir, array $patterns, $required)
	{
		$r = Health_files::backup($dir, $patterns, time(), $this->cfg, $required);
		$text = array('tanpa_folder' => 'Folder backup tidak ada di mesin ini',
			'belum_ada' => $required ? 'Belum ada backup' : 'Tidak dipakai di mesin ini',
			'kosong' => 'Backup terakhir gagal (berkas kosong)', 'telat' => 'Terlambat', 'ok' => 'Berhasil')[$r['sebab']];
		if ($r['waktu']) $text .= ' · terakhir '.waktu_lalu($r['waktu']).($r['sebab'] === 'ok' ? ' · '.self::_size($r['ukuran']) : '');
		return self::_check($head, $r['status'], $text);
	}

	protected function _rclone($dir)
	{
		$head = array('salinan', 'Salinan backup ke Google Drive', 'upload');
		$r    = Health_files::rclone($dir, $this->cfg['rclone_log'], time(), $this->cfg['telat_jam']);
		$text = array('tanpa_log' => 'Tidak dipakai di mesin ini', 'telat' => 'Terlambat', 'ok' => 'Berhasil',
			'galat' => 'Ada galat pada salinan terakhir — buka backups/'.$this->cfg['rclone_log'])[$r['sebab']];
		return self::_check($head, $r['status'], $text.($r['waktu'] ? ' · terakhir '.waktu_lalu($r['waktu']) : ''));
	}

	/** Galat aplikasi (PHP & database) kemarin + hari ini; hanya jumlah, pesan tetap di log */
	protected function _errors()
	{
		$head = array('galat', 'Galat aplikasi (kemarin & hari ini)', 'warning');
		$dir  = $this->cfg['log_dir'];
		$n    = Health_files::app_errors($dir, date('Y-m-d', strtotime('-1 day'))) + Health_files::app_errors($dir, date('Y-m-d'));
		$text = $n.' galat tercatat — buka application/logs/log-'.date('Y-m-d').'.php (dan kemarin)';
		return self::_check($head, $n ? 'warn' : 'ok', $n ? $text : 'Tidak ada');
	}

	protected static function _size($bytes)
	{
		return $bytes >= 1048576 ? number_format($bytes / 1048576, 1, ',', '.').' MB' : max(1, round($bytes / 1024)).' KB';
	}

	/* ------------------------------------------------------------------ email peringatan */

	/** Email ke Admin aktif bila ada masalah yang belum dilaporkan hari ini; @return string ringkasan untuk keluaran Cron */
	public function alert()
	{
		$problems = self::problems($this->checks());
		if ( ! $problems) return 'Kesehatan sistem: semua normal.';
		$head = 'Kesehatan sistem: '.count($problems).' perlu dicek ('.implode(', ', array_column($problems, 'judul')).')';
		if ( ! $this->cfg['email_peringatan']) return $head.' — email peringatan tidak dikirim dari mesin ini.';
		$stamp = date('Y-m-d').'|'.md5(implode(',', array_column($problems, 'kunci')));
		if ($this->setting_model->system(self::EMAIL_KEY) === $stamp) return $head.' — sudah dilaporkan hari ini.';
		return $head.' — '.$this->_send($problems, $stamp);
	}

	protected function _send(array $problems, $stamp)
	{
		$to = $this->_admin_emails();
		if ( ! $to) return 'tidak ada Admin aktif ber-email.';
		$this->load->library('request_letter');
		$body   = $this->load->view('pengaturan/email_kesehatan', array('masalah' => $problems), TRUE);
		$result = $this->request_letter->send_notice($to, 'Prima Field: '.count($problems).' hal perlu dicek', $body, 'kesehatan');
		if ($result['status'] !== 'Gagal') $this->setting_model->set_system(self::EMAIL_KEY, $stamp);
		return $result['pesan'];
	}

	/** @return string[] email Admin (Retail) yang aktif */
	protected function _admin_emails()
	{
		$rows = $this->db->select('u.email')->from('users u')->join('roles r', 'r.id = u.role_id')
			->where(array('r.kode' => 'admin', 'u.status_aktif' => 1))->where("u.email <> ''")->order_by('u.id')->get()->result_array();
		return array_values(array_unique(array_map('strtolower', array_column($rows, 'email'))));
	}
}
