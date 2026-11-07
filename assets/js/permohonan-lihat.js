document.addEventListener("DOMContentLoaded", function () {
	var check = document.querySelector('[data-periksa-check]'), approve = document.querySelector('[data-approve][data-needs-check]');
	if (check && approve) {
		var hasTtd = !!document.querySelector('[data-my-ttd]');
		check.addEventListener('change', function () {
			approve.disabled = !(check.checked && hasTtd);
			if (check.checked) approve.dataset.confirmData = JSON.stringify({ lampiran_ok: 1 });
			else delete approve.dataset.confirmData;
		});
	}

	if (window.matchMedia('(min-width: 1280px)').matches) {
		document.querySelectorAll('details[data-open-xl]').forEach(function (d) { d.open = true; });
	}

	var bar = document.querySelector('[data-action-bar]');
	var card = document.querySelector('[data-decide]') || document.querySelector('[data-store-sign]');
	var target = document.querySelector('[data-action-target]');
	if (bar && target && 'IntersectionObserver' in window) {
		new IntersectionObserver(function (entries) {
			bar.classList.toggle('hidden', entries[0].isIntersecting);
		}, { rootMargin: '-64px 0px -' + (window.innerWidth < 768 ? 80 : 16) + 'px 0px', threshold: 1 }).observe(target);  
	}
	var jump = document.querySelector('[data-action-jump]');
	if (jump) jump.addEventListener('click', function () {
		var btn = document.querySelector('[data-approve]');
		if (btn && !btn.disabled) { btn.click(); return; }
		card.scrollIntoView({ behavior: 'smooth', block: 'center' });
		if (check && !check.checked) { check.focus({ preventScroll: true }); showToast('Centang dulu "Lampiran sudah saya periksa", lalu tekan Setujui.'); }
		else showToast('Unggah tanda tangan Anda terlebih dahulu untuk menyetujui surat.');
	});

	var box = document.querySelector('[data-link-result]');
	if (box) {
		var url = box.querySelector('[data-link-url]'), linkForm = document.querySelector('[data-link-form]');
		if (linkForm) linkForm.addEventListener('ajax:done', function (e) {
			if (!e.detail || !e.detail.ok) return;
			url.value = e.detail.link;
			box.querySelector('[data-link-info]').textContent = e.detail.info;
			box.classList.remove('hidden');
			box.setAttribute('data-link-active', '');
			linkForm.remove();
			var legacy = document.querySelector('[data-link-legacy]');
			if (legacy) legacy.remove();  
			url.focus(); url.select();
		});
		box.querySelector('[data-link-copy]').addEventListener('click', function () {
			url.select();
			var done = function () { showToast('Link disalin. Tempel di chat pribadi Manager Retail.'); };
			if (navigator.clipboard) navigator.clipboard.writeText(url.value).then(done, function () { document.execCommand('copy'); done(); });
			else { document.execCommand('copy'); done(); }
		});
	}

	var modal = document.getElementById('store-sign-modal');
	if (!modal) return;
	var form = modal.querySelector('[data-store-sign-form]');
	var value = form.querySelector('[data-sign-value]');
	var pad = signaturePad(form);
	modal.addEventListener('modal:open', function () { value.value = ''; setTimeout(pad.setup, 30); });

	form.addEventListener('ajax:before', function (e) {
		if (pad.isEmpty()) {
			e.preventDefault();
			showFieldErrors(form, { ttd: 'Minta pihak toko menggambar tanda tangannya terlebih dahulu.' });
			return;
		}
		value.value = pad.toDataURL();
	});
});
