#!/usr/bin/env bash
# Uji otomatis Prima Field — satu pintu masuk. Jalankan dari Git Bash di folder aplikasi:
#
#   bash tools/tests/run.sh e2e [suite ...]    uji E2E (semua suite, atau yang disebut: smoke security ...)
#   bash tools/tests/run.sh baseline           simpan snapshot halaman + ekspor Excel SEBELUM mengubah kode
#   bash tools/tests/run.sh compare [--ignore-scripts]
#                                              bandingkan kondisi sekarang dengan baseline (hari yang sama)
#   bash tools/tests/run.sh js                 cek error JS & pelanggaran CSP di browser
#   bash tools/tests/run.sh audit              E2E sambil merekam log MySQL → cari UPDATE/DELETE tanpa WHERE
#   bash tools/tests/run.sh methods            cek konvensi: method ≤ 15 baris, baris ≤ 140 karakter (lihat regression/method-stats.php)
#   bash tools/tests/run.sh unit               unit test PHP murni tanpa database (tools/tests/unit/*.php)
#   bash tools/tests/run.sh ui-audit           audit UI semua halaman × peran × ukuran layar (±8 menit) → tools/tests/.out/ui-audit.json
#   bash tools/tests/run.sh perf               ukur kecepatan semua halaman per role (server uji) → tools/tests/perf/hasil/
#   bash tools/tests/run.sh all                methods + unit + e2e + js (+ compare bila baseline ada)
#   bash tools/tests/run.sh serve              nyalakan server uji + data demo baru untuk dicoba manual (Ctrl+C)
#   bash tools/tests/run.sh clean              hapus database uji, hasil uji, dan berkas tanda tangan uji
#
# Hanya memakai database berakhiran _test (default offline_primaderma_test) dan folder data sendiri
# (tools/tests/.storage) — database & tanda tangan aplikasi yang dipakai tidak pernah disentuh.
# Pengaturan lewat environment variable: lihat tools/tests/README.md.
set -uo pipefail

TESTS="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
ROOT="$(cd "$TESTS/../.." && pwd)"
LARAGON="${LARAGON_DIR:-/c/laragon}"
DB="${PF_TEST_DB:-offline_primaderma_test}"
DB_USER="${PF_TEST_DB_USER:-root}"
DB_PASS="${PF_TEST_DB_PASS:-}"
PORT="${PF_TEST_PORT:-8099}"            # server mode production (tools/router.php)
PORT_PLAIN="${PF_TEST_PORT_PLAIN:-8098}" # server tanpa router, seperti Laragon
STORAGE="$TESTS/.storage"
OUT="$TESTS/.out"
SUITE_TIMEOUT="${PF_TEST_TIMEOUT:-300}"
# PF_EMAIL_LOCAL: pengaturan SMTP uji di folder uji — server uji tidak pernah membaca application/config/email.local.php (akun sungguhan)
export PF_TEST_DB="$DB" PF_TEST_DB_USER="$DB_USER" PF_TEST_DB_PASS="$DB_PASS" PF_STORAGE_DIR="$STORAGE" PF_EMAIL_LOCAL="$STORAGE/email.local.php"
# PF_EXPORT_STRICT: ekspor gagal bila jumlah kolom suatu baris tidak sama dengan judulnya (Exporter::_check_columns, F10)
export PF_EXPORT_STRICT=1
# PF_UFI_API_BASE: API data pabrik dibaca dari berkas tiruan (fixtures/ufi/<endpoint>.json) — uji tidak pernah memanggil API sungguhan
export PF_UFI_API_BASE="file://$(cd "$TESTS/fixtures/ufi" && pwd -W)/"
# PF_MARKVU_FOTO_BASE: foto Mark-Vu diunduh dari gambar tiruan (fixtures/markvu/foto/<nama berkas>) — uji tidak pernah memanggil
# server foto vendor
export PF_MARKVU_FOTO_BASE="file://$(cd "$TESTS/fixtures/markvu/foto" && pwd -W)/"
# Jubelio: akun dibaca dari berkas yang tidak ada (tidak pernah jubelio.local.php sungguhan) & API dari berkas tiruan yang ditulis
# suite e2e (tools/tests/.storage/jubelio/<path>.json) — uji tidak pernah memanggil Jubelio
mkdir -p "$STORAGE/jubelio"
export PF_JUBELIO_LOCAL="$STORAGE/jubelio.local.php" PF_JUBELIO_BASE="file://$(cd "$STORAGE/jubelio" && pwd -W)/"
export PF_TEST_URL="http://127.0.0.1:$PORT" PF_TEST_URL_PLAIN="http://127.0.0.1:$PORT_PLAIN"

