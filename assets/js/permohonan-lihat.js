/* Detail surat permohonan: centang "lampiran sudah diperiksa", link TTD Manager Retail (salin) & tanda tangan toko di kanvas (views/permohonan/lihat.php) */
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

	// Link TTD Manager Retail: setelah dibuat → form diganti link aktif + tombol Salin (link aktif juga tampil saat halaman dibuka lagi)
	var box = document.querySelector('[data-link-result]');
	if (box) {
		var url = box.querySelector('[data-link-url]'), linkForm = document.querySelector('[data-link-form]');
		if (linkForm) linkForm.addEventListener('ajax:done', function (e) {
			if (!e.detail || !e.detail.ok) return;
			url.value = e.detail.link;
			box.querySelector('[data-link-info]').textContent = e.detail.info;
			box.classList.remove('hidden');
			box.setAttribute('data-link-active', '');
			linkForm.remove();
			var legacy = document.querySelector('[data-link-legacy]');
			if (legacy) legacy.remove();   // link lama sudah dibatalkan server
			url.focus(); url.select();
		});
		box.querySelector('[data-link-copy]').addEventListener('click', function () {
			url.select();
			var done = function () { showToast('Link disalin. Tempel di chat pribadi Manager Retail.'); };
			if (navigator.clipboard) navigator.clipboard.writeText(url.value).then(done, function () { document.execCommand('copy'); done(); });
			else { document.execCommand('copy'); done(); }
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
