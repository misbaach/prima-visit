<?php
defined('BASEPATH') OR exit('No direct script access allowed');
// show_404(): halaman 404 Prima Field (helpers/error_page_helper.php); status 404 sudah dikirim CI_Exceptions
require_once APPPATH.'helpers/error_page_helper.php';
echo pf_error_page_body(404);
