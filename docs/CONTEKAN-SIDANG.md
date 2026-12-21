# Contekan sidang Inventaris TI

## AWS EC2, Laravel, dan web server

| Tempat | Perintah | Fungsi |
| --- | --- | --- |
| Laptop | `ssh -i "C:/path/kunci-ec2.pem" ubuntu@IP_PUBLIK_EC2` | Masuk ke EC2. Ganti path kunci, akun jika berbeda, dan alamat IP. |
| EC2 | `hostname` · `whoami` · `pwd` | Pastikan server, akun, dan folder yang sedang dipakai. |
| EC2 | `cd /var/www/asset_management` · `ls -lah` | Masuk ke proyek Laravel dan lihat isinya. Gunakan path deploy aktual jika berbeda. |
| EC2 | `cd ..` · `cd -` · `cd ~` | Pindah ke folder induk, folder sebelumnya, atau direktori home. |
| Folder Laravel | `git log -1 --oneline` | Lihat versi kode yang terpasang. |
| EC2 | `systemctl is-active nginx mysql` | Cek bahwa Nginx dan MySQL berstatus `active`. |
| EC2 | `ls -l /run/php/` · `systemctl is-active php8.5-fpm` | Cek socket dan PHP-FPM. Ganti `8.5` jika versi server berbeda. |
| EC2 | `curl -sS -o /dev/null -w 'HTTP %{http_code}\n' https://DOMAIN_AKTIF/up` | Cek Laravel melalui HTTPS. Harapkan `HTTP 200`. |
| EC2 | `sudo nginx -t` | Periksa sintaks konfigurasi Nginx. |
| EC2 | `readlink -f /etc/nginx/sites-enabled/asset_management` | Cari file konfigurasi vhost yang aktif. |
| EC2 | `sudoedit /etc/nginx/sites-available/asset_management` | Edit vhost jika diperlukan. Sesuaikan nama file dengan hasil `readlink`. `server_name` berisi domain, `root` menunjuk ke `public/`, dan `fastcgi_pass` menunjuk ke socket PHP-FPM. |
| EC2 | `sudo nginx -t && sudo systemctl reload nginx` | Cek konfigurasi, lalu terapkan jika valid. |
| Folder Laravel | `sudo -u www-data php artisan migrate:status` | Lihat status migrasi dan pastikan Laravel dapat mengakses database. |
| Folder Laravel | `sudo tail -n 30 storage/logs/laravel.log` | Lihat error Laravel terbaru. Jika file berbeda, cari namanya dengan `ls -lt storage/logs/`. |

## Database MySQL di EC2

| Tempat | Perintah | Fungsi |
| --- | --- | --- |
| Folder Laravel | `grep -E -e '^DB_HOST=' -e '^DB_PORT=' -e '^DB_DATABASE=' -e '^DB_USERNAME=' .env` | Cari host, port, nama database, dan user tanpa menampilkan password. Jika izin baca ditolak, pakai akun operator yang berwenang. |
| EC2 | `mysql -h 127.0.0.1 -P 3306 -u USER_DATABASE -p NAMA_DATABASE` | Login memakai akun database. Ganti host, port, user, dan nama database sesuai konfigurasi. Password diminta setelah menekan Enter. |
| EC2, alternatif admin | `sudo mysql` | Masuk lewat socket jika MySQL Ubuntu mengizinkan autentikasi admin lokal. |
| Prompt `mysql>` | `SHOW DATABASES;` | Lihat database yang dapat diakses. |
| Prompt `mysql>` | `USE asset_management;` · `SELECT DATABASE();` | Pilih dan cek database yang aktif. Sesuaikan `asset_management` dengan nilai `DB_DATABASE`. |
| Prompt `mysql>` | `SHOW TABLES;` · `DESCRIBE assets;` | Lihat daftar tabel dan struktur tabel aset. |
| Prompt `mysql>` | `SELECT COUNT(*) AS total_aset FROM assets;` | Tunjukkan jumlah aset. |
| Prompt `mysql>` | `SELECT asset_id, name, status, rfid_status FROM assets ORDER BY id DESC LIMIT 5;` | Tunjukkan kode, nama, status aset, dan status RFID. |
| Prompt `mysql>` | `SELECT asset_id, name, rfid_status FROM assets WHERE asset_id = 'KODE_ASET_UJI';` | Cari satu aset demo. Ganti `KODE_ASET_UJI` dengan kode yang dipindai. |
| Prompt `mysql>` | `SELECT id, source, JSON_UNQUOTE(JSON_EXTRACT(asset, '$.asset_id')) AS kode_aset FROM asset_scan_checks ORDER BY id DESC LIMIT 5;` | Tunjukkan hasil cek terbaru. Kolom `source` membedakan `qr` dan `rfid`. |
| Prompt `mysql>` | `SELECT ticket_number, priority, status FROM maintenance_tickets ORDER BY id DESC LIMIT 5;` | Tunjukkan contoh tiket tanpa membuka data pelapor. |
| Prompt `mysql>` | `EXIT;` | Kembali ke terminal EC2. |

