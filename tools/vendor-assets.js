// Salin library browser dari node_modules ke assets/vendor/ (server tidak menjalankan npm): npm run vendor
// .mjs disalin sebagai .js agar disajikan dengan MIME JavaScript oleh nginx/.htaccess yang hanya mengizinkan ekstensi aset tertentu.
const fs = require('fs');
const path = require('path');

const ROOT = path.resolve(__dirname, '..');
const FILES = [
  ['pdfjs-dist/build/pdf.min.mjs', 'pdfjs/pdf.min.js'],
  ['pdfjs-dist/build/pdf.worker.min.mjs', 'pdfjs/pdf.worker.min.js'],
  ['pdfjs-dist/LICENSE', 'pdfjs/LICENSE.txt'],
  ['tesseract.js/dist/tesseract.min.js', 'tesseract/tesseract.min.js'],
  ['tesseract.js/dist/worker.min.js', 'tesseract/worker.min.js'],
  ['tesseract.js/LICENSE.md', 'tesseract/LICENSE.txt'],
  ['tesseract.js-core/tesseract-core-simd-lstm.wasm.js', 'tesseract/core/tesseract-core-simd-lstm.wasm.js'],
  ['@tesseract.js-data/eng/4.0.0_best_int/eng.traineddata.gz', 'tesseract/lang/eng.traineddata.gz'],
];

for (const [from, to] of FILES) {
  const src = path.join(ROOT, 'node_modules', from), dst = path.join(ROOT, 'assets', 'vendor', to);
  fs.mkdirSync(path.dirname(dst), { recursive: true });
  fs.copyFileSync(src, dst);
  console.log(`${to}  (${(fs.statSync(dst).size / 1024).toFixed(0)} KB)`);
}
