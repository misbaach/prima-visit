/* Laporan Penjualan (views/laporan/penjualan.php): tombol Cetak, dan tab Transaksi — klik baris (atau tombol panah) membuka
   produk yang dibeli. Tautan LogBook di baris tetap berpindah halaman. */
(function () {
	'use strict';

	function toggle(row) {
		var btn = row.querySelector('[data-trx-toggle]');
		var open = btn.getAttribute('aria-expanded') !== 'true';
		btn.setAttribute('aria-expanded', open ? 'true' : 'false');
		btn.querySelector('svg').classList.toggle('rotate-180', open);
		document.getElementById(btn.getAttribute('aria-controls')).classList.toggle('hidden', !open);
		row.classList.toggle('bg-paper', open);
	}

	document.addEventListener('click', function (e) {
		if (e.target.closest('[data-print]')) {
			window.print();
			return;
		}
		var row = e.target.closest('tr[data-trx]');
		if (row && !e.target.closest('a')) toggle(row);
	});
})();
