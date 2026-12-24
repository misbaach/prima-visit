<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Pengaturan (Retail, Admin — 24 Des 2026): kartu bagian Umum (Settings_hub::general) menuju Email & SMTP, Sinkron data pabrik,
 * Tugas harian. Bagian Umum hanya tampil di sini, tidak di Pengaturan Primaderma Center.
 * Variabel: $general
 */
?>

<?= page_header('Pengaturan', 'Retail') ?>

<?php $this->load->view('pengaturan/_umum'); ?>
