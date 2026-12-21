# Uji API Mobile Petugas (Laravel)

API mobile Laravel meniru bentuk respons APK Next.js (`{success, data, magicToken}`),
tetapi **belum diuji dengan APK asli di HP**. Urutan uji yang aman:

## 1. Uji otomatis (tanpa HP)

```bash
php artisan test --filter=ModulesTest   # login, daftar, status idempoten, konflik 409
```

## 2. Uji skrip terhadap server tes (bukan live)

Jalankan Laravel tes di folder/port terpisah, isi data contoh, lalu:

```bash
# baca-saja: health, connect, login, dashboard, daftar WP, token salah ditolak
PBB_BASE=http://127.0.0.1:8013 PBB_USER=petugas PBB_PASS='...' \
  php scripts/uji-api-mobile.php

# tulis: tandai status, kirim ulang (duplikat), antrean basi (409), kembalikan status
PBB_BASE=http://127.0.0.1:8013 PBB_USER=petugas PBB_PASS='...' \
  php scripts/uji-api-mobile.php --tulis
```

Kredensial hanya lewat env; token tidak dicetak skrip. Mode `--tulis` memakai
satu data wilayah petugas yang login dan mengembalikan status awalnya — tetap
jangan jalankan ke data produksi sebelum APK terbukti.

## 3. Uji APK asli (perlu HP petugas)

1. Arahkan alamat server di APK ke server tes Laravel (HTTPS bila lewat internet).
2. Login petugas: harus masuk tanpa wajib ganti password (akun wajib-ganti ditolak).
3. Unduh data wilayah, aktifkan mode pesawat, cari WP, tandai lunas.
4. Matikan mode pesawat: antrean terkirim sendiri, indikator hilang, tidak dobel
   di payment ledger web.
5. Konflik: lunaskan WP yang sama lewat Bapenda/admin selagi HP offline, lalu
   sinkron — HP harus menampilkan konflik, data server tidak tertimpa.
6. Transfer antarpetugas + respons, dashboard, dan kwitansi dari HP.

Catatan beda dari Next.js: token mobile Laravel kedaluwarsa 90 hari dan hanya
hash-nya yang tersimpan; PENGGUNA dan akun wajib-ganti-password ditolak login.
