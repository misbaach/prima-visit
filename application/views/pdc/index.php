<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Beranda Primaderma Center — ringkasan modul lain (revisi 22 Des 2026, docs/keputusan/2026-12-22-beranda-pdc.md; tata letak mengikuti
 * contoh tampilan pemilik). Akun berperan PDC melihat halaman ini sebagai Dashboard. Isi mengikuti izin ($can,
 * Pdc_home_model::PERMS); bagian tanpa izin bernilai NULL. Urutan:
 * 1. Judul: nama toko ($store) · "Primaderma Center" · tanggal (+ tombol Ringkasan mingguan bagi pdc.sales, Analitik tahap H);
 *    peringatan bila toko PDC belum dibuat.
 * 2. Perlu tindakan hari ini (tanpa kartu) + tombol "Mulai follow up" (Tugas Hari Ini): follow up jatuh tempo, tiap bagian Tugas
 *    Hari Ini, pembeli tanpa nomor ($service), tester ($testers). Baris bernilai 0 disembunyikan; semua 0 → "Semua beres hari ini".
 * 3. Deret angka (satu kartu): omzet hari ini, omzet bulan ini (vs 1 s.d. tanggal yang sama bulan lalu), transaksi bulan ini
 *    ($sales, pdc.sales) — tanpa pdc.sales: follow up jatuh tempo — lalu cek kulit bulan ini ($skin, pdc.linevu).
 * 4. Omzet toko per bulan (views/pdc/_omzet_bulanan.php) | Pelanggan per segmen (bilah berwarna + daftar).
 * 5. Produk terlaris bulan ini (batang nilai) | Aktivitas lain (follow up 30 hari, live selling).
 * Sinkron Jubelio & toko/tim tidak di sini (Pengaturan → Sinkronisasi / Toko & Tim).
 */
$today  = date('Y-m-d');
$link   = function ($url, $label = 'Lihat semua') { return '<a class="'.UI_LINK.'" href="'.site_url($url).'">'.$label.'</a>'; };
$h2     = 'text-base font-semibold text-ink-900';
$card   = UI_CARD.' p-5 sm:p-6';
$chev   = icon('chevron-right', 'h-4 w-4 shrink-0 text-ink-500');

/* Deret angka: [kunci, label, nilai HTML, keterangan HTML] */
$stats = array();
if ($sales){
	$b = $sales['bulan']; $prev = $sales['bulan_lalu']['omzet']; $since = '1–'.tanggal_indo($sales['sampai_lalu'], 'short');
	$d = $prev > 0 ? (int) round(($b['omzet'] - $prev) / $prev * 100) : NULL;
	$vs = $d === NULL ? $since.' belum ada penjualan' : '<span class="font-medium '.($d < 0 ? 'text-red-700' : ($d > 0 ? 'text-brand-mint-800' : 'text-ink-600'))
		.'" data-trend="'.$d.'">'.($d ? '<span aria-hidden="true">'.($d < 0 ? '↓' : '↑').'</span><span class="sr-only">'.($d < 0 ? 'turun' : 'naik').'</span> ' : '')
		.($d ? abs($d).'% dibanding ' : 'Sama dengan ').$since.'</span>';
	$stats[] = array('omzet_hari', 'Omzet hari ini', rupiah($sales['hari']['omzet']), angka($sales['hari']['transaksi']).' transaksi');
	$stats[] = array('omzet_bulan', 'Omzet bulan ini', rupiah($b['omzet']), $vs);
	$stats[] = array('transaksi_bulan', 'Transaksi bulan ini', angka($b['transaksi']), angka($b['baru']).' pelanggan baru');
} elseif ($service){
	$stats[] = array('follow_up', 'Follow up jatuh tempo', angka($service['due']), $service['due'] ? 'Perlu dikirim hari ini' : 'Tidak ada yang tertunda');
}
if ($skin) $stats[] = array('cek_kulit', 'Cek kulit bulan ini', angka($skin['pemeriksaan']), angka($skin['pelanggan']).' pelanggan');
$stat_cols = count($stats) >= 4 ? 'lg:grid-cols-4' : (count($stats) === 3 ? 'sm:grid-cols-3' : '');

