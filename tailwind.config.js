/** @type {import('tailwindcss').Config} */

// Sistem desain Primaderma — dokumentasi lengkap: design-system/primaderma/MASTER.md
// Skala diturunkan di OKLCH dengan hue tetap dari 4 warna brand (★ = warna asli).
// Warna 50–200 hanya untuk LATAR; teks selalu memakai `ink`. Kontras sudah diverifikasi (WCAG AA).
module.exports = {
	content: [
		'./application/views/**/*.php',
		'./application/helpers/**/*.php',
		'./application/controllers/**/*.php',
		'./application/models/**/*.php',
		'./application/core/**/*.php',
		'./assets/js/**/*.js',
	],
	theme: {
		extend: {
			colors: {
				'brand-pink': {
					50: '#FFF4F3', 100: '#FFE8E8', 200: '#FFD6D5', 300: '#FFBEBD', 400: '#FF9D9D', // ★ 400
					500: '#E17274', 600: '#BF4B51', 700: '#9A3038', 800: '#7A1623', 900: '#5B0112',
				},
				'brand-peach': {
					25: '#FFFBF9', 50: '#FFF4F0', 100: '#FFEAE0', 200: '#FFD8C6', 300: '#FFC5AA', 400: '#E9A586', // ★ 300 · 25 = 50 pada 40% di atas putih (baris tabel bertanda, padat agar kolom menempel tidak tembus)
					500: '#C5876A', 600: '#A56546', 700: '#83492D', 800: '#663217', 900: '#4D1E02',
				},
				'brand-cream': {
					50: '#F4FCDA', 100: '#EEF8CD', 200: '#DDE8B4', 300: '#CCD8A5', 400: '#B3BE8E', // ★ 100
					500: '#949E72', 600: '#737D4E', 700: '#576034', 800: '#3F471E', 900: '#2B320A',
				},
				'brand-mint': {
					50: '#E4FFEF', 100: '#D2FAE3', 200: '#BBF1D2', 300: '#A0E3BD', 400: '#89C8A5', // ★ 200
					500: '#6DA787', 600: '#468766', 700: '#2C694B', 800: '#124E34', 900: '#003821',
				},
				// Aksen utama = brand-pink-700 (mawar tua): teks putih 7,4:1, ring fokus vs putih 7,4:1
				accent: { DEFAULT: '#9A3038', strong: '#7A1623', soft: '#FFE8E8' },
				// Netral nyaris abu murni dengan sedikit rona pink brand (bukan krem/beige) — palet brand terlalu terang untuk teks & garis
				ink: {
					900: '#1F1B1D', // teks utama (17:1 di putih)
					700: '#433C3F', // teks sekunder
					600: '#5A5357', // teks muted — batas minimum untuk teks (≥ 5,6:1 di semua tint)
					500: '#716A6E', // ikon & placeholder saja (5,3:1 di putih)
				},
				line: {
					100: '#F1EFF0', // latar netral sekunder (tab, chip, avatar)
					200: '#E5E1E3', // pemisah dekoratif
					300: '#D3CDD0', // border kartu & tabel
					500: '#8A8286', // border input & kontrol (3,7:1 — WCAG 1.4.11)
				},
				paper: '#F7F6F6', // latar halaman
				// Grafik: seri tervalidasi (dataviz validate_palette: semua PASS), teks sumbu memakai token teks
				viz: {
					series: '#BF4B51',
					grid:   '#E5E1E3',
					axis:   '#D3CDD0',
					muted:  '#5A5357',
				},
			},
			fontFamily: {
				// Satu keluarga saja. Serif display (Fraunces) dibuang Okt 2026: pasangan serif + krem + terakota terbaca seperti templat AI
				sans: ['"Plus Jakarta Sans Variable"', '"Plus Jakarta Sans"', 'system-ui', '-apple-system', '"Segoe UI"', 'Roboto', 'sans-serif'],
			},
		},
	},
	// mouse: berlaku hanya untuk perangkat ber-mouse/trackpad. Ukuran ringkas desktop (lg:/xl:) ditulis mouse:lg:… supaya
	// tablet layar sentuh (BA & TL, tablet-first) tetap mendapat target sentuh 44 px walau lebarnya ≥ 1024 px.
	plugins: [function ({ addVariant }) { addVariant('mouse', '@media (hover: hover) and (pointer: fine)'); }],
};
