# Panduan operasional AWS EC2 dan Raspberry Pi

Laravel, MySQL, dan Nginx Inventaris TI berjalan di EC2 Ubuntu. Kamera QR, RC522, LCD, LED, buzzer, dan antrean SQLite berjalan di Raspberry Pi. Jalankan bagian yang sesuai dengan pekerjaan Anda.

- [AWS EC2 dan Laravel](#aws-ec2-dan-laravel)
- [Nginx dan HTTPS](#nginx-dan-https)
- [Raspberry Pi](#raspberry-pi)
- [Diagnosis berdasarkan gejala](#diagnosis-berdasarkan-gejala)

## AWS EC2 dan Laravel

### 1. Masuk dari komputer

Di PowerShell atau terminal komputer, ganti jalur kunci dan `IP_PUBLIK_EC2` dengan nilai dari instance. `ubuntu` adalah akun standar AMI Ubuntu. Gunakan akun yang sesuai jika konfigurasi Anda berbeda.

```powershell
ssh -i "C:/path/kunci-ec2.pem" ubuntu@IP_PUBLIK_EC2
```

`ssh` membuka terminal EC2. `-i` memilih private key lokal. Saat koneksi pertama atau pindah server, cocokkan fingerprint SSH dengan instance yang dimaksud. Ketik `exit` untuk kembali ke terminal komputer. [Panduan SSH AWS EC2](https://docs.aws.amazon.com/AWSEC2/latest/UserGuide/connect-to-linux-instance.html)

Di AWS Console, buka **EC2 → Instances → pilih instance** untuk melihat status, public IPv4 atau DNS, dan Security Group. Situs publik menggunakan inbound HTTP `80` dan HTTPS `443`. Sumber inbound SSH `22` harus mencakup jalur administrator dan jalur deploy GitHub Actions yang digunakan. MySQL lokal cukup diakses dari server. Jika IP publik berubah, periksa DNS dan `EC2_HOST`. Gunakan Elastic IP jika membutuhkan alamat tetap. [Security Group AWS](https://docs.aws.amazon.com/AWSEC2/latest/UserGuide/creating-security-group.html) · [Diagnosis koneksi EC2](https://docs.aws.amazon.com/AWSEC2/latest/UserGuide/TroubleshootingInstancesConnecting.html)

Jika AWS CLI sudah dikonfigurasi di komputer operator, ganti `REGION` dan `INSTANCE_ID` lalu jalankan:

```bash
aws sts get-caller-identity
aws ec2 describe-instances --region REGION --instance-ids INSTANCE_ID --query 'Reservations[].Instances[].{ID:InstanceId,State:State.Name,IP:PublicIpAddress}' --output table
```

Perintah pertama menampilkan identitas AWS yang sedang digunakan. Perintah kedua membaca status dan alamat instance. Perintah pengelolaan Laravel berikutnya dijalankan setelah masuk lewat SSH. [Referensi identitas CLI](https://docs.aws.amazon.com/cli/latest/reference/sts/get-caller-identity.html) · [Referensi describe-instances](https://docs.aws.amazon.com/cli/latest/reference/ec2/describe-instances.html)

### 2. Pindah folder dan kenali proyek

| Perintah di EC2 | Fungsi |
| --- | --- |
| `hostname` dan `whoami` | Menampilkan nama server dan akun terminal. |
| `pwd` | Menampilkan path folder yang sedang aktif. |
| `ls -lah` | Melihat daftar file, termasuk file tersembunyi, ukuran, dan izin. |
| `cd /var/www/asset_management` | Masuk ke folder aplikasi. Jika berbeda, pakai lokasi dari `EC2_APP_PATH`. |
| `ls -l artisan composer.json public/index.php` | Memastikan folder berisi proyek Laravel. |
| `cd ..`, `cd -`, dan `cd ~` | Berpindah ke folder induk, folder sebelumnya, atau home akun. |

Masuk ke folder Laravel sebelum menjalankan `git`, `composer`, `php artisan`, atau membaca path relatif seperti `storage/logs`.

| Lokasi | Fungsi |
| --- | --- |
| `.env` | Konfigurasi domain, kunci aplikasi, database, dan token RFID. |
| `public/` | Folder yang dilayani Nginx. `index.php` adalah pintu masuk Laravel. |
| `public/build/manifest.json` | Daftar file CSS dan JavaScript hasil build Vite. |
| `storage/logs/` | Log Laravel. Nama file mengikuti channel yang dipakai. |
| `storage/app/public/` | Unggahan yang dilayani melalui symlink `public/storage`. |
| `bootstrap/cache/` | Cache konfigurasi dan metadata Laravel. |

### 3. Periksa service, log, dan kapasitas

```bash
cat /etc/os-release
php -v
composer --version
ls -l /run/php/
PHP_FPM="php$(php -r 'echo PHP_MAJOR_VERSION, ".", PHP_MINOR_VERSION;')-fpm"
systemctl is-active nginx mysql "$PHP_FPM"
systemctl status nginx mysql "$PHP_FPM" --no-pager
sudo journalctl -u "$PHP_FPM" -n 60 --no-pager
sudo journalctl -u mysql -n 60 --no-pager
sudo tail -n 60 /var/log/nginx/error.log
ls -lt storage/logs/
sudo tail -f storage/logs/laravel.log
```

`php -v` menampilkan versi CLI. Cocokkan `PHP_FPM` dan socket `/run/php/` dengan vhost sebelum menjalankan perintah FPM. `is-active` memberi status singkat. `status` menampilkan rincian proses, `journalctl` membaca log unit, dan `tail -f` mengikuti log langsung. Tekan **Ctrl+C** untuk keluar dari tampilan log. Jika log Laravel memakai nama harian, pilih file dari hasil `ls -lt`.

Setelah mengubah konfigurasi PHP-FPM, `sudo systemctl reload "$PHP_FPM"` memuat ulang konfigurasinya. Jika service MySQL berhenti, baca lognya dulu lalu gunakan `sudo systemctl start mysql` setelah penyebabnya ditangani.

```bash
free -h
swapon --show
df -h /
du -sh storage public/build
sudo journalctl -k --since '1 hour ago' --no-pager \
  | grep -Ei 'oom|out of memory|killed process'
```

`free` dan `swapon` menunjukkan RAM serta swap. `df` memeriksa disk dan `du` mengukur pemakaian folder. Log kernel membantu mengetahui apakah MySQL dihentikan karena kehabisan memori. `grep` tanpa keluaran berarti tidak ada kecocokan pada periode tersebut.

### 4. Kelola Laravel dan GitHub Actions

| Perintah dari folder Laravel | Fungsi |
| --- | --- |
| `git status --short --branch` dan `git log -1 --oneline` | Lihat branch, perubahan lokal, dan commit yang terpasang. |
| `composer check-platform-reqs --no-dev` | Cocokkan dependensi produksi dengan versi PHP dan ekstensi. |
| `sudo -u www-data php artisan migrate:status` | Periksa migrasi dan koneksi database yang digunakan Laravel. |
| `sudoedit .env` | Edit konfigurasi produksi. Cocokkan `APP_URL` dengan domain HTTPS dan `RFID_API_TOKEN` dengan token di Pi. |
| `sudo -u www-data test -r .env && echo 'File terbaca'` | Cek izin baca web server tanpa mencetak isi `.env`. |
| `sudo -u www-data php artisan config:clear` | Buang cache konfigurasi lama setelah edit `.env`. |
| `sudo -u www-data php artisan config:cache` | Buat ulang cache konfigurasi produksi dengan nilai terbaru. |
| `sudo -u www-data php artisan route:cache` dan `sudo -u www-data php artisan view:cache` | Buat ulang cache route dan template Blade saat diperlukan. |
| `sudo -u www-data php artisan migrate --force` | Terapkan migrasi yang belum berjalan. Gunakan saat deploy atau setelah backup untuk perubahan terencana. |
| `readlink -f public/storage` | Periksa bahwa symlink unggahan mengarah ke `storage/app/public`. |
| `php artisan storage:link` | Buat symlink unggahan jika hilang. Jalankan sebagai akun deploy dengan izin tulis ke folder `public`. |
| `sudo -u www-data php artisan queue:restart` | Minta worker Laravel keluar dengan tertib setelah pekerjaan aktif selesai agar pengelola worker dapat memulainya lagi. |

Untuk memeriksa akses database aplikasi, jalankan `mysql -h 127.0.0.1 -u DB_USER -p DB_NAME -e 'SELECT 1;'` dengan akun dan nama database yang sesuai. `-p` meminta password di terminal.

Buka **GitHub → Actions → CI/CD → Run workflow → main** untuk menjalankan deploy pada commit terbaru. Dari komputer dengan GitHub CLI, perintahnya:

```bash
gh workflow run deploy.yml --repo bgstyn/tugasakhiraset --ref main
gh run list --repo bgstyn/tugasakhiraset --workflow deploy.yml --limit 5
```

Workflow menjalankan tes, membangun Vite di GitHub Actions, mengirim artifact frontend yang cocok dengan SHA, menjalankan migrasi, dan memuat ulang service. Push biasa ke `main` dapat memicu deploy. Penanda commit `[skip deploy]` menjalankan CI tanpa tahap deploy. Untuk deploy manual dengan artifact yang sesuai commit, ikuti [panduan deployment EC2](DEPLOY-EC2.md).

| Secret GitHub Actions | Fungsi |
| --- | --- |
| `EC2_HOST` dan `EC2_USERNAME` | Alamat dan akun SSH server. |
| `EC2_SSH_KEY` | Private key yang cocok dengan public key akun SSH. |
| `EC2_APP_PATH` | Folder Laravel di EC2. |
| `APP_ENV_PRODUCTION` | Isi `.env` awal ketika file belum ada di server. Untuk instalasi aktif, edit `.env` di server. |
| `EC2_KNOWN_HOSTS` | Host key tepercaya yang digunakan oleh workflow backup. |

Backup database bisa diunduh melalui admin atau dijalankan lewat **Actions → Encrypted database backup → Run workflow**. Jadwal workflow adalah 02.00 WIB dan artifact terenkripsi disimpan 30 hari. File upload perlu backup tersendiri. [Workflow deploy](../.github/workflows/deploy.yml) · [Workflow backup](../.github/workflows/database-backup.yml)

`sudo -u www-data php artisan assets:export-qr` menampilkan pratinjau ekspor label. Tambahkan `--asset=KODE_ASET` untuk satu aset dan `--write` untuk membuat batch PNG/SVG di `storage/app/private/qr-exports`. Ekspor membutuhkan `APP_URL` berupa domain publik HTTPS. [Perintah ekspor QR](../app/Console/Commands/ExportAssetQrCodes.php)

## Nginx dan HTTPS

### 1. Cari konfigurasi aktif

```bash
ls -l /etc/nginx/sites-enabled/
readlink -f /etc/nginx/sites-enabled/asset_management
sudo nginx -T 2>&1 \
  | grep -E 'configuration file|server_name|root |fastcgi_pass|client_max_body_size'
sudo nginx -t
```

`readlink` menunjukkan file vhost yang dirujuk. `nginx -T` menampilkan konfigurasi efektif dan `grep` menyaring direktif yang relevan. `nginx -t` memeriksa sintaks dan file yang dirujuk sebelum reload. [Referensi perintah Nginx](https://nginx.org/en/docs/switches.html)

### 2. Contoh vhost untuk pemasangan baru

Buka `sudoedit /etc/nginx/sites-available/asset_management`. Ganti domain `inventaris.example`, path `root`, dan socket PHP-FPM sesuai hasil pemeriksaan. Untuk situs yang telah aktif, gunakan prosedur edit di bagian berikutnya.

```nginx
server {
    listen 80;
    server_name inventaris.example;
    root /var/www/asset_management/public;
    index index.php;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location = /index.php {
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
        fastcgi_param HTTPS $https if_not_empty;
        fastcgi_pass unix:/run/php/php8.5-fpm.sock;
    }

    location ~ \.php(?:$|/) {
        return 404;
    }

    location ~ /\.(?!well-known(?:/|$)) {
        deny all;
    }
}
```

`server_name` memilih domain, `root` menunjuk folder publik, dan `try_files` meneruskan URL yang tidak cocok dengan file statis ke Laravel. `fastcgi_pass` menghubungkan Nginx ke PHP-FPM. Pada contoh ini nginx hanya meneruskan `index.php` ke PHP. [Referensi FastCGI Nginx](https://nginx.org/en/docs/http/ngx_http_fastcgi_module.html)

Untuk mengaktifkan vhost baru, jalankan setelah memastikan symlink belum ada:

```bash
sudo ln -s /etc/nginx/sites-available/asset_management \
  /etc/nginx/sites-enabled/asset_management
sudo nginx -t && sudo systemctl reload nginx
```

Pipeline mengharapkan vhost bernama `/etc/nginx/sites-enabled/asset_management`, satu direktif `root` ke folder `public`, dan satu versi socket FPM. Skrip deploy mengatur Nginx `16M` dan batas minimum PHP `5M` per file serta `16M` per POST. Batas validasi aplikasi tetap berlaku, termasuk JPEG Pi maksimal `512 KiB`. [Skrip pengaturan unggahan](../scripts/configure-upload-limits.py)

### 3. Edit konfigurasi dan atur HTTPS

Pada vhost aktif, buat backup di luar `sites-enabled`. Jika hasil `readlink -f` berbeda dari path berikut, sesuaikan file yang diedit.

```bash
sudo cp -a /etc/nginx/sites-available/asset_management \
  "/etc/nginx/sites-available/asset_management.bak-$(date +%Y%m%d-%H%M%S)"
sudoedit /etc/nginx/sites-available/asset_management
sudo nginx -t && sudo systemctl reload nginx
```

`cp -a` menyimpan konfigurasi lama dan metadatanya. `sudoedit` membuka file dengan editor akun. `&&` memastikan reload hanya berjalan jika pemeriksaan berhasil. Jika perubahan salah, pulihkan salinan vhost yang sesuai, ulangi `nginx -t`, lalu reload.

Ganti domain contoh. Perintah Certbot hanya berlaku jika sertifikat dikelola dengan Certbot. Untuk instalasi pertama lewat plugin Nginx, pastikan DNS mengarah ke EC2 dan HTTP publik dapat dijangkau. [Panduan Certbot](https://certbot.eff.org/instructions)

```bash
DOMAIN='inventaris.example'
getent ahostsv4 "$DOMAIN"
sudo certbot certificates
# Penerbitan dan pemasangan sertifikat pertama
sudo certbot --nginx -d "$DOMAIN"
sudo nginx -t
curl -sS -o /dev/null -w 'Health HTTP %{http_code}\n' "https://$DOMAIN/up"
curl -sS -I "https://$DOMAIN/login"
# Uji proses pembaruan sertifikat
sudo certbot renew --dry-run
```

`getent` memeriksa resolusi DNS, `certbot certificates` menampilkan sertifikat dan masa berlaku, dan `--nginx -d` memasang HTTPS untuk domain tersebut. `/up` memeriksa respons Laravel dan `/login` memeriksa header halaman. Cocokkan `APP_URL` dengan HTTPS yang sudah aktif, lalu perbarui cache Laravel.

## Raspberry Pi

### 1. Masuk dan pindah folder

Dari komputer yang bisa menjangkau Pi, jalankan `ssh AKUN_PI@IP_PI` dengan akun dan IP yang sesuai. Dari desktop Pi, buka Terminal. Jalankan sebagai pemilik service scanner:

```bash
hostname
hostname -I
whoami
cd ~/raspi_asset_iot
pwd
ls -l app.py hardware_test.py systemd/asset-iot@.service
PI_UNIT="asset-iot@$(id -un).service"
systemctl show "$PI_UNIT" -p User -p WorkingDirectory -p ExecStart
PI_PY=/usr/bin/python3
if [ -x .venv/bin/python ]; then PI_PY=.venv/bin/python; fi
"$PI_PY" --version
```

`hostname -I` menunjukkan IP lokal Pi. `PI_UNIT` menggunakan nama akun terminal. `systemctl show` memberikan folder dan interpreter yang benar-benar dipakai unit. Sesuaikan `PI_PY` dengan `ExecStart` bila berbeda. Set ulang variabel saat membuka terminal baru.

### 2. Instalasi pertama dan konfigurasi

| Perintah di Pi | Fungsi |
| --- | --- |
| `bash install.sh` | Pasang dependensi proyek via APT dan buat `.env` bila belum ada. Jalankan dari folder aplikasi sebagai akun biasa. |
| `sudo raspi-config` | Buka **Interface Options** untuk mengaktifkan **SPI** bagi RC522 dan **I2C** bagi LCD. Ikuti permintaan reboot jika tampil. |
| `sudo usermod -aG gpio,spi,i2c,video "$(id -un)"` | Tambahkan akses perangkat ke akun scanner. Login ulang agar grup berlaku. |
| `id` | Lihat akun dan grup yang aktif di terminal. |
| `nano .env` | Edit konfigurasi. Simpan dengan **Ctrl+O**, **Enter**, lalu **Ctrl+X** untuk keluar. |

Di `.env` Pi, isi `API_BASE_URL=https://DOMAIN_AKTIF/api` dan samakan `API_TOKEN` dengan `RFID_API_TOKEN` di Laravel. `CAMERA_INDEX=0` menunjuk ke `/dev/video0`. `CAMERA_STREAM_ENABLED` mengatur upload pratinjau dan `CAMERA_ENABLED` mengatur kamera scanner. Cocokkan GPIO, format UID, dan `DB_PATH` dengan pemasangan. Restart service untuk memuat ulang `.env`. [Konfigurasi Raspberry Pi](https://www.raspberrypi.com/documentation/computers/configuration.html) · [Template konfigurasi scanner](../raspi_asset_iot/.env.example)

Untuk pemasangan unit standar pertama kali, cocokkan file unit dengan folder dan interpreter. Jika Pi memakai `.venv`, pakai `ExecStart` yang sesuai pada unit atau override instance.

```bash
sudo install -m 0644 systemd/asset-iot@.service /etc/systemd/system/asset-iot@.service
sudo systemctl daemon-reload
sudo systemctl enable --now "$PI_UNIT"
systemctl is-enabled "$PI_UNIT"
```

`install` menyalin file unit. `daemon-reload` membaca ulang definisi unit. `enable --now` mengaktifkan boot otomatis dan memulai scanner sekarang. Untuk unit yang sudah ada, cek dengan `systemctl cat "$PI_UNIT"` sebelum mengubahnya. [Unit systemd scanner](../raspi_asset_iot/systemd/asset-iot@.service)

### 3. Kendalikan service dan baca log

| Perintah di Pi | Fungsi |
| --- | --- |
| `systemctl status "$PI_UNIT" --no-pager` | Periksa proses dan log startup. |
| `systemctl is-active "$PI_UNIT"` | Tampilkan status singkat scanner. |
| `sudo systemctl start "$PI_UNIT"` | Mulai scanner ketika sedang berhenti. |
| `sudo systemctl stop "$PI_UNIT"` | Hentikan scanner sebelum memakai kamera atau GPIO secara manual. |
| `sudo systemctl restart "$PI_UNIT"` | Jalankan ulang scanner setelah perubahan Python atau `.env`. Reboot tidak diperlukan. |
| `sudo journalctl -u "$PI_UNIT" -n 60 --no-pager` | Tampilkan 60 baris log terakhir. |
| `sudo journalctl -u "$PI_UNIT" -f -n 20` | Pantau log saat memindai QR atau RFID. Tekan **Ctrl+C** untuk keluar dari tampilan log. |
| `sudo journalctl -u "$PI_UNIT" -b --no-pager` | Tampilkan log sejak boot terakhir. |

### 4. Uji perangkat dan API

```bash
"$PI_PY" app.py --diagnose
"$PI_PY" app.py --queue-stats
v4l2-ctl --list-devices
ls -l /dev/spidev* /dev/i2c-* /dev/video*
```

`--diagnose` memeriksa konfigurasi, dependensi, dan node perangkat tanpa membuka GPIO. `--queue-stats` menampilkan `pending` (menunggu kirim), `success` (dikonfirmasi), dan `rejected` (ditolak server). `v4l2-ctl` menunjukkan perangkat dan indeks kamera.

Hentikan service sebelum tes hardware. Jalankan satu perintah per sesi tes. Tekan **Ctrl+C** untuk tes yang terus berjalan, lalu lanjutkan ke komponen berikutnya.

```bash
sudo systemctl stop "$PI_UNIT"
"$PI_PY" hardware_test.py camera
"$PI_PY" hardware_test.py rfid
"$PI_PY" hardware_test.py switch
"$PI_PY" hardware_test.py lcd
"$PI_PY" hardware_test.py led
"$PI_PY" hardware_test.py buzzer
sudo systemctl start "$PI_UNIT"
```

| Tes | Hasil yang dicari |
| --- | --- |
| `camera` | Webcam membuka dan terminal mencetak isi QR. |
| `rfid` | RC522 mencetak UID tag. |
| `switch` | Posisi berpindah antara `check` dan `register`. |
| `lcd`, `led`, dan `buzzer` | Tampilan, warna, serta bunyi sesuai konfigurasi dan rangkaian yang sudah diverifikasi. |

`"$PI_PY" app.py` memulai scanner di foreground. Pakai saat service berhenti, akhiri dengan **Ctrl+C**, lalu mulai unit lagi. Untuk cek koneksi dan token tanpa memindai, gunakan [uji API dari terminal Raspberry Pi](API-POSTMAN.md#pengujian-dari-terminal-raspberry-pi). Di mode **Cek**, uji satu QR dan satu tag yang aktif. Di mode **Daftar**, scanner memasangkan UID ke aset yang sudah dibuat. [Panduan scanner](../raspi_asset_iot/README.md)

### 5. Update program dan backup antrean

1. Periksa `WorkingDirectory` dan `ExecStart`, lalu hentikan scanner dengan `sudo systemctl stop "$PI_UNIT"`.
2. Backup file program, `.env`, dan antrean SQLite. Blok berikut memakai path bawaan `data/queue.sqlite3`. Ganti path tersebut bila `DB_PATH` instalasi Anda berbeda.
3. Salin versi program yang sudah diperiksa sambil mempertahankan `.env`, direktori antrean, serta interpreter aktif. Jalankan `sudo systemctl daemon-reload` hanya jika definisi unit ikut berubah.
4. Jalankan `sudo systemctl start "$PI_UNIT"`. Periksa log startup, statistik antrean, dan hasil scan aset uji.

```bash
umask 077
PI_BACKUP="$HOME/asset-iot-backups/$(date +%Y%m%d-%H%M%S)"
mkdir -p "$PI_BACKUP"
cp -p .env "$PI_BACKUP/raspi.env"
sqlite3 -readonly data/queue.sqlite3 ".backup '$PI_BACKUP/queue.sqlite3'"
tar -czf "$PI_BACKUP/program.tar.gz" ./*.py install.sh systemd
```

`umask 077` membatasi akses backup baru. `cp -p` menyalin konfigurasi, `sqlite3 .backup` membuat salinan antrean yang konsisten, dan `tar` mengarsipkan program. Bila perlu rollback, pulihkan file program yang relevan dan pertahankan antrean terkini agar transaksi baru tetap ada. [Backup dan rollback Pi](AUDIT-RASPI-RELIABILITY.md#penerapan-dan-backup)

Contoh menyalin program Python dari **komputer** setelah service berhenti dan backup berhasil. Jalankan dari root checkout repo yang sudah diperiksa. `scp` menyalin keenam file program ke folder aplikasi Pi. Ganti akun, IP, atau folder tujuan sesuai pemasangan.

```powershell
scp raspi_asset_iot/app.py raspi_asset_iot/api.py raspi_asset_iot/config.py raspi_asset_iot/core.py raspi_asset_iot/hardware.py raspi_asset_iot/hardware_test.py AKUN_PI@IP_PI:~/raspi_asset_iot/
```

## Diagnosis berdasarkan gejala

| Gejala | Pemeriksaan pertama |
| --- | --- |
| SSH EC2 timeout | Lihat status instance, alamat tujuan, dan sumber inbound SSH `22` di Security Group. |
| Website tidak bisa dibuka | Cek DNS, inbound `80/443`, dan status Nginx. |
| `502 Bad Gateway` | Cek service PHP-FPM serta socket di vhost dan `/run/php/`. |
| `500 Internal Server Error` | Baca log Laravel dan Nginx. Cek database, Composer, izin `.env`, dan cache. |
| CSS hilang atau manifest error | Cek `public/build/manifest.json` dan hasil deployment GitHub Actions. |
| `413 Request Entity Too Large` | Cek batas ukuran request Nginx, konfigurasi upload PHP, dan validasi Laravel. |
| Pi offline di dashboard | Cek service, log heartbeat, dan contoh GET bertoken pada panduan API. |
| API Pi merespons `401` | Cocokkan kedua token. Jika konfigurasi berubah, perbarui cache Laravel dan restart scanner. |
| `QR TIDAK TERBACA` | Kamera gagal membaca isi QR. Cek log dan tes `hardware_test.py camera` setelah service dihentikan. |
| `GAGAL POST DATA` atau `ANTREAN` | Periksa koneksi ke Laravel dan statistik antrean Pi untuk melihat transaksi yang belum terkirim. |

Panduan terkait [setup Ubuntu 26.04](VPS-UBUNTU-26.md), [deployment EC2](DEPLOY-EC2.md), dan [tes API](API-POSTMAN.md).
