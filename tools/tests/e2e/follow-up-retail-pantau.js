// Follow up WhatsApp Retail tahap 2B — menu "Follow up" untuk TL / Manager Retail / Admin (migrasi 098, keputusan 23 Des 2026 —
// docs/keputusan/2026-12-23-follow-up-retail-pantau.md): rekap per toko & BA (jatuh tempo, terkirim, tepat waktu, dibalas, membeli),
// wilayah TL = kotanya, MR = semua toko (nasional, keputusan 24 Des 2026); daftar baca saja + filter toko; Admin memindahkan follow up BA nonaktif per toko,
// dan pemicu otomatis berikutnya untuk customer BA itu dibuat untuk BA penggantinya.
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
    await p.click('button[type=submit]'); await env.afterLogin(p);
    return p;
  }
  const status = async (p, url) => (await p.request.get(B + url)).status();
  const text = async (p, sel) => ((await p.locator(sel).first().textContent()) || '').replace(/\s+/g, ' ').trim();
  const user = email => sql(`SELECT id FROM users WHERE email = '${email}'`);
  const holders = kode => sql(`SELECT GROUP_CONCAT(r.kode ORDER BY r.kode) FROM role_permissions rp JOIN roles r ON r.id = rp.role_id
    JOIN permissions p ON p.id = rp.permission_id WHERE p.kode_fitur = '${kode}'`);
  // Tabel Per BA (revisi UI 25 Des 2026): satu baris per BA & toko — toko unik dari baris-barisnya
  const storeIds = async p => [...new Set(await p.locator('[data-fu-store]').evaluateAll(els => els.map(e => e.dataset.fuStore)))].sort().join(',');

  // ---------------------------------------------------------------- migrasi 098
  ok(sql("SHOW COLUMNS FROM retail_followups LIKE 'dipindah_dari'") !== '' && sql("SHOW TABLES LIKE 'retail_followup_handovers'") !== ''
    && holders('followup.view_all') === 'admin,manager_retail,pe,tl' && holders('followup.handover') === 'admin',
    'Migrasi 098: kolom dipindah_dari, tabel retail_followup_handovers, view_all = Admin/TL/MR (+ PE pantau, 120), handover = Admin');
  // hanya pemicu "setelah sample" yang aktif; follow up demo dibuang agar angka pasti
  sql("UPDATE app_settings SET nilai = '' WHERE kunci IN ('retail_fu_pembelian', 'retail_fu_lama', 'retail_fu_ultah')");
  sql("UPDATE app_settings SET nilai = '3' WHERE kunci = 'retail_fu_sample'");
  sql(`REPLACE INTO app_settings (kunci, nilai, diperbarui_pada) VALUES ('retail_fu_terakhir', '${env.today()}', NOW())`);
  sql('DELETE FROM retail_followup_log'); sql('DELETE FROM retail_followups');

  const ayu = await login('ayu.ba@primaderma.id');
  const siti = await login('siti.ba@primaderma.id');
  const rina = await login('rina.admin@primaderma.id');
  const bayu = await login('bayu.tl@primaderma.id');
  const sinta = await login('sinta.mr@primaderma.id');
  const AYU = user('ayu.ba@primaderma.id'), SITI = user('siti.ba@primaderma.id'), RINA = user('rina.admin@primaderma.id');
  const BAYU = user('bayu.tl@primaderma.id');
  const A = env.lastStore(AYU), Bs = env.lastStore(SITI);
  ok(A !== Bs, 'Data uji: Ayu & Siti di toko berbeda');
  const OTHER = sql(`SELECT u.id FROM users u JOIN roles r ON r.id = u.role_id AND r.kode = 'ba' WHERE u.status_aktif = 1
    AND u.id NOT IN (${AYU}, ${SITI}) ORDER BY u.id LIMIT 1`);

  // ---------------------------------------------------------------- LogBook Siti (sample) untuk uji pengganti pemicu otomatis
  const w = sql("SELECT CONCAT(k.provinsi_kode, '|', k.kode, '|', kc.kode) FROM wil_kecamatan kc JOIN wil_kabupaten k ON k.kode = kc.kabupaten_kode LIMIT 1").split('|');
  const sample = sql(`SELECT p.id FROM products p JOIN store_stocks s ON s.produk_id = p.id AND s.store_id = ${Bs}
    WHERE p.jenis = 'Sample' AND p.status_aktif = 1 AND s.stok > 5 ORDER BY p.id LIMIT 1`);
  const lb = await env.api(siti, 'logbook/simpan', { store_id: Bs, no_hp: '081300008801', nama_customer: 'SEKAR SAMPLE PENGGANTI', gender: 'Perempuan',
    provinsi_kode: w[0], kabupaten_kode: w[1], kecamatan_kode: w[2], jam_kunjungan: '10:00', topik_edukasi: 'Uji pindah',
    'items[0][produk_id]': sample, 'items[0][jenis_item]': 'Sample', 'items[0][jumlah]': 1 });
  const day3 = env.today(-3);
  sql(`INSERT IGNORE INTO visits (ba_id, store_id, tanggal) VALUES (${SITI}, ${Bs}, '${day3}')`);
  sql(`UPDATE logbooks SET visit_id = (SELECT id FROM visits WHERE ba_id = ${SITI} AND store_id = ${Bs} AND tanggal = '${day3}'),
    tanggal = '${day3}' WHERE id = ${lb.id}`);
  const SEKAR = sql("SELECT id FROM customers WHERE no_hp = '081300008801'");

  // ---------------------------------------------------------------- follow up bulan lalu (angka pasti) + satu terjadwal bulan ini
  const P = env.month(-1);
  const cs = sql(`SELECT GROUP_CONCAT(id ORDER BY id) FROM (SELECT id FROM customers WHERE id <> ${SEKAR} ORDER BY id LIMIT 12) x`).split(',');
  let n = 0;
  const add = (ba, store, rencana, st, sent, sumber) => {
    const c = cs[n++];
    sql(`INSERT INTO retail_followups (customer_id, ba_id, store_id, tanggal_rencana, status, terkirim_pada, sumber, pesan, dibuat_oleh, dibuat_pada, diubah_pada)
      VALUES (${c}, ${ba}, ${store || 'NULL'}, '${rencana}', '${st}', ${sent ? `'${sent} 10:00:00'` : 'NULL'}, '${sumber || 'manual'}', 'Halo', ${ba}, NOW(), NOW())`);
    return sql('SELECT MAX(id) FROM retail_followups');
  };
  add(AYU, A, P + '-05', 'direncanakan');
  add(AYU, A, P + '-05', 'terkirim', P + '-05');
  const replied = add(AYU, A, P + '-10', 'dibalas', P + '-14');
  sql(`INSERT INTO retail_followup_log (followup_id, status, oleh, pada) VALUES (${replied}, 'dibalas', ${AYU}, NOW())`);
  add(AYU, A, P + '-10', 'membeli', P + '-11', 'pembelian');
  add(AYU, A, P + '-20', 'batal');
  const S1 = add(SITI, Bs, P + '-05', 'terkirim', P + '-05');
  const S2 = add(SITI, Bs, P + '-06', 'direncanakan');
  const S3 = add(SITI, Bs, P + '-07', 'batal');
  const SA = add(SITI, A, P + '-07', 'direncanakan');
  add(AYU, null, P + '-08', 'direncanakan');
  const tomorrow = env.today(1), inMonth = tomorrow.slice(0, 7) === env.month();
  if (inMonth) add(AYU, A, tomorrow, 'direncanakan');

  // ---------------------------------------------------------------- akses & menu
  ok(await status(rina, '/follow-up/pantau') === 200 && await status(bayu, '/follow-up/pantau') === 200 && await status(sinta, '/follow-up/pantau') === 200
    && await status(ayu, '/follow-up/pantau') === 403, 'Menu Follow up: Admin, TL & MR membuka; BA tidak');
  ok(await status(rina, '/follow-up/pindah') === 200 && await status(bayu, '/follow-up/pindah') === 403 && await status(ayu, '/follow-up/pindah') === 403,
    'Pindahkan follow up: hanya Admin');
  for (const [p, who] of [[rina, 'Admin'], [bayu, 'TL'], [sinta, 'MR']]) {
    await p.goto(B + '/dashboard');
    ok(await p.locator('aside a[href$="/follow-up/pantau"]').count() === 1 && await p.locator('aside a[href$="/follow-up"]').count() === 0,
      `${who}: menu "Follow up" (pantau), tanpa "Follow up WA"`);
  }
  await ayu.goto(B + '/dashboard');
  ok(await ayu.locator('aside a[href$="/follow-up"]').count() === 1 && await ayu.locator('aside a[href$="/follow-up/pantau"]').count() === 0,
    'BA: tetap "Follow up WA" saja');

  // ---------------------------------------------------------------- rekap per toko (Admin)
  await rina.goto(B + `/follow-up/pantau?bulan=${P}`);
  ok(await storeIds(rina) === [A, Bs, 0].map(String).sort().join(','), 'Admin: tabel Per BA memuat dua toko + "Tanpa toko"');
  const cells = async (store, ba) => (await rina.locator(`[data-fu-store="${store}"][data-fu-store-ba="${ba}"] [data-fu-cell]`)
    .evaluateAll(els => els.map(e => e.textContent.replace(/\s+/g, ' ').trim()))).join('|');
  const ago = d => Math.round((Date.parse(env.today()) - Date.parse(P + '-' + d)) / 864e5);
  ok(await cells(A, AYU) === `1 terlambat ${ago('05')} hari|3 dari 5|2 (67%)|1 (33%)|0`,
    'Ayu di tokonya: belum 1 (terlambat sejak tgl 5), terkirim 3 dari 5, dibalas 2 (67%), membeli 1 (33%)');
  ok(await rina.locator(`[data-fu-store="${A}"][data-fu-store-ba]`).count() === 2 && await cells(A, SITI) === `1 terlambat ${ago('07')} hari|0 dari 1|–|–|0`,
    'Toko dengan dua BA: tiap BA satu baris');
  ok(/Tanpa toko/.test(await text(rina, '[data-fu-store="0"]')), 'Follow up tanpa toko: baris "Tanpa toko"');
  const order = await rina.locator('[data-fu-store-ba]').evaluateAll(els => els.map(e => e.dataset.fuStore + ':' + e.dataset.fuStoreBa));
  ok(order[0] === `${A}:${AYU}`, 'Per BA: yang paling tertinggal (belum dikirim terbanyak, paling lama) di atas — ' + order.join(','));
  const kpi = async k => text(rina, `[data-fu-kpi-item="${k}"]`);
  ok(/^Jatuh tempo 10 /.test(await kpi('jatuh_tempo')) && /^Terkirim 4 dari 10 4 belum dikirim, 4 terlambat tepat waktu 75%$/.test(await kpi('terkirim'))
    && /^Dibalas 2 50% dari pesan terkirim$/.test(await kpi('dibalas')) && /^Membeli lagi 1 25% dari pesan terkirim$/.test(await kpi('membeli')),
    'Ringkasan: 10 jatuh tempo, terkirim 4 dari 10 (4 belum, 4 terlambat, tepat waktu 3 dari 4), dibalas 2, membeli lagi 1');
  await rina.goto(B + `/follow-up/pantau?bulan=${P}&toko=${Bs}`);
  ok(await storeIds(rina) === String(Bs) && await rina.inputValue('[data-fu-store-filter]') === String(Bs), 'Filter toko');
  if (inMonth) {
    await rina.goto(B + '/follow-up/pantau');
    ok(/\+1 terjadwal bulan ini/.test(await kpi('jatuh_tempo')), 'Bulan ini: follow up besok dihitung "terjadwal", belum jatuh tempo');
  }
  ok(await rina.locator('[data-fu-handover-open]').count() === 1 && await rina.locator('[data-fu-handover-waiting]').count() === 0,
    'Admin: tombol Pindahkan follow up; belum ada BA nonaktif');

  // ---------------------------------------------------------------- wilayah TL & MR
  const inRegion = (ids, cities) => ids.filter(s => cities.includes(sql(`SELECT kota_id FROM stores WHERE id = ${s}`))).map(String).sort().join(',');
  const tlCities = sql(`SELECT GROUP_CONCAT(kota_id) FROM user_cities WHERE user_id = ${BAYU}`).split(',');
  await bayu.goto(B + `/follow-up/pantau?bulan=${P}`);
  ok(await storeIds(bayu) === inRegion([A, Bs], tlCities) && await bayu.locator('[data-fu-handover-open], [data-fu-templates]').count() === 0
    && (await bayu.locator('[data-fu-page-tab]').evaluateAll(els => els.map(e => e.dataset.fuPageTab))).join(',') === 'ringkasan,daftar',
    'TL: hanya toko di kotanya (tanpa "Tanpa toko"), tab Ringkasan & Daftar saja, tanpa tombol Pindahkan');
  await sinta.goto(B + `/follow-up/pantau?bulan=${P}`);
  ok(await storeIds(sinta) === [A, Bs, 0].map(String).sort().join(','), 'MR: semua toko (nasional, seperti Admin), termasuk kota ber-TL & "Tanpa toko"');
  const tlList = +sql(`SELECT COUNT(*) FROM retail_followups f JOIN stores s ON s.id = f.store_id WHERE f.status = 'direncanakan'
    AND f.tanggal_rencana <= CURDATE() AND s.kota_id IN (${tlCities.join(',')})`);
  await bayu.goto(B + '/follow-up');
  ok(await bayu.locator('[data-fu-item]').count() === tlList && await bayu.locator('[data-fu-status], [data-fu-wa], #followup-modal').count() === 0,
    'TL: daftar follow up wilayahnya, baca saja');

  // ---------------------------------------------------------------- daftar per BA & toko dari rekap
  await rina.goto(B + `/follow-up/pantau?bulan=${P}`);
  await Promise.all([rina.waitForNavigation(), rina.click(`[data-fu-store="${A}"][data-fu-store-ba="${SITI}"] a`)]);
  ok(/ba=\d+&toko=\d+/.test(rina.url()) && await rina.locator('[data-fu-item]').count() === 1 && await rina.locator(`[data-fu-item="${SA}"]`).count() === 1
    && /Hapus filter toko/.test(await rina.getAttribute('[data-fu-store-chip]', 'aria-label')), 'Lihat dari rekap → daftar BA itu di toko itu (chip toko)');
  ok(/\/follow-up\/pantau$/.test(await rina.getAttribute('[data-fu-page-tab="ringkasan"]', 'href'))
    && await rina.locator('[data-fu-page-tab="daftar"][aria-current="page"]').count() === 1 && await rina.locator('[data-back]').count() === 0,
    'Daftar pemantau = tab "Daftar" halaman Follow up (Ringkasan satu tab di sebelahnya, tanpa tombol Kembali)');

  // ---------------------------------------------------------------- Siti nonaktif → pindah per toko
  sql(`UPDATE users SET status_aktif = 0 WHERE id = ${SITI}`);
  await rina.goto(B + '/dashboard');
  ok(/jumlah menunggu: 1/.test(await text(rina, 'aside a[href$="/follow-up/pantau"]')), 'Lencana menu Follow up: 1 BA nonaktif dengan follow up terbuka');
  await rina.goto(B + '/follow-up/pindah');
  ok(/3 follow up terbuka/.test(await text(rina, `[data-fu-inactive="${SITI}"]`)), 'Daftar BA nonaktif: Siti, 3 follow up terbuka');
  await rina.goto(B + `/follow-up/pindah?ba=${SITI}`);
  ok(await rina.locator(`[data-fu-plan-store="${A}"]`).count() === 1 && await rina.locator(`[data-fu-plan-store="${Bs}"]`).count() === 1
    && /2 follow up terbuka/.test(await text(rina, `[data-fu-plan-store="${Bs}"]`)), 'Rencana per toko: tiap toko punya pilihan BA pengganti sendiri');
  const bad = await env.api(rina, 'follow-up/pindah/simpan', { ba: SITI, [`ke[${A}]`]: SITI });
  const none = await env.api(rina, 'follow-up/pindah/simpan', { ba: SITI, [`ke[${A}]`]: '' });
  const deny = await env.api(ayu, 'follow-up/pindah/simpan', { ba: SITI, [`ke[${A}]`]: AYU });
  ok(!bad.ok && bad.errors[`ke[${A}]`] && !none.ok && !deny.ok && sql(`SELECT COUNT(*) FROM retail_followups WHERE ba_id = ${SITI}`) === '4',
    'Ditolak: pengganti BA nonaktif (per isian toko), tanpa pilihan, bukan Admin — tidak ada yang berubah');
  await rina.$$eval('[data-fu-handover-form] select', els => els.forEach(e => { e.value = ''; }));   // toko lain dilewati
  await rina.selectOption(`[name="ke[${A}]"]`, AYU);
  await rina.selectOption(`[name="ke[${Bs}]"]`, OTHER);
  await Promise.all([rina.waitForNavigation(), rina.click('[data-fu-handover-form] button[type=submit]')]);
  const owner = id => sql(`SELECT CONCAT_WS('|', ba_id, IFNULL(dipindah_dari, '-')) FROM retail_followups WHERE id = ${id}`);
  ok(owner(SA) === `${AYU}|${SITI}` && owner(S1) === `${OTHER}|${SITI}` && owner(S2) === `${OTHER}|${SITI}` && owner(S3) === `${SITI}|-`,
    'Follow up terbuka pindah ke BA pengganti tokonya (dipindah_dari); yang sudah batal tetap milik BA lama');
  ok(sql(`SELECT GROUP_CONCAT(CONCAT(store_id, '>', ke_ba_id, ':', jumlah, ':', oleh) ORDER BY store_id) FROM retail_followup_handovers WHERE dari_ba_id = ${SITI}`)
    === [[A, AYU, 1], [Bs, OTHER, 2]].sort((x, y) => x[0] - y[0]).map(x => `${x[0]}>${x[1]}:${x[2]}:${RINA}`).join(','),
    'Riwayat pemindahan per toko tercatat (jumlah & oleh)');
  ok(/pengganti:/.test(await text(rina, `[data-fu-plan-store="${Bs}"] [data-fu-plan-current]`))
    && await rina.inputValue(`[name="ke[${Bs}]"]`) === OTHER, 'Halaman rencana menampilkan pengganti saat ini (terpilih)');
  await rina.goto(B + '/dashboard');
  ok(!/jumlah menunggu/.test(await text(rina, 'aside a[href$="/follow-up/pantau"]')), 'Lencana hilang setelah dipindahkan');
  await ayu.goto(B + '/follow-up');
  ok(/Dipindahkan dari Siti/i.test(await text(ayu, `[data-fu-item="${SA}"] [data-fu-moved]`)), 'BA pengganti: kartu "Dipindahkan dari …"');
  await rina.goto(B + `/follow-up/pantau?bulan=${P}&toko=${Bs}`);
  ok(await rina.locator(`[data-fu-store-ba="${SITI}"] [data-fu-ba-inactive]`).count() === 1, 'Rekap: baris BA lama ditandai "BA nonaktif"');

  // ---------------------------------------------------------------- pemicu otomatis → BA pengganti
  sql(`UPDATE app_settings SET nilai = '${env.today(-1)}' WHERE kunci = 'retail_fu_terakhir'`);
  await ayu.goto(B + '/follow-up');
  ok(sql(`SELECT CONCAT_WS('|', sumber, ba_id, store_id) FROM retail_followups WHERE customer_id = ${SEKAR} AND dibuat_oleh IS NULL`)
    === `sample|${OTHER}|${Bs}`, 'Customer BA nonaktif: follow up "setelah sample" dibuat untuk BA pengganti di toko itu');

  // ---------------------------------------------------------------- aksesibilitas (HP)
  const phone = await login('rina.admin@primaderma.id', { width: 390, height: 844 });
  for (const url of [`/follow-up/pantau?bulan=${P}`, '/follow-up/pindah', `/follow-up/pindah?ba=${SITI}`]) {
    await phone.goto(B + url);
    await phone.evaluate(AXE);
    const v = await phone.evaluate(async () => (await axe.run('main', { runOnly: ['wcag2a', 'wcag2aa'] })).violations.map(x => x.id));
    ok(v.length === 0 && await phone.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1),
      `axe + tanpa geser horizontal (HP) ${url}: ` + (v.join(', ') || '0 pelanggaran'));
  }
  sql(`UPDATE users SET status_aktif = 1 WHERE id = ${SITI}`);
  ok(errors.length === 0, 'Tanpa galat JavaScript' + (errors.length ? ': ' + errors.join(' | ') : ''));
  await browser.close();
  process.exit(failures ? 1 : 0);
})().catch(e => { console.error(e); process.exit(1); });
