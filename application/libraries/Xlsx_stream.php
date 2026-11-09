<?php

defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH.'libraries/Xlsx_writer.php';

/**
 * Excel (.xlsx) yang ditulis BERTAHAP langsung ke browser: baris diterima satu per satu, lembar kerja dikompres sedikit demi
 * sedikit (deflate_add) dan dikirim ke $out, sehingga memori tetap kecil berapa pun jumlah barisnya (Xlsx_writer::build menyusun
 * seluruh file di memori: ±6,5 KB per baris 30 kolom). Entri ZIP lembar kerja memakai "data descriptor" (bit 3) karena ukuran &
 * CRC baru diketahui di akhir. Lebar kolom dihitung dari judul + WIDTH_SAMPLE baris pertama.
 * Pemakaian: start($header, $title, $out) → add($row)… → finish() (mengembalikan jumlah baris data).
 */
class Xlsx_stream extends Xlsx_writer {

	const WIDTH_SAMPLE = 200;
	const FLUSH_BYTES  = 65536;

	protected $out;
	protected $header = array();
	protected $title  = 'Data';
	protected $sample = array();
	protected $rows   = 0;
	protected $offset = 0;
	protected $central = '';
	protected $entries = 0;
	protected $sheet  = NULL;   // deflate, crc, usize, csize, start, pending

	/** @param callable $out menerima potongan byte file (mis. function ($b) { echo $b; }) */
	public function start(array $header, $title, callable $out)
	{
		$this->out    = $out;
		$this->header = array_values($header);
		$this->title  = $this->_sheet_title($title);
		$this->sample = array();
		$this->rows   = 0;
	}

	public function add(array $row)
	{
		$this->rows++;
		if ($this->sheet === NULL && count($this->sample) < self::WIDTH_SAMPLE) return $this->_hold($row);
		$widths = array();   // lebar kolom sudah ditetapkan dari contoh
		$this->_write_sheet($this->_row_xml($this->rows + 1, array_values($row), $widths));
	}

	/** @return int jumlah baris data yang ditulis */
	public function finish()
	{
		if ($this->sheet === NULL) $this->_open_sheet();
		$ncol = max(1, count($this->header));
		$this->_write_sheet('</sheetData><autoFilter ref="A1:'.$this->col($ncol).($this->rows + 1).'"/></worksheet>');
		$this->_close_sheet();
		foreach ($this->_fixed_parts($ncol) as $name => $content) $this->_entry($name, $content);
		$this->_emit($this->central.pack('VvvvvVVv', 0x06054b50, 0, 0, $this->entries, $this->entries, strlen($this->central), $this->offset, 0));
		return $this->rows;
	}

	protected function _hold(array $row)
	{
		$this->sample[] = array_values($row);
		if (count($this->sample) === self::WIDTH_SAMPLE) $this->_open_sheet();
	}

	/** Kepala lembar kerja (lebar kolom dari contoh) + baris contoh yang ditahan */
	protected function _open_sheet()
	{
		$this->sheet = array('deflate' => deflate_init(ZLIB_ENCODING_RAW, array('level' => self::DEFLATE_LEVEL)), 'crc' => hash_init('crc32b'),
			'usize' => 0, 'csize' => 0, 'start' => $this->offset, 'pending' => '');
		$this->_emit($this->_local_header('xl/worksheets/sheet1.xml'));
		list($rows_xml, $widths) = $this->_rows_xml(array_merge(array($this->header), $this->sample));
		$head = substr(sprintf(self::SHEET_TEMPLATE, 'A1', $this->_cols_xml($widths, max(1, count($this->header))), ''), 0, -strlen('</sheetData><autoFilter ref="A1:A1"/></worksheet>'));
		$this->_write_sheet(str_replace('<dimension ref="A1:A1"/>', '', $head).$rows_xml);
		$this->sample = array();
	}

	protected function _write_sheet($xml)
	{
		$this->sheet['pending'] .= $xml;
		if (strlen($this->sheet['pending']) >= self::FLUSH_BYTES) $this->_deflate(ZLIB_NO_FLUSH);
	}

	protected function _deflate($mode)
	{
		$data = $this->sheet['pending'];
		$this->sheet['pending'] = '';
		hash_update($this->sheet['crc'], $data);
		$this->sheet['usize'] += strlen($data);
		$chunk = deflate_add($this->sheet['deflate'], $data, $mode);
		$this->sheet['csize'] += strlen($chunk);
		$this->_emit($chunk);
	}

	/** Akhiri entri lembar kerja: data descriptor + entri direktori pusat dengan CRC & ukuran sebenarnya */
	protected function _close_sheet()
	{
		$this->_deflate(ZLIB_FINISH);
		$crc = (int) hexdec(hash_final($this->sheet['crc']));
		$this->_emit(pack('VVVV', 0x08074b50, $crc, $this->sheet['csize'], $this->sheet['usize']));
		$this->_central('xl/worksheets/sheet1.xml', array('crc' => $crc, 'csize' => $this->sheet['csize'], 'usize' => $this->sheet['usize'], 'offset' => $this->sheet['start']));
	}

	/** Bagian kecil (ukuran diketahui) — workbook ditulis terakhir karena butuh jumlah baris untuk area filter */
	protected function _fixed_parts($ncol)
	{
		$esc = $this->_esc($this->title);
		return array(
			'[Content_Types].xml'        => self::CONTENT_TYPES,
			'_rels/.rels'                => self::ROOT_RELS,
			'docProps/core.xml'          => sprintf(self::CORE_TEMPLATE, $esc, gmdate('Y-m-d\TH:i:s\Z')),
			'xl/workbook.xml'            => sprintf(self::WORKBOOK_TEMPLATE, $esc, str_replace("'", "''", $esc), $this->col($ncol), $this->rows + 1),
			'xl/_rels/workbook.xml.rels' => self::WORKBOOK_RELS,
			'xl/styles.xml'              => self::STYLES,
		);
	}

	protected function _entry($name, $content)
	{
		list($local, $central) = $this->_zip_entry($name, $content, $this->offset);
		$this->_emit($local);
		$this->central .= $central;
		$this->entries++;
	}

	protected function _local_header($name)
	{
		return pack('Vvvv', 0x04034b50, 20, 0x0008, 8).pack('vvVVVv', $this->_dos_time(), $this->_dos_date(), 0, 0, 0, strlen($name)).pack('v', 0).$name;
	}

	/** Entri direktori pusat untuk lembar kerja yang dialirkan (bit 3: CRC & ukuran ada di data descriptor) */
	protected function _central($name, array $m)
	{
		$this->central .= pack('Vvvvv', 0x02014b50, 20, 20, 0x0008, 8).pack('vvVVVv', $this->_dos_time(), $this->_dos_date(), $m['crc'], $m['csize'], $m['usize'], strlen($name))
			.pack('vvvvVV', 0, 0, 0, 0, 0, $m['offset']).$name;
		$this->entries++;
	}

	protected function _dos_time()
	{
		$now = getdate();
		return ($now['hours'] << 11) | ($now['minutes'] << 5) | intdiv($now['seconds'], 2);
	}

	protected function _dos_date()
	{
		$now = getdate();
		return (($now['year'] - 1980) << 9) | ($now['mon'] << 5) | $now['mday'];
	}

	protected function _emit($bytes)
	{
		if ($bytes === '') return;
		$this->offset += strlen($bytes);
		call_user_func($this->out, $bytes);
	}
}
