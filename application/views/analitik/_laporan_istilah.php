<?php defined('BASEPATH') OR exit('No direct script access allowed');
/**
 * Kartu "Arti istilah" (Laporan Analitik, PR 3; dari Laporan Pembeli Online): hanya istilah kanal yang tampil. Variabel: $chs, $direct
 * (kanal ber-omzet langsung), $impact
 */
$retail = in_array('retail', $chs, TRUE);
$online = (bool) array_intersect($chs, Sales_channel::of_group('online'));
$terms  = array_filter(array(
	'Barang terjual' => 'Jumlah barang dibeli: Retail = item Purchase di LogBook (sample & tester tidak dihitung), Primaderma Center & Online = qty barang.',
	'Pembeli' => 'Customer (Data Customer dipakai bersama Retail & Primaderma Center) dan pembeli online; yang belanja di beberapa kanal dihitung sekali.',
	'Omzet langsung' => $direct ? 'Uang masuk Primaderma: kasir Primaderma Center (grand total) + nilai barang online tanpa ongkir.' : '',
	'Penjualan Retail' => $retail ? 'Jumlah × harga jual di toko mitra yang dicatat BA — bukan uang masuk Primaderma, jadi tidak dijumlah dengan omzet.' : '',
	'Pelanggan lama' => $impact ? 'Pembeli periode ini yang sampai akhir periode sudah punya 2 pesanan atau lebih.' : '',
	'Waktunya belanja lagi' => $online ? 'Pembeli online yang sejak belanja terakhir sudah lewat jarak biasanya, belum sampai 2×.' : '',
	'Mulai menghilang' => $online ? 'Pembeli online yang belum belanja lagi lebih dari 2× jarak biasanya (minimal 3 hari belanja).' : '',
	'Periode lalu' => 'Rentang yang sama panjang tepat sebelum periode terpilih (Bulan ini ↔ bulan lalu di tanggal yang sama).',
), 'strlen');
?>
<section id="al-terms" class="<?= UI_CARD ?> min-w-0" aria-labelledby="al-terms-title" data-al-glossary>
	<h2 id="al-terms-title" class="border-b border-line-200 px-5 py-4 text-base font-semibold text-ink-900">Arti istilah</h2>
	<dl class="grid gap-x-6 gap-y-3 px-5 py-4 text-sm sm:grid-cols-2">
		<?php foreach ($terms as $term => $text): ?>
			<div data-al-term><dt class="font-semibold text-ink-900"><?= $term ?></dt><dd class="text-ink-700"><?= $text ?></dd></div>
		<?php endforeach; ?>
	</dl>
</section>
