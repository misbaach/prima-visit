<?php

defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH.'libraries/Jubelio_map.php';

/**
 * Sinkron penjualan POS Primaderma Center dari Jubelio (migrasi 069, docs/RANCANGAN-PDC.md §4) — Cron per jam
 * (`php index.php cron jubelio`) dan tombol "Sinkron Jubelio sekarang" (izin pdc.sync). Hanya-baca ke Jubelio.
 * Tiap sinkron: (1) order baru & yang berubah sejak sinkron sukses terakhir, paling sedikit 31 hari ke belakang (order POS baru
 * masuk daftar "selesai" 1–2 hari, kadang > 3 hari setelah transaksi — 23 Des 2026; yang tidak berubah dilewati) — sinkron yang
 * lama terhenti (server mati, akun salah) disusul per 31 hari sehingga tidak ada order yang terlewat; (2) satu potong riwayat
 * lama (31 hari) mundur dari sinkron pertama sampai config jubelio.mulai — riwayat sejak awal memakai Jubelio tertarik
 * bertahap tanpa melewati batas waktu PHP hosting. Hanya order kanal config jubelio.kanal (JUBELIO-POS); marketplace tidak
 * ditarik (keputusan 11 Des 2026). (3) Penjual order lama (migrasi 078) disusul ≤ 100 order per sinkron.
 * Kunci MySQL GET_LOCK mencegah dua sinkron berjalan bersamaan; setiap sinkron tercatat di jubelio_sync_runs — juga bila
 * galat database (db_debug dimatikan selama sinkron) atau PHP berhenti mendadak (batas waktu, memori: record_abort).
 * Kesehatan (health): bermasalah bila sukses terakhir > 3 jam lalu atau 3 sinkron terakhir gagal → kartu merah & notifikasi.
 * Salah perusahaan (23 Des 2026): akun Jubelio punya dua perusahaan dan API membaca perusahaan yang sedang dipilih — bila order POS
 * terakhir yang tersimpan dijawab 404, sinkron dihentikan & tercatat gagal sebelum membaca apa pun (_check_company).
 * Pesanan online (migrasi 110) memakai alur yang sama lewat Jubelio_online_sync_model: konstanta JENIS/LOCK/CURSOR/LATEST
 * dibaca dengan static::, kait _start() (awal riwayat) & _done() (rentang terbaca sampai habis); catatan & kesehatan per jenis.
 *
 * @property Jubelio_api         $jubelio_api
 * @property Jubelio_order_model $jubelio_order_model
 */
class Jubelio_sync_model extends MY_Model {

	const JENIS         = 'penjualan';   // jubelio_sync_runs.jenis
	const LIST_PATH     = 'sales/orders/completed/';
	const RECENT_DAYS   = 31;   // order yang baru ditandai selesai lama setelah transaksi tetap terbaca
	const HISTORY_FROM_DAYS = 3;   // sinkron pertama: riwayat lama mulai ditarik mundur dari sini
	const BACKFILL_DAYS = 31;
	const CONTACT_RETRY_DAYS = 30;   // kontak tanpa nomor valid dibaca ulang setelah sekian hari
	const LOCK   = 'prima_field_jubelio';
	const CURSOR = 'riwayat_sampai';  // riwayat lama sudah ditarik sampai waktu ini (mundur)
	const LATEST = 'terbaru_sampai';  // order terbaru sudah ditarik sampai waktu ini (maju)
	const STALE_HOURS = 3;            // sukses terakhir lebih lama dari ini = bermasalah (Cron per jam berhenti / gagal terus)
	const FAIL_STREAK = 3;            // sekian sinkron terakhir gagal berturut-turut = bermasalah
	const SALESMEN_BATCH = 100;       // order lama yang penjualnya disusul per sinkron (migrasi 078)
	const COMPANY_PROBE  = 2;         // order POS terakhir yang dicek masih ada di Jubelio (semua 404 = salah perusahaan)
	const WRONG_COMPANY  = 'Order POS terakhir yang tersimpan tidak ditemukan di Jubelio — akun Jubelio kemungkinan sedang memilih '
		.'perusahaan lain. Buka Jubelio → menu profil → Ganti Perusahaan → pilih perusahaan kasir Primaderma Center, lalu sinkron ulang.';

