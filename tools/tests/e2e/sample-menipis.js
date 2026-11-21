// Peringatan stok sample menipis / habis (sama seperti Produk Jual): notifikasi lonceng, dashboard BA (bagian "Stok sample"),
// dashboard TL/Admin (kartu & daftar Stok menipis), panel "Perlu diisi di toko lain" di Stok Toko, dan cron cek_stok.
// Sample yang belum pernah punya catatan stok di toko itu ("Belum diisi") tidak ikut diperingatkan.
const env = require('../lib/env');
const { execSync } = require('child_process');
const B = env.BASE + '/index.php';
const sql = env.sql;
const AXE = env.axe();
let failures = 0;
const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) failures++; };

(async () => {
  const browser = await env.launch();
  const errors = [];
  async function login(email, vp) {
    const p = await (await browser.newContext({ viewport: vp || { width: 1280, height: 900 } })).newPage();
    p.on('pageerror', e => errors.push(email + ' ' + p.url() + ': ' + e.message));
    await p.goto(B + '/login'); await p.fill('#email', email); await p.fill('#password', 'Primaderma123');
    await p.click('button[type=submit]'); await p.waitForURL(/dashboard/);
    return p;
  }
  const STORE = sql("SELECT store_id FROM daily_stores WHERE user_id = (SELECT id FROM users WHERE email = 'ayu.ba@primaderma.id') AND tanggal = CURDATE()");
  const [S1, S2, S3] = sql("SELECT GROUP_CONCAT(id ORDER BY id) FROM products WHERE jenis = 'Sample' AND status_aktif = 1").split(',');
  const setStock = (pid, n) => sql(`INSERT INTO store_stocks (store_id, produk_id, stok, diperbarui_pada) VALUES (${STORE}, ${pid}, ${n}, NOW()) ON DUPLICATE KEY UPDATE stok = ${n}, diperbarui_pada = NOW()`);
  setStock(S1, 0);   // habis
  setStock(S2, 2);   // menipis (batas min. sample 5)
  sql(`DELETE FROM store_stocks WHERE store_id = ${STORE} AND produk_id = ${S3}`);   // belum diisi
  const name = id => sql(`SELECT nama_produk FROM products WHERE id = ${id}`);
  const short = id => name(id).replace(/^PRIMADERMA\s+/i, '');
  const toko = sql(`SELECT nama_toko FROM stores WHERE id = ${STORE}`);
  const notif = (p, key) => p.locator(`#notif-menu [data-notif-key="${key}"]`);
  const ntext = async (p, key) => ((await notif(p, key).count()) ? await notif(p, key).textContent() : '').replace(/\s+/g, ' ').trim();

  // ---------------------------------------------------------------- BA: notifikasi & dashboard
  const ayu = await login('ayu.ba@primaderma.id', { width: 390, height: 844 });
  await ayu.goto(B + '/dashboard');
  const kHabis = `stock:${STORE}:${S1}:habis`, kTipis = `stock:${STORE}:${S2}:menipis`;
  ok((await ntext(ayu, kHabis)).startsWith('Sample ' + name(S1)) && /habis — belum bisa dibagikan, ajukan surat permohonan sample/.test(await ntext(ayu, kHabis)), 'Notifikasi BA: "Sample … habis — belum bisa dibagikan, ajukan surat permohonan sample"');
  ok(/^Sample .* tinggal 2 /.test(await ntext(ayu, kTipis)), 'Notifikasi BA: "Sample … tinggal 2 …"');
  ok(await notif(ayu, `stock:${STORE}:${S3}:habis`).count() === 0, 'Sample yang belum pernah diisi stoknya di toko ini tidak diperingatkan');
  const grp = await ayu.$$eval('[data-stok-group]', g => g.map(x => x.dataset.stokGroup).join(','));
  const sc = (await ayu.textContent('[data-sample-counts]')).replace(/\s+/g, ' ');
  const m = sc.match(/Aman (\d+) Menipis (\d+) Habis (\d+)/);
  const cnt = cond => sql(`SELECT COUNT(*) FROM store_stocks ss JOIN products p ON p.id = ss.produk_id WHERE ss.store_id = ${STORE} AND p.jenis = 'Sample' AND p.status_aktif = 1 AND ${cond}`);
  ok(grp === 'Tester,Jual,Sample' && m && m[2] === cnt('ss.stok > 0 AND ss.stok <= p.batas_stok_minimum') && m[3] === cnt('ss.stok <= 0'), `Dashboard BA: bagian "Stok sample" (${sc.trim()})`);
  const items = await ayu.$$eval('[data-stok-group=Sample] [data-stok-item]', li => li.map(x => x.textContent.replace(/\s+/g, ' ')));
  ok(items.length <= 3 && items.some(t => t.includes(short(S1)) && /Habis/.test(t)), 'Dashboard BA: sample habis tampil paling atas (maks. 3)');
  ok(/Sample yang habis tidak bisa dibagikan di LogBook/.test(await ayu.textContent('[data-stok-group=Sample]')) && await ayu.locator('[data-stok-group=Sample] a[href*="permohonan/buat?toko="][href$="isi=Sample"]').count() === 1, 'Dashboard BA: penjelasan + tautan "Ajukan permohonan sample"');
  await ayu.evaluate(AXE);
  const v = await ayu.evaluate(async () => (await axe.run('[data-stok-perhatian]', { runOnly: { type: 'tag', values: ['wcag2a', 'wcag2aa'] } })).violations.map(x => x.id));
  ok(v.length === 0, 'axe kartu Stok Toko dashboard BA: ' + (v.join(', ') || '0 pelanggaran'));
  await ayu.click('[data-notif-toggle]');
  await Promise.all([ayu.waitForURL(/\/stok/), notif(ayu, kHabis).click()]);
  ok(/jenis=Sample/.test(ayu.url()) && await ayu.getAttribute('[data-filter-jenis="Sample"]', 'aria-pressed') === 'true', 'Klik notifikasi → Stok Toko langsung di tab Sample');

  // ---------------------------------------------------------------- TL / Admin: dashboard & panel toko lain
  const rina = await login('rina.admin@primaderma.id');
  const lowAll = sql("SELECT COUNT(*) FROM store_stocks ss JOIN stores s ON s.id = ss.store_id JOIN products p ON p.id = ss.produk_id WHERE s.status_aktif = 1 AND p.status_aktif = 1 AND p.jenis IN ('Jual','Sample') AND ss.stok <= p.batas_stok_minimum");
  const card = (await rina.textContent('a[href="#stok"]')).replace(/\s+/g, ' ');
  ok(card.includes(lowAll + ' item') && /Produk jual & sample/.test(card), `Dashboard Admin: kartu Stok menipis menghitung produk jual & sample (${lowAll} item)`);
  ok(await rina.locator(`section:has-text("Stok Menipis per Toko") li:has-text("Sample · ${toko}")`).count() >= 1, 'Dashboard Admin: daftar Stok Menipis per Toko memuat sample (bertanda "Sample ·")');
  ok((await ntext(rina, kHabis)).startsWith('Sample '), 'Notifikasi Admin: sample habis ikut diperingatkan');
  const bayu = await login('bayu.tl@primaderma.id');
  const other = sql(`SELECT id FROM stores WHERE kota_id = (SELECT kota_id FROM stores WHERE id = ${STORE}) AND status_aktif = 1 AND id <> ${STORE} ORDER BY id LIMIT 1`);
  await bayu.goto(B + '/stok?toko=' + other);
  ok(await bayu.locator(`[data-others-panel] a[href$="toko=${STORE}&jenis=Sample"]`).count() >= 1 && /Produk jual & sample menipis/.test(await bayu.textContent('[data-others-panel]')), 'Stok Toko (TL): panel "Perlu diisi di toko lain" memuat sample, tautan ke tab Sample toko itu');

  // ---------------------------------------------------------------- cron cek_stok
  const out = execSync(JSON.stringify(env.PHP) + ' index.php cron cek_stok', { cwd: env.ROOT || process.cwd(),
    env: Object.assign({}, process.env, { DB_NAME: process.env.PF_TEST_DB, DB_USER: process.env.PF_TEST_DB_USER || 'root', DB_PASS: process.env.PF_TEST_DB_PASS || '', DB_HOST: '127.0.0.1' }) }).toString();
  ok(out.includes(`Stok menipis (sample): ${name(S1)} di ${toko} tersisa 0`), 'Cron cek_stok mencatat sample menipis / habis');

  ok(errors.length === 0, 'Tanpa error JS: ' + (errors.join(' | ') || '0'));
  console.log(failures ? failures + ' FAILED' : 'ALL PASSED');
  await browser.close();
  process.exit(failures ? 1 : 0);
})().catch(e => { console.error(e); process.exit(2); });
