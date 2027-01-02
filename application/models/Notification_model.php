<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Notifikasi v2 di lonceng header: satu item per kejadian, langsung menuju halamannya, dikelompokkan
 * "Perlu tindakan" (aksi) & "Informasi" (info), terbaru di atas. Item ditandai dibaca saat dibuka
 * (Notifikasi::buka) atau lewat "Tandai semua dibaca" (Notifikasi::baca).
 *
 * Item: key (unik; ganti kunci = muncul lagi sebagai belum dibaca), group, waktu (DATETIME|NULL), icon, color, url, html,
 * unit (opsional, Work_unit — label unit bagi akun dua unit; tanpa unit = Retail).
 *
 * @property Stock_model               $stock_model
 * @property Visit_model               $visit_model
 * @property Stock_request_model       $stock_request_model
 * @property Notification_feed_model   $notification_feed_model
 * @property Tl_stock_model            $tl_stock_model
 */
class Notification_model extends MY_Model {

	const READ_RETENTION_DAYS = 60;
	const GROUPS = array('aksi' => 'Perlu tindakan', 'info' => 'Informasi');

	/** @return array item + read, urut: Perlu tindakan dulu, lalu terbaru di atas */
	public function for_user(array $user, array $perms)
	{
		$items = $this->items($user, $perms);
		$read  = $this->read_keys($user['id'], array_column($items, 'key'));
		$items = array_map(function ($item) use ($read) { return $item + array('read' => isset($read[$item['key']])); }, $items);
		usort($items, array(__CLASS__, 'compare'));
		return $items;
	}

	public static function compare(array $a, array $b)
	{
		if ($a['group'] !== $b['group']) return $a['group'] === 'aksi' ? -1 : 1;
		return strcmp((string) $b['waktu'], (string) $a['waktu']) ?: strcmp($a['key'], $b['key']);   // tanpa waktu (ringkasan) paling bawah
	}

	public function items(array $user, array $perms)
	{
		$this->load->model(array('stock_request_model', 'request_approval_model', 'notification_feed_model'));
		$can = function ($perm) use ($perms) { return in_array($perm, $perms, TRUE); };
		return array_merge($can('stok.view') ? $this->_stock_items($user) : array(), $this->_approver_items($perms),
			$can('permohonan.email') ? array_map(array($this, '_email_item'), $this->notification_feed_model->email_failures()) : array(),
			$can('permohonan.create') ? $this->_ba_items($user['id']) : array(), $can('akses.users') ? $this->_daily_run_items() : array(),
			$can('stok.verifikasi_selisih') ? $this->_selisih_items($user) : array(),
			$can('pdc.sync') ? $this->_jubelio_items() : array(), $can('pdc.live') ? $this->_live_items($user['id'], $can) : array(),
			$can('pdc.sales') ? array($this->_weekly_item()) : array(), $user['role'] === Role::PE ? $this->_tl_stock_items() : array(),
			$user['role'] === Role::TL ? $this->_shipment_items($user['id']) : array(),
			$can('stok_tl.manage') ? $this->_shipment_gap_items() : array());
	}

	/** @return array|NULL item milik pemakai dengan kunci ini (masih berlaku) */
	public function find(array $user, array $perms, $key)
	{
		foreach ($this->items($user, $perms) as $item){
			if ($item['key'] === $key) return $item;
		}
		return NULL;
	}

	protected function _stock_items(array $user)
	{
		$this->load->model(array('stock_model', 'visit_model'));
		$last  = $user['role'] === Role::BA ? $this->visit_model->active_store_id($user['id']) : 0; // BA: toko aktifnya
		$scope = $user['role'] === Role::BA ? ($last ? array($last) : array()) : NULL;
		return array_map(array($this, '_stock_item'), $this->stock_model->low_stock($scope, 3));
	}

