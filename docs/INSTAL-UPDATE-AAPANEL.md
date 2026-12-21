# Install & Update PBB Manager di aaPanel (tidak ribet)

Paket rilis sudah berisi `vendor/` dan `public/build/`, jadi server **tidak
butuh Composer maupun Node/npm**. Cukup PHP + ekstrak zip.

## Syarat server

- **PHP 8.4.1+** (Laravel 13 / Symfony 8 memang menuntutnya; PHP 8.3 tidak
  bisa jalan). Di aaPanel: App Store → PHP 8.4, lalu pilih versi itu untuk situs.
- Ekstensi PHP: `pdo_sqlite`, `sqlite3`, `mbstring`, `xml` (dom/simplexml),
  `curl`, `zip`, `bcmath`, `fileinfo`, `openssl`, `tokenizer`, `ctype`, `json`,
  dan `gd` (tanda tangan PNG/WebP tersemat di kwitansi PDF; tanpa GD hanya
  tanda tangan JPEG yang tersemat).
  Di aaPanel: PHP 8.4 → Install extensions.
- Untuk restore backup besar (maks 500 MB): naikkan `upload_max_filesize` dan
  `post_max_size` PHP (mis. `512M`) dan `client_max_body_size 512m;` di config
  Nginx situs.

## Membuat paket rilis (di komputer pengembang)

```bash
scripts/paket-rilis.sh            # versi dari git tag/commit atau tanggal
scripts/paket-rilis.sh v1.2.0     # versi eksplisit
scripts/paket-rilis.sh --tanpa-build   # public/build sudah ada
```

Hasil: `dist/pbb-manager-<versi>.zip` + `.sha256`. Paket berisi kode +
`vendor/` (produksi `--no-dev` bila composer tersedia) + `public/build/`,
dan **tanpa** `.env`, database, isi `storage/app/private`, `node_modules`,
maupun `tests/`. Skrip menolak selesai bila rahasia/data ikut terbawa.

## Install baru di aaPanel

1. Website → Add site: domain desa, PHP 8.4, tanpa database MySQL (SQLite).
2. Upload `pbb-manager-<versi>.zip` lalu ekstrak. Hasilnya folder
   `pbb-manager-<versi>/` — jadikan folder itu folder situs (rename), atau
   pindahkan isinya **termasuk file tersembunyi** (`.env.example`, `.gitignore`)
   ke folder situs, mis. `/www/wwwroot/pbb.desa.id/`.
3. **Document root wajib folder `public/`**: Website → situs → Site directory →
   Running directory pilih `/public`. (Tanpa ini `.env` dan database bisa
   terakses dari web — jangan dilewati.)
4. Di terminal aaPanel (atau SSH), dari folder situs:

   ```bash
   cd /www/wwwroot/pbb.desa.id
   cp .env.example .env
   # edit .env: APP_ENV=production, APP_DEBUG=false, APP_URL=https://domain-desa
   # isi ADMIN_PASSWORD (min 12) bila memakai seed; wizard /install tidak membutuhkannya
   /www/server/php/84/bin/php artisan key:generate
   touch database/database.sqlite
   /www/server/php/84/bin/php artisan migrate --force
   chown -R www:www storage bootstrap/cache database
   chmod -R ug+rwX storage bootstrap/cache
   ```

5. Buka `https://domain-desa/` — portal kosong otomatis mengarah ke wizard
   `/install`: isi data desa + akun admin, lalu login. Wizard mati sendiri
   sesudah pengguna pertama dibuat.
6. HTTPS: Website → situs → SSL → Let's Encrypt. Wajib untuk Web Push dan
   aman untuk login petugas.
7. Pasang cron di bawah (scheduler + backup).

Konfigurasi Nginx bila perlu (aaPanel biasanya sudah membuatkannya; pastikan
`try_files` mengarah ke `index.php`):

```nginx
location / {
    try_files $uri $uri/ /index.php?$query_string;
}
client_max_body_size 512m;
```

## Update versi baru

Upload zip versi baru ke server (di luar folder situs, mis. `/root/`), lalu:

```bash
cd /www/wwwroot/pbb.desa.id
bash scripts/update-aapanel.sh /root/pbb-manager-<versi-baru>.zip /www/server/php/84/bin/php
```

Skrip itu berurutan: backup `.env` + database (konsisten) + `storage/app/private`
ke `storage/app/backups/update-<waktu>/`, ekstrak paket, mode pemeliharaan,
salin kode baru **tanpa menimpa** `.env`/database/storage privat, migrasi,
cache config/route/view, lalu mode pemeliharaan dimatikan. Bila migrasi/cache
gagal, `.env` + database dipulihkan otomatis dan petunjuk rollback dicetak.

**Rollback penuh:** jalankan skrip yang sama dengan zip versi lama; database
dan `.env` dari folder backup `update-<waktu>/` disalin manual bila perlu:

```bash
cp storage/app/backups/update-<waktu>/.env .env
cp storage/app/backups/update-<waktu>/database.sqlite database/database.sqlite
/www/server/php/84/bin/php artisan optimize:clear
```

Catatan: sesudah `config:cache`, perubahan `.env` baru berlaku sesudah
`php artisan config:cache` (atau `optimize:clear`) dijalankan lagi.

## Cron: scheduler + backup terjadwal

Satu cron saja cukup; Laravel yang mengatur jadwalnya (backup harian jam
`BACKUP_TIME`, bawaan 02:00, retensi `BACKUP_RETENTION_DAYS`/`BACKUP_MAX_FILES`,
bawaan 14 hari/14 file, di `.env`).

aaPanel → Cron → Add Cron:

- Type: Shell Script, siklus **setiap 1 menit** (N minutes = 1).
- Script:

  ```bash
  cd /www/wwwroot/pbb.desa.id && /www/server/php/84/bin/php artisan schedule:run >> /dev/null 2>&1
  ```

Alternatif tanpa scheduler (backup langsung, harian jam 02:00):

```bash
cd /www/wwwroot/pbb.desa.id && /www/server/php/84/bin/php artisan backup:run
```

ZIP backup tersimpan di `storage/app/backups/` (database konsisten +
file privat arsip/profil/peta + manifest checksum, tanpa rahasia `.env`).
Unduh berkala ke tempat lain — backup yang hanya ada di server yang sama
tidak menolong bila servernya yang hilang. Restore: login admin → menu
Backup → Restore (ZIP dari aplikasi ini maupun Backup Utuh Next.js).

## Cek sesudah install/update

- Portal warga terbuka, cek NOP jalan (Turnstile bila kunci diisi —
  panduan: [TURNSTILE.md](TURNSTILE.md)).
- Bila instance masih memakai `artisan serve` di belakang tunnel, rencana
  pindah ke nginx + PHP-FPM ada di
  [RENCANA-NGINX-PHPFPM.md](RENCANA-NGINX-PHPFPM.md) (belum dieksekusi).
- Login admin/petugas, dashboard + data pajak tampil.
- `php artisan schedule:list` menampilkan `backup:run` harian.
- Menu Backup → Unduh menghasilkan ZIP; log aktivitas mencatat `BACKUP_RUN`
  sesudah cron pertama jalan.
