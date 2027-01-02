<?php

defined('BASEPATH') OR exit('No direct script access allowed');

class Request_letter {

	const OUTBOX_DIR = 'cache/outbox/';

	/** @var CI_Controller */
	protected $CI;

	public function __construct()
	{
		$this->CI =& get_instance();
		$this->CI->load->library('signature');
		$this->CI->load->model(array('request_approval_model', 'request_shipping_model'));
	}

	/**
	 * @param bool      $embed  TRUE = gambar ditanam (PDF/email, link TTD); FALSE = URL tanda tangan ber-login (halaman web)
	 * @param bool|NULL $screen ditampilkan di layar (bawaan: bila tidak ditanam) → teks 9–11 px dinaikkan ke 12 px agar terbaca;
	 *                          PDF & email tetap ukuran cetak
	 */
	public function html(array $letter, $embed = TRUE, $screen = NULL)
	{
		$data = array('r' => $letter, 'ttd' => $this->_signature_images($letter, $embed), 'step_labels' => Request_approval_model::STEP_LABELS);
		$html = $this->CI->load->view('permohonan/_surat', $data, TRUE);
		return ($screen === NULL ? ! $embed : $screen) ? preg_replace('/font-size:\s*(9|10|11)px/', 'font-size:12px', $html) : $html;
	}

	protected function _signature_images(array $letter, $embed)
	{
		$source = array($this->CI->signature, $embed ? 'data_uri' : 'url');
		$images = array();
		foreach ($letter['approvals'] as $step => $approval){
			$images[$step] = $approval['keputusan'] === Stock_request_model::APPROVED ? call_user_func($source, $approval['ttd_file']) : NULL;
		}
		$images['BA']   = call_user_func($source, $letter['ttd_pemohon_file']);
		return $images;
	}

	public function pdf(array $letter)
	{
		$html = $this->CI->load->view('permohonan/pdf', array('surat' => $this->html($letter), 'r' => $letter), TRUE);
		// Dikunci eksplisit (bukan bergantung nilai bawaan): tanpa unduhan remote, tanpa PHP/JS tertanam — celah RCE Dompdf lama
		$pdf  = new \Dompdf\Dompdf(array('isRemoteEnabled' => FALSE, 'isPhpEnabled' => FALSE, 'isJavascriptEnabled' => FALSE, 'defaultFont' => 'DejaVu Sans'));
		$pdf->loadHtml($html, 'UTF-8');
		$pdf->setPaper('A4');
		$pdf->render();
		return $pdf->output();
	}

	public function file_name(array $letter)
	{
		return 'Surat-Permohonan-'.str_replace('/', '-', $letter['nomor']).'.pdf';
	}

	/**
	 * Produk Jual: email distributor kota bila diisi, selain itu email distributor bawaan di Pengaturan (mis. Saka Jaya untuk semua kota).
	 * Tester & Sample: email pabrik / gudang di Pengaturan (migrasi 047).
	 */
	public function recipients(array $letter)
	{
		$this->CI->load->model('setting_model');
		$raw = $letter['jalur'] === 'jual' ? (trim((string) $letter['email_distributor']) ?: $this->CI->setting_model->get(Setting_model::DISTRIBUTOR_EMAIL)) : $this->CI->setting_model->get(Setting_model::WAREHOUSE_EMAIL);
		$emails = preg_split('/[\s,;]+/', (string) $raw);
		$valid  = array();
		foreach ($emails as $email){
			if (filter_var($email, FILTER_VALIDATE_EMAIL)) $valid[strtolower($email)] = $email;
		}
		return array_values($valid);
	}

	/**
	 * @return array array(status => Terkirim|Disimpan|Gagal, pesan => string)
	 */
	public function send_email(array $letter, $user_id)
	{
		$to      = $this->recipients($letter);
		$subject = 'Surat Permohonan '.($letter['jalur'] === 'jual' ? 'Produk' : 'Tester & Sample').' '.$letter['nomor'].' — '.$letter['nama_toko'].', '.$letter['nama_kota'];
		$result  = $to ? $this->_deliver($letter, $to, $subject) : $this->_no_recipient($letter);
		$this->CI->load->model('stock_request_model');
		$this->CI->stock_request_model->log_email(array('request_id' => $letter['id'], 'penerima' => $to ? implode(', ', $to) : '-', 'subjek' => $subject,
			'status' => $result['status'], 'keterangan' => $result['log'], 'dikirim_oleh' => $user_id));
		return array('status' => $result['status'], 'pesan' => $result['pesan']);
	}

