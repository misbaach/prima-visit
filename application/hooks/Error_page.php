<?php

defined('BASEPATH') OR exit('No direct script access allowed');

function pf_error_page()
{
	if (ENVIRONMENT !== 'production' || is_cli()){
		return;
	}
	set_exception_handler('pf_error_page_exception');
	ob_start(function ($buffer) {
		$e = error_get_last();
		$fatal = $e && in_array($e['type'], array(E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR), TRUE);
		return $fatal ? pf_error_page_body() : $buffer;
	});
}

function pf_error_page_exception($e)
{
	log_message('error', 'Exception: '.$e->getMessage().' '.$e->getFile().' '.$e->getLine());
	while (ob_get_level()) ob_end_clean();
	pf_error_page_send();
	exit(1);
}

function pf_error_page_send()
{
	if ( ! headers_sent()){
		http_response_code(500);
		header('Content-Type: '.(pf_error_page_ajax() ? 'application/json' : 'text/html').'; charset=UTF-8');
		header('Cache-Control: no-store');
	}
	echo pf_error_page_body();
}

/** @return string */
function pf_error_page_body()
{
	if (pf_error_page_ajax()){
		return json_encode(array('ok' => FALSE, 'message' => 'Layanan sedang bermasalah. Coba lagi dalam beberapa menit.'));
	}
	$home = htmlspecialchars(rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])), '/').'/', ENT_QUOTES, 'UTF-8');
	return str_replace('{HOME}', $home, (string) @file_get_contents(VIEWPATH.'errors/html/error_500.html'));
}

function pf_error_page_ajax()
{
	return isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';
}
