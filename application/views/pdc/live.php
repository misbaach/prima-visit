<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Laporan live selling satu BA per bulan (Pdc_live::index / _detail, migrasi 084). Variabel: $bulan (Y-m), $months, $ba (id, nama),
 * $own (laporan sendiri → boleh lapor/ubah/hapus), $days (Pdc_live_model::days), $sessions (Pdc_live_model::sessions),
 * $target (menit hari ini | NULL), $accounts (akun yang dipegang hari ini), $can_settings, $exports (ekspor bulanan per akun —
 * NULL di bulan berjalan, migrasi 085), $can_upload, $review (status & riwayat verifikasi | NULL — migrasi 086), $locked (bulan
 * terkunci: laporan tidak bisa diubah), $can_verify. $review['insentif'] = kartu insentif (Tahap 3, migrasi 097).
 */
$platform = Pdc_live_setting_model::PLATFORMS;
$total    = array_sum(array_column($days, 'detik'));
$short    = count(array_filter(array_column($days, 'kurang')));
$omzet    = array_sum(array_column($days, 'omzet'));
$period   = tanggal_indo($bulan.'-01', 'bulan');
$actions  = $can_settings && $own ? '<a href="'.site_url('pdc/live/pengaturan').'" class="'.UI_BTN.'">'.icon('adjust', 'h-4 w-4').' Pengaturan</a>' : '';
if ($own && $accounts && ! $locked) $actions .= '<button type="button" class="'.UI_BTN_PRIMARY.'" data-modal-open="#live-modal" data-title="Lapor sesi live"'
	.' data-fill="'.json_attr(array('akun_id' => $accounts[0]['id'])).'" data-live-add>'.icon('plus', 'h-4 w-4').' Lapor sesi live</button>';
$target_text = $target === NULL ? 'Belum diatur' : ($target ? jam_menit($target * 60).' per hari' : 'Tanpa target');
$fill = function ($s) {
	$d = (int) $s['durasi_detik'];
	return json_attr(array('id' => (int) $s['id'], 'akun_id' => (int) $s['akun_id'], 'mulai' => str_replace(' ', 'T', substr($s['mulai'], 0, 16)),
		'jam' => intdiv($d, 3600), 'menit' => intdiv($d % 3600, 60), 'detik' => $d % 60, 'omzet' => $s['omzet_sementara'], 'catatan' => $s['catatan']));
};
?>

<?= page_header($own ? 'Live selling' : $ba['nama'], $own ? 'Laporkan setiap sesi live beserta foto layar "Live Berakhir". Durasi harian dibandingkan dengan target Anda.'
	: 'Laporan sesi live BA ini. Durasi harian dibandingkan dengan targetnya.', $actions) ?>

<?php if ($own && ! $accounts): ?>
	<p class="mb-4 flex items-start gap-2 rounded-lg bg-amber-100/70 px-4 py-3 text-sm text-amber-900" data-live-no-account>
		<?= icon('info', 'mt-0.5 h-4 w-4 shrink-0') ?> Belum ada akun live yang Anda pegang. Minta Admin PDC mengatur akun dan penanggung jawabnya.</p>
<?php endif; ?>

<form method="get" action="<?= site_url('pdc/live') ?>" class="mb-6 flex flex-wrap items-center gap-2" data-live-filter>
	<?php if ( ! $own): ?><input type="hidden" name="ba" value="<?= (int) $ba['id'] ?>"><?php endif; ?>
	<label for="live-bulan" class="sr-only">Bulan</label>
	<select id="live-bulan" name="bulan" class="<?= UI_FILTER ?> !w-auto" data-autosubmit>
		<?php foreach ($months as $m): ?><option value="<?= $m ?>" <?= $m === $bulan ? 'selected' : '' ?>><?= tanggal_indo($m.'-01', 'bulan') ?></option><?php endforeach; ?>
	</select>
</form>

<section class="mb-6 grid grid-cols-2 gap-4 lg:grid-cols-4" aria-label="Ringkasan live <?= $period ?>" data-live-summary>
	<?= stat_tile('Total durasi', jam_menit($total), array('value_attr' => 'data-sum="durasi"', 'sub' => 'Target: '.$target_text)) ?>
	<?= stat_tile('Hari live', angka(count($days)), array('value_attr' => 'data-sum="hari"', 'sub' => angka(count($sessions)).' sesi')) ?>
	<?= stat_tile('Hari kurang target', angka($short), array('value_attr' => 'data-sum="kurang"', 'tone' => $short ? 'text-amber-800' : 'text-ink-900',
		'sub' => 'Hanya peringatan')) ?>
	<?= stat_tile('Omzet sementara', rupiah($omzet), array('value_attr' => 'data-sum="omzet"', 'sub' => 'Dari layar live, belum final')) ?>
