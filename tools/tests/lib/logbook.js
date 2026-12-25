// Pembantu uji Input LogBook — wizard 4 langkah Customer · Kulit & edukasi · Produk · Selesai (views/logbook/tambah.php,
// assets/js/logbook-tambah.js; revisi UI 25 Des 2026). Tombol Lanjut ber-aria-disabled selama ada yang kurang, jadi diklik dengan force.
const lb = module.exports = {
  /** Ketik nomor HP lalu tunggu hasil pencarian: 'found' (customer lama) | 'new' */
  async phone(p, hp) {
    await p.fill('#no_hp', hp);
    await p.waitForFunction(() => !/Mencari|Ketik nomor/.test(document.querySelector('[data-step-status]').textContent));
    return (await p.isVisible('[data-found]')) ? 'found' : 'new';
  },

  /** Wilayah: tanpa w = kecamatan pertama di kabupaten bawaan toko; w = { p, k, c } (kode) untuk kota lain */
  async area(p, w) {
    if (w) {
      if (await p.isVisible('[data-area-other]')) await p.click('[data-area-other]');
      await lb._select(p, 'provinsi_kode', w.p);
      await lb._select(p, 'kabupaten_kode', w.k);
      return lb._select(p, 'kecamatan_kode', w.c);
    }
    await p.waitForFunction(() => document.getElementById('kecamatan_kode').options.length > 1);
    return lb._select(p, 'kecamatan_kode', await p.evaluate(() => document.getElementById('kecamatan_kode').options[1].value));
  },
  async _select(p, id, value) {
    await p.waitForFunction(([id, v]) => [...document.getElementById(id).options].some(o => o.value === v), [id, value]);
    await p.evaluate(([id, v]) => {
      const s = document.getElementById(id);
      s.value = v; s.dispatchEvent(new Event('change', { bubbles: true })); if (s._cb) s._cb.refresh();
    }, [id, value]);
  },

  /** Customer baru: nama, gender, wilayah (lihat area) */
  async newCustomer(p, o = {}) {
    await p.fill('#nama_customer', o.nama || 'UJI CUSTOMER');
    await p.check(`input[name=gender][value="${o.gender || 'Perempuan'}"]`, { force: true });
    await lb.area(p, o.wil);
  },

  step: p => p.evaluate(() => +document.querySelector('[data-step-tab][aria-current=step]').dataset.stepTab),
  async next(p) {
    const from = await lb.step(p);
    await p.click('[data-step-next]', { force: true });
    await p.waitForFunction(n => +document.querySelector('[data-step-tab][aria-current=step]').dataset.stepTab !== n, from, { timeout: 3000 }).catch(() => {});
    await p.waitForFunction(() => scrollY === 0, null, { timeout: 3000 }).catch(() => {});   // pindah langkah menggulir halus ke atas
    return lb.step(p);
  },
  /** Pindah ke langkah n lewat tab (langkah sebelumnya harus lengkap) */
  async go(p, n) {
    await p.click(`[data-step-tab="${n}"]`);
    await p.waitForFunction(() => scrollY === 0, null, { timeout: 3000 }).catch(() => {});
    return lb.step(p);
  },

  /** Langkah 2: pilih topik ke-i (atau tulis materi lain bila text) */
  async topic(p, text) {
    if (typeof text === 'string') {
      if (await p.isHidden('#topik_edukasi')) await p.click('[aria-controls=lb-topic-other]');
      return p.fill('#topik_edukasi', text);
    }
    return p.click(`[data-topic] >> nth=${text || 0}`);
  },

  /** Langkah 3: tambah produk lewat lembar pilih produk. id kosong = produk pertama yang bisa dipilih. */
  async add(p, group, id, qty = 1) {
    await p.click(`[data-add-item=${group}]`);
    await p.waitForSelector('#lb-picker [data-picker-list]', { state: 'visible' });
    const row = id ? `#lb-picker [data-pick="${id}"]` : '#lb-picker [data-pick]:first-child';
    if (group === 'Tester') await p.click(`${row} [data-pick-toggle]`);
    else {
      await p.click(`${row} [data-pick-add]`);
      for (let i = 1; i < qty; i++) await p.click(`${row} [data-pick-qty="1"]`);
    }
    await p.click('#lb-picker [data-picker-done]');
    await p.waitForSelector('#lb-picker', { state: 'hidden' });
  },
  /** Pilihan produk di lembar (id) untuk satu grup, tanpa menambah apa pun */
  async options(p, group) {
    await p.click(`[data-add-item=${group}]`);
    await p.waitForSelector('#lb-picker [data-picker-list]', { state: 'visible' });
    const ids = await p.$$eval('#lb-picker [data-pick]', ls => ls.map(l => +l.dataset.pick));
    await p.click('#lb-picker [data-picker-done]');
    await p.waitForSelector('#lb-picker', { state: 'hidden' });
    return ids;
  },

  /** Simpan dari langkah 4; kembalikan JSON respons logbook/simpan */
  async save(p) {
    while (await lb.step(p) < 4) { const s = await lb.step(p); if (await lb.next(p) === s) break; }
    const [resp] = await Promise.all([p.waitForResponse(x => /logbook\/simpan/.test(x.url())), p.click('[data-step-save]')]);
    return resp.json();
  },

  /**
   * Isi lengkap sampai langkah 4 (belum disimpan). o = { hp, nama, gender, wil, topic, items: [{ g, id, qty }] }
   * Tanpa items: satu tester pertama.
   */
  async fill(p, o = {}) {
    if (await lb.phone(p, o.hp || '0812' + String(Date.now()).slice(-8)) === 'new') await lb.newCustomer(p, o);
    await lb.next(p);
    await lb.topic(p, o.topic);
    await lb.next(p);
    for (const it of (o.items || [{ g: 'Tester' }])) await lb.add(p, it.g, it.id, it.qty);
    return lb.next(p);
  },
};
