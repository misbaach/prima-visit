<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Kaitkan satu kelompok pembeli tanpa nomor (Pdc_tanpa_nomor::kaitkan, migrasi 077; revisi UI 17 Des 2026). Variabel: $g
 * (Pdc_buyer_model::group + orders), $key, $q (pencarian pelanggan), $candidates (Pdc_buyer_model::candidates).
 * Calon pelanggan = kartu pilihan (radio): kartu terpilih menampilkan akibatnya & tombol Kaitkan (assets/js/pdc-tanpa-nomor.js).
 */
$day     = function ($date) { return tanggal_indo($date, 'short').' '.date('Y', strtotime($date)); };
$open    = ! $g['kaitan'] && ! $g['customer_id'];
$contact = $key[0] === 'k';
$self    = site_url('pdc/tanpa-nomor/kaitkan/'.$key);
$searched = strlen($q) >= 3;
$effect  = angka($g['transaksi']).' transaksi ('.rupiah($g['belanja']).') akan masuk ke pelanggan ini'
	.($contact ? ', begitu juga transaksi berikutnya.' : '.');
?>

<?= page_header($g['nama'] ?: 'Pembeli tanpa nama', angka($g['transaksi']).' transaksi, '.rupiah($g['belanja']).', '.($contact ? 'kontak Jubelio' : 'tanpa kontak')) ?>

<?php if ( ! $open): ?>
	<p class="mb-5 rounded-lg bg-brand-mint-50 px-4 py-3 text-sm text-brand-mint-900 ring-1 ring-brand-mint-300" data-buyer-done>
		Pembeli ini sudah diproses. <a href="<?= site_url('pdc/tanpa-nomor?tab=diproses') ?>" class="<?= UI_LINK ?>">Lihat yang sudah diproses</a>
	</p>
<?php endif; ?>