</section>

<?php if ($review) $this->load->view('pdc/_live_verifikasi', array('review' => $review, 'ba' => $ba, 'own' => $own, 'bulan' => $bulan,
	'exports' => $exports, 'can_verify' => $can_verify, 'can_settings' => $can_settings)); ?>

<?php if ($review) $this->load->view('pdc/_live_insentif', array('x' => $review['insentif'], 'bulan' => $bulan, 'can_settings' => $can_settings)); ?>

<?php if ($exports !== NULL) $this->load->view('pdc/_live_ekspor', array('exports' => $exports, 'bulan' => $bulan, 'can_upload' => $can_upload)); ?>

<section class="<?= UI_CARD ?> mb-6" aria-labelledby="live-days-title">
	<div class="border-b border-line-200 px-5 py-4">
		<h2 id="live-days-title" class="text-base font-semibold text-ink-900">Durasi per hari</h2>
		<p class="text-sm text-ink-600">Semua sesi pada tanggal yang sama dijumlahkan. Hari tanpa laporan tidak dinilai.<?= $exports ? ' Sesi TikTok yang cocok dengan ekspor memakai durasi ekspor.' : '' ?></p>
	</div>
	<?php if ( ! $days): ?>
		<?= empty_state('Belum ada laporan '.$period, $own && $accounts ? 'Tekan "Lapor sesi live" setiap selesai live.' : '', 'play') ?>
	<?php else: ?>
	<div class="<?= UI_TABLE_WRAP ?>" tabindex="0" role="region" aria-label="Durasi live per hari">
		<table data-cards class="min-w-full divide-y divide-line-100 text-sm" data-live-days>
			<thead class="bg-paper">
				<tr>
					<th scope="col" data-card="title" class="<?= UI_TH ?>">Tanggal</th>
					<th scope="col" class="<?= UI_TH ?> text-right">Sesi</th>
					<th scope="col" class="<?= UI_TH ?> text-right">Durasi</th>
					<th scope="col" class="<?= UI_TH ?> text-right">Target</th>
					<th scope="col" class="<?= UI_TH ?>">Status</th>
				</tr>
			</thead>
			<tbody class="divide-y divide-line-100">
				<?php foreach ($days as $d): $gap = $d['kurang'] ? (int) ceil(($d['target'] * 60 - (int) $d['detik']) / 60) * 60 : 0;   // kekurangan dibulatkan ke atas ?>
					<tr data-live-day="<?= $d['tgl'] ?>">
						<td class="<?= UI_TD ?> whitespace-nowrap font-medium text-ink-900"><?= tanggal_indo($d['tgl'], 'short') ?></td>
						<td class="<?= UI_TD ?> text-right tabular text-ink-700"><?= (int) $d['sesi'] ?></td>
						<td class="<?= UI_TD ?> text-right font-medium tabular text-ink-900" data-live-day-total><?= jam_menit($d['detik']) ?></td>
						<td class="<?= UI_TD ?> text-right tabular text-ink-600"><?= $d['target'] ? jam_menit($d['target'] * 60) : '—' ?></td>
						<td class="<?= UI_TD ?>" data-live-day-status="<?= $d['kurang'] ? 'kurang' : ($d['target'] ? 'tercapai' : 'tanpa') ?>">
							<?php if ($d['kurang']): ?>
								<span class="inline-flex items-center gap-1 rounded bg-amber-100 px-2 py-0.5 text-xs font-medium text-amber-900"><?= icon('warning', 'h-3.5 w-3.5') ?> Kurang <?= jam_menit($gap) ?></span>
							<?php elseif ($d['target']): ?>
								<span class="inline-flex items-center gap-1 rounded bg-brand-mint-50 px-2 py-0.5 text-xs font-medium text-brand-mint-800"><?= icon('check', 'h-3.5 w-3.5') ?> Tercapai</span>
							<?php else: ?>
								<span class="text-xs text-ink-600">Tanpa target</span>
							<?php endif; ?>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	</div>
	<?php endif; ?>
</section>

