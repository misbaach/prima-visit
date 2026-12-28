<?php

defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH.'libraries/Sales_period.php';
require_once APPPATH.'libraries/Sales_channel.php';
require_once APPPATH.'libraries/Online_buyer_filter.php';
require_once APPPATH.'libraries/Retail_area_filter.php';

/**
 * Laporan Analitik gabungan (keputusan 27 Des 2026, docs/keputusan/2026-12-27-analitik-gabungan.md, PR 1): tab pertama Analitik,
 * Retail + Primaderma Center + Online menurut izin analitik.retail / .pdc / .online (migrasi 117). Satu halaman dua alamat agar
 * sidebar & tab ikut unit: /analitik/laporan (Retail, tab Analitik Retail) dan /pdc/analitik/laporan (tab Analitik PDC); akun yang
 * tidak punya tab unit itu dialihkan ke alamat unit lainnya. Periode = Sales_period, kanal = ?kanal= (Sales_channel). PR 2A
 * (migrasi 118): penanda berkanal + kartu dampaknya (analitik.dampak); tambah & hapus penanda di sini (analitik.penanda), juga dari
 * Laporan Pembeli Online. PR 2B: Yang perlu diperhatikan (semua peran) + pelanggan lama per kanal (analitik.dampak). PR 3: produk
 * teratas lintas kanal, butir pembeli online di Yang perlu diperhatikan, Arti istilah, Unduh PDF (cetak browser). PR 4 (migrasi
 * 119): tampilan eksekutif (analitik.eksekutif: Direktur & Manager PE) — kesimpulan + hal penting, tanpa tab rinci & produk teratas;
 * tab Analitik hanya bagi pemegang izin tab unit itu. PR 6: tab Produk (semua barang lintas kanal) & Waktu (peta hari × jam per
 * sumber) di /analitik/laporan/produk|waktu dan /pdc/analitik/laporan/produk|waktu. PR 7A: tab Pelanggan (…/laporan/pelanggan) —
 * belanja di lebih dari satu sumber, pelanggan lama, Online: mulai menghilang & area pembeli (nama hanya bagi pdc.online). PR 7B:
 * Laporan Pembeli Online lama dialihkan ke Laporan kanal Online (online_lama); tab Siklus & paket = Pdc_online_pola. PR 8A: tab Toko &
 * tim (…/laporan/tim) — toko & produktivitas BA Retail + kinerja per penjual PDC; /analitik/toko & /analitik/produktivitas dialihkan.
 * PR 8B: tab Follow up & kampanye (…/laporan/follow-up) — hasil follow up WA Retail + kampanye PDC; tab Profil kulit
 * (…/laporan/kulit, pdc.sales); /analitik/follow-up, /pdc/analitik/kampanye & /pdc/analitik/kulit dialihkan.
 *
 * @property Sales_channel_model  $sales_channel_model
 * @property Online_marker_model  $online_marker_model
 * @property Online_buyer_model   $online_buyer_model
 */
class Analitik_laporan extends MY_Controller {

	/** unit => [alamat, kunci menu, izin tab Analitik unit itu] */
	const UNITS = array(
		'retail' => array('analitik/laporan', 'analitik', 'performa.view'),
		'pdc'    => array('pdc/analitik/laporan', 'pdc_analitik', 'pdc.sales'),
	);

	const PER_PAGE = 25;
	const PER_OPTIONS = array(25, 50, 100);   // tab Produk ?per=
	const GONE_TOP = 5;

	/** PE (akun pantau saja) tetap menambah & menghapus penanda — keputusan 27 Des 2026 §3 */
	protected $watch_writes = array('penanda', 'hapus_penanda');

	public function __construct()
	{
		parent::__construct();
		$this->require_perm(array_unique(array_column(Sales_channel::CHANNELS, 2)));
		$this->load->model('sales_channel_model');
	}

	public function index($unit = 'retail')
	{
		$c    = $this->_context($unit, '');
		$data = $c + array('exec' => $this->can('analitik.eksekutif')) + $this->_numbers($c['period'], $c['kanal']['channels'])
			+ $this->_impact($c['period'], $c['kanal']);
		$data['attention'] = Sales_channel_model::attention($data['now'], $data['prev'],
			$this->_attention($c['period'], $c['kanal']['channels'], $data));
		$this->render('analitik/laporan', $data, array('title' => 'Analitik', 'active' => self::UNITS[$c['unit']][1]));
	}

