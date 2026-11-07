<?php 

defined('BASEPATH') OR exit('No direct script access allowed');

$actions = '<a href="'.site_url('permohonan/pdf/'.$r['id']).'" class="'.UI_BTN.'" data-pdf>'.icon('download', 'h-4 w-4').' Ekspor PDF</a>';
$fmt = function ($dt) { return $dt ? tanggal_indo(substr($dt, 0, 10), 'short').' '.substr($dt, 11, 5) : ''; };
$step_title = $step_labels;
$timeline = array(array('judul' => 'Diajukan', 'state' => 'done', 'ket' => $r['ba_nama'].' (Beauty Advisor) · '.$fmt($r['dibuat_pada'])));

foreach ($r['steps'] as $step){
	$t = array('judul' => $step === 'TOKO' ? 'Tanda tangan toko' : 'Validasi '.$step_title[$step], 'state' => 'todo', 'ket' => '');
	$a = isset($r['approvals'][$step]) ? $r['approvals'][$step] : NULL;
	if ($step === 'TOKO' && $r['ttd_toko_pada']){
		$t['state'] = 'done';
		$t['ket']   = $r['ttd_toko_nama'].($r['ttd_toko_jabatan'] ? ', '.$r['ttd_toko_jabatan'] : '').' · '.$fmt($r['ttd_toko_pada']);
	}
	elseif ($a){
		$t['state'] = $a['keputusan'] === 'Disetujui' ? 'done' : 'rejected';
		$t['ket']   = ($a['keputusan'] === 'Disetujui' ? 'Disetujui' : 'Ditolak').' oleh '.$a['nama_lengkap'].' · '.$fmt($a['waktu']).( ! empty($a['lewat_link']) ? ' · lewat link WhatsApp' : '');
	}
	elseif ($r['status'] === 'Menunggu' && $r['tahap'] === $step){
		$t['state'] = 'current';
		$names = $step === 'TOKO' ? array() : array_column($r['penanggung'][$step], 'nama');
		$t['ket']   = $step === 'TOKO' ? 'Menunggu tanda tangan pihak '.$r['nama_toko'].' (lewat '.$r['ba_nama'].')' : 'Menunggu '.($names ? implode(', ', $names) : 'Admin Primaderma');
	}
	elseif ($r['status'] !== 'Menunggu'){
		$t['state'] = 'skip';
		$t['ket']   = $r['status'] === 'Ditolak' ? 'Tidak dilanjutkan' : 'Tidak tercatat (surat lama)';
	}
	$timeline[] = $t;
}

if ($r['jalur'] === 'jual'){
	$last = $r['emails'] ? $r['emails'][0] : NULL;
	$timeline[] = array('judul' => 'Dikirim ke distributor', 'state' => $last && $last['status'] !== 'Gagal' ? 'done' : ($last ? 'rejected' : ($r['status'] === 'Ditolak' ? 'skip' : 'todo')),
		'ket' => $last ? $last['status'].' · '.$fmt($last['dibuat_pada']) : 'Otomatis setelah tanda tangan toko');
	$timeline[] = array('judul' => 'Barang diterima di toko', 'state' => $r['diterima_pada'] ? 'done' : ($r['status'] === 'Ditolak' ? 'skip' : 'todo'),
		'ket' => $r['diterima_pada'] ? 'Dicatat '.$r['penerima_barang'].' · '.$fmt($r['diterima_pada']) : ($r['status'] === 'Disetujui' ? 'Menunggu barang dicatat masuk oleh Admin Wilayah' : ''));
}

else{
	$timeline[] = array('judul' => 'Tester/sample diterima di toko', 'state' => $r['diterima_pada'] ? 'done' : ($r['status'] === 'Ditolak' ? 'skip' : 'todo'),
		'ket' => $r['diterima_pada'] ? 'Dicatat '.$r['penerima_barang'].' · '.$fmt($r['diterima_pada']) : ($r['status'] === 'Disetujui' ? 'Menunggu dicatat diterima oleh BA / Team Leader' : ''));
}

$dot = array(
	'done'     => array('bg-brand-mint-100 text-brand-mint-800 ring-brand-mint-300', 'check'),
	'current'  => array('bg-brand-peach-100 text-brand-peach-800 ring-brand-peach-300', 'clock'),
	'rejected' => array('bg-brand-pink-100 text-brand-pink-800 ring-brand-pink-700/50', 'x'),
	'todo'     => array('bg-white text-ink-500 ring-line-300', 'minus-circle'),
	'skip'     => array('bg-line-100 text-ink-500 ring-line-300', 'minus-circle'),
);

