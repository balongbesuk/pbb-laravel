# PBB Manager — versi Laravel 13

Proyek terpisah hasil pembuatan ulang inti PBB Manager (Next.js) dengan
**Laravel 13.48 + Inertia/React + SQLite**. Bukan pengganti live; belum deploy,
belum terhubung ke data produksi, dan tidak mengubah repo utama.

## Yang sudah jalan

- Portal warga: cek NOP/nama, NOP & nama tersensor, status Lunas/Belum
  Lunas/Tidak Terbit/Sengketa, nominal mengikuti pengaturan, jatuh tempo,
  petugas penarik.
- Cloudflare Turnstile: widget tampil dan token diverifikasi server bila
  `TURNSTILE_SITE_KEY` + `TURNSTILE_SECRET_KEY` dua-duanya terisi. Tanpa
  kunci portal tetap jalan tanpa peringatan konfigurasi ke publik; satu
  kunci saja = pencarian ditolak. Panduan pasang (pemilik isi kunci sendiri
  di `.env` server): [docs/TURNSTILE.md](docs/TURNSTILE.md).
- PIN kwitansi: 4 digit nomor urut NOP (sebelum digit akhir) atau 4 digit
  absolut terakhir, sama seperti versi Next.js. Kwitansi A6 siap cetak /
  simpan PDF dari browser.
- Login username + peran `ADMIN`, `PENARIK`, `PENGGUNA`; wajib ganti password
  awal ditegakkan server. PENGGUNA lihat saja, PENARIK hanya wilayah
  tugasnya, ADMIN penuh.
- Dashboard realisasi, per dusun, pembayaran terakhir.
- Data pajak: cari/filter/paginasi, tambah/edit/hapus (ADMIN), tandai lunas
  satuan & bulk, detail + riwayat, export CSV, impor CSV DHKP yang tidak
  menurunkan status LUNAS.
- Pembayaran selalu menulis **payment ledger** dalam transaksi yang sama.
- Pengguna: CRUD ADMIN, password tidak pernah dikirim ke browser.
- Pengaturan desa dan backup/restore ZIP utuh: snapshot SQLite konsisten
  (`VACUUM INTO`) + seluruh file privat `storage/*` (arsip E-SPPT,
  avatar/tanda tangan, peta), manifest checksum per file, template env
  tanpa rahasia. Restore memverifikasi checksum manifest + integritas
  SQLite, menolak entri traversal/symlink, membuat backup keselamatan utuh
  dulu, lalu memulihkan database dan file privat (merge: file yang tidak
  ada di ZIP dipertahankan), tercatat audit `BACKUP_RESTORE`, dan meminta
  login ulang dengan akun dari backup.
- Restore juga menerima **Backup Utuh Next.js** (format v1/v2:
  `manifest.json` + `dev.db` Prisma + `uploads/`, `arsip-pbb/`, `maps/`,
  `storage-maps/`). Checksum manifest dan integritas SQLite diverifikasi,
  pengguna/data pajak/konfigurasi desa/payment ledger dipetakan ke skema
  Laravel (password bcrypt lama tetap berlaku, login ulang sesudah impor),
  folder file disimpan di `storage/app/pbb-next/`. Duplikat NOP+tahun
  disimpan yang terbaru. Batas unggah 500 MB; sesuaikan
  `upload_max_filesize`/`post_max_size` PHP untuk arsip besar.

## Jalan lokal

Butuh PHP 8.4.1+ (Laravel 13/Symfony 8; diuji PHP 8.4.29), Composer, Node.
Untuk server aaPanel tanpa composer/npm lihat
[docs/INSTAL-UPDATE-AAPANEL.md](docs/INSTAL-UPDATE-AAPANEL.md).

```bash
composer install
npm install
cp .env.example .env
# isi ADMIN_PASSWORD (min 12). Untuk data contoh lokal: SEED_DEMO=true
php artisan key:generate
touch database/database.sqlite
php artisan migrate --seed
npm run build
php artisan serve --host=127.0.0.1 --port=8013
```

Buka `http://127.0.0.1:8013`.

