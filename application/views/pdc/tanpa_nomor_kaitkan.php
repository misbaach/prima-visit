<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Kaitkan satu kelompok pembeli tanpa nomor (Pdc_tanpa_nomor::kaitkan, migrasi 077). Variabel: $g (Pdc_buyer_model::group + orders),
 * $key, $q (pencarian pelanggan), $candidates (Pdc_buyer_model::candidates)
 */
$day  = function ($date) { return tanggal_indo($date, 'short').' '.date('Y', strtotime($date)); };
$open = ! $g['kaitan'] && ! $g['customer_id'];
$self = site_url('pdc/tanpa-nomor/kaitkan/'.$key);
?>

<?= page_header($g['nama'] ?: 'Pembeli tanpa nama', angka($g['transaksi']).' transaksi · '.rupiah($g['belanja'])
	.' · '.($key[0] === 'k' ? 'kontak Jubelio — kaitan berlaku juga untuk transaksi berikutnya' : 'satu transaksi tanpa kontak')) ?>

<?php if ( ! $open): ?>
	<p class="mb-4 rounded-md bg-brand-mint-50 px-4 py-3 text-sm text-brand-mint-900 ring-1 ring-brand-mint-300" data-buyer-done>
		Pembeli ini sudah diproses. <a href="<?= site_url('pdc/tanpa-nomor?tab=diproses') ?>" class="<?= UI_LINK ?>">Lihat yang sudah diproses</a>
	</p>
<?php endif; ?>

