// Tanggal kunjungan di Input LogBook (keputusan 24 Des 2026): bawaan hari ini, boleh diganti untuk LogBook susulan paling jauh
// Logbook_model::BACKDATE_DAYS (7) hari lalu, tidak boleh setelah hari ini. LogBook masuk hari kerja BA × toko × tanggal itu;
// waktu input asli tetap di dibuat_pada; tanggal follow-up tetap harus setelah hari ini.
const env = require('../lib/env');
const B = env.BASE + '/index.php';
const sql = env.sql;
let failures = 0;
const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) failures++; };

(async () => {
  const browser = await env.launch();
  const errors = [];
  async function login(email, vp) {
    const p = await (await browser.newContext({ viewport: vp || { width: 1280, height: 900 } })).newPage();
    p.on('pageerror', e => errors.push(email + ' ' + p.url() + ': ' + e.message));
    await p.goto(B + '/login'); await p.fill('#email', email); await p.fill('#password', 'Primaderma123');
    await p.click('button[type=submit]'); await env.afterLogin(p);
    return p;
  }
  sql("UPDATE app_settings SET nilai = '' WHERE kunci IN ('retail_fu_sample', 'retail_fu_pembelian', 'retail_fu_lama', 'retail_fu_ultah')");
  const ayu = await login('ayu.ba@primaderma.id');
  const AYU = sql("SELECT id FROM users WHERE email = 'ayu.ba@primaderma.id'");
  const store = env.lastStore(AYU);
  const w = sql("SELECT CONCAT(k.provinsi_kode, '|', k.kode, '|', kc.kode) FROM wil_kecamatan kc JOIN wil_kabupaten k ON k.kode = kc.kabupaten_kode LIMIT 1").split('|');
  const SAMPLE = sql(`SELECT p.id FROM products p JOIN store_stocks s ON s.produk_id = p.id AND s.store_id = ${store}
    WHERE p.jenis = 'Sample' AND p.status_aktif = 1 AND s.stok > 10 ORDER BY p.id LIMIT 1`);
  const stok = () => +sql(`SELECT stok FROM store_stocks WHERE store_id = ${store} AND produk_id = ${SAMPLE}`);
  const entry = (hp, over) => Object.assign({ store_id: store, no_hp: hp, nama_customer: 'UJI TANGGAL ' + hp.slice(-3), gender: 'Perempuan',
    provinsi_kode: w[0], kabupaten_kode: w[1], kecamatan_kode: w[2], jam_kunjungan: '09:15', topik_edukasi: 'Uji tanggal kunjungan',
    'items[0][produk_id]': SAMPLE, 'items[0][jenis_item]': 'Sample', 'items[0][jumlah]': 1 }, over);
  const save = d => env.api(ayu, 'logbook/simpan', d);
  const lb = (id, col) => sql(`SELECT ${col} FROM logbooks l JOIN visits v ON v.id = l.visit_id WHERE l.id = ${id}`);

  // ---------------------------------------------------------------- server: batas tanggal
  await ayu.goto(B + '/logbook/tambah');
  const n0 = +sql('SELECT COUNT(*) FROM logbooks');
  let r = await save(entry('081300006001', { tanggal: env.today(-8) }));
  const r2 = await save(entry('081300006001', { tanggal: env.today(1) }));
  const r3 = await save(entry('081300006001', { tanggal: '2026-02-30' }));
  ok(!r.ok && /7 hari/.test((r.errors || {}).tanggal || '') && !r2.ok && (r2.errors || {}).tanggal && !r3.ok && (r3.errors || {}).tanggal
    && +sql('SELECT COUNT(*) FROM logbooks') === n0, 'Ditolak: 8 hari lalu, besok, tanggal tidak valid — LogBook tidak tersimpan');
  r = await save(entry('081300006001', { tanggal: env.today(-3), tanggal_follow_up: env.today() }));
  ok(!r.ok && (r.errors || {}).tanggal_follow_up, 'LogBook susulan: tanggal follow-up tetap harus setelah hari ini');

  const s0 = stok();
  r = await save(entry('081300006001', { tanggal: env.today(-3) }));
  const LB1 = r.id, C1 = +sql(`SELECT customer_id FROM logbooks WHERE id = ${LB1}`);
  ok(r.ok && lb(LB1, "CONCAT_WS('|', l.tanggal, v.tanggal, v.ba_id, v.store_id, DATE(l.dibuat_pada))")
    === [env.today(-3), env.today(-3), AYU, store, env.today()].join('|') && stok() === s0 - 1,
    '3 hari lalu → hari kerja BA × toko × tanggal itu; dibuat_pada = hari ini; stok sample tetap dikurangi');
  ok(sql(`SELECT CONCAT_WS('|', terakhir_datang, kunjungan) FROM customers WHERE id = ${C1}`) === `${env.today(-3)}|1`
    && sql(`SELECT pertama_datang FROM customer_toko WHERE customer_id = ${C1} AND store_id = ${store}`) === env.today(-3),
    'Aktivitas customer dicatat pada tanggal kunjungan');
  r = await save(entry('081300006002', { tanggal: env.today(-3) }));
  ok(r.ok && lb(r.id, 'l.visit_id') === lb(LB1, 'l.visit_id'), 'LogBook kedua di tanggal yang sama → hari kerja yang sama');
  r = await save(entry('081300006003', { tanggal: env.today(-7) }));
  ok(r.ok && lb(r.id, 'l.tanggal') === env.today(-7), 'Batas 7 hari lalu masih boleh');
  r = await save(entry('081300006004', {}));
  ok(r.ok && lb(r.id, 'l.tanggal') === env.today(), 'Tanpa tanggal (form lama) → hari ini');

  // ---------------------------------------------------------------- form: bawaan, tanda mundur, kirim, customer berikutnya
  await ayu.goto(B + '/logbook/tambah');
  const attrs = await ayu.$eval('#tanggal', i => [i.value, i.max, i.min].join('|'));
  ok(attrs === [env.today(), env.today(), env.today(-7)].join('|') && await ayu.isHidden('[data-backdate]'),
    'Form: tanggal kunjungan bawaan hari ini, batas hari ini s.d. 7 hari lalu, tanpa tanda mundur');
  await ayu.fill('#tanggal', env.today(-2));
  ok(await ayu.isVisible('[data-backdate]'), 'Tanggal mundur → tanda "LogBook tanggal mundur"');
  await ayu.fill('#no_hp', '081300006005');
  await ayu.fill('#nama_customer', 'Uji form tanggal');
  await ayu.check('input[name=gender][value=Perempuan]');
  const pick = async (id, v, next) => {
    await ayu.evaluate(([i, val]) => { const s = document.getElementById(i); s.value = val; s.dispatchEvent(new Event('change')); }, [id, v]);
    if (next) await ayu.waitForSelector(`#${next[0]} option[value="${next[1]}"]`, { state: 'attached' });
  };
  await pick('provinsi_kode', w[0], ['kabupaten_kode', w[1]]);
  await pick('kabupaten_kode', w[1], ['kecamatan_kode', w[2]]);
  await pick('kecamatan_kode', w[2]);
  await ayu.fill('#topik_edukasi', 'Uji tanggal lewat form');
  await ayu.click('[data-add-item=Sample]');
  await ayu.selectOption('[data-group=Sample] [data-item-row] [data-item-product]', String(SAMPLE));
  const [res] = await Promise.all([ayu.waitForResponse(x => /logbook\/simpan/.test(x.url())), ayu.click('[data-logbook-form] button[type=submit]')]);
  const json = await res.json();
  ok(json.ok && lb(json.id, 'l.tanggal') === env.today(-2) && /#\d+ · UJI FORM TANGGAL|#\d+ · Uji form tanggal/i.test(await ayu.textContent('[data-success-text]')),
    'Kirim lewat form → tersimpan di tanggal yang dipilih' + (json.ok ? '' : ' — ' + json.message));
  await ayu.click('[data-next]');
  ok(await ayu.inputValue('#tanggal') === env.today(-2) && await ayu.isVisible('[data-backdate]') && await ayu.inputValue('#no_hp') === '',
    'Customer berikutnya: tanggal kunjungan tetap (LogBook susulan berturut-turut), isian customer kosong');
  await ayu.setViewportSize({ width: 390, height: 844 });
  await ayu.goto(B + '/logbook/tambah');
  ok(!await ayu.evaluate(() => document.documentElement.scrollWidth > window.innerWidth + 1), 'Ponsel 390px: tanpa gulir samping');

  ok(errors.length === 0, 'Tanpa galat JavaScript' + (errors.length ? ' — ' + errors.join(' | ') : ''));
  await browser.close();
  console.log(failures ? `\n${failures} GAGAL` : '\nSEMUA LULUS');
  process.exit(failures ? 1 : 0);
})().catch(e => { console.error(e); process.exit(1); });
