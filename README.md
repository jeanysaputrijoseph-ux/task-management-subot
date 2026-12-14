<<<<<<< HEAD
# Sukarobot Task Management

Dashboard operasional Laravel dengan data task, pengguna, cabang, divisi, dan audit aktivitas yang tersimpan di database. Data contoh tidak dibuat otomatis.

## Setup lokal dan hosting

1. Salin `.env.example` menjadi `.env`, lalu atur `APP_KEY`, URL aplikasi, serta `DB_CONNECTION` dan kredensial database. Gunakan MySQL/MariaDB di hosting. SQLite hanya sesuai jika file database ditempatkan pada storage persisten.
2. Atur `APP_TIMEZONE` (default `Asia/Jakarta`), lalu jalankan `composer install --no-dev --optimize-autoloader` untuk produksi dan `npm ci && npm run build` untuk membangun aset.
3. Isi `SUPER_ADMIN_NAME`, `SUPER_ADMIN_USERNAME`, `SUPER_ADMIN_EMAIL`, dan `SUPER_ADMIN_PASSWORD` pada `.env` lokal atau melalui environment/secret manager deployment. Untuk lokal, username default adalah `superadmin` dan email default adalah `superadmin@sukarobot.local`; set password sendiri minimal 12 karakter.
4. Jangan menyimpan kata sandi di repository. Seeder memperbarui akun yang cocok dengan email target, tanpa mengubah pengguna lain.
5. Jalankan `php artisan migrate --force`, lalu `php artisan db:seed --force` untuk membuat akun administrator pertama. Seeder tidak memasukkan task, cabang, atau divisi contoh.
6. Arahkan document root web server ke `public`, aktifkan HTTPS, pastikan `storage` dan `bootstrap/cache` dapat ditulis oleh PHP, lalu jalankan `php artisan optimize`.

Login tersedia di `/login`. Pengelolaan akun hanya tersedia bagi super admin. Cabang dan divisi dibuat atau digunakan kembali ketika task disimpan. Status overdue dihitung dari tenggat dan status task; daftar task menggunakan pagination.

## Notifikasi real-time

Notifikasi tugas disimpan per pengguna dan dikirim melalui Laravel Reverb. Konfigurasikan `BROADCAST_CONNECTION=reverb` beserta `REVERB_APP_*`, `REVERB_HOST`, `REVERB_PORT`, `REVERB_SCHEME`, dan variabel `VITE_REVERB_*` terkait di environment deployment. Nilai pada `.env.example` hanya untuk pengembangan lokal; gunakan kredensial Reverb yang unik di deployment dan bangun ulang aset setelah mengubah variabel `VITE_*`.

Untuk pengembangan, jalankan aplikasi, Vite, Reverb, worker antrean, dan scheduler di proses terpisah:

```sh
php artisan serve
npm run dev
php artisan reverb:start
php artisan queue:work
php artisan schedule:work
```

Worker antrean diperlukan agar broadcast sampai ke browser; scheduler menjalankan pemeriksaan tenggat setiap menit. Di produksi, jalankan Reverb dan worker sebagai layanan yang selalu aktif, serta atur cron scheduler Laravel untuk menjalankan `php artisan schedule:run` setiap menit. Gunakan HTTPS/WSS di deployment.

## Validasi

Jalankan `php artisan test`.
=======
# Sukarobot-Task-Management
Untuk internal Tim Sukarobot
>>>>>>> 628cc3be06de93f82c5b34488bbf6d3cd20df526
