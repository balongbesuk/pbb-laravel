#!/usr/bin/env bash
# Buat paket rilis PBB Manager siap ekstrak di aaPanel (tanpa composer/npm di server).
# Isi paket: kode + vendor/ + public/build. TANPA .env, database, storage privat, node_modules.
# Pakai: scripts/paket-rilis.sh [versi] [--tanpa-build] [--dry-run]
set -euo pipefail
cd "$(dirname "$0")/.."
ROOT="$PWD"

VERSI=""; TANPA_BUILD=0; DRY_RUN=0
for arg in "$@"; do
  case "$arg" in
    --tanpa-build) TANPA_BUILD=1 ;;
    --dry-run) DRY_RUN=1 ;;
    -*) echo "Opsi tidak dikenal: $arg" >&2; exit 2 ;;
    *) VERSI="$arg" ;;
  esac
done
if [ -z "$VERSI" ]; then
  VERSI="$(git describe --tags --always 2>/dev/null || date +%Y%m%d-%H%M)"
fi
NAMA="pbb-manager-$VERSI"
DIST="$ROOT/dist"
STAGE="$DIST/$NAMA"
ZIP="$DIST/$NAMA.zip"

if [ "$DRY_RUN" = 1 ]; then
  echo "Dry-run paket rilis $NAMA"
  echo "- build aset: $([ "$TANPA_BUILD" = 1 ] && echo dilewati || echo 'npm run build')"
  echo "- isi: kode + vendor + public/build; tanpa .env/database/storage privat/node_modules/tests"
  echo "- hasil: dist/$NAMA.zip (+ .sha256)"
  exit 0
fi

# 1) Build aset frontend (public/build ikut paket agar server tanpa npm).
if [ "$TANPA_BUILD" = 0 ]; then
  command -v npm >/dev/null || { echo "npm tidak ditemukan; pakai --tanpa-build bila public/build sudah ada." >&2; exit 1; }
  [ -d node_modules ] || npm ci
  npm run build
fi
[ -f public/build/manifest.json ] || { echo "public/build/manifest.json tidak ada; jalankan npm run build dulu." >&2; exit 1; }
[ -d vendor ] || { echo "vendor/ tidak ada; jalankan composer install dulu." >&2; exit 1; }

# 2) Salin ke staging dengan pengecualian rahasia/data.
rm -rf "$STAGE" "$ZIP" "$ZIP.sha256"
mkdir -p "$STAGE"
rsync -a \
  --exclude '/.git/' --exclude '/dist/' --exclude '/node_modules/' \
  --exclude '/.env' --exclude '/.env.*' --include '/.env.example' \
  --exclude '/database/*.sqlite' --exclude '/database/*.sqlite-*' --exclude '/database/*.db' \
  --exclude '/storage/app/private/*' --exclude '/storage/app/backups/' \
  --exclude '/storage/app/pbb-next/' --exclude '/storage/app/pbb-next-lama*/' \
  --exclude '/storage/logs/*' --exclude '/storage/framework/cache/data/*' \
  --exclude '/storage/framework/sessions/*' --exclude '/storage/framework/views/*' \
  --exclude '/storage/inertia-devtools/*' \
  --exclude '/bootstrap/cache/*.php' --exclude '/public/hot' --exclude '/public/storage' \
  --exclude '/tests/' --exclude '/.phpunit.result.cache' --exclude '/.phpunit.cache/' \
  --exclude '*.log' --exclude '*.zip' --exclude '*.tar.gz' \
  ./ "$STAGE/"
# .env.example harus ikut (rsync include di atas kalah oleh exclude .env.* di sebagian versi).
cp .env.example "$STAGE/.env.example"

# 3) Vendor produksi: bila composer tersedia, install --no-dev di staging
#    (vendor lokal tidak disentuh). Tanpa composer, vendor disalin apa adanya.
if command -v composer >/dev/null; then
  (cd "$STAGE" && composer install --no-dev --optimize-autoloader --no-interaction)
else
  echo "Peringatan: composer tidak ditemukan, vendor disalin apa adanya (mungkin berisi paket dev)." >&2
fi

# 4) Kerangka folder runtime + penanda versi.
mkdir -p "$STAGE/storage/app/private" "$STAGE/storage/app/backups" \
  "$STAGE/storage/framework/cache/data" "$STAGE/storage/framework/sessions" \
  "$STAGE/storage/framework/views" "$STAGE/storage/logs" "$STAGE/bootstrap/cache"
printf 'PBB Manager Laravel\nVersi: %s\nDibuat: %s\n' "$VERSI" "$(date -Iseconds)" > "$STAGE/VERSION"
chmod +x "$STAGE/scripts/"*.sh 2>/dev/null || true

# 5) Zip + verifikasi tidak ada rahasia/data yang bocor ke paket.
(cd "$DIST" && zip -qr "$NAMA.zip" "$NAMA")
ISI="$(unzip -l "$ZIP")"
# Herestring, bukan pipe: grep -q yang keluar awal membuat echo kena SIGPIPE
# dan pipefail menggagalkan pemeriksaan yang sebenarnya lolos.
if grep -Eq "$NAMA/\.env$|$NAMA/database/[^ ]*\.(sqlite|db)$|$NAMA/storage/app/private/.+[^/]$|$NAMA/node_modules/" <<<"$ISI"; then
  echo "GAGAL: paket mengandung .env/database/storage privat/node_modules!" >&2
  grep -E "\.env$|\.(sqlite|db)$|storage/app/private/.|node_modules/" <<<"$ISI" >&2
  rm -f "$ZIP"; exit 1
fi
grep -q "$NAMA/vendor/autoload.php" <<<"$ISI" || { echo "GAGAL: vendor tidak ikut paket." >&2; exit 1; }
grep -q "$NAMA/public/build/manifest.json" <<<"$ISI" || { echo "GAGAL: public/build tidak ikut paket." >&2; exit 1; }
(cd "$DIST" && sha256sum "$NAMA.zip" > "$NAMA.zip.sha256")
rm -rf "$STAGE"
echo "Paket siap: dist/$NAMA.zip ($(du -h "$ZIP" | cut -f1))"
echo "Checksum:   dist/$NAMA.zip.sha256"
echo "Panduan install/update aaPanel: docs/INSTAL-UPDATE-AAPANEL.md"