	/** TL / MR / Admin: surat menunggu validasi, kiriman terlambat, masalah penerimaan */
	protected function _approver_items(array $perms)
	{
		$steps = Request_approval_model::steps_for($perms);
		if ( ! $steps) return array();
		$feed = $this->notification_feed_model;
		return array_merge($this->_approval_items($steps), array_map(array($this, '_stale_item'), $feed->stale()), array_map(array($this, '_problem_item'), $feed->receipt_problems()));
	}

	/** BA: catat penerimaan, keputusan surat, surat susulan, no. resi */
	protected function _ba_items($ba_id)
	{
		$feed = $this->notification_feed_model;
		return array_merge(array_map(array($this, '_receipt_item'), $feed->unreceived($ba_id)), array_map(array($this, '_decision_item'), $this->stock_request_model->recent_decisions($ba_id, Notification_feed_model::RECENT_DAYS, 5)),
			array_map(array($this, '_followup_item'), $feed->followups($ba_id)), array_map(array($this, '_resi_item'), $feed->resi($ba_id)));
	}

	protected function _approval_items(array $steps)
	{
		$rows  = $this->notification_feed_model->waiting($steps);
		$items = array_map(array($this, '_approval_item'), $rows);
		$more  = $rows ? $this->stock_request_model->count_waiting($steps) - count($rows) : 0;
		return $more > 0 ? array_merge($items, array($this->_more_item($more, max(array_column($rows, 'id'))))) : $items;
	}

	/** Stok Produk Jual / Sample menipis atau habis; sample habis = tidak bisa dibagikan di LogBook */
	protected function _stock_item(array $s)
	{
		$empty  = $s['stok'] <= 0;
		$sample = $s['jenis'] === 'Sample';
		return array('key' => 'stock:'.$s['store_id'].':'.$s['produk_id'].':'.($empty ? 'habis' : 'menipis'), 'group' => 'info', 'waktu' => $s['diperbarui_pada'],
			'icon' => 'warning', 'color' => $empty ? 'text-red-500' : 'text-brand-peach-600', 'url' => 'stok?jenis='.$s['jenis'].'&toko='.$s['store_id'],
			'html' => ($sample ? 'Sample ' : '').self::b($s['produk']).' di '.html_escape($s['toko']).' '.($empty ? 'habis' : 'tinggal '.(int) $s['stok'].' '.html_escape($s['satuan']))
				.($sample && $empty ? ' — belum bisa dibagikan, ajukan surat permohonan sample.' : '.'));
	}

	protected function _approval_item(array $r)
	{
		$daily = $r['jalur'] === 'tl' && $r['tahap'] === 'TL' ? ':'.date('Y-m-d') : '';   // pengingat harian TL, tanpa batal otomatis
		return array('key' => 'setuju:'.$r['id'].':'.$r['tahap'].$daily, 'group' => 'aksi', 'waktu' => $r['waktu'], 'icon' => 'document',
			'color' => 'text-accent', 'url' => 'permohonan/lihat/'.$r['id'],
			'html' => ($r['surat_asal_id'] ? 'Surat susulan ' : 'Surat ').self::b($r['nomor']).' dari '.html_escape($r['ba']).' · '.html_escape($r['nama_toko']).' menunggu validasi Anda.');
	}

	protected function _more_item($count, $max_id)
	{
		return array('key' => 'setuju-lagi:'.$count.':'.$max_id, 'group' => 'aksi', 'waktu' => NULL, 'icon' => 'document', 'color' => 'text-accent', 'url' => 'permohonan?status=aksi',
			'html' => self::b('+'.$count.' surat lain').' menunggu validasi Anda — buka daftar surat.');
	}

	/** BA: kiriman belum dicatat diterima; setelah 7 hari muncul lagi sebagai peringatan (kunci berganti) */
	protected function _receipt_item(array $r)
	{
		$days = self::days_since($r['diputuskan_pada']);
		if ($days >= Notification_feed_model::STALE_DAYS) return array('key' => 'terima-lama:'.$r['id'], 'icon' => 'warning', 'color' => 'text-brand-peach-600') + $this->_late($r, $days, 'catat penerimaan bila sudah sampai');
		return array('key' => 'terima:'.$r['id'], 'group' => 'aksi', 'waktu' => $r['diputuskan_pada'], 'icon' => 'bag', 'color' => 'text-accent', 'url' => 'permohonan/lihat/'.$r['id'],
			'html' => 'Surat '.self::b($r['nomor']).' disetujui — '.self::b('catat penerimaan').' saat kirimannya sampai di '.html_escape($r['nama_toko']).'.');
	}

