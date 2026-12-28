<?php

defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH.'libraries/Sales_channel.php';
require_once APPPATH.'libraries/Sales_period.php';

/**
 * Angka Laporan Analitik gabungan per kanal (Sales_channel), satu bentuk untuk tiga sumber:
 * - Retail: LogBook BA berisi item Purchase di toko lapangan wilayah akun (MY_Model::$wilayah); pesanan = LogBook, barang = jumlah item
 *   Purchase (sample & tester tidak dihitung), nilai = jumlah × harga saat dicatat (harga jual di toko, bukan uang masuk Primaderma).
 * - Primaderma Center: transaksi kasir Jubelio (jubelio_orders); nilai = grand_total, sama dengan halaman Penjualan PDC.
 * - Shopee / Tokopedia: pesanan selesai (online_orders, sama dengan Laporan Pembeli Online); nilai = nilai barang tanpa ongkir.
 * Pembeli = customer (Data Customer dipakai bersama Retail & PDC); pembeli online yang ditautkan ke customer dihitung sebagai
 * customer itu, sisanya per pembeli online — jadi pembeli yang belanja di beberapa kanal dihitung sekali di total.
 * PR 2B: pelanggan lama per kanal (loyal) dan daftar "Yang perlu diperhatikan" (attention, murni — tools/tests/unit/sales_channel.php).
 * PR 3: produk teratas lintas kanal (top_items) dan butir pembeli online di "Yang perlu diperhatikan".
 * PR 6: tab Produk (items — semua barang + periode pembanding) dan tab Waktu (hours — peta hari × jam).
 * PR 7A: tab Pelanggan — pembeli per sumber & yang belanja di lebih dari satu sumber (overlap).
 */
class Sales_channel_model extends MY_Model {

	const MONTHS = 6;
	/** Awal hitungan pesanan seumur (pelanggan lama) */
	const EPOCH = '2000-01-01';
	/** Yang perlu diperhatikan: barang terjual satu kanal turun ≥ DROP %; porsi pelanggan lama turun ≥ LOYAL_DROP poin */
	const DROP       = 10;
	const LOYAL_DROP = 5;
	/** Tab Waktu: sumbu jam bersama peta Retail & PDC (jam buka toko fisik) supaya kedua peta bisa dibandingkan */
	const OPEN_HOURS = array(8, 21);
	/**
	 * kanal => [FROM, kolom tanggal, syarat, pesanan, barang, nilai, kunci pembeli (NULL = pembeli umum, tidak dihitung), jam (Retail:
	 * jam kunjungan yang diisi BA di LogBook; PDC & Online: jam transaksi / pesanan dibuat)]
	 */
	const SPECS = array(
		'retail' => array('logbook_items li JOIN logbooks l ON l.id = li.logbook_id JOIN visits v ON v.id = l.visit_id
			JOIN stores s ON s.id = v.store_id JOIN products p ON p.id = li.produk_id', 'v.tanggal', "li.jenis_item = 'Purchase'",
			'COUNT(DISTINCT l.id)', 'SUM(li.jumlah)', 'SUM(li.jumlah * COALESCE(li.harga_satuan, p.harga, 0))',
			"CONCAT('c', l.customer_id)", 'HOUR(l.jam_kunjungan)'),
		'pdc' => array('jubelio_orders o', 'o.tanggal', '1 = 1', 'COUNT(*)',
			'SUM((SELECT SUM(x.qty) FROM jubelio_order_items x WHERE x.salesorder_id = o.salesorder_id))', 'SUM(o.grand_total)',
			"CONCAT('c', o.customer_id)", 'HOUR(o.tanggal)'),
		'online' => array('online_orders o LEFT JOIN online_buyers b ON b.id = o.online_buyer_id', 'o.tanggal', 'o.platform = ?',
			'COUNT(*)',
			'SUM((SELECT SUM(x.qty) FROM online_order_items x WHERE x.salesorder_id = o.salesorder_id))', 'SUM(o.nilai_barang)',
			"COALESCE(CONCAT('c', b.customer_id), CONCAT('o', o.online_buyer_id))", 'HOUR(o.tanggal)'),
	);
	/** Produk teratas: kanal => [JOIN baris barang, kunci barang (kode, tanpa kode per nama), nama, jumlah] — dipakai bila ada {qty} */
	const ITEMS = array(
		'retail' => array('', "COALESCE(NULLIF(p.kode_barang, ''), CONCAT('#', p.nama_produk))", 'p.nama_produk', 'li.jumlah'),
		'pdc'    => array(' JOIN jubelio_order_items i ON i.salesorder_id = o.salesorder_id',
			"IF(i.kode_barang = '', CONCAT('#', i.nama_barang), i.kode_barang)", 'i.nama_barang', 'i.qty'),
		'online' => array(' JOIN online_order_items i ON i.salesorder_id = o.salesorder_id',
			"IF(i.kode_barang = '', CONCAT('#', i.nama_barang), i.kode_barang)", 'i.nama_barang', 'i.qty'),
	);
	const TOP_ITEMS = 5;
	/** Urutan tab Produk: terlaris | naik / turun (selisih barang dari periode pembanding) | nama */
	const ITEM_SORTS = array('' => 'Terlaris', 'naik' => 'Naik', 'turun' => 'Turun', 'az' => 'A–Z');
	/** Ukuran di akhir nama ("135 ml", "12.5 gr", "30G") — dibuang saat Gabungkan varian (keputusan 28 Des 2026) */
	const SIZE_TAIL = '/\s*\d+(?:[.,]\d+)?\s*(?:ml|gr|gram|g|kg|l|pcs)\.?$/i';

