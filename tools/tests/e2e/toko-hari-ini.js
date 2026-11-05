// Toko hari ini (migrasi 040): BA wajib memilih toko saat pertama membuka aplikasi tiap hari; pilihan dipakai otomatis
// (LogBook, Stok, Permohonan, Analisis), boleh diganti di tengah hari, dan harus dipilih lagi setelah ganti hari.
// Team Leader TIDAK memilih toko: Stok & Riwayat LogBook memakai toko kunjungannya hari ini. Dashboard Admin menampilkan posisi BA
// (toko hari ini) & TL (kunjungan hari ini).
const env = require('../lib/env');
const B = env.BASE + '/index.php';
const sql = env.sql;
const AXE = env.axe();
let failures = 0;
const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) failures++; };

(async () => {
  const browser = await env.launch();
  const errors = [];
  async function login(email, until, viewport) {
    const p = await (await browser.newContext({ viewport: viewport || { width: 390, height: 844 } })).newPage();
    p.on('pageerror', e => errors.push(email + ' ' + p.url() + ': ' + e.message));
    await p.goto(B + '/login'); await p.fill('#email', email); await p.fill('#password', 'Primaderma123');
    await p.click('button[type=submit]'); await p.waitForURL(until);
    return p;
  }
  const api = (p, url, data) => p.evaluate(([u, d]) => api(u, d).catch(e => ({ ok: false, message: String(e) })), [url, data || {}]);
  const raw = (p, url, data) => p.evaluate(async ([u, d]) => {
    const r = await fetch(u, { method: 'POST', headers: { 'X-Requested-With': 'XMLHttpRequest', 'Content-Type': 'application/x-www-form-urlencoded' },
      body: new URLSearchParams({ ...d, [document.querySelector('meta[name=csrf-name]').content]: document.querySelector('meta[name=csrf-hash]').content }) });
    return { status: r.status, json: await r.json().catch(() => null) };
  }, [B + '/' + url, data || {}]);
  const name = id => sql(`SELECT nama_toko FROM stores WHERE id = ${id}`);
  const today = id => sql(`SELECT CONCAT(store_id, '|', dipilih_pada) FROM daily_stores WHERE user_id = ${id} AND tanggal = CURDATE()`);
  const choose = async (p, id) => { await p.check(`[data-today-option] input[value="${id}"]`); await Promise.all([p.waitForNavigation(), p.click('[data-today-form] button[type=submit]')]); };

  const ayu = 10, rahma = 15, bayu = 2, dewiTl = 3, hendra = 4;   // Rahma & Aurora: tanpa LogBook hari ini di data demo
  const stores = sql('SELECT id FROM stores WHERE kota_id = 1 AND status_aktif = 1 ORDER BY id').split('\n').map(Number);
  const [X, Y] = stores;
  const foreign = sql('SELECT id FROM stores WHERE kota_id <> 1 AND status_aktif = 1 ORDER BY id LIMIT 1');
  ok(stores.length >= 2, 'Data uji: kota 1 punya ≥ 2 toko aktif — ' + stores.join(','));
  sql(`DELETE FROM daily_stores WHERE user_id IN (${ayu}, ${rahma}, ${bayu}, ${dewiTl})`);
  sql(`INSERT INTO daily_stores VALUES (${ayu}, CURDATE() - INTERVAL 1 DAY, ${X}, NOW() - INTERVAL 1 DAY)`);

  // ---------------------------------------------------------------- BA: pertama buka hari ini → wajib pilih toko
  const p = await login('ayu.ba@primaderma.id', /toko-hari-ini/);
  ok(/Hari ini kamu di toko mana/.test(await p.textContent('h1')) && await p.isChecked(`[data-today-option] input[value="${X}"]`),
    `Login BA → halaman "Hari ini kamu di toko mana?", saran = toko kemarin (${name(X)})`);
  ok((await p.textContent('[data-today-chip]')).includes('Pilih toko'), 'Chip header: "Pilih toko" sebelum memilih');
  await p.evaluate(AXE);
  const v = await p.evaluate(async () => (await axe.run(document, { runOnly: { type: 'tag', values: ['wcag2a', 'wcag2aa'] } })).violations.map(x => x.id + ' ' + x.nodes[0].target.join(' ')));
  ok(v.length === 0 && await p.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), 'axe + tanpa geser horizontal (HP 390px): ' + (v.join(', ') || '0 pelanggaran'));

  await p.goto(B + '/logbook/tambah');
  ok(/toko-hari-ini/.test(p.url()) && await p.isVisible('text=setelah itu halaman yang kamu buka langsung dilanjutkan'), 'Buka LogBook sebelum memilih → diarahkan ke pilih toko (dengan pesan lanjut)');
  const blocked = await raw(p, 'logbook/simpan', { store_id: X });
  ok(blocked.status === 409 && /toko tempatmu bertugas/.test(blocked.json.message), 'Kirim LogBook sebelum memilih toko → 409 "Pilih dulu toko…"');
  ok((await p.goto(B + '/akun/password')).status() === 200 && /akun\/password/.test(p.url()), 'Menu Akun tetap bisa dibuka sebelum memilih toko');
  const bad = await raw(p, 'toko-hari-ini/pilih', { store_id: foreign });
  ok(bad.status === 422 && today(ayu) === '', 'Pilih toko di kota lain → ditolak 422, tidak tercatat');

  await p.goto(B + '/logbook/tambah');
  await choose(p, Y);
  ok(/logbook\/tambah/.test(p.url()) && +await p.inputValue('[data-store-picker]') === Y && today(ayu).startsWith(Y + '|'),
    `Pilih ${name(Y)} → langsung lanjut ke LogBook dengan toko itu, tercatat di daily_stores`);
  ok((await p.textContent('[data-today-chip]')).includes(name(Y)), 'Chip header menampilkan toko hari ini');
  const seen = {};
  for (const [u, sel] of [['dashboard', '[data-store-picker]'], ['stok', '[data-store-picker]'], ['permohonan/buat', '#rq-store'], ['analisis-kulit/tambah', '[data-store-picker]']]) {
    await p.goto(B + '/' + u); seen[u] = +await p.inputValue(sel);
  }
  ok(Object.values(seen).every(s => s === Y), 'Toko hari ini dipakai otomatis di Dashboard, Stok, Permohonan & Analisis Kulit — ' + JSON.stringify(seen));

  // ---------------------------------------------------------------- ganti di tengah hari
  const firstPick = today(ayu).split('|')[1];
  await p.goto(B + '/toko-hari-ini');
  ok(/Ganti toko hari ini/.test(await p.textContent('h1')) && (await p.textContent('[data-today-current]')).includes(name(Y)), 'Buka lagi → "Ganti toko hari ini" + toko sekarang');
  await new Promise(r => setTimeout(r, 1100));
  await choose(p, X);
  ok(/dashboard/.test(p.url()) && today(ayu).startsWith(X + '|') && today(ayu).split('|')[1] > firstPick && +await p.inputValue('[data-store-picker]') === X,
    `Ganti ke ${name(X)} → kembali ke Dashboard, jam pilih diperbarui`);
  const pickX = today(ayu);
  await p.goto(B + '/dashboard?toko=' + X);
  ok(today(ayu) === pickX, 'Memilih toko yang sama lagi tidak mengubah jam pilih');
  await Promise.all([p.waitForNavigation(), p.click('[data-store-change]')]);
  await choose(p, Y);
  ok(/dashboard/.test(p.url()) && today(ayu).startsWith(Y + '|'), 'Tombol "Ganti" di baris toko dashboard → pilih toko → kembali ke dashboard');

  // ---------------------------------------------------------------- ganti hari → wajib pilih lagi
  sql(`DELETE FROM daily_stores WHERE user_id = ${ayu} AND tanggal < CURDATE()`);
  sql(`UPDATE daily_stores SET tanggal = CURDATE() - INTERVAL 1 DAY WHERE user_id = ${ayu} AND tanggal = CURDATE()`);
  await p.goto(B + '/stok');
  ok(/toko-hari-ini/.test(p.url()) && /Hari ini kamu di toko mana/.test(await p.textContent('h1')) && await p.isChecked(`[data-today-option] input[value="${Y}"]`),
    'Hari berganti → saat membuka halaman berikutnya wajib memilih lagi (saran = pilihan kemarin)');
  await choose(p, Y);
  ok(/stok/.test(p.url()) && +await p.inputValue('[data-store-picker]') === Y, 'Setelah memilih → lanjut ke Stok');

  // ---------------------------------------------------------------- Team Leader
  sql(`DELETE FROM tl_visits WHERE tl_id IN (${bayu}, ${dewiTl}, ${hendra}) AND tanggal = CURDATE()`);
  const t = await login('bayu.tl@primaderma.id', /dashboard/, { width: 1280, height: 900 });
  ok(!await t.isVisible('[data-today-chip]'), 'Login TL → langsung Dashboard, tanpa memilih toko hari ini (tanpa chip toko di header)');
  await t.goto(B + '/toko-hari-ini');
  ok(/dashboard/.test(t.url()) && (await raw(t, 'toko-hari-ini/pilih', { store_id: X })).status === 403 && today(bayu) === '', 'Halaman pilih toko → Dashboard; mengirim pilihan → 403');
  await t.goto(B + '/kunjungan-tl');
  ok(await t.inputValue('#store_id') === '' && !await t.isVisible('[data-tlv-today]'), 'Kunjungan TL: toko check-in dipilih sendiri (tanpa bawaan toko hari ini)');
  await t.goto(B + '/logbook');
  ok(await t.inputValue('select[name=toko]') === '', 'Belum kunjungan: Riwayat LogBook (tanpa filter) = semua toko');
  const ci = await api(t, 'kunjungan-tl/check_in', { store_id: Y });
  ok(ci.ok && today(bayu) === '', `Check-in di ${name(Y)} tidak membuat toko hari ini TL`);
  await t.goto(B + '/logbook');
  ok(+await t.inputValue('select[name=toko]') === Y, 'Sudah kunjungan: Riwayat LogBook (tanpa filter) langsung pada toko kunjungan');
  await t.goto(B + '/logbook?toko=');
  ok(await t.inputValue('select[name=toko]') === '', '"Semua toko" tetap bisa dipilih');
  await t.goto(B + '/stok');
  ok(+await t.inputValue('#pilih-toko') === Y, 'Stok TL dibuka pada toko kunjungan hari ini');
  sql(`INSERT INTO tl_visits (tl_id, store_id, tanggal, waktu_check_in, waktu_check_out, status) VALUES (${hendra}, ${X}, CURDATE(), CONCAT(CURDATE(), ' 08:00:00'), CONCAT(CURDATE(), ' 09:15:00'), 'Selesai')`);

  // ---------------------------------------------------------------- Admin: posisi hari ini & tidak ditahan
  const a = await login('rina.admin@primaderma.id', /dashboard/, { width: 1280, height: 900 });
  ok(!await a.isVisible('[data-today-chip]') && /dashboard/.test((await a.goto(B + '/toko-hari-ini'), a.url())), 'Admin tidak diminta memilih toko (halaman pilih → Dashboard)');
  ok((await raw(a, 'toko-hari-ini/pilih', { store_id: X })).status === 403, 'Admin mengirim pilihan toko → 403');
  await a.goto(B + '/dashboard');
  const baRow = async n => a.$eval(`[data-ba-today-row]:has-text("${n}")`, el => el.textContent.replace(/\s+/g, ' ')).catch(() => '');
  const tlRow = async n => a.$eval(`#tl-today-title >> xpath=ancestor::section >> li:has-text("${n}")`, el => el.textContent.replace(/\s+/g, ' ')).catch(() => '');
  ok(/Belum memilih toko/.test(await baRow('Rahma Aulia')), 'Dashboard Admin: BA yang belum memilih → "Belum memilih toko hari ini"');
  ok(/Di .+ · belum ada LogBook ?sejak ?07:30/.test(await baRow('Aurora Wulan')), 'Dashboard Admin: BA sudah memilih tapi belum LogBook → "Di <toko> · belum ada LogBook" + kolom kanan "sejak <jam>" — ' + await baRow('Aurora Wulan'));
  ok((await baRow('Ayu Pratiwi')).includes(name(Y)), 'Dashboard Admin: BA yang sudah memilih → nama tokonya');
  ok(/\d+ dari \d+ BA sudah memilih toko/.test(await a.textContent('[data-ba-today] p')), 'Ringkasan "x dari y BA sudah memilih toko"');
  ok(/Belum ada kunjungan hari ini/.test(await tlRow('Dewi Lestari')) && (await tlRow('Bayu Santoso')).includes('Sedang kunjungan di ' + name(Y))
    && new RegExp(`Terakhir di ${name(X)} · 1 kunjungan selesai ?selesai ?09:15`).test(await tlRow('Hendra Wijaya')),
    'Dashboard Admin: posisi TL dari kunjungan — belum ada / sedang kunjungan / terakhir di toko + jam selesai — ' + await tlRow('Hendra Wijaya'));
  ok(/\d+ dari \d+ Team Leader sudah kunjungan/.test(await a.textContent('#tl-today-title + p')), 'Ringkasan "x dari y Team Leader sudah kunjungan"');

  ok(errors.length === 0, 'Tanpa error JS: ' + (errors.join(' | ') || '0'));
  await browser.close();
  process.exit(failures ? 1 : 0);
})().catch(e => { console.error(e); process.exit(2); });