	/** TL / MR / Admin: kiriman di wilayahnya belum diterima ≥ 7 hari */
	protected function _stale_item(array $r)
	{
		return array('key' => 'kirim-lama:'.$r['id'], 'icon' => 'warning', 'color' => 'text-brand-peach-600') + $this->_late($r, self::days_since($r['diputuskan_pada']), 'tindak lanjuti pengirimannya ('.html_escape($r['ba']).')');
	}

	protected function _late(array $r, $days, $todo)
	{
		return array('group' => 'aksi', 'waktu' => date('Y-m-d H:i:s', strtotime($r['diputuskan_pada'].' +'.Notification_feed_model::STALE_DAYS.' days')), 'url' => 'permohonan/lihat/'.$r['id'],
			'html' => 'Kiriman surat '.self::b($r['nomor']).' ke '.html_escape($r['nama_toko']).' '.self::b('belum diterima '.$days.' hari').' sejak disetujui — '.$todo.'.');
	}

	protected function _problem_item(array $r)
	{
		return array('key' => 'terima-masalah:'.$r['id'], 'group' => 'info', 'waktu' => $r['waktu'], 'icon' => 'warning', 'color' => 'text-red-500', 'url' => 'permohonan/lihat/'.$r['id'],
			'html' => 'Penerimaan surat '.self::b($r['nomor']).' di '.html_escape($r['nama_toko']).': '.self::b((int) $r['masalah'].' produk kurang / rusak').'.'
				.($r['susulan'] ? ' Surat susulan '.self::b($r['susulan']).' dibuat otomatis.' : ''));
	}

	protected function _decision_item(array $r)
	{
		$approved = $r['status'] === Stock_request_model::APPROVED;
		$verdict  = $approved ? '<b class="font-medium text-brand-mint-800">disetujui</b>' : '<b class="font-medium text-red-700">ditolak</b>';
		return array('key' => 'permohonan:'.$r['id'].':'.$r['status'], 'group' => 'info', 'waktu' => $r['waktu'], 'icon' => $approved ? 'check-circle' : 'x-circle', 'color' => $approved ? 'text-brand-mint-600' : 'text-red-500',
			'url' => 'permohonan/lihat/'.$r['id'],
			'html' => 'Surat permohonan '.self::b($r['nomor']).' '.$verdict.($r['pemutus'] ? ' oleh '.html_escape($r['pemutus']) : '').($approved ? '.' : ': '.html_escape($r['alasan_penolakan'])));
	}

	protected function _followup_item(array $r)
	{
		return array('key' => 'susulan:'.$r['id'], 'group' => 'info', 'waktu' => $r['waktu'], 'icon' => 'refresh', 'color' => 'text-accent', 'url' => 'permohonan/lihat/'.$r['id'],
			'html' => 'Surat susulan '.self::b($r['nomor']).' dibuat otomatis untuk produk yang kurang / rusak dari surat '.self::b($r['asal']).'.');
	}

	protected function _resi_item(array $r)
	{
		return array('key' => 'resi:'.$r['id'].':'.$r['no_resi'], 'group' => 'info', 'waktu' => $r['resi_diisi_pada'], 'icon' => 'map-pin', 'color' => 'text-accent', 'url' => 'permohonan/lihat/'.$r['id'],
			'html' => 'No. resi '.self::b($r['no_resi']).($r['ekspedisi'] ? ' ('.html_escape($r['ekspedisi']).')' : '').' untuk surat '.self::b($r['nomor']).' sudah diisi — lacak kirimannya.');
	}

