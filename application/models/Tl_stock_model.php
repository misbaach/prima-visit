<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Stok sample & tester di tangan Team Leader (migrasi 124, keputusan 2 Jan 2027, docs/keputusan/2027-01-02-stok-tl.md).
 * Per TL × produk: on_hand (fisik di TL) & reserved (dipesan surat BA yang belum dialokasikan); tersedia = on_hand − reserved.
 * Setiap perubahan on_hand tercatat di tl_stock_moves beserta saldo sesudahnya. Selalu di dalam transaksi: lock lalu record.
 *
 * @property Stock_ledger_model $stock_ledger_model
 */
class Tl_stock_model extends MY_Model {

	const TYPES  = array('Sample', 'Tester');
	const ADJUST = 'Penyesuaian Admin';
	const MOVES  = 10;

	public function __construct()
	{
		parent::__construct();
		$this->load->model('stock_ledger_model');   // batch_lines, REASONS
	}

	/** @return array id => TL aktif (id, nama_lengkap, kota = kota yang dipegang), urut nama */
	public function leaders()
	{
		$rows = $this->db->select("u.id, u.nama_lengkap, GROUP_CONCAT(c.nama_kota ORDER BY c.nama_kota SEPARATOR ', ') AS kota", FALSE)
			->from('users u')->join('roles r', 'r.id = u.role_id')->join('user_cities uc', 'uc.user_id = u.id', 'left')
			->join('cities c', 'c.id = uc.kota_id', 'left')->where(array('r.kode' => Role::TL, 'u.status_aktif' => 1))
			->group_by('u.id')->order_by('u.nama_lengkap')->get()->result_array();
		return array_column(array_map(function ($r) { return array('id' => (int) $r['id']) + $r; }, $rows), NULL, 'id');
	}

