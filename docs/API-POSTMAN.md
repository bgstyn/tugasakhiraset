# Panduan uji API Inventaris TI

Panduan ini memuat seluruh 10 endpoint `/api`, cara login untuk menguji endpoint web, dan pengujian langsung dari terminal Raspberry Pi. CRUD aset, lokasi, tiket, dan persetujuan melayani formulir web dan tidak memiliki REST API tersendiri.

Mulai dari [tes koneksi dan token](#2-kirim-request-pertama), lanjut ke [scan QR dan RFID](#4-scan-qr-atau-rfid), atau langsung ke [terminal Raspberry Pi](#pengujian-dari-terminal-raspberry-pi).

## Pengujian di Postman

### 1. Buat dan pilih environment

1. Buka aplikasi **Postman Desktop** dan pilih workspace yang akan dipakai.
2. Klik **+** di sidebar, lalu pilih **Environments**. Beri nama `Inventaris TI - Uji`.
3. Di baris bawah tabel environment, klik **Add variable**. Isi kolom **Variable** dengan `base_url`.
4. Isi kolom **Value** dengan alamat Laravel tanpa akhiran `/api` atau garis miring di akhir. Contoh lokal di komputer yang menjalankan Laravel adalah `http://127.0.0.1:8773`. Gunakan alamat yang sesuai dengan server yang ingin diuji.
5. Klik **Add variable** lagi. Isi **Variable** dengan `rfid_api_token` dan **Value** dengan nilai `RFID_API_TOKEN` pada server itu. Klik ikon **Secure** agar nilainya disamarkan. Pada versi Postman yang menampilkan **Current value** dan **Initial value**, isi **Current value**. Simpan token di nilai lokal saja.
6. Klik selector environment di kanan atas, lalu pilih **Inventaris TI - Uji**. Siapkan kode inventaris, UID aktif, dan ID numerik aset demo untuk langkah berikutnya. [Environment Postman](https://learning.postman.com/docs/use/send-requests/variables/managing-environments) · [Variabel environment](https://learning.postman.com/docs/use/send-requests/variables/environment-variables)

Gunakan aset demo di lokal atau staging untuk pairing, sinkronisasi, dan perubahan status. Cek yang berhasil menambah riwayat. Heartbeat, frame, dan UID simulasi mengganti data terbaru yang terlihat di dashboard.

### 2. Kirim request pertama

1. Klik **+** di area tab Postman, lalu pilih **HTTP**.
2. Pilih metode **GET** di sebelah kiri kolom URL.
3. Isi URL dengan `{{base_url}}/up`, lalu klik **Send**. Di panel respons, pastikan status `200`. Ini menunjukkan aplikasi dapat dijangkau dari Postman.
4. Buka tab request HTTP baru, pilih **GET**, lalu isi URL `{{base_url}}/api/rfid/sync`.
5. Klik tab **Headers**. Isi dua baris berikut dan pastikan kotak di kiri setiap baris tercentang.

   | Key | Value |
   | --- | --- |
   | `Accept` | `application/json` |
   | `X-API-Token` | `{{rfid_api_token}}` |

6. Klik tab **Settings** pada request, lalu aktifkan **Disable cookie jar** untuk memastikan pengujian memakai token perangkat. Klik **Send**.
7. Di panel respons, lihat status di atas **Body**. Hasil normal adalah `200 OK` dengan `"success": true` dan array `data`. Array kosong berarti belum ada aset dengan UID, bukan kegagalan koneksi.
8. Untuk menguji penolakan autentikasi, hapus centang baris `X-API-Token` pada request tersebut, pastikan tab **Authorization** menggunakan **No Auth**, lalu klik **Send**. Harapkan `401`. Centang kembali header token sebelum meneruskan. [Request HTTP](https://learning.postman.com/docs/use/send-requests/create-requests/request-basics) · [Cookie jar Postman](https://learning.postman.com/docs/use/send-requests/response-data/cookies)

### 3. Cari aset dan validasi UID

1. Buka request HTTP baru dengan metode **GET** dan URL `{{base_url}}/api/rfid/asset`. Tambahkan kedua header dari langkah 2.
2. Klik tab **Params**. Pada baris baru, isi **Key** dengan `rfid_uid` dan **Value** dengan UID aktif milik aset uji. Klik **Send**.
3. Di **Body** respons, cocokkan `data.asset_id` dan `data.rfid_status`. Ulangi dengan UID yang tidak terdaftar untuk melihat `404`, lalu kembalikan UID aktif.
4. Buka request baru. Pilih **POST**, isi `{{base_url}}/api/rfid/validate`, dan tambahkan kedua header perangkat.
5. Klik **Body**, pilih **raw**, lalu ubah jenisnya dari **Text** ke **JSON**. Salin contoh [validasi RFID](#contoh-request-yang-bisa-disalin) dan ganti UID-nya. Klik **Send**.
6. Cocokkan hasilnya. `200` berarti UID aktif, `404` berarti UID belum terdaftar, dan `409 RFID_INACTIVE` berarti tag ada tetapi nonaktif. [Params dan Body di Postman](https://learning.postman.com/docs/use/send-requests/create-requests/parameters)

### 4. Scan QR atau RFID

1. Buka request HTTP baru, pilih **POST**, lalu isi URL `{{base_url}}/api/rfid-scan`.
2. Di **Headers**, tambahkan dua header perangkat dan tambahkan `Idempotency-Key` dengan nilai `{{$guid}}`.
3. Di **Body → raw → JSON**, salin contoh **Scan QR** di bawah dan ganti `ASET-DEMO-01` dengan kode inventaris yang aktif. Untuk scan RFID, gunakan body dengan `rfid_uid` saja.
4. Klik **Send**. Di respons `200`, cocokkan `data.asset_id`, lalu lihat `source`, `scan_id`, dan `history.id`.
5. Buka request baru, pilih **GET**, isi `{{base_url}}/api/rfid/latest-scan`, tambahkan kedua header perangkat, dan klik **Send** dalam sekitar 120 detik. Cocokkan `data.scan_id` dengan hasil sebelumnya. Pi yang sedang aktif bisa memasukkan scan lain sebagai hasil terbaru.
6. Untuk uji pengiriman ulang, edit `Idempotency-Key` pada tab scan menjadi **satu UUID tetap yang baru**. Di PowerShell, generate nilainya dengan `[guid]::NewGuid().ToString()`. Kirim body yang sama dua kali. Pastikan `scan_id` dan `history.id` sama, lalu ubah kode aset sambil mempertahankan UUID dan klik **Send** lagi. Harapkan `409`. Kembalikan header ke `{{$guid}}` setelah selesai.

### 5. Uji UID mentah, heartbeat, dan kamera

| Yang diuji | Klik dan isi di Postman | Hasil yang dicek |
| --- | --- | --- |
| UID mentah | Buka **+ → HTTP**. Pilih **POST**, isi `{{base_url}}/api/rfid/read`, tambahkan dua header perangkat di **Headers**, lalu pilih **Body → raw → JSON**. Isi contoh **Kirim UID mentah** di bawah dan klik **Send**. | `200` dengan `success: true`. Setelah login web, ambil `GET /assets/scan/latest-rfid` dalam sekitar 30 detik untuk melihat UID. |
| Heartbeat | Buka **+ → HTTP**. Pilih **POST**, isi `{{base_url}}/api/raspi/heartbeat`, tambahkan dua header perangkat, lalu pilih **Body → raw → JSON**. Isi contoh **Heartbeat** di bawah dan klik **Send**. | `200` dengan `success: true`. Setelah login web, lihat `online: true` dari `GET /raspi/status` dalam 35 detik. |
| Upload JPEG | Buka **+ → HTTP**. Pilih **POST**, isi `{{base_url}}/api/raspi/frame`, dan tambahkan dua header perangkat. Klik **Body → form-data**. Isi **Key** dengan `frame`, buka pilihan jenis pada baris itu dan klik **File**. Pada kolom **Value**, pilih file JPEG lokal maksimal 512 KiB, lalu klik **Send**. | `200` dengan `success: true`. Setelah login web, panggil `GET /assets/scan/live-frame` dalam 15 detik. Periksa `Content-Type: image/jpeg` dan `X-Raspi-Status: online`. |

Siapkan tab endpoint web terlebih dahulu sebelum mengirim simulasi karena datanya berumur pendek. Pada upload JPEG, biarkan Postman mengisi `Content-Type` untuk multipart. [Mengirim file lewat form-data](https://learning.postman.com/docs/use/send-requests/create-requests/parameters#form-data)

### 6. Uji pairing dan sinkronisasi pada aset demo

1. Buka **+ → HTTP**, pilih **POST**, lalu isi `{{base_url}}/api/rfid/register`.
2. Klik **Headers** dan masukkan kedua header perangkat serta `Idempotency-Key: {{$guid}}`.
3. Klik **Body → raw → JSON**. Salin contoh **Pairing RFID** di bawah, ganti kode dengan aset demo yang belum berpasangan, dan ganti UID dengan UID demo yang belum digunakan. Klik **Send**. Setelah mendapat `200`, periksa pasangan baru lewat langkah 3.
4. Buka request baru. Pilih **POST** dan isi `{{base_url}}/api/rfid/sync`. Klik **Headers** dan tambahkan kedua header perangkat.
5. Klik **Body → raw → JSON**. Salin contoh **Sinkronisasi RFID** di bawah. Gunakan aset demo lain dan UID yang belum digunakan. Klik **Send**.
6. Lihat jumlah pembaruan di `message`. Cocokkan hasilnya lewat `GET /api/rfid/sync`. Request terakhir ini memakai **GET** dan tab **Body** dibiarkan **none**.

## API perangkat Raspberry Pi

Program Pi mengirim `X-API-Token` dan `Accept: application/json`. Di Postman, **Authorization → Bearer Token** dengan nilai `{{rfid_api_token}}` juga bisa digunakan. Gunakan satu cara autentikasi per request. Middleware juga mengenali `api_token` dalam input, tetapi header menghindari token tercatat di URL. Payload JSON memakai `Content-Type: application/json`. Saat upload frame, biarkan Postman menetapkan boundary `multipart/form-data`. Token tidak valid memberi `401`.

| Metode | Endpoint | Input | Respons dan efek |
| --- | --- | --- | --- |
| `GET` | `/api/rfid/sync` | Tidak ada | `200` berisi `success` dan `data[]` seluruh aset yang punya UID, termasuk RFID nonaktif. |
| `GET` | `/api/rfid/asset` | Query `rfid_uid` | `200` berisi metadata aset dan `rfid_status`, termasuk jika tag nonaktif. `400` jika UID kosong, `404` jika belum terdaftar. |
| `POST` | `/api/rfid/validate` | JSON `rfid_uid` | `200` jika tag aktif. `400` jika input tidak valid, `404` jika tag belum terdaftar, `409 RFID_INACTIVE` jika nonaktif. |
| `POST` | `/api/rfid-scan` | JSON `rfid_uid` atau `asset_id`. `code_asset` adalah alias `asset_id`. | `200` berisi `source`, `scan_id`, `data`, `history`, dan `redirect_url`. Cek berhasil dicatat dan tersedia pada hasil terbaru. `400` jika input tidak valid, `404` jika aset tidak ditemukan, `409` untuk RFID nonaktif atau perubahan status aset Write Off yang ditolak. |
| `GET` | `/api/rfid/latest-scan` | Tidak ada | `200`. Hasil cek dari Pi atau pendaftaran terakhir tersimpan sekitar 120 detik. Jika kosong, `{"success":false,"data":null}`. |
| `POST` | `/api/rfid/read` | JSON `rfid_uid` (maks. 100 karakter), `scan_id` (UUID) | `200` dengan `{"success":true}`. Mengirim UID mentah ke form web, termasuk UID yang belum terdaftar. Data berlaku 30 detik. UUID sama tidak memublikasikan ulang dalam 60 detik. Input tidak valid menghasilkan `422`. |
| `POST` | `/api/raspi/heartbeat` | JSON `mode`, `camera`, `rfid`, `pending_count` | `200` dengan `{"success":true}` atau `422` jika input tidak valid. Dashboard membaca data dari `/raspi/status`. |
| `POST` | `/api/raspi/frame` | `form-data` dengan field `frame` bertipe **File**, JPEG maks. 512 KiB | `200` dengan `{"success":true}` atau `422` untuk file tidak valid. Mengganti gambar terakhir di server. |
| `POST` | `/api/rfid/register` | JSON `asset_id` dan `rfid_uid`. Kirim `Idempotency-Key` berupa UUID untuk mengikuti alur Pi. | `200` memasangkan tag dan mengaktifkannya. `400` jika input tidak valid, `404` jika aset tidak ada, `409` jika pasangan bentrok pada alur ber-UUID. Tanpa header tersebut, alur lama bisa mengganti UID pada aset yang sudah memiliki tag. |
| `POST` | `/api/rfid/sync` | JSON `sync_data` berisi array objek dengan `asset_id` dan `rfid_uid` | `200` dengan jumlah aset yang diperbarui di `message`, `400` jika input tidak valid. Aset tidak ditemukan, UID identik, atau UID yang sedang dipakai aset lain dilewati. Dapat mengganti UID aset dan mengaktifkan tag baru. |

`/api/rfid-scan` juga menerima opsi untuk memperbarui `status`, `building` (maks. 100 karakter), `floor` (50), `room` (100), dan `current_user` (100; `null` bisa mengosongkannya). Jika `rfid_uid` dan `asset_id` diisi, UID diprioritaskan. Nilai status yang diterima adalah `standby`, `digunakan`, `maintenance`, `rusak_ringan`, `rusak_sedang`, `rusak`, `fraud`, dan `write_off`. Untuk cek biasa, kirim pengenal saja. `asset_id` menerima kode inventaris atau URL QR seperti `https://contoh.invalid/a/TIPNP-2026-0001`.

### Contoh request yang bisa disalin

Ganti `ASET-DEMO-01`, `ASET-DEMO-02`, dan UID contoh dengan nilai pada lingkungan uji. Kirim UID sebagai string agar nol di depan tetap terbaca.

**Lookup dan validasi RFID.** Kirim `GET {{base_url}}/api/rfid/asset?rfid_uid=00112233` untuk melihat aset dan status tag. Untuk `POST /api/rfid/validate`, kirim:

```json
{"rfid_uid":"00112233"}
```

**Scan QR.** Kirim `POST /api/rfid-scan` dengan body berikut. Untuk scan RFID, gunakan body yang sama seperti contoh validasi RFID. Coba `GET /api/rfid/latest-scan` segera setelah scan sukses.

```json
{"asset_id":"ASET-DEMO-01"}
```

**Kirim UID mentah.** Kirim `POST /api/rfid/read`. Gunakan UUID baru setiap kali ingin menyimulasikan pembacaan baru. Di Postman, `{{$guid}}` menghasilkan UUID saat request dikirim.

```json
{"rfid_uid":"00112233","scan_id":"{{$guid}}"}
```

**Heartbeat.** Kirim `POST /api/raspi/heartbeat` dengan body:

```json
{
  "mode": "check",
  "camera": "ready",
  "rfid": "ready",
  "pending_count": 0
}
```

Pilihan `mode` adalah `check`, `register`, dan `invalid`. Pilihan `camera` dan `rfid` adalah `ready`, `error`, dan `disabled`. Field `pending_count` wajib ada dan boleh berupa `null` atau bilangan bulat dari 0 sampai 1.000.000.

**Upload frame.** Kirim `POST /api/raspi/frame` dengan `form-data`. Pilih file JPEG lokal maksimal 512 KiB pada field `frame`. Untuk melihat hasil upload, gunakan sesi web dan panggil `GET /assets/scan/live-frame` dalam 15 detik.

**Pairing RFID pada aset demo.** Kirim `POST /api/rfid/register` dengan header `Idempotency-Key: {{$guid}}` dan body:

```json
{"asset_id":"ASET-DEMO-01","rfid_uid":"00445566"}
```

**Sinkronisasi RFID pada aset demo.** Kirim `POST /api/rfid/sync` dengan body:

```json
{
  "sync_data": [
    {"asset_id":"ASET-DEMO-02","rfid_uid":"00778899"}
  ]
}
```

**Cek pengiriman ulang.** Pada `POST /api/rfid-scan` dan `POST /api/rfid/register`, UUID yang sama untuk endpoint dan payload yang sama mengembalikan respons tersimpan. UUID sama dengan payload atau endpoint lain memberi `409`. UUID yang tidak valid memberi `400`. Isi `Idempotency-Key` dengan satu UUID tetap, kirim request dua kali, lalu bandingkan respons. Untuk cek yang berhasil, `scan_id` dan `history.id` juga harus sama. Gunakan UUID baru untuk setiap peristiwa berikutnya.

## Endpoint web dengan sesi login

### 7. Login web dan ambil CSRF

1. Klik **+ → HTTP**, pilih **GET**, lalu isi `{{base_url}}/login`. Klik **Headers** dan isi `Accept: text/html`. Untuk request web ini, pastikan **Settings → Disable cookie jar** mati.
2. Klik **Send**. Di panel respons **Body**, cari `name="_token"` pada kode HTML. Salin isi atribut `value` dari input tersebut.
3. Klik **+ → HTTP** untuk membuka request baru. Pilih **POST** dan masukkan `{{base_url}}/login`. Klik **Headers** dan isi `Accept: text/html`. Di **Settings**, matikan **Automatically follow redirects** agar respons awal `302` terlihat. Biarkan cookie jar aktif.
4. Klik **Body → x-www-form-urlencoded**. Masukkan tiga baris ini. Isikan kredensial melalui request lokal yang tidak dibagikan.

   | Key | Value |
   | --- | --- |
   | `username` | Nama pengguna akun web |
   | `password` | Kata sandi akun web |
   | `_token` | Nilai `value` yang disalin dari respons GET login |

5. Klik **Send**, lalu buka **Headers** di panel respons. Periksa `Location`. Login berhasil biasanya mengarah ke `/dashboard` atau halaman yang sebelumnya diminta. Jika diarahkan kembali ke `/login`, periksa kredensial dan cookie.
6. Buka **+ → HTTP**, pilih **GET**, isi `{{base_url}}/dashboard`, tambahkan `Accept: text/html`, dan klik **Send**. Jika mendapat `200`, cari `name="csrf-token"` di **Body** lalu salin nilai atribut `content`. Pada setiap POST web berikutnya, masukkan nilai barunya di **Headers** sebagai `X-CSRF-TOKEN`.
7. Gunakan `base_url` yang sama dari login sampai tes selesai agar cookie dikirim ke host yang tepat. Klik **Cookies** di bawah **Send** untuk memeriksa cookie host aplikasi. [Cookie manager](https://learning.postman.com/docs/use/send-requests/response-data/cookies) · [Pengaturan redirect](https://learning.postman.com/docs/getting-started/installation/settings/general-settings)

### 8. Cek endpoint web setelah login

Selain request login, gunakan `Accept: application/json` pada endpoint JSON. Untuk masing-masing baris di bawah, buka **+ → HTTP**, pilih metode, isi URL, tambahkan header atau body bila diminta, lalu klik **Send**. Cookie sesi dikirim dari cookie jar.

| Yang diuji | Metode dan URL | Klik tambahan atau hasil |
| --- | --- | --- |
| Status Raspberry Pi | `GET {{base_url}}/raspi/status` | Lihat `online` dan `data.last_seen_at` jika ada heartbeat. |
| Riwayat scan | `GET {{base_url}}/assets/scan/history` | Klik **Params**, isi `after_id` dengan `0`. Untuk melihat entri berikutnya, ganti nilainya dengan `latest_id` dari respons sebelumnya. |
| Lookup QR dari web | `POST {{base_url}}/assets/scan/lookup` | Tambahkan `X-CSRF-TOKEN`. Klik **Body → raw → JSON**, lalu isi `{"code":"ASET-DEMO-01"}` dengan kode yang sesuai. Lihat `data` dan `history.id`. |
| UID mentah dan scan terakhir | `GET {{base_url}}/assets/scan/latest-rfid` atau `GET {{base_url}}/assets/scan/latest` | Siapkan tab lebih dulu, lakukan scan atau kirim simulasi, lalu klik **Send**. Lihat `data` sebelum cache kedaluwarsa. |
| Validasi RFID web | `GET {{base_url}}/assets/rfid/validate` | Isi `rfid_uid` di **Params**, lalu lihat data aset atau pesan penolakan. |
| Pratinjau kode aset | `POST {{base_url}}/assets/generate-code` | Tambahkan `X-CSRF-TOKEN`, biarkan **Body → none**, lalu lihat nilai `asset_id`. |
| Frame, QR, dan Excel | `GET {{base_url}}/assets/scan/live-frame`, `GET {{base_url}}/assets/123/qr/png`, atau `GET {{base_url}}/assets/export` | Ganti `123` dengan ID numerik dari URL detail aset. Pada panel respons, cek **Headers → Content-Type**. Untuk menyimpan hasil, klik panah di sebelah **Send**, lalu pilih **Send and Download**. |
| Stream MJPEG | `GET {{base_url}}/assets/scan/live-stream` atau `GET {{base_url}}/assets/scan/proxy-stream` | Cek `Content-Type: multipart/x-mixed-replace` setelah respons diterima. Gunakan endpoint frame tunggal jika yang perlu dilihat hanya satu gambar. |
| Backup admin | `POST {{base_url}}/admin/backups/download` | Login sebagai administrator, tambahkan `X-CSRF-TOKEN`, biarkan **Body → none**, lalu pilih **Send and Download**. Gunakan database demo untuk tes karena file berisi salinan database. |
| Keluar | `POST {{base_url}}/logout` | Tambahkan `X-CSRF-TOKEN`, lalu klik **Send**. Setelah logout, GET yang membutuhkan sesi akan meminta login kembali. |

Untuk JSON, kirim `Accept: application/json`. Sesi tidak berlaku biasanya memberi `401` pada request JSON atau redirect pada request HTML. POST dengan CSRF yang hilang atau kedaluwarsa memberi `419` sehingga perlu mengambil token dari sesi aktif.

| Metode | Endpoint | Input | Respons yang diharapkan |
| --- | --- | --- | --- |
| `GET` | `/raspi/status` | Tidak ada | `200` dengan `success`, `online`, dan `data`. `online` menjadi `false` ketika heartbeat terakhir berumur lebih dari 35 detik. |
| `POST` | `/assets/scan/lookup` | JSON `code`. Alias `asset_id`, `code_asset`, `rfid_uid` | `200` berisi aset dan `history`. Mencari kode aset, UID, nomor seri, nomor inventaris, atau URL QR yang didukung. `400` tanpa kode, `404` jika tidak ditemukan. Cek berhasil masuk riwayat. |
| `GET` | `/assets/scan/latest` | Tidak ada | `200`, cache dan respons sama dengan `/api/rfid/latest-scan`. |
| `GET` | `/assets/scan/latest-rfid` | Tidak ada | `200` dengan `success: true` dan `data` berisi `rfid_uid`, `scan_id`, dan `received_at`, atau `null`. |
| `GET` | `/assets/scan/history` | Query opsional `after_id`, bilangan bulat ≥ 0 | `200` dengan `success`, `data[]`, `latest_id` dan `limit: 100`. Data terbaru tampil dahulu. Set `after_id` ke `latest_id` sebelumnya untuk mengambil entri baru. Input tidak valid memberi `422`. |
| `GET` | `/assets/rfid/validate` | Query `rfid_uid`, maks. 255 karakter | `200` dengan data aset jika tag aktif, `404` jika belum terdaftar, `409 RFID_INACTIVE` jika nonaktif, `422` jika input tidak valid. Tanpa permintaan JSON atau AJAX, route mengarahkan ke halaman Cek Aset. |
| `POST` | `/assets/generate-code` | Tidak ada | `200` dengan `asset_id` untuk pratinjau kode berikutnya. Kode belum dipesan atau disimpan. |
| `GET` | `/assets/scan/live-frame` | Opsional `If-None-Match` dengan `ETag` dari respons sebelumnya | `200 image/jpeg` jika ada frame berumur kurang dari 15 detik, `304` jika ETag cocok, atau `200` JSON berstatus `offline` jika tidak ada frame terbaru. Header `X-Raspi-Status` menunjukkan `online` atau `offline`. |
| `GET` | `/assets/scan/live-stream` | Tidak ada | `200` berupa aliran MJPEG (`multipart/x-mixed-replace`) atau `503` ketika tidak ada frame terbaru. Postman dapat menunggu sampai alirannya berakhir. |
| `GET` | `/assets/scan/proxy-stream` | Tidak ada | Alias `/assets/scan/live-stream`. |
| `GET` | `/assets/{asset}/qr/{format}` | ID numerik aset, `png` atau `svg` | `200` gambar QR, `404` jika aset atau format tidak ditemukan. |
| `GET` | `/assets/export` | Opsional `search`, `status`, `location_id`, `quick_filter`, `sort_by` | `200` unduhan Excel `.xlsx`. `quick_filter`: `terbaru`, `hari_ini`, `7_hari`, `30_hari`, `no_rfid`, `pending_approval`, `pending_fraud`, `pending_write_off`. `sort_by`: `terbaru`, `terlama`, `nama_asc`, `nama_desc`, `inv_code`, `status`. |
| `POST` | `/admin/backups/download` | Sesi administrator dan CSRF | `200` unduhan `.sql.gz`, `403` jika bukan administrator, `429` jika melewati batas dua request per menit. Jika pembuatan backup gagal, handler mengarahkan kembali dengan pesan. |

`GET /up` memeriksa apakah Laravel merespons. `GET /a/{inventory_code}` membuka tujuan QR publik sebagai HTML dan mengarahkan staf ke detail aset jika sudah login. `GET /assets/{asset}/report` membuka form laporan kerusakan publik dengan ID numerik aset. Route pengiriman laporan adalah `POST /assets/{asset}/report` melalui form web.

Rujukan implementasi ada di [routes/api.php](../routes/api.php), [routes/web.php](../routes/web.php), [RfidController](../app/Http/Controllers/RfidController.php), [RaspiStatusController](../app/Http/Controllers/RaspiStatusController.php), [middleware idempotensi](../app/Http/Middleware/RecordRfidEvent.php), dan [program API Raspberry Pi](../raspi_asset_iot/api.py).

## Pengujian dari terminal Raspberry Pi

### 1. Siapkan konfigurasi dan cek service

1. Di Raspberry Pi OS, klik ikon **Terminal**. Jika dari komputer lain, buka terminal dan masuk lewat `ssh nama-pengguna@ip-raspberry-pi` menggunakan akun pemilik service scanner.
2. Salin blok perintah di bawah, tempel di terminal, lalu tekan **Enter** bila belum berjalan. Contoh mengasumsikan proyek berada di `~/raspi_asset_iot`.
3. Periksa baris terakhir. Hasil `active` berarti service berjalan. Jika baru memperbarui kode scanner, jalankan `sudo systemctl restart "asset-iot@$(id -un).service"`.

`API_BASE_URL` di Pi memakai alamat Laravel **dengan** akhiran `/api`. `API_TOKEN` pada Pi harus sama dengan `RFID_API_TOKEN` pada Laravel. Skrip di bawah memakai konfigurasi lokal tanpa menampilkan token.

```bash
cd ~/raspi_asset_iot
PI_PY=/usr/bin/python3
if [ -x .venv/bin/python ]; then PI_PY=.venv/bin/python; fi
systemctl is-active "asset-iot@$(id -un).service"
```

### 2. Uji koneksi dan token, lalu coba replay scan demo

1. Tetap di jendela terminal yang sama dan di folder aplikasi agar `PI_PY` serta `config.py` tersedia.
2. Salin seluruh blok di bawah, dari `ASET_UJI` sampai baris penutup `PY`. Tempel di terminal dan tekan **Enter** bila prompt masih menunggu penutup.
3. Untuk pemeriksaan awal, biarkan `ASET_UJI` kosong agar hanya dua GET yang dijalankan. Untuk tes pengiriman ulang, ganti nilai kosong pada baris pertama dengan kode inventaris aset demo yang sudah ada. Cek yang berhasil akan tercatat sebagai satu riwayat.

```bash
ASET_UJI='' "$PI_PY" - <<'PY'
import os
import uuid
import requests
from config import Config

cfg = Config()
base = cfg.api_base_url
if not base.endswith('/api') or not cfg.api_token:
    raise SystemExit('Periksa API_BASE_URL dan API_TOKEN di .env Pi.')

with requests.Session() as api:
    api.headers.update({
        'Accept': 'application/json',
        'X-API-Token': cfg.api_token,
    })

    def kirim(method, path, **kwargs):
        try:
            res = api.request(method, base + path, timeout=8,
                              allow_redirects=False, **kwargs)
        except requests.RequestException as exc:
            raise SystemExit('Koneksi gagal: ' + type(exc).__name__)
        print(method, path, 'HTTP', res.status_code)
        if res.status_code != 200:
            raise SystemExit('Lihat tabel diagnosis di bawah.')
        try:
            return res.json()
        except ValueError:
            raise SystemExit('Respons bukan JSON. Periksa alamat API.')

    mapping = kirim('GET', '/rfid/sync')
    print('Jumlah pasangan RFID:', len(mapping['data']))
    latest = kirim('GET', '/rfid/latest-scan')
    print('Hasil scan terbaru tersedia:', bool(latest['data']))

    kode = os.environ.get('ASET_UJI', '').strip()
    if kode:
        args = {'json': {'asset_id': kode},
                'headers': {'Idempotency-Key': str(uuid.uuid4())}}
        awal = kirim('POST', '/rfid-scan', **args)
        ulang = kirim('POST', '/rfid-scan', **args)
        replay_ok = (
            awal.get('success') is True and awal == ulang
            and bool((awal.get('history') or {}).get('id'))
        )
        print('Replay memakai hasil dan riwayat yang sama:', replay_ok)
        if not replay_ok:
            raise SystemExit('Periksa respons idempotensi server.')
PY
```

Hasil normal pada dua GET adalah `HTTP 200`. Nilai `False` pada “Hasil scan terbaru tersedia” wajar jika cache scan kosong. Untuk uji replay demo, kedua POST harus `HTTP 200` dan baris terakhir harus `True`. Kedua POST memakai satu UUID yang sama. Skrip membuat UUID baru setiap kali seluruh blok dijalankan.

### 3. Uji alur fisik dari kamera atau RC522 sampai Laravel

```bash
sudo journalctl -u "asset-iot@$(id -un).service" -f -n 20
```

1. Pilih mode **Cek**. Arahkan QR aset yang terdaftar ke webcam. Lalu uji tag RFID yang aktif dengan menempelkannya ke RC522.
2. Cari `MEMERIKSA ASET`, lalu `status=confirmed` atau `ASET TERDAFTAR` di log. Untuk QR, nilai yang ditampilkan saat memeriksa biasanya kode inventaris. Untuk RFID, nilai awalnya adalah UID.
3. Buka **Cek aset** di website dan cocokkan kode aset serta waktu di riwayat. Hasil terakhir juga bisa dibaca lewat `GET /api/rfid/latest-scan` dalam sekitar 120 detik. Tekan Ctrl+C untuk berhenti mengikuti log.
4. Untuk menguji **Daftar** pada aset demo, buat aset di web terlebih dahulu. Siapkan QR aset tanpa tag dan UID yang belum terdaftar. Pindah ke mode Daftar, pindai QR dan tempel tag, lalu cocokkan pasangan UID lewat `GET /api/rfid/asset`. Mode ini mengubah pasangan RFID aset.

### Diagnosis berdasarkan hasil

| Gejala | Interpretasi dan langkah berikutnya |
| --- | --- |
| `HTTP 401` dari API perangkat | Cocokkan `API_TOKEN` di Pi dengan `RFID_API_TOKEN` di Laravel. |
| `HTTP 404` saat cek atau lookup | Periksa kode aset atau UID di database. Jika body berupa HTML, periksa host dan akhiran `/api`. |
| `HTTP 400` atau `422` | Periksa nama field, jenis data, header JSON, dan UUID yang diwajibkan. |
| `HTTP 409` | Baca kode konflik di respons. Periksa RFID nonaktif, pasangan yang bentrok, atau UUID yang sudah dipakai dengan payload berbeda. |
| `QR TIDAK TERBACA` | Kamera belum membaca isi QR, sehingga scan belum dikirim ke API. Coba QR bersih dan tanpa pantulan. Setelah update scanner, cari `Decoder QR: ZBar + OpenCV` di log startup. |
| `GAGAL POST DATA` atau `ANTREAN` | Scan sudah diterima scanner. Periksa koneksi, token, dan log pengiriman. Antrean SQLite menangani pengiriman ulang. |
| `HTTP 200` pada GET, tetapi tidak ada hasil scan di web | Jalur API dan token berfungsi. Ulangi uji fisik di mode Cek dan cocokkan log dengan waktu riwayat web. |

Pada uji perangkat 18 Desember 2026, kedua GET dari terminal Pi merespons `HTTP 200`. Uji dengan QR fisik juga menghasilkan `ASET TERDAFTAR` setelah service scanner memuat perbaikan decoder.