$now = NULL;
foreach ($timeline as $t) if ( ! $now && in_array($t['state'], array('current', 'rejected'), TRUE)) $now = $t;
foreach ($timeline as $t) if ( ! $now && $t['state'] === 'todo') $now = array('judul' => 'Berikutnya: '.$t['judul']) + $t;
$now   = $now ?: end($timeline);
$done  = count(array_filter($timeline, function ($t) { return $t['state'] === 'done'; }));
$bar   = array('done' => 'bg-brand-mint-500', 'current' => 'bg-brand-peach-500', 'rejected' => 'bg-brand-pink-700', 'todo' => 'bg-line-200', 'skip' => 'bg-line-200');
$per_jenis = array();
foreach ($r['items'] as $it) $per_jenis[$it['jenis']][] = $it;
$photo_of  = array_column(array_filter($lampiran, function ($l) { return strpos($l['jenis'], 'tester') === 0; }), 'url', 'jenis');
$reasons   = Stock_request_model::TESTER_REASONS;
$sticky    = $can_decide || $can_store;
$has_task  = $sticky || $link_mr || $can_receive || $can_receive_tester;
?>

<?= page_header('Surat '.$r['nomor'], 'Dari '.$r['ba_nama'].' · '.$r['nama_toko'].', '.$r['nama_kota'], $actions) ?>

