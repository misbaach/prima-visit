/*
 * Sidebar desktop & kotak cari topbar (redesign sidebar 24 Des 2026; markup di layouts/_sidebar.php & header.php):
 * - tombol ciut/lebar (≥ 1280px): kelas html.sb-ciut + cookie pf_sidebar (dibaca server, jadi tidak berkedip saat dimuat);
 * - sidebar ciut: tooltip label (+ jumlah lencana) saat disorot/difokus, flyout isi <details> (Analitik, Data Master, Akun & Akses);
 * - kotak cari: saran dari menu sidebar (termasuk submenu) + "Cari … di LogBook / Data Customer"; tombol "/" memfokuskan.
 * Laci menu HP/tablet tetap di app.js.
 */
(function () {
	'use strict';
	var root = document.documentElement, side = document.getElementById('sidebar');
	if (!side) return;
	var wide = window.matchMedia('(min-width: 1280px)');
	function collapsed() { return wide.matches && root.classList.contains('sb-ciut'); }
	function label(el) { var t = el.querySelector('[data-sb-text]'); return t ? t.textContent.trim() : ''; }
	function edge() { return side.getBoundingClientRect().right; }   // tooltip & flyout muncul di kanan rel
	function count(el) { var b = el.querySelector('[data-sb-badge]'); return b ? b.textContent.replace(/\D/g, '') : ''; }

	/* ---------- tooltip (sidebar ciut) ---------- */
	var tip = document.createElement('div');
	tip.className = 'pointer-events-none fixed z-[60] hidden whitespace-nowrap rounded-md bg-ink-900 px-2.5 py-1.5 text-xs font-medium text-white shadow-lg';
	tip.setAttribute('aria-hidden', 'true');   // label sudah dibaca dari tautannya sendiri
	document.body.appendChild(tip);
	function hideTip() { tip.classList.add('hidden'); }
	function showTip(el) {
		if (!collapsed() || el === flyFrom) return hideTip();
		var r = el.getBoundingClientRect(), n = count(el);
		tip.textContent = label(el) + (n ? ' · ' + n : '');
		tip.classList.remove('hidden');
		tip.style.left = (edge() + 8) + 'px';
		tip.style.top = Math.round(r.top + r.height / 2 - tip.offsetHeight / 2) + 'px';
	}
	['mouseover', 'focusin'].forEach(function (t) {
		side.addEventListener(t, function (e) { var el = e.target.closest('[data-sb-link]'); if (el) showTip(el); });
	});
	['mouseout', 'focusout'].forEach(function (t) {
		side.addEventListener(t, function (e) { if (e.target.closest('[data-sb-link]')) hideTip(); });
	});

	/* ---------- flyout isi <details> (sidebar ciut) ---------- */
	var fly = document.createElement('div'), flyFrom = null;
	fly.className = 'fixed z-[60] hidden w-60 rounded-lg border border-line-300 bg-white py-2 shadow-lg';
	fly.setAttribute('data-sb-flyout', '');
	document.body.appendChild(fly);
	function flyLink(a) {
		var c = document.createElement('a'), on = a.getAttribute('aria-current') === 'page';
		c.href = a.href;
		c.className = 'relative flex min-h-10 items-center gap-3 px-4 py-2 text-sm transition-colors '
			+ (on ? 'bg-brand-pink-100 font-semibold text-ink-900' : 'font-medium text-ink-700 hover:bg-paper hover:text-ink-900');
		if (on) c.setAttribute('aria-current', 'page');
		c.innerHTML = a.innerHTML;   // salinan markup server: label + lencana
		return c;
	}
	function openFly(sum) {
		var head = document.createElement('p');
		head.className = 'px-4 pb-1.5 text-[11px] font-semibold uppercase tracking-wider text-ink-600';
		head.textContent = label(sum);
		fly.innerHTML = '';
		fly.setAttribute('aria-label', label(sum));
		fly.appendChild(head);
		sum.parentNode.querySelectorAll('[data-sb-sub] a').forEach(function (a) { fly.appendChild(flyLink(a)); });
		fly.classList.remove('hidden');
		var r = sum.getBoundingClientRect();
		fly.style.left = (edge() + 8) + 'px';
		fly.style.top = Math.max(8, Math.min(r.top - 8, window.innerHeight - fly.offsetHeight - 8)) + 'px';
		flyFrom = sum;
		sum.setAttribute('aria-expanded', 'true');
		hideTip();
	}
	function closeFly(back) {
		if (!flyFrom) return;
		fly.classList.add('hidden');
		flyFrom.removeAttribute('aria-expanded');
		if (back) flyFrom.focus();
		flyFrom = null;
	}
	side.addEventListener('click', function (e) {
		var sum = e.target.closest('[data-sb-fold] > summary');
		if (!sum || !collapsed()) return;
		e.preventDefault();   // sidebar ciut: <details> tidak dibuka di tempat
		var same = flyFrom === sum;
		closeFly();
		if (same) return;
		openFly(sum);
		if (e.detail === 0) { var first = fly.querySelector('a'); if (first) first.focus(); }   // dari keyboard: fokus ke isi
	});
	document.addEventListener('click', function (e) {
		if (flyFrom && !fly.contains(e.target) && !flyFrom.contains(e.target)) closeFly();
	});
	document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && flyFrom) closeFly(true); });
	fly.addEventListener('focusout', function (e) {
		if (flyFrom && e.relatedTarget && !fly.contains(e.relatedTarget) && e.relatedTarget !== flyFrom) closeFly();
	});
	function reset() { hideTip(); closeFly(); }
	var nav = side.querySelector('[data-sb-nav]');
	if (nav) nav.addEventListener('scroll', reset, { passive: true });
	window.addEventListener('resize', reset);

	/* ---------- ciut / lebar (transisi halus: html.sb-anim, lihat app.css) ---------- */
	var FADE = 140, MOVE = 280, timer = null, want = root.classList.contains('sb-ciut');
	var still = window.matchMedia('(prefers-reduced-motion: reduce)');
	function resize(c) {
		clearTimeout(timer);
		if (still.matches) { root.classList.toggle('sb-ciut', c); return; }
		root.classList.add('sb-anim');   // teks memudar dulu
		var done = function () { timer = setTimeout(function () { root.classList.remove('sb-anim'); }, MOVE); };
		if (!c) { root.classList.remove('sb-ciut'); done(); return; }   // melebar: lebar dulu, teks muncul setelahnya
		timer = setTimeout(function () { root.classList.add('sb-ciut'); done(); }, FADE);
	}
	var toggle = document.querySelector('[data-sidebar-collapse]');
	if (toggle) toggle.addEventListener('click', function () {
		var c = want = !want;
		resize(c);
		document.cookie = 'pf_sidebar=' + (c ? 'ciut' : 'lebar') + '; path=/; max-age=31536000; samesite=lax';
		toggle.setAttribute('aria-expanded', c ? 'false' : 'true');
		toggle.setAttribute('aria-label', c ? 'Lebarkan menu' : 'Ciutkan menu');
		reset();
	});

	/* ---------- kotak cari: saran menu + cari data ---------- */
	var form = document.querySelector('[data-menu-search]');
	if (form) search(form);

	function search(form) {
		var input = form.querySelector('input[name=q]'), list = form.querySelector('[data-search-list]');
		var target = form.getAttribute('data-search-target'), opts = [], pick = -1;
		var menu = [].map.call(side.querySelectorAll('a[data-sb-item]'), function (a) {
			return { href: a.href, text: label(a), group: a.getAttribute('data-sb-group') || '' };
		});
		function option(href, text, note) {
			var o = document.createElement(href ? 'a' : 'button');
			if (href) o.href = href; else o.type = 'submit';
			o.id = 'cari-opsi-' + opts.length;
			o.tabIndex = -1;
			o.setAttribute('role', 'option');
			o.className = 'flex min-h-10 w-full items-center justify-between gap-3 px-3 py-2 text-left text-sm text-ink-900 hover:bg-paper'
				+ ' aria-selected:bg-brand-pink-100';
			[[text, 'min-w-0 truncate font-medium'], [note, 'shrink-0 text-xs text-ink-600']].forEach(function (p) {
				var s = document.createElement('span'); s.className = p[1]; s.textContent = p[0]; o.appendChild(s);
			});
			list.appendChild(o);
			opts.push(o);
		}
		// tiap kata yang diketik = awal salah satu kata label/bagian ("sto" → Stok Toko, bukan Data Customer)
		function matches(text, q) {
			var words = text.toLowerCase().split(/[^a-z0-9]+/);
			return q.split(/\s+/).every(function (w) { return words.some(function (x) { return x.indexOf(w) === 0; }); });
		}
		function close() {
			list.classList.add('hidden');
			input.setAttribute('aria-expanded', 'false');
			input.removeAttribute('aria-activedescendant');
		}
		function render() {
			var raw = input.value.trim(), q = raw.toLowerCase();
			list.innerHTML = ''; opts = []; pick = -1;
			if (!q) return close();
			menu.filter(function (m) { return matches(m.text + ' ' + m.group, q); }).slice(0, 6)
				.forEach(function (m) { option(m.href, m.text, m.group || 'Menu'); });
			if (target) option(null, 'Cari “' + raw + '”', 'di ' + target);
			if (!opts.length) return close();
			list.classList.remove('hidden');
			input.setAttribute('aria-expanded', 'true');
		}
		function move(d) {
			if (!opts.length) return;
			if (pick >= 0) opts[pick].removeAttribute('aria-selected');
			pick = (pick + d + opts.length) % opts.length;
			opts[pick].setAttribute('aria-selected', 'true');
			input.setAttribute('aria-activedescendant', opts[pick].id);
			opts[pick].scrollIntoView({ block: 'nearest' });
		}
		input.addEventListener('input', render);
		input.addEventListener('focus', render);
		input.addEventListener('keydown', function (e) {
			if (e.key === 'ArrowDown' || e.key === 'ArrowUp') { e.preventDefault(); move(e.key === 'ArrowDown' ? 1 : -1); }
			else if (e.key === 'Escape') close();
			else if (e.key === 'Enter' && pick >= 0 && opts[pick].href) { e.preventDefault(); window.location.href = opts[pick].href; }
		});
		form.addEventListener('submit', function (e) {
			if (target && input.value.trim()) return;   // cari LogBook / Data Customer (?q=)
			e.preventDefault();
			var first = list.querySelector('a[href]');
			if (first) window.location.href = first.href;
		});
		document.addEventListener('click', function (e) { if (!form.contains(e.target)) close(); });
		document.addEventListener('keydown', function (e) {
			var el = document.activeElement, typing = el && (/^(INPUT|TEXTAREA|SELECT)$/.test(el.tagName) || el.isContentEditable);
			if (e.key === '/' && !typing && !e.ctrlKey && !e.metaKey && input.offsetParent) { e.preventDefault(); input.focus(); }
		});
	}
})();