	/** Tab Produk (PR 6): semua barang di kanal terpilih, naik / turun dari periode pembanding; tautan rincian per kanal sesuai izin */
	public function produk($unit = 'retail')
	{
		$c   = $this->_context($unit, '/produk');
		list($f, $base, $all) = $this->_products($c);
		$per = (int) $this->input->get('per');
		$pg  = $this->paginate(count($all), in_array($per, self::PER_OPTIONS, TRUE) ? $per : self::PER_PAGE);
		$this->render('analitik/produk_kanal', $c + $pg + array('f' => $f, 'detail' => $this->_open(), 'total' => count($all),
			'sum' => Sales_channel_model::item_summary($base), 'top' => $all ? max(array_column($all, 'qty')) : 0,
			'can_export' => $this->can('laporan.export'), 'items' => array_slice($all, $pg['offset'], $pg['per_page'])),
			array('title' => 'Produk', 'active' => self::UNITS[$c['unit']][1]));
	}

	/** Excel tab Produk (28 Des 2026): semua baris dengan periode, kanal, varian, pencarian & urutan yang sama */
	public function produk_ekspor($unit = 'retail')
	{
		$this->require_perm('laporan.export');
		$c   = $this->_context($unit, '/produk/ekspor');
		$chs = $c['kanal']['channels'];
		list(, $base, $all) = $this->_products($c);
		$this->xlsx('analitik_produk_kanal_'.$c['period']['dari'].'_'.$c['period']['sampai'],
			array_merge(array('No.', 'Kode', 'Produk'), array_map('Sales_channel::label', $chs),
				array('Barang', 'Periode lalu', 'Selisih', 'Porsi (%)')),
			self::item_rows($all, $chs, array_sum(array_column($base, 'qty'))), 'Produk');
	}

	/** @return array[] baris Excel tab Produk; varian gabungan berkode semua variannya @param float $sum barang semua produk (porsi) */
	public static function item_rows(array $items, array $chs, $sum)
	{
		return array_map(function ($it, $i) use ($chs, $sum) {
			$kode = isset($it['items']) ? implode(', ', array_column($it['items'], 'k')) : $it['k'];
			return array_merge(array($i + 1, ltrim($kode, '#'), $it['nama']),
				array_map(function ($c) use ($it) { return isset($it['per'][$c]) ? $it['per'][$c] : 0; }, $chs),
				array($it['qty'], $it['prev'], $it['qty'] - $it['prev'], $sum > 0 ? round($it['qty'] * 100 / $sum, 1) : 0));
		}, $items, array_keys($items));
	}

	/** Tab Waktu (PR 6): peta hari × jam per sumber (Retail, Primaderma Center, Online) */
	public function waktu($unit = 'retail')
	{
		$c = $this->_context($unit, '/waktu');
		$this->load->model(array('pdc_order_analytics_model', 'online_analytics_model'));   // grid & peak peta jam
		$heat = array_map('Pdc_order_analytics_model::grid', $this->sales_channel_model->hours($c['period']['dari'], $c['period']['sampai'],
			$c['kanal']['channels']));
		foreach (array_intersect_key($heat, array('retail' => 1, 'pdc' => 1)) as $src => $g) {
			$heat[$src] = Sales_channel_model::open_grid($g);
		}
		$this->render('analitik/waktu', $c + array('heat' => $heat),
			array('title' => 'Waktu', 'active' => self::UNITS[$c['unit']][1]));
	}

	/** Tab Pelanggan (PR 7A): pembeli per sumber & irisannya, pelanggan lama (analitik.dampak), kartu Online bila kanal Online terpilih */
	public function pelanggan($unit = 'retail')
	{
		$c   = $this->_context($unit, '/pelanggan');
		$p   = $c['period'];
		$m   = $this->sales_channel_model;
		$chs = $c['kanal']['channels'];
		$on  = array_values(array_intersect($chs, Sales_channel::of_group('online')));
		$this->load->model('online_analytics_model');   // loyal (kartu pelanggan lama) & area
		$d   = array('overlap' => $m->overlap($p['dari'], $p['sampai'], $chs), 'impact' => $this->can('analitik.dampak'),
			'open' => $this->_open());
		if ($d['impact']) $d += array('loyal' => $m->loyal($p['dari'], $p['sampai'], $chs),
			'loyal_prev' => $m->loyal($p['prev_dari'], $p['prev_sampai'], $chs));
		if ($on) $d += $this->_online_buyers(count($on) > 1 ? '' : $on[0], $p);
		$this->render('analitik/pelanggan_kanal', $c + $d, array('title' => 'Pelanggan', 'active' => self::UNITS[$c['unit']][1]));
	}

