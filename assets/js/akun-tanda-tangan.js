/* Tanda tangan akun: gambar langsung di kanvas atau unggah gambar (views/akun/tanda_tangan.php) */
// Setelah layout memuat helper global (signaturePad, showFieldErrors)
document.addEventListener("DOMContentLoaded", function () {
	/* ---- Gambar langsung ---- */
	var draw = document.querySelector('[data-ttd-draw]');
	var pad = signaturePad(draw.querySelector('[data-sign-root]'));
	var value = draw.querySelector('[data-sign-value]');
	pad.setup();
	// Ukuran kanvas mengikuti layar (mis. HP diputar) — disiapkan ulang saat tab dibuka / ukuran berubah
	document.getElementById('tab-gambar').addEventListener('click', function () { setTimeout(pad.setup, 0); });
	var lastW = window.innerWidth;
	window.addEventListener('resize', function () { if (window.innerWidth !== lastW && pad.isEmpty()) { lastW = window.innerWidth; pad.setup(); } });
	draw.addEventListener('ajax:before', function (e) {
		if (pad.isEmpty()) {
			e.preventDefault();
			showFieldErrors(draw, { ttd_kanvas: 'Gambar tanda tangan Anda di dalam kotak terlebih dahulu.' });
			return;
		}
		value.value = pad.toDataURL();
	});

	/* ---- Unggah foto ---- */
	var input = document.getElementById('ttd-file');
	var wrap = document.querySelector('[data-preview-wrap]');
	var img = document.querySelector('[data-preview]');
	var nameEl = document.querySelector('[data-file-name]');
	function reset() { input.value = ''; img.removeAttribute('src'); wrap.classList.add('hidden'); nameEl.textContent = 'Belum ada file dipilih'; input.focus(); }
	input.addEventListener('change', function () {
		var f = input.files && input.files[0];
		nameEl.textContent = f ? f.name : 'Belum ada file dipilih';
		wrap.classList.toggle('hidden', !f);
		if (!f) return;
		if (f.size > 2 * 1024 * 1024) { showToast('Ukuran file maksimal 2 MB.', true); reset(); return; }
		img.src = URL.createObjectURL(f);
	});
	document.querySelector('[data-ttd-reset]').addEventListener('click', reset);
});
