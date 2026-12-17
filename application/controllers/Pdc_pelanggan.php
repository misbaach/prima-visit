<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Aksi pelanggan Primaderma Center (migrasi 074, keputusan 15 Des 2026 — docs/keputusan/2026-12-15-pelanggan-pdc.md): catatan
 * internal bertanggal, persetujuan WhatsApp & "jangan dihubungi", lengkapi tanggal lahir / gender yang MASIH KOSONG (migrasi 077,
 * tercatat). Izin pdc.serve: Admin & semua peran PDC. Identitas yang terisi tetap hanya diubah Admin (customer.edit).
 * Halaman daftar & profilnya digabung ke Data Customer (keputusan 16 Des 2026, docs/keputusan/2026-12-16-satu-data-customer.md):
 * /pdc/pelanggan[/lihat/<id>] kini dialihkan ke /customer[?daftar=pdc] dan /customer/lihat/<id>.
 *
 * @property Pdc_customer_model $pdc_customer_model
 * @property Customer_model     $customer_model
 */
class Pdc_pelanggan extends MY_Controller {

	const PERM = 'pdc.serve';
	/** Parameter daftar lama yang ikut dialihkan */
	const LIST_PARAMS = array('q', 'segmen', 'kurang', 'page');

	public function __construct()
	{
		parent::__construct();
		$this->require_perm(self::PERM);
		$this->load->model('pdc_customer_model');
	}

	/** Alamat lama daftar Pelanggan → Data Customer, daftar Pembeli Primaderma Center */
	public function index()
	{
		$keep = array_filter(array_map('strval', (array) $this->input->get(self::LIST_PARAMS)), 'strlen');
		redirect('customer?'.http_build_query(array('daftar' => 'pdc') + $keep));
	}

	/** Alamat lama profil (tautan tersimpan, notifikasi) → profil Data Customer, tab yang sama */
	public function lihat($id = 0)
	{
		$tab = input_str($this->input->get('tab'));
		redirect('customer/lihat/'.(int) $id.($tab !== '' ? '?tab='.rawurlencode($tab) : ''));
	}

	/** POST tanggal_lahir, gender — hanya kolom yang masih kosong yang diisi (mengubah yang terisi: Admin di Data Customer) */
	public function lengkapi($id = 0)
	{
		$this->require_post();
		if ( ! $this->customer_model->find($id)) show_404();
		$rules = array(
			'tanggal_lahir' => array('Tanggal lahir', 'callback__birth_date'),
			'gender'        => array('Gender', 'in_list['.implode(',', Pdc_customer_model::GENDERS).']'),
		);
		if ( ! $this->validate($rules)) return;
		$data = array_filter(array_map('strval', $this->input->post(array_keys(Pdc_customer_model::FILLABLE))), 'strlen');
		if ( ! $data) return $this->json_error('Isi tanggal lahir atau gender dulu.');
		$done = $this->pdc_customer_model->fill($id, $data, $this->user['id']);
		if ( ! $done) return $this->json_error('Data ini sudah terisi. Perubahan dilakukan Admin di Data Customer.', array(), 409);
		$this->json_ok('Data pelanggan dilengkapi.', array('reload' => TRUE));
	}

	/** Kosong boleh; tanggal sah, umur 10–100 tahun */
	public function _birth_date($date)
	{
		if ((string) $date === '') return TRUE;
		$ok = preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)
			&& checkdate((int) substr($date, 5, 2), (int) substr($date, 8, 2), (int) substr($date, 0, 4))
			&& $date <= date('Y-m-d', strtotime('-10 years')) && $date >= date('Y-m-d', strtotime('-100 years'));
		if ($ok) return TRUE;
		$this->form_validation->set_message('_birth_date', 'Tanggal lahir tidak masuk akal (umur 10–100 tahun).');
		return FALSE;
	}

	public function catatan($id = 0)
	{
		$this->require_post();
		if ( ! $this->customer_model->find($id)) show_404();
		$rules = array('isi' => array('Catatan', 'trim|required|max_length['.Pdc_customer_model::NOTE_MAX.']'));
		if ( ! $this->validate($rules)) return;
		$this->pdc_customer_model->add_note($id, $this->input->post('isi'), $this->user['id']);
		$this->json_ok('Catatan disimpan.', array('reload' => TRUE));
	}

	public function hapus_catatan($note_id = 0)
	{
		$this->require_post();
		$note = $this->pdc_customer_model->note($note_id);
		if ( ! $note) show_404();
		$own = (int) $note['dibuat_oleh'] === (int) $this->user['id'];
		if ( ! $own && ! in_array($this->user['role'], Pdc_customer_model::NOTE_MODERATORS, TRUE)) {
			return $this->json_error('Hanya penulis catatan, Admin, atau Admin PDC yang bisa menghapusnya.', array(), 403);
		}
		$this->pdc_customer_model->delete_note($note_id);
		$this->json_ok('Catatan dihapus.', array('reload' => TRUE));
	}

	/** POST jenis = wa | jangan, nilai = 1 (catat sekarang) | 0 (batalkan) */
	public function kontak($id = 0)
	{
		$this->require_post();
		if ( ! $this->customer_model->find($id)) show_404();
		$key = (string) $this->input->post('jenis');
		if ( ! isset(Pdc_customer_model::CONTACT[$key])) return $this->json_error('Jenis status kontak tidak dikenal.');
		$on = $this->input->post('nilai') === '1';
		$this->pdc_customer_model->set_contact($id, $key, $on, $this->user['id']);
		$this->json_ok(self::_contact_message($key, $on), array('reload' => TRUE));
	}

	protected static function _contact_message($key, $on)
	{
		if ($key === 'wa') return $on ? 'Persetujuan WhatsApp dicatat.' : 'Persetujuan WhatsApp dibatalkan.';
		return $on ? 'Ditandai jangan dihubungi.' : 'Tanda jangan dihubungi dihapus.';
	}
}
