<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Notifikasi di topbar, dihitung saat halaman dibuka (tanpa tabel antrean). Tiap item punya kunci unik;
 * kunci yang sudah dibaca disimpan di notification_reads (60 hari), sehingga kejadian baru = kunci baru.
 * Kolom html dirakit aman di sini (teks data selalu di-escape).
 *
 * @property Stock_model         $stock_model
 * @property Visit_model         $visit_model
 * @property Stock_request_model $stock_request_model
 */
class Notification_model extends MY_Model {

	/** Catatan "sudah dibaca" lebih lama dari ini dihapus */
	const READ_RETENTION_DAYS = 60;

	/** @return array item notifikasi (key, icon, color, url, html, read) */
	public function for_user(array $user, array $perms)
	{
		$items = $this->items($user, $perms);
		$read  = $this->read_keys($user['id'], array_column($items, 'key'));
		return array_map(function ($item) use ($read) { return $item + array('read' => isset($read[$item['key']])); }, $items);
	}

	public function items(array $user, array $perms)
	{
		$can = function ($perm) use ($perms) { return in_array($perm, $perms, TRUE); };
		return array_merge(
			$can('stok.view') ? $this->_stock_items($user) : array(),
			$this->_request_items($user, $perms),
			$can('laporan.kunjungan') && $user['role'] !== 'ba' ? $this->_auto_close_items() : array()
		);
	}

	/** Produk jual menipis/habis — BA: hanya toko jadwalnya hari ini */
	protected function _stock_items(array $user)
	{
		$this->load->model(array('stock_model', 'visit_model'));
		$card  = $user['role'] === 'ba' ? $this->visit_model->today_card($user['id']) : NULL;
		$scope = $user['role'] === 'ba' ? ( ! empty($card['store_id']) ? array($card['store_id']) : array()) : NULL;
		return array_map(function ($s) {
			$empty = $s['stok'] <= 0;
			return array('key' => 'stock:'.$s['store_id'].':'.$s['produk_id'].':'.($empty ? 'habis' : 'menipis'), 'icon' => 'warning', 'color' => $empty ? 'text-red-500' : 'text-brand-peach-600',
				'url' => 'stok?jenis=Jual&toko='.$s['store_id'],
				'html' => '<b class="font-medium text-ink-900">'.html_escape($s['produk']).'</b> di '.html_escape($s['toko']).' '.($empty ? 'habis.' : 'tinggal '.(int) $s['stok'].' '.html_escape($s['satuan']).'.'));
		}, $this->stock_model->low_stock($scope, 3));
	}

	/** Surat permohonan: menunggu validasi pengguna, menunggu TTD toko (BA), dan keputusan atas surat BA */
	protected function _request_items(array $user, array $perms)
	{
		$this->load->model(array('stock_request_model', 'request_approval_model'));
		$steps = Request_approval_model::steps_for($perms);
		$items = $steps ? $this->_awaiting_approval_items($steps) : array();
		if ( ! in_array('permohonan.create', $perms, TRUE)) return $items;
		return array_merge($items, $this->_awaiting_store_items($user['id']), array_map(array($this, '_decision_item'), $this->stock_request_model->recent_decisions($user['id'])));
	}

	protected function _awaiting_approval_items(array $steps)
	{
		$count = $this->stock_request_model->count_waiting($steps);
		if ( ! $count) return array();
		return array(array('key' => 'permohonan:'.$this->stock_request_model->max_waiting_id($steps), 'icon' => 'document', 'color' => 'text-accent',
			'url' => 'permohonan?status=aksi', 'html' => '<b class="font-medium text-ink-900">'.(int) $count.' surat permohonan</b> produk menunggu validasi Anda.'));
	}

	/** BA: surat produk jual yang tinggal menunggu tanda tangan toko */
	protected function _awaiting_store_items($ba_id)
	{
		$count = $this->stock_request_model->count_waiting(array(), $ba_id);
		if ( ! $count) return array();
		return array(array('key' => 'permohonan-toko:'.$this->stock_request_model->max_waiting_id(array(), $ba_id), 'icon' => 'pencil', 'color' => 'text-accent',
			'url' => 'permohonan?status=aksi', 'html' => '<b class="font-medium text-ink-900">'.(int) $count.' surat</b> sudah disetujui & menunggu <b class="font-medium text-ink-900">tanda tangan toko</b>.'));
	}

	/** Kabar keputusan atas surat BA (kunci per surat & status) */
	protected function _decision_item(array $r)
	{
		$approved = $r['status'] === 'Disetujui';
		$verdict  = $approved ? '<b class="font-medium text-brand-mint-800">disetujui</b>' : '<b class="font-medium text-red-700">ditolak</b>';
		return array('key' => 'permohonan:'.$r['id'].':'.$r['status'], 'icon' => $approved ? 'check-circle' : 'x-circle', 'color' => $approved ? 'text-brand-mint-600' : 'text-red-500',
			'url' => 'permohonan/lihat/'.$r['id'],
			'html' => 'Surat permohonan <b class="font-medium text-ink-900">'.html_escape($r['nomor']).'</b> '.$verdict
				.($r['pemutus'] ? ' oleh '.html_escape($r['pemutus']) : '').($approved ? '.' : ': '.html_escape($r['alasan_penolakan'])));
	}

	/** Kunjungan kemarin yang ditutup otomatis (lupa check-out) */
	protected function _auto_close_items()
	{
		$this->load->model('visit_model');
		$yesterday = date('Y-m-d', strtotime('-1 day'));
		$count     = $this->visit_model->count_auto_closed($yesterday);
		if ( ! $count) return array();
		return array(array('key' => 'auto:'.$yesterday, 'icon' => 'refresh', 'color' => 'text-brand-peach-600', 'url' => 'riwayat/kunjungan?status=Ditutup+Otomatis',
			'html' => (int) $count.' kunjungan kemarin ditutup otomatis oleh sistem.'));
	}

	/** @return array kunci yang sudah dibaca => TRUE */
	public function read_keys($user_id, array $keys)
	{
		if ( ! $keys) return array();
		$rows = $this->db->select('notif_key')->where('user_id', (int) $user_id)->where_in('notif_key', $keys)->get('notification_reads')->result_array();
		return array_fill_keys(array_column($rows, 'notif_key'), TRUE);
	}

	public function mark_read($user_id, array $keys)
	{
		$now = date('Y-m-d H:i:s');
		foreach (array_unique($keys) as $key)
		{
			$this->_insert_ignore('notification_reads', array('user_id' => (int) $user_id, 'notif_key' => mb_substr($key, 0, 120), 'dibaca_pada' => $now));
		}
		$this->db->where('dibaca_pada <', date('Y-m-d H:i:s', strtotime('-'.self::READ_RETENTION_DAYS.' days')))->delete('notification_reads');
	}
}
