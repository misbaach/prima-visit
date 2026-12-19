#!/usr/bin/env bash
# Paket update cPanel Prima Field — satu perintah, dari Git Bash di folder aplikasi:
#
#   bash tools/release/paket.sh [--dari <commit|tag>] [--ke <commit>] [--versi vYYYY.MM.N] [--keluar <folder>]
#
#   --dari    commit yang SEDANG terpasang di server (bawaan: tag rilis v* terakhir)
#   --ke      commit yang akan dipasang (bawaan: HEAD; harus sudah di-commit — working tree tidak dipakai)
#   --versi   nama rilis (bawaan: v<tahun>.<bulan>.<urutan bulan ini>)
#   --keluar  folder hasil (bawaan: ~/Documents/prima-field-cpanel — di luar repo)
#
# Hasil: update-<versi>.zip (hanya berkas aplikasi yang berubah, isi persis commit --ke) + RILIS-<versi>.md (daftar PR,
# migrasi, berkas yang harus dihapus di server, langkah manual yang terdeteksi, sidik SHA-256). Paket DITOLAK bila memuat
# berkas rahasia/data (*.local.php, dump SQL, kunci foto, log, sesi, unggahan) atau ada galat sintaks di PHP 8.3 (server).
# Setelah terpasang & dicek di server, tandai versinya: perintah git tag dicetak di akhir.
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
cd "$ROOT"

die() { echo "GAGAL: $*" >&2; exit 1; }

# Yang dikirim ke server; di luar ini (tools/, docs/, .github/, README, node, Tailwind) tidak pernah ikut
DEPLOY='^(application/|system/|assets/|index\.php$)'
# Berubah tetapi tidak boleh ditimpa dari paket → langkah manual di catatan rilis
MANUAL='^(\.htaccess$|uploads/|composer\.(json|lock)$)'
# Tidak boleh ada di paket apa pun (rahasia, data pribadi, berkas buatan aplikasi)
FORBIDDEN='(\.local\.php$|\.sql(\.gz)?$|skin-photo\.key$|^application/(logs|cache|uploads)/[^/]+$|^uploads/|(^|/)\.env$|rclone\.conf$|client_secret)'
FORBIDDEN_KEEP='(\.local\.example\.php$|/index\.html$)'

parse_args() {
	DARI=""; KE="HEAD"; VERSI=""; KELUAR="${USERPROFILE:-$HOME}/Documents/prima-field-cpanel"
	while [[ $# -gt 0 ]]; do
		case "$1" in
			--dari) DARI="$2"; shift 2 ;;
			--ke) KE="$2"; shift 2 ;;
			--versi) VERSI="$2"; shift 2 ;;
			--keluar) KELUAR="$2"; shift 2 ;;
			*) die "pilihan tidak dikenal: $1 (lihat kepala berkas ini)" ;;
		esac
	done
	[[ -n "$DARI" ]] || DARI="$(git describe --tags --abbrev=0 --match 'v*' "$KE" 2>/dev/null)" \
		|| die "tidak ada tag rilis v* — sebutkan commit server: --dari <commit>"
	git rev-parse -q --verify "$DARI^{commit}" > /dev/null || die "commit --dari tidak dikenal: $DARI"
	git rev-parse -q --verify "$KE^{commit}" > /dev/null || die "commit --ke tidak dikenal: $KE"
	git merge-base --is-ancestor "$DARI" "$KE" || die "$DARI bukan leluhur $KE — paket selisih tidak bisa dibuat"
	[[ -n "$VERSI" ]] || VERSI="$(next_version)"
	[[ "$VERSI" =~ ^v[0-9]{4}\.[0-9]{2}\.[0-9]+[a-z]?$ ]] || die "format versi harus vYYYY.MM.N (mis. v2026.12.1): $VERSI"
	mkdir -p "$KELUAR"
}

next_version() {
	local prefix n
	prefix="v$(date +%Y.%m)"
	n=$(git tag --list "$prefix.*" | wc -l)
	echo "$prefix.$((n + 1))"
}

# Berkas berubah: A/M/D per path (rename dipecah jadi hapus + tambah)
collect_changes() {
	CHANGES="$(git diff --name-status --no-renames "$DARI" "$KE")"
	SEND="$(awk '$1 != "D" {print $2}' <<< "$CHANGES" | grep -E "$DEPLOY" || true)"
	DELETE="$(awk '$1 == "D" {print $2}' <<< "$CHANGES" | grep -E "$DEPLOY" || true)"
	MANUAL_FILES="$(awk '{print $1 " " $2}' <<< "$CHANGES" | grep -E " $MANUAL" || true)"
	[[ -n "$SEND$DELETE" ]] || die "tidak ada berkas aplikasi yang berubah antara $DARI dan $KE"
}

check_forbidden() {
	local bad
	bad="$(grep -E "$FORBIDDEN" <<< "$SEND" | grep -vE "$FORBIDDEN_KEEP" || true)"
	[[ -z "$bad" ]] || die "paket memuat berkas terlarang (rahasia/data) — periksa .gitignore:"$'\n'"$bad"
}

php83() {
	local bin
	bin="${PHP83_BIN:-$(ls -d /c/laragon/bin/php/php-8.3*/php.exe 2>/dev/null | sort -r | head -1)}"
	[[ -x "$bin" ]] || bin="$(command -v php)" || die "PHP tidak ditemukan — atur PHP83_BIN"
	echo "$bin"
}