	/** PE: stok sample / tester di TL tersedia ≤ batas (migrasi 124) — satu item per TL; kunci berganti bila daftar produknya berubah */
	protected function _tl_stock_items()
	{
		$this->load->model('tl_stock_model');
		$items = array();
		foreach ($this->tl_stock_model->low() as $tl_id => $rows){
			$name = function ($r) { return html_escape(nama_ringkas($r['nama_produk'])).' '.max(0, (int) $r['tersedia']); };
			$list = implode(', ', array_map($name, array_slice($rows, 0, 3))).(count($rows) > 3 ? ', …' : '.');
			$items[] = array('key' => 'stok-tl:'.$tl_id.':'.implode(',', array_column($rows, 'produk_id')), 'group' => 'info',
				'waktu' => max(array_column($rows, 'diperbarui_pada')), 'icon' => 'warning', 'color' => 'text-brand-peach-600',
				'url' => 'stok-tl?tl='.$tl_id,
				'html' => 'Stok TL '.self::b($rows[0]['nama_lengkap']).': '.count($rows).' produk menipis — '.$list);
		}
		return $items;
	}

	/** TL: kiriman PE yang menunggu dikonfirmasi (migrasi 125) */
	protected function _shipment_items($tl_id)
	{
		$this->load->model('tl_shipment_model');
		return array_map(function ($r) {
			$what = ': '.$r['produk'].' produk, '.angka($r['pcs']).' pcs — konfirmasi saat barang sampai.';
			return array('key' => 'kiriman-tl:'.$r['id'], 'group' => 'aksi', 'waktu' => $r['dikirim_pada'], 'icon' => 'truck',
				'color' => 'text-accent', 'url' => 'stok-tl/kiriman/lihat/'.$r['id'],
				'html' => 'Kiriman '.self::b(Tl_shipment_model::number($r['id'])).' dari '.html_escape($r['nama_pengirim'] ?: 'PE').$what);
		}, $this->tl_shipment_model->waiting($tl_id));
	}

	/** Admin: selisih kurang / rusak kiriman TL yang menunggu keputusan (kunci ikut produknya) */
	protected function _shipment_gap_items()
	{
		$this->load->model('tl_shipment_model');
		return array_map(function ($r) {
			$what = ' di TL '.html_escape($r['nama_tl']).': '.(int) $r['selisih'].' produk kurang / rusak — putuskan.';
			return array('key' => 'selisih-tl:'.$r['id'].':'.$r['selisih_ids'], 'group' => 'aksi', 'waktu' => $r['diterima_pada'],
				'icon' => 'warning', 'color' => 'text-brand-peach-600', 'url' => 'stok-tl/kiriman/lihat/'.$r['id'],
				'html' => 'Selisih kiriman '.self::b(Tl_shipment_model::number($r['id'])).$what);
		}, $this->tl_shipment_model->with_pending_gap());
	}

	/** Selisih stok opname BA yang menunggu cek fisik (TL; kota tanpa TL: MR) — migrasi 067 */
	protected function _selisih_items(array $user)
	{
		$this->load->model('stock_discrepancy_model');
		$m      = $this->stock_discrepancy_model;
		$cities = $m->cities_for($user);
		$rows   = $m->pending(Notification_feed_model::LIMIT, $cities);
		$items  = array_map(array($this, '_selisih_item'), $rows);
		$more   = $rows ? $m->count_pending($cities) - count($rows) : 0;
		if ($more <= 0) return $items;
		$key = 'selisih-lagi:'.$more.':'.max(array_column($rows, 'id'));
		return array_merge($items, array(array('key' => $key, 'group' => 'aksi', 'waktu' => NULL, 'icon' => 'warning',
			'color' => 'text-brand-peach-600', 'url' => 'stok/selisih',
			'html' => self::b('+'.$more.' selisih stok lain').' menunggu cek fisik.')));
	}