## Raspberry Pi dan antrean SQLite

| Tempat | Perintah | Fungsi |
| --- | --- | --- |
| Laptop | `ssh AKUN_PI@IP_PI` | Masuk ke Pi dari jaringan yang dapat menjangkaunya. |
| Pi | `hostname -I` · `cd ~/raspi_asset_iot` · `pwd` | Lihat alamat Pi dan masuk ke folder scanner. |
| Pi | `PI_UNIT="asset-iot@$(id -un).service"` | Pilih nama unit sesuai akun pemilik scanner. Jalankan sekali per sesi terminal. |
| Pi | `systemctl show "$PI_UNIT" -p ExecStart -p WorkingDirectory` | Lihat interpreter Python dan folder yang benar-benar dipakai service. |
| Pi | `systemctl is-enabled "$PI_UNIT"` · `systemctl is-active "$PI_UNIT"` | Cek apakah scanner aktif saat boot dan sedang berjalan. |
| Pi | `sudo journalctl -u "$PI_UNIT" -f -n 15` | Pantau log saat demo. Tekan **Ctrl+C** untuk keluar dari tampilan log. |
| Pi | `sudo systemctl restart "$PI_UNIT"` | Muat ulang scanner setelah perubahan kode atau konfigurasi. |
| Pi | `sudo systemctl stop "$PI_UNIT"` · `sudo systemctl start "$PI_UNIT"` | Hentikan sebelum tes hardware manual. Mulai kembali setelah tes. |
| Folder scanner | `.venv/bin/python app.py --diagnose` | Cek dependensi dan perangkat. Jika `ExecStart` memakai Python sistem, ganti `.venv/bin/python` dengan `/usr/bin/python3`. |
| Folder scanner | `.venv/bin/python app.py --queue-stats` | Lihat jumlah scan menunggu (`pending`), berhasil (`success`), dan ditolak (`rejected`). Gunakan interpreter dari `ExecStart`. |
| Folder scanner | `sqlite3 -readonly -header -column data/queue.sqlite3 "SELECT kind, state, attempts FROM events ORDER BY created_at DESC LIMIT 5;"` | Baca antrean lokal tanpa mengubahnya. Ganti path file jika `DB_PATH` berbeda. |
| Folder scanner | `.venv/bin/python hardware_test.py camera` · `.venv/bin/python hardware_test.py rfid` | Uji pembacaan QR atau UID secara terpisah. Hentikan unit dulu, jalankan salah satu tes, lalu tekan **Ctrl+C** jika masih berjalan. |

## Urutan demo

| Langkah | Aksi | Hasil yang ditunjukkan |
| --- | --- | --- |
| 1 | Cek `/up`, login web, lalu buka **Cek aset**. | Website aktif dan halaman riwayat siap dilihat. |
| 2 | Pantau `journalctl`. Pindah switch ke mode **Cek**, lalu arahkan QR aset demo ke webcam. | LCD `ASET TERDAFTAR`, log `status=confirmed`, dan aset muncul di riwayat. |
| 3 | Tempel RFID aktif. Jalankan query `asset_scan_checks` di atas. | Riwayat menampilkan kode aset dan sumber `qr` atau `rfid`. |
| 4, jika diminta | Di Postman, pilih **GET** `https://DOMAIN_AKTIF/api/rfid/sync`. Pada **Headers**, isi `Accept: application/json` dan `X-API-Token: {{rfid_api_token}}`. Klik **Send**. | Tunjukkan `200 OK` dan array `data`. Ambil token dari environment lokal Postman. |
| Referensi | [Panduan Postman](API-POSTMAN.md) · [Panduan AWS dan Pi](OPERASIONAL-AWS-DAN-RASPI.md) | Detail instalasi, konfigurasi, dan diagnosis. |