	/** @return array semua Sample & Tester aktif + on_hand, reserved, delivery (kiriman PE belum diterima), available, min, status,
	 * tercatat */
	public function items($tl_id)
	{
		$rows = $this->db->select('p.id, p.kode_barang, p.nama_produk, p.jenis, p.satuan, p.foto, p.batas_stok_tl AS min,
				t.on_hand, t.reserved, t.diperbarui_pada', FALSE)
			->from('products p')->join('tl_stocks t', 't.produk_id = p.id AND t.user_id = '.(int) $tl_id, 'left')
			->where('p.status_aktif', 1)->where_in('p.jenis', self::TYPES)
			->order_by("FIELD(p.jenis, 'Sample', 'Tester'), p.kode_barang", '', FALSE)->get()->result_array();
		$this->load->model('tl_shipment_model');
		$transit = $this->tl_shipment_model->delivery($tl_id);
		return array_map(function ($r) use ($transit) {
			return $this->_item($r) + array('delivery' => isset($transit[$r['id']]) ? $transit[$r['id']] : 0);
		}, $rows);
	}

	/** @return array pergerakan terbaru: pada, jenis, jumlah (±), saldo, catatan, produk, oleh_nama */
	public function moves($tl_id, $limit = self::MOVES)
	{
		return $this->db->select('m.pada, m.jenis, m.jumlah, m.saldo, m.catatan, p.nama_produk, p.kode_barang, p.satuan,
				u.nama_lengkap AS oleh_nama')
			->from('tl_stock_moves m')->join('products p', 'p.id = m.produk_id')->join('users u', 'u.id = m.oleh', 'left')
			->where('m.user_id', (int) $tl_id)->order_by('m.id', 'DESC')->limit($limit)->get()->result_array();
	}

	/**
	 * Koreksi Admin: isi stok fisik di TL per produk (kosong = tidak berubah), tidak boleh di bawah yang sedang dipesan.
	 * @return array tl (nama), produk (jumlah baris), disesuaikan (baris yang berubah)
	 */
	public function adjust_many($tl_id, array $input, $catatan, $user_id)
	{
		$leaders = $this->leaders();
		if ( ! isset($leaders[(int) $tl_id])) throw new Domain_exception('Team Leader tidak ditemukan / nonaktif.');
		$lines  = $this->stock_ledger_model->batch_lines($input, self::TYPES);
		$note   = trim((string) $catatan);
		$result = $this->_transaction(function () use ($tl_id, $lines, $note, $user_id) {
			$changed = 0;
			foreach ($lines as $id => $qty){
				$changed += (int) $this->_set(array('tl' => (int) $tl_id, 'produk' => $id, 'qty' => $qty, 'catatan' => $note), $user_id);
			}
			return array('produk' => count($lines), 'disesuaikan' => $changed);
		}, 'Gagal menyimpan koreksi stok TL.');
		return array('tl' => $leaders[(int) $tl_id]['nama_lengkap']) + $result;
	}

	/** Kunci baris stok TL × produk (dibuat 0 bila belum ada) sampai transaksi selesai. @return array on_hand, reserved */
	public function lock($tl_id, $produk_id)
	{
		$key = array('user_id' => (int) $tl_id, 'produk_id' => (int) $produk_id);
		$this->_insert_ignore('tl_stocks', $key);
		$this->db->select('on_hand, reserved')->where($key);
		$row = $this->_get_for_update('tl_stocks');
		return array('on_hand' => (int) $row['on_hand'], 'reserved' => (int) $row['reserved']);
	}

	/** @param array $move user_id (TL), produk_id, delta (± on_hand), jenis, catatan, oleh — baris sudah dikunci (lock) */
	public function record(array $move)
	{
		$now  = date('Y-m-d H:i:s');
		$key  = array('user_id' => (int) $move['user_id'], 'produk_id' => (int) $move['produk_id']);
		$this->db->set('on_hand', 'on_hand + '.(int) $move['delta'], FALSE)->set('diperbarui_pada', $now)->where($key)->update('tl_stocks');
		$saldo = (int) $this->db->select('on_hand')->get_where('tl_stocks', $key)->row('on_hand');
		$note  = mb_substr(trim((string) $move['catatan']), 0, 255);
		$this->db->insert('tl_stock_moves', $key + array('jenis' => $move['jenis'], 'jumlah' => (int) $move['delta'], 'saldo' => $saldo,
			'catatan' => $note !== '' ? $note : NULL, 'oleh' => $move['oleh'], 'pada' => $now));
	}

	/**
	 * Pesan stok untuk surat BA (di dalam transaksi): hanya sampai jumlah tersedia.
	 * @param array $lines produk_id => jumlah, $names produk_id => nama produk (pesan galat)
	 */
	public function reserve($tl_id, array $lines, array $names)
	{
		foreach ($lines as $produk_id => $qty){
			$row  = $this->lock($tl_id, $produk_id);
			$free = max(0, $row['on_hand'] - $row['reserved']);
			if ($qty > $free){
				throw new Domain_exception('Tersedia di Team Leader: '.$names[$produk_id].' tinggal '.$free.'. Kurangi jumlahnya.');
			}
			$this->_reserved($tl_id, $produk_id, $qty);
		}
	}

	/** Lepas pesanan surat BA (ditolak, dibatalkan, dikurangi). @param array $lines produk_id => jumlah */
	public function release($tl_id, array $lines)
	{
		foreach ($lines as $produk_id => $qty) if ($qty > 0) $this->_reserved($tl_id, $produk_id, -$qty);
	}

	protected function _reserved($tl_id, $produk_id, $delta)
	{
		$this->db->set('reserved', 'GREATEST(reserved + '.(int) $delta.', 0)', FALSE)->set('diperbarui_pada', date('Y-m-d H:i:s'))
			->where(array('user_id' => (int) $tl_id, 'produk_id' => (int) $produk_id))->update('tl_stocks');
	}

	/** Stok TL tersedia ≤ batas (hanya produk yang pernah dicatat untuk TL itu) — notifikasi PE. @return array tl_id => baris */
	public function low()
	{
		$rows = $this->db->select('t.user_id, u.nama_lengkap, t.produk_id, p.nama_produk, t.on_hand - t.reserved AS tersedia,
				t.diperbarui_pada', FALSE)
			->from('tl_stocks t')->join('users u', 'u.id = t.user_id')->join('products p', 'p.id = t.produk_id')
			->where(array('u.status_aktif' => 1, 'p.status_aktif' => 1))->where('t.on_hand - t.reserved <= p.batas_stok_tl', NULL, FALSE)
			->order_by('u.nama_lengkap, tersedia, p.nama_produk')->get()->result_array();
		$out = array();
		foreach ($rows as $r) $out[(int) $r['user_id']][] = $r;
		return $out;
	}

	protected function _item(array $r)
	{
		$item = array_merge($r, array('id' => (int) $r['id'], 'on_hand' => (int) $r['on_hand'], 'reserved' => (int) $r['reserved'],
			'min' => (int) $r['min'], 'tercatat' => $r['on_hand'] !== NULL));
		$item['available'] = $item['on_hand'] - $item['reserved'];
		return $item + array('status' => stock_status($item['available'], $item['min']));
	}

	/** @param array $c tl, produk, qty (stok sebenarnya), catatan. @return bool stok berubah */
	protected function _set(array $c, $user_id)
	{
		list($tl_id, $produk_id, $qty) = array($c['tl'], $c['produk'], $c['qty']);
		$row = $this->lock($tl_id, $produk_id);
		if ($qty < $row['reserved']){
			$msg = 'Stok tidak boleh kurang dari yang sedang dipesan BA ('.$row['reserved'].').';
			throw new Domain_exception($msg, array('jumlah['.$produk_id.']' => $msg));
		}
		$delta = $qty - $row['on_hand'];
		if ($delta === 0) return FALSE;
		$note = 'Stok sebenarnya '.$qty.', sistem '.$row['on_hand'].'. '.$c['catatan'];
		$this->record(array('user_id' => $tl_id, 'produk_id' => $produk_id, 'delta' => $delta, 'jenis' => self::ADJUST,
			'catatan' => $note, 'oleh' => $user_id));
		return TRUE;
	}
}