<div class="grid grid-cols-1 gap-6 xl:grid-cols-[minmax(0,1fr)_22rem] <?= $sticky ? 'pb-20 xl:pb-0' : '' ?>">
	<aside class="min-w-0 space-y-4 md:grid md:grid-cols-2 md:items-start md:gap-4 md:space-y-0 xl:sticky xl:top-20 xl:col-start-2 xl:row-start-1 xl:block xl:max-h-[calc(100vh-6rem)] xl:space-y-4 xl:self-start xl:overflow-y-auto xl:pb-1 scrollbar-thin" data-surat-aside>
		<section class="<?= UI_CARD ?> p-5" aria-labelledby="status-title" data-status-card>
			<div class="flex flex-wrap items-center justify-between gap-2">
				<h2 id="status-title" class="sr-only">Status surat</h2>
				<span data-status><?= status_badge($r['label']) ?></span>
				<span class="text-xs text-ink-600 tabular" data-step-count><?= $done ?> dari <?= count($timeline) ?> langkah selesai</span>
			</div>
			<p class="mt-3 text-base font-semibold <?= $now['state'] === 'rejected' ? 'text-brand-pink-800' : 'text-ink-900' ?>" data-now><?= html_escape($now['judul']) ?></p>
			<?php if ($now['ket'] !== ''): ?><p class="mt-0.5 text-sm text-ink-600"><?= html_escape($now['ket']) ?></p><?php endif; ?>
			<div class="mt-4 flex gap-1" aria-hidden="true"><?php foreach ($timeline as $t): ?><span class="h-1.5 flex-1 rounded-full <?= $bar[$t['state']] ?>"></span><?php endforeach; ?></div>
			<p class="mt-3 text-xs text-ink-600">Jalur <b class="font-medium text-ink-900"><?= $r['jalur'] === 'jual' ? 'Produk Jual' : 'Tester & Sample' ?></b> · <?= count($r['steps']) ?> tahap persetujuan<?= ! empty($r['tanpa_tl']) ? ' · tanpa Team Leader (kota belum punya Team Leader saat surat dibuat)' : '' ?></p>
			<?php if ($r['status'] === 'Ditolak'): ?>
				<p class="mt-3 rounded-lg bg-red-50 p-3 text-sm text-red-800" data-alasan><span class="font-medium">Alasan penolakan:</span> <?= nl2br(html_escape($r['alasan_penolakan'])) ?></p>
			<?php endif; ?>
			<details class="group mt-3 border-t border-line-200 pt-1"<?= $has_task ? '' : ' data-open-xl' ?> data-alur>
				<summary class="flex min-h-11 cursor-pointer list-none items-center justify-between gap-2 text-sm font-medium text-ink-900 lg:min-h-10 [&::-webkit-details-marker]:hidden">
					Alur surat <?= icon('chevron-down', 'h-4 w-4 text-ink-500 transition-transform group-open:rotate-180') ?>
				</summary>
				<ol class="mt-2 space-y-3" data-timeline>
					<?php foreach ($timeline as $i => $t): list($cls, $ic) = $dot[$t['state']]; ?>
						<li class="relative flex gap-3" data-step-state="<?= $t['state'] ?>">
							<?php if ($i < count($timeline) - 1): ?><span class="absolute left-[13px] top-7 h-[calc(100%-12px)] w-px bg-line-200" aria-hidden="true"></span><?php endif; ?>
							<span class="relative grid h-7 w-7 shrink-0 place-items-center rounded-full ring-1 ring-inset <?= $cls ?>" aria-hidden="true"><?= icon($ic, 'h-3.5 w-3.5') ?></span>
							<div class="min-w-0 pb-1 text-sm">
								<p class="font-medium <?= $t['state'] === 'current' ? 'text-brand-peach-800' : 'text-ink-900' ?>"><?= html_escape($t['judul']) ?><span class="sr-only"> — <?= array('done' => 'selesai', 'current' => 'sedang berjalan', 'rejected' => 'ditolak', 'todo' => 'belum', 'skip' => 'dilewati')[$t['state']] ?></span></p>
								<?php if ($t['ket'] !== ''): ?><p class="text-xs text-ink-600"><?= html_escape($t['ket']) ?></p><?php endif; ?>
							</div>
						</li>
					<?php endforeach; ?>
				</ol>
			</details>
		</section>

		<?php if ($can_decide): ?>
			<section class="<?= UI_CARD ?> p-5" data-decide>
				<h2 class="text-base font-semibold text-ink-900">Validasi sebagai <?= $step_title[$r['tahap']] ?></h2>
				<?php if ($my_ttd): ?>
					<p class="mt-1 text-sm text-ink-600">Tanda tangan Anda akan dibubuhkan pada surat ini:</p>
					<div class="mt-3 grid h-24 place-items-center rounded-lg border border-dashed border-line-300 bg-paper p-2">
						<img src="<?= $my_ttd ?>" alt="Tanda tangan Anda" class="max-h-20 max-w-full object-contain" data-my-ttd>
					</div>
					<p class="mt-1 text-right text-xs"><a href="<?= site_url('akun/tanda_tangan') ?>" class="font-medium text-accent-strong hover:text-brand-pink-800">Ganti tanda tangan</a></p>
				<?php else: ?>
					<p class="mt-2 rounded-lg bg-brand-peach-50 p-3 text-sm text-brand-peach-800" data-no-ttd>Anda belum mengunggah tanda tangan. <a href="<?= site_url('akun/tanda_tangan') ?>" class="font-medium underline">Unggah tanda tangan</a> terlebih dahulu untuk menyetujui surat.</p>
				<?php endif; ?>
				<?php
				$i_step = array_search($r['tahap'], $r['steps'], TRUE);
				$next   = isset($r['steps'][$i_step + 1]) ? $r['steps'][$i_step + 1] : NULL;
				$after  = $next === NULL ? 'Surat selesai disetujui.' : ($next === 'TOKO' ? 'Surat lanjut ke tanda tangan toko oleh '.$r['ba_nama'].'.' : 'Surat lanjut ke '.$step_title[$next].'.');
				?>
				<?php if ($periksa): ?>
					<label class="mt-4 flex cursor-pointer items-start gap-3 rounded-lg border border-line-200 bg-paper p-3 text-sm text-ink-700" data-periksa>
						<input type="checkbox" class="mt-0.5 h-5 w-5 shrink-0" data-periksa-check>
						<span>Lampiran sudah saya periksa: <?= html_escape(strtolower(implode(' dan ', array_column($lampiran, 'judul')))) ?> terbaca dan sesuai dengan isi surat ini.</span>
					</label>
					<p class="mt-2 text-xs text-ink-600">Lampiran tidak jelas atau tidak sesuai? Tolak surat ini — <?= html_escape($r['ba_nama']) ?> membuat surat baru dengan lampiran yang benar.</p>
				<?php endif; ?>
				<div class="mt-4 grid grid-cols-2 gap-2" data-action-target>
					<button type="button" class="<?= UI_BTN_DANGER_OUTLINE ?>" data-modal-open="#reject-modal"><?= icon('x-circle', 'h-4 w-4') ?> Tolak</button>
					<button type="button" class="<?= UI_BTN_PRIMARY ?>" <?= $my_ttd && ! $periksa ? '' : 'disabled' ?> data-approve <?= $periksa ? 'data-needs-check' : '' ?>
						data-confirm="Surat <?= html_escape($r['nomor']) ?> disetujui dengan tanda tangan Anda. <?= html_escape($after) ?>"
						data-confirm-tone="primary" data-confirm-title="Setujui surat permohonan?" data-confirm-ok="Setujui &amp; Tanda Tangani" data-confirm-url="permohonan/setujui/<?= $r['id'] ?>"><?= icon('check-circle', 'h-4 w-4') ?> Setujui</button>
				</div>
			</section>
		<?php endif; ?>

		<?php if ($can_store): ?>
			<section class="<?= UI_CARD ?> p-5" data-store-sign>
				<h2 class="text-base font-semibold text-ink-900">Tanda tangan toko</h2>
				<p class="mt-1 text-sm text-ink-600">Surat sudah disetujui <?= empty($r['tanpa_tl']) ? 'Team Leader, ' : '' ?>Manager Retail, dan Admin Wilayah. Minta pemilik / PIC <b class="font-medium text-ink-900"><?= html_escape($r['nama_toko']) ?></b> menandatangani langsung di layar.</p>
				<button type="button" class="<?= UI_BTN_PRIMARY ?> mt-4 w-full" data-modal-open="#store-sign-modal" data-action-target><?= icon('pencil', 'h-4 w-4') ?> Minta tanda tangan toko</button>
				<p class="mt-2 text-xs text-ink-600">Setelah ditandatangani, surat otomatis dikirim ke email distributor &amp; Admin Wilayah.</p>
			</section>
		<?php endif; ?>

		<?php if ($link_mr): $live = $link_mr['aktif'] && $link_mr['aktif']['url'] ? $link_mr['aktif'] : NULL; ?>
		<section class="<?= UI_CARD ?> p-5" data-link-mr>
			<h2 class="text-base font-semibold text-ink-900">Link TTD Manager Retail</h2>
			<p class="mt-1 text-sm text-ink-600">Manager Retail bisa menyetujui tanpa login: buka link, periksa surat, masukkan PIN TTD-nya. Berlaku 48 jam, sekali pakai.</p>
			<?php if ($link_mr['aktif'] && ! $live): ?>
				<p class="mt-3 rounded-lg bg-paper p-3 text-xs text-ink-700" data-link-legacy>Link lama untuk <b class="font-medium"><?= html_escape($link_mr['aktif']['mr_nama']) ?></b> (berlaku sampai <?= $fmt($link_mr['aktif']['berlaku_sampai']) ?>) tidak bisa disalin ulang. Membuat link baru membatalkannya.</p>
			<?php endif; ?>
			<?php if ($live): ?>
			<?php elseif ( ! $link_mr['kandidat']): ?>
				<p class="mt-3 text-sm font-medium text-brand-peach-800">Belum ada akun Manager Retail aktif untuk wilayah surat ini.</p>
			<?php else: ?>
			<form action="<?= site_url('permohonan/buat_link/'.$r['id']) ?>" data-ajax-form data-reset="false" data-reload="false" data-link-form class="mt-3 space-y-3">
				<div data-field>
					<label for="link-mr" class="<?= UI_LABEL ?>">Kirim ke</label>
					<select id="link-mr" name="mr_id" class="<?= UI_INPUT ?>">
						<?php foreach ($link_mr['kandidat'] as $k): ?>
							<option value="<?= (int) $k['id'] ?>" <?= $k['punya_pin'] && $k['punya_ttd'] ? '' : 'disabled' ?>><?= html_escape($k['nama_lengkap']) ?><?= $k['punya_pin'] ? ($k['punya_ttd'] ? '' : ' — belum punya tanda tangan') : ' — belum membuat PIN TTD' ?></option>
						<?php endforeach; ?>
					</select>
				</div>
				<button type="submit" class="<?= UI_BTN ?> w-full"><?= icon('send', 'h-4 w-4') ?> Buat link</button>
			</form>
			<?php endif; ?>
			<div class="mt-3 space-y-2 <?= $live ? '' : 'hidden' ?>" data-link-result<?= $live ? ' data-link-active' : '' ?>>
				<p class="rounded-lg bg-brand-mint-50 px-3 py-2 text-sm text-brand-mint-800" data-link-info><?= $live ? html_escape('Link aktif untuk '.$live['mr_nama'].' · berlaku sampai '.$fmt($live['berlaku_sampai'])) : '' ?></p>
				<label for="link-url" class="<?= UI_LABEL ?>">Link persetujuan</label>
				<div class="flex gap-2">
					<input id="link-url" type="text" readonly value="<?= $live ? html_escape($live['url']) : '' ?>" class="<?= UI_INPUT ?> min-w-0 flex-1 font-mono text-xs" data-link-url>
					<button type="button" class="<?= UI_BTN_PRIMARY ?> shrink-0" data-link-copy><?= icon('document', 'h-4 w-4') ?> Salin</button>
				</div>
				<p class="text-xs text-ink-600">Kirim lewat chat pribadi, jangan ke grup. Link baru bisa dibuat setelah link ini kedaluwarsa, dipakai, atau hangus karena PIN salah 5×.</p>
			</div>
		</section>
		<?php endif; ?>

		<?php if ($can_receive): ?>
		<section class="<?= UI_CARD ?> p-5" data-receive>
			<h2 class="text-base font-semibold text-ink-900">Barang sudah datang?</h2>
			<p class="mt-1 text-sm text-ink-600">Catat barang masuk ke stok <?= html_escape($r['nama_toko']) ?> — jumlah terisi sesuai surat ini dan bisa diubah bila kiriman tidak lengkap.</p>
			<a href="<?= site_url('stok/masuk').'?toko='.(int) $r['store_id'].'&surat='.(int) $r['id'] ?>" class="<?= UI_BTN_PRIMARY ?> mt-4 w-full"><?= icon('plus', 'h-4 w-4') ?> Catat barang masuk</a>
		</section>
		<?php endif; ?>

		<?php if ($can_receive_tester): ?>
		<section class="<?= UI_CARD ?> p-5" data-receive-tester>
			<h2 class="text-base font-semibold text-ink-900">Tester/sample sudah sampai?</h2>
			<p class="mt-1 text-sm text-ink-600">Catat saat barangnya diterima di <?= html_escape($r['nama_toko']) ?>. Tester di surat ini otomatis tercatat baru (kondisi "Masih banyak"). Serahkan wadah tester lama ke Team Leader.</p>
			<button type="button" class="<?= UI_BTN_PRIMARY ?> mt-4 w-full" data-confirm-url="permohonan/terima_tester/<?= (int) $r['id'] ?>" data-confirm-title="Tester/sample sudah diterima?"
				data-confirm-ok="Ya, sudah diterima" data-confirm="Tester/sample surat <?= html_escape($r['nomor']) ?> dicatat sudah sampai di <?= html_escape($r['nama_toko']) ?>. Pastikan wadah tester lama sudah diserahkan ke Team Leader."><?= icon('check', 'h-4 w-4') ?> Tester/sample sudah diterima</button>
		</section>
		<?php endif; ?>
	</aside>

	<div class="min-w-0 space-y-6 xl:col-start-1 xl:row-start-1" data-surat-main>
		<section class="<?= UI_CARD ?> xl:hidden" aria-labelledby="rincian-title" data-rincian>
			<div class="flex items-center justify-between gap-3 border-b border-line-200 px-5 py-4">
				<h2 id="rincian-title" class="text-base font-semibold text-ink-900">Rincian produk</h2>
				<span class="text-sm text-ink-600 tabular"><?= count($r['items']) ?> produk</span>
			</div>
			<?php foreach ($per_jenis as $jenis => $items): ?>
				<h3 class="bg-paper px-5 py-2 text-xs font-semibold uppercase tracking-wide text-ink-600"><?= $jenis === 'Jual' ? 'Produk Jual' : $jenis ?> · <?= count($items) ?></h3>
				<ul class="divide-y divide-line-100">
					<?php foreach ($items as $it):
						$note = $it['catatan'] !== NULL && $it['catatan'] !== '' ? $it['catatan'] : ( ! empty($it['alasan']) && isset($reasons[$it['alasan']]) ? $reasons[$it['alasan']] : '');
						$foto = isset($photo_of['tester'.$it['id']]) ? $photo_of['tester'.$it['id']] : NULL; ?>
						<li class="flex items-start gap-3 px-5 py-3" data-rincian-item>
							<div class="min-w-0 flex-1">
								<p class="text-sm font-medium text-ink-900" title="<?= html_escape($it['nama_produk']) ?>"><?= html_escape(nama_ringkas($it['nama_produk'])) ?></p>
								<?php if ($jenis === 'Jual' && $it['kode_barang']): ?><p class="font-mono text-xs text-ink-600"><?= html_escape($it['kode_barang']) ?></p><?php endif; ?>
								<?php if ($note !== ''): ?><p class="mt-0.5 text-xs text-ink-600"><?= html_escape($note) ?></p><?php endif; ?>
								<?php if ($foto): ?><a href="<?= $foto ?>" target="_blank" rel="noopener" class="<?= UI_LINK ?> text-xs"><?= icon('camera', 'h-4 w-4') ?> Foto tester lama</a><?php endif; ?>
							</div>
							<p class="shrink-0 text-right text-sm font-semibold text-ink-900 tabular"><?= number_format((int) $it['jumlah'], 0, ',', '.') ?> <span class="font-normal text-ink-600"><?= html_escape($it['satuan']) ?></span></p>
						</li>
					<?php endforeach; ?>
				</ul>
			<?php endforeach; ?>
		</section>

		<details class="<?= UI_CARD ?> group" data-open-xl data-surat-wrap>
			<summary class="flex min-h-11 cursor-pointer list-none items-center justify-between gap-3 px-5 py-3 text-base font-semibold text-ink-900 [&::-webkit-details-marker]:hidden">
				<span class="flex items-center gap-2"><?= icon('document', 'h-5 w-5 text-ink-500') ?> Surat lengkap <span class="text-sm font-normal text-ink-600">(format cetak)</span></span>
				<?= icon('chevron-down', 'h-4 w-4 text-ink-500 transition-transform group-open:rotate-180') ?>
			</summary>
			<div class="overflow-x-auto border-t border-line-200 p-4 sm:p-8" data-surat>
				<?= $surat ?>
			</div>
		</details>

		<?php if ($lampiran): ?>
			<section class="<?= UI_CARD ?> p-5" aria-labelledby="lampiran-title" data-lampiran-card>
				<h2 id="lampiran-title" class="flex items-center gap-2 text-base font-semibold text-ink-900"><?= icon('paperclip', 'h-5 w-5 text-ink-500') ?> Lampiran</h2>
				<p class="mt-1 text-xs text-ink-600">Tidak dicetak di surat. Ketuk foto untuk melihat ukuran penuh.</p>
				<div class="mt-3 grid grid-cols-2 gap-3 sm:grid-cols-4">
					<?php foreach ($lampiran as $l): ?>
						<a href="<?= $l['url'] ?>" target="_blank" rel="noopener" class="group block min-w-0" data-lampiran-item="<?= $l['jenis'] ?>">
							<img src="<?= $l['url'] ?>" alt="<?= html_escape($l['judul'].' surat '.$r['nomor']) ?>" loading="lazy" class="aspect-[3/4] w-full rounded-md border border-line-200 bg-line-100 object-cover transition-opacity group-hover:opacity-90">
							<span class="mt-1 block text-xs font-medium text-ink-700 group-hover:text-accent-strong"><?= html_escape($l['judul']) ?></span>
						</a>
					<?php endforeach; ?>
				</div>
			</section>
		<?php endif; ?>

		<?php if ($audit): ?><?php $this->load->view('permohonan/_tester_audit', array('audit' => $audit)); ?><?php endif; ?>

		<?php if ($r['jalur'] === 'jual' && ($r['emails'] || $can_email)): ?>
			<section class="<?= UI_CARD ?> p-5" data-email-log>
				<h2 class="text-base font-semibold text-ink-900">Email ke distributor</h2>
				<p class="mt-1 text-xs text-ink-600">Tujuan: <?= $penerima ? html_escape(implode(', ', $penerima)) : '<span class="font-medium text-red-700">belum ada — isi email distributor di Data Master → Kota</span>' ?></p>
				<?php if ($r['emails']): ?>
					<ul class="mt-3 space-y-2 text-sm">
						<?php foreach ($r['emails'] as $e): ?>
							<li class="rounded-lg bg-paper p-2.5">
								<div class="flex items-center justify-between gap-2">
									<?= status_badge($e['status']) ?>
									<span class="text-xs text-ink-600"><?= $fmt($e['dibuat_pada']) ?></span>
								</div>
								<p class="mt-1 break-words text-xs text-ink-700"><?= $e['status'] === 'Gagal' ? 'Gagal' : 'Ke' ?> <?= html_escape($e['penerima']) ?><?= $e['pengirim'] ? ' · oleh '.html_escape($e['pengirim']) : '' ?></p>
								<?php if ($e['keterangan']): ?><p class="mt-0.5 break-words text-xs text-ink-600"><?= html_escape($e['keterangan']) ?></p><?php endif; ?>
							</li>
						<?php endforeach; ?>
					</ul>
				<?php endif; ?>
				<?php if ($can_email): ?>
					<button type="button" class="<?= UI_BTN ?> mt-3 w-full" data-confirm="Kirim ulang surat <?= html_escape($r['nomor']) ?> (PDF) ke distributor &amp; Admin Wilayah?" data-confirm-tone="primary"
						data-confirm-title="Kirim ulang email?" data-confirm-ok="Kirim" data-confirm-url="permohonan/kirim_email/<?= $r['id'] ?>"><?= icon('send', 'h-4 w-4') ?> Kirim ulang email</button>
				<?php endif; ?>
			</section>
		<?php endif; ?>
	</div>
