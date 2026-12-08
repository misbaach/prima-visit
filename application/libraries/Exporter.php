<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Ekspor Excel (dipindah dari MY_Controller, REFACTOR_PLAN Langkah 5.1): satu file sekaligus (xlsx) atau bertahap (stream),
 * selalu dengan jejak ekspor (migrasi 044). Controller memakainya lewat MY_Controller::xlsx() / stream_xlsx().
 * Konteks permintaan diberikan saat dimuat: array('user_id' => …, 'jenis' => 'controller/method', 'filter' => isian GET).
 */
class Exporter {

	const CHUNK = 2000;     // baris per pengambilan data saat ekspor bertahap
	const MIME  = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

	/** @var CI_Controller */
	protected $CI;

	/** @var array user_id, jenis, filter */
	protected $context;

	public function __construct(array $context = array())
	{
		$this->CI      =& get_instance();
		$this->context = $context;
	}

	/**
	 * Satu file sekaligus lewat Output CI (data yang pasti kecil).
	 * @param array $x file (nama tanpa .xlsx), header, title
	 */
	public function xlsx(array $x, array $rows)
	{
		$this->CI->load->library('xlsx_stream');
		$this->_check_columns($x['header'], $rows);
		$this->_log($x['title'], count($rows));
		$this->CI->output->set_content_type(self::MIME)
			->set_header('Content-Disposition: attachment; filename="'.self::file_name($x['file']).'"')
			->set_header('Cache-Control: no-store')
			->set_output($this->CI->xlsx_stream->build($x['header'], $rows, $x['title']));
	}

	/**
	 * BERTAHAP untuk data yang bisa besar: memori tetap kecil (Xlsx_stream) dan data diambil per CHUNK lewat
	 * $fetch($limit, $offset) → baris yang sudah dipetakan. Lebih dari PF_EXPORT_MAX baris → kembali ke halaman asal dengan pesan.
	 * @param array $x file, header, title, total (jumlah baris/entri untuk dicek terhadap batas)
	 */
	public function stream(array $x, callable $fetch)
	{
		if ($x['total'] > PF_EXPORT_MAX) return $this->_too_big($x['title'], $x['total']);
		$this->_log($x['title'], $x['total']);
		$this->_start_download($x['file']);
		$this->CI->load->library('xlsx_stream');
		$this->CI->xlsx_stream->start($x['header'], $x['title'], function ($bytes) { echo $bytes; flush(); });
		$this->_stream_rows($x['header'], $fetch);
		$this->CI->xlsx_stream->finish();
		exit;   // file sudah terkirim utuh; jangan ada keluaran CodeIgniter sesudahnya
	}

	/** Nama file aman untuk header Content-Disposition */
	public static function file_name($name)
	{
		return preg_replace('/[^A-Za-z0-9._-]/', '_', $name).'.xlsx';
	}

	protected function _stream_rows(array $header, callable $fetch)
	{
		for ($offset = 0; ($rows = $fetch(self::CHUNK, $offset)); $offset += self::CHUNK){
			$this->_check_columns($header, $rows, $offset);
			foreach ($rows as $row) $this->CI->xlsx_stream->add($row);
			if (count($rows) < self::CHUNK) break;
		}
	}

	/**
	 * Jumlah kolom tiap baris harus sama dengan judulnya (F10: judul & isi ekspor ditulis sebagai dua array terpisah di controller).
	 * Saat uji (env PF_EXPORT_STRICT, dipasang tools/tests/run.sh) ekspor gagal; di produksi cukup dicatat ke log, file tetap dikirim.
	 */
	protected function _check_columns(array $header, array $rows, $offset = 0)
	{
		foreach (array_values($rows) as $i => $row){
			if (count($row) === count($header)) continue;
			$message = 'Ekspor '.$this->context['jenis'].': baris '.($offset + $i + 1)
				.' berisi '.count($row).' kolom, judulnya '.count($header).'.';
			if (getenv('PF_EXPORT_STRICT')) throw new RuntimeException($message);
			return log_message('error', $message);
		}
	}

	/** Header unduhan dikirim langsung (bukan lewat Output CI) karena isi file dialirkan; sesi dilepas agar halaman lain tidak menunggu */
	protected function _start_download($file)
	{
		session_write_close();
		@set_time_limit(300);
		while (ob_get_level() > 0) ob_end_clean();
		header('Content-Type: '.self::MIME);
		header('Content-Disposition: attachment; filename="'.self::file_name($file).'"');
		header('Cache-Control: no-store');
		header('X-Content-Type-Options: nosniff');
	}

	protected function _too_big($title, $total)
	{
		$this->_log($title, $total, TRUE);
		$fmt = function ($n) { return number_format($n, 0, ',', '.'); };
		$this->CI->session->set_flashdata('toast', 'Data terlalu banyak untuk satu file ('.$fmt($total).' baris, maks. '.$fmt(PF_EXPORT_MAX).'). Persempit filter, mis. rentang tanggal, lalu ekspor lagi.');
		redirect($this->_back_path());
	}

	/** Halaman asal (referrer dari host yang sama saja, mencegah open redirect) — selain itu Dashboard */
	protected function _back_path()
	{
		$ref = (string) $this->CI->input->server('HTTP_REFERER');
		$ok  = $ref !== '' && preg_match('#^https?://#i', $ref) && parse_url($ref, PHP_URL_HOST) === parse_url(site_url(''), PHP_URL_HOST);
		return $ok ? $ref : 'dashboard';
	}

	/** Jejak ekspor: siapa, data apa (controller/method + judul), filter GET, jumlah baris */
	protected function _log($title, $rows, $refused = FALSE)
	{
		$this->CI->load->model('export_log_model');
		$this->CI->export_log_model->record(array('user_id' => $this->context['user_id'], 'jenis' => $this->context['jenis'],
			'judul' => $title, 'filter' => $this->context['filter'], 'baris' => $rows, 'ditolak' => $refused,
			'ip' => $this->CI->input->ip_address()));
	}
}