	/** Tab Toko & tim (PR 8A): toko & produktivitas BA Retail lalu kinerja per penjual Primaderma Center */
	public function tim($unit = 'retail')
	{
		$this->_per_unit($unit, 'tim', 'Toko & tim');
	}

	/** Tab Follow up & kampanye (PR 8B): hasil follow up WhatsApp Retail lalu hasil kampanye Primaderma Center */
	public function follow_up($unit = 'retail')
	{
		$this->_per_unit($unit, 'follow_up', 'Follow up & kampanye');
	}

	/** Tab Profil kulit (PR 8B, dulu /pdc/analitik/kulit): progres kulit per produk; ?b=<kunci> = detail satu produk */
	public function kulit($unit = 'retail')
	{
		$this->require_perm('pdc.sales');
		$c = $this->_context($unit, '/kulit');
		$this->load->model('pdc_skin_progress_model');
		$pairs = $this->pdc_skin_progress_model->pairs();
		$key   = input_str($this->input->get('b'));
		$has   = function ($p) use ($key) { return isset($p['items'][$key]); };
		$mine  = $key === '' ? array() : array_values(array_filter($pairs, $has));
		if ($key !== '' && ! $mine) show_404();
		$name  = $mine ? nama_ringkas($mine[0]['items'][$key]) : '';
		$back  = $c['base'].'?'.http_build_query($c['query']);
		$this->render($mine ? 'pdc/analitik_kulit_detail' : 'pdc/analitik_kulit', $c + array('key' => $key, 'name' => $name,
			'board' => Pdc_skin_progress_model::board($pairs), 'mine' => $mine,
			'detail' => $mine ? Pdc_skin_progress_model::stats($mine) : NULL),
			array('title' => $name !== '' ? $name : 'Profil kulit', 'active' => self::UNITS[$c['unit']][1],
				'breadcrumbs' => $name === '' ? array() : array('Profil kulit' => $back, $name => NULL)));
	}

	/** Alamat lama tab (PR 8A: /analitik/toko|produktivitas; PR 8B: /analitik/follow-up, /pdc/analitik/kampanye|kulit), query ikut */
	public function lama($unit = 'retail', $tab = '')
	{
		$q = $this->input->server('QUERY_STRING');
		redirect(self::UNITS[isset(self::UNITS[$unit]) ? $unit : 'retail'][0].'/'.$tab.($q ? '?'.$q : ''), 'location', 301);
	}

	/** Alamat lama Laporan Pembeli Online (/pdc/online/laporan, /pdc/analitik/online — PR 7B) → Laporan kanal Online, query ikut */
	public function online_lama()
	{
		$q = $this->input->get() ?: array();
		$q['kanal'] = isset($q['kanal']) && in_array($q['kanal'], Sales_channel::of_group('online'), TRUE) ? $q['kanal'] : 'online';
		redirect('pdc/analitik/laporan?'.http_build_query($q), 'location', 301);
	}

	/** POST jenis, judul, mulai, sampai (opsional, promo & kampanye), kode_barang (opsional), berlaku (semua | offline | online) */
	public function penanda()
	{
		$this->require_post();
		$this->require_perm('analitik.penanda');
		$this->load->model(array('online_marker_model', 'online_buyer_model'));
		$keys = array('jenis', 'judul', 'mulai', 'sampai', 'kode_barang', 'berlaku');
		$in   = array_combine($keys, array_map(function ($k) { return input_str($this->input->post($k)); }, $keys));
		$bad  = Online_marker_model::invalid($in, $this->online_buyer_model->items(),
			Sales_channel::groups(Sales_channel::allowed($this->perms)));
		if ($bad) return $this->json_error('Periksa kembali isian yang ditandai.', $bad);
		$this->online_marker_model->add(array('sampai' => $in['sampai'] ?: NULL, 'kode_barang' => $in['kode_barang'] ?: NULL) + $in,
			$this->user['id']);
		$this->json_ok('Penanda "'.$in['judul'].'" disimpan.', array('reload' => TRUE));
	}

	/** POST id */
	public function hapus_penanda()
	{
		$this->require_post();
		$this->require_perm('analitik.penanda');
		$this->load->model('online_marker_model');
		$this->online_marker_model->drop($this->input->post('id'));
		$this->json_ok('Penanda dihapus.', array('reload' => TRUE));
	}

