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
 */
class Sales_channel_model extends MY_Model {

	const MONTHS = 6;
	/** Awal hitungan pesanan seumur (pelanggan lama) */
	const EPOCH = '2000-01-01';
	/** Yang perlu diperhatikan: barang terjual satu kanal turun ≥ DROP %; porsi pelanggan lama turun ≥ LOYAL_DROP poin */
	const DROP       = 10;
	const LOYAL_DROP = 5;
	/** kanal => [FROM, kolom tanggal, syarat, pesanan, barang, nilai, kunci pembeli (NULL = pembeli umum, tidak dihitung)] */
	const SPECS = array(
		'retail' => array('logbook_items li JOIN logbooks l ON l.id = li.logbook_id JOIN visits v ON v.id = l.visit_id
			JOIN stores s ON s.id = v.store_id JOIN products p ON p.id = li.produk_id', 'v.tanggal', "li.jenis_item = 'Purchase'",
			'COUNT(DISTINCT l.id)', 'SUM(li.jumlah)', 'SUM(li.jumlah * COALESCE(li.harga_satuan, p.harga, 0))',
			"CONCAT('c', l.customer_id)"),
		'pdc' => array('jubelio_orders o', 'o.tanggal', '1 = 1', 'COUNT(*)',
			'SUM((SELECT SUM(x.qty) FROM jubelio_order_items x WHERE x.salesorder_id = o.salesorder_id))', 'SUM(o.grand_total)',
			"CONCAT('c', o.customer_id)"),
		'online' => array('online_orders o LEFT JOIN online_buyers b ON b.id = o.online_buyer_id', 'o.tanggal', 'o.platform = ?',
			'COUNT(*)',
			'SUM((SELECT SUM(x.qty) FROM online_order_items x WHERE x.salesorder_id = o.salesorder_id))', 'SUM(o.nilai_barang)',
			"COALESCE(CONCAT('c', b.customer_id), CONCAT('o', o.online_buyer_id))"),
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

	/** @return array[] TOP_ITEMS barang terbanyak terjual di kanal terpilih: k, nama, qty, per (kanal => qty) */
	public function top_items($dari, $sampai, array $channels)
	{
		$rows = array();
		foreach ($channels as $ch) {
			list($sql, $bind) = $this->_query($ch, '{kode} k, MAX({nama}) nama, SUM({qty}) qty', $dari, $sampai, 'k');
			$rows[$ch] = $this->db->query($sql, $bind)->result_array();
		}
		return self::top_of($rows);
	}

	/** @param array $rows kanal => [k, nama, qty]; nama dari kanal pertama yang menjualnya (Retail = nama produk Prima Field) */
	public static function top_of(array $rows)
	{
		$out = array();
		foreach ($rows as $ch => $list) foreach ($list as $r) {
			$it = isset($out[$r['k']]) ? $out[$r['k']] : array('k' => $r['k'], 'nama' => $r['nama'], 'qty' => 0.0, 'per' => array());
			$it['per'][$ch] = (float) $r['qty'];
			$it['qty']     += (float) $r['qty'];
			$out[$r['k']]   = $it;
		}
		usort($out, function ($a, $b) { return $b['qty'] <=> $a['qty'] ?: strcmp($a['k'], $b['k']); });
		return array_slice($out, 0, self::TOP_ITEMS);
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

	/**
	 * Yang perlu diperhatikan, urut: toko Retail sepi / menurun, kanal yang barangnya turun ≥ DROP %, pembeli online (data Jubelio
	 * belum masuk, waktunya belanja lagi, mulai menghilang), dampak penanda yang sudah bisa disimpulkan, porsi pelanggan lama turun
	 * ≥ LOYAL_DROP poin.
	 * @param array $now & $prev totals() @param array $more opsional: stores (sepi, menurun), online (_online_items), impact
	 *        (judul, berlaku, kalimat), loyal & loyal_prev (loyal())
	 * @return array[] tag (kanal | semua | offline | online), judul, teks, link (kanal:<kanal> | toko | sinkron | pembeli:<segmen> |
	 *         dampak | kembali | '' tanpa tombol)
	 */
	public static function attention(array $now, array $prev, array $more)
	{
		$out = isset($more['stores']) ? self::_store_item($more['stores']) : array();
		foreach ($now['per'] as $ch => $t) {
			$was = $prev['per'][$ch]['barang'];
			if ($was > 0 && Sales_period::change($t['barang'], $was) <= -self::DROP) $out[] = array('tag' => $ch, 'link' => 'kanal:'.$ch,
				'judul' => 'Barang terjual '.Sales_channel::label($ch).' turun '.abs(Sales_period::change($t['barang'], $was)).'%',
				'teks' => angka($t['barang']).' barang, periode lalu '.angka($was).'.');
		}
		$out = array_merge($out, isset($more['online']) ? self::_online_items($more['online']) : array());
		if ( ! empty($more['impact'])) $out[] = array('tag' => $more['impact']['berlaku'], 'link' => 'dampak',
			'teks' => 'Sudah bisa disimpulkan.',
			'judul' => 'Setelah “'.$more['impact']['judul'].'”, pesanan per hari '.$more['impact']['kalimat']);
		return array_merge($out, isset($more['loyal']) ? self::_loyal_item($more['loyal'], $more['loyal_prev']) : array());
	}

	/**
	 * @param array $o tag (shopee | tokopedia | online), gap (data Jubelio kemungkinan belum masuk), due & gone (jumlah pembeli),
	 *        buyers (boleh membuka Pembeli Online: pdc.online), sync (boleh membuka Sinkronisasi: pdc.settings)
	 */
	protected static function _online_items(array $o)
	{
		$row = function ($on, $link, $judul, $teks) use ($o) {
			return $on ? array(array('tag' => $o['tag'], 'link' => $link, 'judul' => $judul, 'teks' => $teks)) : array();
		};
		$see = function ($seg) use ($o) { return $o['buyers'] ? 'pembeli:'.$seg : ''; };
		return array_merge($row($o['gap'], $o['sync'] ? 'sinkron' : '', 'Pesanan online beberapa hari terakhir hampir kosong',
			'Kemungkinan data Jubelio belum masuk; angka Online bisa berubah setelah sinkron.'),
			$row($o['due'], $see('waktunya'), angka($o['due']).' pembeli online sudah waktunya belanja lagi',
				'Sudah lewat jarak belanja biasanya, belum sampai 2×; kirim pengingat dari profilnya.'),
			$row($o['gone'], $see('menghilang'), angka($o['gone']).' pembeli online mulai menghilang',
				'Belum belanja lagi lebih dari 2× jarak biasanya; ajak kembali, mulai dari belanja terbesar.'));
	}

	protected static function _store_item(array $s)
	{
		if ( ! $s['sepi'] && ! $s['menurun']) return array();
		return array(array('tag' => 'retail', 'link' => 'toko',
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
			'judul' => 'Porsi pelanggan lama turun dari '.$a.'% ke '.$b.'%', 'teks' => 'Lebih banyak pembeli yang baru sekali belanja.'));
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
	 * SQL satu kanal: {pesanan} {barang} {nilai} {pembeli} {tanggal} di $select diganti kolom SPECS, {kode} {nama} {qty}
	 * kolom ITEMS (baris barang ikut di-JOIN). Pembeli umum (kunci NULL) tidak terhitung oleh COUNT; Retail dibatasi toko lapangan di
	 * wilayah akun. @return array [sql, bindings]
	 */
	protected function _query($ch, $select, $dari, $sampai, $group = '')
	{
		$online = ! isset(self::SPECS[$ch]);   // shopee / tokopedia: satu SPECS, platform jadi parameter
		list($from, $date, $where, $orders, $items, $value, $buyer) = self::SPECS[$online ? 'online' : $ch];
		list($join, $kode, $nama, $qty) = self::ITEMS[$online ? 'online' : $ch];
		$map  = array('{pesanan}' => $orders, '{barang}' => $items, '{nilai}' => $value, '{pembeli}' => $buyer, '{tanggal}' => $date,
			'{kode}' => $kode, '{nama}' => $nama, '{qty}' => $qty);
		$from = strpos($select, '{qty}') === FALSE ? $from : $from.$join;
		$sql  = 'SELECT '.strtr($select, $map).' FROM '.$from.' WHERE '.$where.' AND '.$date.' >= ? AND '.$date.' <= ?';
		$bind = array_merge($online ? array($ch) : array(), array($dari.' 00:00:00', $sampai.' 23:59:59'));
		if ($ch === 'retail') $sql .= " AND s.unit = '".self::UNIT_FIELD."'"
			.(self::$wilayah !== NULL ? ' AND s.kota_id IN ('.self::_in().')' : '');
		return array($sql.($group ? ' GROUP BY '.$group : ''), $bind);
	}
}
