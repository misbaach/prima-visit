<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Kiriman sample & tester PE → Team Leader (migrasi 125, keputusan 2 Jan 2027, docs/keputusan/2027-01-02-stok-tl.md).
 * Dikirim (On Delivery di Stok TL) → TL mencatat Diterima per produk (Sesuai / Kurang / Rusak, aturan Request_receipt_model) →
 * yang diterima masuk stok TL. Kurang / Rusak: selisih Menunggu → Admin memutuskan Sesuai / Tidak sesuai (stok tidak berubah;
 * koreksi lewat Stok TL). Pengirim / Admin boleh membatalkan selama belum diterima.
 * @property Tl_stock_model $tl_stock_model
 */
class Tl_shipment_model extends MY_Model {

	const SENT      = 'Dikirim';
	const RECEIVED  = 'Diterima';
	const CANCELLED = 'Dibatalkan';
	const STATUSES  = array(self::SENT, self::RECEIVED, self::CANCELLED);
	const PENDING   = 'Menunggu';
	const VERDICTS  = array('Sesuai', 'Tidak sesuai');
	const MOVE_IN   = 'Kiriman PE';
	// shortcut: daftar tanpa halaman — PE mengirim ke beberapa TL per bulan; tambah paginate bila > 100 kiriman perlu dilihat
	const LIMIT     = 100;

	public function __construct()
	{
		parent::__construct();
		$this->load->model('tl_stock_model');
	}

	public static function number($id)
	{
		return 'KTL-'.str_pad((string) (int) $id, 5, '0', STR_PAD_LEFT);
	}

	/** @return array id, nomor, tl, produk, pcs */
	public function create($tl_id, array $input, $catatan, $user_id)
	{
		$leaders = $this->tl_stock_model->leaders();
		if ( ! isset($leaders[(int) $tl_id])) throw new Domain_exception('Team Leader tidak ditemukan / nonaktif.');
		$lines = array_filter($this->stock_ledger_model->batch_lines($input, Tl_stock_model::TYPES));
		if ( ! $lines) throw new Domain_exception('Isi jumlah dikirim minimal satu produk.');
		$note = trim((string) $catatan);
		$id   = $this->_transaction(function () use ($tl_id, $lines, $note, $user_id) {
			$this->db->insert('tl_shipments', array('user_id' => (int) $tl_id, 'status' => self::SENT,
				'catatan' => $note !== '' ? $note : NULL, 'dikirim_oleh' => (int) $user_id, 'dikirim_pada' => date('Y-m-d H:i:s')));
			$id = (int) $this->db->insert_id();
			foreach ($lines as $produk_id => $qty){
				$this->db->insert('tl_shipment_items', array('kiriman_id' => $id, 'produk_id' => $produk_id, 'jumlah' => $qty));
			}
			return $id;
		}, 'Gagal mencatat kiriman.');
		$tl = $leaders[(int) $tl_id]['nama_lengkap'];
		return array('id' => $id, 'nomor' => self::number($id), 'tl' => $tl, 'produk' => count($lines), 'pcs' => array_sum($lines));
	}

	/** @param array $f tl (0 = semua), status (STATUSES | 'selisih' | ''). @return array kiriman terbaru + produk, pcs, selisih */
	public function search(array $f)
	{
		$this->_list_select();
		if ($f['tl']) $this->db->where('s.user_id', (int) $f['tl']);
		if (in_array($f['status'], self::STATUSES, TRUE)) $this->db->where('s.status', $f['status']);
		if ($f['status'] === 'selisih') $this->db->having('selisih >', 0);
		return $this->db->order_by('s.id', 'DESC')->limit(self::LIMIT)->get()->result_array();
	}

	/** @return array status => jumlah kiriman (+ 'selisih' = kiriman dengan selisih menunggu) untuk TL ini (0 = semua) */
	public function counts($tl_id)
	{
		$q = $this->db->select('s.status, COUNT(*) AS n')->from('tl_shipments s');
		if ($tl_id) $q->where('s.user_id', (int) $tl_id);
		$out = array_column($q->group_by('s.status')->get()->result_array(), 'n', 'status') + array_fill_keys(self::STATUSES, 0);
		$q   = $this->db->select('COUNT(DISTINCT s.id) AS n', FALSE)->from('tl_shipments s')
			->join('tl_shipment_items i', 'i.kiriman_id = s.id')->where('i.selisih', self::PENDING);
		if ($tl_id) $q->where('s.user_id', (int) $tl_id);
		return array_map('intval', $out + array('selisih' => $q->get()->row('n')));
	}