	/**
	 * @param string[] $channels kanal terpilih (Sales_channel::resolve)
	 * @return array per (kanal => pesanan, barang, nilai, pembeli), barang, pembeli (unik lintas kanal), lintas (pembeli di > 1 kanal)
	 */
	public function totals($dari, $sampai, array $channels)
	{
		$per = array();
		foreach ($channels as $ch) {
			list($sql, $bind) = $this->_query($ch, '{pesanan} pesanan, {barang} barang, {nilai} nilai, COUNT(DISTINCT {pembeli}) pembeli',
				$dari, $sampai);
			$per[$ch] = array_map('floatval', $this->db->query($sql, $bind)->row_array());
		}
		$buyers = $this->_unique_buyers($dari, $sampai, $channels);
		return array('per' => $per, 'barang' => array_sum(array_column($per, 'barang')), 'pembeli' => $buyers,
			'lintas' => max(0, array_sum(array_column($per, 'pembeli')) - $buyers));
	}

	/** @return array<string, array> Y-m (MONTHS bulan s.d. bulan $sampai) => kanal => barang */
	public function monthly($sampai, array $channels)
	{
		$end   = date('Y-m-t', strtotime($sampai));
		$start = date('Y-m-01', strtotime(substr($sampai, 0, 7).'-01 -'.(self::MONTHS - 1).' months'));
		$out   = array_fill_keys(Sales_period::months($start, $end), array_fill_keys($channels, 0.0));
		foreach ($channels as $ch) {
			list($sql, $bind) = $this->_query($ch, "DATE_FORMAT({tanggal}, '%Y-%m') m, {barang} barang", $start, $end, 'm');
			foreach ($this->db->query($sql, $bind)->result_array() as $r) $out[$r['m']][$ch] = (float) $r['barang'];
		}
		return $out;
	}

