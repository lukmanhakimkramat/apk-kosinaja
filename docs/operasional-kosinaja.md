# Menyiapkan KosinAja

## Registrasi

Isi `NOCAPTCHA_SITEKEY` dan `NOCAPTCHA_SECRET` di environment server dengan pasangan reCAPTCHA v2 checkbox untuk domain yang dipakai. Simpan secret di server. Perbarui cache konfigurasi dengan `php artisan config:cache` jika aplikasi memakai config cache.

Coba kedua form di staging. Pastikan widget tampil, token valid menghasilkan akun dan token yang ditolak tidak menghasilkan akun. Jika salah satu key kosong, aplikasi menonaktifkan tombol daftar. Akun lama tetap dapat login.

## Reminder

Aktifkan Laravel scheduler di server dengan menjalankan `php artisan schedule:run` setiap menit melalui cron. Periksa `php artisan schedule:list`. Jadwal yang ada tetap pukul 08.00 UTC (15.00 WIB). Tanggal jatuh tempo dan batas hari pengiriman mengikuti WIB.

Reminder dikirim pada H-3, H-1, hari H, H+1, lalu setiap tiga hari mulai H+3. Ringkasan admin menghitung tagihan yang masuk jadwal tersebut. Jalankan ulang hanya jika diperlukan. Command mengirim notifikasi database kepada penghuni dan admin.

## Build frontend

Jalankan `npm ci` dan `npm run build`. Deploy seluruh folder `public/build` bersama source dari commit yang sama. Jika mendistribusikan arsip, buat ZIP baru dari direktori public agar tidak membawa file lama.

```sh
cd public
tmpdir=$(mktemp -d)
zip -qr "$tmpdir/build.zip" build && unzip -t "$tmpdir/build.zip" && mv "$tmpdir/build.zip" build.zip
```

Di server tanpa Node.js, ekstrak arsip yang sesuai ke `public/` sehingga manifest berada di `public/build/manifest.json`. Buka modal Bayar Tagihan pada lebar 390 dan 1280 px. Label Rp harus terpisah dari input.

## Riwayat tagihan

Saat penghuni dinonaktifkan, tagihan yang punya transaksi tetap tersimpan, termasuk cicilan, transaksi ditolak, dan pembayaran yang menunggu validasi. Tinjau sisa tagihan bersama admin sebelum menonaktifkan penghuni. Periksa tanggal dan transaksi lama jika aktivasi bertumpuk dengan periode yang sudah memiliki pembayaran. Perbaikan ini tidak mengembalikan data lama yang sudah terhapus.
