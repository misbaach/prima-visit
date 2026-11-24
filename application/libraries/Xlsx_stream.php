<?php

defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Satu-satunya penulis Excel (.xlsx), tanpa dependensi (REFACTOR_PLAN 8.1: Xlsx_writer digabung ke sini).
 * BERTAHAP — start($header, $title, $out) → add($row)… → finish(): baris diterima satu per satu, lembar kerja dikompres sedikit
 * demi sedikit (deflate_add) dan dikirim ke $out, sehingga memori tetap kecil berapa pun jumlah barisnya. Entri ZIP lembar kerja
 * memakai "data descriptor" (bit 3) karena ukuran & CRC baru diketahui di akhir. Lebar kolom dihitung dari judul + WIDTH_SAMPLE baris pertama.
 * SEKALIGUS — build($header, $rows, $title): isi file sebagai string untuk data kecil; lebar kolom dari semua baris.
 * Teks selalu disimpan sebagai teks (isian berawalan =, +, -, @ tidak dijalankan sebagai rumus; nomor HP 08… tetap utuh).
 */
class Xlsx_stream {

	const WIDTH_SAMPLE = 200;
	const FLUSH_BYTES  = 65536;
	const STYLE_HEADER  = 1;
	const STYLE_INT     = 2;
	const STYLE_DECIMAL = 3;
	const MAX_TEXT_WIDTH = 60;
	const EMPTY_WIDTH    = 8;
	const DEFLATE_LEVEL  = 3;   // ±8× lebih cepat dari ZipArchive (level bawaan + file sementara), file ±20% lebih besar
	const CONTROL_CHARS  = "\x00\x01\x02\x03\x04\x05\x06\x07\x08\x0B\x0C\x0E\x0F\x10\x11\x12\x13\x14\x15\x16\x17\x18\x19\x1A\x1B\x1C\x1D\x1E\x1F";
	const XML_HEAD = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
	const CONTENT_TYPES = self::XML_HEAD
		.'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
		.'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
		.'<Default Extension="xml" ContentType="application/xml"/>'
		.'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
		.'<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
		.'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
		.'<Override PartName="/docProps/core.xml" ContentType="application/vnd.openxmlformats-package.core-properties+xml"/>'
		.'</Types>';
	const ROOT_RELS = self::XML_HEAD
		.'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
		.'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
		.'<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/package/2006/relationships/metadata/core-properties" Target="docProps/core.xml"/>'
		.'</Relationships>';
	const CORE_TEMPLATE = self::XML_HEAD
		.'<cp:coreProperties xmlns:cp="http://schemas.openxmlformats.org/package/2006/metadata/core-properties" xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:dcterms="http://purl.org/dc/terms/" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">'
		.'<dc:title>%1$s</dc:title><dc:creator>Prima Field · Primaderma</dc:creator>'
		.'<dcterms:created xsi:type="dcterms:W3CDTF">%2$s</dcterms:created></cp:coreProperties>';
	const WORKBOOK_TEMPLATE = self::XML_HEAD
		.'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
		.'<sheets><sheet name="%1$s" sheetId="1" r:id="rId1"/></sheets>'
		.'<definedNames><definedName name="_xlnm._FilterDatabase" localSheetId="0" hidden="1">\'%2$s\'!$A$1:$%3$s$%4$d</definedName></definedNames>'
		.'</workbook>';
	const WORKBOOK_RELS = self::XML_HEAD
		.'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
		.'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
		.'<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
		.'</Relationships>';
	const STYLES = self::XML_HEAD
		.'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
		.'<numFmts count="1"><numFmt numFmtId="164" formatCode="#,##0.0"/></numFmts>'
		.'<fonts count="2"><font><sz val="11"/><color rgb="FF2B211E"/><name val="Calibri"/><family val="2"/></font>'
		.'<font><b/><sz val="11"/><color rgb="FF2B211E"/><name val="Calibri"/><family val="2"/></font></fonts>'
		.'<fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill>'
		.'<fill><patternFill patternType="solid"><fgColor rgb="FFFFE8E8"/><bgColor indexed="64"/></patternFill></fill></fills>'
		.'<borders count="2"><border><left/><right/><top/><bottom/><diagonal/></border>'
		.'<border><left/><right/><top/><bottom style="thin"><color rgb="FFD5CAC3"/></bottom><diagonal/></border></borders>'
		.'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
		.'<cellXfs count="4"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
		.'<xf numFmtId="0" fontId="1" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1"/>'
		.'<xf numFmtId="3" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
		.'<xf numFmtId="164" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/></cellXfs>'
		.'<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
		.'</styleSheet>';
	const SHEET_TEMPLATE = self::XML_HEAD
		.'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
		.'<dimension ref="A1:%1$s"/>'
		.'<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/>'
		.'<selection pane="bottomLeft" activeCell="A2" sqref="A2"/></sheetView></sheetViews>'
		.'<sheetFormatPr defaultRowHeight="15"/><cols>%2$s</cols>'
		.'<sheetData>%3$s</sheetData>'
		.'<autoFilter ref="A1:%1$s"/>'
		.'</worksheet>';