</div>

<?php if ($can_decide): ?>
<div id="reject-modal" class="fixed inset-0 z-50 hidden items-end justify-center bg-ink-900/40 p-4 sm:items-center" data-modal role="dialog" aria-modal="true" aria-labelledby="reject-title">
	<form class="w-full max-w-md rounded-lg bg-white shadow-xl" action="<?= site_url('permohonan/tolak/'.$r['id']) ?>" data-ajax-form>
		<div class="flex items-center justify-between border-b border-line-200 px-5 py-4">
			<h3 id="reject-title" class="text-base font-semibold text-ink-900">Tolak surat <?= html_escape($r['nomor']) ?></h3>
			<button type="button" class="<?= UI_ICON_BTN ?>" data-modal-close aria-label="Tutup"><?= icon('x', 'h-5 w-5') ?></button>
		</div>
		<div class="px-5 py-4" data-field>
			<label for="rj-alasan" class="<?= UI_LABEL ?>">Alasan penolakan <span class="text-red-600">*</span></label>
			<textarea id="rj-alasan" name="alasan" rows="4" required minlength="5" maxlength="1000" class="<?= UI_INPUT ?>" placeholder="Mis. Stok gudang tester sedang kosong, ajukan kembali minggu depan."></textarea>
			<p class="mt-1 text-xs text-ink-600">Surat berhenti di tahap ini. Alasan dikirim ke <?= html_escape($r['ba_nama']) ?> lewat notifikasi dan tercantum di surat.</p>
		</div>
		<div class="flex justify-end gap-2 border-t border-line-200 px-5 py-4">
			<button type="button" class="<?= UI_BTN ?>" data-modal-close>Batal</button>
			<button type="submit" class="<?= UI_BTN_DANGER ?>" data-modal-submit>Tolak Surat</button>
		</div>
	</form>
