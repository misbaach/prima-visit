/* Daftar surat permohonan: tombol mata → modal foto lampiran (views/permohonan/index.php) */
document.addEventListener("DOMContentLoaded", function () {
	var modal = document.getElementById('lampiran-modal');
	var list = modal.querySelector('[data-lampiran-list]');

	document.addEventListener('click', function (e) {
		var btn = e.target.closest('[data-lampiran]');
		if (!btn) return;
		var data = JSON.parse(btn.dataset.lampiran);
		modal.querySelector('[data-lampiran-nomor]').textContent = data.nomor;
		list.innerHTML = data.items.map(function (l) {
			return '<figure class="min-w-0" data-lampiran-item="' + escapeHtml(l.jenis) + '">' +
				'<a href="' + escapeHtml(l.url) + '" target="_blank" rel="noopener" class="block overflow-hidden rounded-lg border border-line-200 bg-line-100">' +
				'<img src="' + escapeHtml(l.url) + '" alt="' + escapeHtml(l.judul) + ' surat ' + escapeHtml(data.nomor) + '" class="max-h-[60vh] w-full object-contain"></a>' +
				'<figcaption class="mt-2 flex items-center justify-between gap-2 text-sm"><span class="font-medium text-ink-900">' + escapeHtml(l.judul) + '</span>' +
				'<a href="' + escapeHtml(l.url) + '" target="_blank" rel="noopener" class="shrink-0 text-xs font-medium text-accent-strong hover:text-brand-pink-800">Buka ukuran penuh</a></figcaption></figure>';
		}).join('');
		openModal(modal, { noFocus: true });
		modal.querySelector('[data-modal-close]').focus();
	});
});