/* Perlu tindakan hari ini: [kunci, judul, keterangan, jumlah, url] */
$todo = array();
if ($service){
	$todo[] = array('follow_up', 'Follow up jatuh tempo', 'Pesan WhatsApp yang direncanakan sampai hari ini', $service['due'], 'pdc/follow-up?tab=jatuh_tempo');
	foreach ($service['tasks'] as $type => $t) $todo[] = array($type, $t[0], $t[1], $t[2], 'pdc/tugas?bagian='.$type);
	$todo[] = array('tanpa_nomor', 'Pembeli tanpa nomor', 'Transaksi kasir yang belum dikaitkan ke pelanggan', $service['unlinked'], 'pdc/tanpa-nomor');
}
if ($testers !== NULL) $todo[] = array('tester', 'Tester perlu tindakan', 'Hampir atau lewat exp, bermasalah, atau lama tidak dicek',
	$testers, 'pdc/tester?perlu=1');
$open = array_values(array_filter($todo, function ($r) { return $r[3] > 0; }));

/* Pelanggan per segmen — warna kategori (urutan Rfm_segment::SEGMENTS: setia → tidak aktif) */
$seg_colors = array('setia' => 'bg-green-700', 'potensial' => 'bg-lime-500', 'baru' => 'bg-sky-500', 'perhatian' => 'bg-amber-500',
	'hampir_hilang' => 'bg-orange-500', 'tidak_aktif' => 'bg-line-300');
$wide = $sales ? 'lg:col-span-2' : 'lg:col-span-3';
?>

<header class="mb-8 flex flex-wrap items-end justify-between gap-4">
	<div>
		<?php if ($store): ?><p class="text-sm text-ink-600" data-pdc-home-store><?= html_escape(mb_convert_case($store['nama_toko'], MB_CASE_TITLE, 'UTF-8')) ?></p><?php endif; ?>
		<h1 class="mt-1 text-2xl font-semibold tracking-tight text-ink-900 sm:text-3xl">Primaderma Center</h1>
		<p class="mt-1 text-sm text-ink-600" data-pdc-home-date><?= tanggal_indo($today) ?></p>
	</div>
	<?php if ($sales): ?><a href="<?= site_url('pdc/ringkasan') ?>" class="<?= UI_BTN ?>" data-pdc-home-weekly><?= icon('chart', 'h-4 w-4') ?> Ringkasan mingguan</a><?php endif; ?>
</header>

<div class="space-y-8" data-pdc-home>

<?php if ( ! $store): ?>
	<div class="flex flex-wrap items-center justify-between gap-3 rounded-md border border-brand-peach-300 bg-brand-peach-100 px-4 py-3 text-sm text-brand-peach-800"
		role="status" data-pdc-home-store-missing>
		<p class="flex gap-2"><?= icon('warning', 'mt-0.5 h-4 w-4 shrink-0') ?>
			<span><b class="font-semibold">Belum ada toko Primaderma Center.</b>
				<?= $can['pdc.settings'] ? 'Isi data toko di Pengaturan → Toko &amp; Tim.' : 'Hubungi Admin untuk membuat toko Primaderma Center.' ?></span></p>
		<?php if ($can['pdc.settings']): ?><?= $link('pdc/pengaturan/toko', 'Isi data toko') ?><?php endif; ?>
	</div>
<?php endif; ?>

