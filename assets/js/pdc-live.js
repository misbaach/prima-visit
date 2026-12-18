/* Live selling PDC (views/pdc/_live_form.php, migrasi 084): tunggu foto selesai dikompres sebelum mengirim, dan tampilkan
   peringatan "mungkin ganda" dari server — tekan Simpan sekali lagi (tetap=1) bila memang sesi berbeda. */
document.addEventListener('DOMContentLoaded', function () {
	var form = document.querySelector('[data-live-form]');
	if (!form) return;
	var dup = form.querySelector('[data-live-dup]');

	function hideDup() {
		dup.classList.add('hidden');
		dup.classList.remove('flex');
		dup.textContent = '';
	}

	form.addEventListener('ajax:before', function (e) {
		if (window.photoBusy && window.photoBusy(form)) {
			e.preventDefault();
			showToast('Foto masih diproses, tunggu sebentar lalu simpan lagi.', true);
		}
	});
	form.addEventListener('ajax:done', function (e) {
		if (!e.detail || !e.detail.ganda) return;
		form.elements.tetap.value = '1';
		dup.textContent = e.detail.message;
		dup.classList.remove('hidden');
		dup.classList.add('flex');
	});
	form.addEventListener('change', function (e) {   // akun / jam mulai diganti → periksa ganda lagi
		if (e.target.name === 'akun_id' || e.target.name === 'mulai') { form.elements.tetap.value = ''; hideDup(); }
	});
	form.closest('[data-modal]').addEventListener('modal:open', hideDup);
});
