<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Edit LogBook oleh Admin (izin logbook.edit, migrasi 105). Semua isian LogBook bisa diperbaiki; dalam satu transaksi:
 * - tanggal / BA / toko → LogBook pindah ke hari kerja BA × toko × tanggal itu (dibuat bila belum ada, seperti Visit_model::open_day);
 *   hari kerja lama yang jadi kosong dihapus
 * - produk dibeli & sample → selisih dicatat di buku stok (sumber LogBook, catatan "Koreksi LogBook #id") — toko ganti = stok
 *   dikembalikan ke toko lama & dikurangi di toko baru; stok kurang ditolak seperti saat BA menyimpan; harga produk dibeli yang
 *   sudah ada tetap harga lama
 * - nomor HP → customer pemilik nomor itu, atau customer baru (profil disalin dari customer lama); hitungan kunjungan & total
 *   belanja dikoreksi, penanda customer pertama dihitung ulang (tanggal terakhir datang customer lama tidak dihitung mundur)
 * - follow up WA dari isian LogBook ini diperbarui / dibatalkan selama masih direncanakan
 * - riwayat perubahan (logbook_edits): alasan, daftar isian yang berubah, salinan data sebelum diubah
 *
 * @property Customer_model        $customer_model
 * @property Master_model          $master_model
 * @property Stock_ledger_model    $stock_ledger_model
 * @property Retail_followup_model $retail_followup_model
 * @property Area_model            $area_model
 */
class Logbook_edit_model extends MY_Model {

	const REASON_MAX = 500;
	/** Isian yang dibandingkan untuk riwayat → label */
	const FIELDS = array(
		'tanggal' => 'Tanggal', 'jam_kunjungan' => 'Jam', 'ba' => 'Beauty Advisor', 'toko' => 'Toko', 'no_hp' => 'Nomor HP',
		'nama_customer' => 'Nama customer', 'alamat' => 'Detail alamat', 'kecamatan' => 'Kecamatan', 'kebutuhan_kulit' => 'Kebutuhan kulit',
		'kebutuhan_lain' => 'Kebutuhan lain', 'topik_edukasi' => 'Topik edukasi', 'produk' => 'Produk',
		'tanggal_follow_up' => 'Tanggal follow-up', 'catatan_follow_up' => 'Catatan follow-up', 'foto' => 'Foto',
	);

	public function __construct()
	{
		parent::__construct();
		$this->load->model(array('customer_model', 'master_model', 'stock_ledger_model', 'retail_followup_model', 'area_model'));
		$this->load->model('logbook_model');
	}

	/** @return array|NULL LogBook + hari kerja (ba_id, store_id) + item + kode wilayah, untuk form edit */
	public function find($id)
	{
		$this->db->select('l.*, v.ba_id, v.store_id, u.nama_lengkap AS ba_nama, s.nama_toko, c.kode AS kode_customer')
			->from('logbooks l')->join('visits v', 'v.id = l.visit_id')->join('users u', 'u.id = v.ba_id')
			->join('stores s', 's.id = v.store_id')->join('customers c', 'c.id = l.customer_id')
			->where('l.id', (int) $id);
		$row = $this->where_store('v.store_id')->get()->row_array();   // Admin kota: hanya LogBook di wilayahnya
		if ( ! $row) return NULL;
		$area = $row['kecamatan_kode'] ? $this->area_model->district($row['kecamatan_kode']) : NULL;
		$fu   = $this->db->select('status')->get_where('retail_followups', array('asal_logbook_id' => (int) $id))->row('status');
		return $row + array('items' => $this->_items($id), 'area' => $area, 'status_follow_up' => $fu);
	}

	protected function _items($id)
	{
		return $this->db->select('li.produk_id, li.jenis_item, li.jumlah, li.harga_satuan, p.kode_barang, p.nama_produk, p.satuan')
			->from('logbook_items li')->join('products p', 'p.id = li.produk_id')->where('li.logbook_id', (int) $id)
			->order_by('li.id')->get()->result_array();
	}

	/** @return array riwayat perubahan, terbaru dulu: diubah_pada, pengubah, alasan, perubahan ([isian, sebelum, sesudah]) */
	public function history($id)
	{
		$rows = $this->db->select('e.diubah_pada, e.alasan, e.perubahan, u.nama_lengkap AS pengubah')->from('logbook_edits e')
			->join('users u', 'u.id = e.diubah_oleh')->where('e.logbook_id', (int) $id)->order_by('e.id', 'DESC')->get()->result_array();
		return array_map(function ($r) { return array('perubahan' => json_decode($r['perubahan'], TRUE) ?: array()) + $r; }, $rows);
	}