	/** @return array|NULL kiriman + nama TL / pengirim / penerima + items (produk, jumlah, penerimaan, selisih) */
	public function find($id)
	{
		$row = $this->db->select('s.*, t.nama_lengkap AS nama_tl, k.nama_lengkap AS nama_pengirim, r.nama_lengkap AS nama_penerima')
			->from('tl_shipments s')->join('users t', 't.id = s.user_id')->join('users k', 'k.id = s.dikirim_oleh', 'left')
			->join('users r', 'r.id = s.diterima_oleh', 'left')->where('s.id', (int) $id)->get()->row_array();
		if ( ! $row) return NULL;
		$row['nomor'] = self::number($row['id']);
		$row['items'] = $this->db->select('i.*, p.kode_barang, p.nama_produk, p.jenis, p.satuan, p.foto, u.nama_lengkap AS nama_pemeriksa')
			->from('tl_shipment_items i')->join('products p', 'p.id = i.produk_id')->join('users u', 'u.id = i.diperiksa_oleh', 'left')
			->where('i.kiriman_id', (int) $id)->order_by("FIELD(p.jenis, 'Sample', 'Tester'), p.kode_barang", '', FALSE)
			->get()->result_array();
		return $row;
	}

	/**
	 * @param array $receipt lines (Request_receipt_model::lines), catatan, foto
	 * @return array nomor, masuk (pcs ke stok TL), Sesuai, Kurang, Rusak
	 */
	public function receive($id, array $receipt, $user_id)
	{
		return $this->_transaction(function () use ($id, $receipt, $user_id) {
			$row   = $this->_lock_sent($id);
			$lines = $receipt['lines'];
			foreach ($lines as $item_id => $l) $this->_receive_line($row, $item_id, $l, $user_id);
			$note = trim((string) $receipt['catatan']);
			$this->db->where('id', $row['id'])->update('tl_shipments', array('status' => self::RECEIVED, 'diterima_oleh' => (int) $user_id,
				'diterima_pada' => date('Y-m-d H:i:s'), 'catatan_terima' => $note !== '' ? mb_substr($note, 0, 500) : NULL,
				'foto_terima' => $receipt['foto']));
			$kondisi = array_count_values(array_column($lines, 'kondisi_terima')) + array_fill_keys(Request_receipt_model::KONDISI, 0);
			return array('nomor' => self::number($row['id']), 'masuk' => array_sum(array_column($lines, 'jumlah_diterima'))) + $kondisi;
		}, 'Gagal mencatat penerimaan kiriman.');
	}

	public function cancel($id, $user_id)
	{
		return $this->_transaction(function () use ($id, $user_id) {
			$row = $this->_lock_sent($id);
			$this->db->where('id', $row['id'])->update('tl_shipments', array('status' => self::CANCELLED,
				'dibatalkan_oleh' => (int) $user_id, 'dibatalkan_pada' => date('Y-m-d H:i:s')));
			return self::number($row['id']);
		}, 'Gagal membatalkan kiriman.');
	}

	/** Admin memutuskan selisih satu produk (Tidak sesuai wajib catatan). @return array nomor, nama_produk, hasil */
	public function decide($item_id, $hasil, $catatan, $user_id)
	{
		$note = trim((string) $catatan);
		if ( ! in_array($hasil, self::VERDICTS, TRUE)) throw new Domain_exception('Pilih Sesuai atau Tidak sesuai.');
		if ($hasil !== 'Sesuai' && mb_strlen($note) < 5){
			throw new Domain_exception('Tulis catatan keputusan (min. 5 karakter).', array('catatan' => 'Wajib, min. 5 karakter.'));
		}
		return $this->_transaction(function () use ($item_id, $hasil, $note, $user_id) {
			$item = $this->_lock_gap($item_id);
			$this->db->where('id', (int) $item['id'])->update('tl_shipment_items', array('selisih' => $hasil,
				'diperiksa_oleh' => (int) $user_id, 'diperiksa_pada' => date('Y-m-d H:i:s'),
				'catatan_periksa' => $note !== '' ? mb_substr($note, 0, 200) : NULL));
			return array('nomor' => self::number($item['kiriman_id']), 'nama_produk' => $item['nama_produk'], 'hasil' => $hasil);
		}, 'Gagal menyimpan keputusan selisih.');
	}

