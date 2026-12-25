const env = require('../lib/env');
const wz = require('../lib/logbook');
const fs = require('fs');
const B = env.BASE + '/index.php';
const AXE = env.axe();
const sql = env.sql;
let failures = 0;
const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) failures++; };

(async () => {
  const browser = await env.launch();
  const errors = [];
  async function login(email, vp) {
    const p = await (await browser.newContext({ viewport: vp || { width: 1366, height: 900 } })).newPage();
    p.on('pageerror', e => errors.push(email + ': ' + e.message));
    await p.goto(B + '/login'); await p.fill('#email', email); await p.fill('#password', 'Primaderma123');
    await p.click('button[type=submit]'); await p.waitForURL(/dashboard/);
    return p;
  }
  const api = env.api;
  const axe = async p => { await p.evaluate(AXE); return p.evaluate(async () => (await axe.run(document, { runOnly: { type: 'tag', values: ['wcag2a', 'wcag2aa'] } })).violations.map(x => x.id + ' ' + x.nodes[0].target.join(' '))); };

  const jatim = sql("SELECT GROUP_CONCAT(id ORDER BY id) FROM cities WHERE provinsi_kode='35'");
  ok(jatim === '1,2,4' && sql('SELECT IFNULL(provinsi_kode,"-") FROM cities WHERE id=3') === '32', 'Data: Kediri, Jombang, Surabaya = Jawa Timur; Bandung = Jawa Barat');
  ok(sql("SELECT COUNT(*) FROM roles WHERE kode='admin_wilayah'") === '0' && sql("SELECT COUNT(*) FROM permissions WHERE kode_fitur='permohonan.approve_aw'") === '0', 'Role & izin Admin Wilayah sudah tidak ada (migrasi 045)');
  let x;

  const rina = await login('rina.admin@primaderma.id');
  await rina.goto(B + '/pengguna');
  await rina.click('[data-modal-open="#user-modal"]:not([data-fill])');
  ok(await rina.locator('#u-role option[value="admin_wilayah"]').count() === 0 && await rina.locator('#u-provinsi').count() === 0, 'Form pengguna: tanpa role Admin Wilayah & tanpa kolom Provinsi');
  await rina.selectOption('#u-role', 'ba');
  ok(await rina.isVisible('[data-kota-multi]') && !(await rina.isVisible('#u-kota')), 'Role BA → kotak centang kota (boleh lebih dari satu, migrasi 065)');
  x = await api(rina, 'pengguna/simpan', { nama_lengkap: 'AW Uji', email: 'aw.uji@primaderma.id', role: 'admin_wilayah', provinsi_kode: '35', password: 'Rahasia123', status_aktif: 1 });
  ok(!x.ok && x.errors && x.errors.role, 'Membuat akun role admin_wilayah ditolak');
  x = await api(rina, 'master/simpan/kota', { nama_kota: 'Malang', kode_kota: 'MLG' });
  ok(!x.ok && x.errors && x.errors.provinsi_kode, 'Tambah kota tanpa provinsi ditolak');
  x = await api(rina, 'master/simpan/kota', { nama_kota: 'Malang', kode_kota: 'MLG', provinsi_kode: '35' });
  ok(x.ok, 'Tambah kota Malang (Jawa Timur)');
  await rina.goto(B + '/master/kota');
  ok(/Provinsi/.test(await rina.textContent('main thead')) && (await rina.textContent('main tbody')).includes('Jawa Barat'), 'Data Master Kota: kolom Provinsi');

  const cust = sql("SELECT c.id, c.no_hp, c.tipe_kulit FROM customers c JOIN logbooks l ON l.customer_id=c.id WHERE c.no_hp REGEXP '^08[0-9]{8,11}$' AND c.tipe_kulit IS NOT NULL AND c.kebutuhan_kulit IS NOT NULL GROUP BY c.id HAVING COUNT(*) > 5 ORDER BY COUNT(*) DESC LIMIT 1").split('\t');
  const lastNeed = sql(`SELECT COALESCE(SUBSTRING_INDEX(l.kebutuhan_kulit, ',', 1), l.kebutuhan_lain) FROM logbooks l JOIN visits v ON v.id=l.visit_id WHERE l.customer_id=${cust[0]} AND (l.kebutuhan_kulit IS NOT NULL OR l.kebutuhan_lain IS NOT NULL) ORDER BY v.tanggal DESC, l.id DESC LIMIT 1`);
  const ayu = await login('ayu.ba@primaderma.id');
  await ayu.goto(B + '/logbook/tambah');
  await wz.phone(ayu, cust[1]);
  await ayu.waitForTimeout(800);
  const f = await ayu.evaluate(() => ({ tipe: (document.querySelector('[name=tipe_kulit]:checked') || {}).value, needs: document.querySelectorAll('[name="kebutuhan[]"]:checked').length, hint: document.querySelector('[data-need-last]').textContent, hintOn: !document.querySelector('[data-need-last]').classList.contains('hidden') }));
  ok(f.tipe === cust[2], `Tipe kulit terisi otomatis (${cust[2]})`);
  ok(f.needs === 0, 'Kebutuhan kulit TIDAK diisi otomatis (semua kosong)');
  ok(f.hintOn && f.hint.includes(lastNeed) && /tanyakan lagi/.test(f.hint), `Kebutuhan terakhir ditampilkan sebagai referensi di bawah label ("${f.hint.slice(0, 50)}…")`);
  ok(/^Terakhir \d+ \w+ di .+ · edukasi "/.test(await ayu.textContent('[data-found-last]')), 'Kartu customer lama: kunjungan terakhir (tanggal, toko, edukasi)');
  const custNeed = sql(`SELECT IFNULL(kebutuhan_kulit,'-') FROM customers WHERE id=${cust[0]}`);
  const sample = sql("SELECT id FROM products WHERE jenis='Sample' AND status_aktif=1 LIMIT 1");
  const w = sql(`SELECT CONCAT(k.provinsi_kode,'|',k.kode,'|',c.kecamatan_kode) FROM customers c JOIN wil_kecamatan kc ON kc.kode=c.kecamatan_kode JOIN wil_kabupaten k ON k.kode=kc.kabupaten_kode WHERE c.id=${cust[0]}`).split('|');
  const base = { store_id: env.lastStore(10), no_hp: cust[1], nama_customer: 'Uji Kebutuhan', gender: 'Perempuan', tipe_kulit: cust[2], provinsi_kode: w[0], kabupaten_kode: w[1], kecamatan_kode: w[2],
    jam_kunjungan: '11:00', topik_edukasi: 'Uji kebutuhan kulit', 'items[0][produk_id]': sample, 'items[0][jenis_item]': 'Sample', 'items[0][jumlah]': 2 };
  x = await api(ayu, 'logbook/simpan', base);
  ok(x.ok && sql(`SELECT IFNULL(kebutuhan_kulit,'NULL') FROM logbooks WHERE id=${x.id}`) === 'NULL' && sql(`SELECT IFNULL(kebutuhan_kulit,'-') FROM customers WHERE id=${cust[0]}`) === custNeed,
    'Simpan tanpa kebutuhan: LogBook ini kosong, profil customer tetap menyimpan kebutuhan terakhir');
  x = await api(ayu, 'logbook/simpan', Object.assign({}, base, { 'kebutuhan[0]': 'Jerawat', 'kebutuhan[1]': 'Kulit kusam' }));
  ok(x.ok && sql(`SELECT kebutuhan_kulit FROM logbooks WHERE id=${x.id}`) === 'Jerawat,Kulit kusam' && sql(`SELECT kebutuhan_kulit FROM customers WHERE id=${cust[0]}`) === 'Jerawat,Kulit kusam',
    'Simpan dengan kebutuhan: tercatat di LogBook kunjungan ini & menjadi kebutuhan terakhir customer');

  await ayu.goto(B + '/logbook/tambah');
  await wz.phone(ayu, cust[1]);
  await ayu.waitForTimeout(600);
  await ayu.click('[data-show-history]');   // "Lihat riwayat" membuka lembar riwayat
  await ayu.waitForSelector('#lb-history [data-cust-history]');
  const vis = () => ayu.$$eval('[data-h-visit]', ls => ls.filter(l => !l.classList.contains('hidden')).length);
  ok(await vis() === 3 && /Tampilkan 2 kunjungan lagi/.test(await ayu.textContent('[data-h-toggle]')), 'Ringkas: 3 kunjungan terbaru terlihat, sisanya lewat "Tampilkan 2 kunjungan lagi"');
  await ayu.click('[data-h-toggle]');
  ok(await vis() === 5 && await ayu.getAttribute('[data-h-toggle]', 'aria-expanded') === 'true', 'Tombol membuka 5 kunjungan (aria-expanded)');
  const first = await ayu.textContent('[data-h-visit]');
  ok(/Butuh: Jerawat, Kulit kusam/.test(first) && /Sample:/.test(first) && /tidak beli/.test(first), 'Kunjungan teratas jelas: jenis produk per baris (Beli/Sample/Tester), kebutuhan saat itu, "tidak beli" bila tanpa pembelian');
  ok(await ayu.locator('[data-h-visit] .bg-brand-cream-500').count() >= 1, 'Penanda warna jenis sama dengan label jenis di aplikasi (Sample = krem)');
  const prof = await ayu.textContent('[data-h-profil]');
  ok(prof.includes('Tipe kulit: ' + cust[2]) && /Kebutuhan terakhir \(\d+ \w+\): Jerawat, Kulit kusam/.test(prof), 'Blok profil: tipe kulit + kebutuhan terakhir beserta tanggalnya');
  ok(await ayu.locator('[data-h-fav] li').count() <= 3, '"Sering dibeli" maks. 3 produk');
  ok(/kunjungan/.test(await ayu.textContent('[data-cust-history] dl')) && /total belanja/.test(await ayu.textContent('[data-cust-history] dl')), 'Angka utama satu baris: kunjungan · total belanja · terakhir datang');
  let v = await axe(ayu);
  ok(v.length === 0, 'axe (LogBook + riwayat baru): 0 pelanggaran' + (v.length ? ' — ' + v.join(', ') : ''));

  const store = env.lastStore(10);
  sql(`DELETE FROM tester_conditions WHERE store_id=${store} AND produk_id IN (SELECT id FROM (SELECT p.id FROM products p WHERE p.jenis='Tester' AND p.status_aktif=1 ORDER BY p.id LIMIT 2) t)`);
  const ayuM = await login('ayu.ba@primaderma.id', { width: 390, height: 844 });
  await ayuM.goto(B + '/dashboard');
  const order = await ayuM.$$eval('[data-stok-group]', g => g.map(x => x.dataset.stokGroup).join(','));
  ok(order === 'Tester,Jual,Sample', 'Urutan: "Kondisi tester" (tugas BA) dulu, lalu "Stok produk jual" & "Stok sample" (informasi)');
  const total = +sql("SELECT COUNT(*) FROM products WHERE jenis='Tester' AND status_aktif=1");
  const checked = +sql(`SELECT COUNT(*) FROM tester_conditions tc JOIN products p ON p.id=tc.produk_id WHERE tc.store_id=${store} AND p.status_aktif=1 AND p.jenis='Tester'`);
  ok((await ayuM.textContent('[data-tester-progress]')).replace(/\s+/g, ' ').trim() === `Sudah dicek ${checked} dari ${total}`, `Progres jelas: "Sudah dicek ${checked} dari ${total}"`);
  const pills = (await ayuM.textContent('[data-tester-counts]')).replace(/\s+/g, ' ');
  const m = pills.match(/Baik (\d+) Kurang baik (\d+) Belum dicek (\d+)/);
  ok(m && +m[1] + +m[2] + +m[3] === total && +m[3] === total - checked, `Jumlah per kondisi: ${pills.trim()}`);
  ok(/Cek \d+ tester yang belum dicek/.test(await ayuM.textContent('[data-cek-tester]')), 'Tombol utama: "Cek N tester yang belum dicek"');
  await ayuM.click('[data-cek-tester]');
  await ayuM.waitForURL(/stok/);
  const st = await ayuM.evaluate(() => ({ jenis: document.querySelector('[data-filter-jenis][aria-pressed=true]').dataset.filterJenis,
    rows: [...document.querySelectorAll('[data-stock-group="belum"] [data-row]:not(.hidden)')].map(r => r.dataset.fStatus),
    label: document.querySelector('[data-stock-group="belum"] [data-group-label]').textContent }));   // revisi UI 25 Des 2026: kelompok "Belum dicek"
  ok(st.jenis === 'Tester' && st.label === 'Belum dicek' && st.rows.length === total - checked && st.rows.every(s => s === 'Belum dicek'), 'Tombol membuka Stok Toko langsung pada tester yang belum dicek');
  await ayuM.goto(B + '/dashboard');
  const bad = await ayuM.$$eval('[data-stok-group=Tester] [data-stok-item]', li => li.map(x => x.querySelectorAll('.bg-brand-peach-100').length));
  ok(bad.length <= 3 && bad.every(n => n >= 1), 'Tester bermasalah: masalah tampil sebagai label terpisah (bukan kalimat panjang)');
  const jp = (await ayuM.textContent('[data-jual-counts]')).replace(/\s+/g, ' ');
  const mj = jp.match(/Aman (\d+) Menipis (\d+) Habis (\d+)/);
  ok(mj && +mj[2] === +sql(`SELECT COUNT(*) FROM store_stocks ss JOIN products p ON p.id=ss.produk_id WHERE ss.store_id=${store} AND p.jenis='Jual' AND p.status_aktif=1 AND ss.stok > 0 AND ss.stok <= p.batas_stok_minimum`), `Stok produk jual: ringkasan ${jp.trim()}`);
  ok(/Stok diisi Admin\./.test(await ayuM.textContent('[data-stok-group=Jual]')), 'Bagian produk jual menjelaskan siapa yang mengisi stok');
  v = await axe(ayuM);
  ok(v.length === 0, 'axe (dashboard BA): 0 pelanggaran' + (v.length ? ' — ' + v.join(', ') : ''));

  console.log('\nJS errors: ' + (errors.length ? errors.join('\n') : 'none'));
  if (errors.length) failures++;
  console.log(failures ? failures + ' FAILED' : 'ALL PASSED');
  await browser.close();
  process.exit(failures ? 1 : 0);
})().catch(e => { console.error(e); process.exit(2); });