	protected function _selisih_item(array $d)
	{
		$what = self::b(nama_ringkas($d['nama_produk']).' kurang '.(int) $d['jumlah'].' '.$d['satuan']);
		$why  = strtolower(Stock_discrepancy_model::ALASAN[$d['alasan']]);
		return array('key' => 'selisih:'.$d['id'], 'group' => 'aksi', 'waktu' => $d['dibuat_pada'], 'icon' => 'warning',
			'color' => 'text-brand-peach-600', 'url' => 'stok/selisih',
			'html' => 'Stok opname '.html_escape($d['ba']).': '.$what.' di '.html_escape($d['nama_toko']).' ('.$why.') — cek fisiknya.');
	}

	protected function _email_item(array $e)
	{
		return array('key' => 'email-gagal:'.$e['id'], 'group' => 'aksi', 'waktu' => $e['waktu'], 'icon' => 'send', 'color' => 'text-red-500', 'url' => 'permohonan/lihat/'.$e['request_id'],
			'html' => 'Email surat '.self::b($e['nomor']).' ke '.($e['jalur'] === 'jual' ? 'distributor' : 'pabrik / gudang').' '.self::b('gagal terkirim').' — kirim ulang dari halaman surat.');
	}

	/** Admin: Cron harian (tutup kunjungan TL, cek stok; kelak sinkron API absen) belum pernah / lama tidak berjalan */
	protected function _daily_run_items()
	{
		$this->load->model('setting_model');
		if ( ! $this->setting_model->daily_run_late()) return array();
		$last = $this->setting_model->last_daily_run();
		$html = $last ? 'Tugas harian '.self::b('terakhir berjalan '.waktu_lalu($last)).' — cek Cron harian di server.'
			: 'Tugas harian '.self::b('belum pernah berjalan').' — pasang Cron harian (tutup kunjungan TL yang lupa check-out & cek stok).';
		return array(array('key' => 'cron:'.($last ?: 'belum'), 'group' => 'aksi', 'waktu' => $last, 'icon' => 'clock',
			'color' => 'text-red-500', 'url' => 'pengaturan/kesehatan', 'html' => $html));
	}

	/** Admin & Admin PDC (pdc.sync): sinkron Jubelio bermasalah (sekali per masalah: kunci = sukses terakhir) atau baru pulih */
	protected function _jubelio_items()
	{
		$url = Work_unit::HOME[Work_unit::PDC];
		$this->load->model('jubelio_sync_model');
		$h = $this->jubelio_sync_model->health();
		if ( ! $h['pantau'] || ($h['ok'] && ! $h['pulih'])) return array();
		if ($h['ok']) return array(array('key' => 'jubelio-pulih:'.$h['pulih']['id'], 'group' => 'info', 'waktu' => $h['pulih']['selesai'],
			'icon' => 'check-circle', 'color' => 'text-brand-mint-600', 'url' => $url, 'unit' => Work_unit::PDC,
			'html' => 'Sinkron Jubelio '.self::b('kembali berjalan').' — order POS yang tertinggal ikut disusul.'));
		$why = $h['gagal'] >= Jubelio_sync_model::FAIL_STREAK ? self::b('gagal '.$h['gagal'].' kali berturut-turut')
			: ($h['sejak'] ? self::b('terakhir berhasil '.waktu_lalu($h['sejak'])) : self::b('belum pernah berhasil'));
		return array(array('key' => 'jubelio:'.($h['sejak'] ?: 'belum'), 'group' => 'aksi', 'waktu' => $h['terakhir']['selesai'],
			'icon' => 'refresh', 'color' => 'text-red-500', 'url' => $url, 'unit' => Work_unit::PDC,
			'html' => 'Sinkron Jubelio '.$why.' — order POS baru belum masuk. Lihat pesan galat di kartu Jubelio.'));
	}

