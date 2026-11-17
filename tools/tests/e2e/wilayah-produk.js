// Team Leader di Master Produk: angka stok hanya dari toko di wilayahnya (Admin Wilayah ditiadakan — migrasi 045) (hari libur sudah dipindah ke aplikasi lain — migrasi 030)
const env = require('../lib/env');
const B = env.BASE;
const sql = env.sql;
let fail = 0;
const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) fail++; };

(async () => {
  sql("INSERT INTO user_permissions (user_id, permission_id, boleh_akses) SELECT 2, id, 1 FROM permissions WHERE kode_fitur = 'master.produk'");
  const browser = await env.launch();
  const errors = [];
  const login = async email => {
    const p = await (await browser.newContext()).newPage();
    p.on('pageerror', e => errors.push(email + ': ' + e.message));
    await p.goto(B + '/login'); await p.fill('#email', email); await p.fill('#password', 'Primaderma123');
    await Promise.all([p.waitForNavigation(), p.click('button[type=submit]')]);
    return p;
  };

  const tl = await login('bayu.tl@primaderma.id');
  await tl.goto(B + '/master/produk');
  const sub = await tl.textContent('main');
  ok(!/belum punya wilayah/.test(sub) && /angka stok hanya dari \d+ toko aktif di wilayah Anda \(/.test(sub), 'TL: subtitle Master Produk menyebut toko di wilayahnya');

  const adm = await login('rina.admin@primaderma.id');
  await adm.goto(B + '/master/produk');
  ok(/kolom stok di sini = total semua toko/.test(await adm.textContent('main')), 'Admin: subtitle Master Produk tidak berubah');

  console.log('\nJS errors: ' + (errors.length ? errors.join('\n') : 'none'));
  console.log(fail ? fail + ' FAILED' : 'ALL PASSED');
  await browser.close();
  process.exit(fail ? 1 : 0);
})().catch(e => { console.error(e); process.exit(2); });
