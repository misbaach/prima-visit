<?php

defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH.'libraries/Wa_message.php';

/**
 * Follow up WhatsApp Retail tahap 1 (/follow-up, migrasi 094, keputusan 23 Des 2026 — docs/keputusan/2026-12-23-follow-up-retail.md).
 * BA (followup.manage): follow up miliknya — dari LogBook atau manual dari profil customer; buka WhatsApp, kirim sendiri, tandai hasil.
 * Pemantau (followup.view_all — Admin, TL kotanya & Manager Retail nasional, migrasi 098 + keputusan 24 Des 2026): follow up
 * semua BA (filter BA & toko, tanda "BA nonaktif") tanpa tombol aksi — tab "Daftar" halaman Follow up (Ringkasan = Follow_up_pantau).
 * Revisi UI 25 Des 2026 (docs/keputusan/2026-12-25-revisi-ui-follow-up-retail.md): BA = daftar + panel pesan yang bisa diubah.
 * "Jangan dihubungi" memblokir pembuatan & tanda terkirim; BA bisa mencatat permintaan itu dari kartu follow up.
 *
 * @property Retail_followup_model     $retail_followup_model
 * @property Retail_wa_template_model  $retail_wa_template_model
 * @property Customer_model            $customer_model
 * @property Master_model              $master_model
 */
class Follow_up extends MY_Controller {

	const MANAGE = 'followup.manage';
	const VIEW_ALL = 'followup.view_all';

	public function __construct()
	{
		parent::__construct();
		$this->require_perm(array(self::MANAGE, self::VIEW_ALL));
		$this->load->model(array('retail_followup_model', 'retail_wa_template_model', 'customer_model'));
		$this->load->helper('follow_up');
	}

	public function index()
	{
		$tab = input_str($this->input->get('tab'));
		$f   = array('tab' => isset(Retail_followup_model::TABS[$tab]) ? $tab : 'jatuh_tempo', 'ba' => $this->_scope_ba(),
			'toko' => $this->_scope_store());
		$m   = $this->retail_followup_model;
		$total  = $m->search_count($f);
		$paging = $this->paginate($total, Retail_followup_model::PER_PAGE);
		$data   = array('f' => $f, 'total' => $total, 'counts' => $m->tab_counts($f['ba'], $f['toko']),
			'rows' => $m->search($f + array('offset' => $paging['offset']))) + $paging;
		return $this->can(self::MANAGE) ? $this->_mine($data) : $this->_monitor($data);
	}

	/** BA: daftar + panel pesan (revisi UI 25 Des 2026) */
	protected function _mine(array $data)
	{
		$this->load->model('master_model');
		$this->render('follow_up/index', $data + array('stores' => $this->master_model->stores_of_ba($this->user['id']),
			'sender' => $this->_sender(), 'fu_templates' => $this->retail_wa_template_model->usable($this->user['id'])),
			array('title' => 'Follow up WhatsApp', 'active' => 'follow_up'));
	}

	/** Pemantau: tab "Daftar" halaman Follow up (Ringkasan · Daftar · Template WA · Aturan otomatis), baca saja */
	protected function _monitor(array $data)
	{
		$f = $data['f'];
		$this->load->model('master_model');
		$this->render('follow_up/daftar', $data + array('bas' => $this->user_model->bas(),
			'can_template' => $this->can('followup.template'),
			'store' => $f['toko'] ? $this->master_model->store($f['toko']) : NULL,
			'due' => $f['ba'] || $f['toko'] ? $this->retail_followup_model->due_all() : $data['counts']['jatuh_tempo']),
			array('title' => 'Follow up', 'active' => 'follow_up_pantau', 'breadcrumbs' => array('Follow up' => NULL)));
	}

	/** BA: hanya miliknya; pemantau: semua BA, atau satu BA (?ba=) */
	protected function _scope_ba()
	{
		return $this->can(self::MANAGE) ? (int) $this->user['id'] : (int) $this->input->get('ba');
	}

	/** Pemantau: satu toko (?toko=, dari Ringkasan) — toko di luar wilayah tidak ditemukan (master_model->store) */
	protected function _scope_store()
	{
		if ($this->can(self::MANAGE) || ! ($id = (int) $this->input->get('toko'))) return 0;
		$this->load->model('master_model');
		return $this->master_model->store($id) ? $id : 0;
	}

	protected function _sender()
	{
		return Wa_message::panggilan($this->user['nama_lengkap']);
	}

	/** POST id (0 = baru dari profil customer), customer_id, template_id, produk, catatan, tanggal_rencana, pesan */
	public function simpan()
	{
		$this->require_perm(self::MANAGE);
		$this->require_post();
		if ( ! $this->validate($this->_rules())) return;
		$id = (int) $this->input->post('id');
		return $id ? $this->_update($this->_own($id)) : $this->_create();
	}

	protected function _create()
	{
		$c = $this->customer_model->find($this->input->post('customer_id'));
		if ( ! $c) return $this->json_error('Customer tidak ditemukan.', array(), 404);
		$m = $this->retail_followup_model;
		if ($m->do_not_contact($c['id'])) return $this->json_error('Customer ini meminta tidak dihubungi — follow up tidak bisa dibuat.');
		$last = $m->last_logbook($c['id']);
		$m->create($this->_fields() + array('customer_id' => (int) $c['id'], 'ba_id' => (int) $this->user['id'],
			'logbook_id' => $last ? $last['id'] : NULL, 'store_id' => $last ? $last['store_id'] : NULL), $this->user['id']);
		$this->json_ok('Follow up direncanakan.', array('reload' => TRUE));
	}