	/** Live selling (086): Supervisor — bulan BA lain menunggu verifikasi (akun pantau tidak); BA — keputusan atas bulannya (14 hari) */
	protected function _live_items($user_id, callable $can)
	{
		$this->load->model('pdc_live_review_model');
		$verify  = $can('pdc.live_verify') && ! $can('akses.pantau');
		$waiting = $verify ? array_filter($this->pdc_live_review_model->waiting(), function ($r) use ($user_id) {
			return (int) $r['user_id'] !== (int) $user_id;
		}) : array();
		return array_merge(array_map(array($this, '_live_waiting_item'), array_values($waiting)),
			array_map(array($this, '_live_decision_item'), $this->pdc_live_review_model->decisions($user_id, 14)));
	}

	protected function _live_waiting_item(array $r)
	{
		return array('key' => 'live-ajukan:'.$r['user_id'].':'.$r['bulan'].':'.$r['pada'], 'group' => 'aksi', 'waktu' => $r['pada'],
			'icon' => 'play', 'color' => 'text-accent', 'unit' => Work_unit::PDC,
			'url' => 'pdc/live?'.http_build_query(array('ba' => $r['user_id'], 'bulan' => $r['bulan'])),
			'html' => 'Live selling '.self::b($r['nama_lengkap']).' '.html_escape(tanggal_indo($r['bulan'].'-01', 'bulan'))
				.' '.self::b('menunggu verifikasi').' Anda.');
	}

	protected function _live_decision_item(array $r)
	{
		$verdict = array('setujui' => 'disetujui', 'kembalikan' => 'dikembalikan', 'buka' => 'dibuka kuncinya');
		return array('key' => 'live-review:'.$r['id'], 'group' => $r['aksi'] === 'setujui' ? 'info' : 'aksi', 'waktu' => $r['pada'],
			'icon' => $r['aksi'] === 'setujui' ? 'check-circle' : 'warning', 'unit' => Work_unit::PDC,
			'color' => $r['aksi'] === 'setujui' ? 'text-brand-mint-600' : 'text-brand-peach-600', 'url' => 'pdc/live?bulan='.$r['bulan'],
			'html' => 'Live selling '.html_escape(tanggal_indo($r['bulan'].'-01', 'bulan')).' '.self::b($verdict[$r['aksi']])
				.($r['pelaku'] ? ' oleh '.html_escape($r['pelaku']) : '').($r['catatan'] ? ': '.html_escape($r['catatan']) : '.'));
	}

	/**
	 * Ringkasan mingguan PDC (Analitik tahap H, pdc.sales): minggu yang baru lewat; kunci berganti tiap Senin = muncul lagi sebagai
	 * belum dibaca. Satu query omzet (Pdc_weekly_summary_model::omzet_pair).
	 */
	protected function _weekly_item()
	{
		$this->load->model('pdc_weekly_summary_model');
		$monday = Pdc_weekly_summary_model::pick(NULL, date('Y-m-d'));
		list($now, $before) = $this->pdc_weekly_summary_model->omzet_pair($monday);
		$d   = $before > 0 ? (int) round(($now - $before) / $before * 100) : NULL;
		$how = $d === NULL ? '' : ($d === 0 ? ', sama dengan minggu sebelumnya'
			: ', '.($d > 0 ? 'naik ' : 'turun ').abs($d).'% dari minggu sebelumnya');
		return array('key' => 'pdc-mingguan:'.$monday, 'group' => 'info',
			'waktu' => Pdc_weekly_summary_model::add_days($monday, 7).' 00:00:00',
			'icon' => 'chart', 'color' => 'text-accent', 'url' => 'pdc/ringkasan?minggu='.$monday, 'unit' => Work_unit::PDC,
			'html' => 'Ringkasan minggu lalu ('.html_escape(rentang_tanggal($monday, Pdc_weekly_summary_model::add_days($monday, 6)))
				.') sudah siap: omzet '.self::b(rupiah_singkat($now)).html_escape($how).'.');
	}

	public static function b($text)
	{
		return '<b class="font-medium text-ink-900">'.html_escape($text).'</b>';
	}

	public static function days_since($datetime)
	{
		return (int) floor((time() - strtotime($datetime)) / 86400);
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
