# Rencana: ganti `artisan serve` dengan nginx + PHP-FPM (PBB Laravel)

Status: **rencana saja, belum dieksekusi.** Jangan jalankan langkah server di
dokumen ini tanpa persetujuan pemilik pada hari eksekusi. Ditulis 2026-12-21.

## Keadaan sekarang (instance tes)

- Aplikasi: `/www/wwwroot/pbb-laravel-test` (Laravel 13, PHP 8.4 aaPanel,
  SQLite `database/database.sqlite`, memuat data warga asli hasil impor —
  perlakukan seperti produksi walau namanya "test").
- Proses: systemd `pbb-laravel.service` menjalankan `php artisan serve`
  di `127.0.0.1:8001` (enabled, sudah teruji restart). Satu proses,
  ±0,5 detik/halaman, server pengembangan bawaan PHP — bukan untuk produksi:
  satu request lambat (impor/restore/backup) memblokir request lain, dan
  tidak ada penanganan file statis/cache sebaik nginx.
- Akses publik: Cloudflare Tunnel `panel ilham`,
  `pbb-laravel.galaxynet.my.id` → `http://127.0.0.1:8001`.
- VPS kecil (RAM ±1,9 GB) berbagi dengan MikhPay, CATETAMU, PBB Next, dll.
  Pool PHP 8.4 FPM bersama saat ini `max_children=8` — jangan dinaikkan
  gegabah; rencana ini **memakai pool yang sama**, bukan pool baru.

## Target

```
Cloudflare Tunnel ──► 127.0.0.1:8001 nginx (server block khusus, hanya localhost)
                         ├─ file statis dari public/ langsung
                         └─ *.php ──► PHP-FPM 8.4 aaPanel (socket yang sudah ada)
                                      root = /www/wwwroot/pbb-laravel-test/public
```

Keputusan kunci:

1. **Port dan tunnel tidak berubah.** nginx akhirnya mendengarkan
   `127.0.0.1:8001` menggantikan artisan serve, jadi konfigurasi Cloudflare
   Tunnel/DNS tidak disentuh sama sekali. Selama uji, nginx memakai port
   sementara `127.0.0.1:8002` berdampingan dengan artisan serve.
2. **Hanya localhost.** `listen 127.0.0.1:8001;` — bukan `listen 80;`.
   Aplikasi tetap hanya bisa dijangkau lewat tunnel, sama seperti sekarang.
   Karena itu **jangan** membuat situs lewat menu Website aaPanel dengan
   domain ini (aaPanel akan membuat vhost `listen 80` + folder situs baru,
   berisiko bentrok dan membuka jalur non-tunnel). Server block ditulis
   manual sebagai satu file vhost tambahan.
3. **Document root wajib `public/`** agar `.env`, database, dan `storage/`
   tidak bisa diakses dari web.
4. **Unit systemd `pbb-laravel` tidak dihapus** saat cutover — cukup
   di-stop/disable, menjadi jalur rollback satu perintah.
5. Tidak ada perubahan kode aplikasi, `.env` (`APP_URL` https tetap),
   database, atau cron scheduler/backup. `trustProxies(at: '127.0.0.1')`
   yang sudah ada tetap benar: nginx dan tunnel sama-sama dari localhost.

## Pra-cek baca-saja (sebelum mengubah apa pun, ±10 menit)

Jalankan di terminal aaPanel (root), catat hasilnya; berhenti bila ada yang
tidak sesuai dugaan:

```bash
systemctl cat pbb-laravel; systemctl status pbb-laravel --no-pager
ss -tlnp | grep -E ':(8001|8002|80|443) '        # 8002 harus kosong
/www/server/php/84/bin/php -v                    # PHP 8.4.x
ls /tmp/*.sock /www/server/php/84/var/run/*.sock 2>/dev/null   # socket FPM yang hidup
grep -R "fastcgi_pass" /www/server/panel/vhost/nginx/*.conf | head   # contoh vhost PHP 8.4 yang jalan (vc.test/data.test)
grep -R "include" /www/server/nginx/conf/nginx.conf | head           # folder vhost yang di-include nginx
ls -ld /www/wwwroot/pbb-laravel-test/storage /www/wwwroot/pbb-laravel-test/bootstrap/cache /www/wwwroot/pbb-laravel-test/database
ls -l  /www/wwwroot/pbb-laravel-test/.env /www/wwwroot/pbb-laravel-test/database/database.sqlite
free -m; uptime
curl -s -o /dev/null -w '%{http_code} %{time_total}\n' http://127.0.0.1:8001/ http://127.0.0.1:8001/login
```

Yang harus dipastikan dari hasil pra-cek:

- **Nama socket FPM persisnya** (di aaPanel biasanya
  `/tmp/php-cgi-84.sock`, tapi jangan menebak — pakai yang terbukti dipakai
  vhost PHP 8.4 yang sedang jalan).