<?php if ($sessions): ?>
<section class="<?= UI_CARD ?>" aria-labelledby="live-sessions-title">
	<div class="border-b border-line-200 px-5 py-4">
		<h2 id="live-sessions-title" class="text-base font-semibold text-ink-900">Sesi live</h2>
		<p class="text-sm text-ink-600">Omzet di sini angka sementara dari layar live. Angka final diambil dari ekspor Seller Center.</p>
	</div>
	<div class="<?= UI_TABLE_WRAP ?>" tabindex="0" role="region" aria-label="Daftar sesi live">
		<table data-cards class="min-w-full divide-y divide-line-100 text-sm" data-live-sessions>
			<thead class="bg-paper">
				<tr>
					<th scope="col" data-card="title" class="<?= UI_TH ?>">Mulai</th>
					<th scope="col" class="<?= UI_TH ?>">Akun</th>
					<th scope="col" class="<?= UI_TH ?> text-right">Durasi</th>
					<th scope="col" class="<?= UI_TH ?> text-right">Omzet sementara</th>
					<th scope="col" data-card="actions" class="<?= UI_TH ?>"><span class="sr-only">Aksi</span></th>
				</tr>
			</thead>
			<tbody class="divide-y divide-line-100">
				<?php foreach ($sessions as $s): $late = (int) floor((strtotime(substr($s['dibuat_pada'], 0, 10)) - strtotime(substr($s['mulai'], 0, 10))) / 86400); ?>
					<tr data-live-session="<?= (int) $s['id'] ?>">
						<td class="<?= UI_TD ?> whitespace-nowrap">
							<span class="font-medium text-ink-900"><?= tanggal_indo(substr($s['mulai'], 0, 10), 'short') ?> · <span class="tabular"><?= jam($s['mulai']) ?></span></span>
							<?php if ($late > 1): ?><p class="text-xs text-amber-800" data-live-late>Dilaporkan <?= $late ?> hari kemudian</p><?php endif; ?>
						</td>
						<td class="<?= UI_TD ?> text-ink-700">
							<span class="font-medium text-ink-900"><?= html_escape($s['nama_toko']) ?></span>
							<span class="ml-1 rounded bg-line-100 px-1.5 py-0.5 text-xs text-ink-700"><?= $platform[$s['platform']] ?></span>
							<?php if ($s['catatan']): ?><p class="text-xs text-ink-600"><?= html_escape($s['catatan']) ?></p><?php endif; ?>
						</td>
						<td class="<?= UI_TD ?> whitespace-nowrap text-right font-medium tabular text-ink-900"><?= jam_menit($s['durasi_detik']) ?>
							<?php if ($s['durasi_ekspor'] !== NULL && $s['durasi_ekspor'] !== (int) $s['durasi_detik']): ?><p class="text-xs font-normal text-ink-600" data-live-export-duration>Ekspor: <?= jam_menit($s['durasi_ekspor']) ?></p><?php endif; ?></td>
						<td class="<?= UI_TD ?> whitespace-nowrap text-right tabular text-ink-700"><?= $s['omzet_sementara'] !== NULL ? rupiah($s['omzet_sementara']) : '—' ?></td>
						<td class="<?= UI_TD ?> whitespace-nowrap text-right">
							<div class="flex flex-wrap justify-end gap-2">
								<a href="<?= site_url('pdc/live/foto/'.$s['id']) ?>" target="_blank" rel="noopener" class="<?= UI_BTN ?>" data-live-photo><?= icon('camera', 'h-4 w-4') ?> Foto</a>
								<?php if ($own && ! $locked): ?>
									<button type="button" class="<?= UI_BTN ?>" data-modal-open="#live-modal" data-title="Ubah laporan live" data-fill="<?= $fill($s) ?>" data-live-edit><?= icon('pencil', 'h-4 w-4') ?> Ubah</button>
									<button type="button" class="<?= UI_BTN_TEXT ?> text-ink-600 hover:text-red-700" data-confirm="Hapus laporan live <?= tanggal_indo(substr($s['mulai'], 0, 10), 'short').' '.jam($s['mulai']) ?>? Fotonya ikut terhapus."
										data-confirm-title="Hapus laporan live" data-confirm-ok="Hapus" data-confirm-url="pdc/live/hapus" data-confirm-data="<?= json_attr(array('id' => (int) $s['id'])) ?>" data-live-delete>Hapus</button>
								<?php endif; ?>
							</div>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	</div>
</section>
<?php endif; ?>

<?php if ($own && $accounts && ! $locked) $this->load->view('pdc/_live_form', array('accounts' => $accounts)); ?>
