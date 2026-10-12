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
	// Admin Wilayah = skala provinsi (pilih provinsi); role lain memakai kota
	function syncWilayah() {
		var aw = form.role.value === 'admin_wilayah';
		form.querySelector('[data-kota-field]').classList.toggle('hidden', aw);
		form.querySelector('[data-provinsi-field]').classList.toggle('hidden', !aw);
		form.provinsi_kode.required = aw;
		form.kota_id.required = form.role.value === 'ba';
		form.querySelector('[data-kota-req]').classList.toggle('hidden', !form.kota_id.required);
	}
	form.role.addEventListener('change', syncWilayah);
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
				text: (cb.dataset.name || 'Pengguna ini') + ' tidak bisa login dan tidak muncul di penjadwalan sampai diaktifkan kembali. Data riwayatnya tetap tersimpan.',
				ok: 'Nonaktifkan',
				onConfirm: function () { cb.checked = false; return send(); }
			});
		});
	});
})();
