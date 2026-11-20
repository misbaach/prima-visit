/* Foto produk (Data Master → Produk, Admin; migrasi 056): modal #photo-modal diisi dari tombol kamera tiap baris
   (data-product-photo = {id, url, name}) — tujuan simpan, foto sekarang, dan tombol "Hapus foto" untuk produk itu. */
(function () {
	var modal = document.getElementById('photo-modal');
	if (!modal) return;
	var form = modal.querySelector('[data-photo-form]');
	var current = modal.querySelector('[data-photo-current]'), none = modal.querySelector('[data-photo-none]');
	var del = modal.querySelector('[data-photo-delete]');
	var base = document.querySelector('meta[name="base-url"]').content + '/foto-produk/';

	modal.addEventListener('modal:open', function (e) {
		var p = JSON.parse(e.detail.trigger.dataset.productPhoto);
		form.action = base + 'simpan/' + p.id;
		modal.querySelector('[data-photo-product]').textContent = p.name;
		modal.querySelector('[data-photo-state]').textContent = p.url ? 'Foto sekarang' : 'Belum ada foto';
		current.classList.toggle('hidden', !p.url);
		none.classList.toggle('hidden', !!p.url);
		if (p.url) current.src = p.url; else current.removeAttribute('src');
		del.classList.toggle('hidden', !p.url);
		del.dataset.confirmUrl = 'foto-produk/hapus/' + p.id;
	});

	// Foto masih diperkecil di browser → tunggu dulu, jangan kirim file mentah
	form.addEventListener('ajax:before', function (e) {
		if (window.photoBusy && window.photoBusy(form)) { e.preventDefault(); showToast('Foto masih diproses, tunggu sebentar.', true); }
	});
})();