# Isi paket diambil dari commit --ke (bukan working tree), diperiksa sintaksnya dengan PHP server (8.3)
build_zip() {
	ZIP="$KELUAR/update-$VERSI.zip"
	[[ ! -e "$ZIP" ]] || die "$ZIP sudah ada — pakai --versi lain atau hapus dulu"
	TMP="$(mktemp -d)"
	trap 'rm -rf "$TMP"' EXIT
	git archive --format=zip -o "$TMP/paket.zip" "$KE" -- $SEND
	(cd "$TMP" && unzip -q paket.zip -d isi)
	lint_php "$TMP/isi"
	mv "$TMP/paket.zip" "$ZIP"
}

lint_php() {
	local php errors
	php="$(php83)"
	PHP_VERSION="$("$php" -r 'echo PHP_VERSION;')"
	errors="$(cd "$1" && find . -name '*.php' -print0 | xargs -0 -n1 "$php" -l 2>&1 | grep -v '^No syntax errors' || true)"
	[[ -z "$errors" ]] || die "galat sintaks PHP $PHP_VERSION:"$'\n'"$errors"
}

# Migrasi baru (berkas application/migrations/NNN_*.php yang ditambahkan) & versi database di kedua commit
migrations() {
	MIG_NEW="$(awk '$1 == "A" {print $2}' <<< "$CHANGES" | grep -E '^application/migrations/[0-9]{3}_.*\.php$' | sort || true)"
	MIG_FROM="$(db_version "$DARI")"
	MIG_TO="$(db_version "$KE")"
}

db_version() {
	git show "$1:application/config/migration.php" | sed -n "s/^\$config\['migration_version'\] = \([0-9]*\);.*/\1/p"
}

# Langkah manual yang bisa dikenali dari berkas yang berubah
manual_steps() {
	local f
	[[ -z "$MANUAL_FILES" ]] || while read -r status f; do
		case "$f" in
			.htaccess) echo "- \`.htaccess\` berubah — **jangan ditimpa**; sisipkan blok yang berubah lewat File Manager (lihat diff)." ;;
			composer.*) echo "- \`$f\` berubah — folder \`vendor/\` di server perlu diperbarui (unggah vendor dari laptop)." ;;
			*) echo "- \`$f\` ($status) — tidak dikirim lewat paket; pasang manual bila perlu." ;;
		esac
	done <<< "$MANUAL_FILES"
	grep -E '^application/config/[a-z_]+\.local\.example\.php$' <<< "$SEND" | sed 's#^\(.*\)\.example\.php$#- Contoh pengaturan `\0` berubah/baru — cek apakah `\1.php` di server perlu dibuat atau ditambah kunci.#' || true
	grep -qx 'application/controllers/Cron.php' <<< "$SEND" && echo '- `Cron.php` berubah — cek apakah ada **Cron Jobs** baru yang perlu dipasang di cPanel.' || true
}

pr_list() {
	git log --merges --first-parent --reverse --format='%s%x1f%b%x1e' "$DARI..$KE" | tr -d '\r' | awk -v RS='\x1e' -F'\x1f' '
		NF >= 2 { gsub(/^\n+|\n+$/, "", $1); gsub(/^\n+|\n+$/, "", $2); split($2, body, "\n")
			if (match($1, /#[0-9]+/)) print "- " substr($1, RSTART, RLENGTH) " — " (body[1] != "" ? body[1] : $1) }'
}

as_list() { [[ -n "$1" ]] && sed 's/^/- `/; s/$/`/' <<< "$1" || echo "- (tidak ada)"; }
count() { [[ -n "$1" ]] && wc -l <<< "$1" | tr -d ' ' || echo 0; }

write_notes() {
	NOTES="$KELUAR/RILIS-$VERSI.md"
	local sha size
	sha="$(sha256sum < "$ZIP" | cut -d' ' -f1)"
	size="$(du -k "$ZIP" | cut -f1)"
	{
		echo "# Rilis $VERSI"
		echo
		echo "| | |"; echo "|---|---|"
		echo "| Dari (server sekarang) | \`$(git rev-parse --short "$DARI^{commit}")\` |"
		echo "| Ke (dipasang) | \`$(git rev-parse --short "$KE^{commit}")\` |"
		echo "| Paket | \`update-$VERSI.zip\` — $(count "$SEND") berkas, ±$size KB, diperiksa PHP $PHP_VERSION |"
		echo "| SHA-256 | \`$sha\` |"
		echo "| Database | versi $MIG_FROM → **$MIG_TO** |"
		echo
		echo "## Perubahan (Pull Request)"; echo
		pr_list | grep . || echo "- (tanpa PR — lihat git log)"
		echo; echo "## Migrasi database baru"; echo
		as_list "$MIG_NEW"
		[[ -z "$MIG_NEW" ]] || echo $'\n''→ **Backup database dulu**, lalu jalankan migrasi lewat Cron sekali (`php index.php migrate`).'
		echo; echo "## Berkas yang harus DIHAPUS di server"; echo
		as_list "$DELETE"
		echo; echo "## Langkah manual yang terdeteksi"; echo
		manual_steps | grep . || echo "- (tidak ada)"
		echo; echo "## Isi paket"; echo
		as_list "$SEND"
	} > "$NOTES"
}

summary() {
	echo "Paket   : $ZIP ($(count "$SEND") berkas, PHP $PHP_VERSION OK)"
	echo "Catatan : $NOTES"
	echo "Migrasi : $MIG_FROM → $MIG_TO ($(count "$MIG_NEW") baru) · hapus di server: $(count "$DELETE") berkas"
	echo
	echo "Setelah terpasang & dicek di server, tandai versinya:"
	echo "  git tag -a $VERSI $(git rev-parse --short "$KE^{commit}") -m \"Rilis $VERSI (terpasang di server)\" && git push origin $VERSI"
}

parse_args "$@"
collect_changes
check_forbidden
build_zip
migrations
write_notes
summary
