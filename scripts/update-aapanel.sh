#!/usr/bin/env bash
# Update PBB Manager di server aaPanel dari paket rilis (scripts/paket-rilis.sh).
# Aman: .env, database, dan storage privat TIDAK ditimpa; semuanya dibackup dulu.
# Pakai (dari folder aplikasi, sebagai root/www):
#   bash scripts/update-aapanel.sh /path/pbb-manager-<versi>.zip [php-binary]
# Contoh php aaPanel: /www/server/php/84/bin/php
set -euo pipefail
ZIP="${1:-}"; PHP_BIN="${2:-php}"
[ -n "$ZIP" ] && [ -f "$ZIP" ] || { echo "Pakai: $0 <paket.zip> [php-binary]" >&2; exit 2; }
[ -f artisan ] && [ -f .env ] || { echo "Jalankan dari folder aplikasi yang sudah terpasang (ada artisan + .env)." >&2; exit 1; }
command -v unzip >/dev/null || { echo "unzip tidak ditemukan." >&2; exit 1; }
"$PHP_BIN" -v >/dev/null || { echo "PHP tidak jalan: $PHP_BIN" >&2; exit 1; }

APP="$PWD"
STAMP="$(date +%Y%m%d-%H%M%S)"
BACKUP_DIR="$APP/storage/app/backups/update-$STAMP"
STAGE="$(mktemp -d)"
trap 'rm -rf "$STAGE"' EXIT
mkdir -p "$BACKUP_DIR"

echo "== 1/6 Backup .env, database, storage privat ke $BACKUP_DIR"
cp .env "$BACKUP_DIR/.env"
if [ -f database/database.sqlite ]; then
  # Salinan konsisten bila sqlite3 ada; selain itu salin file + wal/shm.
  if command -v sqlite3 >/dev/null; then
    sqlite3 database/database.sqlite ".backup '$BACKUP_DIR/database.sqlite'"
  else
    cp database/database.sqlite "$BACKUP_DIR/database.sqlite"
    cp database/database.sqlite-wal "$BACKUP_DIR/" 2>/dev/null || true
    cp database/database.sqlite-shm "$BACKUP_DIR/" 2>/dev/null || true
  fi
fi
tar -czf "$BACKUP_DIR/storage-private.tar.gz" storage/app/private 2>/dev/null || true
cat VERSION > "$BACKUP_DIR/VERSION-lama" 2>/dev/null || echo "(tanpa VERSION)" > "$BACKUP_DIR/VERSION-lama"

echo "== 2/6 Ekstrak paket"
unzip -q "$ZIP" -d "$STAGE"
SRC="$(find "$STAGE" -maxdepth 2 -name artisan -printf '%h\n' | head -1)"
[ -n "$SRC" ] || { echo "Paket tidak valid: artisan tidak ditemukan." >&2; exit 1; }
[ -f "$SRC/vendor/autoload.php" ] || { echo "Paket tidak valid: vendor/autoload.php tidak ada." >&2; exit 1; }

echo "== 3/6 Mode pemeliharaan"
"$PHP_BIN" artisan down --retry=60 || true

rollback_data() {
  echo "!! Update gagal, memulihkan .env + database dari $BACKUP_DIR" >&2
  cp "$BACKUP_DIR/.env" "$APP/.env"
  [ -f "$BACKUP_DIR/database.sqlite" ] && cp "$BACKUP_DIR/database.sqlite" "$APP/database/database.sqlite"
  "$PHP_BIN" artisan up || true
  echo "!! Kode mungkin sudah versi baru. Rollback penuh: jalankan skrip ini lagi" >&2
  echo "!! dengan zip versi lama, database di atas sudah dipulihkan." >&2
}

echo "== 4/6 Salin kode baru (data & .env tidak disentuh)"
if command -v rsync >/dev/null; then
  rsync -a --delete \
    --exclude '/.env' --exclude '/database/database.sqlite*' \
    --exclude '/storage/app/private/' --exclude '/storage/app/backups/' \
    --exclude '/storage/logs/' --exclude '/storage/framework/' \
    --exclude '/bootstrap/cache/*.php' \
    "$SRC"/ "$APP"/ || { rollback_data; exit 1; }
else
  echo "rsync tidak ada: salin tanpa --delete (file lama yang sudah dihapus di versi baru mungkin tertinggal)." >&2
  (cd "$SRC" && tar --exclude='./.env' --exclude='./database/database.sqlite*' \
     --exclude='./storage/app/private' --exclude='./storage/app/backups' \
     --exclude='./storage/logs' --exclude='./storage/framework' -cf - .) | (cd "$APP" && tar -xf -) || { rollback_data; exit 1; }
fi

echo "== 5/6 Migrasi + cache"
mkdir -p storage/app/private storage/app/backups storage/framework/cache/data \
  storage/framework/sessions storage/framework/views storage/logs bootstrap/cache
if [ "$(id -u)" = 0 ] && id www >/dev/null 2>&1; then
  chown -R www:www storage bootstrap/cache database 2>/dev/null || true
fi
chmod -R ug+rwX storage bootstrap/cache 2>/dev/null || true
"$PHP_BIN" artisan migrate --force || { rollback_data; exit 1; }
"$PHP_BIN" artisan config:cache && "$PHP_BIN" artisan route:cache && "$PHP_BIN" artisan view:cache \
  || { "$PHP_BIN" artisan optimize:clear; rollback_data; exit 1; }

echo "== 6/6 Selesai"
"$PHP_BIN" artisan up
cat VERSION 2>/dev/null || true
echo "Update selesai. Backup sebelum update: $BACKUP_DIR"
echo "Cek: buka portal + login petugas. Bila bermasalah, rollback = jalankan skrip ini"
echo "dengan zip versi lama (database/.env lama ada di folder backup di atas)."