Akun contoh lokal (hanya bila `SEED_DEMO=true`, jangan dipakai produksi):
`admin` memakai `ADMIN_PASSWORD` dari `.env` dan wajib ganti password;
`petugas` / `pengguna` memakai `DEMO_PASSWORD` dari `.env`.

Tes:

```bash
php artisan test
```

- Sinkron Bapenda: `POST /api/check-bapenda` (per NOP, rate-limit) dan bulk
  petugas; halaman cek-bayar Jombang diparsing, lunas di Bapenda otomatis
  melunasi data desa + ledger `BAPENDA_SYNC`. Saklar `enable_bapenda_sync`.
- Pengajuan SPPT baru/mutasi/pecah/SPOP (paritas Next.js): formulir publik
  `/pengajuan` (bawaan BARU, `?type=MUTASI|PECAH|SPOP`) dan `/spop`, validasi
  server sama seperti Next, pratinjau dokumen cetak `POST /pengajuan/preview`
  (surat permohonan + surat keterangan desa dua halaman F4, atau formulir
  SPOP resmi empat halaman, dua halaman untuk tanah kosong), kode pengajuan
  untuk cek status di `/pengajuan/status?code=...` serta cetak/unduh DOCX
  berkode (DOCX hanya non-SPOP). Prefill data lama sesudah PIN benar dari
  portal (`tujuan=mutasi|spop`). Admin memproses di Pengajuan Masuk dengan
  filter jenis/status/pencarian; mutasi selesai menerapkan nama baru. Kop
  surat memakai logo, email, dan kode pos desa dari Pengaturan (migrasi
  `000010`).
- GIS privat interaktif: peta Leaflet (chunk terpisah, dimuat hanya di
  halaman GIS) menampilkan poligon dari GeoJSON unggahan admin, berwarna
  menurut status bayar tahun berjalan, popup bidang, pencarian nama/NOP.
  Data hanya disajikan ke petugas login (`/api-peta/wp`, no-store),
  PENGGUNA ditolak. Peta dasar OpenStreetMap (butuh internet untuk tile;
  request tile mengirim Referer origin-only sesuai kebijakan tile OSM,
  kalau tidak tile diblokir 403).
  Edit poligon: ADMIN klik bidang → "Edit titik poligon", geser penanda,
  simpan (`PUT /peta/poligon`). Server memvalidasi geometri (cincin tertutup,
  koordinat sah, maks 5000 titik), mencocokkan NOP bidang, membuat cadangan
  `wp.json.bak-*`, menulis atomik, dan mencatat audit `GIS_EDIT`.
  PENARIK/PENGGUNA tidak bisa mengedit; UI edit hanya cincin luar Polygon
  (MultiPolygon tetap diterima server bila dikirim utuh).
- Peta publik halaman depan: saklar admin `enable_public_gis` di
  Pengaturan (default aktif seperti Next, ikut terbawa restore backup
  Next). Endpoint `/api-peta/publik` rate-limit 30/menit, properti
  GeoJSON asli dibuang: hanya nama tersensor, NOP tersensor, blok/wilayah,
  status bayar, dan nominal sisa tagihan bila `show_nominal_pajak` aktif.
  Saklar mati = endpoint 404 dan peta tidak tampil di portal.
- Wizard install (`/install`): satu halaman isi desa + akun admin, cek
  PHP/ekstensi/folder, langsung masuk dashboard; mati sendiri sesudah ada
  pengguna pertama (portal kosong otomatis mengarah ke sana).
