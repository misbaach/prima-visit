// Bandingkan pelanggan (pdc/gabung_banding): pilihan "Pertahankan" menampilkan panel "Hasil setelah digabung" milik pelanggan itu
// beserta tombol Gabungkan data-nya (data-merge-result = id pelanggan yang dipertahankan).
(function () {
	'use strict';
	function show(keep) {
		document.querySelectorAll('[data-merge-result]').forEach(function (el) {
			el.classList.toggle('hidden', el.getAttribute('data-merge-result') !== keep.value);
		});
	}
	document.addEventListener('change', function (e) {
		var keep = e.target.closest('[data-merge-keep]');
		if (keep && keep.checked) show(keep);
	});
	// Kembali lewat riwayat peramban bisa memulihkan radio lain yang tercentang: samakan panelnya
	var checked = document.querySelector('[data-merge-keep]:checked');
	if (checked) show(checked);
})();