- **Folder include vhost** nginx aaPanel (biasanya
  `/www/server/panel/vhost/nginx/`), supaya file baru benar-benar dibaca
  dan tidak tertimpa panel. Jangan mengedit `nginx.conf` utama.
- **User proses FPM** (biasanya `www`) vs pemilik file aplikasi sekarang
  (artisan serve dari systemd kemungkinan `root`). Ini titik rawan utama:
  sesudah cutover, PHP berjalan sebagai `www`, jadi `storage/`,
  `bootstrap/cache/`, dan `database/database.sqlite` (+ folder `database/`
  untuk file `-wal`/`-shm`/`-journal`) harus bisa ditulis `www`, sedangkan
  `.env` cukup bisa dibaca `www` (mode `640`, pemilik `root:www`).
- Batas unggah PHP 8.4 saat ini (`upload_max_filesize`/`post_max_size`)
  untuk restore backup maks 500 MB — samakan dengan kebutuhan di
  `docs/INSTAL-UPDATE-AAPANEL.md` bila belum.
- `open_basedir`/`disable_functions` di pool bersama tidak memblokir folder
  aplikasi ini (aaPanel kadang memasang `.user.ini` per situs; instance ini
  belum pernah jadi situs aaPanel, jadi periksa tidak ada `.user.ini` liar
  di folder aplikasi).

Backup sebelum eksekusi: pastikan backup R2 terakhir memuat instance ini
(database + `.env` + `storage/app/private`) dan catat jamnya. Salin juga
file unit systemd dan daftar vhost yang ada ke folder backup bertanggal,
mis. `/www/backup/pbb-laravel-nginx-<tanggal>/`.

## Langkah eksekusi (sesudah persetujuan, di jam sepi)

### 1. Izin file untuk user FPM (tanpa downtime)

```bash
cd /www/wwwroot/pbb-laravel-test
chown -R www:www storage bootstrap/cache database
chmod -R ug+rwX storage bootstrap/cache
chown root:www .env && chmod 640 .env
```

Artisan serve (root) tetap jalan sesudah ini; tidak ada yang berubah bagi
pengguna. Catatan rollback izin: mengembalikan ke root tidak wajib — artisan
serve sebagai root tetap bisa menulis file milik `www`.

### 2. Server block nginx di port uji 8002

Buat `/www/server/panel/vhost/nginx/pbb-laravel-tunnel.conf`
(sesuaikan folder include + socket dari pra-cek):

```nginx
server {
    listen 127.0.0.1:8002;               # port uji; diganti 8001 saat cutover
    server_name pbb-laravel.galaxynet.my.id;
    root /www/wwwroot/pbb-laravel-test/public;
    index index.php;

    client_max_body_size 512m;           # restore backup ZIP maks 500 MB

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        fastcgi_pass unix:/tmp/php-cgi-84.sock;   # <-- socket hasil pra-cek
        fastcgi_index index.php;
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
        fastcgi_param PATH_INFO $fastcgi_path_info;
        # HTTPS diterminasi Cloudflare; teruskan skema asli agar URL/session
        # cookie tetap https. Aman karena listen hanya localhost (tunnel).
        fastcgi_param HTTPS $http_x_forwarded_proto;
        fastcgi_read_timeout 300s;       # impor/restore/backup bisa lama
        fastcgi_send_timeout 300s;
    }

    # File statis hasil build: cache lama, nama file ber-hash.
    location /build/ {
        expires 30d;
        add_header Cache-Control "public, immutable";
        try_files $uri =404;
    }

    location ~ /\.(?!well-known).* { deny all; }   # .env dll. (di luar public/ pun tetap ditolak)

    access_log /www/wwwlogs/pbb-laravel-tunnel.access.log;
    error_log  /www/wwwlogs/pbb-laravel-tunnel.error.log;
}
```

Lalu uji konfigurasi **sebelum** reload, dan reload (bukan restart) nginx:

```bash
/www/server/nginx/sbin/nginx -t && /www/server/nginx/sbin/nginx -s reload
```

`nginx -t` gagal → hapus file vhost baru, reload lagi, selesai; artisan
serve di 8001 tidak tersentuh sama sekali. Reload nginx sesaat memengaruhi
situs lain di VPS yang sama (MikhPay/data.test) hanya sebatas koneksi baru
yang menunggu sepersekian detik — lakukan di jam sepi, jangan `restart`.

### 3. Uji berdampingan di 8002 (artisan serve masih melayani publik)

```bash
curl -s -o /dev/null -w '%{http_code} %{time_total}\n' -H 'Host: pbb-laravel.galaxynet.my.id' -H 'X-Forwarded-Proto: https' http://127.0.0.1:8002/
curl -s -o /dev/null -w '%{http_code}\n' -H 'Host: pbb-laravel.galaxynet.my.id' http://127.0.0.1:8002/login http://127.0.0.1:8002/up
curl -s -o /dev/null -w '%{http_code}\n' http://127.0.0.1:8002/.env http://127.0.0.1:8002/../.env   # harus 403/404
tail -n 50 /www/wwwlogs/pbb-laravel-tunnel.error.log
```

