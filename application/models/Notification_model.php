<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * @property Stock_model         $stock_model
 * @property Visit_model         $visit_model
 * @property Stock_request_model $stock_request_model
 */
class Notification_model extends MY_Model {

	const READ_RETENTION_DAYS = 60;

	/** @return array */
	public function for_user(array $user, array $perms)
	{
		$items = $this->items($user, $perms);
		$read  = $this->read_keys($user['id'], array_column($items, 'key'));
		return array_map(function ($item) use ($read) { return $item + array('read' => isset($read[$item['key']])); }, $items);
	}

	public function items(array $user, array $perms)
	{
		$can = function ($perm) use ($perms) { return in_array($perm, $perms, TRUE); };
		return array_merge($can('stok.view') ? $this->_stock_items($user) : array(), $this->_request_items($user, $perms));
	}

	protected function _stock_items(array $user)
	{
		$this->load->model(array('stock_model', 'visit_model'));
		$last  = $user['role'] === 'ba' ? $this->visit_model->active_store_id($user['id']) : 0; // BA: toko aktifnya
		$scope = $user['role'] === 'ba' ? ($last ? array($last) : array()) : NULL;
		return array_map(function ($s) {
			$empty = $s['stok'] <= 0;
			return array('key' => 'stock:'.$s['store_id'].':'.$s['produk_id'].':'.($empty ? 'habis' : 'menipis'), 'icon' => 'warning', 'color' => $empty ? 'text-red-500' : 'text-brand-peach-600',
				'url' => 'stok?jenis=Jual&toko='.$s['store_id'],
				'html' => '<b class="font-medium text-ink-900">'.html_escape($s['produk']).'</b> di '.html_escape($s['toko']).' '.($empty ? 'habis.' : 'tinggal '.(int) $s['stok'].' '.html_escape($s['satuan']).'.'));
		}, $this->stock_model->low_stock($scope, 3));
	}

	protected function _request_items(array $user, array $perms)
	{
		$this->load->model(array('stock_request_model', 'request_approval_model'));
		$steps = Request_approval_model::steps_for($perms);
		$items = $steps ? $this->_awaiting_approval_items($steps) : array();
		if ( ! in_array('permohonan.create', $perms, TRUE)) return $items;
		return array_merge($items, $this->_awaiting_receipt_items($user['id']), array_map(array($this, '_decision_item'), $this->stock_request_model->recent_decisions($user['id'])));
	}

	/** BA: surat yang sudah disetujui & kirimannya belum dicatat diterima */
	protected function _awaiting_receipt_items($ba_id)
	{
		$count = $this->stock_request_model->count_unreceived($ba_id);
		if ( ! $count) return array();
		return array(array('key' => 'permohonan-terima:'.$this->stock_request_model->max_unreceived_id($ba_id), 'icon' => 'bag', 'color' => 'text-accent',
			'url' => 'permohonan?status=Disetujui', 'html' => '<b class="font-medium text-ink-900">'.(int) $count.' surat</b> sudah disetujui — <b class="font-medium text-ink-900">catat penerimaan</b> saat kirimannya sampai.'));
	}

	protected function _awaiting_approval_items(array $steps)
	{
		$count = $this->stock_request_model->count_waiting($steps);
		if ( ! $count) return array();
		return array(array('key' => 'permohonan:'.$this->stock_request_model->max_waiting_id($steps), 'icon' => 'document', 'color' => 'text-accent',
			'url' => 'permohonan?status=aksi', 'html' => '<b class="font-medium text-ink-900">'.(int) $count.' surat permohonan</b> produk menunggu validasi Anda.'));
	}

	protected function _decision_item(array $r)
	{
		$approved = $r['status'] === 'Disetujui';
		$verdict  = $approved ? '<b class="font-medium text-brand-mint-800">disetujui</b>' : '<b class="font-medium text-red-700">ditolak</b>';
		return array('key' => 'permohonan:'.$r['id'].':'.$r['status'], 'icon' => $approved ? 'check-circle' : 'x-circle', 'color' => $approved ? 'text-brand-mint-600' : 'text-red-500',
			'url' => 'permohonan/lihat/'.$r['id'],
			'html' => 'Surat permohonan <b class="font-medium text-ink-900">'.html_escape($r['nomor']).'</b> '.$verdict
				.($r['pemutus'] ? ' oleh '.html_escape($r['pemutus']) : '').($approved ? '.' : ': '.html_escape($r['alasan_penolakan'])));
	}

	/** @return array */
	public function read_keys($user_id, array $keys)
	{
		if ( ! $keys) return array();
		$rows = $this->db->select('notif_key')->where('user_id', (int) $user_id)->where_in('notif_key', $keys)->get('notification_reads')->result_array();
		return array_fill_keys(array_column($rows, 'notif_key'), TRUE);
	}

	public function mark_read($user_id, array $keys)
	{
		$now = date('Y-m-d H:i:s');
		foreach (array_unique($keys) as $key){
			$this->_insert_ignore('notification_reads', array('user_id' => (int) $user_id, 'notif_key' => mb_substr($key, 0, 120), 'dibaca_pada' => $now));
		}
		$this->db->where('dibaca_pada <', date('Y-m-d H:i:s', strtotime('-'.self::READ_RETENTION_DAYS.' days')))->delete('notification_reads');
	}
}
