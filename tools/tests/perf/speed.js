// Audit kecepatan Prima Field — hasil disimpan sebagai JSON agar bisa dibandingkan sebelum/sesudah optimasi.
//   node tools/tests/perf/speed.js live <url>      jaringan & pengalaman browser situs live (halaman publik)
//   node tools/tests/perf/speed.js app             semua halaman per role di server uji (dipanggil lewat run.sh perf)
// Profil "HP 4G lambat" = profil Lighthouse: RTT 150 ms, unduh 1,6 Mbps, unggah 750 kbps, CPU 4× lebih lambat.
const https = require('https');
const fs = require('fs');
const zlib = require('zlib');
const env = require('../lib/env');

const RUNS = Number(process.env.PF_PERF_RUNS || 5);
const PROFILES = {
  laptop: { viewport: { width: 1366, height: 900 }, net: null, cpu: 1 },
  hp_4g: { viewport: { width: 390, height: 844 }, mobile: true, net: { latency: 150, downloadThroughput: 1638.4 * 1024 / 8, uploadThroughput: 750 * 1024 / 8 }, cpu: 4 },
};
const ROLES = ['ayu.ba', 'bayu.tl', 'sinta.mr', 'fajar.aw', 'rina.admin'];
const median = a => { const s = a.filter(x => x != null).sort((x, y) => x - y); return s.length ? Math.round(s[Math.floor(s.length / 2)]) : null; };
const p95 = a => { const s = a.filter(x => x != null).sort((x, y) => x - y); return s.length ? Math.round(s[Math.min(s.length - 1, Math.floor(s.length * 0.95))]) : null; };

/** Satu permintaan HTTPS dengan rincian waktu (koneksi baru setiap kali = kunjungan pertama) */
function timedGet(url) {
  return new Promise(resolve => {
    const t0 = performance.now(), t = {};
    const req = https.get(url, { agent: false, headers: { 'accept-encoding': 'br, gzip' } }, res => {
      t.ttfb = performance.now() - t0; let bytes = 0;
      res.on('data', c => { bytes += c.length; });
      res.on('end', () => resolve({ status: res.statusCode, dns: t.dns, connect: t.connect, tls: t.tls, ttfb: t.ttfb, total: performance.now() - t0, bytes,
        encoding: res.headers['content-encoding'] || 'none', cache: res.headers['cache-control'] || '-' }));
    });
    req.on('socket', s => {
      s.on('lookup', () => { t.dns = performance.now() - t0; });
      s.on('connect', () => { t.connect = performance.now() - t0; });
      s.on('secureConnect', () => { t.tls = performance.now() - t0; });
    });
    req.on('error', e => resolve({ error: e.message }));
  });
}

/** Muat halaman di Chrome dengan profil perangkat; kembalikan metrik pemuatan dari browser */
async function loadPage(page, cdp, url) {
  const reqs = [];
  const onResp = e => reqs.push({ url: e.response.url, protocol: e.response.protocol, fromCache: e.response.fromDiskCache || e.response.fromServiceWorker });
  const onLoaded = e => { const r = reqs.find(x => x.id === e.requestId); if (r) r.bytes = e.encodedDataLength; };
  cdp.on('Network.responseReceived', e => { onResp(e); reqs[reqs.length - 1].id = e.requestId; });
  cdp.on('Network.loadingFinished', onLoaded);
  const t0 = Date.now();
  const resp = await page.goto(url, { waitUntil: 'load' });
  const loadMs = Date.now() - t0;
  await page.waitForTimeout(500);
  const vitals = await page.evaluate(() => new Promise(res => {
    const out = { fcp: null, lcp: null, cls: 0 };
    const nav = performance.getEntriesByType('navigation')[0];
    out.ttfb = nav ? Math.round(nav.responseStart) : null;
    out.domReady = nav ? Math.round(nav.domContentLoadedEventEnd) : null;
    const fcp = performance.getEntriesByName('first-contentful-paint')[0]; out.fcp = fcp ? Math.round(fcp.startTime) : null;
    new PerformanceObserver(l => { for (const e of l.getEntries()) out.lcp = Math.round(e.startTime); }).observe({ type: 'largest-contentful-paint', buffered: true });
    new PerformanceObserver(l => { for (const e of l.getEntries()) if (!e.hadRecentInput) out.cls += e.value; }).observe({ type: 'layout-shift', buffered: true });
    setTimeout(() => { out.cls = Math.round(out.cls * 1000) / 1000; res(out); }, 200);
  }));
  cdp.removeAllListeners('Network.responseReceived'); cdp.removeAllListeners('Network.loadingFinished');
  const origin = new URL(url).origin, own = reqs.filter(r => r.url.startsWith(origin));
  return Object.assign(vitals, { status: resp.status(), load: loadMs, requests: own.length, kb: Math.round(own.reduce((a, r) => a + (r.bytes || 0), 0) / 102.4) / 10,
    protocols: [...new Set(own.map(r => r.protocol))].join(','), pihak_ketiga_diblokir: page._blocked || 0 });
}

