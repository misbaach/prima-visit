/* Login: tombol Lihat / Sembunyikan kata sandi (views/auth/login.php) */
document.querySelectorAll('[data-password-toggle]').forEach(function (btn) {
	btn.addEventListener('click', function () {
		var input = document.getElementById(btn.getAttribute('aria-controls'));
		input.type = input.type === 'password' ? 'text' : 'password';
		btn.textContent = input.type === 'password' ? 'Lihat' : 'Sembunyikan';
		btn.setAttribute('aria-pressed', input.type === 'text');
	});
});