	/** @var string[] huruf kolom per indeks (dihitung sekali, bukan per sel) */
	protected $letters = array();
	protected $out;
	protected $header = array();
	protected $title  = 'Data';
	protected $sample = array();
	protected $rows   = 0;
	protected $offset = 0;
	protected $central = '';
	protected $entries = 0;
	protected $sheet  = NULL;   // deflate, crc, usize, csize, start, pending
	protected $width_sample = self::WIDTH_SAMPLE;
	protected $full   = FALSE;  // build(): semua baris diketahui sejak awal → lebar kolom & <dimension> dari seluruh data

	/** @param callable $out menerima potongan byte file (mis. function ($b) { echo $b; }) */
	public function start(array $header, $title, callable $out)
	{
		$this->out     = $out;
		$this->header  = array_values($header);
		$this->title   = $this->_sheet_title($title);
		$this->sample  = array();
		$this->rows    = $this->offset = $this->entries = 0;
		$this->central = '';
		$this->sheet   = NULL;
		$this->width_sample = self::WIDTH_SAMPLE;
		$this->full    = FALSE;
	}

	/**
	 * Seluruh file sekaligus (pengganti Xlsx_writer::build): baris ditahan semua dulu sehingga lebar kolom dihitung dari seluruh data.
	 * @return string isi .xlsx
	 */
	public function build(array $header, array $rows, $title = 'Data')
	{
		$buffer = '';
		$this->start($header, $title, function ($bytes) use (&$buffer) { $buffer .= $bytes; });
		$this->width_sample = max(1, count($rows));
		$this->full = TRUE;
		foreach ($rows as $row) $this->add($row);
		$this->finish();
		return $buffer;
	}

