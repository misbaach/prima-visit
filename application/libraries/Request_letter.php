<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Surat permohonan produk: HTML (halaman & PDF), PDF (dompdf), dan email ke distributor + Admin Wilayah.
 *
 * Email dikirim lewat SMTP bila SMTP_HOST diatur (config/email.php). Tanpa SMTP, email disimpan sebagai
 * file .eml di application/cache/outbox/ (status "Disimpan") agar alur tetap bisa dicoba & diperiksa.
 *
 * Data surat ($letter) = hasil Stock_request_model::find().
 */
class Request_letter {

	const OUTBOX_DIR = 'cache/outbox/';

	/** @var CI_Controller */
	protected $CI;

	public function __construct()
	{
		$this->CI =& get_instance();
		$this->CI->load->library('signature');
		$this->CI->load->model('request_approval_model');
	}

	/** Isi surat (dipakai halaman & PDF) */
	public function html(array $letter)
	{
		$data = array('r' => $letter, 'ttd' => $this->_signature_images($letter), 'step_labels' => Request_approval_model::STEP_LABELS);
		return $this->CI->load->view('permohonan/_surat', $data, TRUE);
	}

	/** Gambar tanda tangan per pihak: tahap yang menyetujui, toko, dan pemohon (BA) */
	protected function _signature_images(array $letter)
	{
		$signature = $this->CI->signature;
		$images    = array();
		foreach ($letter['approvals'] as $step => $approval)
		{
			$images[$step] = $approval['keputusan'] === 'Disetujui' ? $signature->data_uri($approval['ttd_file']) : NULL;
		}
		$images['TOKO'] = $signature->data_uri($letter['ttd_toko_file']);
		$images['BA']   = $signature->data_uri($letter['ttd_pemohon_file']);
		return $images;
	}

	/** File PDF (A4) */
	public function pdf(array $letter)
	{
		$html = $this->CI->load->view('permohonan/pdf', array('surat' => $this->html($letter), 'r' => $letter), TRUE);
		$pdf  = new \Dompdf\Dompdf(array('isRemoteEnabled' => FALSE, 'defaultFont' => 'DejaVu Sans'));
		$pdf->loadHtml($html, 'UTF-8');
		$pdf->setPaper('A4');
		$pdf->render();
		return $pdf->output();
	}

	public function file_name(array $letter)
	{
		return 'Surat-Permohonan-'.str_replace('/', '-', $letter['nomor']).'.pdf';
	}

	/** Penerima email: distributor kota toko + Admin Wilayah provinsi toko (unik, valid) */
	public function recipients(array $letter)
	{
		$emails = array_merge(preg_split('/[\s,;]+/', (string) $letter['email_distributor']), array_column($letter['penanggung']['AW'], 'email'));
		$valid  = array();
		foreach ($emails as $email)
		{
			if (filter_var($email, FILTER_VALIDATE_EMAIL)) $valid[strtolower($email)] = $email;
		}
		return array_values($valid);
	}

	/**
	 * Kirim surat (PDF terlampir) ke distributor & Admin Wilayah, lalu catat di email_log.
	 *
	 * @return array array(status => Terkirim|Disimpan|Gagal, pesan => string)
	 */
	public function send_email(array $letter, $user_id)
	{
		$to      = $this->recipients($letter);
		$subject = 'Surat Permohonan Produk '.$letter['nomor'].' — '.$letter['nama_toko'].', '.$letter['nama_kota'];
		$result  = $to ? $this->_deliver($letter, $to, $subject) : $this->_no_recipient($letter);
		$this->CI->load->model('stock_request_model');
		$this->CI->stock_request_model->log_email(array('request_id' => $letter['id'], 'penerima' => $to ? implode(', ', $to) : '-', 'subjek' => $subject,
			'status' => $result['status'], 'keterangan' => $result['log'], 'dikirim_oleh' => $user_id));
		return array('status' => $result['status'], 'pesan' => $result['pesan']);
	}

	/** @return array hasil kirim: status, log (disimpan di email_log), pesan (untuk pengguna) */
	protected function _no_recipient(array $letter)
	{
		$province = $letter['nama_provinsi'] ? 'provinsi '.$letter['nama_provinsi'] : '(provinsi kota belum diatur)';
		$message  = 'Tidak ada penerima: email distributor kota '.$letter['nama_kota'].' belum diatur dan belum ada Admin Wilayah '.$province.'.';
		return array('status' => 'Gagal', 'log' => $message, 'pesan' => $message);
	}