<div class="grid grid-cols-1 gap-6 lg:grid-cols-5 lg:items-start">
	<?php if ($open): ?>
	<div class="space-y-6 lg:col-span-3">
		<!-- 1. Pelanggan yang sudah ada -->
		<section class="<?= UI_CARD ?> p-5" data-buyer-search>
			<h2 class="text-base font-semibold text-ink-900">Cari pelanggan yang sudah ada</h2>
			<p class="text-sm text-ink-600">Cek dulu di sini agar data tidak ganda.</p>
			<form method="get" action="<?= $self ?>" class="mt-4">
				<label for="buyer-search" class="<?= UI_LABEL ?>">Nama, nomor HP, atau kode (minimal 3 karakter)</label>
				<div class="mt-1.5 flex gap-2">
					<input type="search" id="buyer-search" name="q" value="<?= html_escape($q) ?>" minlength="3" class="<?= UI_FILTER ?> min-w-0 flex-1">
					<button type="submit" class="<?= UI_BTN_PRIMARY ?> shrink-0">Cari</button>
				</div>
			</form>
			<?php if ($searched && ! $candidates): ?>
				<p class="mt-4 rounded-lg border border-line-200 px-4 py-3 text-sm text-ink-600" data-buyer-no-candidate>
					Tidak ada pelanggan yang cocok. Buat pelanggan baru di bawah bila nomornya diketahui.</p>
			<?php elseif ($candidates): ?>
				<div class="mt-4 space-y-3" role="radiogroup" aria-label="Calon pelanggan">
					<?php foreach ($candidates as $i => $c): ?>
						<div class="group rounded-lg border border-line-200 p-4 transition-colors has-[:checked]:border-accent has-[:checked]:ring-1 has-[:checked]:ring-accent"
							data-buyer-candidate="<?= $c['id'] ?>">
							<div class="flex flex-wrap items-center justify-between gap-3">
								<label class="flex min-w-0 flex-1 basis-56 cursor-pointer items-start gap-3">
									<input type="radio" name="buyer-candidate" value="<?= $c['id'] ?>" <?= $i === 0 ? 'checked' : '' ?>
										class="mt-1 h-4 w-4 shrink-0 accent-accent">
									<span class="min-w-0">
										<span class="block font-semibold text-ink-900"><?= html_escape($c['nama_customer']) ?></span>
										<span class="block text-sm text-ink-600"><span class="tabular"><?= html_escape((string) $c['kode']) ?></span>, <span class="whitespace-nowrap tabular"><?= format_hp($c['no_hp']) ?></span><?= $c['terakhir_datang'] ? ', terakhir datang '.tanggal_indo($c['terakhir_datang'], 'short') : '' ?></span>
									</span>
								</label>
								<button type="button" class="<?= UI_BTN_PRIMARY ?> hidden group-has-[:checked]:inline-flex"
									data-buyer-link="<?= json_attr(array('kunci' => $key, 'customer_id' => $c['id'])) ?>">Kaitkan ke pelanggan ini</button>
							</div>
							<p class="mt-3 hidden rounded-md bg-amber-100/70 px-4 py-3 text-sm text-amber-900 group-has-[:checked]:block" data-buyer-effect><?= html_escape($effect) ?></p>
						</div>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>
		</section>

		<!-- 2. Pelanggan baru -->
		<details class="<?= UI_CARD ?> group/new" data-buyer-new <?= $searched && ! $candidates ? 'open' : '' ?>>
			<summary class="flex min-h-11 cursor-pointer list-none items-center gap-2 px-5 py-4 font-semibold text-ink-900 [&::-webkit-details-marker]:hidden">
				<?= icon('chevron-right', 'h-4 w-4 shrink-0 transition-transform group-open/new:rotate-90') ?> Tidak ketemu? Buat pelanggan baru
			</summary>
			<form action="<?= site_url('pdc/tanpa-nomor/baru') ?>" method="post" class="grid grid-cols-1 gap-4 border-t border-line-200 px-5 py-4 sm:grid-cols-2" data-ajax-form
				data-buyer-new-form>
				<p class="text-sm text-ink-600 sm:col-span-2">Bila nomor HP asli pembeli diketahui (mis. dari struk atau ditanyakan langsung).</p>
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
				<div class="flex justify-end sm:col-span-2"><button type="submit" class="<?= UI_BTN_PRIMARY ?>">Buat &amp; kaitkan</button></div>
			</form>
		</details>

		<!-- 3. Pembeli umum -->
		<div class="flex flex-wrap items-center justify-between gap-3" data-buyer-general>
			<p class="text-sm text-ink-600">Pembeli sekali lewat yang tidak perlu dicatat?</p>
			<button type="button" class="<?= UI_BTN ?>" data-confirm-title="Tandai pembeli umum?"
				data-confirm="Pembeli ini keluar dari antrean<?= $contact ? ', begitu juga transaksi berikutnya dari kontak yang sama' : '' ?>."
				data-confirm-ok="Tandai umum" data-confirm-tone="primary" data-confirm-url="pdc/tanpa-nomor/umum"
				data-confirm-data="<?= json_attr(array('kunci' => $key)) ?>" data-buyer-mark-general>Tandai pembeli umum</button>
		</div>
	</div>
	<?php endif; ?>

	<!-- Transaksi kelompok ini -->
	<section class="<?= UI_CARD ?> <?= $open ? 'lg:col-span-2' : 'lg:col-span-3' ?>" data-buyer-orders>
		<div class="border-b border-line-200 px-5 py-4">
			<h2 class="text-base font-semibold text-ink-900">Cocokkan transaksi</h2>
			<p class="text-sm text-ink-600">Pastikan barang dan tanggalnya sesuai.</p>
		</div>
		<ul class="divide-y divide-line-100">
			<?php foreach ($g['orders'] as $o): ?>
				<li class="px-5 py-4" data-buyer-order="<?= html_escape($o['salesorder_no']) ?>">
					<p class="flex flex-wrap items-baseline justify-between gap-x-3">
						<span class="font-semibold text-ink-900" title="<?= html_escape($o['salesorder_no']).' · '.date('H.i', strtotime($o['tanggal'])) ?>"><?= $day($o['tanggal']) ?></span>
						<span class="font-semibold tabular text-ink-900"><?= rupiah($o['grand_total']) ?></span>
					</p>
					<?php if ($o['items']): ?>
						<ul class="mt-2 list-disc space-y-1 pl-5 text-sm text-ink-700 marker:text-ink-500">
							<?php foreach ($o['items'] as $it): ?>
								<li><?= (float) $it['qty'] ? angka((float) $it['qty']).'× ' : '' ?><?= html_escape(nama_ringkas((string) $it['nama_barang'])) ?></li>
							<?php endforeach; ?>
						</ul>
					<?php endif; ?>
				</li>
			<?php endforeach; ?>
		</ul>
	</section>
</div>

<?= $open ? page_script('pdc-tanpa-nomor') : '' ?>