	protected function _update(array $fu)
	{
		if ($fu['status'] !== 'direncanakan') {
			return $this->json_error('Follow up sudah dikirim / ditutup. Muat ulang halaman.', array(), 409);
		}
		$this->retail_followup_model->update($fu['id'], $this->_fields());
		$this->json_ok('Follow up diperbarui.', array('reload' => TRUE));
	}

	protected function _fields()
	{
		$post = $this->input->post(array('produk', 'catatan', 'pesan', 'tanggal_rencana'));
		return array('template_id' => (int) $this->input->post('template_id') ?: NULL, 'tanggal_rencana' => $post['tanggal_rencana'],
			'produk' => trim((string) $post['produk']) ?: NULL, 'catatan' => trim((string) $post['catatan']) ?: NULL,
			'pesan' => trim($post['pesan']));
	}

	protected function _rules()
	{
		return array(
			'customer_id'     => array('Customer', 'required|is_natural_no_zero'),
			'template_id'     => array('Template', 'callback__valid_template'),
			'produk'          => array('Produk', 'trim|max_length[150]'),
			'catatan'         => array('Catatan', 'trim|max_length[1000]'),
			'tanggal_rencana' => array('Tanggal follow up', 'required|callback__plan_date'),
			'pesan'           => array('Pesan', 'trim|required|max_length['.Wa_message::MAX_LENGTH.']|callback__filled_message'),
		);
	}

	public function _valid_template($id)
	{
		if ((string) $id === '' || $this->retail_wa_template_model->usable_one($id, $this->user['id'])) return TRUE;
		$this->form_validation->set_message('_valid_template', 'Template tidak ditemukan.');
		return FALSE;
	}

	/** Hari ini sampai setahun ke depan */
	public function _plan_date($date)
	{
		$ok = preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)
			&& checkdate((int) substr($date, 5, 2), (int) substr($date, 8, 2), (int) substr($date, 0, 4));
		if ($ok && $date >= date('Y-m-d') && $date <= date('Y-m-d', strtotime('+1 year'))) return TRUE;
		$this->form_validation->set_message('_plan_date', 'Pilih tanggal dari hari ini sampai setahun ke depan.');
		return FALSE;
	}

	public function _filled_message($pesan)
	{
		$left = Wa_message::leftover($pesan, Wa_message::RETAIL_VARIABLES);
		if ( ! $left) return TRUE;
		$this->form_validation->set_message('_filled_message', 'Isi atau hapus dulu {'.implode('}, {', $left).'} di pesan.');
		return FALSE;
	}

	/** POST status — hanya langkah berikutnya yang sah; terkirim mengunci pesan (dengan nama BA pengirim) */
	public function status($id = 0)
	{
		$this->require_perm(self::MANAGE);
		$this->require_post();
		$fu = $this->_own($id);
		$to = (string) $this->input->post('status');
		if ( ! in_array($to, Retail_followup_model::NEXT[$fu['status']], TRUE)) {
			return $this->json_error('Status follow up sudah berubah. Muat ulang halaman.', array(), 409);
		}
		if ($to === 'terkirim' && $fu['jangan_hubungi_pada']) return $this->json_error('Customer ini meminta tidak dihubungi.');
		$pesan = $to === 'terkirim' ? $this->_sent_message($fu) : NULL;
		if ($to === 'terkirim' && $pesan === NULL) return $this->json_error('Siapkan dulu pesan WhatsApp-nya.');
		$this->retail_followup_model->set_status($fu['id'], $to, $this->user['id'], $pesan);
		$this->json_ok('Follow up ditandai '.strtolower(Retail_followup_model::LABELS[$to]).'.', array('reload' => TRUE));
	}

	/**
	 * Pesan yang dikunci saat ditandai terkirim: isi kotak pesan di panel Follow up (POST pesan — boleh diubah BA, revisi UI
	 * 25 Des 2026), atau pesan tersimpan / dari template bila tidak dikirim. {nama_ba} = nama panggilan BA.
	 */
	protected function _sent_message(array $fu)
	{
		$posted = trim((string) $this->input->post('pesan'));
		if ($posted === '') return Retail_followup_model::message($fu, $this->_sender());
		$left  = Wa_message::leftover($posted, Wa_message::RETAIL_VARIABLES);
		$error = mb_strlen($posted) > Wa_message::MAX_LENGTH ? 'Pesan paling panjang '.Wa_message::MAX_LENGTH.' karakter.'
			: ($left ? 'Isi atau hapus dulu {'.implode('}, {', $left).'} di pesan.' : '');
		if ($error) $this->_json_exit(array('ok' => FALSE, 'message' => $error), 422);
		return Wa_message::sign($posted, $this->_sender());
	}

	/** POST — customer meminta tidak dihubungi lagi (berlaku juga untuk Primaderma Center) */
	public function jangan_hubungi($id = 0)
	{
		$this->require_perm(self::MANAGE);
		$this->require_post();
		$this->retail_followup_model->do_not_contact_from($this->_own($id), $this->user['id']);
		$this->json_ok('Dicatat: customer tidak ingin dihubungi. Follow up terbuka Anda untuk customer ini dibatalkan.',
			array('reload' => TRUE));
	}

	/** Follow up milik akun ini; selain itu 404 (keberadaannya tidak bisa ditebak) */
	protected function _own($id)
	{
		$fu = $this->retail_followup_model->find($id);
		if ( ! $fu || (int) $fu['ba_id'] !== (int) $this->user['id']) {
			$this->_json_exit(array('ok' => FALSE, 'message' => 'Follow up tidak ditemukan.'), 404);
		}
		return $fu;
	}
}
