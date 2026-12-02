# VPS baru Ubuntu 26.04 — 3 Desember 2026

Server baru teridentifikasi sebagai Ubuntu 26.04.1 LTS, codename `resolute`. Paket PHP bawaan adalah 8.5. Perintah khusus `php8.3-*` untuk Ubuntu 24.04 tidak tersedia pada repositori bawaan ini. Ini pemasangan baru dengan database kosong, sesuai keputusan pengguna; bukan restore data EC2 lama.

## Kompatibilitas aplikasi

- Batas PHP proyek sekarang `^8.3`. OpenSpout diperbarui dari 4.28.5 ke 4.32.0, yang secara eksplisit mendukung PHP 8.3, 8.4 dan 8.5.
- Dependency lain tetap pada versi lock sebelumnya. Jangan memakai `--ignore-platform-reqs` atau mengedit berkas vendor untuk memaksa runtime.
- CI menjalankan seluruh tes PHP pada 8.3 dan 8.5. Frontend dibangun satu kali pada job 8.5; deployment menunggu kedua job lulus. Tes Pi dan skrip juga tetap dijalankan.
- Tidak ada perubahan skema, endpoint, format Excel, GPIO, atau program Pi untuk pembaruan kompatibilitas ini. Batas minimum lama PHP 8.2 tidak lagi berlaku untuk checkout terbaru.

## Instalasi paket

Jalankan sebagai root, atau tambahkan sudo jika menggunakan akun administrator biasa:

```bash
apt update
apt install -y nginx mysql-server composer git unzip curl python3 snapd \
  php8.5-cli php8.5-fpm php8.5-mysql php8.5-mbstring \
  php8.5-xml php8.5-curl php8.5-zip php8.5-gd \
  php8.5-bcmath php8.5-intl php8.5-gmp php8.5-sqlite3
systemctl enable --now nginx mysql php8.5-fpm
php -v
composer --version
systemctl is-active nginx mysql php8.5-fpm
ls -l /run/php/php8.5-fpm.sock
```

Pada konfigurasi Nginx gunakan `fastcgi_pass unix:/run/php/php8.5-fpm.sock;`, bukan socket 8.3. Root tetap `/var/www/asset_management/public`; konfigurasi aktif harus bernama `/etc/nginx/sites-enabled/asset_management`, sesuai skrip upload. Skrip konfigurasi unggahan sudah membaca versi FPM dari socket vhost, termasuk 8.5. CLI dan FPM harus sama-sama memakai 8.5 agar reload deployment sesuai.

## GitHub dan pemasangan pertama

1. Siapkan database `asset_management` dan user MySQL terbatas ke database tersebut. Clone repo sebagai akun SSH deploy ke `/var/www/asset_management` **sebelum** menjalankan workflow: folder harus ada ketika `.env` pertama dibuat.
2. Siapkan domain/DNS, Nginx dan HTTPS. Pasang public key SSH yang cocok dengan `EC2_SSH_KEY` pada akun deploy; port SSH workflow masih 22. Akun membutuhkan akses sudo noninteraktif sesuai skrip. Penggunaan root langsung mengikuti pilihan akun pengguna, bukan persyaratan Laravel.
3. Perbarui secrets `EC2_HOST`, `EC2_USERNAME`, `EC2_SSH_KEY`, `EC2_APP_PATH`, dan `APP_ENV_PRODUCTION`. Nama EC2 dapat dipertahankan untuk VPS lain.
4. Di secret env, sesuaikan `APP_URL`, `DB_CONNECTION=mysql`, host/port/nama/user/password database, cookie HTTPS dan token RFID. `APP_KEY` harus terisi. Jangan membuat `.env` dari `.env.example` di VPS; workflow memakai secret hanya ketika `.env` belum ada.
5. Jalankan **Actions → CI/CD → Run workflow → main** setelah server siap. Trigger manual baru ini menjalankan tes/build dan deploy. Push biasa ke main tetap auto-deploy. Commit dengan penanda `[skip deploy]` hanya menjalankan CI; gunakan Run workflow untuk deploy kemudian, bukan Re-run pada event push yang masih mengandung penanda tersebut.
6. Sesudah deploy, atur `.env` menjadi owner akun deploy, group `www-data`, mode 640. Jalankan `composer check-platform-reqs --no-dev`, `php artisan migrate:status`, periksa CSS/JS dan login HTTPS. Buat administrator dengan password sendiri, tanpa seeder demo/default password.
7. Setelah website siap, ubah `API_BASE_URL=https://DOMAIN_BARU/api` dan token pada Pi. Arsipkan dan tinjau antrean lama sebelum menghubungkannya ke database baru: ID/data server baru bukan kelanjutan database lama. Jangan otomatis menghapus antrean.

Database, unggahan lama dan akun tidak tersedia dari GitHub. Buat aset/pasangan RFID baru sesuai kebutuhan. Label cetak yang memuat domain lama harus diganti atau domain lama diarahkan ulang jika masih dikuasai.

## Pengujian dan rollback

Jalankan `composer validate --strict`, `composer check-platform-reqs`, serta `php artisan test --env=testing` dengan SQLite terisolasi. Tes Excel membaca XLSX kembali untuk memeriksa isi, tipe data, filter, format, batch 501 aset dan cleanup. CI membuktikan runtime PHP 8.5 sebenarnya; hasil tes lokal PHP 8.3 tidak dianggap bukti runtime 8.5.

Rollback dependency lama membutuhkan PHP 8.3/8.4; jangan mengembalikan lock OpenSpout 4.28.5 pada PHP 8.5. Tidak ada migrasi yang perlu di-rollback pada perubahan kompatibilitas ini. Pertahankan `.env`, database dan unggahan. Backup otomatis database/unggahan terjadwal belum dibuat oleh perubahan ini dan perlu disiapkan pada VPS yang sudah aktif.

Referensi primer: [paket Ubuntu Resolute](https://packages.ubuntu.com/resolute/php/php-fpm), [OpenSpout 4.32.0](https://github.com/openspout/openspout/blob/v4.32.0/composer.json).