async function context(browser, profile) {
  const p = PROFILES[profile];
  const ctx = await browser.newContext({ viewport: p.viewport, isMobile: !!p.mobile, hasTouch: !!p.mobile, deviceScaleFactor: p.mobile ? 3 : 1 });
  const page = await ctx.newPage(); const cdp = await ctx.newCDPSession(page);
  // Sisipan pihak ketiga (mis. skrip antivirus di laptop penguji) diblokir agar angka mewakili pengguna aplikasi
  // (lewat CDP, bukan page.route — route mematikan cache browser sehingga angka "kunjungan berikutnya" salah)
  page._blocked = 0;
  await cdp.send('Network.setBlockedURLs', { urls: ['*kaspersky-labs.com*', '*://*.scr.kaspersky*'] });
  cdp.on('Network.loadingFailed', e => { if (e.blockedReason) page._blocked++; });
  await cdp.send('Network.enable');
  if (p.net) await cdp.send('Network.emulateNetworkConditions', Object.assign({ offline: false }, p.net));
  if (p.cpu > 1) await cdp.send('Emulation.setCPUThrottlingRate', { rate: p.cpu });
  return { ctx, page, cdp };
}

const summarize = runs => {
  const keys = ['ttfb', 'fcp', 'lcp', 'domReady', 'load', 'cls', 'requests', 'kb'], out = {};
  for (const k of keys) out[k] = k === 'cls' || k === 'kb' ? Math.max(...runs.map(r => r[k] || 0)) : median(runs.map(r => r[k]));
  out.protocols = runs[0].protocols; out.status = runs[0].status; out.pihak_ketiga_diblokir = runs[0].pihak_ketiga_diblokir;
  return out;
};

async function live(base) {
  const result = { mode: 'live', base, waktu: new Date().toISOString(), runs: RUNS, jaringan: {}, browser: {} };
  for (const path of ['/login', '/assets/css/app.css?v=1', '/assets/js/app.js?v=1', '/assets/js/login.js?v=1', '/assets/fonts/plus-jakarta-sans-latin-wght-normal.woff2']) {
    const s = []; for (let i = 0; i < RUNS * 2; i++) s.push(await timedGet(base + path));
    const ok = s.filter(x => !x.error);
    result.jaringan[path] = { status: ok[0] && ok[0].status, dns: median(ok.map(x => x.dns)), connect: median(ok.map(x => x.connect)), tls: median(ok.map(x => x.tls)),
      ttfb: median(ok.map(x => x.ttfb)), ttfb_p95: p95(ok.map(x => x.ttfb)), total: median(ok.map(x => x.total)), kb: ok[0] ? Math.round(ok[0].bytes / 102.4) / 10 : null,
      encoding: ok[0] && ok[0].encoding, cache: ok[0] && ok[0].cache, gagal: s.length - ok.length };
  }
  const browser = await env.launch();
  for (const profile of Object.keys(PROFILES)) {
    const cold = [], warm = [];
    for (let i = 0; i < RUNS; i++) {
      const { ctx, page, cdp } = await context(browser, profile);
      cold.push(await loadPage(page, cdp, base + '/login'));
      warm.push(await loadPage(page, cdp, base + '/login'));
      await ctx.close();
    }
    result.browser[profile] = { pertama: summarize(cold), berikutnya: summarize(warm) };
  }
  await browser.close();
  return result;
}

