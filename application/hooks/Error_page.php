<?php

defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH.'helpers/error_page_helper.php';

/** Produksi: exception / fatal error → halaman 500 Prima Field (helpers/error_page_helper.php), tanpa detail teknis */
function pf_error_page()
{
	if (ENVIRONMENT !== 'production' || is_cli()){
		return;
	}
	set_exception_handler('pf_error_page_exception');
	ob_start(function ($buffer) {
		$e = error_get_last();
		$fatal = $e && in_array($e['type'], array(E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR), TRUE);
		return $fatal ? pf_error_page_body(500) : $buffer;
	});
}

function pf_error_page_exception($e)
{
	log_message('error', 'Exception: '.$e->getMessage().' '.$e->getFile().' '.$e->getLine());
	while (ob_get_level()) ob_end_clean();
	pf_error_page_exit(500);
}