<?php if ($todo): ?>
	<section aria-labelledby="pdc-home-todo-title" data-pdc-home-todo>
		<div class="flex flex-wrap items-center justify-between gap-3 pb-4">
			<h2 id="pdc-home-todo-title" class="<?= $h2 ?>">Perlu tindakan hari ini</h2>
			<?php if ($service): ?><a href="<?= site_url('pdc/tugas') ?>" class="<?= UI_BTN_PRIMARY ?>" data-pdc-home-start>Mulai follow up</a><?php endif; ?>
		</div>
		<?php if ( ! $open): ?>
			<p class="flex items-center gap-3 border-t border-line-200 py-5 text-sm text-ink-700" role="status" data-pdc-home-todo-done>
				<span class="grid h-9 w-9 shrink-0 place-items-center rounded-full bg-brand-mint-50 text-brand-mint-800"><?= icon('check', 'h-5 w-5') ?></span>
				<span><b class="font-semibold text-ink-900">Semua beres hari ini.</b> Tidak ada follow up, tugas, atau tester yang menunggu.</span>
			</p>
		<?php else: ?>
			<ul class="divide-y divide-line-200 border-t border-line-200">
				<?php foreach ($open as $r): ?>
					<li data-pdc-home-todo-item="<?= $r[0] ?>">
						<a href="<?= site_url($r[4]) ?>" class="-mx-2 flex min-h-11 items-center gap-4 rounded-md px-2 py-3.5 transition-colors hover:bg-paper">
							<span class="min-w-0 flex-1">
								<span class="block text-sm font-semibold text-ink-900"><?= html_escape($r[1]) ?></span>
								<span class="mt-0.5 block text-sm text-ink-600"><?= html_escape($r[2]) ?></span>
							</span>
							<span class="shrink-0 text-sm font-semibold tabular <?= $r[0] === 'follow_up' ? 'rounded-full bg-brand-pink-100 px-2.5 py-0.5 text-accent' : 'text-ink-900' ?>"
								data-pdc-home-todo-count><?= angka($r[3]) ?></span>
							<?= $chev ?>
						</a>
					</li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>
	</section>
<?php endif; ?>

<?php if ($stats): ?>
	<section aria-label="Angka utama" class="grid grid-cols-2 gap-px overflow-hidden rounded-lg border border-line-200 bg-line-200 <?= $stat_cols ?>" data-pdc-home-stats>
		<?php foreach ($stats as $i => $st): ?>
			<div class="bg-white px-5 py-5 sm:px-6<?= count($stats) % 2 && $i === count($stats) - 1 ? ' col-span-2 sm:col-span-1' : '' ?>" data-pdc-home-stat="<?= $st[0] ?>">
				<p class="text-sm text-ink-600"><?= $st[1] ?></p>
				<p class="mt-1.5 whitespace-nowrap text-xl font-semibold tabular tracking-tight text-ink-900 sm:text-3xl"><?= $st[2] ?></p>
				<p class="mt-1.5 text-sm text-ink-600"><?= $st[3] ?></p>
			</div>
		<?php endforeach; ?>
	</section>
<?php endif; ?>