	/** Surat yang baru selesai disetujui → email ke distributor (Produk Jual) / pabrik-gudang (Tester & Sample); selain itu NULL */
	public function send_if_done(array $letter, $user_id)
	{
		$email = $letter['status'] === Stock_request_model::APPROVED && $letter['jalur'] !== 'tl';   // stok TL: tidak ke pabrik
		return $email ? $this->send_email($letter, $user_id) : NULL;
	}

	/** @return string penerima menurut jalur surat, untuk teks di halaman */
	public static function recipient_label(array $letter)
	{
		return $letter['jalur'] === 'jual' ? 'distributor' : 'pabrik / gudang';
	}

	/** @return array hasil kirim: status, log, pesan */
	protected function _no_recipient(array $letter)
	{
		$message = $letter['jalur'] === 'jual'
			? 'Tidak ada penerima: email distributor kota '.$letter['nama_kota'].' dan email distributor bawaan di Pengaturan belum diisi.'
			: 'Tidak ada penerima: email pabrik / gudang di Pengaturan belum diisi.';
		return array('status' => 'Gagal', 'log' => $message, 'pesan' => $message);
	}

	/** Email uji dari halaman Pengaturan (tanpa lampiran) — jalur kirim sama dengan surat; @return array status, log, pesan */
	public function send_test(array $to)
	{
		$body = $this->CI->load->view('pengaturan/email_uji', array('pengirim' => $this->_email_config()['mail_from']), TRUE);
		return $this->send_notice($to, 'Email uji Prima Field', $body, 'email-uji');
	}

	/**
	 * Email pemberitahuan tanpa lampiran (email uji, peringatan Kesehatan sistem) — jalur kirim sama dengan surat:
	 * SMTP bila diatur, selain itu disimpan di outbox dengan nama berkas memuat $tag. @return array status, log, pesan
	 */
	public function send_notice(array $to, $subject, $body, $tag)
	{
		$config = $this->_email_config();
		$mail   = array('to' => $to, 'subject' => $subject, 'body' => $body, 'pdf' => NULL, 'pdf_name' => NULL);
		return $config['protocol'] === 'smtp' ? $this->_send_smtp($config, $mail) : $this->_save_outbox($config, $mail, $tag);
	}

	/** Ringkasan pengaturan SMTP untuk halaman Pengaturan — tanpa kata sandi */
	public function smtp_info()
	{
		$c = $this->_email_config();
		return array('aktif' => $c['protocol'] === 'smtp', 'host' => $c['smtp_host'], 'port' => $c['smtp_port'], 'crypto' => $c['smtp_crypto'],
			'user' => $c['smtp_user'], 'pengirim' => $c['mail_from'], 'nama' => $c['mail_from_name'], 'sandi' => $c['smtp_pass'] !== '');
	}

	protected function _email_config()
	{
		$this->CI->config->load('email', TRUE);
		return $this->CI->config->item('email');
	}

	protected function _deliver(array $letter, array $to, $subject)
	{
		$config = $this->_email_config();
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
		$email->to($mail['to'])->subject($mail['subject'])->message($mail['body']);
		if ($mail['pdf'] !== NULL) $email->attach($mail['pdf'], 'attachment', $mail['pdf_name'], 'application/pdf');
		$sent  = $email->send(FALSE);
		$error = $sent ? NULL : trim(strip_tags($email->print_debugger(array('headers'))));
		$email->clear(TRUE);
		return $this->_smtp_result($sent, $error, $mail['to']);
	}

	protected function _smtp_result($sent, $error, array $to)
	{
		return $sent
			? array('status' => 'Terkirim', 'log' => NULL, 'pesan' => 'Email terkirim ke '.implode(', ', $to).'.')
			: array('status' => 'Gagal', 'log' => $error, 'pesan' => 'Email gagal dikirim: '.$this->_smtp_reason((string) $error));
	}

	/** Baris penyebab dari log SMTP (balasan 4xx/5xx, "Error: …"), bukan sapaan awal server; @return string maks. 300 karakter */
	protected function _smtp_reason($log)
	{
		$lines = preg_split('/\R/', $log);
		$cause = array_values(array_filter(array_map('trim', $lines), function ($l) { return preg_match('/(^|[\s:])[45]\d\d[\s-]|Error:|Unable to|Failed to/i', $l) && ! preg_match('/^(220|250)/', $l); }));
		return mb_substr(implode(' · ', array_slice($cause ?: $lines, 0, 3)), 0, 300);
	}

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
			.($mail['pdf'] !== NULL ? $this->_eml_part($boundary, $pdf_type, $mail['pdf']) : '')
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

	protected function _mime_word($text)
	{
		return '=?UTF-8?B?'.base64_encode($text).'?=';
	}
}
