// Audit UI menyeluruh (bukan bagian uji harian, ±8 menit — jalankan: bash tools/tests/run.sh ui-audit).
// Tiap peran menelusuri tautan dari dashboard (BFS), lalu setiap halaman diperiksa per ukuran layar:
// status HTTP, error JS, halaman kosong, geser horizontal, elemen keluar layar, target sentuh < 44 px (perangkat sentuh),
// teks < 12 px, teks terpotong, gambar rusak, axe WCAG 2 A/AA. Hasil: tools/tests/.out/ui-audit.json (+ tangkapan layar tablet BA/TL).
const env = require('../lib/env');
const fs = require('fs');
const B = env.BASE + '/index.php';
const AXE = env.axe();

const VIEWPORTS = {
  hp:      { width: 390, height: 844, touch: true },
  tabletP: { width: 768, height: 1024, touch: true },
  tabletL: { width: 1024, height: 768, touch: true },
  desktop: { width: 1280, height: 900, touch: false },
};
const ROLES = {
  ba:    { email: 'ayu.ba@primaderma.id',     vps: ['hp', 'tabletP', 'tabletL'] },
  tl:    { email: 'bayu.tl@primaderma.id',    vps: ['hp', 'tabletP', 'tabletL'] },
  mr:    { email: 'sinta.mr@primaderma.id',   vps: ['tabletL', 'desktop', 'hp'] },
  admin: { email: 'rina.admin@primaderma.id', vps: ['tabletL', 'desktop'] },
};
const SKIP = /logout|keluar|export|\/ekspor|download|\/templat|lampiran|\/foto|foto-produk|tanda-tangan\/|notifikasi\/buka|\/hapus|\/ttd\/|\.xlsx|\.pdf|\/pdf|mailto:|tel:|wa\.me|javascript:/i;
const MAX_PAGES = 70, PER_PATTERN = 2;

const pattern = u => { const x = new URL(u); return x.pathname.replace(/\/\d+(?=\/|$)/g, '/:n') + '?' + [...x.searchParams.keys()].sort().join('&'); };