	/**
	 * @return array Online_marker_model::impact (tanpa analitik.dampak: kosong) + marker_items, can_mark, mark_keep, loyal & loyal_prev
	 *         (Sales_channel_model::loyal periode ini & pembanding)
	 */
	protected function _impact(array $p, array $kanal)
	{
		if ( ! $this->can('analitik.dampak')) return array('impact' => FALSE);
		$this->load->model(array('online_marker_model', 'online_buyer_model', 'online_analytics_model'));
		$m    = $this->sales_channel_model;
		$chs  = $kanal['channels'];
		$this->load->helper('chart');
		$pick = $kanal['pick'] === Sales_channel::ALL ? '' : $kanal['pick'];
		$keep = Sales_period::query($p) + array_filter(array('kanal' => $pick), 'strlen');
		return array('impact' => TRUE, 'can_mark' => $this->can('analitik.penanda'), 'can_impact' => TRUE, 'mark_keep' => $keep,
			'marker_items' => array_map('nama_ringkas', $this->online_buyer_model->items()),
			'loyal' => $m->loyal($p['dari'], $p['sampai'], $chs), 'loyal_prev' => $m->loyal($p['prev_dari'], $p['prev_sampai'], $chs))
			+ $this->online_marker_model->impact($p['dari'], $p['sampai'], $chs, $this->input->get() ?: array(), date('Y-m-d'));
	}

	/** @return array bahan Sales_channel_model::attention: stores (Retail, bila boleh membuka tab Toko atau tampilan eksekutif),
	 *         impact & loyal (analitik.dampak) */
	protected function _attention(array $p, array $chs, array $d)
	{
		$more = $d['impact'] ? array('impact' => self::_verdict_line($d), 'loyal' => $d['loyal'], 'loyal_prev' => $d['loyal_prev'])
			: array();
		$on   = array_values(array_intersect($chs, Sales_channel::of_group('online')));
		if ($on && $p['sampai'] >= date('Y-m-d')) $more['online'] = $this->_online_watch(count($on) > 1 ? '' : $on[0], $p);
		if ( ! in_array('retail', $chs, TRUE) || ! $this->can_any(array('performa.view', 'analitik.eksekutif'))) return $more;
		$this->load->model('retail_store_analytics_model');
		$t = $this->retail_store_analytics_model->board($p, array(), 'nilai')['totals'];
		return $more + array('stores' => array('sepi' => $t['sepi'], 'menurun' => $t['menurun']));
	}

	/**
	 * Bahan butir pembeli online (Sales_channel_model::_online_items), hanya untuk periode s.d. hari ini karena waktunya / menghilang /
	 * data belum masuk adalah keadaan hari ini: jumlah saja; tombol ke Pembeli Online hanya untuk pdc.online.
	 */
	protected function _online_watch($platform, array $p)
	{
		$this->load->model(array('online_buyer_model', 'online_marker_model'));
		$seg = function ($s) use ($platform) { return Online_buyer_filter::parse(array('kanal' => $platform, 'pembeli' => $s)); };
		return array('tag' => $platform ?: 'online', 'gap' => (bool) $this->online_marker_model->gap(date('Y-m-d')),
			'buyers' => $this->can('pdc.online'), 'sync' => $this->can('pdc.settings'),
			'due' => $this->online_buyer_model->count($p['dari'], $p['sampai'], $seg('waktunya')),
			'gone' => $this->online_buyer_model->count($p['dari'], $p['sampai'], $seg('menghilang')));
	}

	/**
	 * Kartu Online tab Pelanggan: mulai menghilang (jumlah; 5 nama hanya bagi pdc.online) & area pembeli (?provinsi= & ?kota=, ?area=)
	 * @param string $platform shopee | tokopedia | '' (keduanya)
	 */
	protected function _online_buyers($platform, array $p)
	{
		$this->load->model(array('online_buyer_model', 'online_profile_model'));
		$names = $this->can('pdc.online');
		$r     = Online_buyer_filter::region($this->input->get() ?: array());
		$seg   = Online_buyer_filter::parse(array('kanal' => $platform, 'pembeli' => 'menghilang'));
		$list  = array('pembeli' => 'menghilang', 'kanal' => $platform, 'urut' => 'belanja');
		return array('f' => array('kanal' => $platform) + $r, 'names' => $names,
			'gone' => $this->online_buyer_model->count($p['dari'], $p['sampai'], $seg),
			'gone_rows' => $names ? $this->online_buyer_model->buyers($p['dari'], $p['sampai'], $seg, 'belanja', 0, self::GONE_TOP)
				: array(),
			'gone_all' => $names ? site_url('pdc/online').'?'.http_build_query(array_filter($list, 'strlen')) : '',
			'areas' => $this->online_analytics_model->areas($p['dari'], $p['sampai'], $platform, $r['provinsi'], $r['kota'],
				input_str($this->input->get('area'))), 'crumbs' => $this->online_analytics_model->area_names($r['provinsi'], $r['kota']));
	}