die() { echo "GAGAL: $*" >&2; exit 2; }
first_bin() { ls -d $1 2>/dev/null | sort -r | head -1; }

PHP="${PHP_BIN:-$(first_bin "$LARAGON/bin/php/php-8.1*/php.exe")}"
MYSQL="${MYSQL_BIN:-$(first_bin "$LARAGON/bin/mysql/mysql-8*/bin/mysql.exe")}"
[[ "$DB" == *_test ]] || die "PF_TEST_DB harus berakhiran _test (sekarang: $DB)"
[[ -x "$PHP" ]] || die "PHP 8.1 tidak ditemukan — atur PHP_BIN"
[[ -x "$MYSQL" ]] || die "klien mysql tidak ditemukan — atur MYSQL_BIN"
[[ -d "$ROOT/node_modules/playwright-core" ]] || die "jalankan dulu: npm install"
export PHP_BIN="$PHP" MYSQL_BIN="$MYSQL"

sql() { MYSQL_PWD="$DB_PASS" "$MYSQL" -u"$DB_USER" -h127.0.0.1 -N -e "$1"; }

# ---------------------------------------------------------------- database & server uji

prepare_db() {
	sql "CREATE DATABASE IF NOT EXISTS \`$DB\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci" || die "tidak bisa membuat database $DB"
}

# Skema + data demo baru; folder tanda tangan & outbox uji ikut dikosongkan
migrate_fresh() {
	rm -rf "$STORAGE/uploads" "$STORAGE/cache"
	(cd "$ROOT" && DB_NAME="$DB" DB_USER="$DB_USER" DB_PASS="$DB_PASS" DB_HOST=127.0.0.1 "$PHP" index.php migrate fresh > "$OUT/migrate.log" 2>&1) \
		|| die "migrate fresh gagal — lihat $OUT/migrate.log"
}

port_busy() { netstat -ano 2>/dev/null | grep -q "127.0.0.1:$1 .*LISTENING"; }

start_server() { # $1 port, $2 = router | plain
	port_busy "$1" && die "port $1 sudah dipakai program lain — hentikan dulu atau atur PF_TEST_PORT"
	local extra=() demo=""
	[[ "$2" == router ]] && extra=(tools/router.php) && demo=1
	# PF_APP_HOSTS: server uji berjalan sebagai production, jadi host-nya harus terdaftar seperti domain di server sungguhan
	(cd "$ROOT" && DB_NAME="$DB" DB_USER="$DB_USER" DB_PASS="$DB_PASS" DB_HOST=127.0.0.1 PF_IZINKAN_SANDI_DEMO="$demo" PF_APP_HOSTS=127.0.0.1 \
		exec "$PHP" -S "127.0.0.1:$1" -t . "${extra[@]}" > "$OUT/server-$1.log" 2>&1) &
	for _ in $(seq 50); do curl -s -o /dev/null "http://127.0.0.1:$1/login" && return 0; sleep 0.2; done
	die "server uji port $1 tidak menyala — lihat $OUT/server-$1.log"
}

stop_servers() {
	for port in "$PORT" "$PORT_PLAIN"; do
		local pid
		pid=$(netstat -ano 2>/dev/null | grep "127.0.0.1:$port .*LISTENING" | awk '{print $NF}' | head -1)
		[[ -n "$pid" ]] && taskkill //PID "$pid" //F > /dev/null 2>&1
	done
}

setup() {
	mkdir -p "$OUT/logs" "$STORAGE"
	prepare_db
	migrate_fresh
	start_server "$PORT" router
	start_server "$PORT_PLAIN" plain
	trap stop_servers EXIT
}

# ---------------------------------------------------------------- perintah

