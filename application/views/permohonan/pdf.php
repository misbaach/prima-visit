<?php defined('BASEPATH') OR exit('No direct script access allowed'); /** Variabel: $surat (HTML isi surat), $r */ ?>
<!DOCTYPE html>
<html lang="id">
<head>
	<meta charset="utf-8">
	<title>Surat Permohonan <?= html_escape($r['nomor']) ?></title>
	<style>
		@page { margin: 1.5cm 1.8cm 1.6cm 2cm; }
		body { margin: 0; }
		.footer { position: fixed; bottom: -1cm; left: 0; right: 0; font-family: 'DejaVu Sans', sans-serif; font-size: 8px; color: #766A65; text-align: center; }
	</style>
</head>
<body>
	<div class="footer">Dokumen elektronik <?= html_escape($r['nomor']) ?> · dicetak <?= date('d/m/Y H:i') ?> · Prima Field · Primaderma</div>
	<?= $surat ?>
</body>
</html>
