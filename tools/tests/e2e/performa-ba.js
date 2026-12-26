// Performa BA — revisi UI 25 Des 2026: tab urutan, ringkasan satu baris, podium 3 teratas, daftar dengan status laju,
// rapor BA (desktop menempel di kanan, HP lembar bawah), ?ba= di URL, batas wilayah endpoint rapor.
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
    const p = await (await browser.newContext({ viewport: vp || { width: 1440, height: 900 } })).newPage();
    p.on('pageerror', e => errors.push(email + ' ' + p.url() + ': ' + e.message));
    await p.goto(B + '/login'); await p.fill('#email', email); await p.fill('#password', 'Primaderma123');
    await p.click('button[type=submit]'); await p.waitForURL(/dashboard/);
    return p;
  }
  const axe = async p => { await p.evaluate(AXE); return p.evaluate(async () => (await axe.run(document, { runOnly: { type: 'tag', values: ['wcag2a', 'wcag2aa'] } })).violations.map(x => x.id + ' ' + x.nodes[0].target.join(' '))); };
  const rows = p => p.$$eval('#perf-board [data-row]', rs => rs.map(r => ({ id: r.dataset.rapor, rank: +r.dataset.rank, st: r.dataset.status, t: +r.dataset.vTarget, k: +r.dataset.vKonsumen })));
  const nBa = +sql("SELECT COUNT(*) FROM users u JOIN roles r ON r.id = u.role_id WHERE r.kode = 'ba' AND u.status_aktif = 1");

  // ---------------------------------------------------------------- desktop Admin
  const aw = await login('rina.admin@primaderma.id');
  await aw.goto(B + '/performa');
  let rs = await rows(aw);
  const podium = await aw.$$eval('[data-podium] [data-row]', as => as.map(a => +a.dataset.rank));
  const listRanks = await aw.$$eval('[data-perf-list] [data-row]', as => as.map(a => +a.dataset.rank));
  ok(rs.length === nBa && podium.join() === '1,2,3' && listRanks[0] === 4 && listRanks.length === nBa - 3,
    `Podium 3 teratas + daftar peringkat 4–${nBa} (${rs.length} BA aktif)`);
  const leftOrder = await aw.$$eval('[data-podium] li', ls => ls.map(l => [+l.querySelector('[data-row]').dataset.rank, Math.round(l.getBoundingClientRect().left)]).sort((a, b) => a[1] - b[1]).map(x => x[0]));
  ok(leftOrder.join() === '2,1,3', 'Podium: peringkat 1 di tengah, 2 di kiri, 3 di kanan');
  const scored = rs.filter(r => r.t >= 0);
  ok(rs.every((r, i) => !i || (rs[i - 1].t >= r.t)) && rs.filter(r => r.t < 0).every(r => r.st === 'tanpa'), 'Capaian target: terurut turun, BA tanpa target di bawah dengan pil "Tanpa target"');
  const time = await aw.evaluate(() => +(document.querySelector('[data-perf-list] h2 + p') || { textContent: '100' }).textContent.replace(/\D/g, '') || 100);
  const expect = t => t >= time ? 'sesuai' : t >= time - 20 ? 'sedikit' : 'tertinggal';
  ok(scored.every(r => r.st === expect(r.t)), `Status laju per BA cocok dengan aturan (≥ waktu berjalan ${time}% = sesuai, ≤ 20 poin di bawah = sedikit tertinggal)`);
  const line = await aw.textContent('[data-team-line]');
  const count = s => scored.filter(r => r.st === s).length;
  ok(new RegExp(`${count('sesuai')} BA sesuai jalur · ${count('sedikit')} sedikit tertinggal · ${count('tertinggal')} tertinggal`).test(line), 'Ringkasan satu baris: ' + line.trim());

  // Rapor peringkat 1 langsung tampil di kanan (desktop) tanpa memuat ulang saat BA lain diketuk
  ok(await aw.isVisible('#perf-rapor') && await aw.getAttribute('[data-rapor-body] [data-rapor]', 'data-rapor') === rs[0].id
    && /peringkat 1 dari/.test(await aw.textContent('[data-rapor-rank]')), 'Desktop: rapor peringkat 1 menempel di kanan');
  // Revisi 26 Des 2026: tanpa lingkaran inisial nama (podium, daftar, rapor, halaman BA)
  const initials = p => p.$$eval('main span[aria-hidden="true"].rounded-full', ss => ss.filter(s => /^[A-Z]{1,2}$/.test(s.textContent.trim())).length);
  ok(await initials(aw) === 0, 'Tanpa inisial nama di podium, daftar & rapor');
  await aw.goto(B + '/performa/ba/' + rs[0].id);
  ok(await initials(aw) === 0 && /\S/.test(await aw.textContent('main h1')), 'Halaman BA: nama tanpa inisial');
  await aw.goto(B + '/performa');
  const weeks = await aw.$$eval('[data-rapor-weeks] > div > span:first-child', ss => ss.map(s => +s.textContent || 0));
  ok(weeks.length === 4 && weeks.reduce((a, b) => a + b, 0) === rs[0].k, `Data konsumen per minggu (${weeks.join(' + ')}) = data konsumen bulan ini (${rs[0].k})`);
  await aw.evaluate(() => { window.__noReload = 1; });
  const pick = rs[4];
  await Promise.all([aw.waitForResponse(r => r.url().includes('/performa/rapor/' + pick.id)), aw.click(`[data-perf-list] [data-rapor="${pick.id}"]`)]);
  await aw.waitForTimeout(200);
  ok(await aw.evaluate(() => window.__noReload === 1) && await aw.getAttribute('[data-rapor-body] [data-rapor]', 'data-rapor') === pick.id
    && /peringkat 5 dari/.test(await aw.textContent('[data-rapor-rank]')) && new URL(aw.url()).searchParams.get('ba') === pick.id
    && await aw.getAttribute(`[data-perf-list] [data-rapor="${pick.id}"]`, 'aria-current') === 'true', 'Ketuk BA peringkat 5: rapor diganti tanpa memuat ulang, ?ba= disimpan, baris ditandai');
  const links = await aw.$$eval('[data-rapor-links] a', as => as.map(a => a.textContent.trim() + '=' + new URL(a.href).pathname.replace(/^\/(index\.php\/)?/, '')));
  ok(links.length === 3 && /^Riwayat LogBook=logbook/.test(links[0]) && /^Follow up=follow-up/.test(links[1]) && /^Lihat detail lengkap=performa\/ba\//.test(links[2]), 'Rapor: tautan Riwayat LogBook, Follow up, Lihat detail lengkap — ' + links.join(' | '));
  await aw.reload();
  ok(await aw.getAttribute('[data-rapor-body] [data-rapor]', 'data-rapor') === pick.id, 'Refresh: rapor BA yang sama (?ba=)');
  await aw.click('[data-rapor-close]');
  const wide = await aw.$eval('#perf-board', e => Math.round(e.getBoundingClientRect().width));
  ok(!(await aw.isVisible('#perf-rapor')) && wide > 1000 && !new URL(aw.url()).searchParams.has('ba'), `Tutup rapor: daftar selebar halaman (${wide} px), ?ba= dihapus`);
  const v = await axe(aw);
  ok(v.length === 0, 'axe Performa BA: ' + (v.join(', ') || '0 pelanggaran'));

  // Tab lain: urutan & angka berganti, rapor peringkat ikut tab
  await aw.goto(B + '/performa?urut=penjualan');
  rs = await aw.$$eval('#perf-board [data-row]', as => as.map(a => +a.dataset.vPenjualan));
  ok(rs.every((x, i) => !i || rs[i - 1] >= x) && /^Total tim Rp/.test((await aw.textContent('[data-team-line]')).trim())
    && await aw.getAttribute('[data-perf-tab="penjualan"]', 'aria-current') === 'page', 'Tab Nilai penjualan: terurut turun, ringkasan "Total tim Rp …"');

  // ---------------------------------------------------------------- HP: lembar bawah
  const hp = await login('rina.admin@primaderma.id', { width: 390, height: 844 });
  await hp.goto(B + '/performa');
  ok(!(await hp.isVisible('#perf-rapor')) && await hp.evaluate(() => document.documentElement.scrollWidth <= innerWidth), 'HP: rapor tertutup saat dibuka, tanpa geser horizontal');
  const first = await hp.getAttribute('[data-perf-list] [data-row]', 'data-rapor');
  await Promise.all([hp.waitForResponse(r => r.url().includes('/performa/rapor/' + first)), hp.click('[data-perf-list] [data-row]')]);
  await hp.waitForTimeout(200);
  const sheet = await hp.$eval('#perf-rapor [data-rapor-body]', e => { const r = e.getBoundingClientRect(); return [Math.round(r.bottom), Math.round(r.width)]; });
  ok(await hp.isVisible('#perf-rapor') && sheet[0] >= 840 && sheet[1] === 390, 'HP: ketuk BA → rapor sebagai lembar dari bawah selebar layar');
  await hp.click('[data-rapor-close]'); await hp.waitForTimeout(100);
  ok(!(await hp.isVisible('#perf-rapor')), 'HP: tombol tutup menutup lembar');
  await hp.goto(B + '/performa?ba=' + first);
  ok(await hp.isVisible('#perf-rapor'), 'HP: tautan ?ba= langsung membuka rapor BA itu');

  // ---------------------------------------------------------------- TL: batas wilayah
  const bayu = await login('bayu.tl@primaderma.id');
  const farBa = sql("SELECT u.id FROM users u JOIN roles r ON r.id = u.role_id WHERE r.kode = 'ba' AND u.status_aktif = 1 AND u.id NOT IN (SELECT uc.user_id FROM user_cities uc WHERE uc.kota_id IN (SELECT kota_id FROM user_cities WHERE user_id = 2)) ORDER BY u.id LIMIT 1");
  const st = async u => (await bayu.request.get(B + u, { maxRedirects: 0, headers: { 'X-Requested-With': 'XMLHttpRequest' } })).status();
  ok(await st('/performa/rapor/' + farBa) === 404 && await st('/performa/rapor/abc') === 404, 'TL: rapor BA kota lain / id tidak valid ditolak (404)');
  await bayu.goto(B + '/performa?ba=' + farBa);
  ok(await bayu.getAttribute('[data-rapor-body] [data-rapor]', 'data-rapor') !== farBa, 'TL: ?ba= BA kota lain diabaikan (rapor peringkat 1 wilayahnya)');

  ok(errors.length === 0, 'Tanpa galat JS' + (errors.length ? ': ' + errors.join(' | ') : ''));
  await browser.close();
  process.exit(failures ? 1 : 0);
})().catch(e => { console.error(e); process.exit(1); });
