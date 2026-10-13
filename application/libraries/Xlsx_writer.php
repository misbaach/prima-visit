<?php

defined('BASEPATH') OR exit('No direct script access allowed');

class Xlsx_writer {

	const STYLE_HEADER  = 1;
	const STYLE_INT     = 2;
	const STYLE_DECIMAL = 3;
	const MAX_TEXT_WIDTH = 60;
	const EMPTY_WIDTH    = 8;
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

	/**
	 * @param array  $header
	 * @param array  $rows
	 * @param string $title
	 * @return string
	 */
	public function build(array $header, array $rows, $title = 'Data')
	{
		$table = array_merge(array(array_values($header)), array_values($rows));
		return $this->_zip($this->_parts($this->_sheet_title($title), $table, max(1, count($header))));
	}

	protected function _parts($title, array $table, $ncol)
	{
		list($rows_xml, $widths) = $this->_rows_xml($table);
		return array(
			'[Content_Types].xml'        => self::CONTENT_TYPES,
			'_rels/.rels'                => self::ROOT_RELS,
			'docProps/core.xml'          => sprintf(self::CORE_TEMPLATE, $this->_esc($title), gmdate('Y-m-d\TH:i:s\Z')),
			'xl/workbook.xml'            => sprintf(self::WORKBOOK_TEMPLATE, $this->_esc($title), str_replace("'", "''", $this->_esc($title)), $this->col($ncol), max(1, count($table))),
			'xl/_rels/workbook.xml.rels' => self::WORKBOOK_RELS,
			'xl/styles.xml'              => self::STYLES,
			'xl/worksheets/sheet1.xml'   => sprintf(self::SHEET_TEMPLATE, $this->col($ncol).max(1, count($table)), $this->_cols_xml($widths, $ncol), $rows_xml),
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
			$xml .= $this->_cell_xml($this->col($ci + 1).$r, $value, $r === 1);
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
		return is_int($value) || is_float($value) || (is_string($value) && preg_match('/^-?(0|[1-9]\d{0,14})(\.\d+)?$/', $value));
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

	/** @param array $parts */
	protected function _zip(array $parts)
	{
		$tmp = tempnam(sys_get_temp_dir(), 'xlsx');
		$zip = new ZipArchive();
		$zip->open($tmp, ZipArchive::OVERWRITE);
		foreach ($parts as $name => $content) $zip->addFromString($name, $content);
		$zip->close();
		$data = file_get_contents($tmp);
		@unlink($tmp);
		return $data;
	}

	public function col($n)
	{
		$s = '';
		for (; $n > 0; $n = intdiv($n - 1, 26)) $s = chr(65 + ($n - 1) % 26).$s;
		return $s;
	}

	protected function _esc($value)
	{
		$value = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', (string) $value);
		return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
	}
}
