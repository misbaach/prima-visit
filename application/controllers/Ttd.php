<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Halaman persetujuan Manager Retail TANPA login: ttd/<token> (link dari WhatsApp, Approval_link_model).
 * Menampilkan isi surat; keputusan (Setujui / Tolak) wajib PIN TTD milik MR. Form biasa (POST ke URL yang sama, CSRF).
 *
 * @property Approval_link_model $approval_link_model
 * @property Stock_request_model $stock_request_model
 * @property Request_letter      $request_letter
 * @property Photo_upload        $photo_upload
 */
class Ttd extends CI_Controller {

	public function __construct()
	{
		parent::__construct();
		$this->load->model(array('approval_link_model', 'stock_request_model'));
		$this->load->library(array('signature', 'request_letter'));
		$this->load->helper('form');
		// Token ada di URL: jangan di-cache, jangan diindeks, jangan dikirim sebagai Referer ke situs lain
		$this->output->set_header('Cache-Control: no-store')->set_header('Referrer-Policy: no-referrer')->set_header('X-Robots-Tag: noindex, nofollow');
	}

	public function index($token = '')
	{
		$link = $this->approval_link_model->resolve($token);
		if ( ! $link) show_404();
		$result = $this->input->method() === 'post' && $link['state'] === 'aktif' ? $this->_decide($token) : NULL;
		if ($result) $link = $this->approval_link_model->resolve($token);
		$request = $this->stock_request_model->find($link['request_id']);
		if ($result && ! empty($result['selesai'])) $this->request_letter->send_if_done($request, (int) $link['user_id']);   // disetujui MR → distributor / gudang
		$this->load->view('ttd/index', array('link' => $link, 'r' => $request, 'result' => $result, 'surat' => $this->request_letter->html($request, TRUE, TRUE),
			'max_pin' => Approval_link_model::MAX_WRONG_PIN, 'input' => $this->input->post(array('keputusan', 'alasan', 'cara_kirim', 'pengantar', 'ekspedisi', 'no_resi')), 'token' => $token,
			'lampiran' => Stock_request_model::attachments($request), 'periksa' => Request_approval_model::reviews_attachments($request), 'audit' => $this->_tester_audit($link, $request)));
	}

	/** Angka kewajaran tester untuk Manager Retail — hanya selama link masih aktif */
	protected function _tester_audit(array $link, array $request)
	{
		if ($link['state'] !== 'aktif') return array();
		$this->load->model('tester_audit_model');
		return $this->tester_audit_model->for_request($request);
	}

	/** Foto lampiran surat — hanya selama link masih aktif (MR tahap pertama wajib memeriksanya) */
	public function lampiran($token = '', $kind = '')
	{
		$link = $this->approval_link_model->resolve($token);
		if ( ! $link || $link['state'] !== 'aktif') show_404();
		$this->load->library('photo_upload');
		$file = $this->photo_upload->path($this->stock_request_model->attachment_path($link['request_id'], $kind));   // surat / kondisi / tester<id item>
		if ( ! $file) show_404();
		$this->output->set_header('Content-Type: image/webp')->set_header('Cache-Control: private, no-store')->set_header('X-Content-Type-Options: nosniff')->set_output(file_get_contents($file));
	}

	/** @return array ok, message (+ sisa percobaan PIN) */
	protected function _decide($token)
	{
		$decision = array('keputusan' => input_str($this->input->post('keputusan')), 'alasan' => trim(input_str($this->input->post('alasan'))), 'lampiran_ok' => (bool) $this->input->post('lampiran_ok'),
			'kirim' => $this->input->post(array('cara_kirim', 'pengantar', 'ekspedisi', 'no_resi')));
		$error    = $this->_input_error($decision);
		if ($error) return array('ok' => FALSE, 'message' => $error);
		try{
			$result = $this->approval_link_model->decide($token, input_str($this->input->post('pin')), $decision);
		}
		catch (Domain_exception $e){
			return array('ok' => FALSE, 'message' => $e->getMessage());
		}
		return $result['ok'] ? $result + array('message' => $decision['keputusan']) : $result + array('message' => $this->_wrong_pin_message($result['sisa']));
	}

	protected function _input_error(array $decision)
	{
		if ( ! preg_match('/^\d{4,6}$/', input_str($this->input->post('pin')))) return 'Masukkan PIN TTD Anda (4–6 angka).';
		if ( ! in_array($decision['keputusan'], Request_approval_model::DECISIONS, TRUE)) return 'Pilih Setujui atau Tolak.';
		return $decision['keputusan'] === Stock_request_model::REJECTED && mb_strlen($decision['alasan']) < 5 ? 'Tulis alasan penolakan (minimal 5 karakter).' : NULL;
	}

	protected function _wrong_pin_message($left)
	{
		return $left ? 'PIN salah. Sisa '.$left.' percobaan sebelum link ini hangus.' : 'PIN salah 5 kali — link ini hangus. Minta link baru ke pengirim.';
	}
}
