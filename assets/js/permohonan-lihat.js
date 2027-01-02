document.addEventListener("DOMContentLoaded", function () {
	// Setujui aktif bila: tanda tangan ada, lampiran dicentang (tahap pertama), cara kirim dipilih (Tester & Sample tahap MR, migrasi 047).
	// Isian ikut dikirim lewat data-confirm-data.
	var check = document.querySelector('[data-periksa-check]'), approve = document.querySelector('[data-approve]'), ship = document.querySelector('[data-ship]');
	var hasTtd = !!document.querySelector('[data-my-ttd]'), cut = document.querySelector('[data-kurangi]');
	function shipping() {
		if (!ship) return { ok: true, data: {} };
		var cara = ship.querySelector('[data-ship-cara]:checked'), who = ship.querySelector('[name=pengantar]').value, resi = ship.querySelector('[name=no_resi]').value.trim();
		var courier = ship.querySelector('[name=ekspedisi]').value.trim();
		ship.querySelectorAll('[data-ship-when]').forEach(function (box) { box.classList.toggle('hidden', !cara || box.dataset.shipWhen !== cara.value); });
		var data = {};
		if (cara) data.cara_kirim = cara.value;
		if (cara && cara.value === 'Antar' && who) data.pengantar = who;
		if (cara && cara.value === 'Ekspedisi' && courier) data.ekspedisi = courier;
		if (cara && cara.value === 'Ekspedisi' && resi) data.no_resi = resi;
		return { ok: !!cara && (cara.value !== 'Antar' || !!who), data: data };
	}
	function sync() {
		if (!approve) return;
		var s = shipping(), data = s.data;
		if (check && check.checked) data.lampiran_ok = 1;
		if (cut) cut.querySelectorAll('[data-kurangi-qty]').forEach(function (q) { if (q.value !== q.defaultValue) data[q.name] = q.value; });
		approve.disabled = !(hasTtd && (!check || check.checked) && s.ok);
		if (Object.keys(data).length) approve.dataset.confirmData = JSON.stringify(data); else delete approve.dataset.confirmData;
	}
	if (check) check.addEventListener('change', sync);
	if (ship) { ship.addEventListener('change', sync); ship.addEventListener('input', sync); }
	if (cut) cut.addEventListener('input', sync);
	if (check || ship || cut) sync();

	if (window.matchMedia('(min-width: 1280px)').matches) {
		document.querySelectorAll('details[data-open-xl]').forEach(function (d) { d.open = true; });
	}

	var bar = document.querySelector('[data-action-bar]');
	var card = document.querySelector('[data-decide]');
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
		else if (!shipping().ok) { ship.querySelector('[data-ship-cara]').focus({ preventScroll: true }); showToast('Pilih cara kirim (dan pengantarnya bila diantar sendiri), lalu tekan Setujui.'); }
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

});
