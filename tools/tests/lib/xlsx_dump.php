<?php
// Baca sheet1 dari file .xlsx (ZipArchive + SimpleXML) → JSON {header, rows, types, formulas, title, freeze, filter}
$zip = new ZipArchive();
if ($zip->open($argv[1]) !== TRUE) { echo json_encode(array('error' => 'bukan zip')); exit(1); }
$xml = $zip->getFromName('xl/worksheets/sheet1.xml');
$wb  = $zip->getFromName('xl/workbook.xml');
$sx  = simplexml_load_string($xml);
$sx->registerXPathNamespace('m', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
$rows = array(); $types = array();
foreach ($sx->sheetData->row as $row)
{
	$r = array(); $t = array();
	foreach ($row->c as $c)
	{
		preg_match('/^([A-Z]+)/', (string) $c['r'], $m);
		$col = 0; foreach (str_split($m[1]) as $ch) $col = $col * 26 + ord($ch) - 64;
		$type = (string) $c['t'];
		$val  = $type === 'inlineStr' ? (string) $c->is->t : (string) $c->v;
		$r[$col - 1] = $val; $t[$col - 1] = $type === 'inlineStr' ? 's' : 'n';
	}
	$rows[] = $r; $types[] = $t;
}
preg_match('/<sheet name="([^"]*)"/', $wb, $tm);
echo json_encode(array(
	'header'   => $rows[0],
	'rows'     => array_slice($rows, 1),
	'types'    => array_slice($types, 1),
	'formulas' => count($sx->xpath('//m:f')),
	'title'    => html_entity_decode($tm[1], ENT_QUOTES | ENT_XML1),
	'freeze'   => (string) ($sx->sheetViews->sheetView->pane['topLeftCell'] ?? ''),
	'filter'   => (string) ($sx->autoFilter['ref'] ?? ''),
), JSON_UNESCAPED_UNICODE);