Lanjut uji manual lewat port 8002 dari dalam server (atau tunnel sementara
bila perlu): portal tampil + aset `/build/*` termuat, login petugas,
dashboard, cek NOP (Turnstile bila sudah dipasang), unduh backup kecil,
unggah file (mis. arsip) untuk membuktikan izin `www`. Bandingkan waktu
muat dengan 8001. Semua harus hijau sebelum cutover; bila tidak, rollback
tahap ini cukup menghapus vhost 8002 + reload.

### 4. Cutover (downtime hitungan detik)

```bash
systemctl stop pbb-laravel
sed -i 's/listen 127.0.0.1:8002;/listen 127.0.0.1:8001;/' /www/server/panel/vhost/nginx/pbb-laravel-tunnel.conf
/www/server/nginx/sbin/nginx -t && /www/server/nginx/sbin/nginx -s reload
curl -s -o /dev/null -w '%{http_code} %{time_total}\n' http://127.0.0.1:8001/ http://127.0.0.1:8001/login
```

Tunnel tidak diubah: `pbb-laravel.galaxynet.my.id` langsung dilayani nginx.
Verifikasi dari HP pemilik: portal, peta publik, Layanan Mandiri, login,
dashboard, cek NOP dua kali, dan satu aksi tulis ringan. Pantau
`error_log` vhost + log PHP-FPM dan RAM (`free -m`) selama ±15 menit;
perhatikan peringatan `max_children` pool bersama — bila muncul berulang
tanpa swap membengkak, plafon yang pernah disepakati ±10, jangan melompat
ke angka besar di VPS 1,9 GB ini.

Sesudah 1–2 hari stabil: `systemctl disable pbb-laravel` (unit tetap ada
untuk rollback), dan perbarui catatan deploy + dokumen ini menjadi
"terlaksana <tanggal>". Cron scheduler/backup tidak berubah (tetap memanggil
`/www/server/php/84/bin/php artisan ...`).

## Rollback

Kapan pun sesudah cutover, kembali ke artisan serve dalam <1 menit:

```bash
sed -i 's/listen 127.0.0.1:8001;/listen 127.0.0.1:8002;/' /www/server/panel/vhost/nginx/pbb-laravel-tunnel.conf
/www/server/nginx/sbin/nginx -t && /www/server/nginx/sbin/nginx -s reload
systemctl start pbb-laravel
curl -s -o /dev/null -w '%{http_code}\n' http://127.0.0.1:8001/
```

Rollback penuh (menghapus nginx dari jalur ini): hapus file
`pbb-laravel-tunnel.conf`, `nginx -t` + reload, `systemctl enable --now
pbb-laravel`. Data/database tidak disentuh oleh rencana ini, jadi tidak ada
rollback data. Izin file milik `www` boleh dibiarkan (root tetap bisa
menulis); `.env` `640 root:www` juga aman untuk artisan serve.

## Risiko yang sudah diperhitungkan

- **Bentrok port 80 / situs aaPanel**: dihindari dengan listen localhost
  saja dan tanpa membuat situs aaPanel.
- **Socket FPM salah nama**: dicegah pra-cek dari vhost yang terbukti jalan,
  bukan tebakan; gejalanya 502 di port uji 8002, publik tidak kena.
- **Izin file root vs www**: ditangani langkah 1 sebelum cutover dan diuji
  dengan aksi tulis di 8002.
- **URL http / cookie session**: `APP_URL` https + `trustProxies` localhost
  + `HTTPS` dari `X-Forwarded-Proto`; diuji login di 8002 dan sesudah
  cutover dari HP.
- **Unggah/restore besar**: `client_max_body_size 512m` + timeout FastCGI
  300 detik; batas PHP-nya sendiri dicek di pra-cek.
- **RAM pool bersama**: memakai pool 8.4 yang ada (`max_children=8`);
  tidak menambah proses FPM baru. Nginx sendiri ringan.
- **Situs lain di VPS**: hanya `nginx -t` + reload, tidak restart nginx/
  PHP-FPM, tidak mengubah vhost lain.

## Yang perlu diputuskan pemilik sebelum eksekusi

1. Setuju cutover di jam sepi tertentu (downtime detik, rollback <1 menit)?
2. Instance ini tetap di folder `pbb-laravel-test`, atau sekalian pindah
   nama folder menjadi produksi? (Rencana ini sengaja **tidak** memindah
   folder agar backup R2, cron, dan tunnel tidak ikut berubah; pindah
   folder adalah pekerjaan terpisah.)