</div>
<?php endif; ?>

<?php if ($can_store): ?>
<div id="store-sign-modal" class="fixed inset-0 z-50 hidden items-end justify-center bg-ink-900/40 p-4 sm:items-center" data-modal role="dialog" aria-modal="true" aria-labelledby="store-sign-title">
	<form class="flex max-h-full w-full max-w-lg flex-col rounded-lg bg-white shadow-xl" action="<?= site_url('permohonan/ttd_toko/'.$r['id']) ?>" data-ajax-form data-store-sign-form>
		<div class="flex items-center justify-between border-b border-line-200 px-5 py-4">
			<h3 id="store-sign-title" class="text-base font-semibold text-ink-900">Tanda tangan <?= html_escape($r['nama_toko']) ?></h3>
			<button type="button" class="<?= UI_ICON_BTN ?>" data-modal-close aria-label="Tutup"><?= icon('x', 'h-5 w-5') ?></button>
		</div>
		<div class="scrollbar-thin space-y-4 overflow-y-auto px-5 py-4">
			<p class="rounded-lg bg-paper p-3 text-sm text-ink-700">Dengan menandatangani, pihak toko menyetujui permohonan <?= count($r['items']) ?> produk pada surat <b class="font-medium text-ink-900"><?= html_escape($r['nomor']) ?></b>.</p>
			<div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
				<div data-field>
					<label for="st-nama" class="<?= UI_LABEL ?>">Nama penanda tangan <span class="text-red-600">*</span></label>
					<input id="st-nama" name="nama" type="text" required minlength="3" maxlength="100" autocomplete="off" class="<?= UI_INPUT ?>" placeholder="Nama pemilik / PIC toko">
				</div>
				<div data-field>
					<label for="st-jabatan" class="<?= UI_LABEL ?>">Jabatan</label>
					<input id="st-jabatan" name="jabatan" type="text" maxlength="100" list="st-jabatan-list" class="<?= UI_INPUT ?>" placeholder="Mis. Pemilik toko">
					<datalist id="st-jabatan-list"><option value="Pemilik toko"><option value="Store manager"><option value="Kepala toko"><option value="Staf toko"></datalist>
				</div>
			</div>
			<div data-field>
				<div class="flex items-center justify-between">
					<span class="<?= UI_LABEL ?> mb-0" id="st-canvas-label">Tanda tangan <span class="text-red-600">*</span></span>
					<button type="button" class="inline-flex min-h-11 lg:min-h-9 items-center gap-1 rounded-md px-2 text-sm font-medium text-accent-strong hover:bg-brand-pink-50" data-sign-clear><?= icon('refresh', 'h-4 w-4') ?> Ulangi</button>
				</div>
				<div class="relative mt-1 rounded-lg border-2 border-dashed border-line-500 bg-white" data-sign-pad>
					<canvas class="block h-48 w-full touch-none rounded-lg" role="img" aria-labelledby="st-canvas-label" aria-describedby="st-canvas-help" data-sign-canvas></canvas>
					<span class="pointer-events-none absolute inset-x-6 bottom-10 border-b border-line-300" aria-hidden="true"></span>
					<span class="pointer-events-none absolute inset-0 grid place-items-center text-sm text-ink-500" data-sign-hint>Tanda tangan di sini</span>
				</div>
				<p class="mt-1 text-xs text-ink-600" id="st-canvas-help">Gunakan jari atau stylus. Tekan "Ulangi" bila salah.</p>
				<input type="hidden" name="ttd" data-sign-value>
			</div>
		</div>
		<div class="flex justify-end gap-2 border-t border-line-200 px-5 py-4">
			<button type="button" class="<?= UI_BTN ?>" data-modal-close>Batal</button>
			<button type="submit" class="<?= UI_BTN_PRIMARY ?>"><?= icon('check', 'h-4 w-4') ?> Simpan &amp; kirim</button>
		</div>
	</form>
