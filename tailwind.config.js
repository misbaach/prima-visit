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
					50: '#FFF4F0', 100: '#FFEAE0', 200: '#FFD8C6', 300: '#FFC5AA', 400: '#E9A586', // ★ 300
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
				// Netral hangat — palet brand terlalu terang untuk teks & garis
				ink: {
					900: '#2B211E', // teks utama (14,7:1 di paper)
					700: '#4A3F3A', // teks sekunder
					600: '#5F5450', // teks muted — batas minimum untuk teks
					500: '#766A65', // ikon & placeholder saja (5,2:1 di putih)
				},
				line: {
					100: '#F2ECE7', // latar netral sekunder (tab, chip)
					200: '#E7DED8', // pemisah dekoratif
					300: '#D5CAC3', // border kartu & tabel
					500: '#8C807A', // border input & kontrol (3,8:1 — WCAG 1.4.11)
				},
				paper: '#FAF7F4', // latar halaman
				// Grafik: seri tervalidasi (dataviz validate_palette: semua PASS), teks sumbu memakai token teks
				viz: {
					series: '#BF4B51',
					grid:   '#E7DED8',
					axis:   '#D5CAC3',
					muted:  '#5F5450',
				},
			},
			fontFamily: {
				sans: ['"Plus Jakarta Sans Variable"', '"Plus Jakarta Sans"', 'system-ui', '-apple-system', '"Segoe UI"', 'Roboto', 'sans-serif'],
				display: ['"Fraunces Variable"', 'Fraunces', 'Georgia', '"Times New Roman"', 'serif'],
			},
		},
	},
	plugins: [],
};