	/** @var array angka ringkasan sinkron yang sedang berjalan */
	protected $sum = array();
	/** @var array toko Primaderma Center (id, kota_id) */
	protected $store;
	/** @var string|NULL waktu mulai sinkron yang belum tercatat (untuk record_abort) */
	protected $running;

	/** @return string ringkasan untuk log Cron & pesan tombol; galat dilempar ulang setelah tercatat */
	public function run()
	{
		if ( ! $this->_lock()) return 'Sinkron Jubelio lain sedang berjalan — dilewati.';
		$this->running = date('Y-m-d H:i:s');
		register_shutdown_function(array($this, 'record_abort'));
		$debug = $this->db->db_debug;
		$this->db->db_debug = FALSE;   // galat database → exception & tercatat gagal (seperti di server), bukan exit tanpa catatan
		try{
			return $this->_attempt();
		}
		finally{
			$this->db->db_debug = $debug;
			$this->db->query('SELECT RELEASE_LOCK(?)', array($this->_lock_name()));
		}
	}

	/** Shutdown PHP: sinkron yang terhenti mendadak (batas waktu, memori) tetap tercatat gagal; order setengah jalan dibatalkan */
	public function record_abort()
	{
		if ($this->running === NULL) return;
		$error = error_get_last();
		$this->db->db_debug = FALSE;
		$this->db->trans_rollback();
		$this->_finish('gagal', 'Sinkron terhenti mendadak'.($error ? ': '.$error['message'] : '.'));
	}

	/**
	 * @return array pantau (FALSE sebelum sinkron pertama dicoba), ok, sejak (sukses terakhir | NULL), gagal (berturut-turut),
	 *               terakhir (sinkron terakhir | NULL), pulih (sinkron sukses yang mengakhiri masalah, ≤ 24 jam lalu | NULL)
	 */
	public function health()
	{
		$runs   = $this->_runs(self::FAIL_STREAK);
		$streak = 0;
		while (isset($runs[$streak]) && $runs[$streak]['status'] === 'gagal') $streak++;
		$since  = $this->_last_success();
		$stale  = $since === NULL || $since < date('Y-m-d H:i:s', strtotime('-'.self::STALE_HOURS.' hours'));
		$ok     = ! $stale && $streak < self::FAIL_STREAK;
		return array('pantau' => (bool) $runs, 'ok' => $ok, 'sejak' => $since, 'gagal' => $streak,
			'terakhir' => $runs ? $runs[0] : NULL, 'pulih' => $ok ? $this->_recovery($runs) : NULL);
	}

	/**
	 * @return array runs (5 terakhir), order, customer (bergabung lewat Jubelio), terakhir (tanggal order), riwayat, mulai, kanal,
	 *               akun, sehat (health)
	 */
	public function status()
	{
		$cfg = $this->settings();
		return array(
			'sehat'    => $this->health(),
			'runs'     => $this->_runs(5),
			'order'    => $this->db->count_all('jubelio_orders'),
			'customer' => $this->db->where('bergabung_via', 'Jubelio')->count_all_results('customers'),
			'terakhir' => $this->db->select_max('tanggal')->get('jubelio_orders')->row('tanggal'),
			'riwayat'  => $this->_cursor(),
			'mulai'    => $cfg['mulai'],
			'kanal'    => $cfg['kanal'],
			'akun'     => ($cfg['email'] !== '' && $cfg['password'] !== '') || strpos($cfg['base_url'], 'file://') === 0,
		);
	}

	/** @return array config/jubelio.php (base_url, email, password, mulai, kanal) */
	public function settings()
	{
		$this->config->load('jubelio', TRUE);
		return $this->config->item('jubelio', 'jubelio');
	}