	public function add(array $row)
	{
		$this->rows++;
		if ($this->sheet === NULL && count($this->sample) < $this->width_sample) return $this->_hold($row);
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

	/** Huruf kolom Excel: 1 → A, 27 → AA */
	public function col($n)
	{
		$s = '';
		for (; $n > 0; $n = intdiv($n - 1, 26)) $s = chr(65 + ($n - 1) % 26).$s;
		return $s;
	}

	protected function _hold(array $row)
	{
		$this->sample[] = array_values($row);
		if (count($this->sample) === $this->width_sample) $this->_open_sheet();
	}

	/** Kepala lembar kerja (lebar kolom dari contoh) + baris contoh yang ditahan */
	protected function _open_sheet()
	{
		$this->sheet = array('deflate' => deflate_init(ZLIB_ENCODING_RAW, array('level' => self::DEFLATE_LEVEL)), 'crc' => hash_init('crc32b'),
			'usize' => 0, 'csize' => 0, 'start' => $this->offset, 'pending' => '');
		$this->_emit($this->_local_header('xl/worksheets/sheet1.xml'));
		list($rows_xml, $widths) = $this->_rows_xml(array_merge(array($this->header), $this->sample));
		$this->_write_sheet($this->_sheet_head($widths).$rows_xml);
		$this->sample = array();
	}

	/** Awal lembar kerja sampai <sheetData>; <dimension> hanya bila jumlah baris sudah pasti (build) */
	protected function _sheet_head(array $widths)
	{
		$ncol = max(1, count($this->header));
		$head = sprintf(self::SHEET_TEMPLATE, '{dim}', $this->_cols_xml($widths, $ncol), '');
		$head = substr($head, 0, strpos($head, '<sheetData>') + strlen('<sheetData>'));
		return str_replace('<dimension ref="A1:{dim}"/>', $this->full ? '<dimension ref="A1:'.$this->col($ncol).($this->rows + 1).'"/>' : '', $head);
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

	protected function _sheet_title($title)
	{
		return mb_substr(trim(preg_replace('#[\\\\/?*\[\]:]#', ' ', (string) $title)) ?: 'Data', 0, 31);
	}

	/** @return array(XML seluruh baris, panjang teks terpanjang per kolom) */
	protected function _rows_xml(array $table)
	{
		$xml    = '';
		$widths = array();
		foreach ($table as $index => $row){
			$xml .= $this->_row_xml($index + 1, array_values($row), $widths);
		}
		return array($xml, $widths);
	}

	protected function _row_xml($r, array $values, array &$widths)
	{
		$xml = '<row r="'.$r.'">';
		foreach ($values as $ci => $value){
			if ($value === NULL || $value === '' || $value === FALSE) continue;
			$xml .= $this->_cell_xml((isset($this->letters[$ci]) ? $this->letters[$ci] : ($this->letters[$ci] = $this->col($ci + 1))).$r, $value, $r === 1);
			$widths[$ci] = max(isset($widths[$ci]) ? $widths[$ci] : 0, min(self::MAX_TEXT_WIDTH, mb_strlen((string) $value)));
		}
		return $xml.'</row>';
	}

	protected function _cell_xml($ref, $value, $is_header)
	{
		if ($is_header) return '<c r="'.$ref.'" t="inlineStr" s="'.self::STYLE_HEADER.'"><is><t xml:space="preserve">'.$this->_esc($value).'</t></is></c>';
		if ( ! $this->_is_number($value)) return '<c r="'.$ref.'" t="inlineStr"><is><t xml:space="preserve">'.$this->_esc($value).'</t></is></c>';
		$num = $value + 0;
		return is_float($num)
			? '<c r="'.$ref.'" s="'.self::STYLE_DECIMAL.'"><v>'.rtrim(rtrim(sprintf('%.6F', $num), '0'), '.').'</v></c>'
			: '<c r="'.$ref.'" s="'.self::STYLE_INT.'"><v>'.$num.'</v></c>';
	}

	protected function _is_number($value)
	{
		if (is_int($value) || is_float($value)) return TRUE;
		return is_string($value) && strspn($value, '-.0123456789') === strlen($value) && preg_match('/^-?(0|[1-9]\d{0,14})(\.\d+)?$/', $value);
	}

	protected function _cols_xml(array $widths, $ncol)
	{
		$cols = '';
		for ($i = 0; $i < $ncol; $i++){
			$width = isset($widths[$i]) ? $widths[$i] : self::EMPTY_WIDTH;
			$cols .= '<col min="'.($i + 1).'" max="'.($i + 1).'" width="'.min(self::MAX_TEXT_WIDTH + 2, $width + 3).'" customWidth="1"/>';
		}
		return $cols;
	}

	protected function _esc($value)
	{
		$value = (string) $value;
		if (strpbrk($value, self::CONTROL_CHARS) !== FALSE) $value = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $value);
		return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
	}

	protected function _entry($name, $content)
	{
		list($local, $central) = $this->_zip_entry($name, $content, $this->offset);
		$this->_emit($local);
		$this->central .= $central;
		$this->entries++;
	}

	/** @return array(header lokal + data terkompresi, entri direktori pusat) untuk bagian yang ukurannya diketahui */
	protected function _zip_entry($name, $content, $offset)
	{
		$data = gzdeflate($content, self::DEFLATE_LEVEL);
		$meta = pack('vvVVVv', $this->_dos_time(), $this->_dos_date(), crc32($content), strlen($data), strlen($content), strlen($name));
		return array(pack('Vvvv', 0x04034b50, 20, 0, 8).$meta.pack('v', 0).$name.$data,
			pack('Vvvvv', 0x02014b50, 20, 20, 0, 8).$meta.pack('vvvvVV', 0, 0, 0, 0, 0, $offset).$name);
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
