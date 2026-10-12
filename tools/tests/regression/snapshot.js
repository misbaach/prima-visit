// Snapshot regresi: login tiap role, jelajahi semua tautan internal (GET), simpan HTML/JSON yang dinormalisasi.
//   node snapshot.js save <nama>              → tools/tests/.out/snapshots/<nama>/
//   node snapshot.js diff <lama> <baru> [--ignore-scripts]
// --ignore-scripts mengabaikan <script> dan atribut perilaku JS (untuk perubahan yang hanya memindah JavaScript).
// Data demo bergantung pada tanggal hari ini: buat & bandingkan snapshot pada hari yang sama.
const { request } = require('playwright-core');
const fs = require('fs');
const env = require('../lib/env');

const SKIP = /(logout|as_role|export|\/pdf\/|\.xlsx|\/hapus|\/batal|libur_hapus|checkin|checkout|kirim_email|#)/;
const MAX_PER_PATH = 4, MAX_PAGES = 260;
const ACCOUNTS = ['rina.admin', 'fajar.aw', 'sinta.mr', 'bayu.tl', 'ayu.ba', 'putri.ba'];
const EXTRA = ['logbook/cari_customer?hp=081234567801', 'logbook/cari_customer?hp=081211002200', 'logbook/cari_customer?hp=%2B62875-2099-4657', 'logbook/cari_customer?hp=0812', 'wilayah/kabupaten/35', 'wilayah/kecamatan/35.71',
  'akun', 'akun/password', 'akun/tanda_tangan', 'halaman/tidak_ditemukan', 'tidak/ada', 'permohonan/buat', 'logbook/tambah'];
const dir = name => env.out('snapshots/' + name);

/** Bagian yang berubah tiap request (token, versi aset, jam seed demo) diseragamkan */
function normalize(body) {
  return body
    .replace(/\/index\.php(?=[/"'?#]|$)/g, '')
    .replace(/(name="csrf_token" value=")[^"]+"/g, '$1"')
    .replace(/("csrf_token":")[^"]+"/g, '$1"')
    .replace(/(content=")[a-f0-9]{32}(")/g, '$1$2')
    .replace(/(data-csrf=")[^"]+"/g, '$1"')
    .replace(/(\?v=)[0-9a-z]+/g, '$1')
    .replace(/(Diperbarui [^<]*?, )\d{2}:\d{2}/g, '$1HH:MM')
    .replace(/\r\n/g, '\n');
}

function withoutScripts(body) {
  return body.replace(/<script[\s\S]*?<\/script>/g, '')
    .replace(/\s(on[a-z]+|data-navigate|data-noun)="[^"]*"/g, '')
    .replace(/\sdata-(autosubmit|toast-title|password-toggle)(?=[\s>])/g, '')
    .replace(/\s+/g, ' ');
}

async function crawl(account, out) {
  const B = env.BASE + '/index.php';
  const c = await request.newContext();
  const html = await (await c.get(B + '/login')).text();
  const token = html.match(/name="csrf_token" value="([^"]+)"/)[1];
  await c.post(B + '/login', { form: { email: account + '@primaderma.id', password: 'Primaderma123', csrf_token: token } });
  const seen = new Set(), perPath = {}, queue = ['dashboard', ...EXTRA];
  let n = 0;
  while (queue.length && n < MAX_PAGES) {
    const u = queue.shift();
    if (seen.has(u)) continue;
    seen.add(u);
    const p = u.split('?')[0];
    perPath[p] = (perPath[p] || 0) + 1;
    if (perPath[p] > MAX_PER_PATH) continue;
    const r = await c.get(B + '/' + u, { maxRedirects: 0, timeout: 60000 });
    const type = r.headers()['content-type'] || '';
    const body = normalize(r.status() >= 300 && r.status() < 400 ? 'REDIRECT ' + (r.headers()['location'] || '') : await r.text());
    fs.writeFileSync(out + '/' + account + '__' + u.replace(/[^a-z0-9]+/gi, '_').slice(0, 120) + '.txt', r.status() + ' ' + type.split(';')[0] + '\n' + body);
    n++;
    if (!type.includes('html')) continue;
    for (const m of body.matchAll(/href="(?:https?:\/\/127\.0\.0\.1:\d+)?\/([^"]*)"/g)) {
      const link = m[1].replace(/&amp;/g, '&');
      if (link && !link.startsWith('assets/') && !SKIP.test(link) && !seen.has(link)) queue.push(link);
    }
  }
  await c.dispose();
  return n;
}

function diff(a, b, ignoreScripts) {
  const read = f => { const s = fs.readFileSync(f, 'utf8'); return ignoreScripts ? withoutScripts(s) : s; };
  const fa = fs.readdirSync(dir(a)), fb = new Set(fs.readdirSync(dir(b)));
  const problems = [];
  let same = 0;
  for (const f of fa) {
    if (!fb.has(f)) problems.push('HILANG ' + f);
    else if (read(dir(a) + '/' + f) === read(dir(b) + '/' + f)) same++;
    else problems.push('BEDA   ' + f);
  }
  for (const f of fb) if (!fa.includes(f)) problems.push('BARU   ' + f);
  console.log(`${same} halaman sama, ${problems.length} beda`);
  problems.forEach(p => console.log('  ' + p));
  return problems.length ? 1 : 0;
}

(async () => {
  const [mode, a, b] = process.argv.slice(2);
  if (mode === 'diff') process.exit(diff(a, b, process.argv.includes('--ignore-scripts')));
  if (mode !== 'save' || !a) { console.error('Pemakaian: snapshot.js save <nama> | diff <lama> <baru> [--ignore-scripts]'); process.exit(2); }
  fs.rmSync(dir(a), { recursive: true, force: true });
  fs.mkdirSync(dir(a), { recursive: true });
  for (const account of ACCOUNTS) console.log(account, await crawl(account, dir(a)), 'halaman');
})().catch(e => { console.error(e); process.exit(2); });
