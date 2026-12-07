/* Pengguna & role: modal tambah / ubah akun (views/pengguna/index.php) */
(function () {
	var form = document.querySelector('[data-user-form]');
	var passField = form.querySelector('[data-password-field]');
	document.getElementById('user-modal').addEventListener('modal:open', function (e) {
		var editing = !!(e.detail.fill && e.detail.fill.id);
		passField.classList.toggle('hidden', editing);
		form.password.required = !editing;
	});
	form.querySelector('[data-generate]').addEventListener('click', function () {
		var chars = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnpqrstuvwxyz23456789', bytes = new Uint32Array(10), out = '';
		window.crypto.getRandomValues(bytes);
		for (var i = 0; i < bytes.length; i++) out += chars[bytes[i] % chars.length];
		form.password.value = out;
	});
	// Team Leader & Beauty Advisor = beberapa kota (kotak centang); role lain memakai satu kota
	function syncWilayah() {
		var multi = form.role.value === 'tl' || form.role.value === 'ba';
		form.querySelector('[data-kota-field]').classList.toggle('hidden', multi);
		form.querySelector('[data-kota-multi]').classList.toggle('hidden', !multi);
		form.querySelectorAll('[data-kota-help]').forEach(function (p) { p.classList.toggle('hidden', p.dataset.kotaHelp !== form.role.value); });
	}
	form.role.addEventListener('change', syncWilayah);
	var search = form.querySelector('[data-kota-search]');
	search.addEventListener('input', function () {
		var q = search.value.trim().toLowerCase();
		form.querySelectorAll('[data-kota-option]').forEach(function (o) { o.classList.toggle('hidden', q !== '' && o.dataset.kotaOption.indexOf(q) === -1); });
	});
	search.addEventListener('keydown', function (e) { if (e.key === 'Enter') e.preventDefault(); });   // Enter di kotak cari tidak mengirim form
	document.getElementById('user-modal').addEventListener('modal:open', function () { setTimeout(function () { search.dispatchEvent(new Event('input')); }, 0); });   // form.reset() mengosongkan cari
	document.getElementById('user-modal').addEventListener('modal:open', function () { setTimeout(syncWilayah, 0); });
	document.querySelectorAll('[data-toggle-active]').forEach(function (cb) {
		cb.addEventListener('change', function () {
			var row = cb.closest('tr');
			function send() {
				cb.disabled = true;
				return api('pengguna/status', { id: cb.dataset.toggleActive, aktif: cb.checked ? 1 : 0 }).then(function (json) {
					cb.disabled = false;
					if (!handleResponse(json)) { cb.checked = !cb.checked; return; }
					row.dataset.fStatus = cb.checked ? 'Aktif' : 'Nonaktif';
				});
			}
			if (cb.checked) { send(); return; }
			// Menonaktifkan akun = memutus akses login → wajib konfirmasi; batal = toggle kembali aktif
			cb.checked = true;
			confirmAction({
				title: 'Nonaktifkan akun?',
				text: (cb.dataset.name || 'Pengguna ini') + ' tidak bisa login sampai diaktifkan kembali. Data riwayatnya tetap tersimpan.',
				ok: 'Nonaktifkan',
				onConfirm: function () { cb.checked = false; return send(); }
			});
		});
	});
})();
