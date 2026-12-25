// Persetujuan Manager Retail tanpa login (migrasi 038): PIN TTD (Akun → PIN TTD, reset oleh Admin), link per surat yang disalin
// (hanya hash token disimpan; 48 jam; sekali pakai; satu link aktif per surat — link baru setelah kedaluwarsa/dipakai/PIN salah 5×), halaman publik
// ttd/<token> (setujui / tolak dengan PIN, lampiran selama link aktif), keputusan tercatat "lewat link".
const crypto = require('crypto');
const env = require('../lib/env');
const B = env.BASE + '/index.php';
const sql = env.sql;
const AXE = env.axe();
let failures = 0;
const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) failures++; };
const PIN = '4826';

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
  const api = env.api;
  const req = id => sql(`SELECT CONCAT(status, '|', IFNULL(tahap, '-')) FROM stock_requests WHERE id = ${id}`);
  const SINTA = sql("SELECT id FROM users WHERE email = 'sinta.mr@primaderma.id'");
  // Surat baru (sample) yang sudah disetujui TL Kediri → menunggu Manager Retail
  const ayu = await login('ayu.ba@primaderma.id');
  const bayu = await login('bayu.tl@primaderma.id');
  async function letterAtMr(note) {
    const x = await api(ayu, 'permohonan/simpan', { store_id: env.lastStore(10), keperluan: 'Uji link TTD ' + note, 'items[0][produk_id]': 36, 'items[0][jumlah]': 5, lampiran_kondisi: '@foto' });
    const id = sql('SELECT MAX(id) FROM stock_requests');
    await api(bayu, 'permohonan/setujui/' + id, { lampiran_ok: 1 });
    return x.ok && req(id) === 'Menunggu|MR' ? id : null;
  }
  const newLink = (p, id) => api(p, 'permohonan/buat_link/' + id, { mr_id: SINTA });
  const anon = await browser.newContext({ viewport: { width: 390, height: 844 } });
  const pub = await anon.newPage();
  pub.on('pageerror', e => errors.push('publik ' + pub.url() + ': ' + e.message));
  const submit = async (pin, keputusan, alasan) => {
    await pub.fill('#ttd-pin', pin);
    if (keputusan === 'Disetujui' && await pub.locator('[name=cara_kirim]').count()) {   // Tester & Sample: cara kirim wajib (migrasi 047)
      await pub.click('input[name=cara_kirim][value=Antar] + span'); await pub.selectOption('[name=pengantar]', 'TL');
    }
    if (alasan !== undefined) await pub.fill('#ttd-alasan', alasan);
    await Promise.all([pub.waitForNavigation(), pub.click(`[data-ttd-form] button[value="${keputusan}"]`)]);
  };

  // ---------------------------------------------------------------- PIN belum ada
  const id1 = await letterAtMr('A');
  ok(!!id1, 'Data uji: surat sample menunggu Manager Retail');
  await ayu.goto(B + '/permohonan/lihat/' + id1);
  ok(await ayu.locator('[data-link-mr]').count() === 1 && await ayu.locator(`#link-mr option[value="${SINTA}"]`).isDisabled(), 'BA pemohon: kartu "Link TTD Manager Retail"; Sinta belum bisa dipilih (belum ada PIN)');
  let r = await newLink(ayu, id1);
  ok(!r.ok && /belum membuat PIN TTD/.test(r.message), 'Server: link tidak bisa dibuat untuk MR tanpa PIN');

  // ---------------------------------------------------------------- MR membuat PIN
  const sinta = await login('sinta.mr@primaderma.id');
  ok(await sinta.locator('a[href$="/akun/pin"]').count() >= 1 && (await sinta.goto(B + '/akun/pin')).status() === 200, 'Manager Retail: menu PIN TTD');
  ok((await ayu.goto(B + '/akun/pin')).status() === 403, 'BA tidak punya halaman PIN TTD');
  r = await api(sinta, 'akun/simpan_pin', { pin: '1234', pin2: '1234', password: 'Primaderma123' });
  ok(!r.ok && r.errors && r.errors.pin, 'PIN berurutan (1234) ditolak');
  r = await api(sinta, 'akun/simpan_pin', { pin: PIN, pin2: PIN, password: 'salah' });
  ok(!r.ok && r.errors && r.errors.password, 'Kata sandi akun salah → PIN tidak disimpan');
  r = await api(sinta, 'akun/simpan_pin', { pin: PIN, pin2: '4827', password: 'Primaderma123' });
  ok(!r.ok && r.errors && r.errors.pin2, 'Ulangi PIN tidak sama ditolak');
  r = await api(sinta, 'akun/simpan_pin', { pin: PIN, pin2: PIN, password: 'Primaderma123' });
  const hash = sql(`SELECT pin_ttd FROM users WHERE id = ${SINTA}`);
  ok(r.ok && /^\$2y\$/.test(hash) && hash !== PIN, 'PIN disimpan sebagai hash (bukan angka aslinya)');

  // ---------------------------------------------------------------- membuat link
  r = await newLink(sinta, id1);
  ok(!r.ok, 'Manager Retail sendiri tidak membuat link (ia bisa login langsung)');
  const siti = await login('siti.ba@primaderma.id');
  ok(!(await newLink(siti, id1)).ok, 'BA lain tidak bisa membuat link surat orang lain');
  await ayu.goto(B + '/permohonan/lihat/' + id1);
  await ayu.click('[data-link-form] button[type=submit]');
  await ayu.waitForSelector('[data-link-result]:not(.hidden)');
  const url = await ayu.inputValue('[data-link-url]');
  const token = url.split('/ttd/')[1];
  ok(/^[A-Za-z0-9_-]{43}$/.test(token) && await ayu.isVisible('[data-link-copy]') && await ayu.locator('[data-link-wa], a[href*="wa.me"]').count() === 0
    && await ayu.locator('[data-link-form]').count() === 0 && (await ayu.textContent('[data-link-info]')).includes('Sinta Maharani'),
    'BA: link dibuat → tampil + tombol Salin (tanpa tombol WhatsApp), form buat link hilang');
  await ayu.reload();
  ok(await ayu.inputValue('[data-link-url]') === url && await ayu.isVisible('[data-link-active] [data-link-copy]') && await ayu.locator('[data-link-form]').count() === 0,
    'Halaman dibuka lagi: link aktif yang sama tampil & bisa disalin ulang, tanpa form buat link');
  r = await newLink(ayu, id1);
  ok(!r.ok && /masih aktif/.test(r.message) && sql(`SELECT COUNT(*) FROM approval_links WHERE request_id = ${id1} AND dibatalkan_pada IS NULL`) === '1',
    'Selama link aktif: membuat link baru ditolak server, link lama tetap berlaku');
  const sha = crypto.createHash('sha256').update(token).digest('hex');
  ok(sql(`SELECT COUNT(*) FROM approval_links WHERE token_hash = '${sha}' AND request_id = ${id1}`) === '1' && sql(`SELECT COUNT(*) FROM approval_links WHERE token_hash LIKE '%${token.slice(0, 10)}%'`) === '0',
    'Database hanya menyimpan hash SHA-256 token, bukan tokennya');

  // ---------------------------------------------------------------- halaman publik
  const res = await pub.goto(url);
  const h = res.headers();
  ok(res.status() === 200 && /no-store/.test(h['cache-control']) && h['referrer-policy'] === 'no-referrer' && /noindex/.test(h['x-robots-tag'] || ''), 'Tanpa login: halaman terbuka, tidak di-cache, tanpa Referer, tidak diindeks');
  ok((await pub.textContent('[data-surat]')).includes(sql(`SELECT nomor FROM stock_requests WHERE id = ${id1}`)) && await pub.locator('[data-surat] img[src^="data:image"]').count() >= 2,
    'Isi surat tampil lengkap dengan tanda tangan (gambar ditanam, tanpa butuh login)');
  ok((await pub.request.get(url + '/lampiran/kondisi')).headers()['content-type'] === 'image/webp' && await pub.locator('[data-ttd-lampiran] img').count() === 1, 'Foto lampiran bisa dilihat selama link aktif');
  const v = await (async () => { await pub.evaluate(AXE); return pub.evaluate(async () => (await axe.run(document, { runOnly: { type: 'tag', values: ['wcag2a', 'wcag2aa'] } })).violations.map(x => x.id + ' ' + x.nodes[0].target.join(' '))); })();
  ok(v.length === 0, 'axe halaman publik (HP): ' + (v.join(', ') || '0 pelanggaran'));
  await submit('1111', 'Disetujui');
  ok(/PIN salah\. Sisa 4 percobaan/.test(await pub.textContent('[data-ttd-error]')) && req(id1) === 'Menunggu|MR', 'PIN salah: ditolak, sisa 4 percobaan, surat tidak berubah');
  await submit(PIN, 'Ditolak', '');
  ok(/alasan penolakan/i.test(await pub.textContent('[data-ttd-error]')) && sql(`SELECT gagal_pin FROM approval_links WHERE token_hash = '${sha}'`) === '1', 'Tolak tanpa alasan ditolak (PIN belum diperiksa)');
  await submit(PIN, 'Disetujui');
  ok(await pub.locator('[data-ttd-result="Disetujui"]').count() === 1 && req(id1) === 'Disetujui|-'
    && sql(`SELECT CONCAT(user_id, '|', lewat_link, '|', ttd_file IS NOT NULL) FROM stock_request_approvals WHERE request_id = ${id1} AND tahap = 'MR'`) === `${SINTA}|1|1`,
    'PIN benar + Setujui: surat selesai, persetujuan atas nama Sinta dengan tanda tangannya, tercatat "lewat link"');
  await pub.goto(url);
  ok(await pub.locator('[data-ttd-state="dipakai"]').count() === 1 && await pub.locator('[data-ttd-form]').count() === 0 && (await pub.request.get(url + '/lampiran/kondisi')).status() === 404,
    'Link sekali pakai: dibuka lagi → "sudah dipakai", lampiran tidak bisa dibuka lagi');
  await ayu.goto(B + '/permohonan/lihat/' + id1);
  ok(/Disetujui oleh Sinta Maharani .* lewat link WhatsApp/.test(await ayu.textContent('[data-timeline]')), 'Linimasa surat: "lewat link WhatsApp"');

  // ---------------------------------------------------------------- tolak lewat link, link diganti, PIN salah 5×, kedaluwarsa, selesai lewat login
  const id2 = await letterAtMr('B');
  const l2 = (await newLink(bayu, id2)).link;
  await bayu.goto(B + '/permohonan/lihat/' + id2);
  ok(/^http/.test(l2 || '') && await bayu.inputValue('[data-link-url]') === l2, 'TL juga bisa membuat link & melihat link aktifnya');
  await pub.goto(l2);
  await submit(PIN, 'Ditolak', 'Stok gudang kosong, ajukan bulan depan.');
  ok(await pub.locator('[data-ttd-result="Ditolak"]').count() === 1 && req(id2) === 'Ditolak|-' && sql(`SELECT alasan_penolakan FROM stock_requests WHERE id = ${id2}`) === 'Stok gudang kosong, ajukan bulan depan.',
    'Tolak lewat link dengan alasan → surat Ditolak');
  const id3 = await letterAtMr('C');
  const l3 = (await newLink(ayu, id3)).link;
  await pub.goto(l3);
  for (let i = 0; i < 5; i++) await submit('9' + i + '17', 'Disetujui');
  ok(await pub.locator('[data-ttd-state="batal"]').count() === 1 && req(id3) === 'Menunggu|MR', 'PIN salah 5 kali → link hangus, surat tetap menunggu MR');
  const l4 = (await newLink(ayu, id3)).link;
  ok(/^http/.test(l4 || ''), 'Setelah link hangus (PIN salah 5×) → link baru bisa dibuat');
  sql(`UPDATE approval_links SET berlaku_sampai = NOW() - INTERVAL 1 MINUTE WHERE token_hash = '${crypto.createHash('sha256').update(l4.split('/ttd/')[1]).digest('hex')}'`);
  await pub.goto(l4);
  ok(await pub.locator('[data-ttd-state="kedaluwarsa"]').count() === 1, 'Lewat 48 jam → link kedaluwarsa');
  const l5 = (await newLink(ayu, id3)).link;
  ok(/^http/.test(l5 || ''), 'Setelah link kedaluwarsa → link baru bisa dibuat');
  const legacy = sql(`SELECT id FROM approval_links WHERE token_hash = '${crypto.createHash('sha256').update(l5.split('/ttd/')[1]).digest('hex')}'`);
  sql(`UPDATE approval_links SET token_hash = SHA2('token-lama-acak', 256) WHERE id = ${legacy}`);   // link sebelum token turunan: tidak bisa disalin ulang
  await ayu.goto(B + '/permohonan/lihat/' + id3);
  ok(await ayu.isVisible('[data-link-legacy]') && await ayu.isVisible('[data-link-form]'), 'Link lama (tidak bisa disalin ulang) → keterangan + form buat link tetap ada');
  const l6 = (await newLink(ayu, id3)).link;
  ok(/^http/.test(l6 || '') && sql(`SELECT dibatalkan_pada IS NOT NULL FROM approval_links WHERE id = ${legacy}`) === '1', 'Membuat link baru membatalkan link lama itu');
  await api(sinta, 'permohonan/setujui/' + id3, { cara_kirim: 'Antar', pengantar: 'TL' });
  await pub.goto(l6);
  ok(await pub.locator('[data-ttd-state="selesai"]').count() === 1, 'Surat sudah diputuskan MR lewat login → link menampilkan "sudah diproses"');
  ok((await pub.goto(B + '/ttd/bukan-token')).status() === 404 && (await pub.goto(B + '/ttd/' + 'A'.repeat(43))).status() === 404, 'Token tidak dikenal → 404');

  // ---------------------------------------------------------------- reset PIN oleh Admin
  const admin = await login('rina.admin@primaderma.id');
  await admin.goto(B + '/pengguna');
  await admin.click(`[data-user-row="${SINTA}"] [data-user-open]`);   // panel ubah → Keamanan akun (revisi UI 26 Des 2026)
  ok(await admin.isVisible('[data-up-reset-pin]'), 'Pengguna: tombol Reset PIN TTD untuk akun yang punya PIN');
  r = await api(admin, 'pengguna/reset_pin/' + SINTA);
  const id4 = await letterAtMr('D');
  ok(r.ok && sql(`SELECT IFNULL(pin_ttd, 'NULL') FROM users WHERE id = ${SINTA}`) === 'NULL' && /belum membuat PIN/.test((await newLink(ayu, id4)).message), 'Admin mereset PIN → link baru tidak bisa dibuat sampai MR membuat PIN lagi');

  ok(errors.length === 0, 'Tanpa error JS: ' + (errors.join(' | ') || '0'));
  await browser.close();
  process.exit(failures ? 1 : 0);
})().catch(e => { console.error(e); process.exit(2); });
