// Pengguna & Role — revisi UI 26 Des 2026 (docs/keputusan/2026-12-26-revisi-ui-pengguna.md). Data fiktif dari seed demo + akun uji:
// daftar per role, peringatan akun ganda & TL tanpa wilayah, panel ubah (menempel di desktop, layar penuh di HP), tambah pengguna dengan
// kata sandi sementara, reset kata sandi, nonaktifkan (peringatan follow up WA), tab Role, saringan, axe, tanpa geser horizontal di HP.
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
    const p = await (await browser.newContext({ viewport: vp || { width: 1440, height: 900 } })).newPage();
    p.on('pageerror', e => errors.push(email + ' ' + p.url() + ': ' + e.message));
    await p.goto(B + '/login'); await p.fill('#email', email); await p.fill('#password', 'Primaderma123');
    await p.click('button[type=submit]'); await env.afterLogin(p);
    return p;
  }
  const axe = async (p, sel) => {
    await p.evaluate(AXE);
    return p.evaluate(async s => (await axe.run(s, { runOnly: { type: 'tag', values: ['wcag2a', 'wcag2aa'] } })).violations
      .map(v => v.id + ' ' + v.nodes[0].target.join(' ')), sel);
  };
  const visibleRows = p => p.$$eval('[data-user-row]', li => li.filter(x => !x.hidden).map(x => x.dataset.role));
  const KOTA = sql('SELECT id FROM cities ORDER BY nama_kota LIMIT 1');
  const PUTRI = sql("SELECT id FROM users WHERE email = 'putri.ba@primaderma.id'");

  // ---------------------------------------------------------------- akun uji (fiktif): dua akun bernama sama + TL tanpa wilayah
  const rina = await login('rina.admin@primaderma.id');
  let r = await env.api(rina, 'pengguna/simpan', { nama_lengkap: 'Ganda Uji', email: 'ganda.satu@contoh.test', role: 'manager_retail', password: 'AwalSandi123', status_aktif: 1 });
  r = await env.api(rina, 'pengguna/simpan', { nama_lengkap: 'ganda  uji', email: 'ganda.dua@contoh.test', role: 'manager_retail', password: 'AwalSandi123', status_aktif: 1 });
  await env.api(rina, 'pengguna/simpan', { nama_lengkap: 'Spv Uji', email: 'spv.uji@contoh.test', role: 'supervisor_pdc', password: 'AwalSandi123', status_aktif: 1 });
  await env.api(rina, 'pengguna/simpan', { nama_lengkap: 'Tanpa Wilayah', email: 'tl.kosong@contoh.test', role: 'tl', 'kota_ids[0]': KOTA, password: 'AwalSandi123', status_aktif: 1 });
  const G1 = sql("SELECT id FROM users WHERE email = 'ganda.satu@contoh.test'"), G2 = sql("SELECT id FROM users WHERE email = 'ganda.dua@contoh.test'");
  const TLK = sql("SELECT id FROM users WHERE email = 'tl.kosong@contoh.test'");
  sql(`UPDATE users SET dibuat_pada = '2026-10-12 09:00:00' WHERE id = ${G1}`);
  sql(`DELETE FROM user_cities WHERE user_id = ${TLK}`);
  sql(`INSERT INTO retail_followups (customer_id, ba_id, sumber, tanggal_rencana, status, dibuat_pada, diubah_pada)
    SELECT id, ${PUTRI}, 'manual', CURDATE(), 'direncanakan', NOW(), NOW() FROM customers ORDER BY id LIMIT 2`);
  const PUTRI_FU = +sql(`SELECT COUNT(*) FROM retail_followups WHERE ba_id = ${PUTRI} AND status IN ('direncanakan','terkirim','dibalas')`);

  // ---------------------------------------------------------------- daftar per role
  await rina.goto(B + '/pengguna');
  const total = +sql('SELECT COUNT(*) FROM users');
  const groups = await rina.$$eval('[data-user-group]', g => g.map(x => x.dataset.userGroup));
  ok(groups[0] === 'manager_retail' && groups.indexOf('tl') < groups.indexOf('ba') && groups[groups.length - 1] === 'admin',
    'Daftar dikelompokkan per role: Manager Retail → Team Leader → BA … Admin terakhir (' + groups.join(', ') + ')');
  ok((await rina.$$('[data-user-row]')).length === total && (await rina.textContent('[data-user-total]')).trim().startsWith(total + ' pengguna'),
    'Semua akun tampil + ringkasan "N pengguna · N aktif · N nonaktif"');
  ok(/Pengguna\s*\d+/.test(await rina.textContent('#pg-tab-pengguna')) && /Role\s*10/.test(await rina.textContent('#pg-tab-role')), 'Tab berjumlah: Pengguna · N dan Role · 10 (+ Direktur, Manager PE, PE — migrasi 119)');
  ok(/bg-brand-mint-100/.test(await rina.innerHTML('[data-user-group="supervisor_pdc"]')) && /bg-brand-pink-100/.test(await rina.innerHTML('[data-user-group="manager_retail"]')),
    'Lencana role: Retail pink, Primaderma Center mint');

  // ---------------------------------------------------------------- peringatan
  ok(/Akun ganda:\s*Ganda Uji aktif di 2 email/i.test(await rina.textContent('[data-user-warning="ganda"]')), 'Peringatan akun ganda (nama sama, beda huruf/spasi)');
  ok(/1 Team Leader tanpa wilayah:\s*Tanpa\b/i.test(await rina.textContent('[data-user-warning="wilayah"][data-role="tl"]')), 'Peringatan Team Leader tanpa wilayah');
  ok((await rina.textContent(`[data-user-row="${TLK}"] [data-user-area]`)).includes('Belum diatur'), 'Kolom Wilayah: "Belum diatur" untuk TL tanpa kota');

  // Atur wilayah → panel menempel di kanan, tombol simpan menunggu kota
  await rina.click('[data-user-fix-area]');
  await rina.waitForSelector('#user-panel.flex');
  ok(await rina.getAttribute('#user-panel', 'role') === 'region' && await rina.getAttribute('[data-user-layout]', 'data-split') !== null,
    'Desktop: panel menempel di kanan daftar (bukan dialog)');
  ok(await rina.isVisible('[data-up-area-warn]') && await rina.isDisabled('[data-user-form] [data-modal-submit]')
    && (await rina.textContent('[data-up-missing]')).includes('wilayah'), 'TL tanpa kota: peringatan wilayah, "Kurang: wilayah", simpan nonaktif');
  ok((await rina.textContent('[data-up="role_help"]')).includes('permission'), 'Keterangan role + jumlah permission di bawah pilihan role');
  let v = await axe(rina, '#user-panel');
  ok(v.length === 0, 'axe panel ubah: ' + (v.join(', ') || '0 pelanggaran'));
  await rina.click(`[data-up-chips="multi"] label:has(input[value="${KOTA}"])`);
  ok(!await rina.isVisible('[data-up-area-warn]') && (await rina.textContent('[data-user-form] [data-modal-submit]')).trim() === 'Simpan perubahan', 'Pilih kota → tombol "Simpan perubahan"');
  await Promise.all([rina.waitForNavigation(), rina.click('[data-user-form] [data-modal-submit]')]);
  ok(sql(`SELECT GROUP_CONCAT(kota_id) FROM user_cities WHERE user_id = ${TLK}`) === String(KOTA) && !await rina.isVisible('[data-user-warning="wilayah"]'),
    'Simpan → kota tersimpan, peringatan hilang');

  // ---------------------------------------------------------------- akun ganda: pilih akun yang dipakai
  await rina.click('[data-user-twin-open]');
  const twin = rina.locator('[data-twin-modal]:visible');
  ok(await twin.locator('[data-twin-submit]').isDisabled() && /Pilih satu akun dulu/.test(await twin.locator('[data-twin-submit]').textContent())
    && /12 Okt 2026\s+·\s+Manager Retail/.test(await twin.textContent()), 'Dialog akun ganda: tanggal dibuat + role, tombol menunggu pilihan');
  await twin.locator(`label:has(input[value="${G2}"])`).click();
  ok(/Pakai akun ini/.test(await twin.locator('[data-twin-submit]').textContent()), 'Memilih akun → tombol "Pakai akun ini"');
  await Promise.all([rina.waitForNavigation(), twin.locator('[data-twin-submit]').click()]);
  ok(sql(`SELECT CONCAT(status_aktif) FROM users WHERE id = ${G1}`) === '0' && sql(`SELECT CONCAT(status_aktif) FROM users WHERE id = ${G2}`) === '1'
    && !await rina.isVisible('[data-user-warning="ganda"]'), 'Akun terpilih tetap aktif, akun lain dinonaktifkan, peringatan hilang');
  r = await env.api(rina, 'pengguna/pilih_akun', { id: G1 });
  ok(!r.ok, 'Memilih akun yang sudah nonaktif ditolak');

  // ---------------------------------------------------------------- tambah pengguna: kata sandi sementara tampil sekali
  await rina.click('[data-user-add]');
  await rina.waitForSelector('#user-panel.flex');
  ok((await rina.textContent('[data-up-missing]')).includes('nama, email, role') && await rina.isDisabled('[data-user-form] [data-modal-submit]')
    && await rina.locator('[data-user-form] [name=password]').count() === 0, 'Tambah: tanpa kolom kata sandi, "Kurang: nama, email, role", Buat akun nonaktif');
  await rina.fill('#u-nama', 'baru uji');
  await rina.fill('#u-email', 'baru.uji@contoh.test');
  await rina.selectOption('#u-role', 'manager_retail');
  ok(await rina.isVisible('[data-up-chips="single"]') && await rina.isChecked('[data-up-chips="single"] input[value=""]') && await rina.isEnabled('[data-user-form] [data-modal-submit]'),
    'Manager Retail: satu pilihan wilayah ("Semua wilayah" terpilih), Buat akun aktif');
  await rina.click('[data-user-form] [data-modal-submit]');
  await rina.waitForSelector('#pass-modal.flex');
  const sandi = (await rina.textContent('[data-pass-value]')).trim();
  ok(sandi.length >= 8 && (await rina.textContent('[data-pass-name]')) === 'BARU UJI'
    && sql("SELECT CONCAT(wajib_ganti_sandi) FROM users WHERE email = 'baru.uji@contoh.test'") === '1', 'Kata sandi sementara tampil sekali, wajib diganti saat masuk');
  v = await axe(rina, '#pass-modal');
  ok(v.length === 0, 'axe dialog kata sandi: ' + (v.join(', ') || '0 pelanggaran'));
  await Promise.all([rina.waitForNavigation(), rina.click('#pass-modal [data-modal-close]')]);
  ok(await rina.locator('[data-user-row]:has-text("baru.uji@contoh.test")').count() === 1, 'Tutup → daftar dimuat ulang berisi akun baru');

  // ---------------------------------------------------------------- ubah: deteksi perubahan, reset kata sandi
  await rina.click(`[data-user-row="${PUTRI}"] [data-user-open]`);
  ok((await rina.textContent('[data-user-form] [data-modal-submit]')).trim() === 'Tidak ada perubahan' && await rina.isDisabled('[data-user-form] [data-modal-submit]'),
    'Ubah: tombol "Tidak ada perubahan" sampai ada isian berubah');
  await rina.fill('#u-email', 'putri.lain@contoh.test');
  ok(await rina.isEnabled('[data-user-form] [data-modal-submit]'), 'Isian berubah → tombol simpan aktif');
  await rina.fill('#u-email', 'putri.ba@primaderma.id');
  ok(await rina.isDisabled('[data-user-form] [data-modal-submit]'), 'Dikembalikan → tombol nonaktif lagi');
  await rina.click('[data-up-reset]');
  await rina.click('[data-confirm-accept]');
  await rina.waitForSelector('#pass-modal.flex');
  ok(/Putri/i.test(await rina.textContent('[data-pass-name]')) && sql(`SELECT CONCAT(wajib_ganti_sandi) FROM users WHERE id = ${PUTRI}`) === '1', 'Reset kata sandi → dialog kata sandi baru');
  await rina.click('#pass-modal [data-modal-close]');
  await rina.waitForTimeout(300);

  // ---------------------------------------------------------------- nonaktifkan: peringatan follow up WA
  await rina.click('[data-up-deactivate]');
  ok(await rina.isVisible('#deact-modal') && (await rina.textContent('[data-deact-count]')) === String(PUTRI_FU) && await rina.isVisible('[data-deact-followup]'),
    `Nonaktifkan BA: peringatan ${PUTRI_FU} follow up WA perlu dipindahkan`);
  await rina.click('#deact-modal [data-modal-close]');
  ok(sql(`SELECT CONCAT(status_aktif) FROM users WHERE id = ${PUTRI}`) === '1', 'Batal → akun tetap aktif');
  await rina.click('[data-up-deactivate]');
  await Promise.all([rina.waitForNavigation(), rina.click('[data-deact-ok]')]);
  ok(sql(`SELECT CONCAT(status_aktif) FROM users WHERE id = ${PUTRI}`) === '0', 'Nonaktifkan → akun nonaktif');
  await rina.click(`[data-user-row="${PUTRI}"] [data-user-open]`);
  ok(await rina.isVisible('[data-up-activate]') && !await rina.isVisible('[data-up-deactivate]'), 'Akun nonaktif: tombol "Aktifkan kembali"');
  await Promise.all([rina.waitForNavigation(), rina.click('[data-up-activate]')]);
  ok(sql(`SELECT CONCAT(status_aktif) FROM users WHERE id = ${PUTRI}`) === '1', 'Aktifkan kembali → akun aktif');
  await rina.click('[data-user-row="1"] [data-user-open]');
  ok(!await rina.isVisible('[data-up-deactivate]') && await rina.isVisible('[data-up-self]'), 'Akun sendiri: tanpa tombol Nonaktifkan');
  await rina.keyboard.press('Escape');
  await rina.waitForTimeout(300);
  ok(await rina.getAttribute('[data-user-layout]', 'data-split') === null, 'Esc → panel tertutup, daftar selebar halaman');

  // ---------------------------------------------------------------- saringan
  await rina.fill('[data-user-search]', 'bayu');
  ok((await visibleRows(rina)).join() === 'tl', 'Cari "bayu" → hanya Bayu');
  await rina.fill('[data-user-search]', '');
  await rina.click('label:has([data-user-unit][value="pdc"])');
  ok((await visibleRows(rina)).every(x => /_pdc$/.test(x)) && !await rina.isVisible('[data-user-group="ba"]'), 'Bagian Primaderma Center → hanya peran PDC');
  await rina.click('label:has([data-user-status][value="nonaktif"])');
  ok(await rina.isVisible('[data-user-empty]'), 'PDC + Nonaktif → keadaan kosong');
  await rina.click('label:has([data-user-unit][value=""])');
  ok((await visibleRows(rina)).length === +sql('SELECT COUNT(*) FROM users WHERE status_aktif = 0'), 'Status Nonaktif → hanya akun nonaktif');
  await rina.click('label:has([data-user-status][value=""])');

  // ---------------------------------------------------------------- tab Role
  await rina.click('#pg-tab-role');
  ok(await rina.isVisible('[data-role-list]') && /tab=role/.test(rina.url())
    && (await rina.$$eval('[data-role-unit]', s => s.map(x => x.dataset.roleUnit))).join() === 'retail,pdc,semua', 'Tab Role: Retail · Primaderma Center · Semua bagian, URL ?tab=role');
  const nTl = sql("SELECT COUNT(*) FROM users u JOIN roles r ON r.id = u.role_id WHERE r.kode = 'tl'");
  ok((await rina.textContent('[data-role-users="tl"]')).trim() === nTl + ' pengguna', 'Jumlah pengguna per role');
  await rina.click('[data-role-users="tl"]');
  ok(await rina.isVisible('[data-user-role-chip]') && (await visibleRows(rina)).every(x => x === 'tl') && /role=tl/.test(rina.url()), 'Klik "N pengguna" → tab Pengguna tersaring role itu');
  await rina.click('[data-user-role-clear]');
  ok((await visibleRows(rina)).length === total + 1, 'Hapus saringan role → semua akun');
  await rina.goto(B + '/pengguna?tab=role');
  ok(await rina.isVisible('[data-role-list]') && !await rina.isVisible('[data-user-list]'), 'Buka langsung ?tab=role');
  v = await axe(rina, 'main');
  ok(v.length === 0, 'axe tab Role: ' + (v.join(', ') || '0 pelanggaran'));

  // ---------------------------------------------------------------- HP: kartu per role, panel layar penuh
  const phone = await login('rina.admin@primaderma.id', { width: 390, height: 844 });
  await phone.goto(B + '/pengguna');
  ok(await phone.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1) && await phone.isVisible('[data-user-status-select]'),
    'HP: tanpa geser horizontal, status berupa pilihan');
  await phone.click(`[data-user-row="${PUTRI}"] [data-user-open]`);
  await phone.waitForTimeout(400);
  const box = await phone.locator('#user-panel [data-drawer-panel]').boundingBox();
  ok(await phone.getAttribute('#user-panel', 'role') === 'dialog' && box.width >= 389 && box.x < 1, 'HP: panel ubah layar penuh (dialog)');
  v = await axe(phone, '#user-panel');
  ok(v.length === 0, 'axe panel di HP: ' + (v.join(', ') || '0 pelanggaran'));
  await phone.click('#user-panel [aria-label="Kembali ke daftar"]');
  await phone.waitForTimeout(300);
  ok(!await phone.isVisible('#user-panel'), 'HP: panah kembali menutup panel');
  await phone.goto(B + '/pengguna?tab=role');
  ok(await phone.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), 'HP tab Role: tanpa geser horizontal');

  ok(errors.length === 0, 'Tanpa error JS: ' + (errors.join(' | ') || '0'));
  await browser.close();
  console.log(failures ? failures + ' FAILED' : 'ALL PASSED');
  process.exit(failures ? 1 : 0);
})().catch(e => { console.error(e); process.exit(1); });