	/** On Delivery: jumlah dalam kiriman yang belum diterima. @return array produk_id => pcs */
	public function delivery($tl_id)
	{
		$rows = $this->db->select('i.produk_id, SUM(i.jumlah) AS n', FALSE)->from('tl_shipment_items i')
			->join('tl_shipments s', 's.id = i.kiriman_id')->where(array('s.user_id' => (int) $tl_id, 's.status' => self::SENT))
			->group_by('i.produk_id')->get()->result_array();
		return array_map('intval', array_column($rows, 'n', 'produk_id'));
	}

	/** Notifikasi: kiriman menunggu dikonfirmasi TL ini (0 = semua TL) / kiriman yang punya selisih menunggu Admin */
	public function waiting($tl_id)
	{
		return $this->search(array('tl' => (int) $tl_id, 'status' => self::SENT));
	}

	public function with_pending_gap()
	{
		return $this->search(array('tl' => 0, 'status' => 'selisih'));
	}

	protected function _list_select()
	{
		$this->db->select("s.id, s.user_id, s.status, s.catatan, s.dikirim_pada, s.diterima_pada, s.dibatalkan_pada,
				t.nama_lengkap AS nama_tl, k.nama_lengkap AS nama_pengirim, COUNT(i.id) AS produk, SUM(i.jumlah) AS pcs,
				SUM(i.selisih = 'Menunggu') AS selisih, GROUP_CONCAT(CASE WHEN i.selisih = 'Menunggu' THEN i.id END) AS selisih_ids", FALSE)
			->from('tl_shipments s')->join('users t', 't.id = s.user_id')->join('users k', 'k.id = s.dikirim_oleh', 'left')
			->join('tl_shipment_items i', 'i.kiriman_id = s.id')->group_by('s.id');
	}

	protected function _lock_sent($id)
	{
		$this->db->select('id, user_id, status')->where('id', (int) $id);
		$row = $this->_get_for_update('tl_shipments');
		if ( ! $row) throw new Domain_exception('Kiriman tidak ditemukan.', array(), array(), 404);
		if ($row['status'] !== self::SENT){
			throw new Domain_exception('Kiriman '.self::number($id).' sudah '.strtolower($row['status']).'.', array(), array(), 409);
		}
		return array('id' => (int) $row['id'], 'user_id' => (int) $row['user_id']);
	}

	protected function _lock_gap($item_id)
	{
		$this->db->select('i.id, i.kiriman_id, i.selisih, p.nama_produk')->from('tl_shipment_items i')
			->join('products p', 'p.id = i.produk_id')->where('i.id', (int) $item_id);
		$item = $this->_get_for_update('');
		if ( ! $item || $item['selisih'] !== self::PENDING){
			throw new Domain_exception('Selisih ini sudah diputuskan / tidak ada.', array(), array(), 409);
		}
		return $item;
	}

	protected function _receive_line(array $row, $item_id, array $l, $user_id)
	{
		$this->db->where(array('id' => (int) $item_id, 'kiriman_id' => $row['id']))->update('tl_shipment_items', array(
			'kondisi_terima' => $l['kondisi_terima'], 'jumlah_diterima' => $l['jumlah_diterima'], 'alasan_terima' => $l['alasan_terima'],
			'selisih' => $l['kondisi_terima'] === Request_receipt_model::OK ? NULL : self::PENDING));
		if ($l['jumlah_diterima'] <= 0) return;
		$this->tl_stock_model->lock($row['user_id'], $l['produk_id']);
		$this->tl_stock_model->record(array('user_id' => $row['user_id'], 'produk_id' => $l['produk_id'], 'delta' => $l['jumlah_diterima'],
			'jenis' => self::MOVE_IN, 'oleh' => (int) $user_id,
			'catatan' => self::number($row['id']).' diterima ('.strtolower($l['kondisi_terima']).').'));
	}
}
