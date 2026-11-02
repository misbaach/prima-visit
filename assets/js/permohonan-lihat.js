/* Detail surat permohonan: centang "lampiran sudah diperiksa" & tanda tangan toko di kanvas (views/permohonan/lihat.php) */
document.addEventListener("DOMContentLoaded", function () {
	// Tahap pertama: tombol Setujui baru aktif setelah lampiran dicentang sudah diperiksa (server juga memeriksa)
	var check = document.querySelector('[data-periksa-check]'), approve = document.querySelector('[data-approve][data-needs-check]');
	if (check && approve) {
		var hasTtd = !!document.querySelector('[data-my-ttd]');
		check.addEventListener('change', function () {
			approve.disabled = !(check.checked && hasTtd);
			if (check.checked) approve.dataset.confirmData = JSON.stringify({ lampiran_ok: 1 });
			else delete approve.dataset.confirmData;
		});
	}

	// Kanvas tanda tangan toko (window.signaturePad di layout)
	var modal = document.getElementById('store-sign-modal');
	if (!modal) return;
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
