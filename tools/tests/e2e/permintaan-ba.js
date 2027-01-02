// Permintaan BA lewat stok TL (migrasi 126, keputusan 2 Jan 2027, PR 3A): surat Sample & Tester baru dipesan dari stok TL kota toko
// (hanya sampai On Available), TL / MR boleh mengurangi jumlah, BA boleh membatalkan sebelum TL menyetujui, ditolak / dibatalkan =
// pesanan dilepas. Tidak dikirim ke email pabrik, tanpa cara kirim, penerimaan menunggu alokasi TL (PR 3B).
const env = require('../lib/env');
const B = env.BASE + '/index.php';
const sql = env.sql;
const api = env.api;
const AXE = env.axe();
let failures = 0;
const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) failures++; };

(async () => {
  const browser = await env.launch();
  const errors = [];
  async function login(email, vp = { width: 1280, height: 900 }) {
    const p = await (await browser.newContext({ viewport: vp })).newPage();
    p.on('pageerror', e => errors.push(email + ': ' + e.message));
    await p.goto(B + '/login'); await p.fill('#email', email); await p.fill('#password', 'Primaderma123');
    await p.click('button[type=submit]'); await p.waitForLoadState('load');
    return p;
  }
  const BAYU = sql("SELECT id FROM users WHERE email = 'bayu.tl@primaderma.id'");
  const STORE = env.lastStore('ayu.ba@primaderma.id');
  const [S1, S2] = sql("SELECT id FROM products WHERE jenis = 'Sample' AND status_aktif = 1 ORDER BY id LIMIT 2").split('\n');
  const T1 = sql("SELECT id FROM products WHERE jenis = 'Tester' AND status_aktif = 1 ORDER BY id LIMIT 1");
  const JUAL = sql("SELECT id FROM products WHERE jenis = 'Jual' AND status_aktif = 1 ORDER BY id LIMIT 1");
  sql(`UPDATE tl_stocks SET on_hand = 30, reserved = 0 WHERE user_id = ${BAYU} AND produk_id = ${S1}`);
  sql(`UPDATE tl_stocks SET on_hand = 0, reserved = 0 WHERE user_id = ${BAYU} AND produk_id = ${S2}`);
  const stock = p => sql(`SELECT CONCAT(on_hand, '/', reserved) FROM tl_stocks WHERE user_id = ${BAYU} AND produk_id = ${p}`);
  const req = id => sql(`SELECT CONCAT_WS('|', jalur, IFNULL(tl_id, '-'), status, IFNULL(tahap, '-')) FROM stock_requests WHERE id = ${id}`);
  const last = () => sql('SELECT MAX(id) FROM stock_requests');
  const letter = extra => ({ store_id: STORE, keperluan: 'Sample untuk event akhir pekan (uji stok TL)', lampiran_kondisi: '@foto', ...extra });

  const ayu = await login('ayu.ba@primaderma.id');
  await ayu.goto(B + '/permohonan/buat?toko=' + STORE);
  await ayu.click('[data-add="Sample"]');
  const opt = n => ayu.locator(`[data-group="Sample"] [data-product] option[value="${n}"]`);
  ok(/tersedia di TL 30/.test(await opt(S1).innerText()) && /habis di TL/.test(await opt(S2).innerText()) && await opt(S2).isDisabled()
    && /stok Team Leader/.test(await ayu.textContent('main')), 'Form BA: Sample menampilkan tersedia di TL; yang habis tidak bisa dipilih');
  await ayu.selectOption('[data-group="Sample"] [data-product]', S1);
  await ayu.fill('[data-group="Sample"] [data-qty]', '45'); await ayu.dispatchEvent('[data-group="Sample"] [data-qty]', 'input');
  ok(await ayu.getAttribute('[data-group="Sample"] [data-qty]', 'max') === '30' && await ayu.inputValue('[data-group="Sample"] [data-qty]') === '30',
    'Jumlah dibatasi sampai tersedia di TL (45 → 30)');
  ok(/Tersedia di Team Leader: 30/.test(await ayu.textContent('[data-group="Sample"] [data-stock-note]')), 'Catatan baris (HP): tersedia di Team Leader 30');
  await ayu.click('[data-add="Jual"]');
  await ayu.selectOption('[data-group="Jual"] [data-product]', JUAL);
  await ayu.fill('#rq-need', 'Campur produk jual dan sample (uji)');
  await ayu.click('[data-request-form] button[type=submit]');
  ok(/surat tersendiri/.test(await ayu.textContent('[data-toast-body]')) && sql("SELECT COUNT(*) FROM stock_requests WHERE keperluan LIKE 'Campur%'") === '0',
    'Form menolak Produk Jual + Sample dalam satu surat');

  let r = await api(ayu, 'permohonan/simpan', letter({ 'items[0][produk_id]': S1, 'items[0][jumlah]': 31 }));
  ok(!r.ok && /tinggal 30/.test(r.message) && stock(S1) === '30/0', 'Server: melebihi tersedia ditolak, tidak ada yang dipesan — ' + r.message);
  r = await api(ayu, 'permohonan/simpan', letter({ 'items[0][produk_id]': S1, 'items[0][jumlah]': 2, 'items[1][produk_id]': JUAL, 'items[1][jumlah]': 2,
    lampiran_surat: '@foto' }));
  ok(!r.ok && /surat tersendiri/.test(r.message), 'Server: Produk Jual + Sample dalam satu surat ditolak');
  r = await api(ayu, 'permohonan/simpan', letter({ 'items[0][produk_id]': S1, 'items[0][jumlah]': 20, 'items[1][produk_id]': T1, 'items[1][jumlah]': 2,
    'items[1][alasan]': 'Habis', foto_item_1: '@foto' }));
  const A = last();
  ok(r.ok && req(A) === `tl|${BAYU}|Menunggu|TL` && stock(S1) === '30/20' && stock(T1) === '200/2', 'Surat A: jalur stok TL, dipesan di TL kota toko (Sample 20, Tester 2)');
  r = await api(ayu, 'permohonan/simpan', letter({ 'items[0][produk_id]': S1, 'items[0][jumlah]': 11 }));
  ok(!r.ok && /tinggal 10/.test(r.message) && stock(S1) === '30/20', 'Pesanan surat lain mengurangi yang tersedia (tinggal 10)');

  r = await api(ayu, 'permohonan/simpan', letter({ 'items[0][produk_id]': S1, 'items[0][jumlah]': 5 }));
  const C = last();
  ok(r.ok && stock(S1) === '30/25', 'Surat C dipesan 5');
  await ayu.goto(B + '/permohonan/lihat/' + C);
  ok(await ayu.locator('[data-cancel]').count() === 1 && /stok Team Leader/.test(await ayu.textContent('[data-status-card]')), 'BA: tombol Batalkan surat & jalur stok TL');
  await ayu.click('[data-cancel] button'); await ayu.click('[data-confirm-accept]');
  await ayu.waitForFunction(() => /Dibatalkan/.test(document.querySelector('[data-status]').textContent), null, { timeout: 10000 }).catch(() => {});
  ok(req(C) === `tl|${BAYU}|Dibatalkan|-` && stock(S1) === '30/20' && /Dibatalkan/.test(await ayu.textContent('[data-timeline]'))
    && await ayu.locator(`#notif-menu [data-notif-key^="permohonan:${C}:"]`).count() === 0,
    'BA membatalkan: status Dibatalkan, pesanan dilepas, tanpa notifikasi keputusan untuk dirinya');

  const bayu = await login('bayu.tl@primaderma.id');
  const today = sql("SELECT DATE_FORMAT(CURDATE(), '%Y-%m-%d')");
  await bayu.goto(B + '/permohonan/lihat/' + A);
  ok(await bayu.locator(`#notif-menu [data-notif-key="setuju:${A}:TL:${today}"]`).count() === 1 && await bayu.locator('[data-kurangi] [data-kurangi-qty]').count() === 2
    && await bayu.locator('[data-decide] [data-ship]').count() === 0, 'TL: notifikasi harian, isian Kurangi jumlah, tanpa cara kirim');
  const item = p => sql(`SELECT id FROM stock_request_items WHERE request_id = ${A} AND produk_id = ${p}`);
  r = await api(bayu, 'permohonan/setujui/' + A, { lampiran_ok: 1, [`jumlah[${item(S1)}]`]: 25 });
  ok(!r.ok && /hanya bisa dikurangi/.test(r.message) && req(A) === `tl|${BAYU}|Menunggu|TL`, 'Menambah jumlah ditolak');
  await bayu.click('[data-kurangi] summary');
  await bayu.check('[data-periksa-check]');
  await bayu.fill(`[name="jumlah[${item(S1)}]"]`, '12');
  await bayu.click('[data-approve]'); await bayu.click('[data-confirm-accept]');
  await bayu.waitForFunction(() => !document.querySelector('[data-decide]'), null, { timeout: 10000 }).catch(() => {});
  ok(req(A) === `tl|${BAYU}|Menunggu|MR` && stock(S1) === '30/12' && sql(`SELECT CONCAT(jumlah, '/', jumlah_diminta) FROM stock_request_items WHERE id = ${item(S1)}`) === '12/20'
    && /20 → 12/.test(sql(`SELECT alasan FROM stock_request_approvals WHERE request_id = ${A} AND tahap = 'TL'`)),
    'TL mengurangi 20 → 12 lewat halaman: selisih 8 dilepas, jumlah awal & catatan tersimpan');
  ok((await api(ayu, 'permohonan/batal/' + A)).ok === false && req(A) === `tl|${BAYU}|Menunggu|MR`, 'BA tidak bisa membatalkan setelah TL menyetujui');

  const sinta = await login('sinta.mr@primaderma.id', { width: 390, height: 844 });
  await sinta.goto(B + '/permohonan/lihat/' + A);
  ok(await sinta.locator('[data-decide] [data-ship]').count() === 0 && /diminta 20/.test(await sinta.textContent('[data-rincian]'))
    && /20 → 12/.test(await sinta.textContent('[data-timeline]')), 'MR: tanpa cara kirim, jumlah awal & pengurangan TL terlihat');
  r = await api(sinta, 'permohonan/setujui/' + A);
  ok(r.ok && req(A) === `tl|${BAYU}|Disetujui|-` && stock(S1) === '30/12' && sql(`SELECT COUNT(*) FROM email_log WHERE request_id = ${A}`) === '0',
    'MR menyetujui: selesai, pesanan tetap sampai dialokasikan, tidak dikirim ke email pabrik');
  await ayu.goto(B + '/permohonan/lihat/' + A);
  ok(await ayu.locator('[data-receive]').count() === 0 && (await api(ayu, 'permohonan/terima/' + A, {})).ok === false
    && await ayu.locator(`#notif-menu [data-notif-key="terima:${A}"]`).count() === 0 && /Menunggu Team Leader mengalokasikan/.test(await ayu.textContent('[data-timeline]')),
    'Penerimaan menunggu alokasi TL (PR 3B): belum bisa dicatat & tanpa pengingat terima');

  r = await api(ayu, 'permohonan/simpan', letter({ 'items[0][produk_id]': S1, 'items[0][jumlah]': 3 }));
  const D = last();
  r = await api(bayu, 'permohonan/tolak/' + D, { alasan: 'Sample sedang ditahan untuk event lain' });
  ok(r.ok && req(D) === `tl|${BAYU}|Ditolak|-` && stock(S1) === '30/12', 'TL menolak: pesanan dilepas');

  for (const vp of [{ width: 390, height: 844 }, { width: 1280, height: 900 }]) {
    await bayu.setViewportSize(vp);
    for (const u of ['permohonan/buat', 'permohonan/lihat/' + A]) {
      const page = u === 'permohonan/buat' ? ayu : bayu;
      await page.setViewportSize(vp);
      await page.goto(B + '/' + u);
      const wide = await page.evaluate(() => document.documentElement.scrollWidth > window.innerWidth + 1);
      await page.evaluate(AXE);
      const v = await page.evaluate(async () => (await axe.run('main', { runOnly: { type: 'tag', values: ['wcag2a', 'wcag2aa'] } }))
        .violations.map(x => x.id + ' ' + x.nodes[0].target.join(' ')));
      ok(!wide && v.length === 0, `${u} ${vp.width}px: tanpa gulir samping & tanpa pelanggaran axe` + (v.length ? ' — ' + v.join('; ') : ''));
    }
  }

  ok(!errors.length, 'Tanpa galat JS — ' + errors.join(' | '));
  await browser.close();
  console.log(failures ? `\n${failures} GAGAL` : '\nSEMUA LULUS');
  process.exit(failures ? 1 : 0);
})();
