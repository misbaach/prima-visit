// Unduh semua ekspor Excel sebagai Admin & TL ke tools/tests/.out/exports/<nama>/ untuk dibandingkan
// dengan compare-xlsx.php.   Pemakaian: node exports.js <nama>
const { request } = require('playwright-core');
const fs = require('fs');
const env = require('../lib/env');

const EXPORTS = {
  'rina.admin': ['logbook/export', 'laporan/export?periode=30', 'performa/export', 'riwayat/kunjungan_export', 'master/export/produk', 'master/export/toko', 'master/export/kota', 'master/export/ba', 'master/export/retailer'],
  'bayu.tl': ['logbook/export', 'laporan/export', 'performa/export', 'riwayat/kunjungan_export'],
};

(async () => {
  const name = process.argv[2];
  if (!name) { console.error('Pemakaian: exports.js <nama>'); process.exit(2); }
  const B = env.BASE + '/index.php', out = env.out('exports/' + name);
  fs.rmSync(out, { recursive: true, force: true });
  fs.mkdirSync(out, { recursive: true });
  for (const [account, urls] of Object.entries(EXPORTS)) {
    const c = await request.newContext();
    const html = await (await c.get(B + '/login')).text();
    const token = html.match(/name="csrf_token" value="([^"]+)"/)[1];
    await c.post(B + '/login', { form: { email: account + '@primaderma.id', password: 'Primaderma123', csrf_token: token } });
    for (const u of urls) {
      const r = await c.get(B + '/' + u);
      const isSheet = (r.headers()['content-type'] || '').includes('sheet');
      fs.writeFileSync(out + '/' + account + '__' + u.replace(/[^a-z0-9]+/gi, '_') + (isSheet ? '.xlsx' : '.html'), await r.body());
      if (!isSheet) console.log('  bukan Excel:', r.status(), account, u);
    }
    await c.dispose();
  }
  console.log(fs.readdirSync(out).length + ' ekspor disimpan');
})().catch(e => { console.error(e); process.exit(2); });