	protected function _sync()
	{
		$this->load->model('jubelio_order_model');
		$this->store = $this->jubelio_order_model->pdc_store();
		if ( ! $this->store) throw new RuntimeException('Toko Primaderma Center belum dibuat (menu Primaderma Center).');
		$this->_check_company();
		$this->sum = array('baru' => 0, 'diubah' => 0, 'customer_baru' => 0, 'tanpa_customer' => 0, 'kontak_gagal' => 0);
		$behind = $this->_recent();
		$until  = $this->_backfill();
		return $this->_summary($until, $behind).$this->_salesmen().$this->_auto_followups().$this->_attribute_followups();
	}

	/**
	 * Akun Jubelio sedang di perusahaan lain: order POS terakhir yang tersimpan semuanya dijawab HTTP 404 → RuntimeException
	 * (tercatat gagal). Satu saja masih ada, atau galat lain (dicatat oleh langkah berikutnya), dianggap perusahaan benar.
	 */
	protected function _check_company()
	{
		$ids = $this->jubelio_order_model->latest_ids(self::COMPANY_PROBE);
		foreach ($ids as $id){
			try{
				$this->_api()->get('sales/orders/'.$id);
				return;
			}
			catch (RuntimeException $e){
				if (strpos($e->getMessage(), 'HTTP 404') === FALSE) return;
			}
		}
		if ($ids) throw new RuntimeException(self::WRONG_COMPANY);
	}

	/**
	 * Susul penjual order lama (migrasi 078): detail ≤ SALESMEN_BATCH order dibaca ulang per sinkron, terbaru dulu. Order yang
	 * sudah tidak ada (HTTP 404) ditandai tanpa penjual; galat lain menghentikan susulan saja — dicoba lagi sinkron berikutnya.
	 */
	protected function _salesmen()
	{
		$m = $this->jubelio_order_model;
		$n = 0;
		foreach ($m->unread_salesmen(self::SALESMEN_BATCH) as $id){
			try{
				$m->set_salesman($id, $this->_api()->get('sales/orders/'.$id));
			}
			catch (RuntimeException $e){
				if (strpos($e->getMessage(), 'HTTP 404') === FALSE) return ' Susul penjual berhenti: '.$e->getMessage();
				$m->set_salesman($id, NULL);
			}
			$n++;
		}
		return $n ? ' Penjual order lama disusul '.$n.', sisa '.$m->unread_salesmen_count().'.' : '';
	}

	/** @return string|NULL batas order terbaru yang sudah disusul bila masih tertinggal (> 31 hari), NULL bila sudah sampai sekarang */
	protected function _recent()
	{
		$now  = date('Y-m-d H:i:s');
		$from = min(date('Y-m-d H:i:s', strtotime('-'.self::RECENT_DAYS.' days')), $this->_cursor(static::LATEST) ?: $now);
		$to   = min($now, date('Y-m-d H:i:s', strtotime($from.' +'.self::BACKFILL_DAYS.' days')));
		$this->_window($from, $to);
		if ( ! $this->_done()) return $from;   // berhenti di tengah rentang: diulang di sinkron berikutnya
		$this->_save_cursor(static::LATEST, $to);
		return $to < $now ? $to : NULL;
	}

	/** @return string|NULL batas riwayat yang sudah ditarik, NULL bila riwayat sudah lengkap sejak tanggal mulai */
	protected function _backfill()
	{
		$start = $this->_start().' 00:00:00';
		$until = $this->_cursor() ?: date('Y-m-d H:i:s', strtotime('-'.self::HISTORY_FROM_DAYS.' days'));
		if ($until <= $start) return NULL;
		if ( ! $this->_done()) return $until;
		$from = max($start, date('Y-m-d H:i:s', strtotime($until.' -'.self::BACKFILL_DAYS.' days')));
		$this->_window($from, $until);
		if ( ! $this->_done()) return $until;
		$this->_save_cursor(static::CURSOR, $from);
		return $from > $start ? $from : NULL;
	}

	/** @return string tanggal awal riwayat (config jubelio.mulai) */
	protected function _start()
	{
		return $this->settings()['mulai'];
	}

	/** @return bool rentang terakhir terbaca sampai habis (POS selalu; sinkron online bisa berhenti di batas per jalan) */
	protected function _done()
	{
		return TRUE;
	}

