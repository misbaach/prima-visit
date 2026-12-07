<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Pembaca .xlsx minimal (lembar pertama → baris teks) tanpa ekstensi zip: arsip dibongkar sendiri lewat direktori pusat ZIP
 * + gzinflate, karena ekstensi zip belum tentu ada di hosting. Dipakai impor penugasan BA (Store_ba_model::import).
 * Pengaman: ukuran berkas & isi terbongkar dibatasi (bom zip), XML dibaca tanpa entitas eksternal / jaringan.
 */
class Xlsx_reader {

	const MAX_FILE  = 5242880;    // 5 MB berkas .xlsx
	const MAX_PART  = 20971520;   // 20 MB satu bagian setelah dibongkar
	const MAX_ROWS  = 5000;
	const NS        = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';

	/** @var string isi berkas */
	protected $zip = '';

	/**
	 * @return array baris (indeks 0 = baris pertama) → array kolom (0 = A) berisi teks yang sudah di-trim
	 * @throws Domain_exception bila bukan .xlsx yang terbaca
	 */
	public function rows($path)
	{
		if ( ! is_file($path) || filesize($path) > self::MAX_FILE){
			throw new Domain_exception('Berkas Excel tidak ada atau lebih dari 5 MB.');
		}
		$this->zip = (string) file_get_contents($path);
		$entries   = $this->_entries();
		if ( ! isset($entries['xl/workbook.xml'])) throw new Domain_exception('Berkas bukan Excel (.xlsx) yang valid.');
		$shared = isset($entries['xl/sharedStrings.xml']) ? $this->_shared($this->_part($entries['xl/sharedStrings.xml'])) : array();
		$sheet  = $this->_first_sheet($entries);
		return $this->_sheet_rows($this->_part($entries[$sheet]), $shared);
	}

	/** @return array nama berkas di arsip => [metode, ukuran terkompresi, ukuran asli, offset header lokal] */
	protected function _entries()
	{
		$eocd = strrpos($this->zip, "PK\x05\x06");
		if ($eocd === FALSE) throw new Domain_exception('Berkas bukan Excel (.xlsx) yang valid.');
		$end = unpack('vdisk/vstart/ventries/vtotal/Vsize/Voffset', substr($this->zip, $eocd + 4, 16));
		$entries = array();
		for ($i = 0, $pos = $end['offset']; $i < $end['total']; $i++){
			$h = unpack('Vsig/vmade/vneed/vflag/vmethod/vtime/vdate/Vcrc/Vcsize/Vsize/vname/vextra/vcomment', substr($this->zip, $pos, 34));
			if ($h['sig'] !== 0x02014b50) throw new Domain_exception('Berkas Excel rusak.');
			$offset = unpack('V', substr($this->zip, $pos + 42, 4))[1];
			$entries[substr($this->zip, $pos + 46, $h['name'])] = array($h['method'], $h['csize'], $h['size'], $offset);
			$pos += 46 + $h['name'] + $h['extra'] + $h['comment'];
		}
		return $entries;
	}

	/** Isi satu berkas di arsip (stored / deflate) */
	protected function _part(array $e)
	{
		list($method, $csize, $size, $offset) = $e;
		if ($size > self::MAX_PART) throw new Domain_exception('Isi berkas Excel terlalu besar.');
		$local = unpack('vname/vextra', substr($this->zip, $offset + 26, 4));
		$data  = substr($this->zip, $offset + 30 + $local['name'] + $local['extra'], $csize);
		if ($method === 0) return $data;
		$out = $method === 8 ? @gzinflate($data, self::MAX_PART) : FALSE;
		if ($out === FALSE) throw new Domain_exception('Berkas Excel tidak bisa dibaca (kompresi tidak dikenal).');
		return $out;
	}

	protected function _xml($xml)
	{
		$doc = simplexml_load_string($xml, 'SimpleXMLElement', LIBXML_NONET | LIBXML_COMPACT);
		if ($doc === FALSE) throw new Domain_exception('Berkas Excel rusak (XML tidak terbaca).');
		return $doc;
	}

	/** @return string[] tabel teks bersama */
	protected function _shared($xml)
	{
		$out = array();
		foreach ($this->_xml($xml)->children(self::NS)->si as $si) $out[] = $this->_text($si);
		return $out;
	}

	/** Teks sel: <t> langsung atau gabungan <r><t> (teks berformat) */
	protected function _text(SimpleXMLElement $node)
	{
		$c = $node->children(self::NS);
		if (isset($c->t)) return (string) $c->t;
		$text = '';
		foreach ($c->r as $run) $text .= (string) $run->children(self::NS)->t;
		return $text;
	}

	/** Path lembar pertama menurut workbook.xml + relasinya; cadangan xl/worksheets/sheet1.xml */
	protected function _first_sheet(array $entries)
	{
		$default = 'xl/worksheets/sheet1.xml';
		if ( ! isset($entries['xl/_rels/workbook.xml.rels'])) return $this->_require($entries, $default);
		$wb  = $this->_xml($this->_part($entries['xl/workbook.xml']))->children(self::NS)->sheets->sheet;
		$rid = $wb ? (string) $wb[0]->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')->id : '';
		foreach ($this->_xml($this->_part($entries['xl/_rels/workbook.xml.rels']))->children() as $rel){
			$target = 'xl/'.ltrim(preg_replace('#^/?xl/#', '', (string) $rel->attributes()->Target), '/');
			if ((string) $rel->attributes()->Id === $rid) return $this->_require($entries, $target);
		}
		return $this->_require($entries, $default);
	}

	protected function _require(array $entries, $path)
	{
		if ( ! isset($entries[$path])) throw new Domain_exception('Lembar pertama berkas Excel tidak ditemukan.');
		return $path;
	}

	/** @return array baris → kolom (0-based) */
	protected function _sheet_rows($xml, array $shared)
	{
		$rows = array();
		foreach ($this->_xml($xml)->children(self::NS)->sheetData->row as $row){
			if (count($rows) >= self::MAX_ROWS) throw new Domain_exception('Berkas Excel lebih dari '.self::MAX_ROWS.' baris.');
			$cells = array();
			foreach ($row->children(self::NS)->c as $c){
				$cells[self::column((string) $c->attributes()->r)] = trim($this->_cell($c, $shared));
			}
			$rows[(int) $row->attributes()->r - 1] = $cells;
		}
		return $rows;
	}

	protected function _cell(SimpleXMLElement $c, array $shared)
	{
		$type = (string) $c->attributes()->t;
		$kids = $c->children(self::NS);
		if ($type === 'inlineStr') return isset($kids->is) ? $this->_text($kids->is) : '';
		$v = isset($kids->v) ? (string) $kids->v : '';
		return $type === 's' ? (isset($shared[(int) $v]) ? $shared[(int) $v] : '') : $v;
	}

	/** 'C7' → 2 */
	public static function column($ref)
	{
		$n = 0;
		foreach (str_split(preg_replace('/[^A-Z]/', '', strtoupper($ref))) as $ch) $n = $n * 26 + ord($ch) - 64;
		return max(0, $n - 1);
	}
}