	/**
	 * @param array $in tanggal, jam_kunjungan, ba_id, store_id, no_hp, nama_customer, alamat, kecamatan_kode, kebutuhan, kebutuhan_lain,
	 *                  topik_edukasi, items, tanggal_follow_up, catatan_follow_up, foto (path baru / lama / NULL), alasan
	 * @return array id, perubahan (jumlah isian berubah), foto_lama (path yang perlu dihapus setelah tersimpan | NULL)
	 */
	public function update($id, array $in, $admin_id)
	{
		$failed = 'Gagal menyimpan perubahan LogBook. Silakan coba lagi.';
		return $this->_transaction(function () use ($id, $in, $admin_id) { return $this->_apply($id, $in, (int) $admin_id); }, $failed);
	}

	protected function _apply($id, array $in, $admin_id)
	{
		$old   = $this->_lock($id);
		$visit = $this->_visit($old, $in);
		$lines = $this->_lines(is_array($in['items']) ? $in['items'] : array(), $old['items']);
		$this->_restock($old, $visit, $lines, $admin_id);
		$row = $this->_row($in, $visit, $this->_customer($old, $in), $lines, $admin_id);
		$this->db->where('id', (int) $old['id'])->update('logbooks', $row);
		$this->_replace_items($old['id'], $lines['items']);
		$this->_after_save($old, $visit, $lines, $row);
		$changed = $this->_audit($old, $this->find($old['id']), $in['alasan'], $admin_id);
		$dropped = $old['foto'] && $old['foto'] !== $row['foto'] ? $old['foto'] : NULL;
		return array('id' => (int) $old['id'], 'perubahan' => $changed, 'foto_lama' => $dropped);
	}

	/** Efek samping setelah baris & item tersimpan: tester, hitungan customer, penanda pertama, follow up, hari kerja kosong */
	protected function _after_save(array $old, array $visit, array $lines, array $row)
	{
		$this->_check_testers($old, $visit, $lines);
		$this->customer_model->undo_logbook_activity($old['customer_id'], $old['store_id'], $old['nilai']);
		$this->customer_model->record_activity($row['customer_id'], array('via' => 'LogBook', 'tanggal' => $row['tanggal'],
			'store_id' => (int) $visit['store_id'], 'kota_id' => NULL, 'ba_id' => (int) $visit['ba_id'], 'nilai' => $row['nilai']));
		if ((int) $old['customer_id'] !== (int) $row['customer_id']) $this->_refresh_first(array($old['customer_id'], $row['customer_id']));
		$this->_follow_up($old, $visit, $row);
		if ((int) $old['visit_id'] !== (int) $visit['id']){
			$this->db->query('DELETE v FROM visits v WHERE v.id = ? AND NOT EXISTS (SELECT 1 FROM logbooks l WHERE l.visit_id = v.id)',
				array((int) $old['visit_id']));
		}
	}

	protected function _lock($id)
	{
		$this->db->select('id')->where('id', (int) $id);
		$old = $this->_get_for_update('logbooks') ? $this->find($id) : NULL;
		if ( ! $old) throw new Domain_exception('LogBook tidak ditemukan — mungkin sudah dihapus.', array(), array(), 404);
		return $old;
	}

	/** Hari kerja tujuan; BA harus berperan BA, toko harus toko Retail aktif (toko lama tetap boleh walau kini nonaktif) */
	protected function _visit(array $old, array $in)
	{
		$this->db->select('u.id')->from('users u')->join('roles r', 'r.id = u.role_id')
			->where(array('u.id' => (int) $in['ba_id'], 'r.kode' => Role::BA));
		$ba = $this->where_ba('u.id')->get()->row_array();
		if ( ! $ba) throw new Domain_exception('Pilih Beauty Advisor.', array('ba_id' => 'Pilih Beauty Advisor yang valid.'));
		$same = (int) $in['store_id'] === (int) $old['store_id'];
		if ( ! $same && ! $this->master_model->active_store($in['store_id'])){
			throw new Domain_exception('Pilih toko Retail yang aktif.', array('store_id' => 'Pilih toko Retail yang aktif.'));
		}
		$key = array('ba_id' => (int) $in['ba_id'], 'store_id' => (int) $in['store_id'], 'tanggal' => $in['tanggal']);
		$this->_insert_ignore('visits', $key);
		return $this->db->get_where('visits', $key)->row_array();
	}

