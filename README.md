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

## Validasi

Jalankan `php artisan test`.