	protected function _deliver(array $letter, array $to, $subject)
	{
		$this->CI->config->load('email', TRUE);
		$config = $this->CI->config->item('email');
		$mail   = array(
			'to'       => $to,
			'subject'  => $subject,
			'body'     => $this->CI->load->view('permohonan/email', array('r' => $letter), TRUE),
			'pdf'      => $this->pdf($letter),
			'pdf_name' => $this->file_name($letter),
		);
		return $config['protocol'] === 'smtp' ? $this->_send_smtp($config, $mail) : $this->_save_outbox($config, $mail, $letter['nomor']);
	}

	protected function _send_smtp(array $config, array $mail)
	{
		$this->CI->load->library('email');
		$email = $this->CI->email;
		$email->initialize($config);
		$email->from($config['mail_from'], $config['mail_from_name']);
		$email->to($mail['to'])->subject($mail['subject'])->message($mail['body'])->attach($mail['pdf'], 'attachment', $mail['pdf_name'], 'application/pdf');
		$sent  = $email->send(FALSE);
		$error = $sent ? NULL : trim(strip_tags($email->print_debugger(array('headers'))));
		$email->clear(TRUE);
		return $this->_smtp_result($sent, $error, $mail['to']);
	}

	protected function _smtp_result($sent, $error, array $to)
	{
		return $sent
			? array('status' => 'Terkirim', 'log' => NULL, 'pesan' => 'Email terkirim ke '.implode(', ', $to).'.')
			: array('status' => 'Gagal', 'log' => $error, 'pesan' => 'Email gagal dikirim: '.mb_substr((string) $error, 0, 200));
	}

	/** Simpan email lengkap (MIME, PDF terlampir) sebagai .eml — bisa dibuka di aplikasi email */
	protected function _save_outbox(array $config, array $mail, $nomor)
	{
		$dir = PF_STORAGE_DIR.self::OUTBOX_DIR;
		if ( ! is_dir($dir)) mkdir($dir, 0775, TRUE);
		$file = date('Ymd-His').'_'.preg_replace('/[^A-Za-z0-9]+/', '-', $nomor).'.eml';
		file_put_contents($dir.$file, $this->_eml($config, $mail));
		$message = 'SMTP belum diatur — email disimpan di outbox (application/'.self::OUTBOX_DIR.$file.').';
		return array('status' => 'Disimpan', 'log' => $message, 'pesan' => $message);
	}

	protected function _eml(array $config, array $mail)
	{
		$boundary = 'b'.bin2hex(random_bytes(8));
		$pdf_type = 'Content-Type: application/pdf; name="'.$mail['pdf_name']."\"\r\nContent-Transfer-Encoding: base64\r\nContent-Disposition: attachment; filename=\"".$mail['pdf_name'].'"';
		return $this->_eml_headers($config, $mail, $boundary)
			.$this->_eml_part($boundary, "Content-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64", $mail['body'])
			.$this->_eml_part($boundary, $pdf_type, $mail['pdf'])
			.'--'.$boundary."--\r\n";
	}

	protected function _eml_headers(array $config, array $mail, $boundary)
	{
		return 'From: '.$this->_mime_word($config['mail_from_name']).' <'.$config['mail_from'].">\r\n"
			.'To: '.implode(', ', $mail['to'])."\r\n"
			.'Subject: '.$this->_mime_word($mail['subject'])."\r\n"
			.'Date: '.date(DATE_RFC2822)."\r\n"
			."MIME-Version: 1.0\r\n"
			.'Content-Type: multipart/mixed; boundary="'.$boundary."\"\r\n\r\n";
	}

	protected function _eml_part($boundary, $headers, $content)
	{
		return '--'.$boundary."\r\n".$headers."\r\n\r\n".chunk_split(base64_encode($content));
	}

	/** Header email non-ASCII (RFC 2047) */
	protected function _mime_word($text)
	{
		return '=?UTF-8?B?'.base64_encode($text).'?=';
	}
}
