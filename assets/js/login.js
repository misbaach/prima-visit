/* Halaman tanpa sesi (views/auth/_kerangka.php): tombol "Lihat" kata sandi, hitung mundur saat masuk dikunci, pesan validasi */

/* Tombol "Lihat" / "Sembunyikan" yang menempel di kanan isian kata sandi (views/auth/_lihat_sandi.php) */
document.querySelectorAll('[data-password-toggle]').forEach(function (btn) {
	btn.addEventListener('click', function () {
		var input = document.getElementById(btn.getAttribute('aria-controls'));
		var shown = input.type === 'password';
		input.type = shown ? 'text' : 'password';
		btn.querySelector('[data-icon-show]').classList.toggle('hidden', shown);
		btn.querySelector('[data-icon-hide]').classList.toggle('hidden', !shown);
		btn.querySelector('[data-toggle-label]').textContent = shown ? 'Sembunyikan' : 'Lihat';
	});
});

/* Dikunci sementara: hitung mundur mm:ss di pesan & tombol; selesai → tombol Masuk aktif lagi */
(function () {
	var box = document.querySelector('[data-login-kunci]');
	if (!box) return;
	var end = Date.now() + Number(box.getAttribute('data-detik')) * 1000;
	var btn = document.querySelector('[data-login-submit]');
	function tick() {
		var s = Math.max(0, Math.ceil((end - Date.now()) / 1000));
		var text = Math.floor(s / 60) + ':' + ('0' + (s % 60)).slice(-2);
		document.querySelectorAll('[data-hitung]').forEach(function (el) { el.textContent = text; });
		if (s > 0) { setTimeout(tick, 1000); return; }
		box.querySelector('[data-kunci-teks]').textContent = 'Waktu tunggu selesai. Silakan masuk lagi.';
		btn.disabled = false;
		btn.textContent = 'Masuk';
	}
	tick();
})();

/* Pesan validasi berbahasa Indonesia (bawaan browser mengikuti bahasa perangkat) */
document.querySelectorAll('#email, #password').forEach(function (input) {
	input.addEventListener('invalid', function () {
		input.setCustomValidity(input.validity.valueMissing ? (input.id === 'email' ? 'Isi email Anda.' : 'Isi kata sandi Anda.')
			: input.validity.typeMismatch ? 'Format email tidak valid, mis. nama@unitedfarmatic.com.' : '');
	});
	input.addEventListener('input', function () { input.setCustomValidity(''); });
});