</div>
<?php endif; ?>
<?php if ($sticky): ?>
<div class="fixed inset-x-0 bottom-[calc(4rem+env(safe-area-inset-bottom,0px))] z-20 hidden border-t border-line-300 bg-white/95 backdrop-blur md:bottom-0 md:left-24 xl:!hidden" data-action-bar>
	<div class="mx-auto flex max-w-3xl items-center gap-2 px-4 py-3 md:pb-[calc(0.75rem+env(safe-area-inset-bottom,0px))]">
		<?php if ($can_decide): ?>
			<p class="hidden min-w-0 flex-1 truncate text-sm text-ink-700 sm:block">Validasi sebagai <b class="font-medium text-ink-900"><?= $step_title[$r['tahap']] ?></b></p>
			<button type="button" class="<?= UI_BTN_DANGER_OUTLINE ?> flex-1 sm:flex-none" data-modal-open="#reject-modal"><?= icon('x-circle', 'h-4 w-4') ?> Tolak</button>
			<button type="button" class="<?= UI_BTN_PRIMARY ?> flex-1 sm:flex-none" data-action-jump="[data-decide]"><?= icon('check-circle', 'h-4 w-4') ?> Setujui</button>
		<?php else: ?>
			<button type="button" class="<?= UI_BTN_PRIMARY ?> w-full" data-modal-open="#store-sign-modal"><?= icon('pencil', 'h-4 w-4') ?> Minta tanda tangan toko</button>
		<?php endif; ?>
	</div>
</div>
<?php endif; ?>
<?= page_script('permohonan-lihat') ?>
