// Notifikasi v2 (lonceng header): satu item per kejadian yang langsung menuju halamannya (notifikasi/buka), ditandai dibaca
// per item saat dibuka atau lewat "Tandai semua dibaca"; dikelompokkan "Perlu tindakan" / "Informasi", terbaru di atas, dengan waktu.
// Jenis baru: masalah penerimaan, surat susulan dibuat, kiriman belum diterima > 7 hari, no. resi diisi (migrasi 055), email gagal.
const env = require('../lib/env');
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
  const api = env.api;
  const STORE = env.lastStore(10);
  const [s1, s2] = sql("SELECT GROUP_CONCAT(id ORDER BY id) FROM products WHERE jenis = 'Sample' AND status_aktif = 1").split(',');
  const ayu = await login('ayu.ba@primaderma.id', { width: 390, height: 844 });
  const bayu = await login('bayu.tl@primaderma.id');
  const sinta = await login('sinta.mr@primaderma.id');
  const rina = await login('rina.admin@primaderma.id');
  const item = (rid, pid) => sql(`SELECT id FROM stock_request_items WHERE request_id = ${rid} AND produk_id = ${pid}`);
  const notif = (p, key) => p.locator(`#notif-menu [data-notif-key="${key}"]`);
  const group = async (p, key) => (await notif(p, key).count()) ? notif(p, key).evaluate(a => a.closest('[data-notif-group]').dataset.notifGroup) : '-';
  const text = async (p, key) => ((await notif(p, key).count()) ? await notif(p, key).textContent() : '').replace(/\s+/g, ' ').trim();
  const badge = async p => (await p.locator('[data-notif-badge]').count()) ? +(await p.textContent('[data-notif-badge]')) : 0;
  const home = async p => { await p.goto(B + '/dashboard'); };

  // ---------------------------------------------------------------- surat baru → TL: item per surat di "Perlu tindakan"
  let x = await api(ayu, 'permohonan/simpan', { store_id: STORE, keperluan: 'Sample event (uji notifikasi)', lampiran_kondisi: '@foto',
    'items[0][produk_id]': s1, 'items[0][jumlah]': 10, 'items[1][produk_id]': s2, 'items[1][jumlah]': 4 });
  const a = sql('SELECT MAX(id) FROM stock_requests');
  env.oldFlow(a);
  const nomorA = sql(`SELECT nomor FROM stock_requests WHERE id = ${a}`);
  ok(x.ok, 'Data uji: surat Tester & Sample ' + nomorA + ' dibuat');
  await home(bayu);
  const kTl = `setuju:${a}:TL`;
  ok(await group(bayu, kTl) === 'aksi' && (await text(bayu, kTl)).includes(nomorA + ' dari ') && /menunggu validasi Anda/.test(await text(bayu, kTl)), 'TL: item "Surat ' + nomorA + ' dari … menunggu validasi Anda" di grup Perlu tindakan');
  ok(await notif(bayu, kTl).getAttribute('data-notif-item') === 'unread' && /baru saja|menit lalu/.test(await notif(bayu, kTl).locator('[data-notif-time]').textContent()), 'Item belum dibaca & menampilkan waktu ("baru saja" / "… menit lalu")');
  ok((await notif(bayu, kTl).getAttribute('href')).endsWith('/notifikasi/buka?k=' + encodeURIComponent(kTl)), 'Tautan item lewat notifikasi/buka?k=…');
  ok(await bayu.$$eval('#notif-menu [data-notif-group]', s => s.map(x => x.dataset.notifGroup).join(',')).then(g => !g.includes('info') || g.startsWith('aksi')), 'Grup "Perlu tindakan" tampil di atas "Informasi"');

  // ---------------------------------------------------------------- membuka dropdown saja tidak menandai dibaca; klik item → halaman surat & dibaca
  const before = await badge(bayu);
  await bayu.click('[data-notif-toggle]');
  await bayu.waitForTimeout(400);
  await home(bayu);
  ok(before > 0 && await badge(bayu) === before, `Membuka lonceng saja tidak menandai dibaca (lencana tetap ${before})`);
  await bayu.click('[data-notif-toggle]');
  await Promise.all([bayu.waitForURL(/permohonan\/lihat\//), notif(bayu, kTl).click()]);
  ok(bayu.url().endsWith('/permohonan/lihat/' + a), 'Klik item → langsung ke halaman surat ' + nomorA);
  ok(await badge(bayu) === before - 1 && await notif(bayu, kTl).getAttribute('data-notif-item') === 'read', 'Item itu saja yang ditandai dibaca (lencana ' + before + ' → ' + (before - 1) + ')');

  // ---------------------------------------------------------------- kunci tidak berlaku / bukan milik pemakai → dasbor + pesan, tanpa pengalihan ke luar
  await bayu.goto(B + '/notifikasi/buka?k=' + encodeURIComponent('setuju:999999:TL'));
  ok(bayu.url().endsWith('/dashboard') && /sudah tidak berlaku/.test(await bayu.textContent('#toast')), 'Kunci yang tidak berlaku → kembali ke dasbor dengan pesan');
  await bayu.goto(B + '/notifikasi/buka?k=' + encodeURIComponent('https://contoh.invalid/'));
  ok(new URL(bayu.url()).host === new URL(B).host, 'notifikasi/buka tidak bisa dipakai mengalihkan ke situs lain');
  await ayu.goto(B + '/notifikasi/buka?k=' + encodeURIComponent(kTl));
  ok(ayu.url().endsWith('/dashboard') && sql(`SELECT COUNT(*) FROM notification_reads r JOIN users u ON u.id = r.user_id WHERE u.email = 'ayu.ba@primaderma.id' AND r.notif_key = '${kTl}'`) === '0', 'Kunci notifikasi milik peran lain tidak bisa dibuka / ditandai');

  // ---------------------------------------------------------------- disetujui (ekspedisi tanpa resi) → BA: info keputusan + aksi catat penerimaan
  await api(bayu, 'permohonan/setujui/' + a, { lampiran_ok: 1 });
  x = await api(sinta, 'permohonan/setujui/' + a, { cara_kirim: 'Ekspedisi', ekspedisi: 'JNE' });
  await home(ayu);
  ok(x.ok && await group(ayu, `permohonan:${a}:Disetujui`) === 'info' && /disetujui oleh/.test(await text(ayu, `permohonan:${a}:Disetujui`)), 'BA: "Surat permohonan … disetujui oleh …" di Informasi');
  ok(await group(ayu, `terima:${a}`) === 'aksi' && /catat penerimaan/.test(await text(ayu, `terima:${a}`)), 'BA: "catat penerimaan saat kirimannya sampai" di Perlu tindakan');

  // ---------------------------------------------------------------- no. resi diisi belakangan → BA diberi tahu; resi berubah → item baru
  x = await api(sinta, 'permohonan/resi/' + a, { ekspedisi: 'JNE', no_resi: 'jne-77001' });
  await home(ayu);
  ok(x.ok && sql(`SELECT resi_diisi_pada IS NOT NULL FROM stock_requests WHERE id = ${a}`) === '1', 'Simpan resi → waktu pengisian resi tercatat (migrasi 055)');
  ok(await group(ayu, `resi:${a}:JNE-77001`) === 'info' && (await text(ayu, `resi:${a}:JNE-77001`)).includes('No. resi JNE-77001 (JNE) untuk surat ' + nomorA), 'BA: "No. resi JNE-77001 (JNE) untuk surat … sudah diisi"');
  await api(sinta, 'permohonan/resi/' + a, { ekspedisi: 'JNE', no_resi: 'JNE-77002' });
  await home(ayu);
  ok(await notif(ayu, `resi:${a}:JNE-77002`).count() === 1 && await notif(ayu, `resi:${a}:JNE-77001`).count() === 0, 'Resi diubah → notifikasi baru dengan resi terbaru');

  // ---------------------------------------------------------------- kiriman belum diterima > 7 hari → BA, TL, MR, Admin
  sql(`UPDATE stock_requests SET diputuskan_pada = NOW() - INTERVAL 8 DAY WHERE id = ${a}`);
  await home(ayu); await home(bayu); await home(sinta); await home(rina);
  ok(await notif(ayu, `terima:${a}`).count() === 0 && await group(ayu, `terima-lama:${a}`) === 'aksi' && /belum diterima 8 hari/.test(await text(ayu, `terima-lama:${a}`)), 'BA: setelah 7 hari muncul peringatan "belum diterima 8 hari" (belum dibaca lagi)');
  ok(await notif(ayu, `terima-lama:${a}`).getAttribute('data-notif-item') === 'unread', 'Peringatan kiriman terlambat berstatus belum dibaca');
  ok((await Promise.all([bayu, sinta, rina].map(p => group(p, `kirim-lama:${a}`)))).every(g => g === 'aksi') && /tindak lanjuti pengirimannya/.test(await text(bayu, `kirim-lama:${a}`)), 'TL, MR, Admin: "Kiriman … belum diterima 8 hari — tindak lanjuti pengirimannya"');
  sql(`UPDATE stock_requests SET diputuskan_pada = NOW() - INTERVAL 40 DAY WHERE id = ${a}`);
  await home(bayu);
  ok(await notif(bayu, `kirim-lama:${a}`).count() === 0, 'Kiriman yang sudah > 30 hari tidak lagi diingatkan ke TL / MR / Admin');
  sql(`UPDATE stock_requests SET diputuskan_pada = NOW() - INTERVAL 2 HOUR WHERE id = ${a}`);

  // ---------------------------------------------------------------- penerimaan kurang → TL: masalah penerimaan + surat susulan; BA: susulan dibuat
  x = await api(ayu, 'permohonan/terima/' + a, { [`items[${item(a, s1)}][kondisi]`]: 'Kurang', [`items[${item(a, s1)}][jumlah]`]: 6, [`items[${item(a, s2)}][kondisi]`]: 'Sesuai', foto_terima: '@foto' });
  const f = sql(`SELECT id FROM stock_requests WHERE surat_asal_id = ${a}`);
  const nomorF = sql(`SELECT nomor FROM stock_requests WHERE id = ${f}`);
  await home(ayu); await home(bayu);
  ok(x.ok && await group(bayu, `terima-masalah:${a}`) === 'info' && (await text(bayu, `terima-masalah:${a}`)).includes('1 produk kurang / rusak') && (await text(bayu, `terima-masalah:${a}`)).includes('Surat susulan ' + nomorF + ' dibuat otomatis'),
    'TL: "Penerimaan surat …: 1 produk kurang / rusak. Surat susulan … dibuat otomatis."');
  ok(await group(bayu, `setuju:${f}:TL`) === 'aksi' && (await text(bayu, `setuju:${f}:TL`)).startsWith('Surat susulan ' + nomorF), 'TL: surat susulan menunggu validasi ditandai "Surat susulan …"');
  ok(await group(ayu, `susulan:${f}`) === 'info' && (await text(ayu, `susulan:${f}`)).includes('dari surat ' + nomorA), 'BA: "Surat susulan … dibuat otomatis … dari surat …"');
  ok(await notif(ayu, `terima-lama:${a}`).count() === 0 && await notif(ayu, `resi:${a}:JNE-77002`).count() === 0, 'Kiriman sudah diterima → notifikasi catat penerimaan & resi hilang');

  // ---------------------------------------------------------------- email gagal → Admin (permohonan.email); hilang setelah kirim ulang berhasil
  sql(`INSERT INTO email_log (request_id, penerima, subjek, status, keterangan, dibuat_pada) VALUES (${a}, 'gudang@contoh.id', 'Uji', 'Gagal', 'SMTP menolak', NOW())`);
  const logId = sql('SELECT MAX(id) FROM email_log');
  await home(rina); await home(sinta);
  ok(await group(rina, `email-gagal:${logId}`) === 'aksi' && /ke pabrik \/ gudang gagal terkirim/.test(await text(rina, `email-gagal:${logId}`)), 'Admin: "Email surat … ke pabrik / gudang gagal terkirim — kirim ulang" di Perlu tindakan');
  ok(await notif(sinta, `email-gagal:${logId}`).count() === 0, 'Manager Retail (tanpa izin kirim email) tidak mendapat notifikasi email gagal');
  sql(`INSERT INTO email_log (request_id, penerima, subjek, status, dibuat_pada) VALUES (${a}, 'gudang@contoh.id', 'Uji', 'Terkirim', NOW())`);
  await home(rina);
  ok(await notif(rina, `email-gagal:${logId}`).count() === 0, 'Kirim ulang berhasil → notifikasi email gagal hilang');

  // ---------------------------------------------------------------- urutan: per grup terbaru di atas
  const times = await rina.$$eval('#notif-menu [data-notif-group]', ss => ss.map(s => [...s.querySelectorAll('[data-notif-time]')].map(t => t.getAttribute('datetime'))));
  ok(times.every(t => t.every((v, i) => i === 0 || t[i - 1] >= v)), 'Dalam tiap grup, notifikasi terbaru di atas');

  // ---------------------------------------------------------------- Tandai semua dibaca (HP) + aksesibilitas
  await home(ayu);
  await ayu.click('[data-notif-toggle]');
  const box = await ayu.locator('#notif-menu').boundingBox();
  ok(box && box.x >= 0 && box.x + box.width <= 390, 'HP 390 px: panel notifikasi muat di layar');
  await ayu.evaluate(AXE);
  const v = await ayu.evaluate(async () => (await axe.run('#notif-menu', { runOnly: { type: 'tag', values: ['wcag2a', 'wcag2aa'] } })).violations.map(x => x.id + ' ' + x.nodes[0].target.join(' ')));
  ok(v.length === 0, 'axe panel notifikasi (HP): ' + (v.join(', ') || '0 pelanggaran'));
  await Promise.all([ayu.waitForResponse(r => /notifikasi\/baca/.test(r.url())), ayu.click('[data-notif-read-all]')]);
  ok(await badge(ayu) === 0 && await ayu.locator('#notif-menu [data-notif-item="unread"]').count() === 0 && /Semua sudah dibaca/.test(await ayu.textContent('[data-notif-status]')), '"Tandai semua dibaca" → lencana hilang, semua item tampil sudah dibaca');
  await home(ayu);
  ok(await badge(ayu) === 0 && await ayu.locator('[data-notif-read-all]').count() === 0, 'Setelah dimuat ulang tetap sudah dibaca; tombol "Tandai semua dibaca" tidak tampil');

  ok(errors.length === 0, 'Tanpa error JS: ' + (errors.join(' | ') || '0'));
  console.log(failures ? failures + ' FAILED' : 'ALL PASSED');
  await browser.close();
  process.exit(failures ? 1 : 0);
})().catch(e => { console.error(e); process.exit(2); });
