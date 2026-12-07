/* Penugasan BA: kotak cari di daftar BA (modal Atur BA). Isi/centang awal diatur app.js (data-fill). */
(function () {
	'use strict';
	var search = document.querySelector('[data-ba-search]');
	if (!search) return;
	function apply() {
		var q = search.value.trim().toLowerCase();
		document.querySelectorAll('[data-ba-option]').forEach(function (o) {
			o.classList.toggle('hidden', q !== '' && o.dataset.baOption.indexOf(q) === -1);
		});
	}
	search.addEventListener('input', apply);
	search.addEventListener('keydown', function (e) { if (e.key === 'Enter') e.preventDefault(); });   // Enter tidak mengirim form
	document.addEventListener('click', function (e) {   // modal dibuka ulang: kotak cari & daftar bersih
		if (e.target.closest('[data-modal-open="#ba-modal"]')) { search.value = ''; apply(); }
	});
})();