run_e2e() {
	local suites=("$@") total_pass=0 total_fail=0 failed=()
	[[ ${#suites[@]} -eq 0 ]] && suites=($(ls "$TESTS/e2e" | sed 's/\.js$//'))
	for s in "${suites[@]}"; do
		[[ -f "$TESTS/e2e/$s.js" ]] || die "suite tidak ada: $s (lihat tools/tests/e2e/)"
		migrate_fresh
		local log="$OUT/logs/$s.log"
		timeout "$SUITE_TIMEOUT" node "$TESTS/e2e/$s.js" > "$log" 2>&1
		local code=$? pass fail
		pass=$(grep -c '^PASS' "$log"); fail=$(grep -c '^FAIL' "$log")
		total_pass=$((total_pass + pass)); total_fail=$((total_fail + fail))
		if [[ $code -eq 0 && $fail -eq 0 ]]; then
			printf "  ok    %-32s %3d cek\n" "$s" "$pass"
		else
			failed+=("$s")
			printf "  GAGAL %-32s %3d lulus, %d gagal (kode %d) — %s\n" "$s" "$pass" "$fail" "$code" "$log"
			grep -v '^PASS' "$log" | grep -v '^\s*$' | head -8 | sed 's/^/          /'
		fi
	done
	echo "E2E: $total_pass cek lulus, $total_fail gagal, ${#failed[@]} suite bermasalah"
	[[ ${#failed[@]} -eq 0 ]]
}

save_state() { # $1 nama
	node "$TESTS/regression/snapshot.js" save "$1" > "$OUT/logs/snapshot-$1.log" 2>&1 || die "snapshot gagal — lihat $OUT/logs/snapshot-$1.log"
	node "$TESTS/regression/exports.js" "$1" > "$OUT/logs/exports-$1.log" 2>&1 || die "ekspor gagal — lihat $OUT/logs/exports-$1.log"
	echo "  snapshot & ekspor '$1' tersimpan di $OUT"
}

run_compare() {
	[[ -d "$OUT/snapshots/baseline" ]] || die "belum ada baseline — jalankan dulu: run.sh baseline (sebelum mengubah kode)"
	save_state current
	local code=0
	node "$TESTS/regression/snapshot.js" diff baseline current "$@" || code=1
	"$PHP" "$TESTS/regression/compare-xlsx.php" "$OUT/exports/baseline" "$OUT/exports/current" || code=1
	return $code
}

run_audit() {
	local log="$OUT/mysql-general.log"
	rm -f "$log"
	sql "SET GLOBAL general_log_file='$(cygpath -m "$log")'; SET GLOBAL general_log=1" || die "perlu hak SUPER untuk general_log (akun $DB_USER)"
	run_e2e "$@"; local code=$?
	sql "SET GLOBAL general_log=0"
	# Log merekam semua query server (termasuk aplikasi yang sedang dipakai): hapus bila bersih, simpan hanya untuk analisis
	if "$PHP" "$TESTS/regression/sql-audit.php" "$log"; then rm -f "$log"; else code=1; echo "  log: $log (hapus setelah dianalisis)"; fi
	return $code
}

run_unit() {
	local code=0 f
	for f in "$TESTS"/unit/*.php; do
		echo "== $(basename "$f")"
		"$PHP" "$f" || code=1
	done
	return $code
}

run_clean() {
	stop_servers
	sql "DROP DATABASE IF EXISTS \`$DB\`" && echo "  database $DB dihapus"
	rm -rf "$STORAGE" "$OUT" && echo "  hasil uji & berkas tanda tangan uji dihapus"
}

cmd="${1:-}"; shift || true
case "$cmd" in
	e2e)      setup; run_e2e "$@" ;;
	baseline) setup; save_state baseline ;;
	compare)  setup; run_compare "$@" ;;
	js)       setup; node "$TESTS/regression/js-check.js" ;;
	audit)    setup; run_audit "$@" ;;
	methods)  "$PHP" "$TESTS/regression/method-stats.php" --check "$ROOT/application" ;;
	unit)     run_unit ;;
	ui-audit) setup; node "$TESTS/audit/ui-audit.js" ;;
	perf)     export PF_TEST_COMPRESS=1; setup; node "$TESTS/perf/speed.js" app ;;
	all)
		code=0
		"$PHP" "$TESTS/regression/method-stats.php" --check "$ROOT/application" > /dev/null && echo "  ok    panjang method" || { echo "  GAGAL panjang method (run.sh methods)"; code=1; }
		run_unit > /dev/null && echo "  ok    unit test" || { echo "  GAGAL unit test (run.sh unit)"; code=1; }
		setup
		run_e2e || code=1
		migrate_fresh; node "$TESTS/regression/js-check.js" || code=1
		if [[ -d "$OUT/snapshots/baseline" ]]; then migrate_fresh; run_compare || code=1; fi
		exit $code ;;
	serve)    setup; echo "Server uji: $PF_TEST_URL (mode production) & $PF_TEST_URL_PLAIN — Ctrl+C untuk berhenti"; wait ;;
	clean)    run_clean ;;
	*)        sed -n '2,17p' "$0" | sed 's/^# \{0,1\}//'; exit 2 ;;
esac
