<?php defined('BASEPATH') OR exit('No direct script access allowed');
/** Tab Jadwal & Kehadiran | Log absensi — hanya Admin & Manager Retail. Variabel: $log_tab (bool), $current ('jadwal' | 'absensi') */
if ( ! $log_tab) return;
$tabs = array('jadwal' => array('jadwal-pabrik', 'Jadwal & Kehadiran'), 'absensi' => array('absensi-pabrik', 'Log absensi'));
?>
<nav class="<?= UI_TABS ?> mb-4 w-full sm:w-fit" aria-label="Jadwal & absensi pabrik" data-pabrik-tabs>
	<?php foreach ($tabs as $key => $t): $on = $key === $current; ?>
		<a href="<?= site_url($t[0]) ?>" class="<?= $on ? UI_TAB_ACTIVE : UI_TAB ?> flex-1 justify-center sm:flex-none" <?= $on ? 'aria-current="page"' : '' ?>><?= $t[1] ?></a>
	<?php endforeach; ?>
</nav>
