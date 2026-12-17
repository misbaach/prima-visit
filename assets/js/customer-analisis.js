/* Tab Analisis kulit profil Data Customer (views/customer/_tab_analisis.php, revisi UI 17 Des 2026): dropdown metrik di kartu
 * grafik ([data-skin-scope="grafik"]) dan kartu Bandingkan ([data-skin-scope="banding"]) hanya menukar panel yang tampil di
 * kartunya sendiri — tanpa memuat ulang dan tanpa mengubah kartu lain. Pilihan grafik disimpan di input tersembunyi form
 * Bandingkan, jadi tetap sama saat tanggal banding diganti (memuat ulang). URL ikut diperbarui agar bisa dibagikan/dimuat ulang. */
document.addEventListener('change', function (e) {
	var pick = e.target.closest('[data-skin-pick]');
	if (!pick) return;
	var scope = pick.closest('[data-skin-scope]');
	scope.querySelectorAll('[data-skin-panel]').forEach(function (p) { p.hidden = p.dataset.skinPanel !== pick.value; });
	var key = scope.dataset.skinScope === 'grafik' ? 'grafik' : 'metrik';
	if (key === 'grafik') {
		scope.dataset.skinMetric = pick.value;
		var keep = document.querySelector('[data-skin-keep="grafik"]');
		if (keep) keep.value = pick.value;
	}
	var url = new URL(window.location.href);
	url.searchParams.set(key, pick.value);
	window.history.replaceState(null, '', url);
});
