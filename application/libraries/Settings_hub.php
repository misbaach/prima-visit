<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Kartu halaman Pengaturan (24 Des 2026, docs/keputusan/2026-12-24-sidebar.md): tiap kartu membuka satu halaman pengaturan dan
 * meringkas statusnya. Kartu = array(kunci, url, ikon, judul, teks, nada) — nada '' (keterangan), 'ok' (hijau) atau 'warn'
 * (lencana "Perlu dicek"); digambar views/pengaturan/_kartu.php.
 * - general(): bagian Umum, berlaku untuk semua unit (Admin, akses.users) — Email & SMTP, Sinkron data pabrik, Kode pabrik,
 *   Kesehatan sistem
 * - pdc():     bagian Primaderma Center (pdc.settings) — Produk, Sinkronisasi Jubelio, Toko & Tim
 */
class Settings_hub {

	/** @var CI_Controller */
	protected $CI;

	public function __construct()
	{
		$this->CI =& get_instance();
	}

	public function general()
	{
		$this->CI->load->model(array('setting_model', 'ufi_sync_model', 'ufi_kode_model'));
		return array($this->_email(), $this->_factory(), $this->_codes(), $this->_health());
	}

	public function pdc()
	{
		return array(
			self::_card(array('produk', 'pdc/pengaturan/produk', 'cube', 'Produk'), 'Produk yang dijual di Primaderma Center'),
			$this->_jubelio(),
			self::_card(array('toko', 'pdc/pengaturan/toko', 'store', 'Toko & Tim'), 'Toko dan tim Primaderma Center'),
		);
	}

	/** @param array $head [kunci, url, ikon, judul] */
	protected static function _card(array $head, $text, $tone = '')
	{
		return array_combine(array('kunci', 'url', 'ikon', 'judul'), $head) + array('teks' => $text, 'nada' => $tone);
	}

	/** SMTP aktif (config/email.local.php) dan kedua email tujuan surat terisi */
	protected function _email()
	{
		$this->CI->load->library('request_letter');
		$smtp  = $this->CI->request_letter->smtp_info()['aktif'];
		$empty = in_array('', $this->CI->setting_model->all(), TRUE);
		$text  = $empty ? 'Aktif · email tujuan surat belum diisi' : 'Aktif';
		if ( ! $smtp) $text = 'Belum diatur — email belum benar-benar terkirim';
		return self::_card(array('email', 'pengaturan/email', 'mail', 'Email & SMTP'), $text, $smtp && ! $empty ? 'ok' : 'warn');
	}

	/** Hasil terakhir semua jenis sinkron pabrik yang aktif: gagal salah satu = perlu dicek */
	protected function _factory()
	{
		$head = array('pabrik', 'pengaturan/pabrik', 'building', 'Sinkron data pabrik');
		$runs = array_intersect_key($this->CI->ufi_sync_model->last_runs(), array_flip(Ufi_sync_model::active()));
		if ( ! $runs) return self::_card($head, 'Belum pernah berjalan', 'warn');
		$failed = in_array('gagal', array_column($runs, 'status'), TRUE);
		$text   = ($failed ? 'Gagal' : 'Berhasil').' · '.self::_when(max(array_column($runs, 'selesai')));
		return self::_card($head, $text, $failed ? 'warn' : 'ok');
	}

	/** Kode karyawan & toko dari absensi/jadwal pabrik yang belum ditautkan (Ufi_kode_model, migrasi 123) */
	protected function _codes()
	{
		$open = $this->CI->ufi_kode_model->unlinked();
		$head = array('kode', 'pengaturan/kode', 'link', 'Kode pabrik');
		if ( ! array_sum($open)) return self::_card($head, 'Tidak ada kode yang menunggu ditautkan', 'ok');
		return self::_card($head, 'Belum ditautkan: '.$open['toko'].' kode toko, '.$open['karyawan'].' kode karyawan', 'warn');
	}

	/** Kesehatan sistem (System_health_model): tugas harian, sinkron, backup, salinan Drive & galat aplikasi */
	protected function _health()
	{
		$this->CI->load->model('system_health_model');
		$problems = System_health_model::problems($this->CI->system_health_model->checks());
		$head = array('kesehatan', 'pengaturan/kesehatan', 'shield', 'Kesehatan sistem');
		if ( ! $problems) return self::_card($head, 'Semua normal · dicek tiap malam', 'ok');
		return self::_card($head, count($problems).' perlu dicek: '.implode(', ', array_column($problems, 'judul')), 'warn');
	}

	/** Sinkron Jubelio sehat (Jubelio_sync_model::health) dan semua penjual Jubelio sudah ditautkan ke akun */
	protected function _jubelio()
	{
		$this->CI->load->model(array('jubelio_sync_model', 'pdc_salesman_model'));
		$health  = $this->CI->jubelio_sync_model->health();
		$sellers = $this->CI->pdc_salesman_model->salesmen();
		$loose   = count($sellers) - count(array_filter(array_column($sellers, 'user_id')));
		$parts   = array($health['sejak'] ? 'Berhasil '.waktu_lalu($health['sejak']) : 'Belum pernah berhasil');
		if ($health['gagal']) $parts[] = $health['gagal'].'× gagal berturut-turut';
		if ($loose) $parts[] = $loose.' penjual belum ditautkan';
		$head = array('sinkronisasi', 'pdc/pengaturan/sinkronisasi', 'refresh', 'Sinkronisasi Jubelio');
		return self::_card($head, implode(' · ', $parts), ! $health['ok'] || $loose ? 'warn' : '');
	}

	/** "16.15" untuk hari ini, "23 Des 16.15" untuk hari lain */
	protected static function _when($datetime)
	{
		$ts = strtotime($datetime);
		return (date('Y-m-d', $ts) === date('Y-m-d') ? '' : tanggal_indo(date('Y-m-d', $ts), 'short').' ').date('H.i', $ts);
	}
}