	/** @return array items (baris logbook_items), deduct (produk_id => jumlah dibeli + sample), testers (produk_id => TRUE) */
	protected function _lines(array $items, array $old_items)
	{
		$products = $this->master_model->products();
		$old      = array();
		foreach ($old_items as $it) $old[$it['jenis_item'].':'.$it['produk_id']] = $it['harga_satuan'];
		$lines = array('items' => array(), 'deduct' => array(), 'testers' => array());
		foreach ($items as $item){
			$line = is_array($item) ? $this->_line($item, $products, $old) : NULL;
			if ( ! $line || ($line['jenis_item'] === 'Tester' && isset($lines['testers'][$line['produk_id']]))) continue;
			$lines = $this->_add_line($lines, $line);
		}
		if ( ! $lines['items']) throw new Domain_exception('Tambahkan minimal satu produk (tester, sample, atau produk dibeli).');
		return $lines;
	}

	protected function _add_line(array $lines, array $line)
	{
		$lines['items'][] = $line;
		$id = $line['produk_id'];
		if ($line['jenis_item'] === 'Tester') $lines['testers'][$id] = TRUE;
		if (in_array($line['jenis_item'], Logbook_model::STOCKED_ITEMS, TRUE)){
			$lines['deduct'][$id] = (isset($lines['deduct'][$id]) ? $lines['deduct'][$id] : 0) + $line['jumlah'];
		}
		return $lines;
	}

	/** Produk lama boleh tetap walau kini nonaktif; harga produk dibeli yang sudah ada tetap harga saat dicatat */
	protected function _line(array $item, array $products, array $old)
	{
		$id   = (int) (isset($item['produk_id']) ? $item['produk_id'] : 0);
		$type = isset($item['jenis_item']) ? (string) $item['jenis_item'] : '';
		$qty  = (int) (isset($item['jumlah']) ? $item['jumlah'] : 0);
		if ( ! $id) return NULL;
		$p     = isset($products[$id]) ? $products[$id] : NULL;
		$known = array_key_exists($type.':'.$id, $old);
		if ( ! $p || ( ! $p['status_aktif'] && ! $known) || ! Logbook_model::valid_item($p, $type, $qty)){
			throw new Domain_exception('Data produk tidak valid. Muat ulang halaman lalu coba lagi.');
		}
		$price = $type === 'Purchase' ? ($known && $old[$type.':'.$id] !== NULL ? $old[$type.':'.$id] : $p['harga']) : NULL;
		return array('produk_id' => $id, 'jenis_item' => $type, 'jumlah' => $type === 'Tester' ? NULL : $qty, 'harga_satuan' => $price);
	}

	/** Selisih stok per toko × produk: jumlah lama dikembalikan, jumlah baru dikurangi (dicatat bersih per produk) */
	protected function _restock(array $old, array $visit, array $lines, $admin_id)
	{
		$delta = array();
		foreach ($old['items'] as $it){
			if ( ! in_array($it['jenis_item'], Logbook_model::STOCKED_ITEMS, TRUE)) continue;
			$k = $old['store_id'].':'.$it['produk_id'];
			$delta[$k] = (isset($delta[$k]) ? $delta[$k] : 0) - (int) $it['jumlah'];
		}
		foreach ($lines['deduct'] as $produk_id => $qty){
			$k = $visit['store_id'].':'.$produk_id;
			$delta[$k] = (isset($delta[$k]) ? $delta[$k] : 0) + $qty;
		}
		ksort($delta);   // urutan kunci tetap → tidak saling tunggu dengan transaksi stok lain
		foreach (array_filter($delta) as $key => $qty) $this->_move($key, $qty, $old['id'], $admin_id);
	}

	protected function _move($key, $qty, $logbook_id, $admin_id)
	{
		list($store_id, $produk_id) = array_map('intval', explode(':', $key));
		$stock = $this->stock_ledger_model->lock($store_id, $produk_id);
		if ($qty > 0 && $stock < $qty) $this->_short($produk_id, $stock);
		$this->stock_ledger_model->record(array('store_id' => $store_id, 'produk_id' => $produk_id, 'delta' => -$qty, 'sumber' => 'LogBook',
			'user_id' => $admin_id, 'referensi_id' => (int) $logbook_id, 'catatan' => 'Koreksi LogBook #'.(int) $logbook_id.' oleh Admin'));
	}