	/** @return array|NULL judul, berlaku, kalimat ("turun 8%") bila dampak penanda terpilih sudah bisa disimpulkan */
	protected static function _verdict_line(array $d)
	{
		if ( ! $d['cmp'] || ! Online_marker_model::verdict($d['marker'], $d['cmp'])['ok']) return NULL;
		return array('judul' => $d['marker']['judul'], 'berlaku' => $d['marker']['berlaku'],
			'kalimat' => Online_marker_model::story($d['cmp']['sum']['ubah'])['pesanan'], 'ubah' => $d['cmp']['sum']['ubah']['pesanan']);
	}

	/**
	 * @param string $tab '' (Laporan) | '/produk' | '/waktu' | '/pelanggan' | '/tim' | '/follow-up' | '/kulit'
	 * @return array unit, base (alamat tab ini), period, query, kanal, options, tabs (izin tab unit), groups (grup kanal yang boleh
	 *         dilihat), scope
	 */
	protected function _context($unit, $tab)
	{
		$unit = isset(self::UNITS[$unit]) ? $unit : 'retail';
		$this->_follow_unit($unit, $tab);
		$get     = function ($k) { return input_str($this->input->get($k)); };
		$period  = Sales_period::resolve($get('periode'), $get('dari'), $get('sampai'), date('Y-m-d'));
		$allowed = Sales_channel::allowed($this->perms);
		$kanal   = Sales_channel::resolve($get('kanal'), $allowed);
		return array('unit' => $unit, 'base' => self::UNITS[$unit][0].$tab, 'period' => $period, 'query' => Sales_period::query($period),
			'kanal' => $kanal, 'options' => Sales_channel::options($kanal['pick'], $allowed), 'tabs' => $this->can(self::UNITS[$unit][2]),
			'groups' => Sales_channel::groups($allowed),
			'scope' => $this->_scope_label($kanal['channels']));
	}

	/** @return array saringan tab Produk (cari, urut, varian), semua barang (varian digabung bila diminta), hasil saring & urut */
	protected function _products(array $c)
	{
		$f    = array('cari' => input_str($this->input->get('cari')), 'urut' => input_str($this->input->get('urut')),
			'varian' => $this->input->get('varian') === '1' ? '1' : '');
		$base = $this->sales_channel_model->items($c['period'], $c['kanal']['channels']);
		if ($f['varian']) $base = Sales_channel_model::merge_variants($base);
		return array($f, $base, Sales_channel_model::pick_items($base, $f['cari'], $f['urut']));
	}

	/** @return bool[] halaman rinci per sumber yang boleh dibuka: Retail (performa.view), PDC (pdc.sales), Online (pdc.online) */
	protected function _open()
	{
		return array('retail' => $this->can('performa.view'), 'pdc' => $this->can('pdc.sales'), 'online' => $this->can('pdc.online'));
	}

	/**
	 * Tab berbagian per unit (PR 8A & 8B): bagian Retail (performa.view, _<tab>_retail) lalu Primaderma Center (pdc.sales,
	 * _<tab>_pdc), masing-masing apa adanya dari halaman lamanya; view analitik/<tab>, $team = bagian yang boleh dilihat
	 */
	protected function _per_unit($unit, $tab, $title)
	{
		$this->require_perm(array('performa.view', 'pdc.sales'));
		$c    = $this->_context($unit, '/'.str_replace('_', '-', $tab));
		$team = array('retail' => $this->can('performa.view'), 'pdc' => $this->can('pdc.sales'));
		$d    = array();
		foreach (array_keys(array_filter($team)) as $u) $d += $this->{'_'.$tab.'_'.$u}($c['period']);
		$this->render('analitik/'.$tab, $c + $d + array('team' => $team), array('title' => $title, 'active' => self::UNITS[$c['unit']][1]));
	}