	/**
	 * Per hari untuk grafik dampak penanda (Online_marker_model::compare); online dihitung di sana karena pesanan yang masih berjalan
	 * ikut. @param string|NULL $kode kode barang Jubelio penanda (Retail lewat products.kode_barang); NULL = qty 0
	 * @return array[] d, n (pesanan), omzet (nilai), qty (barang penanda)
	 */
	public function daily($dari, $sampai, $ch, $kode)
	{
		$k   = $kode === NULL ? NULL : $this->db->escape($kode);
		$qty = $k === NULL ? '0' : ($ch === 'retail' ? 'SUM(CASE WHEN p.kode_barang = '.$k.' THEN li.jumlah ELSE 0 END)'
			: 'COALESCE(SUM((SELECT SUM(x.qty) FROM jubelio_order_items x WHERE x.salesorder_id = o.salesorder_id
				AND x.kode_barang = '.$k.')), 0)');
		list($sql, $bind) = $this->_query($ch, 'DATE({tanggal}) d, {pesanan} n, {nilai} omzet, '.$qty.' qty', $dari, $sampai, 'd');
		return $this->db->query($sql, $bind)->result_array();
	}

	/**
	 * Kesimpulan tampilan eksekutif (PR 4): perubahan barang terjual total, lalu per grup (≥ 2 grup; grup satu kanal memakai nama
	 * kanalnya) atau per kanal (satu grup, ≥ 2 kanal). @param array $now & $prev totals() @return string
	 */
	public static function conclusion(array $now, array $prev, array $channels)
	{
		$say   = function ($label, $a, $b) {
			if ($b <= 0) return $label.($a > 0 ? ' belum ada pembanding' : ' belum ada');
			$c = Sales_period::change($a, $b);
			return $label.($c === 0 ? ' tetap' : ($c > 0 ? ' naik ' : ' turun ').abs($c).'%');
		};
		$sum   = function (array $t, array $chs) {
			return array_sum(array_map(function ($c) use ($t) { return $t['per'][$c]['barang']; }, $chs));
		};
		$parts = array();
		$sets  = count(Sales_channel::groups($channels)) > 1 ? array_map(function ($g) use ($channels) {
			return array_values(array_intersect(Sales_channel::of_group($g), $channels)); }, Sales_channel::groups($channels))
			: (count($channels) > 1 ? array_map(function ($c) { return array($c); }, $channels) : array());
		foreach ($sets as $chs) $parts[] = $say(count($chs) > 1 ? Sales_channel::GROUPS[Sales_channel::group_of($chs[0])]
			: Sales_channel::label($chs[0]), $sum($now, $chs), $sum($prev, $chs));
		return $say('Penjualan', $now['barang'], $prev['barang']).'.'.($parts ? ' '.implode(', ', $parts).'.' : '');
	}

	/** @return array[] TOP_ITEMS barang terbanyak terjual di kanal terpilih — top_of */
	public function top_items($dari, $sampai, array $channels)
	{
		return self::top_of($this->_item_rows($dari, $sampai, $channels));
	}

	/** Tab Produk (PR 6): semua barang terjual di kanal terpilih + prev (barang di periode pembanding) @param array $p Sales_period */
	public function items(array $p, array $channels)
	{
		$prev = array_column(self::top_of($this->_item_rows($p['prev_dari'], $p['prev_sampai'], $channels), 0), 'qty', 'k');
		return array_map(function ($it) use ($prev) { return $it + array('prev' => isset($prev[$it['k']]) ? $prev[$it['k']] : 0.0); },
			self::top_of($this->_item_rows($p['dari'], $p['sampai'], $channels), 0));
	}

	/** Tab Produk: saring nama / kode ($cari) lalu urut ITEM_SORTS (seri → terlaris) @param array[] $items items() */
	public static function pick_items(array $items, $cari, $urut)
	{
		if ($cari !== '') $items = array_values(array_filter($items, function ($it) use ($cari) {
			return stripos($it['nama'], $cari) !== FALSE || stripos($it['k'], $cari) !== FALSE; }));
		if ($urut === 'az') usort($items, function ($a, $b) { return strcasecmp($a['nama'], $b['nama']); });
		if ($urut === 'naik' || $urut === 'turun') usort($items, function ($a, $b) use ($urut) {
			$d = ($b['qty'] - $b['prev']) <=> ($a['qty'] - $a['prev']);
			return ($urut === 'naik' ? $d : -$d) ?: $b['qty'] <=> $a['qty'];
		});
		return $items;
	}

	/**
	 * Gabungkan varian (tab Produk): barang bernama sama setelah ukuran di akhir dibuang jadi satu baris berkunci '~NAMA', variannya di
	 * 'items' (terbanyak dulu); nama tanpa kembaran tetap barisnya sendiri. @param array[] $items items() (urut terlaris)
	 */
	public static function merge_variants(array $items)
	{
		$groups = array();
		foreach ($items as $it) $groups[strtoupper(self::base_name($it['nama']))][] = $it;
		$out = array_map(function ($list) { return count($list) === 1 ? $list[0] : self::_merged($list); }, array_values($groups));
		usort($out, function ($a, $b) { return $b['qty'] <=> $a['qty'] ?: strcmp($a['k'], $b['k']); });
		return $out;
	}

	/** "Vita B Gel 12.5 gr" → "Vita B Gel" */
	public static function base_name($nama)
	{
		return trim(preg_replace(self::SIZE_TAIL, '', $nama));
	}

	/** @param array[] $list varian satu nama (terbanyak dulu) @return array baris gabungan: barang & per kanal dijumlah */
	protected static function _merged(array $list)
	{
		$per = array();
		foreach ($list as $it) foreach ($it['per'] as $c => $n) $per[$c] = (isset($per[$c]) ? $per[$c] : 0.0) + $n;
		$name = self::base_name($list[0]['nama']);
		return array('k' => '~'.strtoupper($name), 'nama' => $name, 'id' => NULL, 'per' => $per, 'items' => $list,
			'qty' => array_sum(array_column($list, 'qty')), 'prev' => array_sum(array_column($list, 'prev')));
	}

	/**
	 * Kalimat ringkasan tab Produk. @param array[] $items items() / merge_variants() (urut terlaris)
	 * @return array produk, barang, top10 (% barang 10 teratas; NULL bila ≤ 10 produk), kanal (paling sering terbesar per produk), menang
	 */
	public static function item_summary(array $items)
	{
		$sum  = array_sum(array_column($items, 'qty'));
		$wins = array_count_values(array_map(function ($it) { return array_search(max($it['per']), $it['per'], TRUE); }, $items));
		arsort($wins);
		return array('produk' => count($items), 'barang' => $sum, 'kanal' => key($wins), 'menang' => (int) current($wins),
			'top10' => count($items) > 10 && $sum > 0 ? array_sum(array_slice(array_column($items, 'qty'), 0, 10)) * 100 / $sum : NULL);
	}

	/**
	 * @param array $rows kanal => [k, nama, qty, id (Retail: id produk)]; nama dari kanal pertama yang menjualnya (Retail = nama produk
	 *        Prima Field) @param int $limit 0 = semua @return array[] k, nama, qty, per (kanal => qty), id (produk Retail | NULL)
	 */
	public static function top_of(array $rows, $limit = self::TOP_ITEMS)
	{
		$out = array();
		foreach ($rows as $ch => $list) foreach ($list as $r) {
			$it = isset($out[$r['k']]) ? $out[$r['k']] : array('k' => $r['k'], 'nama' => $r['nama'], 'qty' => 0.0, 'per' => array(),
				'id' => NULL);
			$it['per'][$ch] = (float) $r['qty'];
			$it['qty']     += (float) $r['qty'];
			if (isset($r['id'])) $it['id'] = (int) $r['id'];
			$out[$r['k']]   = $it;
		}
		usort($out, function ($a, $b) { return $b['qty'] <=> $a['qty'] ?: strcmp($a['k'], $b['k']); });
		return $limit ? array_slice($out, 0, $limit) : $out;
	}

	/**
	 * Tab Waktu (PR 6): pesanan per hari (1 = Senin) × jam. Retail = LogBook berisi pembelian menurut jam kunjungan, PDC = transaksi
	 * kasir, Online = pesanan (Shopee & Tokopedia terpilih dijumlah). @return array sumber (retail | pdc | online) => [d, h, n]
	 */
	public function hours($dari, $sampai, array $channels)
	{
		$sum = array();
		foreach ($channels as $ch) {
			list($sql, $bind) = $this->_query($ch, 'WEEKDAY({tanggal}) + 1 d, {jam} h, {pesanan} n', $dari, $sampai, 'd, h');
			$src = Sales_channel::group_of($ch) === 'online' ? 'online' : $ch;
			foreach ($this->db->query($sql, $bind)->result_array() as $r) if ($r['h'] !== NULL) {
				$k   = $r['d'].'-'.$r['h'];
				$was = isset($sum[$src][$k]) ? $sum[$src][$k]['n'] : 0;
				$sum[$src][$k] = array('d' => $r['d'], 'h' => $r['h'], 'n' => $was + (int) $r['n']);
			}
		}
		return array_map('array_values', $sum);
	}

	/**
	 * Peta toko fisik pada sumbu OPEN_HOURS; sel di luar jam itu dijumlah per hari ke 'luar' dan tidak ikut skala warna.
	 * @param array $grid Pdc_order_analytics_model::grid @return array cells, hours, max, luar (hari => n)
	 */
	public static function open_grid(array $grid)
	{
		list($from, $to) = self::OPEN_HOURS;
		$luar = array_fill_keys(array_keys($grid['cells']), 0);
		foreach ($grid['cells'] as $d => $hours) foreach ($hours as $h => $n) if ($h < $from || $h > $to) {
			$luar[$d] += $n;
			unset($grid['cells'][$d][$h]);
		}
		$max = max(array_merge(array(0), ...array_map('array_values', $grid['cells'])));
		return array('cells' => $grid['cells'], 'hours' => range($from, $to), 'max' => $max, 'luar' => $luar);
	}

	/**
	 * Pelanggan lama = pembeli periode ini yang sampai akhir periode sudah punya ≥ 2 pesanan (definisi Laporan Pembeli Online): per
	 * kanal dari pesanan di kanal itu, total dari pesanan di semua kanal terpilih (pembeli dihitung sekali).
	 * @return array per (kanal => pembeli, lama), pembeli, lama
	 */
	public function loyal($dari, $sampai, array $channels)
	{
		list($now, $life) = array(array(), array());
		foreach ($channels as $ch) {
			$now[$ch]  = $this->_orders_by_buyer($ch, $dari, $sampai);
			$life[$ch] = $this->_orders_by_buyer($ch, self::EPOCH, $sampai);
		}
		return self::loyal_of($now, $life);
	}

	/** @param array $now kanal => kunci pembeli => pesanan periode ini @param array $life kanal => kunci => pesanan s.d. akhir periode */
	public static function loyal_of(array $now, array $life)
	{
		list($per, $buyers, $lama) = array(array(), array(), 0);
		foreach ($now as $ch => $keys) {
			$old = array_filter(array_keys($keys), function ($k) use ($life, $ch) { return $life[$ch][$k] >= 2; });
			$per[$ch] = array('pembeli' => count($keys), 'lama' => count($old));
			$buyers  += $keys;
		}
		foreach (array_keys($buyers) as $k) {
			$lama += array_sum(array_map(function ($l) use ($k) { return isset($l[$k]) ? $l[$k] : 0; }, $life)) >= 2 ? 1 : 0;
		}
		return array('per' => $per, 'pembeli' => count($buyers), 'lama' => $lama);
	}

	/** Pembeli per sumber (Retail, Primaderma Center, Online = Shopee + Tokopedia) dan irisannya; kunci pembeli sama dengan totals() */
	public function overlap($dari, $sampai, array $channels)
	{
		$keys = array();
		foreach ($channels as $ch) {
			$src        = Sales_channel::group_of($ch) === 'online' ? 'online' : $ch;
			$keys[$src] = (isset($keys[$src]) ? $keys[$src] : array()) + $this->_orders_by_buyer($ch, $dari, $sampai);
		}
		return self::overlap_of($keys);
	}

	/**
	 * @param array $keys sumber => kunci pembeli => pesanan
	 * @return array per (sumber => pembeli), pembeli (unik), lintas (di > 1 sumber), combos ('retail+pdc' => pembeli, terbanyak dulu)
	 */
	public static function overlap_of(array $keys)
	{
		$by = array();
		foreach ($keys as $src => $k) foreach (array_keys($k) as $b) $by[$b][] = $src;
		$combos = array_count_values(array_map(function ($s) { return implode('+', $s); },
			array_filter($by, function ($s) { return count($s) > 1; })));
		arsort($combos);
		return array('per' => array_map('count', $keys), 'pembeli' => count($by), 'lintas' => array_sum($combos), 'combos' => $combos);
	}

	/**
	 * Yang perlu diperhatikan, urut: toko Retail sepi / menurun, kanal yang barangnya turun ≥ DROP % (terdalam dulu), pembeli online
	 * (data Jubelio belum masuk, waktunya belanja lagi, mulai menghilang), dampak penanda yang sudah bisa disimpulkan, porsi pelanggan
	 * lama turun ≥ LOYAL_DROP poin.
	 * @param array $now & $prev totals() @param array $more opsional: stores (sepi, menurun), online (_online_items), impact
	 *        (judul, berlaku, kalimat, ubah), loyal & loyal_prev (loyal())
	 * @return array[] tag (kanal | semua | offline | online), judul, teks, angka (lencana: jumlah / ▼ persen; '' = ikon), nada
	 *         (turun | naik | netral | peringatan), link (kanal:<kanal> | toko | sinkron | pembeli:<segmen> |
	 *         dampak | kembali | '' tanpa tombol)
	 */
	public static function attention(array $now, array $prev, array $more)
	{
		$out = array_merge(isset($more['stores']) ? self::_store_item($more['stores']) : array(), self::_drop_items($now, $prev),
			isset($more['online']) ? self::_online_items($more['online']) : array());
		if ( ! empty($more['impact'])) $out[] = array('tag' => $more['impact']['berlaku'], 'link' => 'dampak',
			'teks' => 'Sudah bisa disimpulkan.',
			'judul' => 'Setelah “'.$more['impact']['judul'].'”, pesanan per hari '.$more['impact']['kalimat'])
			+ self::_badge($more['impact']['ubah']);
		return array_merge($out, isset($more['loyal']) ? self::_loyal_item($more['loyal'], $more['loyal_prev']) : array());
	}

	/** Kanal yang barangnya turun ≥ DROP %, terdalam dulu */
	protected static function _drop_items(array $now, array $prev)
	{
		$drop = array();
		foreach ($now['per'] as $ch => $t) {
			$was = $prev['per'][$ch]['barang'];
			if ($was > 0 && ($p = Sales_period::change($t['barang'], $was)) <= -self::DROP) $drop[$ch] = $p;
		}
		asort($drop);
		$note = self::_drop_notes($drop, $now);
		return array_map(function ($ch, $p) use ($now, $prev, $note) {
			return array('tag' => $ch, 'link' => 'kanal:'.$ch, 'judul' => 'Barang terjual '.Sales_channel::label($ch).' turun '.abs($p).'%',
				'teks' => angka($now['per'][$ch]['barang']).' barang, periode lalu '.angka($prev['per'][$ch]['barang']).'.'.$note[$ch])
				+ self::_badge($p);
		}, array_keys($drop), $drop);
	}

	/** @return array kanal turun => keterangan tambahan: penurunan terdalam (tanpa seri), kanal terbesar (barang > 0) */
	protected static function _drop_notes(array $drop, array $now)
	{
		$out = array_fill_keys(array_keys($drop), '');
		list($a, $b) = array_values($drop) + array(0, 0);
		if (count($drop) > 1 && $a < $b) $out[key($drop)] .= ' Penurunan terbesar di antara kanal.';
		$size = array_map(function ($t) { return $t['barang']; }, $now['per']);
		$big  = array_search(max($size), $size);
		if (count($size) > 1 && max($size) > 0 && isset($out[$big])) $out[$big] .= ' Kanal terbesar, jadi paling terasa di total.';
		return $out;
	}

	/** Lencana butir: ▲ / ▼ persen berwarna; NULL / 0 = tanpa angka */
	protected static function _badge($p)
	{
		if ( ! $p) return array('angka' => '', 'nada' => 'netral');
		return array('angka' => ($p < 0 ? '▼' : '▲').abs($p).'%', 'nada' => $p < 0 ? 'turun' : 'naik');
	}

	/**
	 * @param array $o tag (shopee | tokopedia | online), gap (data Jubelio kemungkinan belum masuk), due & gone (jumlah pembeli),
	 *        buyers (boleh membuka Pembeli Online: pdc.online), sync (boleh membuka Sinkronisasi: pdc.settings)
	 */
	protected static function _online_items(array $o)
	{
		$row = function ($on, $link, $judul, $teks) use ($o) {
			return $on ? array(array('tag' => $o['tag'], 'link' => $link, 'judul' => $judul, 'teks' => $teks,
				'angka' => $on === TRUE ? '' : angka($on), 'nada' => $on === TRUE ? 'peringatan' : 'netral')) : array();
		};
		$see = function ($seg) use ($o) { return $o['buyers'] ? 'pembeli:'.$seg : ''; };
		return array_merge($row($o['gap'], $o['sync'] ? 'sinkron' : '', 'Pesanan online beberapa hari terakhir hampir kosong',
			'Kemungkinan data Jubelio belum masuk; angka Online bisa berubah setelah sinkron.'),
			$row($o['due'], $see('waktunya'), 'Pembeli online sudah waktunya belanja lagi',
				'Sudah lewat jarak belanja biasanya, belum sampai 2×; kirim pengingat dari profilnya.'),
			$row($o['gone'], $see('menghilang'), 'Pembeli online mulai menghilang',
				'Belum belanja lagi lebih dari 2× jarak biasanya; ajak kembali, mulai dari belanja terbesar.'));
	}

	protected static function _store_item(array $s)
	{
		if ( ! $s['sepi'] && ! $s['menurun']) return array();
		return array(array('tag' => 'retail', 'link' => 'toko', 'angka' => angka($s['sepi'] ?: $s['menurun']), 'nada' => 'netral',
			'judul' => $s['sepi'] ? angka($s['sepi']).' toko sepi' : angka($s['menurun']).' toko menurun',
			'teks' => ($s['sepi'] ? 'Toko aktif dengan BA bertugas, tanpa LogBook di periode ini'
				: 'Nilai turun ≥ 30% dibanding periode lalu')
				.($s['sepi'] && $s['menurun'] ? ' · '.angka($s['menurun']).' toko lain menurun' : '').'.'));
	}

	protected static function _loyal_item(array $l, array $was)
	{
		if ( ! $l['pembeli'] || ! $was['pembeli']) return array();
		list($a, $b) = array(round($was['lama'] * 100 / $was['pembeli']), round($l['lama'] * 100 / $l['pembeli']));
		if ($a - $b < self::LOYAL_DROP) return array();
		return array(array('tag' => count($l['per']) > 1 ? Sales_channel::ALL : key($l['per']), 'link' => 'kembali',
			'judul' => 'Porsi pelanggan lama turun dari '.$a.'% ke '.$b.'%', 'teks' => 'Lebih banyak pembeli yang baru sekali belanja.',
			'angka' => $b.'%', 'nada' => 'turun'));
	}

	/** @return array kanal => [k, nama, qty, id (Retail)] barang terjual per kanal */
	protected function _item_rows($dari, $sampai, array $channels)
	{
		$rows = array();
		foreach ($channels as $ch) {
			$id = $ch === 'retail' ? ', MAX(p.id) id' : '';
			list($sql, $bind) = $this->_query($ch, '{kode} k, MAX({nama}) nama, SUM({qty}) qty'.$id, $dari, $sampai, 'k');
			$rows[$ch] = $this->db->query($sql, $bind)->result_array();
		}
		return $rows;
	}

	/** @return array kunci pembeli => pesanan di kanal itu (pembeli umum tidak ikut) */
	protected function _orders_by_buyer($ch, $dari, $sampai)
	{
		list($sql, $bind) = $this->_query($ch, '{pembeli} k, {pesanan} n', $dari, $sampai, 'k');
		$rows = array_filter($this->db->query($sql, $bind)->result_array(), function ($r) { return $r['k'] !== NULL; });
		return array_map('intval', array_column($rows, 'n', 'k'));
	}

	/** Pembeli unik lintas kanal: gabungan kunci pembeli tiap kanal (UNION membuang yang sama) */
	protected function _unique_buyers($dari, $sampai, array $channels)
	{
		list($parts, $bind) = array(array(), array());
		foreach ($channels as $ch) {
			list($sql, $b) = $this->_query($ch, '{pembeli} k', $dari, $sampai);
			$parts[] = $sql;
			$bind    = array_merge($bind, $b);
		}
		if ( ! $parts) return 0;
		return (int) $this->db->query('SELECT COUNT(k) n FROM ('.implode(' UNION ', $parts).') u', $bind)->row('n');
	}

	/**
	 * SQL satu kanal: {pesanan} {barang} {nilai} {pembeli} {tanggal} {jam} di $select diganti kolom SPECS, {kode} {nama} {qty}
	 * kolom ITEMS (baris barang ikut di-JOIN). Pembeli umum (kunci NULL) tidak terhitung oleh COUNT; Retail dibatasi toko lapangan di
	 * wilayah akun. @return array [sql, bindings]
	 */
	protected function _query($ch, $select, $dari, $sampai, $group = '')
	{
		$online = ! isset(self::SPECS[$ch]);   // shopee / tokopedia: satu SPECS, platform jadi parameter
		list($from, $date, $where, $orders, $items, $value, $buyer, $hour) = self::SPECS[$online ? 'online' : $ch];
		list($join, $kode, $nama, $qty) = self::ITEMS[$online ? 'online' : $ch];
		$map  = array('{pesanan}' => $orders, '{barang}' => $items, '{nilai}' => $value, '{pembeli}' => $buyer, '{tanggal}' => $date,
			'{kode}' => $kode, '{nama}' => $nama, '{qty}' => $qty, '{jam}' => $hour);
		$from = strpos($select, '{qty}') === FALSE ? $from : $from.$join;
		$sql  = 'SELECT '.strtr($select, $map).' FROM '.$from.' WHERE '.$where.' AND '.$date.' >= ? AND '.$date.' <= ?';
		$bind = array_merge($online ? array($ch) : array(), array($dari.' 00:00:00', $sampai.' 23:59:59'));
		if ($ch === 'retail') $sql .= " AND s.unit = '".self::UNIT_FIELD."'"
			.(self::$wilayah !== NULL ? ' AND s.kota_id IN ('.self::_in().')' : '');
		return array($sql.($group ? ' GROUP BY '.$group : ''), $bind);
	}
}