/* Diperiksa di dalam halaman */
function inspect(touch) {
  const W = innerWidth, out = { hscroll: document.documentElement.scrollWidth - W, offscreen: [], small: [], tiny: [], clipped: [], broken: [], blank: false, deadEnd: false };
  const srOnly = el => !!el.closest('.sr-only') || (el.getBoundingClientRect().width <= 1 && el.getBoundingClientRect().height <= 1);
  const vis = el => { const s = getComputedStyle(el), r = el.getBoundingClientRect(); return s.visibility !== 'hidden' && s.display !== 'none' && +s.opacity > 0 && r.width > 0 && r.height > 0; };
  const hiddenUp = el => { for (let p = el; p; p = p.parentElement) { const s = getComputedStyle(p); if (s.display === 'none' || s.visibility === 'hidden') return true; if (p.matches('[data-modal]:not(.flex), [data-dropdown].hidden, #sidebar')) return true; } return false; };
  const scrollerUp = el => { for (let p = el.parentElement; p && p !== document.body; p = p.parentElement) { const ox = getComputedStyle(p).overflowX; if (ox === 'auto' || ox === 'scroll' || ox === 'hidden') return true; } return false; };
  const name = el => (el.tagName.toLowerCase() + (el.id ? '#' + el.id : '') + (el.getAttribute('aria-label') ? '[' + el.getAttribute('aria-label').slice(0, 30) + ']' : '') + ' "' + (el.textContent || el.value || '').replace(/\s+/g, ' ').trim().slice(0, 40) + '"');
  const main = document.querySelector('main') || document.body;
  out.blank = (main.innerText || '').replace(/\s+/g, ' ').trim().length < 40;
  out.deadEnd = ![...main.querySelectorAll('a[href], button, form, [data-modal-open], summary')].some(el => vis(el) && !srOnly(el));   // tidak ada langkah lanjut selain menu
  for (const el of document.querySelectorAll('body *')) {
    if (!vis(el) || hiddenUp(el) || srOnly(el)) continue;
    const r = el.getBoundingClientRect();
    if ((r.right > W + 1 || r.left < -1) && !scrollerUp(el) && out.offscreen.length < 8) out.offscreen.push(name(el) + ' ' + Math.round(r.left) + '..' + Math.round(r.right));
    const own = [...el.childNodes].some(n => n.nodeType === 3 && n.textContent.trim());
    const fs = parseFloat(getComputedStyle(el).fontSize);
    if (own && fs < 12 && !el.closest('[aria-hidden="true"], svg, .sr-only') && out.tiny.length < 8) out.tiny.push(name(el) + ' ' + fs + 'px');
    const s = getComputedStyle(el);
    if (own && (s.overflow === 'hidden' || s.overflowX === 'hidden') && el.scrollWidth > el.clientWidth + 2 && s.textOverflow !== 'ellipsis' && !s.webkitLineClamp?.match(/\d/) && out.clipped.length < 8) out.clipped.push(name(el));
  }
  if (touch) {
    for (const el of document.querySelectorAll('a[href], button, input:not([type=hidden]), select, textarea, [role=button], summary')) {
      if (!vis(el) || hiddenUp(el) || el.closest('.sr-only')) continue;
      if (el.matches('input[type=checkbox], input[type=radio], input[type=file]') ) continue;   // dibungkus label besar
      const s = getComputedStyle(el), r = el.getBoundingClientRect();
      const inline = s.display === 'inline' && el.parentElement && (el.parentElement.innerText || '').trim().length > (el.innerText || '').trim().length + 3;
      if (inline) continue;   // tautan di dalam kalimat (pengecualian WCAG 2.5.8)
      if ((r.height < 43.5 || r.width < 24) && out.small.length < 12) out.small.push(name(el) + ' ' + Math.round(r.width) + '×' + Math.round(r.height));
    }
  }
  for (const img of document.images) if (img.complete && img.naturalWidth === 0 && vis(img)) out.broken.push(img.getAttribute('src'));
  return out;
}

