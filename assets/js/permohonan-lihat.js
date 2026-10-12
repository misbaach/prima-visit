/* Detail surat permohonan: tanda tangan toko di kanvas (views/permohonan/lihat.php) */
// Kanvas tanda tangan toko (window.signaturePad di layout)
document.addEventListener("DOMContentLoaded", function () {
	var modal = document.getElementById('store-sign-modal');
	var form = modal.querySelector('[data-store-sign-form]');
	var value = form.querySelector('[data-sign-value]');
	var pad = signaturePad(form);
	modal.addEventListener('modal:open', function () { value.value = ''; setTimeout(pad.setup, 30); });

	// Sebelum dikirim: kanvas → data URI PNG; kanvas kosong ditolak di klien
	form.addEventListener('ajax:before', function (e) {
		if (pad.isEmpty()) {
			e.preventDefault();
			showFieldErrors(form, { ttd: 'Minta pihak toko menggambar tanda tangannya terlebih dahulu.' });
			return;
		}
		value.value = pad.toDataURL();
	});
});
