// Jelajahi halaman tiap role di Chrome; laporkan error JS, pelanggaran CSP (console), dan aset yang gagal dimuat.
// Halaman yang memang ditolak untuk role itu (403/404) bukan masalah.   Pemakaian: node js-check.js
const { chromium } = require('playwright-core');
const env = require('../lib/env');

const SKIP = /(logout|as_role|export|\/pdf\/|\.xlsx|\/hapus|\/batal|libur_hapus|checkin|checkout|kirim_email|cari_customer|wilayah\/|#)/;
const MAX_PER_PATH = 2, MAX_PAGES = 60;
const ACCOUNTS = ['rina.admin', 'fajar.aw', 'sinta.mr', 'bayu.tl', 'ayu.ba', 'putri.ba'];
const EXTRA = ['akun/password', 'akun/tanda_tangan', 'permohonan/buat', 'logbook/tambah', 'jadwal?rotasi=1'];
const NOISE = /kaspersky|kis\.v2|Failed to load resource/i;   // antivirus lokal; status dokumen dicek terpisah

(async () => {
  const browser = await chromium.launch(env.browserOptions());
  const problems = [];
  let pages = 0;
  for (const account of [null, ...ACCOUNTS]) {
    const ctx = await browser.newContext();
    const p = await ctx.newPage();
    let current = 'login';
    p.on('pageerror', e => problems.push(`${account} ${current}: error JS ${e.message}`));
    p.on('console', m => { if (m.type() === 'error' && !NOISE.test(m.text())) problems.push(`${account} ${current}: console ${m.text().slice(0, 200)}`); });
    p.on('response', r => { if (r.request().resourceType() !== 'document' && r.status() >= 400) problems.push(`${account} ${current}: aset ${r.status()} ${r.url()}`); });
    await p.goto(env.BASE + '/login');
    await p.click('[data-password-toggle]');
    if ((await p.getAttribute('#password', 'type')) !== 'text') problems.push(`${account} login: tombol lihat kata sandi tidak berfungsi`);
    pages++;
    if (account) pages += await crawl(p, account, u => { current = u; });
    await ctx.close();
  }
  await browser.close();
  console.log(`${pages} halaman diperiksa, ${problems.length} masalah`);
  [...new Set(problems)].forEach(x => console.log('  ' + x));
  process.exit(problems.length ? 1 : 0);
})().catch(e => { console.error(e); process.exit(2); });

async function crawl(p, account, setCurrent) {
  await p.fill('#email', account + '@primaderma.id');
  await p.fill('#password', 'Primaderma123');
  await Promise.all([p.waitForNavigation(), p.click('button[type=submit]')]);
  const seen = new Set(), perPath = {}, queue = ['dashboard', ...EXTRA];
  let n = 0;
  while (queue.length && n < MAX_PAGES) {
    const u = queue.shift();
    const path = u.split('?')[0];
    if (seen.has(u) || (perPath[path] = (perPath[path] || 0) + 1) > MAX_PER_PATH) continue;
    seen.add(u);
    setCurrent(u);
    await p.goto(env.BASE + '/' + u, { waitUntil: 'load' });
    await p.waitForTimeout(150);
    n++;
    for (const href of await p.$$eval('a[href]', as => as.map(a => a.getAttribute('href')))) {
      const m = href.match(/^(?:https?:\/\/127\.0\.0\.1:\d+)?\/(?:index\.php\/)?(.*)$/);
      if (m && m[1] && !m[1].startsWith('assets/') && !SKIP.test(m[1]) && !seen.has(m[1])) queue.push(m[1]);
    }
  }
  console.log(`  ${account}: ${n} halaman`);
  return n;
}
