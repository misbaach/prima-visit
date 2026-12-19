/* Unggah ekspor bulanan live selling (views/pdc/_live_ekspor.php, migrasi 085): kiriman pertama hanya memeriksa file dan
   menampilkan pratinjau di modal; tombol lalu berubah menjadi "Simpan ekspor" (simpan=1). Mengganti file → periksa lagi. */
document.addEventListener('DOMContentLoaded', function () {
	var form = document.querySelector('[data-export-form]');
	if (!form) return;
	var box = form.querySelector('[data-export-preview]');
	var btn = form.querySelector('[type=submit]');
	var label = form.querySelector('[data-export-submit]');

	function reset() {
		form.elements.simpan.value = '';
		box.innerHTML = '';
		box.classList.add('hidden');
		label.textContent = 'Periksa file';
	}

	function preview(html) {
		box.innerHTML = html;
		box.classList.remove('hidden');
		form.elements.simpan.value = '1';
		label.textContent = 'Simpan ekspor';
		box.focus();
	}

	form.addEventListener('change', function (e) { if (e.target.name === 'berkas') reset(); });
	form.closest('[data-modal]').addEventListener('modal:open', reset);
	form.addEventListener('submit', function (e) {
		e.preventDefault();
		if (!form.checkValidity()) { form.reportValidity(); return; }
		setBusy(btn, true);
		api(form.getAttribute('action'), form).then(function (json) {
			setBusy(btn, false);
			if (json.ok && json.preview) { showFieldErrors(form, {}); preview(json.preview); return; }
			if (!json.ok) reset();
			if (!json.ok && json.errors && Object.keys(json.errors).length) { showFieldErrors(form, json.errors); showToast(json.message, true); return; }
			handleResponse(json);
		});
	});
});