async function crawlLinks(page) {
  const origin = new URL(page.url()).origin;
  return [...new Set(await page.$$eval('#sidebar a[href], main a[href]', as => as.map(a => a.href)))]
    .filter(h => h.startsWith(origin) && !/logout|export|\.(pdf|xlsx)|#|\/pdf\/|tanda-tangan\/|akun\//.test(h)).map(h => h.replace(origin, '').replace(/^\/index\.php/, ''));
}

function questions() { return Number(env.sql("SHOW GLOBAL STATUS LIKE 'Questions'").split(/\s+/)[1]); }

async function serverStats(page, url, overhead) {
  const t = [];
  let html = 0, br = 0;
  for (let i = 0; i < RUNS; i++) {
    const t0 = performance.now(); const r = await page.request.get(url, { maxRedirects: 0 }); const body = await r.body(); t.push(performance.now() - t0); html = body.length;
    br = zlib.brotliCompressSync(body, { params: { [zlib.constants.BROTLI_PARAM_QUALITY]: 5 } }).length;
  }
  const q0 = questions(); await page.request.get(url, { maxRedirects: 0 }); const q = questions() - q0 - overhead;
  return { server_ms: median(t), server_p95: p95(t), html_kb: Math.round(html / 102.4) / 10, html_br_kb: Math.round(br / 102.4) / 10, query: q };
}

async function app() {
  const B = env.BASE + '/index.php', result = { mode: 'app', base: env.BASE, waktu: new Date().toISOString(), runs: RUNS, catatan: 'Server uji: PHP built-in (1 proses) + data demo, di laptop', halaman: [] };
  const q0 = questions(), q1 = questions(); const overhead = q1 - q0;   // query milik pengukur sendiri
  const browser = await env.launch();
  for (const role of ROLES) {
    const login = async profile => {
      const c = await context(browser, profile);
      await c.page.goto(B + '/login'); await c.page.fill('#email', role + '@primaderma.id'); await c.page.fill('#password', 'Primaderma123');
      await Promise.all([c.page.waitForNavigation(), c.page.click('button[type=submit]')]);
      return c;
    };
    const desk = await login('laptop');
    const pages = ['/dashboard', ...(await crawlLinks(desk.page)).filter(u => u !== '/dashboard')];
    const extra = [];
    for (const u of pages.slice(1)) { if (/^\/(permohonan|performa)$/.test(u.split('?')[0])) { await desk.page.goto(B + u); extra.push(...(await crawlLinks(desk.page)).filter(x => /\/(lihat|ba)\/\d+$/.test(x)).slice(0, 1)); } }
    const all = [...new Set([...pages, ...extra])].filter(u => !/\?/.test(u) || /^\/riwayat|^\/logbook$/.test(u)).slice(0, 25);
    const hp = await login('hp_4g');
    await hp.page.goto(B + '/dashboard');   // aset masuk cache seperti pemakaian nyata
    for (const u of all) {
      const s = await serverStats(desk.page, B + u, overhead);
      const m = summarize([await loadPage(hp.page, hp.cdp, B + u)]);
      result.halaman.push(Object.assign({ role, url: u }, s, { hp_fcp: m.fcp, hp_lcp: m.lcp, hp_load: m.load, hp_kb: m.kb, hp_requests: m.requests, cls: m.cls }));
      console.log(`${role.padEnd(10)} ${u.padEnd(34)} server ${String(s.server_ms).padStart(4)} ms  query ${String(s.query).padStart(3)}  html ${String(s.html_kb).padStart(5)} KB (br ${s.html_br_kb})  HP-4G LCP ${m.lcp} ms`);
    }
    await desk.ctx.close(); await hp.ctx.close();
  }
  await browser.close();
  return result;
}

(async () => {
  const [mode, base] = process.argv.slice(2);
  const result = mode === 'live' ? await live((base || 'https://ufienterprise.com').replace(/\/$/, '')) : await app();
  const dir = env.ROOT + '/tools/tests/perf/hasil';
  fs.mkdirSync(dir, { recursive: true });
  const file = `${dir}/${mode}-${result.waktu.slice(0, 16).replace(/[:T]/g, '-')}.json`;
  fs.writeFileSync(file, JSON.stringify(result, null, 1));
  if (mode === 'live') console.log(JSON.stringify(result, null, 1));
  console.log('\nTersimpan: ' + file);
})().catch(e => { console.error(e); process.exit(2); });