- Arsip E-SPPT + parse PDF: unggah PDF/gambar per NOP+tahun, unduh
  petugas login, hapus/parse ulang admin. Lapisan teks asli PDF diekstrak
  langsung murni PHP (`ArchivePdfParser`, pola KkPdfParser OpenSIDOCR:
  operator Tj/TJ/'/" termasuk hex string dan kerning) — tanpa OCR, tanpa
  mesin/model, tanpa API luar. Foto dan PDF hasil pindai tidak punya
  lapisan teks: status `NO_TEXT_LAYER`, admin diminta mengunggah PDF asli
  atau mengisi manual — tidak ditebak.
  Parse SPPT utuh mengekstrak NOP, nama WP, alamat objek (+blok/RT/RW/desa),
  nominal yang harus dibayar, dan tahun dari format SPPT elektronik.
  Impor massal (`/arsip-massal`): banyak PDF sekaligus atau satu ZIP berisi
  PDF (maks 500 file/200 MB), duplikat isi (sha256) dilewati, tiap file
  jadi draf pratinjau dengan laporan masuk/terbaca/tanpa teks/duplikat.
  Hasil deteksi hanya **draf pratinjau**: NOP/tahun/nama/alamat/nominal
  arsip tidak berubah
  sampai admin memeriksa teks terbaca, mengoreksi, dan menekan Simpan
  Koreksi (`POST /arsip/{id}/konfirmasi`, NOP divalidasi 18 digit, audit
  `ARCHIVE_CONFIRM`). Data pajak tidak pernah disentuh jalur ini.
- API mobile petugas kompatibel APK: connect/health, login `magicToken`
  (token hash tersimpan, kedaluwarsa 90 hari, wajib ganti password ditolak),
  daftar WP wilayah, detail NOP, tandai status dengan idempotensi
  `clientOpId` + konflik 409 antrean basi, dashboard, officers, transfer +
  respons, logs. Persiapan uji: `scripts/uji-api-mobile.php` (baca-saja,
  `--tulis` untuk idempoten+konflik) dan checklist `docs/UJI-API-MOBILE.md`.
- Laporan (`/laporan`, ADMIN/PENARIK; PENARIK hanya wilayahnya): ringkasan
  + per dusun, filter tahun/status/dusun, unduh Excel `.xlsx` dan PDF
  landscape — keduanya dibuat server tanpa dependensi baru
  (`XlsxWriter`/`SimplePdf`). Kwitansi juga bisa diunduh PDF server
  (`/kwitansi/{id}/pdf`, aturan PIN/login sama dengan halaman kwitansi)
  dengan tanda tangan petugas tersemat sebagai gambar (JPG/PNG/WebP
  dikonversi JPEG di atas putih via GD bila tersedia; tanpa GD hanya JPEG
  yang tersemat, kwitansi tetap terbit dengan nama petugas).
- Push notification Web Push (VAPID, paket `minishlink/web-push`):
  halaman Notifikasi untuk mengaktifkan per perangkat + kirim uji,
  service worker `public/sw.js`, langganan tersimpan per pengguna,
  endpoint mati dibersihkan. Terkirim saat transfer WP dibuat (ke
  penerima) dan pengajuan SPOP/LSPOP/mutasi masuk (ke admin). Diam saja
  bila kunci VAPID belum diisi; buat kunci dengan `php artisan push:vapid`
  lalu isi `VAPID_PUBLIC_KEY`/`VAPID_PRIVATE_KEY`/`VAPID_SUBJECT` di .env.
  Butuh HTTPS (atau localhost) di browser.
- Transfer antarpetugas web+mobile dengan persetujuan penerima.
- Penugasan wilayah bulk/by-filter (ADMIN, menu Penugasan): tugaskan penarik
  berdasarkan dusun/RT/RW/tahun/status atau pilihan ID dari pratinjau jumlah,
  tercatat di audit, petugas tujuan menerima notifikasi in-app.
- Notifikasi in-app (menu Notifikasi): kotak masuk per pengguna, tandai
  dibaca/semua, badge jumlah belum dibaca di sidebar. Terisi saat transfer
  dibuat/direspons, pengajuan SPOP/LSPOP/mutasi masuk (ke admin), dan
  penugasan wilayah (ke petugas). Web Push tetap berjalan di halaman yang sama.
- Profil petugas (menu Profil): ubah nama/telepon/password sendiri, unggah
  avatar (maks 2 MB) dan tanda tangan (maks 1 MB, JPG/PNG/WebP tervalidasi).
  File tersimpan privat, hanya tampil untuk pengguna login; tanda tangan
  petugas tampil di kwitansi web dan tersemat di kwitansi PDF (warga PIN
  terverifikasi ikut bisa melihatnya di kwitansi itu saja).
- Unduh E-SPPT oleh warga dari portal/kwitansi: verifikasi PIN sama seperti
  kwitansi, hanya arsip terkonfirmasi (CONFIRMED) dengan NOP+tahun cocok yang
  disajikan, rate-limit, tercatat di audit `ESPPT_DOWNLOAD`.
- Backup terjadwal: `php artisan backup:run` membuat ZIP konsisten yang sama
  dengan tombol unduh admin (snapshot SQLite + file privat + manifest),
  retensi `BACKUP_RETENTION_DAYS`/`BACKUP_MAX_FILES`, scheduler harian
  `BACKUP_TIME` di `routes/console.php` (cron server cukup `schedule:run`
  tiap menit; panduan aaPanel di dokumen install/update).
- Paket install/update aaPanel tanpa composer/npm di server:
  `scripts/paket-rilis.sh` membuat zip siap ekstrak (kode + `vendor/` +
  `public/build/`, tanpa `.env`/database/storage privat),
  `scripts/update-aapanel.sh` update aman dengan backup `.env`/database/
  storage + migrasi + cache + jalur rollback. Panduan lengkap:
  [docs/INSTAL-UPDATE-AAPANEL.md](docs/INSTAL-UPDATE-AAPANEL.md).
- Log aktivitas (audit) untuk impor, transfer, arsip, GIS, pengajuan,
  sinkron Bapenda, login/status mobile.
- Impor DHKP `.xlsx` (pembaca ZipArchive+SimpleXML tanpa dependensi baru)
  dan CSV; `.xls` ditolak jelas; impor tidak menurunkan LUNAS.

- Paritas Next.js lanjutan: template DHKP, halaman Riwayat, tren dashboard
  12 bulan + realisasi RT/RW, pembayaran terakhir & belum bayar per wilayah
  di portal (tersensor), tombol EPAY, logo desa + pusat peta + saklar
  arsip/push/mobile di Pengaturan, dokumen pengajuan DOCX, laporan GIS
  (dusun/RT/RW/blok + Excel/PDF), export GPX/GeoJSON, satelit + heatmap +
  digitasi poligon baru, backup/kosongkan peta, hapus massal data per tahun
  & arsip (konfirmasi ketik + audit), API mobile notifikasi + register push
  Expo + unmask PIN. Migrasi `000008`/`000009` perlu dijalankan saat update.

## Belum dibuat

API mobile belum diuji dengan APK asli di HP (skrip + checklist uji sudah
siap). Push belum diuji ke perangkat asli (butuh HTTPS + kunci VAPID).
Parse arsip hanya membaca PDF berlapisan teks asli; foto/PDF pindai
sengaja tidak di-OCR (jujur `NO_TEXT_LAYER` + koreksi manual).

## Keamanan

Audit akhir 2026-12-21 (kode + dependensi, `composer audit` bersih):

- `composer.json`/`composer.lock` selaras menuntut PHP `^8.4.1`
  (Laravel 13/Symfony 8); PHP 8.3 memang tidak bisa jalan.
- Header keamanan semua respons web+api: `nosniff`, `X-Frame-Options:
  SAMEORIGIN`, `Referrer-Policy: same-origin`, `Permissions-Policy`
  (kamera/mikrofon/geolokasi mati), HSTS saat HTTPS. CSP belum dipasang
  karena Turnstile/tile peta/Vite butuh daftar asal per deployment.
- URL keluar yang bisa diatur (Bapenda, endpoint Web Push) wajib HTTPS
  publik: IP privat/reserved, `localhost`, dan host `.local`/`.internal`
  ditolak (`PublicHttpsUrl`, anti-SSRF). Sisa risiko DNS-rebinding TOCTOU
  diterima; URL Bapenda bawaan tetap domain resmi Jombang.
- Export CSV menetralkan formula injection (sel diawali `= + - @` diberi
  awalan kutip).
- Restore ZIP menolak traversal/symlink dan checksum manifest yang tidak
  cocok sebelum menyentuh data; backup keselamatan dibuat sebelum swap.
- Favicon `public/favicon.svg` (rumah navy/emerald), terhubung di halaman
  dan service worker; `favicon.ico` kosong bawaan sudah dihapus.
- Belum terbukti di perangkat asli: APK mobile, Web Push HTTPS+VAPID,
  dan UI browser/HP. Parse arsip hanya PDF berlapisan teks (tanpa OCR).
