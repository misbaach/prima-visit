<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Satu halaman pengaturan PDC (Pdc_template::_page, Pdc_template::PAGES): judul + tombol Kembali (ke Pengaturan atau Follow up),
 * lalu isi $body (pdc/template · pdc/aturan · pdc/lama_pakai · pdc/sinkronisasi · pdc/toko_tim). Variabel isi ikut ke view itu.
 */
?>

<?= page_header($label) ?>

<?php $this->load->view($body); ?>
