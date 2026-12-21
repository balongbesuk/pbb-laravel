# Pasang Cloudflare Turnstile di portal warga (cek NOP/nama)

Turnstile melindungi pencarian publik `POST /cek` dari bot yang mengorek data
warga. Kode sudah mendukungnya; yang kurang hanya dua kunci dari akun
Cloudflare pemilik server. **Kunci diisi sendiri oleh pemilik langsung di
`.env` server — jangan pernah dikirim lewat chat, jangan masuk git.**

Perilaku kode (`app/Services/Turnstile.php`, `resources/js/Pages/Portal.jsx`):

- Dua kunci terisi → widget tampil di portal, token diverifikasi server ke
  `challenges.cloudflare.com/turnstile/v0/siteverify`. Token sekali pakai,
  jadi widget di-reset otomatis sesudah tiap pencarian (pencarian kedua,
  ketiga, dst. tetap jalan).
- Dua kunci kosong → portal jalan tanpa Turnstile (mode lokal/pengembangan).
- **Satu kunci saja terisi = salah konfigurasi → pencarian ditolak**
  (gagal tertutup), bukan lolos diam-diam. Jadi isi keduanya, atau kosongkan
  keduanya.
- `TURNSTILE_SITE_KEY` memang publik (tampil di browser, itu normal).
  `TURNSTILE_SECRET_KEY` rahasia: hanya di `.env` server, tidak pernah
  dikirim ke browser.
- Yang dilindungi hanya pencarian portal. Login petugas, pengajuan, dan
  SPOP/LSPOP belum memakai Turnstile (login/pencarian sudah ada rate limit).

## Langkah pemilik (sekali saja, ±5 menit)

1. Buka dashboard Cloudflare → **Turnstile** → **Add widget**.
   - Widget name: bebas, mis. `pbb-laravel`.
   - Hostname: domain portalnya, mis. `pbb-laravel.galaxynet.my.id`
     (tambah hostname lain bila portal nanti pindah domain; widget menolak
     tampil di hostname yang tidak didaftarkan).
   - Widget mode: **Managed** (bawaan, paling tidak mengganggu warga).
2. Cloudflare menampilkan **Site Key** dan **Secret Key**. Salin keduanya
   langsung ke langkah 3 — jangan tempel ke chat/catatan.
3. Di server, edit `.env` aplikasi (instance tes saat ini:
   `/www/wwwroot/pbb-laravel-test/.env`) lewat File Manager aaPanel atau
   terminal, isi dua baris ini (barisnya sudah ada di `.env.example`):

   ```dotenv
   TURNSTILE_SITE_KEY=<site key dari Cloudflare>
   TURNSTILE_SECRET_KEY=<secret key dari Cloudflare>
   ```

   Tanpa tanda kutip, tanpa spasi di sekitar `=`. Simpan.
4. Terapkan konfigurasi baru (dari folder aplikasi):

   ```bash
   cd /www/wwwroot/pbb-laravel-test
   /www/server/php/84/bin/php artisan config:clear
   # bila config memang di-cache di server ini, cache ulang sekalian:
   # /www/server/php/84/bin/php artisan config:cache
   systemctl restart pbb-laravel   # sesuaikan bila sudah nginx+PHP-FPM: reload PHP-FPM
   ```

   Catatan: sesudah `config:cache`, perubahan `.env` tidak berlaku sampai
   `config:cache`/`config:clear` dijalankan lagi. Ini penyebab paling umum
   "sudah diisi tapi widget tidak muncul".

## Verifikasi (di HP, seperti warga)

- [ ] Buka portal: widget Turnstile tampil di bawah kotak pencarian, tombol
      **Cari Data** nonaktif sampai verifikasi selesai.
- [ ] Cari NOP/nama → hasil tampil. **Cari lagi sekali lagi tanpa memuat
      ulang halaman** → hasil tetap tampil (token baru otomatis).
- [ ] Muat ulang halaman, langsung coba cari sebelum widget selesai →
      tidak bisa (tombol nonaktif), bukan error membingungkan.
- [ ] Login petugas dan halaman lain tetap normal.

Bila widget tidak tampil: cek (a) hostname di widget Cloudflare sama persis
dengan domain yang dibuka, (b) dua kunci terisi (bukan satu), (c) langkah 4
sudah dijalankan, (d) tidak ada pemblokir iklan/script yang memblokir
`challenges.cloudflare.com` — portal menampilkan pesan "Verifikasi keamanan
gagal dimuat" bila script-nya gagal dimuat.

## Mematikan / rollback

Kosongkan **kedua** baris di `.env`, lalu ulangi langkah 4. Portal kembali
tanpa Turnstile; tidak ada data yang berubah. Bila secret key pernah
tersebar, buat ulang (rotate) di dashboard Cloudflare → widget → Settings,
lalu isi nilai baru di `.env` dan ulangi langkah 4.
