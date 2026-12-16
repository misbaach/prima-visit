<?php

defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH.'libraries/Rfm_segment.php';

/**
 * Pelanggan Primaderma Center (/pdc/pelanggan, migrasi 074, keputusan 15 Des 2026 — docs/keputusan/2026-12-15-pelanggan-pdc.md):
 * daftar pembeli POS per segmen RFM + profil 3 tab (Ringkasan, Riwayat belanja, Analisis Kulit), catatan internal bertanggal,
 * persetujuan WhatsApp & "jangan dihubungi". Izin pdc.serve: Admin & semua peran PDC. Identitas customer tetap hanya diubah
 * Admin (customer.edit) di Data Customer — kecuali melengkapi tanggal lahir / gender yang MASIH KOSONG (migrasi 077, semua
 * peran PDC, tercatat). Catatan dihapus penulisnya, atau Admin / Admin PDC.
 *
 * @property Pdc_customer_model $pdc_customer_model
 * @property Pdc_followup_model $pdc_followup_model
 * @property Customer_model     $customer_model
 */
class Pdc_pelanggan extends MY_Controller {

	const PERM = 'pdc.serve';
	const TABS = array('ringkasan' => 'Ringkasan', 'riwayat' => 'Riwayat belanja', 'followup' => 'Follow up',
		'analisis' => 'Analisis Kulit');
	const NOTE_MODERATORS = array(Role::ADMIN, Role::ADMIN_PDC);

	public function __construct()
	{
		parent::__construct();
		$this->require_perm(self::PERM);
		$this->load->model(array('pdc_customer_model', 'pdc_followup_model'));
		$this->load->helper('pdc');
	}

	public function index()
	{
		$m = $this->pdc_customer_model;
		$f = array('q' => input_str($this->input->get('q')), 'segmen' => input_str($this->input->get('segmen')),
			'kurang' => $this->input->get('kurang') === '1' ? '1' : '');
		if ( ! isset(Rfm_segment::SEGMENTS[$f['segmen']])) $f['segmen'] = '';
		$total  = $m->search_count($f);
		$paging = $this->paginate($total, Pdc_customer_model::PER_PAGE);
		$this->render('pdc/pelanggan', array('f' => $f, 'total' => $total, 'counts' => $m->segment_counts($f['q'], $f['kurang']),
			'rows' => $m->search($f + array('offset' => $paging['offset']))) + $paging,
			array('title' => 'Pelanggan Primaderma Center', 'active' => 'pdc_pelanggan'));
	}

	public function lihat($id = 0)
	{
		$c = $this->customer_model->find($id);
		if ( ! $c) show_404();
		$this->load->model('customer_merge_model');
		$c   += array('nomor_lain' => $this->customer_merge_model->aliases($c['id']), 'can_merge' => $this->can('pdc.merge'));
		$tab  = input_str($this->input->get('tab'));
		$tab  = isset(self::TABS[$tab]) ? $tab : 'ringkasan';
		$m    = $this->pdc_customer_model;
		$data = array('c' => $c, 'tab' => $tab, 'sum' => $m->summary($c['id']), 'contact' => $m->contact($c['id']),
			'items' => $m->top_items($c['id']), 'fu_templates' => $this->pdc_followup_model->templates(TRUE),
			'fu_ba' => Wa_message::panggilan($this->user['nama_lengkap'])) + $this->_tab_data($c['id'], $tab);
		$this->render('pdc/pelanggan_lihat', $data, array('title' => $c['nama_customer'], 'active' => 'pdc_pelanggan',
			'breadcrumbs' => array('Pelanggan' => 'pdc/pelanggan', $c['kode'] => NULL)));
	}

	/** Isi tab yang dibuka saja (tanpa JS, tab = tautan ?tab=) */
	protected function _tab_data($id, $tab)
	{
		$m = $this->pdc_customer_model;
		if ($tab === 'analisis') return array('analyses' => $m->analyses($id), 'can_linevu' => $this->can('pdc.linevu'));
		if ($tab === 'followup') return array('followups' => $this->pdc_followup_model->for_customer($id));
		if ($tab === 'ringkasan') {
			return array('notes' => $m->notes($id), 'fills' => $m->fills($id), 'user_id' => (int) $this->user['id'],
				'moderator' => in_array($this->user['role'], self::NOTE_MODERATORS, TRUE));
		}
		$paging = $this->paginate((int) $m->summary($id)['transaksi'], Pdc_customer_model::ORDERS_PAGE);
		return array('orders' => $m->orders($id, $paging['offset'])) + $paging;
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
		if ( ! $own && ! in_array($this->user['role'], self::NOTE_MODERATORS, TRUE)) {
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
