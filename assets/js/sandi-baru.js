/* Buat kata sandi baru (wajib ganti, views/auth/sandi_baru.php): daftar syarat langsung tercentang, simpan lewat AJAX.
   Halaman ini tanpa app.js (tidak ada sidebar/toast), jadi fetch ditulis sendiri; token CSRF ikut dari form_open. */
(function () {
	var form = document.querySelector('[data-sandi-form]');
	var box = document.querySelector('[data-sandi-error]');
	var btn = form.querySelector('[data-submit]');
	var field = function (name) { return form.elements[name]; };

	function rules() {
		var v = field('new').value, old = field('old');
		return {
			len: v.length >= 8,
			mix: /[a-z]/.test(v) && /[A-Z]/.test(v) && /\d/.test(v),
			diff: old ? v.length > 0 && v !== old.value : null,   // tanpa isian sandi lama → syarat tidak tampil, dicek server
			match: v.length > 0 && v === field('confirm').value
		};
	}

	function paint() {
		var r = rules();
		Object.keys(r).forEach(function (k) {
			var li = form.querySelector('[data-rule="' + k + '"]');
			if (r[k] === null || !li) return;
			li.toggleAttribute('data-ok', r[k]);
			li.querySelector('[data-rule-status]').textContent = r[k] ? ': terpenuhi' : ': belum';
		});
		return r;
	}

	function showError(message, errors) {
		box.querySelector('[data-sandi-error-text]').textContent = message;
		box.classList.replace('hidden', 'flex');
		form.querySelectorAll('[data-error]').forEach(function (p) {
			var msg = errors && errors[p.getAttribute('data-error')];
			p.textContent = msg || '';
			p.classList.toggle('hidden', !msg);
			if (field(p.getAttribute('data-error'))) field(p.getAttribute('data-error')).setAttribute('aria-invalid', msg ? 'true' : 'false');
		});
		var first = form.querySelector('[aria-invalid="true"]') || field('new');
		first.focus();
	}

	function post() {
		var headers = { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' };
		return fetch(form.action, { method: 'POST', body: new FormData(form), credentials: 'same-origin', headers: headers })
			.then(function (res) { return res.json(); })
			.catch(function () { return { ok: false, message: 'Tidak dapat terhubung ke server. Periksa koneksi internet.' }; });
	}

	form.addEventListener('input', function (e) {
		paint();
		if (e.target.getAttribute('aria-invalid') === 'true') e.target.setAttribute('aria-invalid', 'false');
	});
	form.addEventListener('submit', function (e) {
		e.preventDefault();
		var r = paint();
		if (field('old') && !field('old').value) return showError('Isi kata sandi sementara dari Admin.', { old: 'Isi kata sandi sementara.' });
		if (!r.len || !r.mix || r.diff === false) return showError('Kata sandi baru belum memenuhi syarat di bawah.', { new: 'Lihat daftar syarat.' });
		if (!r.match) return showError('Kedua isian kata sandi belum sama.', { confirm: 'Ketik ulang kata sandi baru yang sama.' });
		btn.disabled = true;
		post().then(function (json) {
			if (!json.ok) { btn.disabled = false; showError(json.message || 'Gagal menyimpan kata sandi.', json.errors); return; }
			try { sessionStorage.setItem('pd_toast', json.message); } catch (x) { /* toast tidak penting */ }
			location.href = json.redirect || form.getAttribute('data-next');
		});
	});
})();
