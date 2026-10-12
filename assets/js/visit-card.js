/* Kartu kunjungan hari ini: check-in / check-out / jam absen lewat controller Kunjungan (views/partials/visit_card.php) */
// Alur kunjungan: check-in / check-out / jam absen → controller Kunjungan (AJAX)
(function () {
	var card  = document.querySelector('[data-visit]');
	var order = ['Belum Mulai', 'Berjalan', 'Selesai'];

	function render() {
		var status = card.dataset.status;
		var idx    = order.indexOf(status);

		document.querySelectorAll('[data-show-when]').forEach(function (el) {
			el.classList.toggle('hidden', el.dataset.showWhen.split(',').indexOf(status) === -1);
		});

		var tpl = document.querySelector('template[data-badge="' + status + '"]');
		if (tpl) card.querySelector('[data-status-badge]').innerHTML = tpl.innerHTML;

		card.querySelectorAll('[data-step]').forEach(function (li) {
			var n    = parseInt(li.dataset.step, 10);
			var done = (idx === 1 && n === 1) || idx === 2;
			var cur  = (idx === 0 && n === 1) || (idx === 1 && n === 2);
			var dot  = li.querySelector('[data-step-dot]');
			var lbl  = li.querySelector('[data-step-label]');
			dot.className = 'grid h-8 w-8 place-items-center rounded-full border-2 text-sm font-semibold ' +
				(done ? 'border-brand-mint-700 bg-brand-mint-700 text-white'
				      : cur ? 'border-accent bg-brand-pink-50 text-accent-strong'
				            : 'border-line-200 text-ink-500');
			dot.textContent = done ? '✓' : n;
			lbl.className = 'text-xs font-medium ' + (done ? 'text-brand-mint-800' : cur ? 'text-accent-strong' : 'text-ink-500');
		});
	}

	function apply(v) {
		card.dataset.status = v.status === 'Ditutup Otomatis' ? 'Selesai' : v.status;
		card.querySelector('[data-checkin]').textContent = v.check_in || '—';
		card.querySelector('[data-checkout]').textContent = v.check_out || '—';
		render();
	}

	var absen = card.querySelector('[data-absen]');
	absen.addEventListener('change', function () {
		if (card.dataset.status !== 'Berjalan') return; // sebelum check-in, dikirim bersama check-in
		api('kunjungan/absen', { jam_absen: absen.value }).then(function (json) { handleResponse(json); });
	});

	card.addEventListener('click', function (e) {
		var btn = e.target.closest('[data-action]');
		if (!btn) return;
		var confirmBox = card.querySelector('[data-confirm-checkout]');

		switch (btn.dataset.action) {
			case 'checkin':
				btn.disabled = true;
				api('kunjungan/checkin', { jam_absen: absen.value }).then(function (json) {
					btn.disabled = false;
					if (handleResponse(json)) apply(json.visit);
				});
				break;
			case 'ask-checkout':
				confirmBox.classList.remove('hidden');
				break;
			case 'cancel-checkout':
				confirmBox.classList.add('hidden');
				break;
			case 'checkout':
				btn.disabled = true;
				api('kunjungan/checkout', {}).then(function (json) {
					btn.disabled = false;
					confirmBox.classList.add('hidden');
					if (handleResponse(json)) apply(json.visit);
				});
				break;
		}
	});

	render();
})();
