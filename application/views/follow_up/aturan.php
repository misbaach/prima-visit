<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Tab "Aturan otomatis" halaman Follow up — Admin (Follow_up_template::aturan, migrasi 096; revisi UI 25 Des 2026): pemicu follow up
 * otomatis (aktif & jumlah hari). Variabel: $auto, $due, $can_template. BA melihat ringkasannya di halaman Template saya.
 */
?>

<?php $this->load->view('follow_up/_tabs', array('active' => 'aturan')); ?>

<?php $this->load->view('follow_up/_otomatis', array('auto' => $auto, 'can_shared' => TRUE)); ?>
