/* Ganti kata sandi: meter kekuatan & syarat kata sandi baru (views/akun/password.php) */
(function () {
	var form = document.querySelector('[data-password-form]');
	var meters = form.querySelectorAll('[data-meter]');
	var levels = [['Lemah', 'bg-red-500'], ['Cukup', 'bg-brand-peach-600'], ['Baik', 'bg-brand-mint-600'], ['Kuat', 'bg-brand-mint-700']];

	form.querySelectorAll('[data-show]').forEach(function (b) {
		b.addEventListener('click', function () {
			var i = document.getElementById(b.dataset.show), shown = i.type === 'password';
			i.type = shown ? 'text' : 'password';
			b.firstElementChild.classList.toggle('hidden', shown);   // ikon mata
			b.querySelector('[data-icon-hide]').classList.toggle('hidden', !shown);   // ikon mata dicoret
			b.setAttribute('aria-pressed', shown);
			b.setAttribute('aria-label', (shown ? 'Sembunyikan' : 'Tampilkan') + ' kata sandi baru');
			b.title = b.getAttribute('aria-label');
		});
	});

	function check() {
		var v = form.new.value;
		var rules = {
			len: v.length >= 8,
			case: /[a-z]/.test(v) && /[A-Z]/.test(v),
			num: /\d/.test(v),
			diff: v.length > 0 && v !== form.old.value
		};
		var score = 0;
		Object.keys(rules).forEach(function (k) {
			var li = form.querySelector('[data-rule="' + k + '"]');
			li.classList.toggle('text-brand-mint-800', rules[k]);
			li.classList.toggle('text-ink-600', !rules[k]);
			if (rules[k]) score++;
		});
		meters.forEach(function (m, i) {
			m.className = 'h-1.5 flex-1 rounded-full ' + (v && i < score ? levels[Math.max(0, score - 1)][1] : 'bg-line-200');
		});
		form.querySelector('[data-strength]').textContent = 'Kekuatan: ' + (v ? levels[Math.max(0, score - 1)][0] : '—');
		var match = form.confirm.value === v;
		form.querySelector('[data-error="confirm"]').classList.toggle('hidden', !form.confirm.value || match);
		form.querySelector('[data-submit]').disabled = !(form.old.value && score === 4 && match);
	}
	form.addEventListener('input', check);
	form.addEventListener('submit', function (e) {
		e.preventDefault();
		var btn = form.querySelector('[data-submit]');
		btn.disabled = true;
		api(form.getAttribute('action'), form).then(function (json) {
			if (!json.ok) {
				btn.disabled = false;
				if (json.errors) showFieldErrors(form, json.errors);
				showToast(json.message, true);
				return;
			}
			if (json.redirect) { handleResponse(json); return; } // selesai wajib ganti → lanjut ke aplikasi
			btn.disabled = false;
			form.reset();
			check();
			showToast(json.message);
		});
	});
})();
