/* Kunjungan TL — checklist per bagian (views/kunjungan_tl/index.php + _bagian.php): tiap bagian disimpan sendiri tanpa reload;
 * setelah tersimpan bagian ditandai ✓ & dilipat, bagian berikutnya yang belum diisi dibuka, dan tombol check-out aktif
 * begitu semua bagian wajib tersimpan (server tetap memeriksa saat check-out). */
document.addEventListener("DOMContentLoaded", function () {
	var list = document.querySelector('[data-checklist]');
	if (!list) return;
	var progress = document.querySelector('[data-progress-text]'), checkout = document.querySelector('[data-checkout-btn]');
	var CHECK = '<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="h-3.5 w-3.5" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m4.5 12.75 6 6 9-13.5"/></svg>';

	function markSaved(card, json) {
		var dot = card.querySelector('[data-section-dot]');
		dot.className = 'grid h-6 w-6 shrink-0 place-items-center rounded-full bg-brand-mint-600 text-xs text-white';
		dot.innerHTML = CHECK;
		var now = new Date();
		card.querySelector('[data-section-status]').textContent = 'Tersimpan ' + String(now.getHours()).padStart(2, '0') + ':' + String(now.getMinutes()).padStart(2, '0');
		var req = card.querySelector('[data-photo-required]');
		if (req) req.removeAttribute('data-photo-required');   // foto wajib sudah ada di server
		if (json.foto_url) showSavedPhoto(card, json.foto_url);
		card.open = false;
		var next = [].filter.call(list.querySelectorAll('[data-section]'), function (c) { return json.tersimpan.indexOf(c.dataset.section) === -1; })[0];
		if (next) { next.open = true; next.scrollIntoView({ behavior: 'smooth', block: 'start' }); }
		else progress.scrollIntoView({ behavior: 'smooth', block: 'center' });
	}
	// Foto tersimpan: tampilkan gambar mininya & kosongkan pilihan file (tidak terunggah ulang saat bagian disimpan lagi)
	function showSavedPhoto(card, url) {
		var field = card.querySelector('[data-photo-field]');
		if (!field) return;
		var link = card.querySelector('[data-saved-photo]');
		if (!link) {
			link = document.createElement('a');
			link.target = '_blank'; link.rel = 'noopener'; link.setAttribute('data-saved-photo', '');
			link.className = 'inline-flex items-center gap-3 rounded-lg border border-line-200 p-2 text-sm text-ink-700 hover:bg-paper';
			link.innerHTML = '<img alt="Foto tersimpan" class="h-14 w-14 rounded-md object-cover"><span>Foto tersimpan — pilih foto baru di bawah untuk mengganti</span>';
			field.parentNode.insertBefore(link, field);
		}
		link.href = url;
		link.querySelector('img').src = url;
		field.dispatchEvent(new CustomEvent('photo:clear'));
	}
	function updateProgress(json) {
		progress.textContent = json.kurang.length ? 'Belum lengkap: ' + json.kurang.join(', ') + '.' : 'Semua bagian wajib sudah tersimpan — siap check-out.' + (json.skor !== null ? ' Skor sementara ' + json.skor + '%.' : '');
		checkout.disabled = json.kurang.length > 0;
	}

	list.addEventListener('ajax:before', function (e) {
		var form = e.target;
		if (window.photoBusy && photoBusy(form)) { e.preventDefault(); showToast('Tunggu sebentar, foto masih diproses.', true); return; }
		var need = form.querySelector('[data-photo-required] [data-photo-input]');
		if (need && !need.files.length) { e.preventDefault(); showFieldErrors(form, { foto: 'Foto display wajib dilampirkan.' }); }
	}, true);
	list.addEventListener('ajax:done', function (e) {
		if (!e.detail || !e.detail.ok) return;
		var card = e.target.closest('[data-section]');
		markSaved(card, e.detail);
		updateProgress(e.detail);
		if (window.markSaved) window.markSaved();
	}, true);
});