<?php if ($sales || $service || $live): ?>
<div class="grid grid-cols-1 items-stretch gap-6 lg:grid-cols-5">
	<?php if ($sales): ?>
		<div class="lg:col-span-3"><?php $this->load->view('pdc/_omzet_bulanan', array('months' => $sales['bulanan'], 'attr' => 'data-pdc-home-chart-card')); ?></div>
	<?php endif; ?>

	<?php if ($service): $seg = $service['segments']; $all = max(1, $seg['']); ?>
		<section class="<?= $card ?> <?= $wide ?>" aria-labelledby="pdc-home-cust-title" data-pdc-home-card="pelanggan">
			<div class="flex items-center justify-between gap-3">
				<h2 id="pdc-home-cust-title" class="<?= $h2 ?>">Pelanggan <span class="font-medium tabular text-ink-600" data-pdc-home-cust-total><?= angka($seg['']) ?></span></h2>
				<?= $link('customer?daftar=pdc') ?>
			</div>
			<div class="mt-4 flex h-2 gap-0.5 overflow-hidden rounded-full bg-line-100" aria-hidden="true">
				<?php foreach ($seg_colors as $code => $color): if ( ! $seg[$code]) continue; ?>
					<span class="<?= $color ?>" style="width: <?= $seg[$code] / $all * 100 ?>%"></span>
				<?php endforeach; ?>
			</div>
			<ul class="mt-3">
				<?php foreach (Rfm_segment::SEGMENTS as $code => $sg): ?>
					<li>
						<a href="<?= site_url('customer?daftar=pdc&segmen='.$code) ?>" class="-mx-2 flex min-h-11 items-center gap-3 rounded-md px-2 text-sm transition-colors hover:bg-paper"
							data-pdc-home-segment="<?= $code ?>">
							<span class="h-2 w-2 shrink-0 rounded-full <?= $seg_colors[$code] ?>" aria-hidden="true"></span>
							<span class="flex-1 text-ink-900"><?= html_escape($sg[0]) ?></span>
							<span class="font-semibold tabular text-ink-900" data-pdc-home-segment-count><?= angka($seg[$code]) ?></span>
						</a>
					</li>
				<?php endforeach; ?>
			</ul>
		</section>
	<?php endif; ?>

	<?php if ($sales): $max = $sales['top'] ? max(1, (float) $sales['top'][0]['nilai']) : 1; ?>
		<section class="<?= $card ?> lg:col-span-3" aria-labelledby="pdc-home-top-title" data-pdc-home-card="penjualan">
			<div class="flex items-center justify-between gap-3">
				<h2 id="pdc-home-top-title" class="<?= $h2 ?>">Produk terlaris bulan ini</h2>
				<?= $link('pdc/penjualan') ?>
			</div>
			<?php if ( ! $sales['top']): ?>
				<p class="mt-4 border-t border-line-200 pt-4 text-sm text-ink-600">Belum ada penjualan bulan ini.</p>
			<?php else: ?>
				<ol class="mt-3 divide-y divide-line-200 border-t border-line-200">
					<?php foreach ($sales['top'] as $it): ?>
						<li class="py-3.5 text-sm" data-pdc-home-top-item>
							<p class="flex items-baseline justify-between gap-4">
								<span class="min-w-0 truncate text-ink-900"><?= html_escape($it['nama']) ?></span>
								<span class="shrink-0 font-semibold tabular text-ink-900"><?= rupiah_singkat($it['nilai']) ?></span>
							</p>
							<p class="mt-2 flex items-center gap-3">
								<span class="h-1.5 flex-1 overflow-hidden rounded-full bg-line-100" aria-hidden="true">
									<span class="block h-full rounded-full bg-viz-series" style="width: <?= $it['nilai'] / $max * 100 ?>%"></span></span>
								<span class="w-14 shrink-0 text-right tabular text-ink-600"><?= angka($it['qty']) ?> pcs</span>
							</p>
						</li>
					<?php endforeach; ?>
				</ol>
			<?php endif; ?>
		</section>
	<?php endif; ?>

	<?php if ($service || $live): ?>
		<section class="<?= $card ?> lg:col-span-2" aria-labelledby="pdc-home-more-title" data-pdc-home-card="aktivitas">
			<h2 id="pdc-home-more-title" class="<?= $h2 ?>">Aktivitas lain</h2>
			<ul class="mt-3 divide-y divide-line-200 border-t border-line-200">
				<?php if ($service): $rc = $service['recap']; ?>
					<li><a href="<?= site_url('pdc/follow-up') ?>" class="-mx-2 flex min-h-11 items-center gap-3 rounded-md px-2 py-3.5 transition-colors hover:bg-paper">
						<span class="min-w-0 flex-1"><span class="block text-sm font-semibold text-ink-900">Follow up <?= Pdc_followup_model::RECAP_DAYS ?> hari</span>
							<span class="mt-0.5 block text-sm text-ink-600" data-pdc-home-activity="follow_up"><?= angka((int) $rc['terkirim']) ?> terkirim,
								<?= angka((int) $rc['membeli']) ?> membeli, <?= rupiah($rc['nilai']) ?></span></span><?= $chev ?></a></li>
				<?php endif; ?>
				<?php if ($live): ?>
					<li><a href="<?= site_url('pdc/live') ?>" class="-mx-2 flex min-h-11 items-center gap-3 rounded-md px-2 py-3.5 transition-colors hover:bg-paper">
						<span class="min-w-0 flex-1"><span class="block text-sm font-semibold text-ink-900" data-pdc-home-live-title><?= $live['sendiri'] ? 'Live selling saya' : 'Live selling tim' ?></span>
							<span class="mt-0.5 block text-sm text-ink-600" data-pdc-home-activity="live"><?= $live['sesi']
								? angka($live['sesi']).' sesi · '.jam_menit($live['detik']).' · '.rupiah($live['omzet'])
									.($live['kurang'] ? ' · '.angka($live['kurang']).' hari di bawah target' : '')
								: 'Belum ada sesi bulan ini' ?></span></span><?= $chev ?></a></li>
				<?php endif; ?>
			</ul>
		</section>
	<?php endif; ?>
</div>
<?php endif; ?>

</div>
