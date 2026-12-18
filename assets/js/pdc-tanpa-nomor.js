/* Kaitkan pembeli tanpa nomor (views/pdc/tanpa_nomor_kaitkan.php, revisi UI 17 Des 2026): tombol "Kaitkan ke pelanggan ini"
 * pada kartu calon pelanggan terpilih — akibatnya sudah tertulis di kartu, jadi langsung dikirim tanpa dialog konfirmasi. */
document.addEventListener('DOMContentLoaded', function () {
	document.addEventListener('click', function (e) {
		var btn = e.target.closest('[data-buyer-link]');
		if (!btn) return;
		setBusy(btn, true);
		api('pdc/tanpa-nomor/simpan', JSON.parse(btn.dataset.buyerLink)).then(function (json) {
			setBusy(btn, false);
			handleResponse(json);
		});
	});
});
