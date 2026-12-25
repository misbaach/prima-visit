// Riwayat LogBook — revisi UI 25 Des 2026 (docs/keputusan/2026-12-25-revisi-ui-riwayat-logbook.md): daftar per hari kerja, baris
// membuka detail (≥ xl menempel di kanan setelah baris diklik, awalnya daftar selebar halaman; di bawah xl laci modal), No. HP utuh tanpa sensor,
// pil beli/sample/tester, chip rentang tanggal + pilihan cepat, Reset hanya bila tersaring, axe & tanpa geser horizontal.
const env = require('../lib/env');
const B = env.BASE + '/index.php';
const AXE = env.axe();
const sql = env.sql;
let failures = 0;
const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) failures++; };

(async () => {
  const browser = await env.launch();
  const errors = [];
  async function login(email, vp) {
    const p = await (await browser.newContext({ viewport: vp })).newPage();
    p.on('pageerror', e => errors.push(p.url() + ': ' + e.message));
    await p.goto(B + '/login'); await p.fill('#email', email); await p.fill('#password', 'Primaderma123');
    await p.click('button[type=submit]'); await env.afterLogin(p);
    return p;
  }
  const axe = async (p, label) => {
    await p.evaluate(AXE);
    const v = await p.evaluate(async () => (await axe.run('main', { runOnly: ['wcag2a', 'wcag2aa'] })).violations.map(x => x.id));
    const wide = await p.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1);
    ok(v.length === 0 && wide, `axe + tanpa geser horizontal (${label}): ` + (v.join(', ') || '0 pelanggaran'));
  };

  // Data uji: LogBook dengan follow up & tanpa follow up di rentang bawaan (14 hari)
  const dari = env.today(-13);
  const rows = sql(`SELECT l.id, l.no_hp, IFNULL(l.tanggal_follow_up, '') FROM logbooks l JOIN visits v ON v.id = l.visit_id
    WHERE v.tanggal BETWEEN '${dari}' AND '${env.today()}' ORDER BY v.tanggal DESC, l.jam_kunjungan DESC, l.id DESC LIMIT 15`)
    .split('\n').map(r => r.split('\t'));
  const withFu = rows.find(r => r[2]), noFu = rows.find(r => !r[2]);

  // ---------------------------------------------------------------- desktop ≥ xl: awalnya daftar penuh, panel menempel setelah klik
  const d = await login('rina.admin@primaderma.id', { width: 1440, height: 900 });
  await d.goto(B + '/logbook');
  const days = await d.$$eval('[data-lb-day]', s => s.map(x => x.dataset.lbDay));
  ok(days.length > 0 && days.every((x, i) => !i || days[i - 1] > x), 'Daftar dikelompokkan per hari kerja, terbaru dulu: ' + days.join(', '));
  const todayHead = await d.$$eval(`[data-lb-day="${env.today()}"] h2`, h => h.map(x => x.textContent));
  ok(!todayHead.length || /^Hari ini · /.test(todayHead[0]), 'Judul hari ini diberi "Hari ini ·"');
  const first = await d.$eval('[data-lb-open]', b => ({ cur: b.getAttribute('aria-current'), id: JSON.parse(b.dataset.lbOpen).id }));
  const st = () => d.evaluate(() => {
    const dr = document.getElementById('lb-drawer');
    return { shown: getComputedStyle(dr).display !== 'none', role: dr.getAttribute('role'), modal: dr.getAttribute('aria-modal'),
      split: document.querySelector('[data-lb-layout]').hasAttribute('data-split'), lock: document.body.classList.contains('overflow-hidden'),
      title: document.getElementById('lb-title').textContent, beside: dr.getBoundingClientRect().left > document.querySelector('[data-lb-list]').getBoundingClientRect().right };
  });
  let s = await st();
  const listW = () => d.$eval('[data-lb-list]', l => Math.round(l.getBoundingClientRect().width));
  const fullW = await listW();
  ok(first.cur === null && !s.shown && !s.split && fullW >= await d.$eval('form[data-lb-filter]', f => Math.round(f.getBoundingClientRect().width)) - 1,
    'xl: awalnya detail tertutup, daftar selebar halaman (' + fullW + ' px)');
  await d.click(`[data-lb-row="${first.id}"] [data-lb-open]`);
  s = await st();
  ok(await d.getAttribute(`[data-lb-row="${first.id}"] [data-lb-open]`, 'aria-current') === 'true' && s.shown && s.role === 'region'
    && s.modal === null && s.split && !s.lock && s.beside && await listW() < fullW,
    'xl: klik baris → panel detail menempel di kanan, baris ditandai, halaman tetap bisa digulir — ' + JSON.stringify(s));
  const hp = sql(`SELECT no_hp FROM logbooks WHERE id = ${first.id}`).replace(/\D/g, '');
  const shownHp = (await d.textContent(`[data-lb-row="${first.id}"] [data-lb-hp]`)).replace(/\D/g, '');
  ok(shownHp === hp && !/•|\*/.test(await d.textContent('[data-lb-list]')), 'No. HP tampil utuh di daftar (tanpa sensor)');
  ok((await d.textContent('#lb-drawer [data-lb="no_hp"]')).replace(/\D/g, '') === hp, 'No. HP utuh di panel detail');

  const second = await d.$$eval('[data-lb-open]', bs => JSON.parse(bs[1].dataset.lbOpen));
  await d.click(`[data-lb-row="${second.id}"] [data-lb-open]`);
  s = await st();
  ok(s.title === second.nama_customer && await d.getAttribute(`[data-lb-row="${second.id}"] [data-lb-open]`, 'aria-current') === 'true'
    && await d.locator('[data-lb-open][aria-current]').count() === 1, 'Klik baris lain: panel berganti & penanda terpilih pindah');
  await d.click('#lb-drawer [data-modal-close]'); await d.waitForTimeout(350);
  s = await st();
  ok(!s.shown && !s.split && await d.locator('[data-lb-open][aria-current]').count() === 0, 'Tutup panel: daftar selebar halaman');

  // Pil ringkas = item_summary (beli dulu)
  const pills = await d.$eval(`[data-lb-row="${first.id}"]`, li => [...li.querySelectorAll('.rounded-full.text-xs')].map(x => x.textContent.trim()));
  const sum = sql(`SELECT GROUP_CONCAT(CONCAT(n, ' ', k) ORDER BY FIELD(k, 'beli', 'tester', 'sample') SEPARATOR '|') FROM (SELECT
    CASE jenis_item WHEN 'Purchase' THEN 'beli' ELSE LOWER(jenis_item) END k, SUM(IF(jenis_item = 'Tester', 1, jumlah)) n
    FROM logbook_items WHERE logbook_id = ${first.id} GROUP BY jenis_item) x`);
  ok(pills.join('|') === sum, `Pil baris: ${pills.join(', ')} (beli → tester → sample)`);

  // Follow up: kartu peach hanya bila ada
  if (withFu) {
    await d.goto(B + '/logbook?q=' + withFu[0]);
    await d.click(`[data-lb-row="${withFu[0]}"] [data-lb-open]`);
    ok(await d.isVisible('[data-lb-section="followup"]') && /^Follow up /.test(await d.textContent('[data-lb="followup_tanggal"]')), 'Ada follow up: kartu "Follow up <tanggal>" tampil');
  }
  if (noFu) {
    await d.goto(B + '/logbook?q=' + noFu[0]);
    await d.click(`[data-lb-row="${noFu[0]}"] [data-lb-open]`);
    ok(await d.isHidden('[data-lb-section="followup"]'), 'Tanpa follow up: kartu disembunyikan');
  }
  ok(await d.locator('form[data-lb-filter] a', { hasText: 'Reset' }).count() === 1, 'Tersaring (kata kunci): tautan Reset tampil');
  await d.goto(B + '/logbook');
  ok(await d.locator('form[data-lb-filter] a', { hasText: 'Reset' }).count() === 0, 'Filter bawaan: tanpa tautan Reset');
  await d.fill('form[data-lb-filter] input[name=q]', 'zzqqxx');
  await Promise.all([d.waitForURL(/q=zzqqxx/), d.press('form[data-lb-filter] input[name=q]', 'Enter')]);
  ok(/Tidak ada LogBook/.test(await d.textContent('main')) && await d.isHidden('#lb-drawer'), 'Enter di kotak cari mengirim filter; hasil kosong → keadaan kosong tanpa panel');
  await d.goto(B + '/logbook');
  await axe(d, 'desktop');

  // ---------------------------------------------------------------- HP: laci modal, chip tanggal + pilihan cepat
  const m = await login('rina.admin@primaderma.id', { width: 390, height: 844 });
  await m.goto(B + '/logbook');
  ok(await m.isHidden('#lb-drawer') && await m.isHidden('[data-lb-hp]'), 'HP: detail tertutup sampai baris diketuk; no. HP hanya di detail');
  await m.click('[data-lb-open]');
  await m.waitForSelector('#lb-drawer:not(.hidden)');
  ok(await m.getAttribute('#lb-drawer', 'role') === 'dialog' && await m.evaluate(() => document.body.classList.contains('overflow-hidden')),
    'HP: ketuk baris → laci modal (gulir halaman terkunci)');
  await m.click('#lb-drawer [data-modal-close]'); await m.waitForTimeout(300);
  await m.click('[data-lb-range-label]');
  ok(await m.isVisible('#lb-dates input[name=dari]'), 'Chip rentang tanggal membuka pilihan tanggal');
  await Promise.all([m.waitForURL(/dari=/), m.click('#lb-dates [data-lb-range]:has-text("7 hari")')]);
  const u = new URL(m.url());
  ok(u.searchParams.get('dari') === env.today(-6) && u.searchParams.get('sampai') === env.today()
    && await m.getAttribute('#lb-dates [data-lb-range]:has-text("7 hari")', 'aria-pressed') === 'true', 'Pilihan cepat "7 hari" → 7 hari terakhir, tombolnya aktif');
  await axe(m, 'HP');

  // BA: tanpa nama BA di baris, tombol Input LogBook tetap ada
  const ba = await login('ayu.ba@primaderma.id', { width: 390, height: 844 });
  await ba.goto(B + '/logbook');
  const me = sql("SELECT nama_lengkap FROM users WHERE email = 'ayu.ba@primaderma.id'");
  ok(await ba.locator('main a[href$="/logbook/tambah"]').count() === 1 && !(await ba.textContent('[data-lb-list]')).includes(me + ' ·'),
    'BA: tombol Input LogBook; baris hanya menyebut toko (tanpa nama BA sendiri)');

  console.log('\nJS errors: ' + (errors.length ? errors.join('\n') : 'none'));
  if (errors.length) failures++;
  await browser.close();
  process.exit(failures ? 1 : 0);
})();
