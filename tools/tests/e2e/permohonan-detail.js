const env = require('../lib/env');
const B = env.BASE + '/index.php';
const sql = env.sql;
const AXE = env.axe();
let failures = 0;
const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) failures++; };

(async () => {
  const browser = await env.launch();
  const errors = [];
  async function login(email, vp) {
    const p = await (await browser.newContext({ viewport: vp })).newPage();
    p.on('pageerror', e => errors.push(email + ' ' + p.url() + ': ' + e.message));
    await p.goto(B + '/login'); await p.fill('#email', email); await p.fill('#password', 'Primaderma123');
    await p.click('button[type=submit]'); await env.afterLogin(p);
    return p;
  }
  const HP = { width: 390, height: 844 }, TAB = { width: 768, height: 1024 }, DESK = { width: 1280, height: 900 };
  const top = (p, s) => p.$eval(s, e => e.getBoundingClientRect().top + scrollY);
  const tl = sql("SELECT r.id FROM stock_requests r JOIN stores s ON s.id = r.store_id WHERE r.status = 'Menunggu' AND r.tahap = 'TL' AND s.kota_id = 1 ORDER BY r.id LIMIT 1");
  const toko = sql("SELECT id FROM stock_requests WHERE status = 'Menunggu' AND tahap = 'TOKO' ORDER BY id LIMIT 1");
  const pemohon = sql(`SELECT u.email FROM stock_requests r JOIN users u ON u.id = r.ba_id WHERE r.id = ${toko}`);
  const done = sql("SELECT id FROM stock_requests WHERE status = 'Disetujui' AND jalur = 'jual' ORDER BY id LIMIT 1");
  const items = id => +sql(`SELECT COUNT(*) FROM stock_request_items WHERE request_id = ${id}`);

  // ---------------------------------------------------------------- HP: Team Leader memvalidasi
  const p = await login('bayu.tl@primaderma.id', HP);
  await p.goto(B + '/permohonan/lihat/' + tl);
  ok(/Validasi Team Leader/.test(await p.textContent('[data-now]')) && /dari \d+ langkah selesai/.test(await p.textContent('[data-step-count]')),
    'Kartu status: langkah sekarang ("Validasi Team Leader") + "x dari y langkah selesai"');
  ok(!await p.isVisible('[data-timeline]') && await p.locator('[data-alur] summary').isVisible(), 'HP: alur lengkap dilipat (bisa dibuka)');
  await p.click('[data-alur] summary');
  ok(await p.isVisible('[data-timeline]'), 'Ketuk "Alur surat" → linimasa tampil');
  ok(await top(p, '[data-decide]') < await top(p, '[data-rincian]') && await top(p, '[data-decide]') < 844, 'HP: kartu validasi di layar pertama, sebelum rincian produk');
  ok(await p.locator('[data-rincian-item]').count() === items(tl) && await p.isVisible('[data-rincian]'), `Rincian produk terbaca: ${items(tl)} baris produk`);
  const fs = await p.$eval('[data-rincian-item] p', e => parseFloat(getComputedStyle(e).fontSize));
  ok(fs >= 14, 'Nama produk di rincian ≥ 14px (bukan teks surat A4) — ' + fs + 'px');
  ok(!await p.isVisible('[data-surat]') && (await p.textContent('[data-surat]')).includes('SURAT PERMOHONAN'), 'Surat format cetak dilipat (isinya tetap ada)');
  await p.$eval('[data-action-target]', e => e.scrollIntoView({ block: 'center' }));
  await p.waitForSelector('[data-action-bar].hidden', { state: 'attached', timeout: 3000 }).catch(() => {});
  ok(!await p.isVisible('[data-action-bar]'), 'Bilah aksi tersembunyi selama tombol Tolak/Setujui di kartu terlihat');
  await p.evaluate(() => window.scrollTo(0, document.body.scrollHeight));
  await p.waitForSelector('[data-action-bar]:not(.hidden)', { timeout: 3000 }).catch(() => {});
  ok(await p.isVisible('[data-action-bar]') && await p.isVisible('[data-action-bar] [data-action-jump]'), 'Gulir ke bawah → bilah "Tolak | Setujui" menempel di bawah');
  const barBox = await p.$eval('[data-action-bar]', e => e.getBoundingClientRect().bottom), nav = await p.$eval('nav.fixed.bottom-0', e => e.getBoundingClientRect().top);
  ok(barBox <= nav + 1, 'Bilah aksi di atas menu bawah HP (tidak tertutup)');
  await p.click('[data-action-bar] [data-action-jump]');
  await p.waitForSelector('#confirm-modal:not(.hidden)');
  ok(/Setujui surat permohonan/.test(await p.textContent('#confirm-modal')), '"Setujui" di bilah = tombol Setujui kartu (konfirmasi yang sama)');
  await p.click('#confirm-modal [data-modal-close]');
  await p.evaluate(AXE);
  const v = await p.evaluate(async () => (await axe.run(document, { runOnly: { type: 'tag', values: ['wcag2a', 'wcag2aa'] } })).violations.map(x => x.id + ' ' + x.nodes[0].target.join(' ')));
  ok(v.length === 0 && await p.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), 'axe + tanpa geser horizontal (HP): ' + (v.join(', ') || '0 pelanggaran'));

  await p.evaluate(() => { const b = document.querySelector('[data-approve]'); b.disabled = true; b.setAttribute('data-needs-check', ''); });
  await p.evaluate(() => window.scrollTo(0, document.body.scrollHeight));
  await p.waitForSelector('[data-action-bar]:not(.hidden)', { timeout: 3000 }).catch(() => {});
  await p.click('[data-action-bar] [data-action-jump]');
  await p.waitForTimeout(700);
  ok(await p.isHidden('#confirm-modal') && await p.evaluate(() => { const r = document.querySelector('[data-decide]').getBoundingClientRect(); return r.top < innerHeight && r.bottom > 0; }),
    'Setujui belum bisa (mis. lampiran belum dicentang): bilah menggulir ke kartu validasi, tanpa konfirmasi');

  // ---------------------------------------------------------------- HP: BA meminta tanda tangan toko
  const ba = await login(pemohon, HP);
  await ba.goto(B + '/permohonan/lihat/' + toko);
  ok(await top(ba, '[data-store-sign]') < 844, 'BA: kartu "Tanda tangan toko" di layar pertama HP');
  await ba.click('[data-surat-wrap] summary');
  ok(await ba.isVisible('[data-surat]'), 'Ketuk "Surat lengkap" → surat format cetak tampil');
  await ba.evaluate(() => window.scrollTo(0, document.body.scrollHeight));
  await ba.waitForSelector('[data-action-bar]:not(.hidden)', { timeout: 3000 }).catch(() => {});
  await ba.click('[data-action-bar] [data-modal-open="#store-sign-modal"]');
  ok(await ba.isVisible('#store-sign-modal'), 'Bilah menempel BA: "Minta tanda tangan toko" membuka kanvas tanda tangan');

  // ---------------------------------------------------------------- tablet & desktop
  const t = await login('bayu.tl@primaderma.id', TAB);
  await t.goto(B + '/permohonan/lihat/' + tl);
  const [st, dc] = [await t.$eval('[data-status-card]', e => e.getBoundingClientRect()), await t.$eval('[data-decide]', e => e.getBoundingClientRect())];
  ok(Math.abs(st.top - dc.top) < 2 && dc.left > st.right && await t.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), 'Tablet 768: status & validasi berdampingan, tanpa geser horizontal');

  const d = await login('bayu.tl@primaderma.id', DESK);
  await d.goto(B + '/permohonan/lihat/' + tl);
  ok(await d.isVisible('[data-surat]') && !await d.isVisible('[data-rincian]'), 'Desktop: surat lengkap terbuka (rincian ringkas tidak diulang)');
  ok(await d.$eval('[data-surat-aside]', e => getComputedStyle(e).position) === 'sticky' && (await d.$eval('[data-decide]', e => e.getBoundingClientRect().bottom)) <= 900,
    'Desktop: kolom kanan menempel; kartu validasi utuh di layar pertama');
  ok(!await d.isVisible('[data-timeline]') && !await d.isVisible('[data-action-bar]'), 'Desktop dengan aksi: alur dilipat agar aksi terlihat; tanpa bilah menempel');
  const ad = await login('rina.admin@primaderma.id', DESK);
  await ad.goto(B + '/permohonan/lihat/' + done);
  ok(await ad.isVisible('[data-timeline]') && /Berikutnya: Barang diterima di toko/.test(await ad.textContent('[data-now]')), 'Desktop tanpa aksi (surat selesai): alur terbuka; ringkasan "Berikutnya: Barang diterima di toko"');

  ok(errors.length === 0, 'Tanpa error JS: ' + (errors.join(' | ') || '0'));
  await browser.close();
  process.exit(failures ? 1 : 0);
})().catch(e => { console.error(e); process.exit(2); });