(async () => {
  const browser = await env.launch();
  const report = { pages: {}, issues: [], http: [] };
  const add = (role, vp, url, type, detail) => report.issues.push({ role, vp, page: url.replace(B, ''), type, detail });

  async function login(role, vp) {
    const v = VIEWPORTS[vp];
    const ctx = await browser.newContext({ viewport: { width: v.width, height: v.height }, hasTouch: v.touch, isMobile: v.touch });
    const p = await ctx.newPage();
    p._errors = [];
    p.on('pageerror', e => p._errors.push('pageerror: ' + e.message));
    p.on('console', m => { if (m.type() === 'error' && !/favicon/.test(m.text())) p._errors.push('console: ' + m.text().slice(0, 160)); });
    await p.goto(B + '/login'); await p.fill('#email', ROLES[role].email); await p.fill('#password', 'Primaderma123');
    await p.click('button[type=submit]'); await p.waitForLoadState('load');
    return p;
  }

  // 1. Penemuan halaman (tablet tegak, perangkat sentuh)
  for (const role of Object.keys(ROLES)) {
    const p = await login(role, ROLES[role].vps.includes('tabletP') ? 'tabletP' : 'tabletL');
    const queue = [p.url()], seen = new Set(), perPattern = {}, pages = [];
    while (queue.length && pages.length < MAX_PAGES) {
      const url = queue.shift();
      const key = url.split('#')[0];
      if (seen.has(key)) continue;
      seen.add(key);
      const pt = pattern(key);
      if ((perPattern[pt] = (perPattern[pt] || 0) + 1) > PER_PATTERN) continue;
      let res;
      try { res = await p.goto(key, { waitUntil: 'load', timeout: 20000 }); } catch (e) { report.http.push({ role, url: key.replace(B, ''), status: 'timeout' }); continue; }
      const status = res ? res.status() : 0;
      if (status >= 400) { report.http.push({ role, url: key.replace(B, ''), status, from: 'crawl' }); continue; }
      if (!p.url().startsWith(env.BASE) || /\/login/.test(p.url())) { report.http.push({ role, url: key.replace(B, ''), status: 'redirect ' + p.url().replace(B, '') }); continue; }
      pages.push(p.url().split('#')[0]);
      const links = await p.$$eval('a[href]', as => as.map(a => a.href));
      for (const l of links) if (l.startsWith(env.BASE) && !SKIP.test(l) && !seen.has(l.split('#')[0])) queue.push(l);
    }
    report.pages[role] = [...new Set(pages)];
    await p.context().close();
    console.log(role + ': ' + report.pages[role].length + ' halaman');
  }

  // 2. Pemeriksaan per ukuran layar
  for (const role of Object.keys(ROLES)) {
    for (const vp of ROLES[role].vps) {
      const p = await login(role, vp);
      const touch = VIEWPORTS[vp].touch;
      for (const url of report.pages[role]) {
        p._errors = [];
        let res;
        try { res = await p.goto(url, { waitUntil: 'load', timeout: 20000 }); await p.waitForTimeout(150); } catch (e) { add(role, vp, url, 'timeout', e.message.slice(0, 80)); continue; }
        if (res && res.status() >= 400) { add(role, vp, url, 'http', res.status()); continue; }
        const r = await p.evaluate(inspect, touch);
        if (r.blank) add(role, vp, url, 'kosong', 'isi <main> < 40 karakter');
        if (r.deadEnd) add(role, vp, url, 'jalan-buntu', 'tidak ada tautan / tombol / form di <main>');
        if (r.hscroll > 1) add(role, vp, url, 'geser-horizontal', r.hscroll + 'px');
        if (r.offscreen.length) add(role, vp, url, 'keluar-layar', r.offscreen);
        if (r.small.length) add(role, vp, url, 'target-kecil', r.small);
        if (r.tiny.length) add(role, vp, url, 'teks-kecil', r.tiny);
        if (r.clipped.length) add(role, vp, url, 'terpotong', r.clipped);
        if (r.broken.length) add(role, vp, url, 'gambar-rusak', r.broken);
        if (p._errors.length) add(role, vp, url, 'error-js', p._errors.slice(0, 3));
        if (vp === ROLES[role].vps[0]) {
          await p.evaluate(AXE);
          const v = await p.evaluate(async () => (await axe.run(document, { runOnly: { type: 'tag', values: ['wcag2a', 'wcag2aa', 'wcag21aa'] } })).violations.map(x => x.id + ' (' + x.nodes.length + ') ' + x.nodes[0].target.join(' ')));
          if (v.length) add(role, vp, url, 'axe', v);
        }
        if ((role === 'ba' || role === 'tl') && vp === 'tabletP') {
          const name = role + '_' + url.replace(B, '').replace(/[^a-z0-9]+/gi, '_').slice(0, 60);
          fs.mkdirSync(env.out('audit'), { recursive: true });
          await p.screenshot({ path: env.out('audit/' + name + '.png'), fullPage: true });
        }
      }
      await p.context().close();
      console.log('diperiksa: ' + role + ' @ ' + vp);
    }
  }

  fs.writeFileSync(env.out('ui-audit.json'), JSON.stringify(report, null, 1));
  const byType = {};
  report.issues.forEach(i => { byType[i.type] = (byType[i.type] || 0) + 1; });
  console.log('RINGKASAN ' + JSON.stringify(byType) + ' · http ' + report.http.length);
  console.log('Laporan: tools/tests/.out/ui-audit.json · tangkapan layar tablet BA/TL: tools/tests/.out/audit/');
  await browser.close();
  process.exit(report.issues.length || report.http.length ? 1 : 0);
})().catch(e => { console.error(e); process.exit(2); });