	/**
	 * Semua halaman order selesai pada rentang itu; baris di luar rentang diabaikan (bila filter tanggal API tidak dipakai).
	 * _row() menjawab FALSE = berhenti membaca halaman berikutnya.
	 */
	protected function _window($from, $to)
	{
		$query = array('transactionDateFrom' => Jubelio_map::iso($from), 'transactionDateTo' => Jubelio_map::iso($to),
			'sortBy' => 'transaction_date', 'sortDirection' => 'ASC');
		$this->_api()->each_row(self::LIST_PATH, $query, function (array $row) use ($from, $to) {
			$tanggal = Jubelio_map::time(isset($row['transaction_date']) ? $row['transaction_date'] : NULL);
			return $tanggal !== NULL && $tanggal >= $from && $tanggal <= $to ? $this->_row($row) : NULL;
		});
	}

	/** Satu baris daftar: hanya kanal POS; detail dibaca bila order baru atau berubah sejak sinkron lalu */
	protected function _row(array $row)
	{
		if (empty($row['salesorder_id']) || ! Jubelio_map::is_channel($row, $this->settings()['kanal'])) return;
		$modified = isset($row['last_modified']) ? $row['last_modified'] : NULL;
		if ($this->jubelio_order_model->unchanged($row['salesorder_id'], Jubelio_map::time($modified))) return;
		$found  = array_filter($this->_api()->get('sales/orders/'.(int) $row['salesorder_id']), function ($v) { return $v !== NULL; });
		$detail = $found + array('salesorder_id' => $row['salesorder_id'], 'transaction_date' => $row['transaction_date'],
			'last_modified' => $modified);
		$result = $this->jubelio_order_model->save($detail, $this->_buyer($detail), $this->store);
		$this->sum[$result['status']]++;
		if ($result['customer'] === 'baru') $this->sum['customer_baru']++;
		if ($result['customer'] === NULL) $this->sum['tanpa_customer']++;
	}

	/** Pembeli: nomor yang tertulis di order; bila tidak ada, dari kontak Jubelio (diambil sekali lalu disimpan) */
	protected function _buyer(array $detail)
	{
		$base = array_filter(array('nama_customer' => nama_besar(isset($detail['customer_name']) ? $detail['customer_name'] : ''),
			'contact_id' => Jubelio_map::contact_id($detail)));
		$hp = Jubelio_map::order_phone($detail);
		if ($hp || empty($base['contact_id'])) return array_filter(array('no_hp' => $hp)) + $base;
		return $this->_contact($base['contact_id']) + $base;
	}

	/** @return array data kontak (no_hp bila valid, nama_customer, gender, tanggal_lahir); kosong bila gagal dibaca */
	protected function _contact($contact_id)
	{
		$known = $this->jubelio_order_model->contact($contact_id);
		$retry = date('Y-m-d H:i:s', strtotime('-'.self::CONTACT_RETRY_DAYS.' days'));
		$fresh = $known && ($known['no_hp'] || $known['diambil_pada'] >= $retry);
		if ($fresh) return array_filter(array('no_hp' => $known['no_hp']));
		try{
			$c = Jubelio_map::contact($this->_api()->get('contacts/'.(int) $contact_id));
		}
		catch (RuntimeException $e){
			$this->sum['kontak_gagal']++;
			return array();
		}
		$this->jubelio_order_model->remember_contact($contact_id, $c);
		return $c;
	}

	protected function _summary($until, $behind)
	{
		$s    = $this->sum;
		$text = 'Order POS baru '.$s['baru'].', diperbarui '.$s['diubah'].', customer baru '.$s['customer_baru']
			.', tanpa nomor HP valid '.$s['tanpa_customer'].($s['kontak_gagal'] ? ', kontak gagal dibaca '.$s['kontak_gagal'] : '').'. ';
		if ($behind !== NULL) $text .= 'Sinkron sempat terhenti: order terbaru disusul sampai '.tanggal_indo(substr($behind, 0, 10))
			.', berlanjut di sinkron berikutnya. ';
		return $text.($until === NULL ? 'Riwayat lengkap sejak '.tanggal_indo($this->settings()['mulai'], 'short').'.'
			: 'Riwayat sudah ditarik sampai '.tanggal_indo(substr($until, 0, 10), 'short').', berlanjut di sinkron berikutnya.');
	}

