document.addEventListener("DOMContentLoaded", function () {
	// Halaman link TTD: isian cara kirim yang tidak relevan disembunyikan (Diantar oleh hanya untuk "Diantar sendiri";
	// nama ekspedisi & no. resi hanya untuk "Jasa ekspedisi"). Tanpa JS semua isian tetap tampil.
	var ship = document.querySelector('[data-ship]');
	if (!ship) return;
	function sync() {
		var cara = ship.querySelector('[data-ship-cara]:checked');
		ship.querySelectorAll('[data-ship-when]').forEach(function (box) { box.classList.toggle('hidden', !cara || box.dataset.shipWhen !== cara.value); });
	}
	ship.addEventListener('change', sync);
	sync();
});
