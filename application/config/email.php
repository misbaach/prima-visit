<?php

defined('BASEPATH') OR exit('No direct script access allowed');

$config['protocol']     = getenv('SMTP_HOST') ? 'smtp' : 'mail';
$config['smtp_host']    = (string) getenv('SMTP_HOST');
$config['smtp_port']    = (int) (getenv('SMTP_PORT') ?: 587);
$config['smtp_user']    = (string) getenv('SMTP_USER');
$config['smtp_pass']    = (string) getenv('SMTP_PASS');
$config['smtp_crypto']  = getenv('SMTP_CRYPTO') ?: 'tls';
$config['smtp_timeout'] = 15;
$config['mailtype']     = 'html';
$config['charset']      = 'utf-8';
$config['newline']      = "\r\n";
$config['crlf']         = "\r\n";

$config['mail_from']      = getenv('MAIL_FROM') ?: 'no-reply@primaderma.id';
$config['mail_from_name'] = getenv('MAIL_FROM_NAME') ?: 'Prima Field · Primaderma';