<div class="grid grid-cols-1 gap-6 lg:grid-cols-5 lg:items-start">
	<!-- Transaksi kelompok ini -->
	<section class="<?= UI_CARD ?> lg:col-span-2" data-buyer-orders>
		<div class="border-b border-line-200 px-5 py-4">
			<h2 class="text-base font-semibold text-ink-900">Transaksi</h2>
			<p class="text-sm text-ink-600">Pastikan barang & tanggalnya cocok sebelum mengaitkan.</p>
		</div>
		<ul class="divide-y divide-line-100">
			<?php foreach ($g['orders'] as $o): ?>
				<li class="px-5 py-3" data-buyer-order="<?= html_escape($o['salesorder_no']) ?>">
					<p class="flex flex-wrap items-baseline justify-between gap-x-3 text-sm">
						<span><span class="font-semibold text-ink-900"><?= $day($o['tanggal']) ?></span>
							<span class="text-ink-600">· <?= date('H.i', strtotime($o['tanggal'])) ?> · <?= html_escape($o['salesorder_no']) ?></span></span>
						<span class="font-medium tabular text-ink-900"><?= rupiah($o['grand_total']) ?></span>
					</p>
					<?php if ($o['items']): ?>
						<div class="mt-1.5 flex flex-wrap gap-1.5">
							<?php foreach ($o['items'] as $it): ?>
								<span class="rounded bg-line-100 px-1.5 py-0.5 text-sm text-ink-700"><?= (float) $it['qty'] ? angka((float) $it['qty']).'× ' : '' ?><?= html_escape((string) $it['nama_barang']) ?></span>
							<?php endforeach; ?>
						</div>
					<?php endif; ?>
				</li>
			<?php endforeach; ?>
		</ul>
	</section>

	<?php if ($open): ?>
	<div class="space-y-6 lg:col-span-3">
		<!-- 1. Pelanggan yang sudah ada -->
		<section class="<?= UI_CARD ?>" data-buyer-search>
			<div class="border-b border-line-200 px-5 py-4">
				<h2 class="text-base font-semibold text-ink-900">Kaitkan ke pelanggan yang sudah ada</h2>
				<p class="text-sm text-ink-600">Cari nama, nomor HP, atau kode customer (minimal 3 huruf).</p>
			</div>
			<form method="get" action="<?= $self ?>" class="flex flex-wrap gap-2 px-5 py-4">
				<div class="relative min-w-0 flex-1 basis-56">
					<span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-ink-500"><?= icon('search', 'h-4 w-4') ?></span>
					<input type="search" name="q" value="<?= html_escape($q) ?>" minlength="3" placeholder="Cari pelanggan…" class="<?= UI_FILTER ?> pl-9"
						aria-label="Cari pelanggan">
				</div>
				<button type="submit" class="<?= UI_BTN_PRIMARY ?>"><?= icon('search', 'h-4 w-4') ?> Cari</button>
			</form>
			<?php if (strlen($q) >= 3 && ! $candidates): ?>
				<p class="border-t border-line-100 px-5 py-4 text-sm text-ink-600" data-buyer-no-candidate>Tidak ada pelanggan yang cocok. Buat pelanggan baru di bawah bila nomornya diketahui.</p>
			<?php elseif ($candidates): ?>
				<ul class="divide-y divide-line-100 border-t border-line-100">
					<?php foreach ($candidates as $c): ?>
						<li class="flex flex-wrap items-center justify-between gap-3 px-5 py-3" data-buyer-candidate="<?= $c['id'] ?>">
							<div class="min-w-0">
								<p class="font-medium text-ink-900"><?= html_escape($c['nama_customer']) ?></p>
								<p class="text-xs text-ink-600"><span class="font-mono tabular"><?= html_escape((string) $c['kode']) ?></span> · <?= format_hp($c['no_hp']) ?>
									<?= $c['terakhir_datang'] ? ' · terakhir datang '.tanggal_indo($c['terakhir_datang'], 'short') : '' ?></p>
							</div>
							<button type="button" class="<?= UI_BTN ?>" data-confirm-title="Kaitkan ke <?= html_escape($c['nama_customer']) ?>?"
								data-confirm="<?= angka($g['transaksi']) ?> transaksi masuk ke belanja pelanggan ini<?= $key[0] === 'k' ? ', juga transaksi berikutnya dari kontak yang sama' : '' ?>."
								data-confirm-ok="Kaitkan" data-confirm-tone="primary" data-confirm-url="pdc/tanpa-nomor/simpan"
								data-confirm-data="<?= json_attr(array('kunci' => $key, 'customer_id' => $c['id'])) ?>" data-buyer-link><?= icon('check', 'h-4 w-4') ?> Kaitkan</button>
						</li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
		</section>

		<!-- 2. Pelanggan baru -->
		<section class="<?= UI_CARD ?>" data-buyer-new>
			<div class="border-b border-line-200 px-5 py-4">
				<h2 class="text-base font-semibold text-ink-900">Buat pelanggan baru</h2>
				<p class="text-sm text-ink-600">Bila nomor HP asli pembeli diketahui (mis. dari struk atau ditanyakan langsung).</p>
			</div>
			<form action="<?= site_url('pdc/tanpa-nomor/baru') ?>" method="post" class="grid grid-cols-1 gap-4 px-5 py-4 sm:grid-cols-2" data-ajax-form
				data-buyer-new-form>
				<input type="hidden" name="kunci" value="<?= html_escape($key) ?>">
				<div data-field>
					<label for="buyer-name" class="<?= UI_LABEL ?>">Nama</label>
					<input type="text" id="buyer-name" name="nama_customer" value="<?= html_escape((string) $g['nama']) ?>" maxlength="150" required
						class="<?= UI_INPUT ?> uppercase" autocomplete="off">
				</div>
				<div data-field>
					<label for="buyer-hp" class="<?= UI_LABEL ?>">Nomor HP</label>
					<input type="tel" id="buyer-hp" name="no_hp" inputmode="tel" required placeholder="0812…" class="<?= UI_INPUT ?>" autocomplete="off">
				</div>
				<div class="sm:col-span-2 flex justify-end"><button type="submit" class="<?= UI_BTN_PRIMARY ?>"><?= icon('plus', 'h-4 w-4') ?> Buat & kaitkan</button></div>
			</form>
		</section>

		<!-- 3. Pembeli umum -->
		<section class="<?= UI_CARD ?> flex flex-wrap items-center justify-between gap-3 px-5 py-4" data-buyer-general>
			<div class="min-w-0 flex-1 basis-64">
				<h2 class="text-base font-semibold text-ink-900">Pembeli umum</h2>
				<p class="text-sm text-ink-600">Pembeli sekali lewat yang tidak perlu dicatat sebagai pelanggan.</p>
			</div>
			<button type="button" class="<?= UI_BTN ?>" data-confirm-title="Tandai pembeli umum?"
				data-confirm="Pembeli ini keluar dari antrean<?= $key[0] === 'k' ? ', begitu juga transaksi berikutnya dari kontak yang sama' : '' ?>."
				data-confirm-ok="Tandai umum" data-confirm-tone="primary" data-confirm-url="pdc/tanpa-nomor/umum"
				data-confirm-data="<?= json_attr(array('kunci' => $key)) ?>" data-buyer-mark-general>Tandai pembeli umum</button>
		</section>
	</div>
	<?php endif; ?>
</div>
