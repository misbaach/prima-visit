// Tablet-first untuk BA & TL: di perangkat sentuh, target ≥ 44 px di semua lebar (termasuk tablet mendatar ≥ 1024 px);
// ukuran ringkas desktop hanya untuk perangkat ber-mouse (varian Tailwind mouse: = hover & pointer fine).
const env = require('../lib/env');
const lb = require('../lib/logbook');
const B = env.BASE + '/index.php';
let failures = 0;
const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) failures++; };

(async () => {
  const browser = await env.launch();
  const errors = [];
  async function login(email, opt) {
    const p = await (await browser.newContext(opt)).newPage();
    p.on('pageerror', e => errors.push(email + ': ' + e.message));
    await p.goto(B + '/login'); await p.fill('#email', email); await p.fill('#password', 'Primaderma123');
    await p.click('button[type=submit]'); await p.waitForURL(/dashboard/);
    return p;
  }
  // Kontrol yang tampil & bukan tautan di dalam kalimat: tinggi minimum
  const smallest = p => p.evaluate(() => {
    const out = [];
    for (const el of document.querySelectorAll('main a[href], main button, main input:not([type=hidden]):not([type=checkbox]):not([type=radio]):not([type=file]), main select, header button, header input, header a[href]')) {
      const s = getComputedStyle(el), r = el.getBoundingClientRect();
      if (!r.width || !r.height || s.visibility === 'hidden' || el.closest('.sr-only, [data-dropdown].hidden, [data-modal]:not(.flex)')) continue;
      if (s.display === 'inline' && (el.parentElement.innerText || '').trim().length > (el.innerText || '').trim().length + 3) continue;
      out.push([Math.round(r.height), (el.getAttribute('aria-label') || el.textContent || el.name || '').replace(/\s+/g, ' ').trim().slice(0, 30)]);
    }
    return out.sort((a, b) => a[0] - b[0]).slice(0, 3);
  });
  const TOUCH_L = { viewport: { width: 1024, height: 768 }, hasTouch: true, isMobile: true };
  const PAGES = { 'ayu.ba@primaderma.id': ['/dashboard', '/stok', '/logbook', '/permohonan', '/customer'], 'bayu.tl@primaderma.id': ['/dashboard', '/permohonan', '/performa', '/target', '/logbook'] };
  for (const [email, pages] of Object.entries(PAGES)) {
    const p = await login(email, TOUCH_L);
    for (const url of pages) {
      await p.goto(B + url);
      const s = await smallest(p);
      ok(s.length && s[0][0] >= 44, `Tablet sentuh 1024 px ${email.split('.')[0]} ${url}: kontrol terkecil ${s[0] ? s[0][0] + ' px (' + s[0][1] + ')' : '-'}`);
    }
  }
  const desk = await login('bayu.tl@primaderma.id', { viewport: { width: 1280, height: 900 } });
  await desk.goto(B + '/permohonan');
  const h = await desk.evaluate(() => Math.round(document.querySelector('[data-notif-toggle]').getBoundingClientRect().height));
  ok(h === 40 && await desk.evaluate(() => matchMedia('(hover: hover) and (pointer: fine)').matches), 'Desktop ber-mouse 1280 px: ukuran ringkas tetap (tombol ikon 40 px)');
  const tab = await login('ayu.ba@primaderma.id', { viewport: { width: 768, height: 1024 }, hasTouch: true, isMobile: true });
  await tab.goto(B + '/logbook/tambah');
  await lb.phone(tab, '081255550099');   // customer baru → profil (kecamatan) tampil
  const w = await tab.evaluate(() => Math.round(document.querySelector('#kecamatan_kode-cb').getBoundingClientRect().width));
  ok(w >= 240, `Tablet tegak: pilihan Kecamatan LogBook cukup lebar (${w} px, tidak terpotong)`);

  ok(errors.length === 0, 'Tanpa error JS: ' + (errors.join(' | ') || '0'));
  console.log(failures ? failures + ' FAILED' : 'ALL PASSED');
  await browser.close();
  process.exit(failures ? 1 : 0);
})().catch(e => { console.error(e); process.exit(2); });
