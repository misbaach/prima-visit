/* Foto unggahan dikompres di browser sebelum dikirim (views/partials/photo_input.php):
   sisi terpanjang ≤ data-max-side (bawaan 2000 px agar tulisan di foto surat tetap terbaca), WebP — JPEG bila browser
   tidak bisa membuat WebP (Safari lama). File di <input> diganti hasil kompresi; server (Photo_upload) tetap memeriksa & meng-encode ulang.
   Form dapat mengecek window.photoBusy(form) sebelum dikirim. */
document.addEventListener("DOMContentLoaded", function () {
	var QUALITY = 0.82;

	function load(file) {
		return new Promise(function (resolve, reject) {
			var url = URL.createObjectURL(file), img = new Image();
			img.onload = function () { resolve({ img: img, url: url }); };
			img.onerror = function () { URL.revokeObjectURL(url); reject(new Error('foto tidak bisa dibaca')); };
			img.src = url;
		});
	}
	function encode(canvas, type) {
		return new Promise(function (resolve) { canvas.toBlob(resolve, type, QUALITY); });
	}
	async function compress(file, maxSide) {
		var src = await load(file), w = src.img.naturalWidth, h = src.img.naturalHeight;
		var scale = Math.min(1, maxSide / Math.max(w, h)), c = document.createElement('canvas');
		c.width = Math.round(w * scale);
		c.height = Math.round(h * scale);
		c.getContext('2d').drawImage(src.img, 0, 0, c.width, c.height);
		URL.revokeObjectURL(src.url);
		var blob = await encode(c, 'image/webp');
		if (!blob || blob.type !== 'image/webp') blob = await encode(c, 'image/jpeg');   // sebagian browser diam-diam memberi PNG
		if (!blob) throw new Error('foto gagal dikompres');
		return new File([blob], 'foto.' + (blob.type === 'image/webp' ? 'webp' : 'jpg'), { type: blob.type });
	}

	function setup(field) {
		var input = field.querySelector('[data-photo-input]'), pick = field.querySelector('[data-photo-pick]');
		var preview = field.querySelector('[data-photo-preview]'), img = field.querySelector('[data-photo-img]');
		var status = field.querySelector('[data-photo-status]'), info = field.querySelector('[data-photo-info]');
		function show(on) {
			pick.classList.toggle('hidden', on);
			preview.classList.toggle('hidden', !on);
			preview.classList.toggle('flex', on);
		}
		function clearError() {
			field.querySelectorAll('[data-field-error]').forEach(function (el) { el.remove(); });
			input.removeAttribute('aria-invalid');
		}
		input.addEventListener('change', async function () {
			var file = input.files[0];
			if (!file) { show(false); return; }   // pemilih file dibatalkan
			field.dataset.photoBusy = '1';
			status.textContent = 'Memproses foto…';
			info.textContent = '';
			show(true);
			try {
				var out = await compress(file, parseInt(input.dataset.maxSide || field.dataset.maxSide, 10) || 2000);
				var dt = new DataTransfer();
				dt.items.add(out);
				input.files = dt.files;
				if (img.src) URL.revokeObjectURL(img.src);
				img.src = URL.createObjectURL(out);
				status.textContent = 'Foto siap dikirim';
				info.textContent = Math.max(1, Math.round(out.size / 1024)).toLocaleString('id-ID') + ' KB';
				clearError();
			} catch (e) {
				input.value = '';
				show(false);
				showToast('Foto tidak bisa dibaca. Ambil foto ulang atau pilih foto lain (JPG/PNG).', true);
			}
			delete field.dataset.photoBusy;
		});
		field.querySelector('[data-photo-change]').addEventListener('click', function () { input.click(); });
		if (input.form) input.form.addEventListener('reset', function () { show(false); clearError(); });   // form.reset() mengosongkan file
		field.addEventListener('photo:clear', function () { input.value = ''; show(false); clearError(); });   // kosongkan setelah foto tersimpan
	}

	document.querySelectorAll('[data-photo-field]').forEach(setup);
	window.photoField = setup;   // input foto yang ditambahkan belakangan (mis. per baris tester di form permohonan)
	window.photoBusy = function (root) { return !!root.querySelector('[data-photo-field][data-photo-busy]'); };
});
