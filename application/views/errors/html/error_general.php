<?php
defined('BASEPATH') OR exit('No direct script access allowed');
// show_error(): halaman error Prima Field sesuai kodenya (helpers/error_page_helper.php). Pesan teknis CI hanya di luar produksi.
require_once APPPATH.'helpers/error_page_helper.php';
$detail = ENVIRONMENT === 'production' ? '' : trim(strip_tags($heading.': '.implode(' ', (array) $message)));
echo pf_error_page_body(isset($status_code) ? (int) $status_code : 500, array('detail' => $detail));