	/** @return Jubelio_api */
	protected function _api()
	{
		if ( ! isset($this->jubelio_api)) $this->load->library('jubelio_api', $this->settings());
		return $this->jubelio_api;
	}

	protected function _lock()
	{
		return (int) $this->db->query('SELECT GET_LOCK(?, 0) AS ok', array($this->_lock_name()))->row('ok') === 1;
	}

	/** Kunci MySQL berlaku untuk seluruh server: diberi nama database agar database laptop & uji (_test) tidak saling
	 *  menunggu; dipotong dari depan bila lebih dari 64 karakter (batas MySQL) */
	protected function _lock_name()
	{
		return substr($this->db->database.':'.static::LOCK, -64);
	}

	protected function _cursor($name = NULL)
	{
		return $this->db->select('nilai')->get_where('jubelio_cursors', array('nama' => $name ?: static::CURSOR))->row('nilai');
	}

	/** @return array $n sinkron terakhir jenis ini, terbaru dulu */
	protected function _runs($n)
	{
		return $this->db->where('jenis', static::JENIS)->order_by('id', 'DESC')->limit($n)->get('jubelio_sync_runs')->result_array();
	}

	protected function _save_cursor($name, $value)
	{
		$this->db->replace('jubelio_cursors', array('nama' => $name, 'nilai' => $value, 'diperbarui_pada' => date('Y-m-d H:i:s')));
	}

	protected function _attempt()
	{
		try{
			$text = $this->_sync();
			$this->_finish('berhasil', $text);
			return $text;
		}
		catch (Throwable $e){
			$this->_finish('gagal', $e->getMessage());
			throw $e;
		}
	}

	/** Follow up otomatis dari penjualan (migrasi 088): order baru langsung menjadi follow up direncanakan */
	protected function _auto_followups()
	{
		$this->load->model('pdc_followup_auto_model');
		$n = $this->pdc_followup_auto_model->generate();
		return $n ? ' · '.$n.' follow up otomatis dibuat' : '';
	}

	/** Atribusi follow up WA (migrasi 076): order baru bisa menjadi "membeli" untuk follow up yang terkirim ≤ 14 hari sebelumnya */
	protected function _attribute_followups()
	{
		$this->load->model('pdc_followup_model');
		$n = $this->pdc_followup_model->attribute();
		return $n ? ' · '.$n.' follow up ditandai membeli' : '';
	}

	protected function _finish($status, $text)
	{
		$mulai = $this->running;
		$this->running = NULL;
		$this->_record($mulai, $status, $text);
	}

	/** @return string|NULL waktu selesai sinkron sukses terakhir (sebelum sinkron $before_id bila diisi) */
	protected function _last_success($before_id = NULL)
	{
		if ($before_id) $this->db->where('id <', (int) $before_id);
		$where = array('jenis' => static::JENIS, 'status' => 'berhasil');
		return $this->db->select_max('selesai')->where($where)->get('jubelio_sync_runs')->row('selesai');
	}

	/** Sinkron sukses terakhir yang mengakhiri masalah: sebelumnya gagal, atau sukses sebelumnya > 3 jam lebih dulu */
	protected function _recovery(array $runs)
	{
		$last = $runs[0];
		if ($last['status'] !== 'berhasil' || $last['selesai'] < date('Y-m-d H:i:s', strtotime('-1 day'))) return NULL;
		if (isset($runs[1]) && $runs[1]['status'] === 'gagal') return $last;
		$before = $this->_last_success($last['id']);
		$gap    = date('Y-m-d H:i:s', strtotime($last['mulai'].' -'.self::STALE_HOURS.' hours'));
		return $before !== NULL && $before < $gap ? $last : NULL;
	}

	protected function _record($mulai, $status, $text)
	{
		$row = array('jenis' => static::JENIS, 'mulai' => $mulai, 'selesai' => date('Y-m-d H:i:s'), 'status' => $status);
		$this->db->insert('jubelio_sync_runs', $row + array('ringkasan' => mb_substr((string) $text, 0, 500)));
	}
}
