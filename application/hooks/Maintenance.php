<?php

defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH.'helpers/error_page_helper.php';

/** Berkas saklar mode perawatan: ada = semua halaman web menjawab 503 (lihat docs/OPERASIONAL.md) */
const PF_MAINTENANCE_FLAG = 'perawatan.flag';

/**
 * Mode perawatan — dicek paling awal (sebelum database), jadi tetap jalan saat migrasi/upload setengah jadi.
 * CLI (cron migrasi, backup, sinkron) tidak terpengaruh.
 */
function pf_maintenance()
{
	if (is_cli() || ! is_file(PF_STORAGE_DIR.PF_MAINTENANCE_FLAG)){
		return;
	}
	pf_error_page_exit(503, array('retry_after' => 300));
}