	protected function _short($produk_id, $stock)
	{
		$p   = $this->db->select('nama_produk, satuan')->get_where('products', array('id' => (int) $produk_id))->row_array();
		$msg = $stock <= 0 ? 'Stok '.$p['nama_produk'].' di toko ini habis.'
			: 'Stok '.$p['nama_produk'].' di toko ini hanya cukup untuk tambahan '.$stock.' '.$p['satuan'].'.';
		throw new Domain_exception($msg.' Kurangi jumlahnya atau tambah stok toko dulu.');
	}

	/** Nomor HP sama → customer yang sama; nomor lain → customer pemilik nomor itu, atau customer baru (profil disalin dari yang lama) */
	protected function _customer(array $old, array $in)
	{
		$hp = normalize_hp($in['no_hp']);
		if ($hp === $old['no_hp']) return (int) $old['customer_id'];
		$found = $this->customer_model->basic($hp);
		if ($found) return $found['id'];
		$from = $this->db->select('gender, tanggal_lahir, tipe_kulit, skincare_sebelumnya')
			->get_where('customers', array('id' => (int) $old['customer_id']))->row_array();
		$this->db->insert('customers', $from + $this->_place($in) + array('nama_customer' => nama_besar($in['nama_customer']),
			'no_hp' => $hp, 'dibuat_pada' => date('Y-m-d H:i:s')));
		return (int) $this->db->insert_id();
	}

	/** alamat, kecamatan_kode, kebutuhan_kulit, kebutuhan_lain — kolom yang sama di LogBook & customer */
	protected function _place(array $in)
	{
		$p = Customer_model::profile($in + array('gender' => NULL, 'kecamatan_kode' => ''));
		$p['kecamatan_kode'] = $p['kecamatan_kode'] !== '' ? $p['kecamatan_kode'] : NULL;
		return array_intersect_key($p, array_flip(array('alamat', 'kecamatan_kode', 'kebutuhan_kulit', 'kebutuhan_lain')));
	}

	protected function _row(array $in, array $visit, $customer_id, array $lines, $admin_id)
	{
		$follow = ! empty($in['tanggal_follow_up']) ? $in['tanggal_follow_up'] : NULL;
		$note   = $follow ? trim((string) $in['catatan_follow_up']) : '';
		return Logbook_model::summary($lines['items']) + $this->_place($in) + array(
			'visit_id' => (int) $visit['id'], 'tanggal' => $visit['tanggal'], 'customer_id' => (int) $customer_id,
			'nama_customer' => nama_besar($in['nama_customer']), 'no_hp' => normalize_hp($in['no_hp']),
			'jam_kunjungan' => $in['jam_kunjungan'], 'topik_edukasi' => trim((string) $in['topik_edukasi']),
			'tanggal_follow_up' => $follow, 'catatan_follow_up' => $note !== '' ? $note : NULL, 'foto' => $in['foto'] ?: NULL,
			'diubah_pada' => date('Y-m-d H:i:s'), 'diubah_oleh' => $admin_id,
		);
	}

	protected function _replace_items($id, array $items)
	{
		$this->db->where('logbook_id', (int) $id)->delete('logbook_items');
		$rows = array_map(function ($it) use ($id) { return $it + array('logbook_id' => (int) $id); }, $items);
		$this->db->insert_batch('logbook_items', $rows);
	}

	/** Tester yang baru dicobakan di toko itu tidak boleh berstatus habis (tester yang sudah tercatat sebelumnya dibiarkan) */
	protected function _check_testers(array $old, array $visit, array $lines)
	{
		$had = array();
		foreach ($old['items'] as $it){
			if ($it['jenis_item'] === 'Tester' && (int) $old['store_id'] === (int) $visit['store_id']) $had[] = (int) $it['produk_id'];
		}
		$new = array_diff(array_keys($lines['testers']), $had);
		if ( ! $new) return;
		$empty = $this->db->select('p.nama_produk')->from('tester_conditions t')->join('products p', 'p.id = t.produk_id')
			->where(array('t.store_id' => (int) $visit['store_id'], 't.isi' => 'Habis'))->where_in('t.produk_id', $new)->get()->row_array();
		if ($empty) throw new Domain_exception('Tester '.$empty['nama_produk'].' tercatat habis di toko ini, jadi tidak bisa dicobakan.');
	}

	/** Penanda "customer pertama" (KPI Data konsumen) = LogBook pertama customer itu */
	protected function _refresh_first(array $customer_ids)
	{
		foreach (array_unique(array_map('intval', $customer_ids)) as $cid){
			$first = (int) $this->db->select_min('id')->where('customer_id', $cid)->get('logbooks')->row('id');
			$this->db->set('pertama', 'id = '.$first, FALSE)->where('customer_id', $cid)->update('logbooks');
		}
	}