	/** @return array f (Retail_area_filter, wilayah akun) + pilihan kota / retailer / toko */
	protected function _area()
	{
		$this->load->model('master_model');
		$stores = array_values($this->master_model->stores());
		$f      = Retail_area_filter::parse($this->input->get() ?: array(), $stores);
		return array('f' => $f) + Retail_area_filter::options($stores, $f);
	}

	/** @return array Retail tab Toko & tim: saringan wilayah, urutan toko & topik (?topik=beli), board toko & report produktivitas BA */
	protected function _tim_retail(array $p)
	{
		$this->load->model(array('retail_store_analytics_model', 'retail_ba_analytics_model'));
		$a    = $this->_area();
		$sort = input_str($this->input->get('urut'));
		$sort = isset(Retail_store_analytics_model::STORE_SORTS[$sort]) ? $sort : 'nilai';
		return $a + array('sort' => $sort, 'can_export' => $this->can('laporan.export'),
			'topic_sort' => input_str($this->input->get('topik')) === 'beli' ? 'beli' : '')
			+ $this->retail_store_analytics_model->board($p, $a['f'], $sort) + $this->retail_ba_analytics_model->report($p, $a['f']);
	}

	/** @return array PDC tab Toko & tim: kinerja per penjual (Pdc_salesman_model::performance) & omzet periode untuk porsinya */
	protected function _tim_pdc(array $p)
	{
		$this->load->model(array('pdc_sales_model', 'pdc_salesman_model'));
		return array('kinerja' => $this->pdc_salesman_model->performance($p), 'can_link' => $this->can('pdc.settings'),
			'pdc_now' => $this->pdc_sales_model->totals($p['dari'], $p['sampai']));
	}

	/** @return array Retail tab Follow up & kampanye: saringan wilayah + Retail_followup_analytics_model::report, can_campaign */
	protected function _follow_up_retail(array $p)
	{
		$this->load->model('retail_followup_analytics_model');
		$a = $this->_area();
		return $a + array('can_campaign' => $this->can('followup.analitik'))
			+ $this->retail_followup_analytics_model->report($p, $a['f'], date('Y-m-d H:i:s'));
	}

	/**
	 * @return array PDC tab Follow up & kampanye: kp_rows (kampanye dibuat di periode), kp_total, kp_base (follow up biasa —
	 *         pembanding), can_create. Berawalan kp_ agar tidak bertabrakan dengan $total/$base bagian Retail. Atribusi belanja dulu.
	 */
	protected function _follow_up_pdc(array $p)
	{
		$this->load->model(array('pdc_campaign_report_model', 'pdc_followup_model'));
		$this->pdc_followup_model->attribute();
		$m    = $this->pdc_campaign_report_model;
		$rows = $m->campaigns($p['dari'], $p['sampai']);
		return array('kp_rows' => $rows, 'kp_total' => Pdc_campaign_report_model::totals($rows),
			'kp_base' => $m->baseline($p['dari'], $p['sampai']), 'can_create' => $this->can('pdc.serve'));
	}

	/** Akun tanpa tab Analitik unit ini (mis. Admin PDC di /analitik/laporan) dialihkan ke tab sama di unit lainnya, query ikut */
	protected function _follow_unit($unit, $tab)
	{
		$other = $unit === 'retail' ? 'pdc' : 'retail';
		if ($this->can(self::UNITS[$unit][2]) || ! $this->can(self::UNITS[$other][2])) return;
		redirect(self::UNITS[$other][0].$tab.($_SERVER['QUERY_STRING'] ? '?'.$_SERVER['QUERY_STRING'] : ''));
	}

	/** @return array now & prev (Sales_channel_model::totals periode ini & pembanding), monthly, items (produk teratas) */
	protected function _numbers(array $p, array $channels)
	{
		$m = $this->sales_channel_model;
		return array('now' => $m->totals($p['dari'], $p['sampai'], $channels),
			'prev' => $m->totals($p['prev_dari'], $p['prev_sampai'], $channels),
			'monthly' => $m->monthly($p['sampai'], $channels),
			'items' => $m->top_items($p['dari'], $p['sampai'], $channels));
	}

	/** Cakupan di bawah judul: kota wilayah akun bila Retail dibatasi; PDC & Online selalu nasional */
	protected function _scope_label(array $channels)
	{
		$ids = MY_Model::wilayah();
		if ($ids === NULL || ! in_array('retail', $channels, TRUE)) return 'Nasional';
		return count($ids) === 1 ? 'Kota '.$this->region['nama'] : count($ids).' kota';
	}
}
