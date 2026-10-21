/* Login: tombol ikon mata — tampilkan / sembunyikan kata sandi (views/auth/login.php) */
document.querySelectorAll('[data-password-toggle]').forEach(function (btn) {
	btn.addEventListener('click', function () {
		var input = document.getElementById(btn.getAttribute('aria-controls'));
		var shown = input.type === 'password';
		input.type = shown ? 'text' : 'password';
		btn.firstElementChild.classList.toggle('hidden', shown);   // ikon mata
		btn.querySelector('[data-icon-hide]').classList.toggle('hidden', !shown);   // ikon mata dicoret
		btn.setAttribute('aria-pressed', shown);
		btn.setAttribute('aria-label', shown ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi');
		btn.title = btn.getAttribute('aria-label');
	});
});

/* Pesan validasi berbahasa Indonesia (bawaan browser mengikuti bahasa perangkat) */
document.querySelectorAll('#email, #password').forEach(function (input) {
	input.addEventListener('invalid', function () {
		input.setCustomValidity(input.validity.valueMissing ? (input.id === 'email' ? 'Isi email Anda.' : 'Isi kata sandi Anda.')
			: input.validity.typeMismatch ? 'Format email tidak valid, mis. nama@primaderma.id.' : '');
	});
	input.addEventListener('input', function () { input.setCustomValidity(''); });
});