	/** Follow up WA dari isian LogBook ini: diperbarui / dibatalkan selama masih direncanakan; belum ada + tanggal diisi → dibuat */
	protected function _follow_up(array $old, array $visit, array $row)
	{
		$fu = $this->retail_followup_model;
		$f  = $this->db->get_where('retail_followups', array('asal_logbook_id' => (int) $old['id']))->row_array();
		if ( ! $f) return $fu->plan_from_logbook($visit, $row['customer_id'], $old['id'], $row);
		if ($f['status'] !== 'direncanakan') return NULL;
		$drop = ! $row['tanggal_follow_up'] || $fu->do_not_contact($row['customer_id']);
		if ($drop) return $fu->cancel_planned($f['id'], $row['diubah_oleh']);
		$fu->update($f['id'], array('tanggal_rencana' => $row['tanggal_follow_up'], 'catatan' => $row['catatan_follow_up'],
			'produk' => $fu->logbook_items($old['id'])['produk'], 'customer_id' => (int) $row['customer_id'],
			'ba_id' => (int) $visit['ba_id'], 'store_id' => (int) $visit['store_id'], 'logbook_id' => (int) $old['id']));
	}

	/** @return int jumlah isian yang berubah; tanpa perubahan → ditolak (transaksi dibatalkan) */
	protected function _audit(array $old, array $new, $reason, $admin_id)
	{
		$changes = $this->_diff($this->_view($old), $this->_view($new));
		if ( ! $changes) throw new Domain_exception('Tidak ada isian yang berubah.');
		$this->db->insert('logbook_edits', array('logbook_id' => (int) $old['id'], 'diubah_oleh' => $admin_id,
			'diubah_pada' => date('Y-m-d H:i:s'), 'alasan' => mb_substr(trim((string) $reason), 0, self::REASON_MAX),
			'perubahan' => json_encode($changes, JSON_UNESCAPED_UNICODE),
			'sebelum' => json_encode(array_diff_key($old, array('area' => 1)), JSON_UNESCAPED_UNICODE)));
		return count($changes);
	}

	/** Isian LogBook sebagai teks yang dibandingkan & ditampilkan di riwayat */
	protected function _view(array $lb)
	{
		$kec = $lb['area'] ? Area_model::label($lb['area']['kecamatan'], $lb['area']['kabupaten'], $lb['area']['provinsi']) : '';
		return array('tanggal' => tanggal_indo($lb['tanggal']), 'jam_kunjungan' => substr($lb['jam_kunjungan'], 0, 5),
			'ba' => $lb['ba_nama'], 'toko' => $lb['nama_toko'], 'no_hp' => format_hp($lb['no_hp']), 'nama_customer' => $lb['nama_customer'],
			'alamat' => (string) $lb['alamat'], 'kecamatan' => $kec,
			'kebutuhan_kulit' => str_replace(',', ', ', (string) $lb['kebutuhan_kulit']),
			'kebutuhan_lain' => (string) $lb['kebutuhan_lain'], 'topik_edukasi' => (string) $lb['topik_edukasi'],
			'produk' => implode('; ', array_map(array($this, '_item_text'), $lb['items'])),
			'tanggal_follow_up' => $lb['tanggal_follow_up'] ? tanggal_indo($lb['tanggal_follow_up']) : '',
			'catatan_follow_up' => (string) $lb['catatan_follow_up'], 'foto' => (string) $lb['foto']);
	}

	protected function _item_text(array $it)
	{
		$type = array('Purchase' => 'Dibeli', 'Sample' => 'Sample', 'Tester' => 'Tester');
		$qty  = $it['jenis_item'] === 'Tester' ? '' : ' × '.(int) $it['jumlah'];
		return $type[$it['jenis_item']].' '.$it['nama_produk'].$qty;
	}

	protected function _diff(array $a, array $b)
	{
		$out = array();
		foreach (self::FIELDS as $key => $label){
			if ($a[$key] === $b[$key]) continue;
			$out[] = $key === 'foto'
				? array($label, $a[$key] === '' ? 'Tidak ada' : 'Foto lama', $b[$key] === '' ? 'Dihapus' : 'Foto baru')
				: array($label, $a[$key] === '' ? '—' : $a[$key], $b[$key] === '' ? '—' : $b[$key]);
		}
		return $out;
	}
}
