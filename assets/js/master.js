/* Data Master: field khusus tambah data & pembuat nilai otomatis di modal (views/master/crud.php) */
// Field "create_only" (mis. kata sandi awal, stok awal) hanya tampil saat menambah data
document.getElementById('crud-modal').addEventListener('modal:open', function (e) {
	var editing = !!(e.detail.fill && e.detail.fill.id);
	this.querySelectorAll('[data-create-only]').forEach(function (w) {
		w.classList.toggle('hidden', editing);
		w.querySelectorAll('input, select, textarea, button').forEach(function (el) { el.disabled = editing; });
	});
});

// Tombol "Buat acak": isi kata sandi acak 10 karakter (tanpa huruf/angka yang mirip: I, l, O, 0, 1)
document.querySelectorAll('#crud-modal [data-generate]').forEach(function (btn) {
	btn.addEventListener('click', function () {
		var chars = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnpqrstuvwxyz23456789', bytes = new Uint32Array(10), out = '';
		window.crypto.getRandomValues(bytes);
		for (var i = 0; i < bytes.length; i++) out += chars[bytes[i] % chars.length];
		var input = document.querySelector(btn.dataset.generate);
		input.value = out;
		input.dispatchEvent(new Event('input', { bubbles: true }));
		input.focus();
	});
});
